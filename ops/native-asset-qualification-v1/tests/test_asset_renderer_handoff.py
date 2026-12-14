import copy,fcntl,importlib.util,json,os,sys,tempfile,unittest
from pathlib import Path
from types import SimpleNamespace
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import asset_renderer_handoff as h

spec=importlib.util.spec_from_file_location('renderer_scheduler_fixture',
    Path(__file__).resolve().parents[2]/'dynamic-critical-css-20261116/renderer-remote-qa-scheduler.py')
scheduler=importlib.util.module_from_spec(spec);spec.loader.exec_module(scheduler)

class Handoff(unittest.TestCase):
    def fixture(self,env='staging',root='/srv/wp',transport='registered-ssh'):
        scope='fixture:'+env
        site='https://'+env+'.fixture.test'
        path='/public/'
        record=SimpleNamespace(target=scope,environment=env,site_uuid='uuid-'+env,
            origin=site,root=root,transport=transport,transport_ready=True)
        context={'key':'a'*64,'scope':scope,'uuid':record.site_uuid,'site':site+'/',
            'path':path,'width':390,'epoch':2,'network_policy':h.POLICY,'tokens':['b'*32]}
        styles=[site+'/wp-content/plugins/fixture/a.css',site+'/wp-includes/b.css?ver=2']
        evidence={'contract':'mad4b.asset-observation.v1','context':context,'source_before_match':True,
            'source_after_match':True,'certificate_issued':False,'queue_acknowledged':False,
            'problems':['VISIBLE_GRID_PENDING_OR_UNKNOWN'],
            'observation':{'http':200,'same_origin_final':True,'final_url':site+path,
              'document_generations':2,'after':{'styles':[{'url':url} for url in styles]},
              'diagnostic_network':{'contract':h.POLICY,'blocked_requests':1,
                  'ajax_parity_verified':False,'publication_authorized':False},
              'responses':[{'url':url,'type':'stylesheet','status':200,'finished':True,
                  'document_generation':2,'same_origin':True} for url in styles]}}
        return scope,path,record,context,evidence

    def proposal(self,env='staging',**kwargs):
        scope,path,record,context,evidence=self.fixture(env,**kwargs)
        return h.propose(scope,path,record,[context],lambda c:evidence)

    def test_same_handoff_in_all_four_registered_environments(self):
        for env in ('staging','production','development','local'):
            row=self.proposal(env)
            self.assertEqual(row['state'],'ready_for_explicit_queue_admission')
            self.assertEqual(row['first_party_stylesheet_count'],2)
            self.assertEqual(row['queue_job'],{'scope':'fixture:'+env,'path':'/public/'})
            self.assertFalse(row['source_bytes_verified'])
            self.assertFalse(row['publication_authorized'])
            self.assertFalse(row['certificate_verified'])
            self.assertEqual(row['observed_contexts'][0]['problems'],['VISIBLE_GRID_PENDING_OR_UNKNOWN'])

    def test_local_source_selects_registered_local_capability(self):
        row=self.proposal('staging',root=None,transport='central_execution_adapter')
        self.assertEqual(row['state'],'ready_for_explicit_queue_admission')
        self.assertEqual(row['adapter'],'ordered-local-renderer')
        self.assertEqual(row['queue_job'],{'scope':'fixture:staging','path':'/public/'})
        row=self.proposal('staging',root=None,transport='unknown')
        self.assertEqual(row['state'],'source_adapter_required')
        self.assertNotIn('queue_job',row)

    def test_stale_cross_environment_and_unverified_evidence_rejected(self):
        scope,path,record,c,e=self.fixture()
        for key,value in [('source_after_match',False),('source_before_match',False),
                          ('certificate_issued',True),('queue_acknowledged',True)]:
            bad=copy.deepcopy(e);bad[key]=value
            self.assertEqual(h.propose(scope,path,record,[c],lambda x:bad)['state'],
                             'no_current_scoped_asset_evidence')
        bad=copy.deepcopy(e);bad['context']['scope']='fixture:production'
        self.assertEqual(h.stylesheet_urls(c,bad),[])
        bad=copy.deepcopy(e);bad['context']['epoch']=3
        self.assertEqual(h.stylesheet_urls(c,bad),[])
        bad=copy.deepcopy(e);bad['observation']['diagnostic_network']['contract']='legacy'
        self.assertEqual(h.stylesheet_urls(c,bad),[])
        with self.assertRaisesRegex(ValueError,'IDENTITY_MISMATCH'):
            h.propose(scope,path,record,[dict(c,scope='fixture:production')],lambda x:e)

    def test_stylesheet_final_document_and_same_origin_required(self):
        scope,path,record,c,e=self.fixture()
        bad=copy.deepcopy(e)
        bad['observation']['responses'][0]['document_generation']=1
        bad['observation']['responses'][1]['finished']=False
        self.assertEqual(h.stylesheet_urls(c,bad),[])
        bad=copy.deepcopy(e)
        bad['observation']['final_url']=record.origin+'/other/'
        self.assertEqual(h.stylesheet_urls(c,bad),[])
        bad=copy.deepcopy(e)
        for r in bad['observation']['responses']:r['same_origin']=False
        self.assertEqual(h.stylesheet_urls(c,bad),[])

    def test_no_implicit_route_or_private_route(self):
        scope,path,record,c,e=self.fixture()
        self.assertEqual(h.propose(scope,'/missing/',record,[c],lambda x:e)['state'],'no_current_native_route')
        for path in ('/checkout/','/wp-admin/','/xmlrpc.php','/public/?x=1','/a/../b','//foreign.test/'):
            with self.assertRaises(ValueError):h.validate_route(record.origin,path)

    def test_dynamic_route_inventory_preserves_explicit_admission(self):
        scope,path,record,c,e=self.fixture()
        other=dict(c,path='/other/',key='b'*64)
        private=dict(c,path='/checkout/',key='c'*64)
        r=h.propose_routes(scope,record,[c,other,private],lambda x:e if x==c else None)
        self.assertEqual([x['path'] for x in r['routes']],['/other/','/public/'])
        self.assertEqual(r['eligible_routes'],1)
        self.assertEqual(r['excluded_contexts'],1)
        self.assertFalse(r['queue_modified'])
        self.assertFalse(r['publication_authorized'])
        with self.assertRaises(ValueError):h.propose_routes(scope,record,[dict(c,scope='other:staging')],lambda x:e)

    def test_existing_scheduler_queue_admission_is_idempotent_and_preserves_state(self):
        row=self.proposal()
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            queue={'contract':scheduler.CONTRACT,'jobs':[{'scope':'other:staging','path':'/existing/'}]}
            state={'contract':'mad4b.renderer.remote-qa-scheduler.v1','jobs':{}}
            scheduler.atomic(root/'queue.json',queue);scheduler.atomic(root/'state.json',state)
            old=(root/'state.json').read_bytes()
            result=h.admit(row,scheduler,root)
            self.assertEqual(result['state'],'queued_not_executed')
            self.assertTrue(result['queue_modified'])
            self.assertFalse(result['browser_execution_performed'])
            self.assertFalse(result['publication_authorized'])
            expected={'contract':scheduler.CONTRACT,'jobs':[*queue['jobs'],row['queue_job']]}
            self.assertEqual(scheduler.read_json(root/'queue.json'),expected)
            self.assertEqual(h.admit(row,scheduler,root)['state'],'already_queued')
            self.assertEqual((root/'state.json').read_bytes(),old)

    def test_scheduler_lock_and_not_ready_proposal_never_modify_queue(self):
        row=self.proposal()
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            queue={'contract':scheduler.CONTRACT,'jobs':[]}
            scheduler.atomic(root/'queue.json',queue)
            with self.assertRaises(ValueError):h.admit(dict(row,state='no_current_scoped_asset_evidence'),scheduler,root)
            fd=os.open(root/'scheduler.lock',os.O_CREAT|os.O_RDWR,0o600)
            try:
                fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
                with self.assertRaises(BlockingIOError):h.admit(row,scheduler,root)
            finally:os.close(fd)
            self.assertEqual(scheduler.read_json(root/'queue.json'),queue)

if __name__=='__main__':unittest.main()
