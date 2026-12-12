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


    def test_polling_reuses_completed_runs_but_final_collection_is_live(self):
        sha = "a" * 40
        rows = [dict(run(rid, conclusion="success", event="pull_request"),
                     path=f".github/workflows/fixture-{rid}.yml", head_sha=sha,
                     head_branch="feature", pull_requests=[{"number": 12}])
                for rid in range(1, 71)]
        for row in rows[-2:]:
            row.update(status="in_progress", conclusion=None)
        requests = []

        def fake_get(endpoint):
            requests.append(endpoint)
            if "/actions/runs?" in endpoint:
                return {"workflow_runs": rows}
            rid = int(endpoint.split("/actions/runs/", 1)[1].split("/", 1)[0])
            row = rows[rid - 1]
            return {"jobs": [{"id": rid, "name": f"fixture check {rid}",
                              "status": row["status"], "conclusion": row["conclusion"]}]}

        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "evidence.json"
            argv = ["collector", "--repository", "example/repository",
                    "--head-sha", sha, "--event", "pull_request",
                    "--output", str(output)]

            def collect(reuse):
                requests.clear()
                args = argv + (["--reuse-completed-from", str(output)] if reuse else [])
                with patch.object(sys, "argv", args), patch.dict(
                    os.environ, {"HEAD_BRANCH": "feature", "PR_NUMBER": "12"}
                ), patch.object(collector, "gh_json", fake_get), contextlib.redirect_stdout(
                    io.StringIO()
                ), contextlib.redirect_stderr(io.StringIO()):
                    self.assertEqual(collector.main(), 0)
                return json.loads(output.read_text()), len(requests)

            initial, initial_calls = collect(True)
            repeated, repeated_calls = collect(True)
            self.assertEqual(initial_calls, 71)
            self.assertEqual(repeated_calls, 3)
            self.assertEqual(repeated["poll_reused_completed_runs"], 68)
            self.assertEqual(initial["check_runs"], repeated["check_runs"])

            # Reruns invalidate a previously successful attempt.
            rows[0].update(run_attempt=2, status="in_progress", conclusion=None)
            refreshed, refreshed_calls = collect(True)
            self.assertEqual(refreshed_calls, 4)
            self.assertEqual(refreshed["check_runs"][0]["run_attempt"], 2)
            self.assertEqual(refreshed["check_runs"][0]["status"], "in_progress")

            # Final evidence is collected independently, never from polling cache.
            final, final_calls = collect(False)
            self.assertEqual(final_calls, 71)
            self.assertEqual(final["poll_reused_completed_runs"], 0)
            self.assertEqual(final["check_runs"], refreshed["check_runs"])


class RequiredStartupBlockerTests(unittest.TestCase):
    def report(self, runs, jobs=()):
        return {"contract": collector.CONTRACT, "event_name": "pull_request",
                "scope_mode": "exact_pr_event_provenance",
                "run_admission_diagnostics": collector.summarize_run_admission(
                    runs, list(jobs))}

    def test_required_failure_without_jobs_stops_wait(self):
        rows = collector.required_startup_blockers(
            self.report([run()]), ["Repository feature boundary"])
        self.assertEqual(len(rows), 1)
        self.assertEqual(rows[0]["reason"], "REQUIRED_WORKFLOW_STARTUP_FAILURE")
        self.assertIs(rows[0]["release_authorized"], False)
        self.assertIs(rows[0]["retry_authorized"], False)

    def test_unrelated_or_nonrequired_failure_does_not_stop(self):
        other = dict(run(), path=".github/workflows/unrelated.yml")
        for report, pending in (
            (self.report([other]), ["Repository feature boundary"]),
            (self.report([run()]), ["Repository governance policy"]),
            (self.report([run(event="pull_request")]), ["Repository feature boundary"]),
        ):
            self.assertEqual(collector.required_startup_blockers(report, pending), [])

    def test_newer_active_or_success_is_not_startup_blocker(self):
        for newer in (run(11, "queued", None), run(11, conclusion="success")):
            self.assertEqual(collector.required_startup_blockers(
                self.report([run(), newer]), ["Repository feature boundary"]), [])

    def test_missing_or_ambiguous_evidence_does_not_stop(self):
        report = self.report([run()])
        duplicate = report["run_admission_diagnostics"]["rows"][0].copy()
        report["run_admission_diagnostics"]["rows"].append(duplicate)
        self.assertEqual(collector.required_startup_blockers(
            report, ["Repository feature boundary"]), [])
        report = self.report([run()], [{"workflow_run_id": 10}])
        self.assertEqual(collector.required_startup_blockers(
            report, ["Repository feature boundary"]), [])
        self.assertEqual(collector.required_startup_blockers(
            {}, ["Repository feature boundary"]), [])

    def test_wrong_scope_is_not_startup_blocker(self):
        report = self.report([run()])
        report["scope_mode"] = "exact_branch_push_event"
        self.assertEqual(collector.required_startup_blockers(
            report, ["Repository feature boundary"]), [])


class MappedStartupBlockerTests(unittest.TestCase):
    path = ".github/workflows/mad4b-dynamic-skills.yml"
    job = "Dynamic Skills contract"

    def report(self, runs):
        return {"contract": collector.CONTRACT, "event_name": "pull_request",
                "scope_mode": "exact_pr_event_provenance",
                "run_admission_diagnostics": collector.summarize_run_admission(runs, [])}

    def row(self, rid=10, **changes):
        return dict(run(rid, event="pull_request"), path=self.path, **changes)

    def test_mapped_required_check(self):
        result = collector.mapped_pr_startup_blockers(
            self.report([self.row()]), [self.job], {self.path: [self.job]})
        self.assertEqual(len(result), 1)
        self.assertEqual(result[0]["required_check"], self.job)
        self.assertIs(result[0]["release_authorized"], False)
        self.assertIs(result[0]["retry_authorized"], False)

    def test_nonrequired_or_unknown_mapping(self):
        report = self.report([self.row()])
        self.assertEqual(collector.mapped_pr_startup_blockers(
            report, ["Other check"], {self.path: [self.job]}), [])
        self.assertEqual(collector.mapped_pr_startup_blockers(
            report, [self.job], {}), [])

    def test_ambiguous_mapping(self):
        self.assertEqual(collector.mapped_pr_startup_blockers(
            self.report([self.row()]), [self.job],
            {self.path: [self.job], ".github/workflows/other.yml": [self.job]}), [])

    def test_active_replacement_and_wrong_event(self):
        active = dict(self.row(11), status="queued", conclusion=None)
        wrong_event = dict(self.row(), event="pull_request_target")
        for runs in ([self.row(), active], [wrong_event]):
            self.assertEqual(collector.mapped_pr_startup_blockers(
                self.report(runs), [self.job], {self.path: [self.job]}), [])

    def test_feature_boundary_never_uses_ordinary_mapping(self):
        self.assertEqual(collector.mapped_pr_startup_blockers(
            self.report([self.row()]), ["Repository feature boundary"],
            {self.path: ["Repository feature boundary"]}), [])


class ReleaseStartupDiagnosticsTests(unittest.TestCase):
    def report(self, runs):
        return {"contract": collector.CONTRACT, "event_name": "pull_request",
                "scope_mode": "exact_pr_event_provenance",
                "run_admission_diagnostics": collector.summarize_run_admission(runs, [])}

    def test_unified_diagnostic_preserves_required_scope_and_no_authority(self):
        path = ".github/workflows/mad4b-dynamic-skills.yml"
        normal = dict(run(11, event="pull_request"), path=path)
        pending = ["Repository feature boundary", "Dynamic Skills contract"]
        result = collector.release_startup_diagnostics(
            self.report([run(), normal]), pending, {path: ["Dynamic Skills contract"]})
        self.assertEqual(result["contract"], "mad4b.release-startup-diagnostics.v1")
        self.assertEqual({b["required_check"] for b in result["required_startup_blockers"]}, set(pending))
        self.assertIs(result["observation_only"], True)
        for key in ("policy_cause_verified", "current_base_verified",
                    "retry_authorized", "release_authorized"):
            self.assertIs(result[key], False)

    def test_recomputed_snapshot_does_not_inherit_stale_failure(self):
        pending = ["Repository feature boundary"]
        old = collector.release_startup_diagnostics(self.report([run()]), pending, {})
        new = collector.release_startup_diagnostics(
            self.report([run(), run(11, "queued", None)]), pending, {})
        self.assertEqual(len(old["required_startup_blockers"]), 1)
        self.assertEqual(new["required_startup_blockers"], [])

    def test_no_pending_requirements_no_blockers(self):
        result = collector.release_startup_diagnostics(self.report([run()]), [], {})
        self.assertEqual(result["required_startup_blockers"], [])
        self.assertIs(result["release_authorized"], False)


class PollReuseTests(unittest.TestCase):
    def setUp(self):
        self.scope = {"repository": "owner/repo", "head_sha": "a" * 40,
                      "head_branch": "feature", "event_name": "pull_request",
                      "pull_request": 12}
        self.run = dict(run(conclusion="success", event="pull_request"),
                        head_sha="a" * 40, head_branch="feature",
                        pull_requests=[{"number": 12}])
        self.job = {"id": 101, "name": "exact check", "status": "completed",
                    "conclusion": "success", "workflow_run_id": 10,
                    "workflow_path": self.run["path"], "workflow_event": "pull_request",
                    "workflow_head_branch": "feature", "workflow_pull_requests": [12],
                    "run_attempt": 1, "head_sha": "a" * 40}
        self.previous = dict(self.scope, contract=collector.CONTRACT,
                             check_runs=[self.job],
                             run_admission_diagnostics=collector.summarize_run_admission(
                                 [self.run], [self.job]))

    def reuse(self, previous=None, run_row=None, scope=None):
        return collector.reusable_completed_poll_jobs(
            self.previous if previous is None else previous,
            self.run if run_row is None else run_row,
            self.scope if scope is None else scope)

    def test_successful_exact_attempt_reused(self):
        self.assertEqual(self.reuse(), [self.job])

    def test_active_failed_and_new_attempt_not_reused(self):
        for change in ({"status": "in_progress"}, {"conclusion": "failure"},
                       {"run_attempt": 2}, {"id": 11}, {"head_branch": "other"},
                       {"head_sha": "b" * 40}):
            self.assertEqual(self.reuse(run_row=dict(self.run, **change)), [])

    def test_scope_mismatch_not_reused(self):
        for key, value in (("repository", "other/repo"), ("pull_request", 13),
                           ("head_sha", "b" * 40), ("event_name", "push")):
            self.assertEqual(self.reuse(scope=dict(self.scope, **{key: value})), [])

    def test_missing_or_partial_observation_not_reused(self):
        for jobs in ([], [dict(self.job, status="in_progress")],
                     [dict(self.job, run_attempt=2)], [self.job, self.job]):
            self.assertEqual(self.reuse(previous=dict(self.previous, check_runs=jobs)), [])

    def test_poll_reuse_is_opt_in_and_final_verdict_reads_live(self):
        workflow = (Path(__file__).resolve().parents[1] /
                    ".github/workflows/mad4b-release-verdict.yml").read_text()
        wait, final = workflow.split("- name: Emit machine-readable release verdict", 1)
        self.assertEqual(wait.count("--reuse-completed-from"), 1)
        self.assertNotIn("--reuse-completed-from", final)


if __name__ == "__main__":
    unittest.main()
