import unittest
from types import SimpleNamespace
from unittest.mock import Mock,patch
import host_cli_identity as h
import host_cli_candidate as cli

class Tests(unittest.TestCase):
    def setUp(self):
        self.uuid='0384b6ce-4004-4b4e-b701-7d77cb6f6ff0'
        self.site=('all-royal-egypt','production','hosting-2',self.uuid,'https://www.allroyalegypt.com','/fixture')
        self.target='all-royal-egypt:production'
        self.v=SimpleNamespace(HOSTING2={},host2_fixed_probe=Mock(return_value=dict(identity_pinned=True,ssh_authenticated=True,fixed_diagnostic_shell_verified=True)))
        self.m=SimpleNamespace(SITES=[self.site],load_v144=Mock(return_value=self.v),central_registry=Mock(return_value={self.target:{}}),
            POLICY='fixture',trusted=Mock(return_value=b'{"contract":"mad4b.native-vps-operator.v1"}'),
            remote=Mock(return_value={}),validate=Mock(return_value=dict(host_write_authorized=False,host_company_binding_readonly_verified=True)))
    def test_fixed_read(self):
        r=h.inspect_identity(self.target,self.uuid,self.m)
        self.assertFalse(r['write_authorized']);self.assertFalse(r['execution_authorized'])
        self.m.remote.assert_called_once_with({},self.site)
    def test_wrong_site(self):
        with self.assertRaises(ValueError):h.inspect_identity(self.target,'11111111-1111-4111-8111-111111111111',self.m)
        self.m.remote.assert_not_called()
    def test_wrong_environment(self):
        with self.assertRaises(ValueError):h.inspect_identity('all-royal-egypt:staging',self.uuid,self.m)
        self.m.remote.assert_not_called()
    def test_unverified_host(self):
        self.v.host2_fixed_probe.return_value={}
        with self.assertRaises(ValueError):h.inspect_identity(self.target,self.uuid,self.m)
        self.m.remote.assert_not_called()
    def test_bad_original_result(self):
        self.m.validate.return_value={'host_write_authorized':True}
        with self.assertRaises(ValueError):h.inspect_identity(self.target,self.uuid,self.m)
    def test_no_generic_commands_added(self):
        self.assertNotIn(('shell',),cli.COMMANDS);self.assertNotIn(('sql',),cli.COMMANDS)
        self.assertEqual(cli.main(['external-identity',self.target,self.uuid,'extra']),64)
        self.assertEqual(cli.main(['execution-targets','extra']),64)
if __name__=='__main__':unittest.main()
