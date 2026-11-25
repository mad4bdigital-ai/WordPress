"""No signed authority is simulated; all paths are isolated fixture files."""
import unittest
import native_host_source_ownership as owner
import host_source_create_contract as create
import test_host_source_lifecycle_review as fixtures

class CreateContract(fixtures.LifecycleReview):
    def candidate(self,*rows):
        return create.create_candidate(self.catalog,self.commit,'native-test',list(rows))
    def test_create_plan_bound_absence_no_execution(self):
        p=self.candidate(self.row('new.py'))
        self.assertEqual(p['files'][0]['expected_before'],{'state':'ABSENT'})
        self.assertEqual(p['files'][0]['mode'],0o600)
        self.assertFalse(p['execution_enabled'])
        self.assertFalse(p['publication_authorized'])
        create.verify_candidate(p,self.catalog)
        self.assertFalse((self.target/'new.py').exists())
    def test_existing_v1_cannot_consume_new_contract(self):
        with self.assertRaises(owner.HostSourceDenied):
            owner.verify_host_plan(self.candidate(self.row('new.py')),self.catalog)
    def test_appearing_file_blocks_candidate(self):
        p=self.candidate(self.row('new.py'))
        (self.target/'new.py').write_text('other')
        with self.assertRaisesRegex(ValueError,'EXACT_CLAIM_AND_ABSENCE'):create.verify_candidate(p,self.catalog)
    def test_owner_claim_required(self):
        with self.assertRaisesRegex(ValueError,'EXACT_CLAIM'):self.candidate(self.row('probe.php'))
    def test_plan_tamper_denied(self):
        p=self.candidate(self.row('new.py'));p['files'][0]['mode']=0o777
        with self.assertRaisesRegex(ValueError,'CREATE_PLAN_DRIFT'):create.verify_candidate(p,self.catalog)
    def test_existing_target_is_not_create(self):
        with self.assertRaisesRegex(ValueError,'EXACT_CLAIM'):self.candidate(self.row('old.py'))
    def test_catalog_drift_denied(self):
        p=self.candidate(self.row('new.py'))
        self.catalog['owners']['native-test']['locks'].append('/run/lock/mad4b-native-fixture2.lock')
        with self.assertRaisesRegex(ValueError,'CREATE_PLAN_DRIFT'):create.verify_candidate(p,self.catalog)
