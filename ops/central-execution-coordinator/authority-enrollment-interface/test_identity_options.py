import copy, unittest
import authority_enrollment_interface as m

class Tests(unittest.TestCase):
    def setUp(self):
        self.rows={'mad4b-central:staging':{'site_uuid':'fixture','observation_fresh':True},'other:production':{'site_uuid':None,'observation_fresh':True}}
        self.reg={'contract':'mad4b.original-v3.provider-registrar-status.v1','scope':'mad4b-central:staging','global_owner':{'state':'OWNER_NOT_REGISTERED','global_owner_uuid':None,'authorization_conferred':False},'signed_registration_received':False,'role_provenance_verified':True,'job_dispatched':False,'tenant_grants_created':False,'wordpress_changed':False}
    def result(self,scope='mad4b-central:staging'):
        return m.identity_options(self.rows,scope,self.reg)
    def test_no_passkey_required(self):
        self.assertFalse(self.result()['passkey_mandatory'])
    def test_no_weak_fallback(self):
        self.assertFalse(self.result()['automatic_weaker_fallback'])
        self.assertFalse(self.result()['authorization_conferred'])
    def test_oauth_not_genesis(self):
        self.assertEqual(self.result()['options'][2]['state'],'NOT_A_FOUNDATIONAL_REGISTRATION_PROVIDER')
    def test_ssh_not_owner(self):
        self.assertEqual(self.result()['options'][3]['state'],'NOT_AN_INDEPENDENT_OWNER_PROOF')
    def test_reuse_only_verified(self):
        self.reg['global_owner'].update(state='OWNER_IDENTITY_VERIFIED',global_owner_uuid='fixture')
        with self.assertRaises(ValueError):self.result()
        self.reg['signed_registration_received']=True
        self.assertEqual(self.result()['options'][0]['state'],'REVIEW_EXISTING_REGISTRATION')
        self.assertFalse(self.result()['authorization_conferred'])
    def test_revoked_not_reused(self):
        self.reg['global_owner']['state']='OWNER_REVOKED'
        self.assertEqual(self.result()['options'][0]['state'],'NOT_AVAILABLE')
    def test_production_not_inferred(self):
        self.assertIsNone(self.result('other:production')['site_uuid'])
        self.assertEqual(self.result('other:production')['options'][1]['state'],'LEGACY_PROTOCOL_NOT_ACTIVE_IN_REGISTRAR_CLI')
    def test_stale(self):
        self.rows['mad4b-central:staging']['observation_fresh']=False
        self.assertEqual(self.result()['next_step'],'REFRESH_EXACT_SCOPE_OBSERVATION')
    def test_mutating_status_rejected(self):
        self.reg['tenant_grants_created']=True
        with self.assertRaises(ValueError):self.result()
    def test_missing_owner_is_technical_task(self):
        g=self.result()['guidance']
        self.assertEqual(g['next_action'],'QUALIFY_FOUNDATIONAL_ADMINISTRATIVE_ISSUER')
        self.assertFalse(g['request_user_approval_now'])
        self.assertFalse(g['approval_receiver_verified'])
    def test_stale_guidance_first(self):
        self.rows['mad4b-central:staging']['observation_fresh']=False
        self.assertEqual(self.result()['guidance']['next_action'],'REFRESH_EXACT_SCOPE_OBSERVATION')
    def test_revocation_guidance(self):
        self.reg['global_owner']['state']='OWNER_REVOKED'
        self.assertEqual(self.result()['guidance']['next_action'],'REVIEW_INDEPENDENT_OWNER_RECOVERY')
    def test_existing_owner_guidance(self):
        self.reg['global_owner'].update(state='OWNER_IDENTITY_VERIFIED',global_owner_uuid='fixture')
        self.reg['signed_registration_received']=True
        g=self.result()['guidance']
        self.assertEqual(g['next_action'],'VERIFY_EXISTING_OWNER_SITE_BINDING')
        self.assertFalse(g['authorization_conferred'])
    def test_legacy_device_not_recommended(self):
        for scope in self.rows:
            option=self.result(scope)['options'][1]
            self.assertEqual(option['state'],'LEGACY_PROTOCOL_NOT_ACTIVE_IN_REGISTRAR_CLI')
            self.assertFalse(option['recommended_for_bootstrap'])
    def test_central_bootstrap_not_claimed_available(self):
        option=next(o for o in self.result()['options'] if o['id']=='central_independent_bootstrap')
        self.assertFalse(option['approval_receiver_verified'])
        self.assertFalse(option['authorization_conferred'])
        self.assertFalse(self.result()['guidance']['request_user_approval_now'])
    def test_authority_modes_are_review_only(self):
        review=m.authority_mode_review()
        self.assertEqual([x['id'] for x in review['modes']],['independent','wordpress_native','hybrid'])
        self.assertTrue(review['current_host_policy_unchanged'])
        self.assertTrue(review['protected_host_operations_use_original_policy'])
        for key in ('automatic_fallback','activation_supported','authorization_conferred','dispatch_attempted'):self.assertFalse(review[key])
        self.assertEqual(review['modes'][1]['state'],'DESIGN_REVIEW_ONLY')
        self.assertEqual(review['modes'][2]['state'],'DESIGN_REVIEW_ONLY')
    def test_wrong_registrar_rejected(self):
        self.reg['scope']='other:production'
        with self.assertRaises(ValueError):self.result()

    def test_original_handoff_projection(self):
        options=self.result()
        handoff={'contract':'mad4b.original-v3.bootstrap-handoff-readback.v1',
          'scope':options['scope'],'site_uuid':options['site_uuid'],'binding_fingerprint':'a'*64,
          'state':'LOCAL_REQUEST_OBSERVED_ISSUER_RESPONSE_REQUIRED','request_id':'b'*64,
          'local_request_observed':True,'local_request_is_owner_signature':False,
          'issuer_receipt_verified':False,'issuer_delivery_performed':False,'registration_written':False,
          'authorization_conferred':False,'job_dispatched':False,'wordpress_changed':False,
          'signed_genesis_verified':False,'signed_intake_present':False,'registration_active':False,
          'repeat_local_request_required':False}
        preflight={'state':'SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED'}
        m.project_bootstrap_handoff(options,handoff,preflight)
        self.assertEqual(options['guidance']['next_action'],'QUALIFY_ORIGINAL_ISSUER_DELIVERY_CHANNEL')
        self.assertFalse(options['guidance']['repeat_local_request_required'])
        self.assertFalse(options['guidance']['request_user_approval_now'])
        for change in ({'issuer_receipt_verified':True},{'site_uuid':'other'},{'registration_active':True},{'repeat_local_request_required':True}):
            with self.assertRaises(ValueError):
                m.project_bootstrap_handoff(self.result(),dict(handoff,**change),preflight)
    def test_older_registrar_unavailable_does_not_claim_delivery(self):
        options=self.result()
        m.project_bootstrap_handoff(options,None,{'state':'SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED'})
        self.assertEqual(options['bootstrap_handoff']['state'],'ORIGINAL_HANDOFF_READBACK_UNAVAILABLE')
        self.assertFalse(options['bootstrap_handoff']['issuer_receipt_verified'])
        self.assertFalse(options['authorization_conferred'])

if __name__=='__main__':unittest.main()
