"""Regression: packaged MU overlays are declarations, not installed providers."""
import pathlib
import tempfile
import subprocess
import unittest
from runtime_release_dependencies import class_observations

class OverlayDeclarationTests(unittest.TestCase):
    def test_missing_provider_stays_unresolved(self):
        with tempfile.TemporaryDirectory() as root:
            repo=pathlib.Path(root)
            def run(*args):
                return subprocess.check_output(['git','-C',str(repo),*args],stderr=subprocess.DEVNULL).decode().strip()
            run('init','-q')
            run('config','user.email','test@example.invalid')
            run('config','user.name','test')
            consumer=repo/'wp-content/mu-plugins/consumer.php'
            consumer.parent.mkdir(parents=True)
            consumer.write_text('<?php\nMAD4B_Absent_Provider::boot();\n')
            run('add','.')
            run('commit','-qm','fixture')
            mu,_=class_observations(repo,run('rev-parse','HEAD'))
            self.assertEqual(len(mu['unresolved']),1)
            self.assertEqual(mu['unresolved'][0]['symbol'],'MAD4B_Absent_Provider')
            self.assertFalse(mu['release_authorized'])

    def test_overlay_definition_is_observed_but_not_installed(self):
        with tempfile.TemporaryDirectory() as root:
            repo=pathlib.Path(root)
            def run(*args):
                return subprocess.check_output(['git','-C',str(repo),*args],stderr=subprocess.DEVNULL).decode().strip()
            run('init','-q')
            run('config','user.email','test@example.invalid')
            run('config','user.name','test')
            overlay=repo/'ops/release/overlays/mu-plugins/router.php'
            overlay.parent.mkdir(parents=True)
            overlay.write_text('<?php\nfinal class MAD4B_Test_Overlay_Provider {}\n')
            consumer=repo/'wp-content/mu-plugins/consumer.php'
            consumer.parent.mkdir(parents=True)
            consumer.write_text('<?php\nMAD4B_Test_Overlay_Provider::boot();\n')
            run('add','.')
            run('commit','-qm','fixture')
            mu,plugins=class_observations(repo,run('rev-parse','HEAD'))
            ref=next(r for r in mu['references'] if r['symbol']=='MAD4B_Test_Overlay_Provider')
            self.assertEqual(ref['state'],'DECLARATION_OBSERVED')
            self.assertEqual(ref['declaration_paths'],['ops/release/overlays/mu-plugins/router.php'])
            self.assertTrue(ref['overlay_only'])
            self.assertFalse(mu['overlay_declarations_are_installed'])
            self.assertFalse(mu['release_authorized'])

if __name__=='__main__':
    unittest.main()
