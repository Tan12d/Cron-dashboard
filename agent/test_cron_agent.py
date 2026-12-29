"""Run: python -m unittest -v   (from the agent/ folder)"""

import json
import os
import tempfile
import threading
import unittest
from http.server import BaseHTTPRequestHandler, HTTPServer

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

    def do_GET(self):
        if self._authorised() and self.path == "/api/agent/jobs":
            jobs, FakeDashboard.jobs = FakeDashboard.jobs, []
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
        for key in ["nope.sh", "../hello.py", self.script, "hello.py ", "HELLO.PY"]:
            self.assertIsNone(cron_agent.resolve_script(self.cfg, key), key)

    def test_missing_file_is_refused(self):
        os.remove(self.script)
        self.assertIsNone(cron_agent.resolve_script(self.cfg, "hello.py"))

    def test_refused_job_reports_failed(self):
        result = cron_agent.run_job(self.cfg, {"run_id": 7, "script_key": "rm -rf /", "timeout": 5})
        self.assertEqual(7, result["run_id"])
        self.assertEqual("failed", result["status"])
        self.assertIn("not in this agent's allowlist", result["stderr"])


class PollTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.server = HTTPServer(("127.0.0.1", 0), FakeDashboard)
        threading.Thread(target=cls.server.serve_forever, daemon=True).start()
        cls.url = f"http://127.0.0.1:{cls.server.server_port}"

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()

    def setUp(self):
        FakeDashboard.jobs, FakeDashboard.reports, FakeDashboard.heartbeats = [], [], 0
        self.cfg = {"server": self.url, "token": "good", "scripts": {}, "poll_seconds": 5}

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


if __name__ == "__main__":
    unittest.main()
