import copy,unittest
from unittest.mock import patch
import resolver as r
class Targeted(unittest.TestCase):
    def setUp(self):
        self.a={'binding_id':'a','company_id':'acme','site_id':'primary','environment':'staging',
                'site_uuid':'11111111-1111-4111-8111-111111111111','canonical_origin':'https://a.test',
                'host_id':'h','provider':'docker_wpcli','provider_locator':'a','wp_root':'/var/www/html',
                'registration_status':'enrolled'}
        self.b=dict(self.a,binding_id='b',company_id='beta',site_uuid='22222222-2222-4222-8222-222222222222',
                    canonical_origin='https://b.test',provider_locator='b')
        self.conf={'host_registry':{'h':{}},'site_bindings':[self.a,self.b]}
        self.source={r.identity_key(b):dict(b,identity_verified=True) for b in [self.a,self.b]}
    def test_no_unrelated_probe(self):
        seen=[]
        def probe(b,h):
            seen.append(b['binding_id'])
            if b['binding_id']=='b':raise AssertionError('unrelated site contacted')
            return 'OBSERVED',b['canonical_origin']
        with patch.object(r,'actual_host_anchor',return_value={'host':'h'}):
            out=r.reconcile(source=self.source,reg=self.conf,prior={},probe=probe,selector=('acme:staging',''))
        self.assertEqual(seen,['a'])
        self.assertEqual(out['bindings']['a']['state'],'IDENTITY_AND_HOST_READBACK_VERIFIED')
    def test_conflicting_uuid_denies_exact_plan(self):
        b=dict(self.a,binding_id='conflict',site_uuid=self.b['site_uuid'])
        conf=dict(self.conf,site_bindings=[self.a,b])
        with patch.object(r,'registry',return_value=conf),patch.object(r,'central_sites',return_value=self.source),patch.object(r,'actual_host_anchor',return_value={'host':'h'}),patch.object(r,'safe_json',return_value={'bindings':{}}):
            # Conflict state is independent of the first provider result.
            with patch.object(r,'reconcile',wraps=lambda **kw:r_reconcile(source=self.source,reg=conf,prior={},probe=lambda b,h:('OBSERVED',b['canonical_origin']),**kw)):
                out=r.plan('acme:staging','site.code.atomic.install',site_uuid=self.a['site_uuid'])
        self.assertEqual(out['state'],'SITE_BINDING_CONFLICT')
        self.assertFalse(out['execution_authorized'])
r_reconcile=r.reconcile
