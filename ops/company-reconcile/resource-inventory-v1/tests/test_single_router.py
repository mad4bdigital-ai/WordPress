import hashlib,importlib.util,json,shutil,sys,tempfile,unittest
from pathlib import Path
from unittest.mock import Mock,patch
ROOT=Path(__file__).resolve().parents[1]/'router-integration'
sys.path.insert(0,str(ROOT))
import build_single_router as builder
import pinned_resource_provider as canonical

def load():
    spec=importlib.util.spec_from_file_location('single_router_fixture',ROOT/'router.single.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module);return module

class SingleRouter(unittest.TestCase):
    def setUp(self):
        self.r=load()
        self.target='example:production'
        self.scope={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production','read_only_hostinger_binding':True,'preferences':['hostinger_pinned_read'],'providers':{'hostinger_pinned_read':{}},'resource_inventory_read':{'operation':canonical.OP,'enabled':True,'probe_sha256':canonical.sha(self.r.root_resource_probe())}}
        self.policy={'targets':{self.target:self.scope},'allowed_read_operations':[canonical.OP]}
    def test_reproducible_exact_probe_and_router_contract(self):
        data=builder.build()
        self.assertEqual(data,(ROOT/'router.single.py').read_bytes())
        manifest=json.loads((ROOT/'manifest.json').read_text())
        self.assertEqual(hashlib.sha256(data).hexdigest(),manifest['single_file_release']['sha256'])
        self.assertEqual(self.r.root_resource_probe(),(ROOT.parent/'inventory-read.php').read_bytes())
        self.assertEqual(self.r.CONTRACT,'mad4b.unified-execution-router.v1')
        self.assertEqual(self.r.OP,'wordpress.siteurl.read')
    def test_original_policy_required_for_status_and_read(self):
        self.policy['allowed_read_operations']=['wordpress.home.read']
        with patch.object(self.r,'load',return_value=self.policy),patch.object(self.r,'pinned_hostinger_preflight') as probe:
            self.assertEqual(self.r.resource_inventory_status(self.target)['state'],'RESOURCE_OPERATION_NOT_ADMITTED')
            with self.assertRaisesRegex(ValueError,'RESOURCE_OPERATION_NOT_ADMITTED'):self.r.resource_inventory(self.target)
            probe.assert_not_called()
    def test_exact_typed_read_with_original_checks(self):
        data=dict.fromkeys(canonical.KEYS,None)
        for k in canonical.MAPS:data[k]={}
        data.update(contract=canonical.CONTRACT,site_uuid='target',origin=self.scope['canonical_origin'],environment='production',profile_digest='a'*64,enrolled=True,resources=[])
        module=Mock();module.ssh_cmd.return_value=['fake-ssh']
        with patch.object(self.r,'load',return_value=self.policy),patch.object(self.r,'registered_target',return_value=True),patch.object(self.r,'authority',return_value='VERIFIED'),patch.object(self.r,'pinned_hostinger_preflight',return_value='READY') as pre,patch.object(self.r,'pinned_hostinger_read_scope',return_value=(module,'/fixed/root','fixed-host')),patch.object(self.r,'_resource_bounded_command',return_value=Mock(returncode=0,stdout=json.dumps(data))) as read:
            self.assertEqual(self.r.resource_inventory_status(self.target)['state'],'RESOURCE_OPERATION_ADMITTED')
            self.assertEqual(self.r.resource_inventory(self.target),data)
            self.assertEqual(pre.call_count,2)
            read.assert_called_once()
    def test_scalar_dispatch_cannot_execute_resource(self):
        self.assertEqual(self.r.plan(self.target,self.policy,operation=canonical.OP)['state'],'DENIED')
        self.assertEqual(self.r.run(self.target,'fixture-id',self.policy,operation=canonical.OP)['state'],'DENIED')

class GeneratedSourceParity(unittest.TestCase):
    def test_verify_canonical_source(self):
        r=builder.verify()
        self.assertEqual(r['verified_source_files'],4)
        self.assertEqual(r['verified_generated_files'],1)
        self.assertFalse(r['publication_authorized'])
    def candidate(self):
        temp=tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        root=Path(temp.name)/'router-integration'
        shutil.copytree(ROOT,root)
        shutil.copyfile(ROOT.parent/'inventory-read.php',root.parent/'inventory-read.php')
        return root
    def test_changed_source_fails_without_rewriting(self):
        root=self.candidate()
        path=root.parent/'inventory-read.php'
        path.write_bytes(path.read_bytes()+b'\n')
        output=(root/'router.single.py').read_bytes()
        with self.assertRaisesRegex(ValueError,'SOURCE_COMPONENT_DIGEST_DRIFT:probe_sha256'):
            builder.verify(root)
        self.assertEqual((root/'router.single.py').read_bytes(),output)
    def test_declared_digest_drift(self):
        root=self.candidate();path=root/'manifest.json'
        data=json.loads(path.read_text())
        data['release_source_files'][0]['sha256']='0'*64
        path.write_text(json.dumps(data))
        with self.assertRaisesRegex(ValueError,'RELEASE_COMPONENT_DECLARATION_DRIFT'):
            builder.verify(root)
    def test_duplicate_component_rejected(self):
        root=self.candidate();path=root/'manifest.json'
        data=json.loads(path.read_text())
        data['release_source_files'][1]=data['release_source_files'][0]
        path.write_text(json.dumps(data))
        with self.assertRaisesRegex(ValueError,'RELEASE_COMPONENT_INVENTORY_INVALID'):
            builder.verify(root)
    def test_changed_generated_bytes_rejected(self):
        root=self.candidate();path=root/'router.single.py'
        path.write_bytes(path.read_bytes()+b'\n')
        with self.assertRaisesRegex(ValueError,'GENERATED_COMPONENT_BYTES_DRIFT'):
            builder.verify(root)
    def test_generated_digest_drift(self):
        root=self.candidate();path=root/'manifest.json'
        data=json.loads(path.read_text());data['single_file_release']['sha256']='0'*64
        path.write_text(json.dumps(data))
        with self.assertRaisesRegex(ValueError,'GENERATED_COMPONENT_DIGEST_DRIFT'):
            builder.verify(root)
