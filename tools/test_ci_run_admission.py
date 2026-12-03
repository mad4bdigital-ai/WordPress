#!/usr/bin/env python3
"""Pure fixture tests: no GitHub calls, no mutation or release authority."""
import importlib.util
import contextlib
import io
import json
import os
import sys
import tempfile
from unittest.mock import patch
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location(
    "collector", Path(__file__).with_name("capture_exact_head_action_jobs.py")
)
collector = importlib.util.module_from_spec(spec)
spec.loader.exec_module(collector)

def run(rid=10, status="completed", conclusion="startup_failure",
        event="pull_request_target", attempt=1):
    return {"id": rid, "status": status, "conclusion": conclusion,
            "path": ".github/workflows/mad4b-feature-boundary-root.yml",
            "event": event, "run_attempt": attempt}

class AdmissionTests(unittest.TestCase):
    def report(self, runs, jobs=()):
        result = collector.summarize_run_admission(runs, list(jobs))
        for key in ("policy_cause_verified", "current_base_verified",
                    "retry_authorized", "release_authorized", "execution_performed"):
            self.assertIs(result[key], False)
        return result["rows"]

    def test_startup_without_jobs(self):
        row, = self.report([run()])
        self.assertEqual(row["state"], "STARTUP_FAILURE")
        self.assertEqual(row["recommended_review"], "REVIEW_ACTIONS_EVENT_POLICY")
        self.assertEqual(row["observed_job_count"], 0)

    def test_new_active_run_supersedes_old_startup_failure(self):
        row, = self.report([run(), run(11, "queued", None)])
        self.assertEqual(row["state"], "ACTIVE")
        self.assertEqual(row["run_id"], 11)

    def test_success_without_evidence_not_success(self):
        row, = self.report([run(conclusion="success")])
        self.assertEqual(row["state"], "NO_JOB_EVIDENCE")

    def test_success_with_job_is_observation_only(self):
        row, = self.report([run(conclusion="success")], [{"workflow_run_id": 10}])
        self.assertEqual(row["state"], "COMPLETED_SUCCESS")

    def test_other_event_separate(self):
        rows = self.report([run(), run(11, event="pull_request")])
        self.assertEqual(len(rows), 2)
        self.assertIn("REVIEW_STARTUP_DIAGNOSTICS",
                      [r["recommended_review"] for r in rows])

    def test_terminal_failed_jobs(self):
        row, = self.report([run(conclusion="failure")], [{"workflow_run_id": 10}])
        self.assertEqual(row["state"], "TERMINAL_NON_SUCCESS")

    def test_unknown_state_and_missing_inventory(self):
        self.assertEqual(self.report([]), [])
        row, = self.report([run(status="unrecognized")])
        self.assertEqual(row["state"], "UNKNOWN")

    def test_latest_attempt(self):
        row, = self.report([run(), run(status="queued", conclusion=None, attempt=2)])
        self.assertEqual(row["run_attempt"], 2)
        self.assertEqual(row["state"], "ACTIVE")

class CollectorIntegrationTests(unittest.TestCase):
    def test_only_scoped_runs_and_real_jobs_are_reported(self):
        sha = "a" * 40
        def scoped(rid, **changes):
            row = run(rid)
            row.update({"head_sha": sha, "head_branch": "feature",
                        "pull_requests": [{"number": 12}]})
            row.update(changes)
            return row

        rows = [
            scoped(10),
            scoped(11, path=".github/workflows/other.yml"),
            scoped(12, pull_requests=[{"number": 13}]),
            scoped(13, head_sha="b" * 40),
            scoped(14, head_branch="other"),
            scoped(15, event="pull_request",
                   path=".github/workflows/test.yml", conclusion="success"),
        ]
        requests = []
        def fake_get(path):
            requests.append(path)
            if "/actions/runs?" in path:
                return {"workflow_runs": rows}
            if "/actions/runs/10/jobs?" in path:
                return {"jobs": []}
            if "/actions/runs/15/jobs?" in path:
                return {"jobs": [{"id": 100, "name": "Real fixture job",
                                  "status": "completed", "conclusion": "success"}]}
            self.fail("Unexpected endpoint: " + path)

        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "evidence.json"
            argv = ["collector", "--repository", "example/repository",
                    "--head-sha", sha, "--event", "pull_request",
                    "--output", str(output)]
            with patch.object(sys, "argv", argv), patch.dict(
                os.environ, {"HEAD_BRANCH": "feature", "PR_NUMBER": "12"}
            ), patch.object(collector, "gh_json", fake_get), contextlib.redirect_stdout(
                io.StringIO()
            ), contextlib.redirect_stderr(io.StringIO()) as diagnostics:
                self.assertEqual(collector.main(), 0)
            result = json.loads(output.read_text())
        self.assertEqual(result["workflow_run_count"], 2)
        self.assertEqual(result["job_count"], 1)
        self.assertEqual([j["id"] for j in result["check_runs"]], [100])
        observed = result["run_admission_diagnostics"]
        self.assertEqual({r["run_id"] for r in observed["rows"]}, {10, 15})
        self.assertIn("STARTUP_FAILURE", diagnostics.getvalue())
        self.assertIs(observed["release_authorized"], False)
        self.assertIs(observed["retry_authorized"], False)
        self.assertEqual(len(requests), 3)


if __name__ == "__main__":
    unittest.main()
