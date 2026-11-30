"""Review context must never become an approval or clear a HOLD."""
import unittest
from unittest.mock import patch
import original305_incident_signed_review_v2 as m
import test_original305_incident_signed_review_v2 as fixtures

class CurrentIncidentContext(unittest.TestCase):
    setUp=fixtures.IncidentMasterReviewTests.setUp
    def roles(self):
        return {'original305':b'a'*32,'original312':b'b'*32,'original313':b'c'*32}
    def history(self):
        return {'state':'DOCUMENTED_REGISTRY_TRANSITION_AWAITING_INDEPENDENT_REVIEW',
                'registry_sha256':m.digest(self.index.read_bytes()),
                'hold_sha256':m.digest(self.hold.read_bytes()),
                'historical_evidence_only':True,'authorization_conferred':False,
                'automatic_retry_allowed':False}
    def observe(self):
        return m._observe_current_context(self.history,self.roles)
    def test_current_and_historical_evidence_separate(self):
        r=self.observe()
        self.assertTrue(r['current_registry_provenance_verified'])
        self.assertTrue(r['historical_transition_documented'])
        for key in ('historical_transition_signature_verified','review_request_issued','incident_closed','automatic_retry_allowed','host_release_authorized','mutation_performed'):
            self.assertFalse(r[key])
        self.assertTrue(self.hold.exists())
    def test_registry_changed_original_plan_still_rejected(self):
        self.index.write_text('{"changed":true}')
        self.assertTrue(self.observe()['current_registry_provenance_verified'])
        with self.assertRaisesRegex(m.IncidentReviewDenied,'ENROLLED_SOURCE_CHANGED'):m.plan()
    def test_historical_observation_wrong_hold_is_not_ready(self):
        h=self.history();h['hold_sha256']='f'*64
        r=m._observe_current_context(lambda:h,self.roles)
        self.assertFalse(r['historical_transition_documented'])
        self.assertTrue(r['current_registry_provenance_verified'])
    def test_failed_provenance_cannot_be_promoted(self):
        def deny():raise ValueError('invalid provenance')
        r=m._observe_current_context(self.history,deny)
        self.assertFalse(r['current_registry_provenance_verified'])
        self.assertFalse(r['historical_transition_documented'])
    def test_change_during_review_fails_closed(self):
        def drift():
            self.index.write_text('{"changed":true}')
            return self.roles()
        r=m._observe_current_context(self.history,drift)
        self.assertEqual(r['error_code'],'INCIDENT_CONTEXT_CHANGED_DURING_READ')
        self.assertFalse(r['current_registry_provenance_verified'])
    def test_service_pin_unchanged(self):
        self.service.write_text('changed')
        r=self.observe()
        self.assertEqual(r['error_code'],'INCIDENT_ENROLLED_SUPERVISOR_OR_SERVICE_CHANGED')
        self.assertFalse(r['current_registry_provenance_verified'])

class CurrentIncidentCLI(unittest.TestCase):
    def test_current_plan_delegates_without_approval_issuance(self):
        import io,json,runpy,sys
        from contextlib import redirect_stdout
        import original305_pre_genesis_dossier as dossier
        fixture={'handoff':{'state':'READY_FOR_INDEPENDENT_ASSESSMENT_NOT_ADMISSION',
                            'authorizing':False,'ticket_created':False,'incident_closed':False}}
        with patch.object(dossier,'observe_handoff',return_value=fixture) as read, \
             patch.object(sys,'argv',[str(m.__file__),'--plan-current']), \
             redirect_stdout(io.StringIO()) as out:
            runpy.run_path(str(m.__file__),run_name='__main__')
        read.assert_called_once_with()
        self.assertEqual(json.loads(out.getvalue()),fixture)
    def test_current_plan_failure_is_not_historical_signable_request(self):
        import io,json,runpy,sys
        from contextlib import redirect_stdout
        import original305_pre_genesis_dossier as dossier
        with patch.object(dossier,'observe_handoff',side_effect=ValueError('changed evidence')), \
             patch.object(sys,'argv',[str(m.__file__),'--plan-current']), \
             redirect_stdout(io.StringIO()) as out:
            with self.assertRaises(SystemExit) as exc:
                runpy.run_path(str(m.__file__),run_name='__main__')
        self.assertEqual(exc.exception.code,3)
        result=json.loads(out.getvalue())
        self.assertFalse(result['host_release_authorized'])
        self.assertNotIn('request_sha256',result)
