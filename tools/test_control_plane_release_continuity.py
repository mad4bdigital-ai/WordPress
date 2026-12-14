import hashlib
import json
import subprocess
import unittest
from tools.control_plane_release_continuity import TAG, POINTER, LEGACY, PREFIX, release_debt

REPO = "example/WordPress"
OLD = "a" * 40
HEAD = "b" * 40
ARCHIVE = "mad4b-site-control-plane-" + OLD + ".zip"


def fixture():
    package = b"exact package"
    common = dict(repository=REPO, release_tag=TAG, source_commit_sha=OLD,
                  release_verdict_success=True, release_root_trust_verified=True,
                  published_from_master=True, release_verdict_run_id=123)
    manifest = dict(common, contract="mad4b.control-plane-update-channel.v1",
                    archive_sha256=hashlib.sha256(package).hexdigest(), size_bytes=len(package),
                    package_url=f"https://github.com/{REPO}/releases/download/{TAG}/{ARCHIVE}")
    raw = json.dumps(manifest).encode()
    name = PREFIX + OLD + ".json"
    pointer = dict(common, contract="mad4b.control-plane-update-pointer.v1",
                   manifest_asset=name, manifest_sha256=hashlib.sha256(raw).hexdigest())
    return {POINTER: json.dumps(pointer).encode(), name: raw, LEGACY: raw, ARCHIVE: package}


class ReleaseContinuityTests(unittest.TestCase):
    def observe(self, assets, paths="", divergent=False):
        def fetch(name):
            if name not in assets:
                raise FileNotFoundError(name)
            return assets[name]
        def git(*args):
            if args[0] == "merge-base":
                self.assertEqual(args, ("merge-base", "--is-ancestor", OLD, HEAD))
                if divergent:
                    raise subprocess.CalledProcessError(1, args)
                return ""
            self.assertEqual(args, ("diff", "--no-renames", "--name-only", "-z", OLD, HEAD))
            return paths
        return release_debt(REPO, HEAD, fetch, git)

    def test_unpublished_runtime_survives_unrelated_merge(self):
        path = "wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php"
        result = self.observe(fixture(), path + "\0commerce.php\0")
        self.assertEqual(result["paths"], ["commerce.php", path])
        self.assertEqual(result["published_source"], OLD)
        self.assertFalse(result["force_full"])

    def test_no_change_has_no_debt(self):
        self.assertEqual(self.observe(fixture())["paths"], [])

    def test_missing_pointer_requires_full(self):
        assets = fixture()
        del assets[POINTER]
        self.assertTrue(self.observe(assets)["force_full"])

    def test_corrupt_manifest_requires_full(self):
        assets = fixture()
        assets[PREFIX + OLD + ".json"] = b"{}"
        self.assertTrue(self.observe(assets)["force_full"])

    def test_partial_stable_publication_requires_full(self):
        assets = fixture()
        assets[LEGACY] = b"old manifest"
        self.assertTrue(self.observe(assets)["force_full"])

    def test_corrupt_archive_requires_full(self):
        assets = fixture()
        assets[ARCHIVE] = b"wrong archive"
        self.assertTrue(self.observe(assets)["force_full"])

    def test_nonancestor_requires_full(self):
        self.assertTrue(self.observe(fixture(), divergent=True)["force_full"])

    def test_unverified_pointer_requires_full(self):
        assets = fixture()
        pointer = json.loads(assets[POINTER])
        pointer["release_verdict_success"] = False
        assets[POINTER] = json.dumps(pointer).encode()
        self.assertTrue(self.observe(assets)["force_full"])
