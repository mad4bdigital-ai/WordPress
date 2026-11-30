import sys,unittest
from pathlib import Path
from unittest.mock import Mock
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'router-integration'))
import prepare_original_release as p
import database_release_readiness as d

class OriginalReleaseHandoff(unittest.TestCase):
    def setUp(self):
        self.candidate=b'candidate';self.live=b'live'
        self.manifest={'single_file_release':{'source':d.SOURCE,'target':'router.py',
            'sha256':d.sha(self.candidate),'expected_before_sha256':d.sha(self.live),
            'requires_existing_owner_claim':True}}
        self.catalog={'git_root':'/fixture','owners':{'router':{'target_root':str(d.LIVE.parent),
            'file_claims':[{'source':d.SOURCE,'target':'router.py'}]}}}
        self.setup={'state':'SETUP_GATES_PRESENT_NEEDS_SIGNED_JOB','blockers':[]}
        self.owner=Mock(REQUEST='original-request')
        self.owner.git_blob.return_value=self.candidate
        self.owner.create_host_plan.return_value={'publication_authorized':False,
                                                 'files':[{'source_sha256':d.sha(self.candidate)}]}
    def go(self):
        return p.prepare(self.manifest,self.candidate,self.live,self.catalog,self.setup,'a'*40,self.owner)
    def test_exact_request_to_original(self):
        r=self.go()
        self.assertEqual(r['state'],'ORIGINAL_PLAN_PREPARED_NEEDS_SIGNED_JOB')
        self.assertFalse(r['publication_authorized'])
        request=self.owner.create_host_plan.call_args.args[0]
        self.assertEqual(request['git_commit'],'a'*40)
        self.assertEqual(request['files'][0]['source'],d.SOURCE)
        self.owner.verify_host_plan.assert_called_once()
    def test_both_blockers_no_plan(self):
        self.catalog['owners']={}
        self.setup={'state':'HOLD','blockers':['original305_wp_host_provider_active']}
        r=self.go()
        self.assertEqual(len(r['blockers']),2)
        self.assertIsNone(r['plan'])
        self.owner.create_host_plan.assert_not_called()
    def test_source_blob_drift(self):
        self.owner.git_blob.return_value=b'other'
        with self.assertRaisesRegex(ValueError,'GIT_BLOB_MISMATCH'):self.go()
        self.owner.create_host_plan.assert_not_called()
    def test_preimage_drift(self):
        self.live=b'drift'
        self.assertIn('ROUTER_LIVE_PREIMAGE_CHANGED',self.go()['blockers'])
        self.owner.create_host_plan.assert_not_called()
    def test_already_installed(self):
        self.live=self.candidate
        self.assertEqual(self.go()['state'],'ALREADY_INSTALLED')
        self.owner.create_host_plan.assert_not_called()
