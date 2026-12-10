"""Runtime preflight regression for native MU migration batches."""
import importlib.util
import subprocess
import unittest
from pathlib import Path
from unittest.mock import patch

MODULE=Path(__file__).resolve().parents[1]/'tools/central_mu_batch_migrate.py'
spec=importlib.util.spec_from_file_location('central_mu_batch_migrate',MODULE)
mod=importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)

class BatchRuntimeTests(unittest.TestCase):
    def test_retries_transient_wpcli_busy(self):
        with patch.object(mod.subprocess,'run',side_effect=[
            subprocess.CompletedProcess([],75,'','STAGING_WPCLI_BUSY'),
            subprocess.CompletedProcess([],0,'BOOT_PASS',''),
        ]) as execute, patch.object(mod.time,'sleep') as sleep:
            self.assertEqual(mod.run(['wp','eval','x']),'BOOT_PASS')
            self.assertEqual(execute.call_count,2)
            sleep.assert_called_once_with(3)

    def test_does_not_retry_php_fatal(self):
        with patch.object(mod.subprocess,'run',return_value=subprocess.CompletedProcess([],1,'','Fatal error')) as execute, patch.object(mod.time,'sleep') as sleep:
            with self.assertRaisesRegex(RuntimeError,'Fatal error'):
                mod.run(['wp','eval','x'])
            execute.assert_called_once()
            sleep.assert_not_called()

    def test_modified_bootstrap_linted_after_append(self):
        import inspect
        source=inspect.getsource(mod.execute)
        append=source.index("with entry.open('a')")
        second_lint=source.index("# Lint the actual modified bootstrap")
        move=source.index("shutil.move(str(mu/name)")
        self.assertLess(append,second_lint)
        self.assertLess(second_lint,move)

    def test_php_user_readability_probe(self):
        with patch.object(mod,'run',return_value='') as execute:
            mod.check_readable_in_php(['faq-settings.php'])
            command=execute.call_args.args[0]
            self.assertEqual(command[:5],['docker','exec','-u','www-data','php-wkgtkzta35wkkgouwt6ruljc'])
            self.assertIn("$p='/var/www/html/wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/faq-settings.php'",command[-1])

if __name__=='__main__':unittest.main()
