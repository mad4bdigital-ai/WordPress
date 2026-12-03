#!/usr/bin/env python3
"""Pure fixture tests: no GitHub calls, no mutation or release authority."""
import importlib.util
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

if __name__ == "__main__":
    unittest.main()
