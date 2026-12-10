import importlib.util
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
from subprocess import CompletedProcess
spec=importlib.util.spec_from_file_location('preflight',Path(__file__).resolve().parents[1]/'tools/central_mu_contract_preflight.py')
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
class ContractPreflightTests(unittest.TestCase):
    def test_read_only_inventory_never_grants_authority(self):
        with tempfile.TemporaryDirectory() as tmp:
            mu=Path(tmp);(mu/'a.php').write_text("<?php add_filter('example','strtoupper');")
            with patch.object(mod.subprocess,'run',return_value=CompletedProcess([],0,'No syntax errors','')):
                result=mod.inspect({'qualification_batches':[{'batch':1,'files':['a.php']}]},mu)
            self.assertEqual(result['lint_pass'],1)
            self.assertEqual(result['files'][0]['static_hooks'][0]['name'],'example')
            self.assertFalse(result['migration_authorized'])
            self.assertEqual(result['files'][0]['behavioral_contract'],'NOT_TESTED')
    def test_container_lint_uses_runtime_path(self):
        with tempfile.TemporaryDirectory() as tmp:
            mu=Path(tmp);(mu/'a.php').write_text('<?php')
            with patch.object(mod.subprocess,'run',return_value=CompletedProcess([],0,'ok','')) as run:
                result=mod.inspect({'qualification_batches':[{'batch':1,'files':['a.php']}]},mu,container='php-container')
            self.assertEqual(run.call_args.args[0],['docker','exec','php-container','php','-l','/var/www/html/wp-content/mu-plugins/a.php'])
            self.assertEqual(result['lint_pass'],1)
if __name__=='__main__':unittest.main()
