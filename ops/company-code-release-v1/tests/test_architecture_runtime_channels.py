import pathlib,sys,unittest
ROOT=pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
from architecture_runtime_review import normalize_runtime_channels
from architecture_redis_window import compare_redis_window

class ChannelsTest(unittest.TestCase):
    def sample(self):
        return {'object_cache':{'lane':'litespeed_instance_counter_delta','state':'OBSERVED','source_sha256':'a'*64,
            'counts':{'reads':4,'local_hits':2,'backend_hits':1,'local_misses':0,'backend_misses':1,'backend_set_attempts':1,'private':'not-exported'},
            'certifies_backend_mutations':False,'certifies_delete_history':False},
            'http':{'lane':'wordpress_http_api_hooks','total':2,'groups':[{'method':'GET','event':'PRE_CONTINUES','count':1,'url':'not-exported'},{'method':'GET','event':'API_BLOCKED','count':1}],
            'truncated':False,'certifies_network_transmission':False,'certifies_complete_history':False}}
    def test_counter_validation(self):
        p=self.sample();r=normalize_runtime_channels(p)
        self.assertEqual(r['object_cache']['counts']['reads'],4)
        self.assertNotIn('not-exported',str(r))
        self.assertFalse(r['http']['certifies_network_transmission'])
        p['object_cache']['counts']['reads']=9
        with self.assertRaises(ValueError):normalize_runtime_channels(p)
        p=self.sample();p['http']['total']=3
        with self.assertRaises(ValueError):normalize_runtime_channels(p)
        p=self.sample();p['http']['certifies_network_transmission']=True
        with self.assertRaises(ValueError):normalize_runtime_channels(p)
    def test_redis_service_not_request(self):
        def info(r,get,set_,delete):
            return 'run_id:'+r+'\n'+''.join(f'cmdstat_{k}:calls={v},usec=0,rejected_calls=0,failed_calls=0\n' for k,v in [('get',get),('set',set_),('del',delete)])
        a=info('a'*40,10,5,1);b=info('a'*40,14,7,2)
        r=compare_redis_window(a,b)
        self.assertEqual(r['counts']['read']['calls'],4)
        self.assertEqual(r['counts']['write']['calls'],2)
        self.assertEqual(r['counts']['delete']['calls'],1)
        self.assertFalse(r['certifies_request_attribution'])
        self.assertEqual(compare_redis_window(a,info('b'*40,14,7,2))['state'],'UNRESOLVED')
        self.assertEqual(compare_redis_window(a,info('a'*40,9,7,2))['state'],'UNRESOLVED')

    def test_filesystem_conservation_and_privacy(self):
        p=self.sample()
        p['filesystem']={'lane':'bounded_file_endpoint_snapshot','scopes':[{'scope':'uploads','state':'OBSERVED','counts':{'before':2,'after':2,'added':1,'removed':1,'changed':1,'private':'not-exported'}}],
                         'certifies_writer_attribution':False,'certifies_complete_history':False}
        r=normalize_runtime_channels(p)
        self.assertEqual(r['filesystem']['scopes'][0]['counts']['changed'],1)
        self.assertNotIn('not-exported',str(r))
        p['filesystem']['scopes'][0]['counts']['after']=4
        with self.assertRaises(ValueError):normalize_runtime_channels(p)
        p['filesystem']['scopes'][0]['state']='UNRESOLVED'
        with self.assertRaises(ValueError):normalize_runtime_channels(p)
        p['filesystem']['scopes'][0]['counts']=None
        self.assertIsNone(normalize_runtime_channels(p)['filesystem']['scopes'][0]['counts'])
