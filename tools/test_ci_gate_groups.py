from pathlib import Path
import re
import unittest
import contextlib
import io
from unittest.mock import patch, Mock
from subprocess import CalledProcessError

from ci_gate_groups import GATES, group_rows
import ci_static_guards as guards


class GateTests(unittest.TestCase):
    def test_preserve_unknown_and_failed_results(self):
        rows = [{"workflow_path": ".github/workflows/"+name+".yml", "state": state}
                for name, state in (("mad4b-release-verdict", "ACTIVE"),
                                    ("mad4b-plugin-package", "TERMINAL_NON_SUCCESS"),
                                    ("mad4b-approval-decision-contract", "NO_JOB_EVIDENCE"),
                                    ("mad4b-spec-consistency", "COMPLETED_SUCCESS"),
                                    ("new", "UNKNOWN"))]
        groups = group_rows(rows, "workflow_path")
        self.assertEqual(tuple(groups), GATES)
        self.assertEqual([list(g["counts"]) for g in groups.values()],
                         [["COMPLETED_SUCCESS"], ["UNKNOWN"], ["NO_JOB_EVIDENCE"],
                          ["TERMINAL_NON_SUCCESS"], ["ACTIVE"]])
        self.assertTrue(all(not g["counts"] for g in group_rows([], "workflow").values()))

    def test_legacy_commands_and_triggers(self):
        root = Path(__file__).resolve().parents[1]/".github/workflows"
        workflow = (root/"mad4b-static-guards.yml").read_text()
        triggers = set(re.findall(r"^      - '([^']+)'$", workflow, re.M))
        self.assertEqual(triggers, guards.COMMON.union(*guards.PATHS.values()))
        for name, patterns in guards.PATHS.items():
            text = (root/(name+".yml")).read_text()
            self.assertNotIn("\n  pull_request:", text)
            self.assertIn("\n  push:", text)
            self.assertIn(".github/workflows/"+name+".yml", patterns)
            commands = {x.strip().removeprefix("run: ") for x in text.splitlines()
                        if x.strip().removeprefix("run: ").startswith(("python3 ", "php "))}
            actual = {" ".join(argv) for group in guards.commands({name}).values() for argv in group}
            self.assertTrue(commands)
            self.assertEqual(commands, actual, name)

    def test_selection(self):
        self.assertEqual(guards.select(["x.css"]), {"slider-css-overflow-guard"})
        self.assertEqual(guards.select(["tools/audit_pricing_surface_parity.py"]), {"pricing-surface-parity-audit"})
        self.assertEqual(guards.select(["wp-content/themes/x/a.js"]), {"slider-css-overflow-guard"})
        self.assertEqual(guards.select(["README.md"]), set())
        self.assertEqual(guards.select(["tools/ci_static_guards.py"]), set(guards.PATHS))
        with patch.object(guards.subprocess, "check_output", side_effect=["head", CalledProcessError(1,"git")]):
            self.assertEqual(guards.affected("base", "head"), set(guards.PATHS))
        with patch.object(guards.subprocess, "check_output", return_value="old"):
            with self.assertRaises(ValueError):
                guards.affected("base", "head")

    def test_deduplication_and_failure_propagation(self):
        tasks = guards.commands(set(guards.PATHS))
        calls = [tuple(a) for batch in tasks.values() for a in batch]
        self.assertEqual(len(calls), len(set(calls)))
        self.assertEqual(calls.count(("python3", "tools/audit_remote_surface_gaps.py")), 1)
        runner = Mock(side_effect=[Mock(returncode=2)] + [Mock(returncode=0)]*(len(calls)-1))
        with contextlib.redirect_stdout(io.StringIO()):
            rows = guards.execute(tasks, runner)
        self.assertEqual(len(rows), len(calls))
        self.assertEqual([code for _, _, code in rows if code], [2])


if __name__ == "__main__":
    unittest.main()
