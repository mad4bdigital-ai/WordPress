import hashlib,sys,unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import renderer_queue_observation as m

class RendererQueue(unittest.TestCase):
    def setUp(self):
        self.a={'scope':'fixture-a:staging','path':'/a/'}
        self.b={'scope':'fixture-b:staging','path':'/b/'}
        self.queue={'contract':m.QUEUE_CONTRACT,'jobs':[self.a,self.b]}
        self.key=lambda j:hashlib.sha256((j['scope']+'|'+j['path']).encode()).hexdigest()
        self.state={'contract':m.STATE_CONTRACT,'jobs':{
            self.key(self.a):{'status':'deferred','due':90,'last_attempt':30,'deferrals':3},
            self.key(self.b):{'status':'ready','due':80,'last_attempt':10,'deferrals':0}}}
        self.properties={'LoadState':'loaded','NeedDaemonReload':'no','ActiveState':'inactive',
            'ExecStart':'{ path=/usr/bin/python3 ; argv[]=/usr/bin/python3 '+m.SCRIPT+' ; ignore_errors=no }'}
        self.timers=[{'activates':m.UNIT,'unit':'mad4b-remote-renderer-qa.timer'}]
    def test_bound_command(self):
        self.assertTrue(m.bound_service(self.properties))
        self.assertFalse(m.bound_service(dict(self.properties,NeedDaemonReload='yes')))
        self.assertFalse(m.bound_service(dict(self.properties,ExecStart=self.properties['ExecStart'].replace(' ; ignore_errors',' --extra ; ignore_errors'))))
    def test_oldest_attempt_first(self):
        result=m.project(self.queue,self.state,100)
        self.assertEqual(result['pending_review_order'],[self.key(self.b),self.key(self.a)])
        self.assertFalse(result['authorizing'])
        self.assertTrue(all(not j['execution_authorized'] and not j['certificate_verified'] for j in result['jobs']))
    def test_held_and_future_excluded(self):
        self.state['jobs'][self.key(self.a)]['status']='hold_diagnostic'
        self.state['jobs'][self.key(self.b)]['due']=101
        self.assertEqual(m.project(self.queue,self.state,100)['pending_review_order'],[])
    def test_missing_state_not_inferred(self):
        self.state['jobs']={}
        r=m.project(self.queue,self.state,100)
        self.assertTrue(all(j['state']=='unobserved' for j in r['jobs']))
        self.assertEqual(r['pending_review_order'],[])
    def test_invalid_scope_and_duplicate(self):
        for bad in [dict(self.a,scope='fixture-a:unknown'),dict(self.a,path='/checkout/'),self.b]:
            with self.assertRaises(ValueError):m.project(dict(self.queue,jobs=[bad,self.b]),self.state,100)
    def test_registered_environment_parity(self):
        for env in ('staging','production','development','local'):
            job=dict(self.a,scope='fixture-a:'+env)
            state={'contract':m.STATE_CONTRACT,'jobs':{self.key(job):{'status':'ready','due':0,'last_attempt':0,'deferrals':0}}}
            observed=m.project(dict(self.queue,jobs=[job]),state,100)
            self.assertEqual(observed['pending_review_order'],[self.key(job)])
            self.assertFalse(observed['authorizing'])
    def test_unbound_service_does_not_read(self):
        with patch.object(m,'read_private') as read:
            self.assertEqual(m.observe(self.timers,{},100)['state'],'renderer_service_not_bound')
        read.assert_not_called()
    def test_bound_service_projects(self):
        with patch.object(m,'read_private',side_effect=[self.queue,self.state]):
            result=m.observe(self.timers,{m.UNIT:self.properties},100)
        self.assertEqual(result['unit'],m.UNIT)
        self.assertEqual(len(result['jobs']),2)
    def test_unreadable_queue_is_unknown(self):
        with patch.object(m,'read_private',side_effect=OSError):
            result=m.observe(self.timers,{m.UNIT:self.properties},100)
        self.assertEqual(result['state'],'renderer_queue_unobserved')
    def test_foreign_state_not_admitted(self):
        self.state['jobs']['foreign']={'status':'ready','due':0,'last_attempt':0,'deferrals':0}
        self.assertEqual(len(m.project(self.queue,self.state,100)['jobs']),2)

if __name__=='__main__':unittest.main()
