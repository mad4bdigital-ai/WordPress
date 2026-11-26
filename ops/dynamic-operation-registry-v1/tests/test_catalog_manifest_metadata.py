import unittest
import catalog_observation as c
import registry as r
class CatalogMetadata(unittest.TestCase):
    def test_typed_manifest_projected_without_execution(self):
        m={'provider':'fixture','version':1,'operation_id':r.BACKUP_OPERATION,
           'resource_kind':'database_backup','target_scope':'database','source_family':r.DATABASE_FAMILY,
           'plan_contract':r.BACKUP_PLAN,'command':{'format':r.DATABASE_FORMAT},'execution_enabled':False}
        idx=type('Fixture',(),{'manifests':{r.BACKUP_OPERATION:m}})()
        doc=c.observe(idx);row=doc['operations'][0]['manifest_metadata']
        self.assertEqual(row['manifest_sha256'],r.sha(r.canonical(m)))
        self.assertEqual(row['command_format'],r.DATABASE_FORMAT)
        self.assertFalse(row['execution_enabled'])
        self.assertFalse(doc['authorizing'])
        self.assertFalse(doc['execution_performed'])
    def test_legacy_unknown_is_not_enabled(self):
        m={'provider':'fixture','version':1}
        idx=type('Fixture',(),{'manifests':{'fixture.operation':m}})()
        row=c.observe(idx)['operations'][0]['manifest_metadata']
        self.assertIsNone(row['execution_enabled'])
        self.assertIsNone(row['target_scope'])
        self.assertIsNone(row['command_format'])
    def test_catalog_does_not_invent_missing_operations(self):
        idx=type('Fixture',(),{'manifests':{}})()
        self.assertEqual(c.observe(idx)['operations'],[])

    def test_worker_index_is_observation_not_admission(self):
        m={'provider':'fixture','version':1}
        idx=type('Fixture',(),{'manifests':{'fixture.operation':m,'fixture.other':m}})()
        counts=c.worker_coverage(idx,{'a'*64:'dynamic:fixture.operation','b'*64:'dynamic:fixture.operation'})
        doc=c.observe(idx,counts)
        rows={x['operation_id']:x for x in doc['operations']}
        self.assertEqual(rows['fixture.operation']['worker_index_observation']['indexed_command_count'],2)
        self.assertEqual(rows['fixture.other']['worker_index_observation']['indexed_command_count'],0)
        self.assertFalse(rows['fixture.operation']['worker_index_observation']['authorizing'])
        self.assertNotIn('worker_index_observation',c.observe(idx)['operations'][0])
    def test_unknown_worker_operation_rejected(self):
        idx=type('Fixture',(),{'manifests':{}})()
        with self.assertRaises(ValueError):
            c.worker_coverage(idx,{'a'*64:'dynamic:fixture.operation'})
    def test_invalid_digest_rejected(self):
        idx=type('Fixture',(),{'manifests':{'fixture.operation':{}}})()
        with self.assertRaises(ValueError):
            c.worker_coverage(idx,{'not-a-digest':'dynamic:fixture.operation'})

    def test_central_observation_is_not_grant(self):
        idx=type('Fixture',(),{'manifests':{'fixture.operation':{'provider':'fixture','version':1}}})()
        for state in c.CENTRAL_STATES:
            doc=c.observe(idx,central_states={'fixture.operation':state})
            row=doc['operations'][0]['central305_observation']
            self.assertEqual(row['state'],state)
            self.assertFalse(row['authorizing'])
            self.assertFalse(doc['execution_performed'])
    def test_central_observation_exact_set(self):
        idx=type('Fixture',(),{'manifests':{'fixture.operation':{}}})()
        for data in ({},{'fixture.operation':'ready'},{'fixture.other':'profile_not_registered'}):
            with self.assertRaises(ValueError):
                c.central_coverage(idx,data)

    def test_finalizer_observation_never_authorizes(self):
        idx=type('Fixture',(),{'manifests':{'fixture.operation':{'provider':'fixture','version':1}}})()
        for state in c.FINALIZER_STATES:
            doc=c.observe(idx,finalizer_states={'fixture.operation':state})
            self.assertEqual(doc['operations'][0]['wpcli313_observation']['state'],state)
            self.assertFalse(doc['operations'][0]['wpcli313_observation']['authorizing'])
            self.assertFalse(doc['execution_performed'])
    def test_finalizer_exact_set(self):
        idx=type('Fixture',(),{'manifests':{'fixture.operation':{}}})()
        for data in ({},{'fixture.operation':'ready'},{'fixture.other':'setup_ready'}):
            with self.assertRaises(ValueError):c.finalizer_coverage(idx,data)
    def test_public_pin_presence_only(self):
        idx=type('Fixture',(),{'manifests':{},'host_resource_312_public_key':b'a'*32,
                              'database_312_public_key':None})()
        self.assertEqual(c.trust_pin_observation(idx),{'host_source_312':'public_pin_present',
            'host_anchor_312':'unknown','database_312':'public_pin_absent','independent_313':'unknown'})

    def test_receipt_only_status_is_separate(self):
        self.assertEqual(c.recovery_state({'available':False}),'status_api_unavailable')
        row={'contract':'mad4b.original313.receipt-only-central-finalizer.v1',
             'operation_id':c.RECOVERY_OPERATION,'operational_ready':True,
             'independent_readback_ready':True,'append_only_certificate_ready':True,
             'original_313_certified':False,'original_313_receipt_issued':False,'production_mutation':False}
        self.assertEqual(c.recovery_state(row),'setup_ready')
        self.assertEqual(c.recovery_state(dict(row,append_only_certificate_ready=False)),'setup_not_ready')
        with self.assertRaises(ValueError):c.recovery_state(dict(row,original_313_certified=True))
        with self.assertRaises(ValueError):c.recovery_state(dict(row,operation_id='fixture.other'))
        idx=type('Fixture',(),{'manifests':{c.RECOVERY_OPERATION:{'provider':'fixture','version':1},
            'fixture.other':{'provider':'fixture','version':1}}})()
        rows=c.observe(idx,recovery='setup_ready')['operations']
        self.assertEqual(rows[0]['receipt_recovery313_observation']['state'],'setup_ready')
        self.assertFalse(rows[0]['receipt_recovery313_observation']['authorizing'])
        self.assertNotIn('receipt_recovery313_observation',rows[1])


class CandidateCatalog(unittest.TestCase):
    def setUp(self):
        self.reg=r.Registry.__new__(r.Registry)
        self.reg.manifests={}
        self.candidate={'contract':'mad4b.native-resource-provider-candidate.v1',
            'operation_id':r.BACKUP_OPERATION,'resource_kind':'database_backup','target_scope':'database',
            'plan_contract':r.BACKUP_PLAN,'payload_sha256':'a'*64,'context_sha256':'b'*64,
            'source_sha256':'c'*64,'execution_enabled':False}
    def test_candidate_distinct_from_registry(self):
        doc=c.observe(self.reg,candidates=[self.candidate])
        self.assertEqual(doc['count'],0)
        self.assertEqual(doc['operations'],[])
        row=doc['resource_candidates'][0]
        self.assertEqual(row['registration_state'],'DISCOVERED')
        for key in ('execution_enabled','certified','execution_ready','authorizing'):
            self.assertIs(row[key],False)
        self.assertEqual(self.reg.manifests,{})
    def test_candidate_absence_not_invented(self):
        self.assertNotIn('resource_candidates',c.observe(self.reg))
        self.assertEqual(c.observe(self.reg,candidates=[])['resource_candidates'],[])
    def test_duplicate_candidate_rejected(self):
        with self.assertRaises(ValueError):c.observe(self.reg,candidates=[self.candidate,self.candidate])
    def test_enrolled_collision_rejected(self):
        self.reg.manifests[r.BACKUP_OPERATION]={}
        with self.assertRaises(ValueError):c.candidate_observation(self.reg,[self.candidate])
    def test_execution_enabled_rejected(self):
        with self.assertRaises(ValueError):c.observe(self.reg,candidates=[dict(self.candidate,execution_enabled=True)])
