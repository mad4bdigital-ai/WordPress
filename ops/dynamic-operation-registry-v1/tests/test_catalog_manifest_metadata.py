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


class ReviewedCandidateSource(unittest.TestCase):
    def setUp(self):
        import os,tempfile
        from pathlib import Path
        if os.geteuid()!=0:
            self.skipTest('root-owned review fixture required')
        parent=Path(__file__).resolve().parent
        try:
            c._review_directory(parent)
        except (OSError,ValueError):
            self.skipTest('protected test directory required')
        self.temp=tempfile.TemporaryDirectory(dir=parent)
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        self.reg=r.Registry.__new__(r.Registry)
        self.reg.manifests={'fixture.operation':{'provider':'fixture','version':1}}
        self.entry=self.root/r.BACKUP_OPERATION
        self.entry.mkdir(mode=0o700)
        source=b'# Archived inert planning source\n'
        plan={'contract':r.BACKUP_PLAN,'target_sha256':'b'*64,'authorizing':False,'mutation_performed':False}
        candidate={'contract':'mad4b.native-resource-provider-candidate.v1',
            'operation_id':r.BACKUP_OPERATION,'resource_kind':'database_backup','target_scope':'database',
            'plan_contract':r.BACKUP_PLAN,'payload_sha256':r.sha(r.canonical(plan)),
            'context_sha256':plan['target_sha256'],'source_sha256':r.sha(source),'execution_enabled':False}
        for name,value in [('candidate-review.json',candidate),('source-qualification.json',self.reg.qualify_resource_candidate(candidate)),('plan-review.json',plan)]:
            f=self.entry/name;f.write_bytes(r.canonical(value));f.chmod(0o600)
        f=self.entry/'planning-source.snapshot';f.write_bytes(source);f.chmod(0o600)

    def test_observed_and_unavailable_are_distinct(self):
        doc=c.with_reviewed_candidates(c.observe(self.reg),self.reg,self.root)
        self.assertEqual(doc['candidate_source_state'],'OBSERVED')
        self.assertEqual(doc['count'],1)
        self.assertEqual(doc['resource_candidates'][0]['registration_state'],'DISCOVERED')
        missing=c.with_reviewed_candidates(doc,self.reg,self.root/'missing')
        self.assertEqual(missing['candidate_source_state'],'UNAVAILABLE')
        self.assertNotIn('resource_candidates',missing)
        self.assertEqual(missing['operations'],doc['operations'])

    def test_changed_source_isolated(self):
        (self.entry/'planning-source.snapshot').write_bytes(b'changed')
        doc=c.with_reviewed_candidates(c.observe(self.reg),self.reg,self.root)
        self.assertEqual(doc['candidate_source_state'],'INVALID_OR_CHANGED')
        self.assertEqual(doc['count'],1)
        self.assertNotIn('resource_candidates',doc)

    def test_writable_or_symlink_file_rejected(self):
        f=self.entry/'planning-source.snapshot'
        f.chmod(0o666)
        self.assertEqual(c.reviewed_candidate_source(self.reg,self.root)['state'],'INVALID_OR_CHANGED')
        f.chmod(0o600);f.rename(self.entry/'archived')
        f.symlink_to(self.entry/'archived')
        self.assertEqual(c.reviewed_candidate_source(self.reg,self.root)['state'],'INVALID_OR_CHANGED')

    def test_changed_plan_and_qualification_rejected(self):
        f=self.entry/'plan-review.json'
        old=f.read_bytes();f.write_bytes(b'{}')
        self.assertEqual(c.reviewed_candidate_source(self.reg,self.root)['state'],'INVALID_OR_CHANGED')
        f.write_bytes(old)
        (self.entry/'source-qualification.json').write_bytes(b'{}')
        self.assertEqual(c.reviewed_candidate_source(self.reg,self.root)['state'],'INVALID_OR_CHANGED')


    def test_prepare_bundle_roundtrip_and_existing_immutable(self):
        import json
        output=self.root/'output'
        output.mkdir(mode=0o700)
        candidate=json.loads((self.entry/'candidate-review.json').read_bytes())
        plan=json.loads((self.entry/'plan-review.json').read_bytes())
        source=(self.entry/'planning-source.snapshot').read_bytes()
        prepared=c.prepare_review_bundle(self.reg,output,candidate,plan,source)
        self.assertFalse(prepared['published'])
        self.assertFalse(prepared['provider_enrolled'])
        observed=c.reviewed_candidate_source(self.reg,output)
        self.assertEqual(observed['state'],'OBSERVED')
        self.assertEqual(observed['rows'][0]['candidate_sha256'],prepared['candidate_sha256'])
        with self.assertRaises(FileExistsError):
            c.prepare_review_bundle(self.reg,output,candidate,plan,source)
        self.assertEqual(c.reviewed_candidate_source(self.reg,output),observed)

    def test_prepare_bundle_rejects_changed_source_and_plan(self):
        import json
        output=self.root/'output'
        output.mkdir(mode=0o700)
        candidate=json.loads((self.entry/'candidate-review.json').read_bytes())
        plan=json.loads((self.entry/'plan-review.json').read_bytes())
        source=(self.entry/'planning-source.snapshot').read_bytes()
        with self.assertRaises(ValueError):
            c.prepare_review_bundle(self.reg,output,candidate,plan,source+b'changed')
        with self.assertRaises(ValueError):
            c.prepare_review_bundle(self.reg,output,candidate,dict(plan,authorizing=True),source)
        self.assertEqual(list(output.iterdir()),[])


class GuardCandidateContextTests(unittest.TestCase):
    def test_exact_review_context_and_non_authority(self):
        import catalog_observation as c
        p={'contract':'mad4b.original-source-guard-transition-review.v1','state':'BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED','review_only':True,'independent_transition_signature_verified':False,'authorizing':False,'baseline_changed':False,'release_approved':False,'mutation_performed':False}
        p['review_sha256']=c.manifest_digest(p)
        candidate={'resource_kind':'protected_configuration','operation_id':'guard.baseline.transition','context_sha256':p['review_sha256']}
        self.assertTrue(c._candidate_context_matches(candidate,p))
        for changed in ({'release_approved':True},{'state':'NO_TRANSITION_REQUIRED'},{'review_sha256':'0'*64}):
            self.assertFalse(c._candidate_context_matches(candidate,dict(p,**changed)))
        self.assertFalse(c._candidate_context_matches(dict(candidate,context_sha256='0'*64),p))
