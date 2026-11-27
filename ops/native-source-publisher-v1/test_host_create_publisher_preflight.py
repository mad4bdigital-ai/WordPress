"""Exercise the original publisher's read-only CLI with isolated owner fixtures."""
import contextlib,io,json,sys,unittest
from unittest.mock import patch
import native_source_publisher as publisher
import native_host_source_ownership as owner
import host_source_create_contract as create
import test_host_source_lifecycle_review as fixtures

class PublisherCreatePreflight(unittest.TestCase):
    setUp=fixtures.LifecycleReview.setUp
    row=fixtures.LifecycleReview.row
    def req(self):
        return {'contract':create.REQUEST,'git_commit':self.commit,
                'owner_id':'native-test','files':[self.row('new.py')]}
    def cli(self,action,payload):
        arg='--request' if action=='host-plan' else '--plan'
        path=self.base/'input.json';path.write_text(json.dumps(payload))
        output=io.StringIO()
        with patch.object(owner,'checked_host_catalog',return_value=self.catalog),patch.object(sys,'argv',['publisher',action,arg,str(path)]),contextlib.redirect_stdout(output):
            self.assertEqual(publisher.main(),0)
        return json.loads(output.getvalue())
    def test_original_cli_create_plan_and_verify_read_only(self):
        p=self.cli('host-plan',self.req())
        r=self.cli('host-verify',p)
        self.assertEqual(p['contract'],create.CONTRACT)
        self.assertEqual(r['state'],'EXACT_HOST_CREATE_CANDIDATE_PREFLIGHT_VERIFIED')
        self.assertEqual(r['plan_sha256'],p['plan_sha256'])
        for k in ('execution_enabled','publication_authorized','original_312_verified','original_313_receipt_signed'):
            self.assertFalse(r[k])
        self.assertFalse((self.target/'new.py').exists())
    def test_original_v1_cli_unchanged(self):
        req={'contract':owner.REQUEST,'git_commit':self.commit,'owner_id':'native-test',
             'files':[{'source':'old.py','target':'old.py','expected_before_sha256':owner.digest((self.target/'old.py').read_bytes())}]}
        p=self.cli('host-plan',req)
        self.assertEqual(p['contract'],owner.PLAN)
        self.assertEqual(self.cli('host-verify',p)['state'],'EXACT_HOST_GIT_SOURCE_PREFLIGHT_VERIFIED')
    def test_unknown_contract_not_promoted(self):
        req=self.req();req['contract']='unknown'
        with self.assertRaises(owner.HostSourceDenied):self.cli('host-plan',req)
    def test_create_request_cannot_supply_authority(self):
        req=self.req();req['execution_enabled']=True
        with self.assertRaisesRegex(ValueError,'REQUEST_INVALID'):self.cli('host-plan',req)
    def test_appearance_after_planning_rejected(self):
        p=self.cli('host-plan',self.req())
        (self.target/'new.py').write_text('other')
        with self.assertRaisesRegex(ValueError,'EXACT_CLAIM_AND_ABSENCE'):self.cli('host-verify',p)
    def test_v1_signed_plan_parser_rejects_create(self):
        p=self.cli('host-plan',self.req())
        with self.assertRaises(owner.HostSourceDenied):owner.verify_host_plan(p,self.catalog)

    def test_original_cli_component_review_and_verify(self):
        import host_component_catalog_review as components
        req={'contract':components.REQUEST,'git_commit':self.commit,'component_id':'native-test'}
        report=self.cli('host-plan',req)
        result=self.cli('host-verify',report)
        self.assertEqual(result['state'],'EXACT_COMPONENT_REVIEW_REVERIFIED')
        self.assertEqual(result['review_sha256'],report['review_sha256'])
        self.assertFalse(result['execution_authorized'])
        self.assertFalse(result['publication_authorized'])
        self.assertFalse((self.target/'new.py').exists())
        with self.assertRaises(owner.HostSourceDenied):
            owner.verify_host_plan(report,self.catalog)

    def test_component_review_cannot_request_execution(self):
        import host_component_catalog_review as components
        req={'contract':components.REQUEST,'git_commit':self.commit,
             'component_id':'native-test','execution_enabled':True}
        with self.assertRaisesRegex(ValueError,'COMPONENT_REVIEW_REQUEST_INVALID'):
            self.cli('host-plan',req)

    def test_component_review_drift_through_original_cli(self):
        import host_component_catalog_review as components
        req={'contract':components.REQUEST,'git_commit':self.commit,'component_id':'native-test'}
        report=self.cli('host-plan',req)
        (self.target/'old.py').write_text('# changed')
        with self.assertRaisesRegex(ValueError,'SOURCE_OR_LIVE_DRIFT'):
            self.cli('host-verify',report)


    def mixed_req(self):
        return {'contract':create.MIXED_REQUEST,'git_commit':self.commit,
                'owner_id':'native-test','create_files':[self.row('new.py')],
                'replace_files':[{'source':'old.py','target':'old.py',
                    'expected_before_sha256':owner.digest((self.target/'old.py').read_bytes())}]}

    def test_mixed_plan_original_cli_and_legacy_rejection(self):
        old=(self.target/'old.py').read_bytes()
        plan=self.cli('host-plan',self.mixed_req())
        result=self.cli('host-verify',plan)
        self.assertEqual(result['state'],'EXACT_HOST_MIXED_CANDIDATE_PREFLIGHT_VERIFIED')
        self.assertFalse(result['execution_enabled'])
        self.assertFalse(result['publication_authorized'])
        self.assertEqual(result['plan_sha256'],plan['plan_sha256'])
        self.assertEqual((self.target/'old.py').read_bytes(),old)
        self.assertFalse((self.target/'new.py').exists())
        with self.assertRaises(owner.HostSourceDenied):
            owner.verify_host_plan(plan,self.catalog)

    def test_mixed_plan_create_drift(self):
        plan=self.cli('host-plan',self.mixed_req())
        (self.target/'new.py').write_text('unexpected')
        with self.assertRaises(ValueError):
            self.cli('host-verify',plan)

    def test_mixed_plan_replace_drift(self):
        plan=self.cli('host-plan',self.mixed_req())
        (self.target/'old.py').write_text('unexpected')
        with self.assertRaises(owner.HostSourceDenied):
            self.cli('host-verify',plan)

    def test_mixed_plan_authority_tamper_rejected(self):
        plan=self.cli('host-plan',self.mixed_req())
        plan['execution_enabled']=True
        plan['plan_sha256']=owner.digest(owner.canon({k:v for k,v in plan.items()
                                                     if k!='plan_sha256'}))
        with self.assertRaisesRegex(ValueError,'MIXED_PLAN_INVALID'):
            self.cli('host-verify',plan)

    def test_mixed_plan_requires_both_actions(self):
        req=self.mixed_req()
        req['replace_files']=[]
        with self.assertRaisesRegex(ValueError,'MIXED_FILE_COUNT_INVALID'):
            self.cli('host-plan',req)

    def test_mixed_plan_catalog_drift(self):
        plan=self.cli('host-plan',self.mixed_req())
        self.catalog['owners']['native-test']['locks'].append('/run/lock/mad4b-mixed-fixture2.lock')
        with self.assertRaises(ValueError):
            self.cli('host-verify',plan)

    def test_mixed_recovery_preimages_use_original_backup_validation(self):
        import native_host_source_transaction as txn
        import os
        self.target.chmod(0o700)
        plan=self.cli('host-plan',self.mixed_req())
        if os.geteuid()!=0:
            # The isolated fixture directory belongs to the CI user.
            # Its privacy and inode checks still apply.
            def fixture_directory(fd):
                import stat
                m=os.fstat(fd)
                if not stat.S_ISDIR(m.st_mode) or m.st_mode&0o077:
                    raise ValueError('CREATE_DIRECTORY_NOT_ROOT_PRIVATE')
                return m.st_dev,m.st_ino
            guard=patch('host_source_create_filesystem._directory',side_effect=fixture_directory)
        else:
            guard=contextlib.nullcontext()
        with guard:
            observed=txn.inspect_mixed_recovery_preimages(plan,self.catalog)
        self.assertEqual(observed['plan_sha256'],plan['plan_sha256'])
        self.assertEqual(observed['files']['old.py']['expected_before']['sha256'],
                         owner.digest((self.target/'old.py').read_bytes()))
        self.assertEqual(observed['files']['new.py']['expected_before']['state'],'ABSENT')
        self.assertFalse(observed['intent_persisted'])
        self.assertFalse(observed['execution_authorized'])
        self.assertFalse((self.target/'new.py').exists())

    def test_mixed_recovery_preimages_reject_unprivate_create_parent(self):
        import native_host_source_transaction as txn
        self.target.chmod(0o750)
        plan=self.cli('host-plan',self.mixed_req())
        with self.assertRaisesRegex(ValueError,'CREATE_DIRECTORY_NOT_ROOT_PRIVATE'):
            txn.inspect_mixed_recovery_preimages(plan,self.catalog)

    def test_mixed_recovery_preimages_reject_changed_replace(self):
        import native_host_source_transaction as txn
        plan=self.cli('host-plan',self.mixed_req())
        (self.target/'old.py').write_text('changed')
        with self.assertRaises(owner.HostSourceDenied):
            txn.inspect_mixed_recovery_preimages(plan,self.catalog)

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_mixed_record_durable_original_journal_and_replay_denial(self):
        import base64
        import native_host_source_transaction as txn
        import native_host_source_readback as readback
        self.target.chmod(0o700)
        journal=self.base/'journal';journal.mkdir(mode=0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        self.assertEqual(base64.b64decode(record['replace_backups']['old.py']['data_b64']),
                         (self.target/'old.py').read_bytes())
        self.assertEqual(record['observation']['files']['new.py']['expected_before']['state'],'ABSENT')
        self.assertFalse(record['execution_authorized'])
        self.assertFalse(record['publication_authorized'])
        path=txn.checked_journal(journal,plan)
        txn.new_intent(path,owner.canon(record))
        stored=readback.read_private_json(path,journal)
        txn.verify_mixed_recovery_record_candidate(stored,plan,self.catalog)
        with self.assertRaisesRegex(txn.HostTransactionDenied,'RECOVERY_REQUIRED_EXISTING_INTENT'):
            txn.checked_journal(journal,plan)
        with self.assertRaisesRegex(txn.HostTransactionDenied,'INTENT_ALREADY_EXISTS'):
            txn.new_intent(path,owner.canon(record))
        self.assertFalse((self.target/'new.py').exists())

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_mixed_record_backup_tamper_denied(self):
        import native_host_source_transaction as txn
        self.target.chmod(0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        record['replace_backups']['old.py']['data_b64']='AAAA'
        record['record_sha256']=owner.digest(owner.canon({k:v for k,v in record.items()
                                                         if k!='record_sha256'}))
        with self.assertRaisesRegex(txn.HostTransactionDenied,'RECORD_DRIFT'):
            txn.verify_mixed_recovery_record_candidate(record,plan,self.catalog)

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_mixed_record_rejects_postcapture_create_drift(self):
        import native_host_source_transaction as txn
        self.target.chmod(0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        (self.target/'new.py').write_text('unexpected')
        with self.assertRaises(ValueError):
            txn.verify_mixed_recovery_record_candidate(record,plan,self.catalog)

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_interrupted_mixed_batch_reconciles_actual_file_effects(self):
        import os
        from pathlib import Path
        import native_host_source_transaction as txn
        import native_host_source_readback as rb
        import host_source_create_filesystem as fs
        import host_source_create_recovery as recovery
        self.target.chmod(0o700)
        journal=self.base/'journal';journal.mkdir(mode=0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        path=txn.checked_journal(journal,plan)
        txn.new_intent(path,owner.canon(record))
        record=rb.read_private_json(path,journal)
        row=plan['replace_plan']['files'][0]
        backup=record['replace_backups'][row['target']]
        create_row=plan['create_plan']['files'][0]
        target=self.target/row['target']
        fd=os.open(self.target,os.O_RDONLY|os.O_DIRECTORY)
        jfd=os.open(journal,os.O_RDONLY|os.O_DIRECTORY)
        self.addCleanup(os.close,fd);self.addCleanup(os.close,jfd)
        self.assertEqual(rb.observe_replacement_recovery(target,row,backup)['state'],
                         'ORIGINAL_BYTES_OBSERVED')
        self.assertEqual(recovery.observe(fd,jfd,plan['plan_sha256'],create_row['target'],
                         create_row['source_sha256'])['reason'],'PREPARED_RECORD_UNAVAILABLE')
        data=(self.repo/create_row['source']).read_bytes()
        fs._atomic_create(fd,create_row['target'],data,create_row['source_sha256'],
                         journal_fd=jfd,plan_sha256=plan['plan_sha256'])
        # Stop between CREATE and REPLACE; no completion result exists.
        observed=recovery.observe(fd,jfd,plan['plan_sha256'],create_row['target'],
                                  create_row['source_sha256'])
        self.assertEqual(observed['state'],'EXPECTED_TARGET_OBSERVED')
        self.assertFalse(observed['automatic_retry_allowed'])
        self.assertEqual(rb.observe_replacement_recovery(target,row,backup)['state'],
                         'ORIGINAL_BYTES_OBSERVED')
        with self.assertRaisesRegex(txn.HostTransactionDenied,'RECOVERY_REQUIRED_EXISTING_INTENT'):
            txn.checked_journal(journal,plan)
        txn.atomic(self.target,Path(row['target']),(self.repo/row['source']).read_bytes(),
                   backup['mode'])
        self.assertEqual(rb.observe_replacement_recovery(target,row,backup)['state'],
                         'EXPECTED_REPLACEMENT_OBSERVED')
        target.write_text('concurrent fixture')
        observed=rb.observe_replacement_recovery(target,row,backup)
        self.assertEqual(observed['state'],'RECOVERY_REQUIRED')
        self.assertFalse(observed['automatic_retry_allowed'])
        self.assertEqual(target.read_text(),'concurrent fixture')

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_replacement_recovery_rejects_backup_or_mode_drift(self):
        import native_host_source_transaction as txn
        import native_host_source_readback as rb
        self.target.chmod(0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        row=plan['replace_plan']['files'][0]
        backup=record['replace_backups'][row['target']]
        target=self.target/row['target']
        self.assertEqual(rb.observe_replacement_recovery(target,row,
                         dict(backup,data_b64='AAAA'))['reason'],'PREPARED_BACKUP_INVALID')
        target.chmod(0o600 if backup['mode']!=0o600 else 0o640)
        self.assertEqual(rb.observe_replacement_recovery(target,row,backup)['reason'],
                         'LIVE_METADATA_OR_IDENTITY_CHANGED')

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_mixed_batch_observation_after_effects(self):
        import os
        import native_host_source_transaction as txn
        import native_host_source_readback as rb
        import host_source_create_filesystem as fs
        self.target.chmod(0o700)
        journal=self.base/'journal';journal.mkdir(mode=0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        txn.new_intent(txn.checked_journal(journal,plan),owner.canon(record))
        row=plan['create_plan']['files'][0]
        fd=os.open(self.target,os.O_RDONLY|os.O_DIRECTORY)
        jfd=os.open(journal,os.O_RDONLY|os.O_DIRECTORY)
        try:
            fs._atomic_create(fd,row['target'],(self.repo/row['source']).read_bytes(),
                row['source_sha256'],journal_fd=jfd,plan_sha256=plan['plan_sha256'])
        finally:
            os.close(fd);os.close(jfd)
        with self.assertRaises(ValueError):
            create.verify_mixed_candidate(plan,self.catalog)
        observed=rb.observe_mixed_batch(plan,self.catalog,journal)
        self.assertEqual(observed['files']['new.py']['state'],'EXPECTED_TARGET_OBSERVED')
        self.assertEqual(observed['files']['old.py']['state'],'ORIGINAL_BYTES_OBSERVED')
        self.assertFalse(observed['automatic_retry_allowed'])
        self.assertFalse(observed['original_313_signed_receipt'])
        self.assertEqual(observed['state'],'RECOVERY_REVIEW_REQUIRED')

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_mixed_batch_rehashed_record_cannot_change_parent(self):
        import native_host_source_transaction as txn
        import native_host_source_readback as rb
        self.target.chmod(0o700)
        journal=self.base/'journal';journal.mkdir(mode=0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        obs=record['observation']
        obs['files']['new.py']['expected_before']['parent_ino']+=1
        obs['observation_sha256']=owner.digest(owner.canon({k:v for k,v in obs.items()
                                                         if k!='observation_sha256'}))
        record['record_sha256']=owner.digest(owner.canon({k:v for k,v in record.items()
                                                         if k!='record_sha256'}))
        txn.new_intent(txn.checked_journal(journal,plan),owner.canon(record))
        with self.assertRaisesRegex(rb.HostReadbackDenied,'CREATE_PARENT_BINDING_INVALID'):
            rb.observe_mixed_batch(plan,self.catalog,journal)


    def test_original_v1_remains_available_without_candidate_modules(self):
        import builtins
        original_import=builtins.__import__
        def selective_import(name,*args,**kwargs):
            if name in ('host_source_create_contract','host_component_catalog_review'):
                raise ModuleNotFoundError(name)
            return original_import(name,*args,**kwargs)
        req={'contract':owner.REQUEST,'git_commit':self.commit,'owner_id':'native-test',
             'files':[{'source':'old.py','target':'old.py',
                 'expected_before_sha256':owner.digest((self.target/'old.py').read_bytes())}]}
        with patch('builtins.__import__',side_effect=selective_import):
            plan=self.cli('host-plan',req)
            self.assertEqual(self.cli('host-verify',plan)['state'],
                             'EXACT_HOST_GIT_SOURCE_PREFLIGHT_VERIFIED')
            with self.assertRaises(ModuleNotFoundError):
                self.cli('host-plan',self.mixed_req())
        self.assertFalse((self.target/'new.py').exists())

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_mixed_batch_failure_after_replace_restores_all_original_preimages(self):
        import os,base64
        from contextlib import ExitStack
        from pathlib import Path
        import native_host_source_transaction as txn
        import native_host_source_readback as rb
        import host_source_create_filesystem as fs
        self.target.chmod(0o700)
        journal=self.base/'journal';journal.mkdir(mode=0o700)
        plan=self.cli('host-plan',self.mixed_req())
        # Private fixture only: a local lock protects all participating test writers.
        with ExitStack() as stack:
            import fcntl
            lock=stack.enter_context((self.base/'fixture.lock').open('wb'))
            fcntl.flock(lock,fcntl.LOCK_EX)
            record=txn.mixed_recovery_record_candidate(plan,self.catalog)
            txn.new_intent(txn.checked_journal(journal,plan),owner.canon(record))
            fd=os.open(self.target,os.O_RDONLY|os.O_DIRECTORY)
            jfd=os.open(journal,os.O_RDONLY|os.O_DIRECTORY)
            stack.callback(os.close,fd);stack.callback(os.close,jfd)
            c=plan['create_plan']['files'][0];r=plan['replace_plan']['files'][0]
            backup=record['replace_backups'][r['target']]
            proof=fs._atomic_create(fd,c['target'],(self.repo/c['source']).read_bytes(),
                    c['source_sha256'],journal_fd=jfd,plan_sha256=plan['plan_sha256'])
            txn.atomic(self.target,Path(r['target']),(self.repo/r['source']).read_bytes(),
                       backup['mode'])
            # Simulate a failed final validation before any completion receipt.
            observed=rb.observe_mixed_batch(plan,self.catalog,journal)
            self.assertEqual(observed['files'][r['target']]['state'],
                             'EXPECTED_REPLACEMENT_OBSERVED')
            self.assertEqual(observed['files'][c['target']]['state'],
                             'EXPECTED_TARGET_OBSERVED')
            # Reverse only the exact known fixture effects; no live rollback entrypoint.
            txn.atomic(self.target,Path(r['target']),base64.b64decode(backup['data_b64']),
                       backup['mode'])
            self.assertTrue(fs._rollback_created(fd,c['target'],proof))
            observed=rb.observe_mixed_batch(plan,self.catalog,journal)
            self.assertEqual(observed['files'][r['target']]['state'],'ORIGINAL_BYTES_OBSERVED')
            self.assertEqual(observed['files'][c['target']]['state'],'BOTH_NAMES_ABSENT_OBSERVED')
            self.assertFalse(observed['automatic_retry_allowed'])
            with self.assertRaisesRegex(txn.HostTransactionDenied,'RECOVERY_REQUIRED_EXISTING_INTENT'):
                txn.checked_journal(journal,plan)
            self.assertFalse(list(journal.glob('*.host-result.json')))

    @unittest.skipUnless(__import__('os').geteuid()==0,'root-owned isolated journal fixture')
    def test_mixed_batch_created_inode_replaced_by_other_writer_not_removed(self):
        import os
        import native_host_source_transaction as txn
        import native_host_source_readback as rb
        import host_source_create_filesystem as fs
        self.target.chmod(0o700)
        journal=self.base/'journal';journal.mkdir(mode=0o700)
        plan=self.cli('host-plan',self.mixed_req())
        record=txn.mixed_recovery_record_candidate(plan,self.catalog)
        txn.new_intent(txn.checked_journal(journal,plan),owner.canon(record))
        c=plan['create_plan']['files'][0]
        fd=os.open(self.target,os.O_RDONLY|os.O_DIRECTORY)
        jfd=os.open(journal,os.O_RDONLY|os.O_DIRECTORY)
        try:
            proof=fs._atomic_create(fd,c['target'],(self.repo/c['source']).read_bytes(),
                    c['source_sha256'],journal_fd=jfd,plan_sha256=plan['plan_sha256'])
            # A different inode with the same bytes must not be deleted.
            temporary=self.target/'other-fixture'
            temporary.write_bytes((self.target/c['target']).read_bytes())
            temporary.chmod(0o600)
            os.replace(temporary,self.target/c['target'])
            observed=rb.observe_mixed_batch(plan,self.catalog,journal)
            self.assertEqual(observed['files'][c['target']]['state'],'RECOVERY_REQUIRED')
            with self.assertRaisesRegex(ValueError,'CREATE_READBACK_DRIFT'):
                fs._rollback_created(fd,c['target'],proof)
            self.assertTrue((self.target/c['target']).exists())
        finally:
            os.close(fd);os.close(jfd)


    def test_mixed_identity_matches_original_job_binding_fields(self):
        plan=self.cli('host-plan',self.mixed_req())
        for key in ('owner_id','scope','owner_catalog_sha256','git_commit',
                    'git_root','target_root','original_lock_paths'):
            self.assertEqual(plan[key],plan['replace_plan'][key])
        create.verify_mixed_candidate_identity(plan,self.catalog)
        self.assertFalse(plan['execution_enabled'])
        self.assertFalse(plan['publication_authorized'])
        with self.assertRaises(owner.HostSourceDenied):
            owner.verify_host_plan(plan,self.catalog)

    def test_mixed_rehashed_outer_owner_cannot_differ_from_nested_owner(self):
        plan=self.cli('host-plan',self.mixed_req())
        plan['owner_id']='different-owner'
        plan['plan_sha256']=owner.digest(owner.canon({k:v for k,v in plan.items()
                                                      if k!='plan_sha256'}))
        with self.assertRaisesRegex(ValueError,'MIXED_OWNER_IDENTITY_DRIFT'):
            create.verify_mixed_candidate_identity(plan,self.catalog)
