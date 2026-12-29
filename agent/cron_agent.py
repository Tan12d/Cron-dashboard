"""Cron Dashboard agent: polls the dashboard, runs allowlisted scripts, reports results.

Standard library only. Usage: python cron_agent.py [path/to/config.json]
"""

import json
import os
import sys
import time
import urllib.error
import urllib.request

DEFAULT_POLL_SECONDS = 30


class ConfigError(Exception):
    pass


class Unauthorized(Exception):
    pass


def load_config(path):
    try:
        with open(path, encoding="utf-8") as f:
            cfg = json.load(f)
    except FileNotFoundError:
        raise ConfigError(f"config file not found: {path}")
    except json.JSONDecodeError as e:
        raise ConfigError(f"config is not valid JSON: {e}")

    cfg["token"] = os.environ.get("CRON_AGENT_TOKEN") or cfg.get("token")
    if not cfg.get("server"):
        raise ConfigError("config needs 'server', e.g. http://127.0.0.1:8000")
    if not cfg["token"]:
        raise ConfigError("config needs 'token' (or set CRON_AGENT_TOKEN)")

    scripts = cfg.get("scripts") or {}
    if not isinstance(scripts, dict):
        raise ConfigError("'scripts' must map script keys to file paths")
    # Paths are resolved once, here, from the local config. Keys from the server are only looked up.
    cfg["scripts"] = {key: os.path.abspath(os.path.expanduser(p)) for key, p in scripts.items()}
    cfg["server"] = cfg["server"].rstrip("/")
    cfg["poll_seconds"] = max(5, int(cfg.get("poll_seconds", DEFAULT_POLL_SECONDS)))
    return cfg


def resolve_script(cfg, script_key):
    """Return the local path for a key, or None if the key is not allowlisted or the file is gone."""
    path = cfg["scripts"].get(script_key)
    return path if path and os.path.isfile(path) else None


class Api:
    def __init__(self, server, token, timeout=30):
        self.server = server
        self.token = token
        self.timeout = timeout

    def _request(self, method, path, body=None):
        data = json.dumps(body).encode("utf-8") if body is not None else None
        req = urllib.request.Request(self.server + "/api/agent" + path, data=data, method=method)
        req.add_header("Authorization", "Bearer " + self.token)
        req.add_header("Accept", "application/json")
        if data is not None:
            req.add_header("Content-Type", "application/json")
        try:
            with urllib.request.urlopen(req, timeout=self.timeout) as resp:
                raw = resp.read()
                return resp.status, (json.loads(raw) if raw else None)
        except urllib.error.HTTPError as e:
            if e.code == 401:
                raise Unauthorized("token rejected (revoked or wrong?)")
            return e.code, None

    def heartbeat(self):
        return self._request("POST", "/heartbeat")[0] == 204

    def jobs(self):
        status, body = self._request("GET", "/jobs")
        return body.get("jobs", []) if status == 200 and body else []

    def report(self, result):
        return self._request("POST", "/runs", result)[0]


def run_job(cfg, job):
    """Run one job and return the result body for POST /runs."""
    path = resolve_script(cfg, job["script_key"])
    if path is None:
        return {
            "run_id": job["run_id"],
            "status": "failed",
            "exit_code": None,
            "stderr": f"refused: script key '{job['script_key']}' is not in this agent's allowlist",
        }
    # Execution arrives in the next step; until then allowlisted jobs fail clearly instead of hanging.
    return {"run_id": job["run_id"], "status": "failed", "exit_code": None, "stderr": "runner not implemented"}


def report_with_retry(api, result, attempts=3, delay=2):
    for i in range(attempts):
        try:
            status = api.report(result)
            if status in (204, 404, 409, 422):  # done, or retrying can't help
                return status
        except (urllib.error.URLError, OSError) as e:
            log(f"report for run {result['run_id']} failed: {e}")
        time.sleep(delay * (i + 1))
    log(f"giving up reporting run {result['run_id']}")
    return None


def poll_once(cfg, api):
    api.heartbeat()
    for job in api.jobs():
        log(f"run {job['run_id']}: {job['script_key']}")
        result = run_job(cfg, job)
        status = report_with_retry(api, result)
        log(f"run {job['run_id']}: {result['status']} (report HTTP {status})")


def log(msg):
    print(time.strftime("%Y-%m-%d %H:%M:%S"), msg, flush=True)


def main(argv):
    config_path = argv[1] if len(argv) > 1 else os.path.join(os.path.dirname(os.path.abspath(__file__)), "config.json")
    try:
        cfg = load_config(config_path)
    except ConfigError as e:
        print(f"config error: {e}", file=sys.stderr)
        return 2

    api = Api(cfg["server"], cfg["token"])
    log(f"agent started: {cfg['server']}, {len(cfg['scripts'])} allowlisted script(s), poll {cfg['poll_seconds']}s")
    while True:
        try:
            poll_once(cfg, api)
        except Unauthorized as e:
            print(f"stopping: {e}", file=sys.stderr)
            return 1
        except (urllib.error.URLError, OSError) as e:
            log(f"server unreachable: {e}")
        time.sleep(cfg["poll_seconds"])


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv))
    except KeyboardInterrupt:
        sys.exit(0)
