import copy
import json
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
import optional_wpcli_scheduler as s

SCOPE='egypt-tour-gates:staging'
DIGEST='a'*64

class WindowTests(unittest.TestCase):
    def test_bounded_identity_and_no_extension(self):
        d={}
        self.assertEqual(s.request_deployment_window(d,SCOPE,DIGEST,100),'reserved')
        first=copy.deepcopy(d)
        self.assertEqual(s.request_deployment_window(d,SCOPE,DIGEST,110),'already_reserved')
        self.assertEqual(s.request_deployment_window(d,'all-royal-egypt:staging',DIGEST,110),'reservation_busy')
        self.assertEqual(s.request_deployment_window(d,SCOPE,'b'*64,110),'reservation_busy')
        self.assertEqual(d,first)
        self.assertIsNotNone(s.active_deployment_window(d,219))
        self.assertIsNone(s.active_deployment_window(d,220))
        self.assertEqual(s.request_deployment_window(d,SCOPE,DIGEST,699),'reservation_cooldown')
        self.assertEqual(s.request_deployment_window(d,SCOPE,DIGEST,700),'reserved')
        self.assertNotEqual(d[s.DEPLOYMENT_WINDOW_KEY]['id'],first[s.DEPLOYMENT_WINDOW_KEY]['id'])

    def test_release_exact_id_only(self):
        d={};s.request_deployment_window(d,SCOPE,DIGEST,100)
        i=d[s.DEPLOYMENT_WINDOW_KEY]['id']
        self.assertEqual(s.release_deployment_window(d,'0'*32,101),'reservation_not_matched')
        self.assertIsNotNone(s.active_deployment_window(d,101))
        self.assertEqual(s.release_deployment_window(d,i,102),'released')
        self.assertIsNone(s.active_deployment_window(d,102))
        self.assertEqual(s.request_deployment_window(d,SCOPE,DIGEST,103),'reservation_cooldown')
        self.assertEqual(s.request_deployment_window(d,SCOPE,DIGEST,700),'reserved')
        self.assertEqual(s.release_deployment_window(d,i,701),'reservation_not_matched')

    def test_invalid_input_and_tampered_state(self):
        for scope,digest in [('x',DIGEST),('../x:staging',DIGEST),(SCOPE,'bad')]:
            with self.assertRaises(ValueError):s.request_deployment_window({},scope,digest,100)
        d={};s.request_deployment_window(d,SCOPE,DIGEST,100)
        d[s.DEPLOYMENT_WINDOW_KEY]['expires']=99999
        self.assertIsNone(s.active_deployment_window(d,101))
        with self.assertRaises(ValueError):s.request_deployment_window(d,SCOPE,DIGEST,101)
        with self.assertRaises(ValueError):s.release_deployment_window(d,'invalid',101)

    def test_monotonic_future_never_active(self):
        d={};s.request_deployment_window(d,SCOPE,DIGEST,100)
        self.assertIsNone(s.active_deployment_window(d,99))

class SchedulerIntegration(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.state=Path(self.tmp.name)/'state.json'
        self.boot=Path('/proc/sys/kernel/random/boot_id').read_text().strip()
        self.data={'contract':'mad4b.optional-wpcli-scheduler.v1','boot':self.boot,
                   'tasks':{k:{'due':3000,'deferrals':0} for k in s.TASKS}}
        self.data['tasks']['source']={'due':1,'deferrals':4,'retry_after':900}
        self.state.write_text(json.dumps(self.data))
        self.mono=100
        self.unit={'active':'inactive','result':'success','status':'0','marker':'1','started':'1'}
        self.mock_gate=SimpleNamespace(returncode=0)
        for name,value in [('STATE',self.state),('status',lambda unit:dict(self.unit)),
                ('report_ns',lambda task:None),('epoch',lambda site:None),
                ('child_refresh_needed',lambda:None),('dependency_order',lambda rows,now:(['source'],{})),
                ('prefer_shared_observation',lambda order,rows,now:(order,False)),
                ('check_renewal_window',lambda now:None),('shared_slot_idle',lambda:True)]:
            patcher=patch.object(s,name,value);patcher.start();self.addCleanup(patcher.stop)
        patcher=patch.object(s.time,'time',return_value=1000);patcher.start();self.addCleanup(patcher.stop)
        patcher=patch.object(s.time,'monotonic',side_effect=lambda:self.mono);patcher.start();self.addCleanup(patcher.stop)
        patcher=patch.object(s.subprocess,'run',return_value=self.mock_gate)
        self.calls=patcher.start();self.addCleanup(patcher.stop)

    def reserve(self):return s.run(reserve_deployment=(SCOPE,DIGEST))

    def test_request_and_yield_do_not_dispatch_or_change_retry(self):
        r=self.reserve();self.assertEqual(r['decision'],'plugin_deployment_reserved')
        self.assertFalse(r['dispatched']);self.assertFalse(r['plugin_deployment_window']['deployment_authorized'])
        self.assertFalse(r['plugin_deployment_window']['resource_admitted'])
        self.mono=101;r=s.run()
        self.assertEqual(r['decision'],'yield_optional_maintenance_to_plugin_deployment_window')
        self.calls.assert_not_called()
        self.assertEqual(json.loads(self.state.read_text())['tasks']['source'],self.data['tasks']['source'])

    def test_existing_worker_is_not_stopped(self):
        self.unit['active']='active'
        r=self.reserve();self.assertFalse(r['plugin_deployment_window']['optional_scheduler_idle'])
        self.mono=101;self.assertEqual(s.run()['decision'],'optional_job_running')
        self.calls.assert_not_called()

    def test_signed_renewal_precedence(self):
        self.reserve()
        with patch.object(s,'check_renewal_window',return_value=1050):
            self.assertEqual(s.run()['decision'],'yield_optional_maintenance_to_original312_renewal_window')
        self.calls.assert_not_called()

    def test_expiry_restores_existing_admission(self):
        self.reserve();self.mono=220
        self.mock_gate.returncode=75
        r=s.run()
        self.assertEqual(r['decision'],'resource_or_signed_priority_defer')
        self.assertFalse(r['dispatched'])
        self.calls.assert_called_once()
        self.assertIn('mad4b-optional-work-admission.py',str(self.calls.call_args))

    def test_release_restores_normal_scheduler_next_cycle(self):
        r=self.reserve()
        self.assertEqual(s.run(release_deployment=r['plugin_deployment_window']['id'])['decision'],'plugin_deployment_released')
        self.calls.assert_not_called()
        r=s.run();self.assertEqual(r['decision'],'queued_original_unit');self.assertTrue(r['dispatched'])

    def test_read_only_inspection_does_not_modify_state(self):
        self.reserve();before=self.state.read_bytes()
        r=s.run(inspect=True);self.assertTrue(r['plugin_deployment_window']['active'])
        self.assertEqual(self.state.read_bytes(),before);self.calls.assert_not_called()

    def test_boot_change_drops_lease(self):
        self.reserve();d=json.loads(self.state.read_text());d['boot']='prior';self.state.write_text(json.dumps(d))
        self.mock_gate.returncode=75
        self.assertFalse(s.run()['plugin_deployment_window']['active'])
        self.assertNotIn(s.DEPLOYMENT_WINDOW_KEY,json.loads(self.state.read_text()))

if __name__=='__main__':unittest.main()
