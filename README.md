# Cron Dashboard

Self-hosted dashboard for running allowlisted scripts on your machines on a cron schedule.
A Python agent on each machine polls this dashboard, runs scripts and reports results.

## Requirements

- PHP 8.4 with `pdo_mysql` and `intl`
- Composer 2, Node 20+
- MySQL 8

## Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create two databases, `cron_dashboard` and `cron_dashboard_test` (utf8mb4), and set the `DB_*` values in `.env`.
Quote the password if it contains `#`.

```bash
php artisan migrate
npm run build
php artisan serve
```

Open http://127.0.0.1:8000 and register. **Only the first user can register**; after that `/register` returns 404.

For demo data: `php artisan migrate:fresh --seed` (wipes everything) and log in as `test@example.com` / `password`.

## Tests

```bash
php artisan test
```

Tests use the `cron_dashboard_test` database (see `phpunit.xml`).

Agent tests (no server needed):

```bash
cd agent
python -m unittest -v
```

## Dashboard

- **Overview** (`/dashboard`): run counts by status for the last 24 hours (each links to the filtered list),
  recent failures, agents with online state, and the next scheduled runs.
- **Runs**: filter by agent, script, status and date range (UTC); filters are kept across pages.
- **Run detail**: stdout and stderr with line numbers, a wrap toggle, *jump to end*, and download as a text file.
  Output is always shown escaped and downloaded as `text/plain` with `nosniff`, never rendered as HTML.
- **Live updates**: the overview, runs list, agents list and an unfinished run's page refresh every 5 seconds
  without a reload. This is plain polling of server-rendered fragments (no Livewire or WebSocket server);
  it pauses while the tab is hidden or while keyboard focus is inside the updating area, and a run's page stops
  polling once the run has finished.
- **Accessibility**: skip link, visible keyboard focus, captioned tables, `aria-current` in the nav, status as text
  (not colour only), and a polite screen-reader announcement when a live area changes.

If pages look unstyled after pulling, rebuild the assets: `npm run build` (or keep `npm run dev` running).

## How scripts work

A script's **key** (e.g. `backup.sh`) is a name, not a command or a path. The dashboard only stores the key;
each agent has its own local allowlist that maps keys to real files. The agent refuses any key not in its list,
so the dashboard can never make a machine run arbitrary commands.

Keys may contain only letters, digits, `.`, `_` and `-`.

## Running the agent

The agent is `agent/cron_agent.py`. It needs Python 3.9+ and nothing else (standard library only).

1. In the dashboard, create an agent and copy its token.
2. Copy `agent/config.example.json` to `agent/config.json` (git-ignored) and fill it in:

```json
{
    "server": "http://127.0.0.1:8000",
    "token": "PASTE_AGENT_TOKEN_HERE",
    "poll_seconds": 30,
    "scripts": {
        "hello.py": "examples/hello.py"
    }
}
```

   `scripts` is the allowlist: script key → local file. Relative paths are resolved from the config file's folder.
   The token can come from the `CRON_AGENT_TOKEN` environment variable instead.
3. In the dashboard, add a script on that agent with the same key (`hello.py`).
4. Start the agent: `python cron_agent.py` (or `python cron_agent.py path/to/config.json`).
5. Click **Run now**. Within one poll the run goes pending → running → success, with its output.

Each poll the agent sends a heartbeat, claims its pending runs, runs them one at a time and reports back.
The interpreter is picked by extension: `.py` (the agent's Python), `.ps1` (PowerShell), `.bat`/`.cmd`, `.sh` (bash);
anything else is executed directly. Scripts run in their own folder, never through a shell string.
A script that runs past its timeout is killed (with its child processes) and reported as `timeout`.
Output is clipped to the last 200,000 characters by the agent and stored as the last 60,000 bytes.

Agent API (all need `Authorization: Bearer <token>`; a wrong or revoked token gets 401):

| Endpoint | Purpose |
|---|---|
| `POST /api/agent/heartbeat` | Mark the agent online (online = seen in the last 90 seconds) |
| `GET /api/agent/jobs` | Claim pending runs; each run is handed out once |
| `POST /api/agent/runs` | Report `run_id`, `status` (`success`/`failed`/`timeout`), `exit_code`, `stdout`, `stderr` |

## Agent tokens

Creating an agent shows its token **once**. Only a SHA-256 hash is stored.
**Rotate token** makes a new one (shown once) and the old one stops working at once: paste the new token into that
machine's `config.json` and restart the agent. Revoke an agent to stop it without deleting its history.

The agent API is rate-limited to 120 requests a minute per token and 300 per IP (an agent needs about 4); more gets `429`.

## Schedules

Cron expressions are evaluated in the schedule's own timezone; all times are stored in UTC.

Schedules fire through Laravel's scheduler, which runs three commands every minute:

- `schedules:dispatch` turns each due schedule into one pending run and moves `next_run_at` to the next slot.
  Each slot is claimed atomically, so running it twice (or on two machines) never creates a duplicate.
  After downtime it creates **one** catch-up run, not one per missed slot.
  On DST fall-back a fixed-time job (e.g. 01:30) runs once, not twice; on spring-forward a time that doesn't exist
  (02:30) runs at 03:30.
- `runs:expire` marks a run still `running` after its script's timeout + 2 minutes as `timeout`
  (the agent died or lost its connection). A late report for it is rejected.
  It also marks a `pending` run that no agent picked up within 5 minutes as `missed`.
- `agents:check` alerts when an agent goes silent (see Alerts).

Start the scheduler:

- While developing: `php artisan schedule:work` (keep the window open).
- Unattended on Windows: `powershell -ExecutionPolicy Bypass -File scripts\windows\register-scheduler.ps1`
  registers a Task Scheduler task that runs `php artisan schedule:run` every minute while you're logged in.
  Remove it with `Unregister-ScheduledTask -TaskName CronDashboardScheduler -Confirm:$false`.
- Linux: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1` in crontab.

The agent sends a heartbeat from its own thread, so it stays online during long jobs, and runs up to
`max_parallel` jobs at once (default 2).

## Alerts

Add rules under **Alerts**: one per script and channel, notifying on failure/timeout, on a missed run, or both.

- **Email** goes to your account address. Configure `MAIL_*` in `.env`; the default `MAIL_MAILER=log`
  only writes mails to `storage/logs/laravel.log`.
- **Slack** posts to one incoming webhook: set `SLACK_ALERT_WEBHOOK_URL` in `.env`
  (Slack → Apps → Incoming Webhooks). Script output is escaped, so it can't ping `@channel`.
- **No spam:** a rule alerts on the first bad run of a streak only, then sends one "recovered" notice
  on the next success.
- **Silent agents:** a non-revoked agent unseen for 5 minutes alerts once by email (and Slack, if the webhook is set),
  and again when it is back. Agents that never connected are ignored.
- Alerts are sent right away, not queued. A failing mail server or webhook is logged and never breaks the agent API.

## Run history retention

Finished runs and their output older than `RUN_RETENTION_DAYS` (default 30) are deleted every night by
`model:prune` (part of the scheduler). Pending and running runs are never deleted.

## Production install (HTTPS)

On the server that hosts the dashboard:

```bash
git clone https://github.com/Tan12d/Cron-dashboard.git && cd Cron-dashboard
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
```

In `.env` set `APP_ENV=production`, **`APP_DEBUG=false`** (debug pages leak secrets), `APP_URL=https://your.host`,
`APP_NAME="Cron Dashboard"`, the `DB_*` values, and `MAIL_*` / `SLACK_ALERT_WEBHOOK_URL` for alerts. Then:

```bash
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Serve it over HTTPS. The simplest is [Caddy](https://caddyserver.com) on the same machine, which gets a certificate
by itself. Run `php artisan serve --host=127.0.0.1 --port=8000` (or PHP-FPM) and use this Caddyfile:

```
your.host {
    reverse_proxy 127.0.0.1:8000
}
```

The app trusts `X-Forwarded-*` headers only from a proxy on the same machine (127.0.0.1), so links in alert mails
are `https://` and rate limits see the real client IP. Start the scheduler as described under **Schedules**.
Register your account right away: only the first user can sign up.

## Installing the agent on another machine

1. Install Python 3.9+ on that machine. Nothing else is needed.
2. Copy `agent/cron_agent.py` and `agent/config.example.json` into a folder, e.g. `C:\cron-agent` or `/opt/cron-agent`.
3. In the dashboard, create an agent for this machine and copy its token.
4. Rename the config to `config.json`, set `"server": "https://your.host"` and the token, and list the scripts
   this machine may run. Only the machine's owner should be able to read this file (it holds the token).
   Use `https://`: the agent checks the certificate, so the token is never sent in the clear.
5. Test it in a terminal: `python cron_agent.py config.json`. Within ~30 s the agent shows **Online**.
   Add a script with one of your keys in the dashboard and click **Run now**.
6. Keep it running:
   - **Windows** (starts at logon, no window):
     ```powershell
     schtasks /Create /TN CronAgent /SC ONLOGON /TR "pythonw C:\cron-agent\cron_agent.py C:\cron-agent\config.json"
     ```
   - **Linux** (systemd), `/etc/systemd/system/cron-agent.service`:
     ```ini
     [Unit]
     Description=Cron Dashboard agent
     After=network-online.target

     [Service]
     ExecStart=/usr/bin/python3 /opt/cron-agent/cron_agent.py /opt/cron-agent/config.json
     Restart=always
     User=youruser

     [Install]
     WantedBy=multi-user.target
     ```
     then `sudo systemctl enable --now cron-agent`.

If the agent logs `token rejected`, the token was rotated or revoked: paste a fresh one and restart it.
