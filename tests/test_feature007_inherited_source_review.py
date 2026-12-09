"""Prove Feature 007 inherited-parent exception admits only exact additive reviews.

Executes the function definitions embedded in the actual checked-in CI script
against synthetic Git/working-tree sources, including mutation denial.
No checkout, network, real filesystem mutation, owner attest or deployment.
"""
import copy
import hashlib
import json
from pathlib import Path
import textwrap
import types
import unittest

ROOT = Path(__file__).resolve().parents[1]
WORKFLOW = ROOT / ".github/workflows/feature-007-spec-ci.yml"
SCOPE = "specs/007-content-intelligence-workflow-platform/"
PREFIX = SCOPE + "extensions/competitive-experience/"
SLICES = SCOPE + "change-slices.json"
HISTORICAL = PREFIX + "historical-delivery-source-reviews.json"
CI_SOURCE = PREFIX + "ci-successor-source-reviews.json"
DIAGNOSTIC = PREFIX + "test_rebind_delivery.py"
REBINDER = PREFIX + "rebind-delivery.py"
G9_VALIDATOR = "wp-content/plugins/mad4b-site-control-plane/tests/g9-delivery-contract.py"
G9_ARCHIVE = PREFIX + "g9-delivery.json"
G6_ARCHIVE = PREFIX + "g6-delivery.json"
VALIDATOR = PREFIX + "validate.py"
WF = ".github/workflows/feature-007-spec-ci.yml"
BUILD = "wp-content/plugins/mad4b-site-control-plane/MAD4B-RUNTIME-BUILD.txt"
README = "wp-content/plugins/mad4b-site-control-plane/README.md"


def blob(content):
    return hashlib.sha1(b"blob " + str(len(content)).encode("ascii") + b"\0" + content).hexdigest()


class ReviewedInheritedScope(unittest.TestCase):
    def setUp(self):
        source = WORKFLOW.read_text(encoding="utf-8")
        begin = source.index("          def git_base_bytes(name):")
        end = source.index("          for path in changed:", begin)
        functions = textwrap.dedent(source[begin:end])
        # Run precisely the committed validation code, never a parallel
        # reimplementation that could silently drift from the CI gate.
        self.base = {}
        self.current = {}
        self.changed = {SLICES, HISTORICAL, CI_SOURCE, DIAGNOSTIC, REBINDER,
                        G9_VALIDATOR,
                        WF, BUILD, README, VALIDATOR, "tests/source-fixture.php"}
        self.context = {
            "base": "a" * 40,
            "scope": SCOPE,
            "prefix": PREFIX,
            "workflow": WF,
            "changed_all": self.changed,
            "hashlib": hashlib,
            "json": json,
            "Path": Path,
            "source_bytes": lambda name, current: self.current[name],
            "subprocess": types.SimpleNamespace(check_output=self.git_output),
        }
        exec(compile(functions, str(WORKFLOW), "exec"), self.context)

    def git_output(self, args, text=False):
        if args[1] == "show":
            result = self.base[args[2].split(":", 1)[1]]
            return result.decode("utf-8") if text else result
        if args[1] == "rev-parse":
            sha = blob(self.current[args[2].split(":", 1)[1]])
            return sha + "\n" if text else sha.encode() + b"\n"
        raise AssertionError("Unreviewed Git subprocess command")

    def register(self, name, previous, current):
        self.base[name] = previous if isinstance(previous, bytes) else (
            json.dumps(previous, sort_keys=True).encode("utf-8"))
        self.current[name] = current if isinstance(current, bytes) else (
            json.dumps(current, sort_keys=True).encode("utf-8"))

    def check(self, name):
        self.context["verify_additive_source"](name)

    def slice_documents(self):
        existing = {
            "id": "historical", "semantic_unit": "Historical",
            "revert_boundary": "Exact predecessor",
            "certification": "exact_head",
            "path_globs": ["tests/historical.php"],
        }
        current = {
            "id": "pr1107-reviewed-slice",
            "semantic_unit": "New bounded review",
            "revert_boundary": "Revert only this slice",
            "certification": "exact_head",
            "path_globs": ["tests/source-fixture.php"],
            "authorizing": False, "production_authorized": False,
        }
        older = {
            "contract": "mad4b.change-slices.v2",
            "authorizing": False,
            "exhaustive_ownership_required": True,
            "exact_head_binding": "supplied_by_ci_not_embedded_in_commit",
            "slices": [existing],
        }
        newer = copy.deepcopy(older)
        newer["slices"].append(current)
        return older, newer

    def review_document(self, ci=False):
        name = CI_SOURCE if ci else HISTORICAL
        paths = [WF, REBINDER, G9_VALIDATOR] if ci else [BUILD, README, VALIDATOR]
        older = {
            "contract": ("feature007.ci-successor-source-reviews.v1" if ci
                         else "feature007.historical-delivery-source-reviews.v1"),
            "authorizing": False,
            "production_authorized": False,
            "reviewed_sources": [{"path": "tests/existing.php", "source_blob_sha": "a" * 40}],
        }
        newer = copy.deepcopy(older)
        for path in paths:
            self.current[path] = ("current:" + path).encode()
            newer["reviewed_sources"].append({
                "path": path,
                "source_blob_sha": blob(self.current[path]),
                "status": "reviewed_for_ci_only",
                "production_authorized": False,
                "live_evidence_required": True,
                "control_ids": ["GOVERNANCE-01", "SECURITY-01"],
                "regression_tests": ["tests/test_mad4b_plugin_numeric_versions.py"],
            })
        self.register(name, older, newer)
        return name, older, newer

    def test_appended_ownership_slices_only(self):
        old, new = self.slice_documents()
        self.register(SLICES, old, new)
        self.check(SLICES)

        broken = copy.deepcopy(new)
        broken["slices"][0]["path_globs"] = ["tests/historical-mutation.php"]
        self.register(SLICES, old, broken)
        with self.assertRaises(SystemExit):
            self.check(SLICES)

        for defect in ("authorizing", "production_authorized"):
            broken = copy.deepcopy(new)
            broken["slices"][-1][defect] = True
            self.register(SLICES, old, broken)
            with self.subTest(defect=defect), self.assertRaises(SystemExit):
                self.check(SLICES)

        broken = copy.deepcopy(new)
        broken["slices"][-1]["path_globs"] = ["tests/not-in-PR.php"]
        self.register(SLICES, old, broken)
        with self.assertRaises(SystemExit):
            self.check(SLICES)

        broken = copy.deepcopy(new)
        broken["slices"][-1]["path_globs"] = ["tests/*.php"]
        self.register(SLICES, old, broken)
        with self.assertRaises(SystemExit):
            self.check(SLICES)

    def test_exact_historical_releases_are_reviewed_without_repinning(self):
        name, old, new = self.review_document(ci=False)
        self.check(name)

        broken = copy.deepcopy(new)
        broken["reviewed_sources"][0]["source_blob_sha"] = "0" * 40
        self.register(name, old, broken)
        with self.assertRaises(SystemExit):
            self.check(name)

        broken = copy.deepcopy(new)
        broken["reviewed_sources"][-1]["source_blob_sha"] = "0" * 40
        self.register(name, old, broken)
        with self.assertRaises(SystemExit):
            self.check(name)

    def test_partial_release_review_matches_exact_changed_paths(self):
        name, old, new = self.review_document(ci=False)
        self.changed.remove(VALIDATOR)
        partial = copy.deepcopy(new)
        partial["reviewed_sources"] = [row for row in partial["reviewed_sources"]
                                       if row["path"] != VALIDATOR]
        self.register(name, old, partial)
        self.check(name)

        # A review for an unchanged source is rejected even if its blob exists.
        self.register(name, old, new)
        with self.assertRaises(SystemExit):
            self.check(name)

        # Omitted, duplicate, foreign or forged rows never qualify.
        for defect in ("missing", "duplicate", "foreign", "forged"):
            broken = copy.deepcopy(partial)
            rows = broken["reviewed_sources"]
            if defect == "missing":
                rows.pop()
            elif defect == "duplicate":
                rows.append(copy.deepcopy(rows[-1]))
            elif defect == "foreign":
                rows[-1]["path"] = "tests/source-fixture.php"
            else:
                rows[-1]["source_blob_sha"] = "0" * 40
            self.register(name, old, broken)
            with self.subTest(defect=defect), self.assertRaises(SystemExit):
                self.check(name)

        # Restoring a changed member makes its review mandatory again.
        self.changed.add(VALIDATOR)
        self.register(name, old, partial)
        with self.assertRaises(SystemExit):
            self.check(name)

    def test_single_workflow_successor_requires_exact_non_authorizing_review(self):
        name, old, new = self.review_document(ci=True)
        self.changed.difference_update({REBINDER, G9_VALIDATOR})
        partial = copy.deepcopy(new)
        partial["reviewed_sources"] = [row for row in partial["reviewed_sources"]
                                       if row["path"] not in {REBINDER, G9_VALIDATOR}]
        self.register(name, old, partial)
        self.check(name)

        for defect in ("production_authorized", "live_evidence_required"):
            broken = copy.deepcopy(partial)
            broken["reviewed_sources"][-1][defect] = not broken["reviewed_sources"][-1][defect]
            self.register(name, old, broken)
            with self.subTest(defect=defect), self.assertRaises(SystemExit):
                self.check(name)

        self.changed.remove(WF)
        self.register(name, old, partial)
        with self.assertRaises(SystemExit):
            self.check(name)

    def test_exact_workflow_review_rejects_unreviewed_source(self):
        name, old, new = self.review_document(ci=True)
        self.check(name)
        broken = copy.deepcopy(new)
        broken["reviewed_sources"][-1]["production_authorized"] = True
        self.register(name, old, broken)
        with self.assertRaises(SystemExit):
            self.check(name)

    def test_g9_archive_successors_are_exact_and_non_authorizing(self):
        import runpy
        admitted = runpy.run_path(str(ROOT / "tools/feature007_g9_reviewed_workflow.py"))["admitted"]
        archive = json.loads((ROOT / G9_ARCHIVE).read_text(encoding="utf-8"))
        for path in (WF, G9_VALIDATOR):
            row, = [x for x in archive["evidence_integrity"]
                    if x["path"] == path]
            current = (ROOT / path).read_bytes()
            with self.subTest(path=path):
                self.assertTrue(admitted(ROOT, path, row["sha256"], row["bytes"], current))
                self.assertFalse(admitted(ROOT, path, "0" * 64, row["bytes"], current))
                self.assertFalse(admitted(ROOT, path, row["sha256"], row["bytes"] + 1, current))
                self.assertFalse(admitted(ROOT, path, row["sha256"], row["bytes"], current + b"#tampered"))
                self.assertFalse(admitted(ROOT, path + ".other", row["sha256"], row["bytes"], current))

    def test_final_validator_and_fingerprint_audit_share_g6_g9_proofs(self):
        import runpy
        validate = runpy.run_path(str(ROOT / VALIDATOR))["matches_immutable_delivery_source"]
        review = runpy.run_path(str(ROOT / REBINDER))["reviewed_ci_successor"]
        for manifest, group, paths in (
            (G6_ARCHIVE, "workflow_paths", (WF,)),
            (G9_ARCHIVE, "evidence_integrity", (WF, G9_VALIDATOR)),
        ):
            rows = json.loads((ROOT / manifest).read_text(encoding="utf-8"))[group]
            for path in paths:
                row, = [r for r in rows if r["path"] == path]
                raw = (ROOT / path).read_bytes()
                with self.subTest(manifest=manifest, path=path):
                    self.assertTrue(review(ROOT, path, row["sha256"], row["bytes"], raw))
                    self.assertTrue(validate(ROOT, path, row["sha256"], row["bytes"]))
                    self.assertFalse(validate(ROOT, path, "0" * 64, row["bytes"]))
                    self.assertFalse(validate(ROOT, path, row["sha256"], row["bytes"] + 1))
                    self.assertFalse(review(ROOT, path, row["sha256"], row["bytes"],
                                            raw + b"#tampered"))

    def test_rebind_verifier_accepts_only_exact_certified_file(self):
        import subprocess
        self.base[REBINDER] = subprocess.check_output(
            ["git", "show", "3b6133c38bfe9313329174aa85ed0e65b3044dc8:" + REBINDER],
            cwd=ROOT,
        )
        self.current[REBINDER] = (ROOT / REBINDER).read_bytes()
        self.check(REBINDER)
        self.current[REBINDER] += b"\n# unreviewed G9 source change"
        with self.assertRaises(SystemExit):
            self.check(REBINDER)

    def test_diagnostic_change_cannot_remove_assertion(self):
        old = b'        self.assertEqual(report["drift_count"], 0)\n'
        new = (
            b'        self.assertEqual(report["drift_count"], 0, '
            b'"Unreviewed exact-source delivery drift: " + '
            b'json.dumps([{"manifest": row["manifest"], '
            b'"paths": row["drift_paths"]} for row in report["results"] '
            b'if row["drift_paths"]], sort_keys=True))\n'
        )
        self.register(DIAGNOSTIC, old, new)
        self.check(DIAGNOSTIC)
        self.current[DIAGNOSTIC] = new.replace(b'drift_count', b'drift_total')
        with self.assertRaises(SystemExit):
            self.check(DIAGNOSTIC)


class ArchiveWitnessRegression(unittest.TestCase):
    def test_cached_witness_revalidates_bytes_and_reachability(self):
        import runpy
        import subprocess
        import tempfile
        from unittest.mock import patch
        helper = runpy.run_path(str(ROOT / VALIDATOR))["matches_archived_git_bytes"]
        cache = helper.__globals__["_ARCHIVE_WITNESSES"]
        with tempfile.TemporaryDirectory(prefix="archive-witness-") as tmp:
            repo = Path(tmp)
            def git(*args):
                return subprocess.check_output(["git", *args], cwd=repo, stderr=subprocess.DEVNULL).decode().strip()
            git("init", "-q", "-b", "fixture")
            git("config", "user.name", "Fixture")
            git("config", "user.email", "fixture@example.invalid")
            path = "sample.txt"
            original = b"historic source bytes for test"
            current = b"current source bytes for test"
            (repo / path).write_bytes(original)
            git("add", path)
            git("commit", "-qm", "archive")
            old = git("rev-parse", "HEAD")
            (repo / path).write_bytes(current)
            git("commit", "-qam", "current")
            sha = hashlib.sha256(original).hexdigest()
            key = (str(repo.resolve()), path, sha, len(original))
            self.assertTrue(helper(repo, path, current, sha, len(original)))
            self.assertEqual(cache[key], old)
            with patch.object(subprocess, "check_output", wraps=subprocess.check_output) as observed:
                self.assertTrue(helper(repo, path, current, sha, len(original)))
                self.assertFalse(any(call.args[0][1] == "log" for call in observed.call_args_list))
            self.assertFalse(helper(repo, path, current, "0" * 64, len(original)))
            self.assertFalse(helper(repo, path, current, sha, len(original) + 1))
            self.assertFalse(helper(repo, path, original, sha, len(original)))
            cache[key] = git("rev-parse", "HEAD")
            self.assertTrue(helper(repo, path, current, sha, len(original)))
            self.assertEqual(cache[key], old)
            git("checkout", "--orphan", "unrelated")
            git("rm", "-f", path)
            (repo / path).write_bytes(current)
            git("add", path)
            git("commit", "-qm", "unrelated root")
            git("branch", "-D", "fixture")
            self.assertFalse(helper(repo, path, current, sha, len(original)))
            self.assertNotIn(key, cache)


if __name__ == "__main__":
    unittest.main()
