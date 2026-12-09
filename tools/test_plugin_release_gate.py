import importlib.util
import json
import os
import subprocess
import pathlib
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("plugin_release_gate", pathlib.Path(__file__).with_name("plugin_release_gate.py"))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

def fixture_run(root, *args, check=True):
    # Disposable repositories must never inherit the caller's repository,
    # index, worktree, object directory or injected Git configuration.
    env = {key: value for key, value in os.environ.items()
           if not key.startswith("GIT_")}
    env.update(GIT_CONFIG_NOSYSTEM="1", GIT_CONFIG_GLOBAL=os.devnull)
    return subprocess.run(args, cwd=root, check=check, text=True,
                          capture_output=True, env=env)


class PluginReleaseGateTests(unittest.TestCase):
    def test_numeric_versions_only(self):
        self.assertEqual(module.version_from(" * Version: 1.2.3\n"), "1.2.3")
        self.assertIsNone(module.version_from(" * Version: 1.2.3-beta\n"))
    def test_changed_plugin_inventory(self):
        with patch.object(module, "git", return_value="wp-content/plugins/one/main.php\nwp-content/plugins/two/inc/a.php\nwp-content/plugins/archive.zip"):
            self.assertEqual(module.changed_plugins("base", "head"), ["one", "two"])
    def test_reject_same_version(self):
        with patch.object(module, "legacy_compatibility", return_value=None), patch.object(module, "changed_plugins", return_value=["demo"]), patch.object(module, "version", side_effect=[("1.0.0", "a.php"), ("1.0.0", "a.php")]), patch.object(module, "qualify_python_sources", return_value={"state":"PASS","files":[]}):
            self.assertFalse(module.assess("base", "head")["passed"])
    def test_accept_increased_version(self):
        with patch.object(module, "legacy_compatibility", return_value=None), patch.object(module, "changed_plugins", return_value=["demo"]), patch.object(module, "version", side_effect=[("1.0.0", "a.php"), ("1.0.1", "a.php")]), patch.object(module, "qualify_python_sources", return_value={"state":"PASS","files":[]}):
            self.assertTrue(module.assess("base", "head")["passed"])

    def test_preexisting_legacy_source_is_not_packaged(self):
        row = {"id":"old","plugin_subdirectory":"wp-content/plugins/old",
               "review_state":"legacy_retirement_pending","candidate_state":"REVIEW_ONLY_SOURCE_PINNED",
               "replacement_source_id":"neutral","artifact_version":""}
        successor = {"id":"neutral","plugin_subdirectory":"wp-content/plugins/neutral",
                     "review_state":"source_reviewed_artifact_pending"}
        raw = {"contract":"mad4b.cross-plugin-sources.v1","sources":[row,successor]}
        with patch.object(module,"git",return_value=json.dumps(raw)), patch.object(module,"changed_plugins",return_value=["old"]), patch.object(module,"version",return_value=("0.4.0-alpha.13","old.php")), patch.object(module,"qualify_python_sources",return_value={"state":"PASS","files":[]}):
            report = module.assess("base","head")
            self.assertTrue(report["passed"])
            self.assertEqual(report["plugins"],[])
            self.assertFalse(report["legacy_compatibility"][0]["package_eligible"])

    def test_newly_retired_source_does_not_gain_exception(self):
        row = {"id":"old","plugin_subdirectory":"wp-content/plugins/old",
               "review_state":"legacy_retirement_pending","candidate_state":"REVIEW_ONLY_SOURCE_PINNED",
               "replacement_source_id":"neutral"}
        successor = {"id":"neutral","plugin_subdirectory":"wp-content/plugins/neutral",
                     "review_state":"source_reviewed_artifact_pending"}
        def registry(record):
            return json.dumps({"contract":"mad4b.cross-plugin-sources.v1","sources":[record,successor]})
        with patch.object(module,"git",side_effect=[registry({**row,"review_state":"source_reviewed_artifact_pending"}),registry(row)]):
            self.assertIsNone(module.legacy_compatibility("base","head","old"))

    def test_legacy_version_change_is_not_exempt(self):
        with patch.object(module,"changed_plugins",return_value=["old"]), patch.object(module,"version",side_effect=[("1.0.0","a.php"),("1.0.1","a.php")]), patch.object(module,"legacy_compatibility",return_value={"state":"legacy_compatibility_only"}), patch.object(module,"qualify_python_sources",return_value={"state":"PASS","files":[]}):
            self.assertFalse(module.assess("base","head")["passed"])

    def test_sync_owned_versions_not_dependencies(self):
        before = "define('DFSB_VERSION', '1.0.0');\ndefine('DFSB_ASSET_VERSION', '1.0.0');\ndefine('OTHER_VERSION', '9.1.0');\n"
        after = before.replace("DFSB_VERSION', '1.0.0","DFSB_VERSION', '1.0.1")
        result = module.synchronize_release_text(before,after,"1.0.0","1.0.1","1.0.1",module.ENTRY_RELEASE)
        self.assertIn("DFSB_ASSET_VERSION', '1.0.1",result)
        self.assertIn("OTHER_VERSION', '9.1.0",result)
        self.assertEqual(module.synchronize_release_text(before,result,"1.0.0","1.0.1","1.0.1",module.ENTRY_RELEASE),result)

    def test_sync_class_version_and_explicit_labels(self):
        for pattern,text,expected in (
            (module.ENTRY_RELEASE," public const VERSION='1.0.0';"," public const VERSION='1.0.1';"),
            (module.BUILD_RELEASE,"release=1.0.0\ncontract=fixture","release=1.0.1\ncontract=fixture"),
            (module.README_RELEASE,"Current plugin version: **1.0.0**.\nHistorical 1.0.0","Current plugin version: **1.0.1**.\nHistorical 1.0.0"),
            (module.README_RELEASE,"The current numeric source candidate `1.0.0` is reviewed.","The current numeric source candidate `1.0.1` is reviewed.")):
            self.assertEqual(module.synchronize_release_text(text,text,"1.0.0","1.0.0","1.0.1",pattern),expected)

    def test_duplicate_release_metadata_rejected(self):
        with self.assertRaisesRegex(ValueError,"ambiguous release declaration"):
            module.synchronize_release_text("","release=1.0.0\nrelease=1.0.1","1.0.0","1.0.1","1.0.1",module.BUILD_RELEASE)

    def test_real_git_asset_only_change_and_idempotent_sync(self):
        import subprocess, sys, tempfile
        gate = pathlib.Path(__file__).with_name("plugin_release_gate.py").resolve()
        sync = gate.with_name("plugin_auto_version.py")
        with tempfile.TemporaryDirectory() as directory:
            root = pathlib.Path(directory)
            def run(*args, check=True):
                return fixture_run(root,*args,check=check)
            run("git","init","-q")
            run("git","config","user.name","Release fixture")
            run("git","config","user.email","release-fixture@example.invalid")
            plugin=root/"wp-content/plugins/demo"
            plugin.mkdir(parents=True)
            main=plugin/"demo.php"
            main.write_text("<?php\n/**\n * Plugin Name: Demo\n * Version: 1.0.0\n */\ndefine('DEMO_VERSION', '1.0.0');\ndefine('DEMO_ASSET_VERSION', '1.0.0');\ndefine('DEPENDENCY_VERSION', '9.0.0');\n")
            readme=plugin/"README.md"
            readme.write_text("Current plugin version: **1.0.0**.\nHistorical 1.0.0\n")
            build=plugin/"MAD4B-RUNTIME-BUILD.txt"
            build.write_text("release=1.0.0\ncontract=fixture\n")
            asset=plugin/"asset.js"
            asset.write_text("const value = 1;\n")
            run("git","add",".");run("git","commit","-qm","base")
            base=run("git","rev-parse","HEAD").stdout.strip()
            asset.write_text("const value = 2;\n")
            run("git","add",".");run("git","commit","-qm","asset")
            original=main.read_text()
            self.assertNotEqual(run(sys.executable,str(sync),"--base",base,"--check",check=False).returncode,0)
            self.assertEqual(main.read_text(),original)
            run(sys.executable,str(sync),"--base",base,"--apply")
            self.assertIn("Version: 1.0.1",main.read_text())
            self.assertIn("DEMO_ASSET_VERSION', '1.0.1",main.read_text())
            self.assertIn("DEMO_VERSION', '1.0.1",main.read_text())
            self.assertIn("DEPENDENCY_VERSION', '9.0.0",main.read_text())
            self.assertIn("Historical 1.0.0",readme.read_text())
            self.assertIn("Current plugin version: **1.0.1**.",readme.read_text())
            self.assertEqual(build.read_text(),"release=1.0.1\ncontract=fixture\n")
            run(sys.executable,str(sync),"--base",base,"--check")
            run("git","add",".");run("git","commit","-qm","sync")
            run(sys.executable,str(gate),"--base",base,"--head","HEAD","--output",str(root/"manifest.json"))
            self.assertTrue(json.loads((root/"manifest.json").read_text())["passed"])
            main.write_text(main.read_text().replace("DEMO_ASSET_VERSION', '1.0.1","DEMO_ASSET_VERSION', '1.0.0"))
            run("git","add",str(main));run("git","commit","-qm","drift")
            self.assertNotEqual(run(sys.executable,str(gate),"--base",base,"--head","HEAD","--output",str(root/"manifest.json"),check=False).returncode,0)
            self.assertTrue(any("release metadata out of sync" in x for x in json.loads((root/"manifest.json").read_text())["failures"]))

    def test_exact_version_metadata_impact_across_plugin_trees(self):
        import tempfile
        gate = pathlib.Path(__file__).with_name("plugin_release_gate.py").resolve()
        with tempfile.TemporaryDirectory() as directory:
            root = pathlib.Path(directory)
            def run(*args):
                return fixture_run(root, *args)
            run("git", "init", "-q")
            run("git", "config", "user.name", "Impact fixture")
            run("git", "config", "user.email", "impact@example.invalid")
            plugins = root / "wp-content/plugins"
            slugs = ("sample-one", "sample-two")
            files = {}
            for slug in slugs:
                plugin = plugins / slug
                plugin.mkdir(parents=True)
                main = plugin / ("bootstrap.php" if slug == "sample-two" else slug + ".php")
                source = "<?php\n/**\n * Plugin Name: Example\n * Version: 1.2.7\n */\ndefine('EXAMPLE_VERSION', '1.2.7');\ndefine('OTHER_VERSION', '9.0.0');\n"
                source = source.replace("EXAMPLE_VERSION", slug.upper().replace("-", "_") + "_VERSION")
                main.write_text(source)
                (plugin / "README.md").write_text("Current plugin version: **1.2.7**.\n")
                (plugin / "MAD4B-RUNTIME-BUILD.txt").write_text("release=1.2.7\ncontract=fixture\n")
                (plugin / "asset.css").write_text("a{}\n")
                files[slug] = (main, source)
            run("git", "add", ".")
            run("git", "commit", "-qm", "base")
            base = run("git", "rev-parse", "HEAD").stdout.strip()
            for slug, (main, source) in files.items():
                main.write_text(source.replace("1.2.7", "1.2.8"))
                for name in ("README.md", "MAD4B-RUNTIME-BUILD.txt"):
                    path = main.parent / name
                    path.write_text(path.read_text().replace("1.2.7", "1.2.8"))
            run("git", "add", ".")
            run("git", "commit", "-qm", "release")
            def report():
                import sys
                run(sys.executable, str(gate), "--base", base, "--head", "HEAD",
                    "--output", str(root / "report.json"))
                return {row["slug"]: row["change_impact"] for row in
                        json.loads((root / "report.json").read_text())["plugins"]}
            initial = report()
            for slug in slugs:
                self.assertEqual(initial[slug]["classification"], "VERSION_DECLARATIONS_ONLY")
                self.assertEqual(len(initial[slug]["metadata_paths"]), 3)
                self.assertTrue(initial[slug]["review_inheritance_candidate"])
                self.assertTrue(initial[slug]["tests_required"])
                self.assertFalse(initial[slug]["production_authorized"])
            first = files["sample-one"][0]
            first.write_text(first.read_text().replace("'9.0.0'", "'9.0.1'"))
            (files["sample-two"][0].parent / "asset.css").write_text("b{}\n")
            run("git", "add", ".")
            run("git", "commit", "-qm", "functional")
            self.assertTrue(all(row["classification"] == "SOURCE_REVIEW_REQUIRED"
                                for row in report().values()))

    def test_shared_review_symbol_boundary(self):
        import tempfile
        with tempfile.TemporaryDirectory() as directory:
            root = pathlib.Path(directory)
            def run(*args):
                return fixture_run(root, *args).stdout.strip()
            run("git", "init", "-q")
            run("git", "config", "user.name", "Fixture")
            run("git", "config", "user.email", "fixture@example.invalid")
            slug = "accommodation-booking-core"
            path = "wp-content/plugins/" + slug + "/" + slug + ".php"
            main = root / path
            main.parent.mkdir(parents=True)
            before = "<?php\n/**\n * Plugin Name: ABK\n * Version: 1.0.0\n */\nif (!defined('ABK_CORE_VERSION')) define('ABK_CORE_VERSION', '1.0.0');\ndefine('DEPENDENCY_VERSION', '1.0.0');\ndefine('ABK_CORE_ASSET_VERSION', '1.0.0');\n"
            main.write_text(before)
            run("git", "add", "."); run("git", "commit", "-qm", "base")
            base = run("git", "rev-parse", "HEAD")
            # Asset/dependency changes cannot masquerade as a review inheritance.
            main.write_text(before.replace("1.0.0", "1.0.1"))
            run("git", "add", "."); run("git", "commit", "-qm", "all")
            row = module.plugin_change_impact(base, "HEAD", slug, "1.0.0", "1.0.1", path, repo=root)
            self.assertEqual(row["classification"], "VERSION_DECLARATIONS_ONLY")
            self.assertFalse(row["review_inheritance_candidate"])
            self.assertEqual(row["unowned_version_symbols"], ["ABK_CORE_ASSET_VERSION", "DEPENDENCY_VERSION"])
            main.write_text(before.replace("Version: 1.0.0", "Version: 1.0.1").replace("ABK_CORE_VERSION', '1.0.0", "ABK_CORE_VERSION', '1.0.1"))
            run("git", "add", "."); run("git", "commit", "-qm", "owned")
            row = module.plugin_change_impact(base, "HEAD", slug, "1.0.0", "1.0.1", path, repo=root)
            self.assertTrue(row["review_inheritance_candidate"])
            self.assertEqual(row["changed_version_symbols"], ["ABK_CORE_VERSION"])

    def test_nonfunctional_change_classes(self):
        import tempfile, shutil
        with tempfile.TemporaryDirectory() as directory:
            root = pathlib.Path(directory)
            def run(*args):
                return fixture_run(root, *args).stdout.strip()
            run("git", "init", "-q")
            run("git", "config", "user.name", "Fixture")
            run("git", "config", "user.email", "fixture@example.invalid")
            slug = "demo"
            path = "wp-content/plugins/demo/demo.php"
            main = root / path
            main.parent.mkdir(parents=True)
            old = "<?php\n/**\n * Plugin Name: Demo\n * Version: 1.0.0\n */\ndefine('DEMO_VERSION','1.0.0');\n// old comment\necho 1;\n"
            main.write_text(old)
            doc = main.parent / "README.md"
            doc.write_text("Current plugin version: **1.0.0**.\nOld description.\n")
            run("git","add","."); run("git","commit","-qm","base")
            base = run("git","rev-parse","HEAD")
            main.write_text(old.replace("1.0.0","1.0.1"))
            doc.write_text("Current plugin version: **1.0.1**.\nNew description.\n")
            run("git","add","."); run("git","commit","-qm","docs")
            def impact():
                return module.plugin_change_impact(base,"HEAD",slug,"1.0.0","1.0.1",path,repo=root)
            r=impact()
            self.assertEqual(r["classification"],"VERSION_AND_DOCUMENTATION_ONLY")
            self.assertTrue(r["review_inheritance_candidate"])
            self.assertTrue(r["documentation_review_required"])
            self.assertEqual(r["documentation_paths"],["wp-content/plugins/demo/README.md"])
            doc.write_text("Current plugin version: **1.0.0**.\nNew description.\n")
            run("git","add","."); run("git","commit","-qm","stale")
            self.assertFalse(impact()["review_inheritance_candidate"])
            doc.write_text("Current plugin version: **1.0.1**.\nNew description.\n")
            main.write_text(main.read_text().replace("// old comment","// new comment"))
            run("git","add","."); run("git","commit","-qm","comment")
            if shutil.which("php"):
                self.assertEqual(impact()["classification"],"VERSION_AND_PHP_COMMENTS_ONLY")
            self.assertFalse(impact()["review_inheritance_candidate"])
            main.write_text(main.read_text().replace("echo 1;","echo 2;"))
            run("git","add","."); run("git","commit","-qm","functional")
            self.assertEqual(impact()["classification"],"SOURCE_REVIEW_REQUIRED")

    def test_metadata_equivalence_rejects_unrelated_changes(self):
        before = "<?php\n * Version: 1.2.7\ndefine('PLUGIN_VERSION', '1.2.7');\n"
        after = before.replace("1.2.7", "1.2.8")
        self.assertTrue(module.version_metadata_equivalence(before, after,
            "1.2.7", "1.2.8", module.ENTRY_RELEASE, entry=True))
        for altered in (after + "// extra\n", after + "echo '1.2.8';\n",
                        after.replace("define", "other"), after.replace("Version: 1.2.8", "Version: 1.2.9"),
                        after.replace("PLUGIN_VERSION", "DEPENDENCY_VERSION"),
                        after + " * Version: 1.2.8\n"):
            self.assertFalse(module.version_metadata_equivalence(before, altered,
                "1.2.7", "1.2.8", module.ENTRY_RELEASE, entry=True))

    def test_staged_precommit_version_planning(self):
        import subprocess, sys, tempfile
        sync = pathlib.Path(__file__).with_name("plugin_auto_version.py").resolve()
        with tempfile.TemporaryDirectory() as directory:
            root = pathlib.Path(directory)
            def run(*args, check=True):
                return fixture_run(root,*args,check=check)
            run("git","init","-q")
            run("git","config","user.name","Release fixture")
            run("git","config","user.email","release-fixture@example.invalid")
            plugin=root/"wp-content/plugins/demo"
            plugin.mkdir(parents=True)
            main=plugin/"demo.php"
            old="<?php\n/**\n * Plugin Name: Demo\n * Version: 1.0.0\n */\ndefine('DEMO_VERSION', '1.0.0');\n"
            main.write_text(old)
            asset=plugin/"asset.css"
            asset.write_text("body {color: red;}\n")
            run("git","add",".");run("git","commit","-qm","base")
            base=run("git","rev-parse","HEAD").stdout.strip()
            asset.write_text("body {color: blue;}\n")
            run("git","add",str(asset))
            def sync_run(mode, check=True):
                return run(sys.executable,str(sync),"--base",base,"--staged",mode,check=check)
            self.assertNotEqual(sync_run("--check",False).returncode,0)
            self.assertEqual(main.read_text(),old)
            main.write_text(old+"// unstaged edit\n")
            self.assertNotEqual(sync_run("--apply",False).returncode,0)
            self.assertTrue(main.read_text().endswith("// unstaged edit\n"))
            main.write_text(old)
            sync_run("--apply")
            self.assertIn("Version: 1.0.1",main.read_text())
            self.assertNotEqual(sync_run("--check",False).returncode,0)
            run("git","add",str(main))
            sync_run("--check")
            self.assertEqual(run("git","rev-parse","HEAD").stdout.strip(),base)

    def test_tracked_precommit_hook_rejects_and_accepts_staged_candidate(self):
        import shutil, subprocess, sys, tempfile
        source = pathlib.Path(__file__).resolve().parents[1]
        with tempfile.TemporaryDirectory() as directory:
            root = pathlib.Path(directory)
            def run(*args, check=True):
                return fixture_run(root,*args,check=check)
            run("git","init","-q")
            run("git","config","user.name","Release fixture")
            run("git","config","user.email","release-fixture@example.invalid")
            plugin=root/"wp-content/plugins/demo"
            plugin.mkdir(parents=True)
            main=plugin/"demo.php"
            main.write_text("<?php\n/**\n * Plugin Name: Demo\n * Version: 1.0.0\n */\ndefine('DEMO_VERSION', '1.0.0');\n")
            asset=plugin/"asset.js"
            asset.write_text("const value = 1;\n")
            (root/"tools").mkdir()
            for name in ("plugin_auto_version.py","plugin_release_gate.py","release_source_qualification.py"):
                shutil.copy2(source/"tools"/name,root/"tools"/name)
            (root/".githooks").mkdir()
            shutil.copy2(source/".githooks/pre-commit",root/".githooks/pre-commit")
            run("git","add",".");run("git","commit","-qm","base")
            base=run("git","rev-parse","HEAD").stdout.strip()
            run("git","config","core.hooksPath",".githooks")
            asset.write_text("const value = 2;\n")
            run("git","add",str(asset))
            missing=run("git","commit","-qm","asset",check=False)
            self.assertNotEqual(missing.returncode,0)
            self.assertIn("origin/master",missing.stderr)
            run("git","update-ref","refs/remotes/origin/master",base)
            rejected=run("git","commit","-qm","asset",check=False)
            self.assertNotEqual(rejected.returncode,0)
            self.assertIn("synchronization required",rejected.stderr)
            self.assertEqual(run("git","rev-parse","HEAD").stdout.strip(),base)
            self.assertIn("Version: 1.0.0",main.read_text())
            run(sys.executable,"tools/plugin_auto_version.py","--base","refs/remotes/origin/master","--staged","--apply")
            run("git","add",str(main))
            run("git","commit","-qm","asset and release metadata")
            self.assertNotEqual(run("git","rev-parse","HEAD").stdout.strip(),base)
            self.assertIn("Version: 1.0.1",main.read_text())

    def test_disposable_git_fixtures_ignore_outer_repository_environment(self):
        import tempfile
        with tempfile.TemporaryDirectory() as directory:
            outer=pathlib.Path(directory)
            fixture_run(outer,"git","init","-q")
            fixture_run(outer,"git","config","user.name","Outer sentinel")
            fixture_run(outer,"git","config","user.email","sentinel@example.invalid")
            (outer/"sentinel.txt").write_text("preserve")
            fixture_run(outer,"git","add","sentinel.txt")
            fixture_run(outer,"git","commit","-qm","sentinel")
            metadata=outer/".git"
            before={name:(metadata/name).read_bytes() for name in ("HEAD","config","index")}
            ref=fixture_run(outer,"git","rev-parse","HEAD").stdout
            with patch.dict(os.environ,{"GIT_DIR":str(metadata),
                      "GIT_WORK_TREE":str(outer),"GIT_INDEX_FILE":str(metadata/"index"),
                      "GIT_CONFIG_COUNT":"1","GIT_CONFIG_KEY_0":"core.hooksPath",
                      "GIT_CONFIG_VALUE_0":str(outer/"unexpected-hooks")}):
                self.test_real_git_asset_only_change_and_idempotent_sync()
                self.test_staged_precommit_version_planning()
                self.test_tracked_precommit_hook_rejects_and_accepts_staged_candidate()
            self.assertEqual(before,{name:(metadata/name).read_bytes() for name in before})
            self.assertEqual(ref,fixture_run(outer,"git","rev-parse","HEAD").stdout)
            self.assertEqual((outer/"sentinel.txt").read_text(),"preserve")


    def test_python_source_qualification_uses_exact_changed_blobs(self):
        import hashlib
        source = b'value = 1\n'
        with patch.object(module, 'git', return_value='wp-content/plugins/demo/src.py'), \
             patch.object(module.subprocess, 'run', return_value=type('R', (), {'returncode': 0})()), \
             patch.object(module.subprocess, 'check_output', return_value=source):
            result = module.qualify_python_sources('base', 'head', ['demo'])
        self.assertEqual(result['state'], 'PASS')
        self.assertEqual(result['files'][0]['sha256'], hashlib.sha256(source).hexdigest())
        self.assertFalse(result['execution_authorized'])

    def test_python_syntax_failure_blocks_source_qualification(self):
        with patch.object(module, 'git', return_value='wp-content/plugins/demo/src.py'), \
             patch.object(module.subprocess, 'run', return_value=type('R', (), {'returncode': 0})()), \
             patch.object(module.subprocess, 'check_output', return_value=b'def broken(:\n'):
            result = module.qualify_python_sources('base', 'head', ['demo'])
        self.assertEqual(result['state'], 'FAIL')
        self.assertEqual(result['failed_file'], 'wp-content/plugins/demo/src.py')

if __name__ == "__main__":
    unittest.main()
