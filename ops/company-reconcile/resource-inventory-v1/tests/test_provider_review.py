import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from test_compare import ReadonlyInventory
from compare import plan
from provider_review import project,observe
class CapabilityJoin(unittest.TestCase):
 def setUp(self):
  self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1','stages':{'functional':['plugin_activation','eligible_content_manifest']},'check_dependencies':{'eligible_content_manifest':['plugin_activation']}}
  a=ReadonlyInventory().fixture();b=dict(a,origin='https://staging.example.test',site_uuid='target')
  self.report=plan(a,b,self.policy,'target',b['origin'])
  self.native={'origin':a['origin'],'site_uuid':a['site_uuid'],'enrolled':True,'checks':{}}
  for name in ('plugin_activation','eligible_content_manifest'):
   self.native['checks'][name]={'contract':'mad4b.company-repair.dynamic-discovery.v1','check':name,'state':'NO_TRUSTED_PROVIDER_DECLARES_REPAIR_SUPPORT','candidate_count':0,'candidates':[],'selected':None,'capability_fingerprint':'a'*64,'native_305_issued':False,'grant_issued':False,'ready_for_first_mutation':False}
 def candidate(self,name='eligible_content_manifest'):
  c={'operation':'content.write','provider':'native-content','resource_types':['wordpress.post'],'supported_checks':[name],'resource_scope':'exact_site_resource','resource_resolver_contract':'mad4b.company-repair.resource-resolver.v2','resource_resolution_read_only':True,'writes_allowed_by_discovery':False,'requires_original_305':True,'requires_fresh_signed_312':True,'requires_exact_313':True}
  self.native['checks'][name].update(candidate_count=1,candidates=[c],selected=c,state='EXACT_CAPABILITY_DISCOVERED')
  return c
 def test_native_declaration_not_permission(self):
  self.candidate();r=project(self.report,self.policy,self.native);self.assertFalse(r['authorizing']);self.assertFalse(r['checks'][1]['write_ready']);self.assertEqual(r['checks'][1]['next_step'],'EXACT_RESOURCE_AND_SCOPED_PREFLIGHT_REQUIRED')
 def test_change_propagates_dependencies(self):
  r=project(self.report,self.policy,self.native)
  self.assertEqual(project(self.report,self.policy,self.native,r['baseline'])['reinspection_order'],[])
  self.native['checks']['plugin_activation']['capability_fingerprint']='b'*64
  self.assertEqual(project(self.report,self.policy,self.native,r['baseline'])['reinspection_order'],['plugin_activation','eligible_content_manifest'])
 def test_scope_mismatch(self):
  self.native['site_uuid']='foreign'
  with self.assertRaises(ValueError):project(self.report,self.policy,self.native)
 def test_false_authority_and_wrong_type_fail(self):
  c=self.candidate();c['writes_allowed_by_discovery']=True
  with self.assertRaises(ValueError):project(self.report,self.policy,self.native)
 def test_ambiguous_provider_not_selected(self):
  c=self.candidate();d=dict(c,operation='other.write')
  self.native['checks']['eligible_content_manifest'].update(candidate_count=2,candidates=[c,d],selected=None,state='MULTIPLE_PROVIDERS_NEED_EXPLICIT_GOVERNED_RESOLUTION')
  r=project(self.report,self.policy,self.native);self.assertEqual(r['checks'][1]['next_step'],'GOVERNED_PROVIDER_SELECTION_REQUIRED')
 def test_missing_check_not_equivalent_to_empty(self):
  del self.native['checks']['plugin_activation']
  with self.assertRaises(ValueError):project(self.report,self.policy,self.native)
if __name__=='__main__':unittest.main()
