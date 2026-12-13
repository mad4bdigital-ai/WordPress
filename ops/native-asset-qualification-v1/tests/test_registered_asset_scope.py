import copy,sys,tempfile,unittest
from pathlib import Path
from types import SimpleNamespace
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import registered_asset_scope as m

ENVIRONMENTS=('staging','production','development','local')

class RegisteredAssetScope(unittest.TestCase):
    def fixture(self,env):
        target='fixture:'+env
        record=SimpleNamespace(target=target,environment=env,site_uuid='uuid-'+env,
             origin='https://'+env+'.example.test',root='/srv/'+env+'/wp',
             transport='registered-'+env,transport_ready=True)
        live={'site':record.origin+'/', 'environment':env,'wp_root':record.root+'/',
              'identity':{'uuid':record.site_uuid,'host':env+'.example.test','environment':env}}
        return target,record,live

    def test_all_environments_bind_identically(self):
        records={}
        for env in ENVIRONMENTS:
            target,record,live=self.fixture(env)
            records[target]=record
            self.assertIs(m.registered_target(target,records),record)
            self.assertEqual(m.bind_snapshot(target,record,live),live)
        self.assertEqual(set(m.ready_targets(records)),set(records))
        self.assertTrue(all(not row['browser_execution_authorized'] and not row['publication_authorized'] for row in m.inventory(records)))

    def test_identity_mismatch_is_rejected_for_every_environment(self):
        for env in ENVIRONMENTS:
            target,record,live=self.fixture(env)
            for key,value in [('site','https://foreign.test/'),('environment','foreign'),('wp_root','/foreign/wp')]:
                other=copy.deepcopy(live);other[key]=value
                with self.assertRaises(ValueError):m.bind_snapshot(target,record,other)
            for key in ('uuid','host','environment'):
                other=copy.deepcopy(live);other['identity'][key]='foreign'
                with self.assertRaises(ValueError):m.bind_snapshot(target,record,other)

    def test_transport_not_inferred_from_environment(self):
        records={}
        for env in ENVIRONMENTS:
            target,record,live=self.fixture(env)
            record.transport_ready=False
            records[target]=record
            with self.assertRaisesRegex(ValueError,'TRANSPORT_NOT_READY'):
                m.registered_target(target,records)
        self.assertEqual(m.ready_targets(records),[])
        self.assertTrue(all(not row['transport_ready'] for row in m.inventory(records)))

    def test_unregistered_and_malformed_scope(self):
        with self.assertRaisesRegex(ValueError,'NOT_REGISTERED'):
            m.registered_target('fixture:production',{})
        for bad in ['fixture:unknown','../fixture:staging','fixture:staging:production','fixture']:
            with self.assertRaises(ValueError):m.scope_environment(bad)

    def test_checkpoint_directory_isolated(self):
        with tempfile.TemporaryDirectory() as root:
            paths=[m.checkpoint_directory(root,'fixture:'+env) for env in ENVIRONMENTS]
            self.assertEqual(len(set(paths)),4)
            self.assertTrue(all(p.is_relative_to(Path(root)/'by-scope') for p in paths))

    def test_registry_scope_environment_drift(self):
        target,record,_=self.fixture('production')
        record.environment='staging'
        self.assertEqual(m.ready_targets({target:record}),[])
        with self.assertRaisesRegex(ValueError,'NOT_REGISTERED'):
            m.registered_target(target,{target:record})

    def test_explicit_scope_fair_rotation(self):
        records={t:r for t,r,_ in (self.fixture(env) for env in ENVIRONMENTS)}
        selected=[]
        prior=None
        for _ in range(4):
            prior=m.select_scope(records,list(records),prior)
            selected.append(prior)
        self.assertEqual(set(selected),set(records))
        self.assertEqual(m.select_scope(records,list(records),prior),selected[0])
        self.assertEqual(m.select_scope(records,['fixture:production']),'fixture:production')

    def test_scope_list_cannot_admit_unselected_or_unready_target(self):
        t,r,_=self.fixture('production')
        for scopes in ([],[t,t],['fixture:staging']):
            with self.assertRaises(ValueError):m.select_scope({t:r},scopes)
        r.transport_ready=False
        with self.assertRaises(ValueError):m.select_scope({t:r},[t])

    def test_origin_is_canonical(self):
        for bad in ['http://fixture.test','https://fixture.test:8443','https://user@fixture.test','https://fixture.test/?a=1','https://fixture.test/page']:
            with self.assertRaises(ValueError):m.canonical_origin(bad)

if __name__=='__main__':unittest.main()
