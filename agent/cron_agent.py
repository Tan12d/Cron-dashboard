"""Cron Dashboard agent: polls the dashboard, runs allowlisted scripts, reports results.

Standard library only. Usage: python cron_agent.py [path/to/config.json]
"""

import json
import os
import signal
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.request
from concurrent.futures import ThreadPoolExecutor

DEFAULT_POLL_SECONDS = 30
MAX_OUTPUT_CHARS = 200_000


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
    base = os.path.dirname(os.path.abspath(path))  # relative paths are relative to the config file
    cfg["scripts"] = {key: os.path.normpath(os.path.join(base, os.path.expanduser(p))) for key, p in scripts.items()}
    cfg["server"] = cfg["server"].rstrip("/")
    cfg["poll_seconds"] = max(5, int(cfg.get("poll_seconds", DEFAULT_POLL_SECONDS)))
    cfg["max_parallel"] = min(16, max(1, int(cfg.get("max_parallel", 2))))
    return cfg


def resolve_script(cfg, script_key):
    """Return the local path for a key, or None if the key is not allowlisted or the file is gone."""
    if not isinstance(script_key, str):  # the server's JSON is not trusted to be well-formed
        return None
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

    def jobs(self, limit=10):
        status, body = self._request("GET", f"/jobs?limit={int(limit)}")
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
    result = execute(build_command(path), int(job.get("timeout") or 300), cwd=os.path.dirname(path))
    result["run_id"] = job["run_id"]
    return result


def build_command(path):
    """Pick the interpreter from the file extension. Never a shell string: the path is one argument."""
    ext = os.path.splitext(path)[1].lower()
    if ext == ".py":
        return [sys.executable, path]
    if ext == ".ps1":
        return ["powershell", "-NoProfile", "-NonInteractive", "-ExecutionPolicy", "Bypass", "-File", path]
    if ext in (".bat", ".cmd"):
        return ["cmd", "/c", path]
    if ext == ".sh":
        return ["bash", path]
    return [path]


def execute(command, timeout, cwd=None):
    """Run a command, kill its whole process tree on timeout, return status, exit code and output."""
    kwargs = {"creationflags": subprocess.CREATE_NEW_PROCESS_GROUP} if os.name == "nt" else {"start_new_session": True}
    try:
        proc = subprocess.Popen(command, cwd=cwd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, stdin=subprocess.DEVNULL, **kwargs)
    except OSError as e:
        return {"status": "failed", "exit_code": None, "stdout": "", "stderr": f"could not start: {e}"}

    try:
        out, err = proc.communicate(timeout=timeout)
        status = "success" if proc.returncode == 0 else "failed"
        exit_code = proc.returncode
    except subprocess.TimeoutExpired:
        kill_tree(proc)
        out, err = proc.communicate()
        status, exit_code = "timeout", None
        err += f"\n[killed after {timeout}s timeout]".encode()

    return {"status": status, "exit_code": exit_code, "stdout": clip(out), "stderr": clip(err)}


def kill_tree(proc):
    if os.name == "nt":
        subprocess.run(["taskkill", "/T", "/F", "/PID", str(proc.pid)], capture_output=True)
    else:
        os.killpg(proc.pid, signal.SIGKILL)


def clip(raw, limit=MAX_OUTPUT_CHARS):
    """Decode output and keep only the end, so huge output can't blow the request size. The server trims further."""
    text = raw.decode("utf-8", errors="replace")
    return text if len(text) <= limit else "[truncated]\n" + text[-limit:]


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


def process_job(cfg, api, job):
    log(f"run {job['run_id']}: {job['script_key']}")
    result = run_job(cfg, job)
    status = report_with_retry(api, result)
    log(f"run {job['run_id']}: {result['status']} (report HTTP {status})")


def poll_once(cfg, api):
    """One synchronous cycle: heartbeat, claim, run each job in turn. Handy for tests and one-off checks."""
    api.heartbeat()
    for job in api.jobs():
        process_job(cfg, api, job)


class Agent:
    """Long-running mode: a heartbeat thread plus a pool of worker threads, so long jobs don't make it look dead."""

    def __init__(self, cfg, api):
        self.cfg = cfg
        self.api = api
        self.stopping = threading.Event()
        self.fatal = None
        self.pool = ThreadPoolExecutor(max_workers=cfg["max_parallel"], thread_name_prefix="job")
        self.active = 0
        self.lock = threading.Lock()

    def heartbeat_loop(self):
        while not self.stopping.is_set():
            try:
                self.api.heartbeat()
            except Unauthorized as e:
                self.stop(e)
            except (urllib.error.URLError, OSError) as e:
                log(f"heartbeat failed: {e}")
            self.stopping.wait(self.cfg["poll_seconds"])

    def claim(self):
        """Claim only as many jobs as there are idle workers, and start them. Returns how many started."""
        with self.lock:
            free = self.cfg["max_parallel"] - self.active
        if free <= 0:
            return 0
        jobs = self.api.jobs(limit=free)
        for job in jobs:
            with self.lock:
                self.active += 1
            self.pool.submit(self._work, job)
        return len(jobs)

    def _work(self, job):
        try:
            process_job(self.cfg, self.api, job)
        except Exception as e:  # a worker must never die silently
            log(f"run {job.get('run_id')}: agent error: {e}")
        finally:
            with self.lock:
                self.active -= 1

    def stop(self, reason=None):
        self.fatal = self.fatal or reason
        self.stopping.set()

    def run(self):
        threading.Thread(target=self.heartbeat_loop, name="heartbeat", daemon=True).start()
        while not self.stopping.is_set():
            try:
                self.claim()
            except Unauthorized as e:
                self.stop(e)
            except (urllib.error.URLError, OSError) as e:
                log(f"server unreachable: {e}")
            self.stopping.wait(self.cfg["poll_seconds"])
        # shortcut: running scripts are not waited for; their runs end as timeout via runs:expire.
        self.pool.shutdown(wait=False)
        return 1 if self.fatal else 0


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
    log(f"agent started: {cfg['server']}, {len(cfg['scripts'])} allowlisted script(s), "
        f"poll {cfg['poll_seconds']}s, {cfg['max_parallel']} worker(s)")
    agent = Agent(cfg, api)
    try:
        code = agent.run()
    except KeyboardInterrupt:
        agent.stop()
        return 0
    if agent.fatal:
        print(f"stopping: {agent.fatal}", file=sys.stderr)
    return code


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv))
    except KeyboardInterrupt:
        sys.exit(0)
