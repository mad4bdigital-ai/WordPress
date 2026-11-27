import copy,json,sys,unittest
from pathlib import Path
from unittest.mock import Mock
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'router-integration'))
import database_release_readiness as d

class ReleaseReadiness(unittest.TestCase):
    def setUp(self):
        self.candidate=b'candidate';self.before=b'live'
        self.manifest={'single_file_release':{'source':d.SOURCE,'target':'router.py',
            'sha256':d.sha(self.candidate),'expected_before_sha256':d.sha(self.before),
            'requires_existing_owner_claim':True}}
        self.catalog={'owners':{'router-owner':{'target_root':str(d.LIVE.parent),
            'file_claims':[{'source':d.SOURCE,'target':'router.py'}]}}}
        self.router=Mock()
        self.router.registered_target.return_value=True
        self.router.authority.return_value='VERIFIED'
        self.registry={};self.policy={'targets':{},'allowed_read_operations':[]}
        for env,lane in [('staging','hostinger_pinned_read'),('production','cross_ssh_wpcli')]:
            target='fixture:'+env
            self.registry[target]={'company':'fixture','environment':env,'site_uuid':env,'origin':'https://'+env+'.test'}
            self.policy['targets'][target]={'environment':env,'site_uuid':env,'canonical_origin':'https://'+env+'.test',
                                          'preferences':[lane],'providers':{lane:{}}}
    def test_exact_claim_not_authorization(self):
        r=d.release_review(self.manifest,self.candidate,self.before,self.catalog)
        self.assertTrue(r['owner_claim_verified'])
        self.assertFalse(r['release_authorized'])
    def test_missing_owner(self):
        r=d.release_review(self.manifest,self.candidate,self.before,{'owners':{}})
        self.assertFalse(r['owner_claim_verified'])
    def test_live_drift(self):
        self.assertEqual(d.release_review(self.manifest,self.candidate,b'other',self.catalog)['state'],'LIVE_PREIMAGE_DRIFT')
    def test_same_policy_in_both_envs(self):
        before=copy.deepcopy(self.policy)
        rows=d.policy_review(self.registry,self.router,self.policy,'a'*64)
        self.assertEqual({r['state'] for r in rows},{'DATABASE_POLICY_ADMISSION_REQUIRED'})
        self.assertEqual(rows[0]['proposed_operation_binding'],rows[1]['proposed_operation_binding'])
        self.assertEqual(self.policy,before)
    def test_denied_scope_not_proposed(self):
        self.router.authority.return_value='AUTHORITY_DENIED'
        rows=d.policy_review(self.registry,self.router,self.policy,'a'*64)
        self.assertTrue(all('proposed_operation_binding' not in r for r in rows))
    def test_read_only_never_cross(self):
        self.policy['targets']['fixture:production']['read_only_hostinger_binding']=True
        rows=d.policy_review(self.registry,self.router,self.policy,'a'*64)
        self.assertEqual(next(r for r in rows if r['environment']=='production')['state'],'NO_REGISTERED_REMOTE_PROVIDER')
    def test_existing_policy_match(self):
        self.policy['allowed_read_operations']=[d.OP]
        for scope in self.policy['targets'].values():
            scope['database_schema_inventory_read']={'operation':d.OP,'enabled':True,'probe_sha256':'a'*64}
        self.assertEqual({r['state'] for r in d.policy_review(self.registry,self.router,self.policy,'a'*64)},
                         {'DATABASE_POLICY_PRESENT'})

    def test_local_runtime_not_reported_as_missing_remote_registration(self):
        key='fixture:production'
        self.policy['targets'].pop(key)
        scope={'allow_operator':True}
        binding={'site_uuid':'production','canonical_origin':'https://production.test',
                 'target_container':'fixture'}
        rows=d.policy_review(self.registry,self.router,self.policy,'a'*64,
                             host_policy={'revoked':False,'scopes':{key:scope}},
                             local_bindings={key:binding})
        row=next(r for r in rows if r['target']==key)
        self.assertEqual(row['state'],'ORIGINAL_LOCAL_PROVIDER_REGISTERED')
        self.assertNotIn('proposed_operation_binding',row)
        self.assertEqual(row['providers'],['original_local_wpcli'])

    def test_resource_binding_is_independent_of_database_binding(self):
        key='fixture:production'
        self.policy['targets'][key].update(read_only_hostinger_binding=True,preferences=['hostinger_pinned_read'],providers={'hostinger_pinned_read':{}})
        self.policy['allowed_read_operations']=[d.OP]
        self.policy['targets'][key]['database_schema_inventory_read']={'operation':d.OP,'enabled':True,'probe_sha256':'a'*64}
        before=copy.deepcopy(self.policy)
        rows=d.resource_policy_review(self.registry,self.router,self.policy,'b'*64,host_policy={'scopes':{}},local_bindings={})
        row=next(r for r in rows if r['target']==key)
        self.assertEqual(row['state'],'RESOURCE_POLICY_ADMISSION_REQUIRED')
        self.assertEqual(row['proposed_operation_binding']['operation'],d.RESOURCE_OP)
        self.assertEqual(self.policy,before)
        self.assertFalse(row['authorizing'])
    def test_resource_scope_mismatch_has_no_proposal(self):
        self.policy['targets']['fixture:production']['site_uuid']='foreign'
        rows=d.resource_policy_review(self.registry,self.router,self.policy,'b'*64,host_policy={'scopes':{}},local_bindings={})
        row=next(r for r in rows if r['environment']=='production')
        self.assertEqual(row['state'],'ORIGINAL_TARGET_NOT_MATCHED')
        self.assertNotIn('proposed_operation_binding',row)
