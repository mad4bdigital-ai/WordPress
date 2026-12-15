"""No network: exercise historical isolation and relative regression."""
import copy
import hashlib
import io
import json
import unittest
import zipfile
from tools.hotpath_performance_history import compare, collect, CONTRACT


def evidence(n, duration, origin='https://example.invalid', mode='raw_http'):
    def row(path, status=200):
        return {'url':origin+path,'curl_exit':0,'http_status':status,
                'hcdn_challenge':False,'total_seconds':duration}
    return {'contract':CONTRACT,'source_sha':format(n,'040x'),'origin':origin,
            'capture_mode':mode,'read_only':True,'mutation_performed':False,
            'authority_granted':False,'acceptance_authorized':False,'validation_failures':[],
            'targets':{'rest-core-types':row('/core'),'rest-wpml':row('/wpml'),
                       'mcp-chatgpt':row('/mcp',401)}}


class HistoryTests(unittest.TestCase):
    def setUp(self):
        self.old=[evidence(i,v) for i,v in enumerate([1,1.1,1.2],1)]

    def test_uniform_slowdown_detected(self):
        r=compare(evidence(4,9),self.old)
        self.assertTrue(r['general_rest_regression'])
        self.assertEqual(len(r['regressions']),3)
        self.assertFalse(r['authorizing'])

    def test_normal_and_isolated_mcp(self):
        now=evidence(4,1.2)
        self.assertEqual(compare(now,self.old)['regressions'],[])
        now['targets']['mcp-chatgpt']['total_seconds']=5
        self.assertEqual(compare(now,self.old)['regressions'],['mcp-chatgpt'])

    def test_missing_history_not_pass(self):
        r=compare(evidence(4,99),self.old[:2])
        self.assertEqual(r['endpoints']['mcp-chatgpt']['state'],'historical_baseline_unavailable')

    def test_cross_origin_mode_source_and_bad_evidence_excluded(self):
        for edit in ({'origin':'https://other.invalid'},{'capture_mode':'browser_fallback'},
                     {'source_sha':format(4,'040x')},{'validation_failures':['error']},
                     {'authority_granted':True}):
            old=copy.deepcopy(self.old)
            old[0].update(edit)
            self.assertEqual(compare(evidence(4,10),old)['endpoints']['mcp-chatgpt']['sample_count'],2)

    def test_duplicate_sources_not_independent_samples(self):
        self.assertEqual(compare(evidence(4,10),[self.old[0]]*5)['endpoints']['mcp-chatgpt']['sample_count'],1)

    def test_route_status_and_transport_isolation(self):
        for edit in ({'url':'https://example.invalid/other'},{'http_status':500},{'curl_exit':28}):
            old=copy.deepcopy(self.old)
            old[0]['targets']['mcp-chatgpt'].update(edit)
            self.assertEqual(compare(evidence(4,10),old)['endpoints']['mcp-chatgpt']['sample_count'],2)

    def test_collector_checks_workflow_artifact_identity(self):
        repo='owner/repo'; old=self.old[0]; sha=old['source_sha']
        out=io.BytesIO()
        with zipfile.ZipFile(out,'w') as z:
            z.writestr('mcp-hotpath/diagnostic.json',json.dumps(old))
        raw=out.getvalue()
        run={'id':1,'head_sha':sha,'head_branch':'master','event':'push','status':'completed',
             'conclusion':'success','head_repository':{'full_name':repo}}
        art={'id':2,'name':'mad4b-wpml-external-http-'+sha,'expired':False,
             'size_in_bytes':len(raw),'digest':'sha256:'+hashlib.sha256(raw).hexdigest()}
        def api(path):
            if '/workflows/' in path:return json.dumps({'workflow_runs':[run]}).encode()
            if '/runs/' in path:return json.dumps({'artifacts':[art]}).encode()
            return raw
        args=(repo,'test.yml',format(4,'040x'))
        self.assertEqual(collect(*args,api=api)['observations'],[old])
        art['digest']='sha256:'+'0'*64
        self.assertEqual(collect(*args,api=api)['observations'],[])
        run['event']='pull_request'
        self.assertEqual(collect(*args,api=api)['observations'],[])


if __name__=='__main__':
    unittest.main()
