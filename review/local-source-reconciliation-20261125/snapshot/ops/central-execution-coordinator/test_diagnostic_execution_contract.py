import unittest,sys
sys.path.insert(0,'/opt/mad4b-company-transport')
from diagnostic_execution_contract import envelope,mcp_inspect,release_review
class ContractTests(unittest.TestCase):
 def test_read_success_not_authorization(self):
  x=mcp_inspect({'target':'tours-central:staging','transport':'local_docker','state':'MCP_CONNECTED_WITH_TOOLS','initialize_pass':True,'tools_list_pass':True,'read_tool_pass':True});self.assertTrue(x['checks']['read_tool_pass']);self.assertFalse(x['write_authorization_conferred'])
 def test_denial_preserved(self):
  x=mcp_inspect({'target':'hosting-2:production','transport':'pinned_ssh','state':'MCP_CONNECTED_WITH_TOOLS','initialize_pass':True,'tools_list_pass':True,'read_tool_pass':False,'read_tool_error':'WORDPRESS_PERMISSION_DENIED'});self.assertEqual(x['blockers'],['WORDPRESS_PERMISSION_DENIED']);self.assertFalse(x['checks']['read_tool_pass'])
 def test_failure_stage(self):
  x=mcp_inspect({'target':'tours-central:staging','transport':'local_docker','state':'MCP_INITIALIZE_TIMEOUT','initialize_pass':False,'tools_list_pass':False,'diagnostic_failure':{'phase':'initialize','code':'MCP_INITIALIZE_TIMEOUT'}});self.assertEqual(x['phase'],'initialize');self.assertEqual(x['blockers'],['MCP_INITIALIZE_TIMEOUT'])
 def test_release_blocked(self):
  x=release_review({'site':'are','selection_matches':False,'original_router':{'state':'blocked','code':'local_git_head_drift'}});self.assertFalse(x['checks']['source_integrity_passed']);self.assertEqual(x['blockers'],['local_git_head_drift'])
 def test_release_source_is_not_install(self):
  x=release_review({'site':'etg','selection_matches':True,'original_router':{'state':'observed','plan':{'source_integrity_passed':True,'release_certified':False,'eligible_to_install_on_site':False,'blockers':['owner_intent_required']}}});self.assertTrue(x['checks']['source_integrity_passed']);self.assertFalse(x['checks']['eligible_to_install_on_site']);self.assertFalse(x['independent_receipt_issued'])
 def test_reject_invalid_scope(self):
  with self.assertRaises(ValueError):envelope(operation='x',target='x',environment='unknown',transport='x',phase='x',state='x',checks={})
if __name__=='__main__':unittest.main()
