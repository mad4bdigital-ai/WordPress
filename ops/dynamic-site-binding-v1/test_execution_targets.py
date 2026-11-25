import datetime as dt, unittest
import resolver as r
from unittest.mock import patch

class Targets(unittest.TestCase):
    def setUp(self):
        self.b={'binding_id':'a','company_id':'acme','site_id':'primary','environment':'staging',
            'site_uuid':'11111111-1111-4111-8111-111111111111','canonical_origin':'https://a.test',
            'host_id':'h','provider':'docker_wpcli','provider_locator':'php-fixture','wp_root':'/var/www/html',
            'registration_status':'enrolled'}
        self.conf={'host_registry':{'h':{}},'site_bindings':[self.b]}
        self.now=dt.datetime(2026,11,24,tzinfo=dt.timezone.utc)
        self.s={'contract':r.CONTRACT,'generated_at':self.now.isoformat(),'bindings':{'a':dict(self.b,
            readback_verified=True,binding_fingerprint='a'*64,state='IDENTITY_AND_HOST_READBACK_VERIFIED')}}
    def run_inventory(self):
        return r.execution_targets(self.conf,self.s,self.now)
    def test_verified_route_not_authority(self):
        out=self.run_inventory()
        self.assertEqual(out['routes'][0]['state'],'VERIFIED_ROUTE_OPERATION_ADMISSION_REQUIRED')
        self.assertFalse(out['routes'][0]['execution_authorized'])
        self.assertFalse(out['dispatch_attempted'])
        self.assertNotIn('provider_locator',out['routes'][0])
    def test_stale(self):
        self.now+=dt.timedelta(seconds=1801)
        self.assertEqual(self.run_inventory()['routes'][0]['state'],'OBSERVATION_REFRESH_REQUIRED')
    def test_future(self):
        self.now-=dt.timedelta(seconds=1)
        self.assertFalse(self.run_inventory()['observation_fresh'])
    def test_unenrolled(self):
        self.b['registration_status']='observed_not_enrolled'
        self.assertEqual(self.run_inventory()['routes'][0]['state'],'OBSERVED_NOT_ENROLLED')
    def test_drift(self):
        self.b['provider_locator']='other'
        self.assertEqual(self.run_inventory()['routes'][0]['state'],'EXACT_BINDING_READBACK_REQUIRED')
    def test_conflict_all_routes(self):
        self.conf['site_bindings'].append(dict(self.b,binding_id='b',site_uuid='different'))
        self.assertEqual({x['state'] for x in self.run_inventory()['routes']},{'SITE_BINDING_CONFLICT'})
    def test_missing_readback(self):
        self.s['bindings']={}
        self.assertEqual(self.run_inventory()['routes'][0]['state'],'EXACT_BINDING_READBACK_REQUIRED')
    def test_central_control_plane_in_inventory(self):
        b=dict(self.b,company_id='tours-central',site_id='control-plane',environment='staging',
            site_uuid='e5e64bca-ed62-48d2-b2b3-dff693cd702a',canonical_origin='https://tours.dev.mad4b.com')
        conf={'host_registry':{'h':{}},'site_bindings':[b]}
        source={('tours-central','primary','staging'):dict(b,site_id='primary',identity_verified=False)}
        with patch.object(r,'actual_host_anchor',return_value={'host':'h'}):
            result=r.reconcile(source=source,reg=conf,prior={},probe=lambda b,h:('OBSERVED',b['canonical_origin']))
        targets={x['site_id']:x for x in result['targets']}
        self.assertEqual(targets['control-plane']['binding_ids'],['a'])
        self.assertTrue(targets['control-plane']['site_registry_identity_verified'])
        self.assertFalse(targets['primary']['site_registry_identity_verified'])
        self.assertEqual(targets['primary']['binding_ids'],[])
        self.assertFalse(result['bindings']['a']['execution_authorized'])
    def test_unbound_canonical_site_visible(self):
        self.s['targets']=[dict(self.b,site_registry_identity_verified=True),
            dict(self.b,company_id='beta',environment='production',site_uuid='different',canonical_origin='https://b.test')]
        out=self.run_inventory()
        self.assertEqual(out['site_count'],2)
        self.assertEqual(out['route_count'],1)
        self.assertEqual(out['unbound_site_count'],1)
        b=next(b for b in out['sites'] if b['company_id']=='beta')
        self.assertEqual(b['state'],'HOST_OR_PROVIDER_ENROLLMENT_REQUIRED')
        self.assertFalse(b['execution_authorized'])
        self.assertEqual(b['binding_ids'],[])
    def test_canonical_identity_drift_visible(self):
        self.s['targets']=[dict(self.b,site_uuid='different')]
        self.assertEqual(self.run_inventory()['sites'][0]['state'],'SITE_BINDING_CONFLICT')
    def test_duplicate_canonical_target_rejected(self):
        self.s['targets']=[dict(self.b),dict(self.b)]
        with self.assertRaises(ValueError):self.run_inventory()
    def test_central_display_alias_only(self):
        b=dict(self.b,company_id='tours-central',site_id='control-plane',
            site_uuid='e5e64bca-ed62-48d2-b2b3-dff693cd702a',canonical_origin='https://tours.dev.mad4b.com')
        self.conf['site_bindings']=[b]
        self.s['bindings']={'a':dict(b,readback_verified=True,binding_fingerprint='a'*64,state='IDENTITY_AND_HOST_READBACK_VERIFIED')}
        self.s['targets']=[dict(b,site_id='primary')]
        out=self.run_inventory()
        self.assertEqual(out['site_count'],1)
        self.assertEqual(out['sites'][0]['site_id'],'control-plane')
        self.assertEqual(out['sites'][0]['display_aliases'],['primary'])
        self.assertEqual(out['routes'][0]['site_id'],'control-plane')
        self.s['targets'][0]['site_uuid']='different'
        self.assertEqual(self.run_inventory()['site_count'],2)
    def test_external_readback_never_enrolls(self):
        self.s['targets']=[dict(self.b,company_id='beta',environment='production',site_uuid='different',canonical_origin='https://b.test')]
        out=self.run_inventory()
        proof={'contract':'mad4b.host-v146.external-host-exact-site-ssh-readback.v1','write_authorized':False,
            'owner_stepup_v3_satisfied_by_ssh':False,'observed_epoch':int(self.now.timestamp()),
            'sites':[{'company':'beta','environment':'production','site_uuid':'different','canonical_origin':'https://b.test',
                'identity_verified':True,'pinned_ssh_verified':True,'host_company_binding_readonly_verified':True,
                'host_write_authorized':False,'production_mutated':False,'host_id':'hosting-1'}]}
        r.external_readback_sites(out,proof,self.now)
        site=next(x for x in out['sites'] if x['company_id']=='beta')
        self.assertEqual(site['original_external_readback']['state'],'VERIFIED_READONLY_HOST_SITE_BINDING')
        self.assertEqual(site['state'],'HOST_OR_PROVIDER_ENROLLMENT_REQUIRED')
        self.assertFalse(site['execution_authorized'])
        self.assertEqual(site['binding_ids'],[])
        self.assertEqual(out['route_count'],1)
        stale=self.run_inventory()
        r.external_readback_sites(stale,proof,self.now+dt.timedelta(seconds=1801))
        self.assertFalse(any('original_external_readback' in x for x in stale['sites']))
        proof['sites'][0]['site_uuid']='wrong'
        wrong=self.run_inventory()
        r.external_readback_sites(wrong,proof,self.now)
        self.assertEqual(wrong['external_readback_verified_site_count'],0)
if __name__=='__main__':unittest.main()
