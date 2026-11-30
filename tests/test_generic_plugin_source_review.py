import hashlib
import zipfile
import io
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest import mock

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"tools"))
from generic_plugin_source_review import review, build_candidate, SourceReviewError

class GenericSourceReviewTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.repo=Path(self.tmp.name)
        self.git("init","-q")
        self.git("config","user.email","fixture@example.invalid")
        self.git("config","user.name","fixture")
        self.plugin=self.repo/"wp-content/plugins/sample-plugin"
        self.plugin.mkdir(parents=True)
        (self.plugin/"sample-plugin.php").write_text("<?php\n/*\n * Plugin Name: Sample Plugin\n * Version: 1.2.7\n */\n")
        (self.plugin/"part.css").write_text("a{}\n")
        self.commit=self.save()
    def git(self,*args):
        return subprocess.check_output(["git","-C",str(self.repo),*args],text=True).strip()
    def save(self):
        self.git("add","--all")
        self.git("commit","-qm","fixture")
        return self.git("rev-parse","HEAD")
    def test_exact_commit_and_non_authorization(self):
        row=review(self.repo,"sample-plugin",self.commit)
        self.assertEqual(row["source_version"],"1.2.7")
        self.assertEqual(row["file_count"],2)
        for k in ("release_registered","release_certified","installation_authorized","dispatch_performed"):
            self.assertFalse(row[k])
    def test_worktree_changes_not_used_and_new_commit_changes_digest(self):
        old=review(self.repo,"sample-plugin",self.commit)
        (self.plugin/"part.css").write_text("b{}\n")
        self.assertEqual(old,review(self.repo,"sample-plugin",self.commit))
        new=review(self.repo,"sample-plugin",self.save())
        self.assertNotEqual(old["source_tree_sha256"],new["source_tree_sha256"])
        self.assertEqual(old["source_version"],new["source_version"])
    def test_nonstandard_entry_and_ambiguous_headers(self):
        (self.plugin/"sample-plugin.php").rename(self.plugin/"bootstrap.php")
        commit=self.save()
        row,raw=build_candidate(self.repo,"sample-plugin",commit)
        self.assertEqual(row["plugin_file"],"sample-plugin/bootstrap.php")
        self.assertEqual(row["source_entry_path"],"wp-content/plugins/sample-plugin/bootstrap.php")
        with zipfile.ZipFile(io.BytesIO(raw)) as z:
            self.assertIn("sample-plugin/bootstrap.php",z.namelist())
        (self.plugin/"sample-plugin.php").write_bytes((self.plugin/"bootstrap.php").read_bytes())
        with self.assertRaisesRegex(SourceReviewError,"PLUGIN_ENTRY_AMBIGUOUS"):
            review(self.repo,"sample-plugin",self.save())
    def test_missing_plugin_header_is_not_entry(self):
        (self.plugin/"sample-plugin.php").write_text("<?php\n/* Version: 1.2.7 */\n")
        with self.assertRaisesRegex(SourceReviewError,"PLUGIN_ENTRY_MISSING"):
            review(self.repo,"sample-plugin",self.save())
    def test_invalid_slug_and_revision(self):
        for slug,rev in (("../sample-plugin",self.commit),("sample-plugin","HEAD")):
            with self.assertRaises(SourceReviewError):review(self.repo,slug,rev)
    def test_symlink_refused(self):
        (self.plugin/"alias.css").symlink_to("part.css")
        with self.assertRaisesRegex(SourceReviewError,"NON_REGULAR_SOURCE_ENTRY"):
            review(self.repo,"sample-plugin",self.save())
    def test_unregistered_snapshot_remains_review(self):
        folder=self.repo/"review/sample-plugin-1.2.7-source-candidate/source"
        folder.mkdir(parents=True)
        (folder/"sample-plugin.php").write_bytes((self.plugin/"sample-plugin.php").read_bytes())
        r=review(self.repo,"sample-plugin",self.save(),"1.2.7")
        self.assertEqual(r["source_kind"],"review_snapshot")
        self.assertFalse(r["release_registered"])
    def test_build_is_reproducible_and_matches_source(self):
        a, za=build_candidate(self.repo,"sample-plugin",self.commit)
        b, zb=build_candidate(self.repo,"sample-plugin",self.commit)
        self.assertEqual((a,za),(b,zb))
        self.assertEqual(a["archive_sha256"],hashlib.sha256(za).hexdigest())
        self.assertTrue(a["archive_source_match"])
        self.assertFalse(a["installation_authorized"])
        self.assertFalse(a["release_registered"])
        with zipfile.ZipFile(io.BytesIO(za)) as z:
            self.assertEqual(z.namelist(),["sample-plugin/part.css","sample-plugin/sample-plugin.php"])
            self.assertEqual(z.read("sample-plugin/part.css"),b"a{}\n")

    def test_build_stays_bound_to_commit(self):
        a, za=build_candidate(self.repo,"sample-plugin",self.commit)
        (self.plugin/"part.css").write_text("b{}\n")
        self.assertEqual((a,za),build_candidate(self.repo,"sample-plugin",self.commit))
        b, zb=build_candidate(self.repo,"sample-plugin",self.save())
        self.assertNotEqual(a["archive_sha256"],b["archive_sha256"])
        self.assertNotEqual(za,zb)


    def test_review_limit_separate_from_build_limit(self):
        import generic_plugin_source_review as source
        for i in range(3):
            (self.plugin/f"extra-{i}.txt").write_text("fixture")
        commit=self.save()
        # Small fixture exercises the actual distinction without a huge tree.
        with mock.patch.object(source,"REVIEW_MAX_FILES",5):
            self.assertEqual(review(self.repo,"sample-plugin",commit)["file_count"],5)
        # Build's bound is captured by the function default; test the actual
        # internal bounded reader independently of the review policy.
        with self.assertRaisesRegex(SourceReviewError,"SOURCE_TREE_EMPTY_OR_OVERSIZE"):
            source._read_source(self.repo,"sample-plugin",commit,max_files=4)

    def test_native_dfsb_renderer_exact_original_package(self):
        import importlib.util
        root=self.repo/"wp-content/plugins/dynamic-filter-seo-bridge";root.mkdir()
        (root/"dynamic-filter-seo-bridge.php").write_text("<?php\n * Plugin Name: Dynamic Filter SEO Bridge\n * Version: 0.4.16\n define( 'DFSB_VERSION', '0.4.16' );\n")
        (root/"style.css").write_text("a{}")
        commit=self.save()
        record,raw=build_candidate(self.repo,"dynamic-filter-seo-bridge",commit)
        spec=importlib.util.spec_from_file_location("original",Path(__file__).resolve().parents[1]/"tools/dfsb-neutral/build_candidate.py")
        module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
        archive=self.repo/"original.zip";module.build(self.repo,archive,release_review=True)
        self.assertEqual(raw,archive.read_bytes())
        self.assertEqual(record["review_build_profile"],"dfsb_manifest_v1")
        self.assertEqual(len(record["generated_review_entries"]),2)
        self.assertFalse(record["installation_authorized"])
        (root/"style.css").write_text("b{}")
        self.assertEqual((record,raw),build_candidate(self.repo,"dynamic-filter-seo-bridge",commit))
        (root/"build-identity.json").write_text("{}")
        with self.assertRaisesRegex(SourceReviewError,"NATIVE_REVIEW_BUILD_FAILED"):
            build_candidate(self.repo,"dynamic-filter-seo-bridge",self.save())

    def test_router_review_cannot_accept_target_or_call_dispatch(self):
        import mad4b_local_release_router as router
        argv=["router","plugin-source-review","--plugin","sample-plugin","--commit",self.commit,"--target","other:staging"]
        with mock.patch.object(sys,"argv",argv), mock.patch.object(router,"private_stage") as stage:
            with self.assertRaises(router.RouteBlocked):router.main()
            stage.assert_not_called()

if __name__=="__main__":
    unittest.main()
