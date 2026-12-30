"""Run: python -m unittest -v   (from the agent/ folder)"""

import json
import os
import tempfile
import threading
import time
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

import cron_agent


def write_config(folder, **overrides):
    cfg = {"server": "http://127.0.0.1:1", "token": "t", "scripts": {}}
    cfg.update(overrides)
    path = os.path.join(folder, "config.json")
    with open(path, "w", encoding="utf-8") as f:
        json.dump(cfg, f)
    return path


class FakeDashboard(BaseHTTPRequestHandler):
    """Stands in for the Laravel API: hands out queued jobs once and records reports."""

    jobs = []
    reports = []
    heartbeats = 0
    token = "good"

    def _send(self, status, body=None):
        self.send_response(status)
        payload = json.dumps(body).encode() if body is not None else b""
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def _authorised(self):
        if self.headers.get("Authorization") != "Bearer " + FakeDashboard.token:
            self._send(401, {"message": "Unauthenticated."})
            return False
        return True

    limits = []

    def do_GET(self):
        url = urlparse(self.path)
        if self._authorised() and url.path == "/api/agent/jobs":
            limit = int(parse_qs(url.query).get("limit", ["10"])[0])
            FakeDashboard.limits.append(limit)
            jobs, FakeDashboard.jobs = FakeDashboard.jobs[:limit], FakeDashboard.jobs[limit:]
            self._send(200, {"jobs": jobs})

    def do_POST(self):
        if not self._authorised():
            return
        if self.path == "/api/agent/heartbeat":
            FakeDashboard.heartbeats += 1
            self._send(204)
        elif self.path == "/api/agent/runs":
            length = int(self.headers["Content-Length"])
            FakeDashboard.reports.append(json.loads(self.rfile.read(length)))
            self._send(204)

    def log_message(self, *args):
        pass


class ConfigTest(unittest.TestCase):
    def test_missing_file_is_a_config_error(self):
        with self.assertRaises(cron_agent.ConfigError):
            cron_agent.load_config("does-not-exist.json")

    def test_token_is_required(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(cron_agent.ConfigError):
                cron_agent.load_config(write_config(d, token=""))

    def test_env_token_overrides_file(self):
        with tempfile.TemporaryDirectory() as d:
            os.environ["CRON_AGENT_TOKEN"] = "from-env"
            try:
                self.assertEqual("from-env", cron_agent.load_config(write_config(d))["token"])
            finally:
                del os.environ["CRON_AGENT_TOKEN"]

    def test_poll_interval_has_a_floor(self):
        with tempfile.TemporaryDirectory() as d:
            self.assertEqual(5, cron_agent.load_config(write_config(d, poll_seconds=0))["poll_seconds"])


class AllowlistTest(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.script = os.path.join(self.dir.name, "hello.py")
        open(self.script, "w").close()
        self.cfg = cron_agent.load_config(write_config(self.dir.name, scripts={"hello.py": self.script}))

    def tearDown(self):
        self.dir.cleanup()

    def test_allowlisted_key_resolves_to_its_path(self):
        self.assertEqual(os.path.abspath(self.script), cron_agent.resolve_script(self.cfg, "hello.py"))

    def test_unknown_key_and_path_tricks_are_refused(self):
        tricks = ["nope.sh", "../hello.py", "./hello.py", "hello.py/", "hello.py\x00", "hello.py\n", self.script,
                  "hello.py ", "HELLO.PY", "\uff48ello.py", "", "*", "hello.*", os.path.dirname(self.script)]
        for key in tricks:
            self.assertIsNone(cron_agent.resolve_script(self.cfg, key), key)

    def test_relative_path_is_relative_to_config_file(self):
        cfg = cron_agent.load_config(write_config(self.dir.name, scripts={"hello.py": "hello.py"}))
        self.assertEqual(os.path.abspath(self.script), cron_agent.resolve_script(cfg, "hello.py"))

    def test_folder_in_allowlist_is_refused(self):
        cfg = cron_agent.load_config(write_config(self.dir.name, scripts={"dir": self.dir.name}))
        self.assertIsNone(cron_agent.resolve_script(cfg, "dir"))

    def test_non_string_key_from_server_is_refused(self):
        for key in [None, 1, ["hello.py"], {"hello.py": 1}]:
            result = cron_agent.run_job(self.cfg, {"run_id": 1, "script_key": key, "timeout": 5})
            self.assertEqual("failed", result["status"], key)

    def test_missing_file_is_refused(self):
        os.remove(self.script)
        self.assertIsNone(cron_agent.resolve_script(self.cfg, "hello.py"))

    def test_refused_job_reports_failed(self):
        result = cron_agent.run_job(self.cfg, {"run_id": 7, "script_key": "rm -rf /", "timeout": 5})
        self.assertEqual(7, result["run_id"])
        self.assertEqual("failed", result["status"])
        self.assertIn("not in this agent's allowlist", result["stderr"])


class RunJobTest(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()

    def tearDown(self):
        self.dir.cleanup()

    def job_for(self, code, timeout=10, name="job.py"):
        path = os.path.join(self.dir.name, name)
        with open(path, "w", encoding="utf-8") as f:
            f.write(code)
        cfg = cron_agent.load_config(write_config(self.dir.name, scripts={name: path}))
        return cron_agent.run_job(cfg, {"run_id": 3, "script_key": name, "timeout": timeout})

    def test_success_captures_stdout(self):
        result = self.job_for("print('hi there')")
        self.assertEqual(("success", 0), (result["status"], result["exit_code"]))
        self.assertIn("hi there", result["stdout"])
        self.assertEqual(3, result["run_id"])

    def test_nonzero_exit_is_failed_with_stderr(self):
        result = self.job_for("import sys; print('boom', file=sys.stderr); sys.exit(4)")
        self.assertEqual(("failed", 4), (result["status"], result["exit_code"]))
        self.assertIn("boom", result["stderr"])

    def test_timeout_kills_the_script(self):
        start = time.time()
        result = self.job_for("import time; print('started', flush=True); time.sleep(30)", timeout=1)
        self.assertEqual("timeout", result["status"])
        self.assertIsNone(result["exit_code"])
        self.assertIn("timeout", result["stderr"])
        self.assertLess(time.time() - start, 15)

    def test_runs_in_the_script_folder(self):
        result = self.job_for("import os; print(os.getcwd())")
        self.assertEqual(os.path.realpath(self.dir.name).lower(), os.path.realpath(result["stdout"].strip()).lower())

    def test_huge_output_is_clipped_keeping_the_end(self):
        result = self.job_for("print('x' * 300000 + 'END')")
        self.assertTrue(result["stdout"].startswith("[truncated]"))
        self.assertTrue(result["stdout"].rstrip().endswith("END"))
        self.assertLessEqual(len(result["stdout"]), cron_agent.MAX_OUTPUT_CHARS + 20)

    def test_command_never_goes_through_a_shell(self):
        self.assertEqual(["cmd", "/c", "a b&c.bat"], cron_agent.build_command("a b&c.bat"))
        self.assertEqual("-File", cron_agent.build_command("x.ps1")[-2])


class FakeServerCase(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.server = ThreadingHTTPServer(("127.0.0.1", 0), FakeDashboard)
        threading.Thread(target=cls.server.serve_forever, daemon=True).start()
        cls.url = f"http://127.0.0.1:{cls.server.server_port}"

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()

    def setUp(self):
        FakeDashboard.jobs, FakeDashboard.reports, FakeDashboard.heartbeats, FakeDashboard.limits = [], [], 0, []
        self.cfg = {"server": self.url, "token": "good", "scripts": {}, "poll_seconds": 5}


class PollTest(FakeServerCase):
    def test_poll_sends_heartbeat_and_reports_each_job(self):
        FakeDashboard.jobs = [{"run_id": 1, "script_key": "unknown.sh", "timeout": 5}]
        api = cron_agent.Api(self.url, "good")

        cron_agent.poll_once(self.cfg, api)

        self.assertEqual(1, FakeDashboard.heartbeats)
        self.assertEqual(1, len(FakeDashboard.reports))
        self.assertEqual(1, FakeDashboard.reports[0]["run_id"])

    def test_bad_token_raises_unauthorized(self):
        with self.assertRaises(cron_agent.Unauthorized):
            cron_agent.poll_once(self.cfg, cron_agent.Api(self.url, "bad"))


class ThreadedAgentTest(FakeServerCase):
    """The long-running Agent: heartbeat thread plus worker pool, against the fake dashboard."""

    def start_agent(self, scripts, max_parallel):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        paths = {}
        for key, code in scripts.items():
            paths[key] = os.path.join(self.tmp.name, key)
            with open(paths[key], "w", encoding="utf-8") as f:
                f.write(code)
        cfg = {"server": self.url, "token": "good", "scripts": paths, "poll_seconds": 0.2, "max_parallel": max_parallel}
        agent = cron_agent.Agent(cfg, cron_agent.Api(self.url, "good"))
        thread = threading.Thread(target=agent.run, daemon=True)
        thread.start()
        self.addCleanup(lambda: (agent.stop(), thread.join(5)))
        return agent

    def wait_for(self, condition, seconds=10):
        deadline = time.time() + seconds
        while time.time() < deadline and not condition():
            time.sleep(0.05)
        return condition()

    def test_heartbeat_continues_during_a_long_job(self):
        FakeDashboard.jobs = [{"run_id": 1, "script_key": "slow.py", "timeout": 30}]
        self.start_agent({"slow.py": "import time; time.sleep(2)"}, max_parallel=1)

        self.assertTrue(self.wait_for(lambda: FakeDashboard.limits))  # job claimed
        beats_at_start = FakeDashboard.heartbeats
        time.sleep(1.2)  # the job is still running

        self.assertEqual([], FakeDashboard.reports)
        self.assertGreaterEqual(FakeDashboard.heartbeats - beats_at_start, 3)
        self.assertTrue(self.wait_for(lambda: FakeDashboard.reports))
        self.assertEqual("success", FakeDashboard.reports[0]["status"])

    def test_claims_no_more_than_free_workers(self):
        FakeDashboard.jobs = [{"run_id": i, "script_key": "slow.py", "timeout": 30} for i in range(1, 4)]
        self.start_agent({"slow.py": "import time; time.sleep(1)"}, max_parallel=2)

        self.assertTrue(self.wait_for(lambda: len(FakeDashboard.reports) == 3))
        self.assertEqual(2, FakeDashboard.limits[0])
        self.assertTrue(all(1 <= n <= 2 for n in FakeDashboard.limits))

    def test_jobs_run_in_parallel(self):
        FakeDashboard.jobs = [{"run_id": i, "script_key": "slow.py", "timeout": 30} for i in (1, 2)]
        start = time.time()
        self.start_agent({"slow.py": "import time; time.sleep(1.5)"}, max_parallel=2)

        self.assertTrue(self.wait_for(lambda: len(FakeDashboard.reports) == 2))
        self.assertLess(time.time() - start, 2.9)  # sequential would take 3s+

    def test_bad_token_stops_the_agent(self):
        cfg = {"server": self.url, "token": "bad", "scripts": {}, "poll_seconds": 0.2, "max_parallel": 1}
        agent = cron_agent.Agent(cfg, cron_agent.Api(self.url, "bad"))

        self.assertEqual(1, agent.run())
        self.assertIsInstance(agent.fatal, cron_agent.Unauthorized)


if __name__ == "__main__":
    unittest.main()
