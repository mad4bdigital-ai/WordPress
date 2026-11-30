import json,unittest
from unittest import mock
import test_registry
import test_admission
import registry as r
import worker_adapter as w
import admission
import evidence

class DatabaseReferenceContract(unittest.TestCase):
    def setUp(self):
        self.fx=test_registry.RegistryTests()
        self.fx.setUp()
        self.addCleanup(self.fx.tearDown)
        m=self.fx.manifest
        m.update(operation_id=r.BACKUP_OPERATION,plan_contract=r.BACKUP_PLAN,
                 resource_kind='database_backup',target_scope='database',
                 source_family=r.DATABASE_FAMILY,job_type='signed_vps_native_database',
                 execution_enabled=False,execution_requires_signed_originals=True)
        m['command']={'format':r.DATABASE_FORMAT,'mode':'plan_sha256',
                      'bound_operation_id':r.BACKUP_OPERATION}
        for role in ('preclaim','finalizer'):
            path=self.fx.root/'code'/(role+'.py')
            path.write_text('# source fixture, no execution\n')
            m[role]={'path':'code/'+role+'.py','sha256':r.sha(path.read_bytes())}
        self.fx.write_manifest()
    def index(self):
        self.fx.write_manifest()
        return r.Registry(self.fx.root)
    def test_canonical_reference_not_argv(self):
        idx=self.index()
        ref={'format':r.DATABASE_FORMAT,'operation_id':r.BACKUP_OPERATION,'plan_sha256':'a'*64}
        self.assertEqual(idx.database_reference(r.BACKUP_OPERATION,'a'*64),ref)
        self.assertEqual(idx.command_sha256(r.BACKUP_OPERATION,'a'*64),r.sha(r.canonical(ref)))
        self.assertNotEqual(idx.command_sha256(r.BACKUP_OPERATION,'b'*64),r.sha(r.canonical(ref)))
        with self.assertRaisesRegex(r.RegistryDenied,'NOT_EXECUTABLE_ARGV'):
            idx.command_argv(r.BACKUP_OPERATION,'a'*64)
    def test_disallows_raw_sql_or_argv(self):
        for field,value in [('sql','SELECT 1'),('prefix',['mad4b','db']),('flag','--sql=')]:
            with self.subTest(field=field):
                self.fx.manifest['command'][field]=value
                with self.assertRaisesRegex(r.RegistryDenied,'DATABASE_TYPED'):
                    self.index()
                del self.fx.manifest['command'][field]
    def test_disabled_required(self):
        self.fx.manifest['execution_enabled']=True
        with self.assertRaisesRegex(r.RegistryDenied,'DATABASE_TYPED'):self.index()
    def test_target_scope(self):
        self.fx.manifest['target_scope']='wordpress'
        with self.assertRaisesRegex(r.RegistryDenied,'DATABASE_TYPED'):self.index()
    def test_preclaim_required(self):
        del self.fx.manifest['preclaim']
        with self.assertRaisesRegex(r.RegistryDenied,'DATABASE_TYPED'):self.index()
    def test_fallback_rejected(self):
        self.fx.manifest['command']['format']='wpcli.argv.json.v1'
        with self.assertRaisesRegex(r.RegistryDenied,'REQUIRES_NATIVE_REFERENCE'):self.index()
    def test_invalid_hash(self):
        with self.assertRaisesRegex(r.RegistryDenied,'REFERENCE_INVALID'):
            self.index().database_reference(r.BACKUP_OPERATION,'a;echo')
    def test_legacy_worker_does_not_dispatch_database(self):
        idx=self.index()
        store=self.fx.root/'plans'
        store.mkdir()
        (store/('a'*64+'.json')).write_text(json.dumps({'contract':r.BACKUP_PLAN}))
        with mock.patch.object(r,'load_provider_hook') as hook:
            self.assertEqual(w.digest_table(idx,store),{})
            self.assertFalse(w.provider_preclaim(idx,store,'b'*32,idx.command_sha256(r.BACKUP_OPERATION,'a'*64)))
            hook.assert_not_called()
    def test_direct_legacy_admission_rejected(self):
        with self.assertRaisesRegex(r.RegistryDenied,'DATABASE_306'):
            admission.resolve_claimed(self.index(),r.BACKUP_OPERATION,{},{},{})
    def test_direct_legacy_verification_rejected(self):
        proof=dict.fromkeys(evidence.FIELDS)
        proof['operation_id']=r.BACKUP_OPERATION
        with self.assertRaisesRegex(r.RegistryDenied,'DATABASE_313'):
            evidence.verify_signed(self.index(),proof,{},{})

    def test_mixed_registry_preserves_legacy_dispatch(self):
        idx=self.index()
        legacy=test_admission.DynamicClaimTests()
        legacy.setUp()
        self.addCleanup(legacy.tearDown)
        legacy.reg.manifests.update(idx.manifests)
        store=legacy.fx.root/'plans'
        store.mkdir()
        (store/('a'*64+'.json')).write_text(json.dumps({'contract':r.BACKUP_PLAN}))
        (store/(legacy.plan['plan_sha256']+'.json')).write_text(json.dumps(legacy.plan))
        self.assertEqual(w.digest_table(legacy.reg,store),
                         {legacy.job['command_sha256']:'company.code.release'})
        self.assertEqual(w.select(legacy.reg,store,legacy.job,legacy.pending)['operation_id'],
                         'company.code.release')
    def test_native_plan_contract_cannot_be_reused_as_legacy(self):
        self.fx.manifest.update(operation_id='other.backup',resource_kind='wordpress',
                                target_scope='wordpress',source_family=None)
        self.fx.manifest['command']={'format':'wpcli.argv.json.v1','mode':'plan_sha256',
                                    'bound_operation_id':'other.backup',
                                    'prefix':['mad4b','backup'],'flag':'--plan-sha256='}
        with self.assertRaisesRegex(r.RegistryDenied,'REQUIRES_NATIVE_REFERENCE'):
            self.index()
