import pathlib, subprocess, json, unittest
class RestMethodsTest(unittest.TestCase):
    def test_literal_and_dynamic_methods(self):
        script=pathlib.Path(__file__).resolve().parents[1]/'architecture_source_tokens.php'
        source="<?php register_rest_route('x/v1','/a',['methods'=>'GET, POST']); register_rest_route('x/v1','/a',['methods'=>$dynamic]);"
        result=json.loads(subprocess.check_output(['php',str(script)],input=source.encode()))['evidence']
        self.assertEqual(result[0]['methods'],['GET','POST'])
        self.assertEqual(result[1]['method_resolution'],'UNRESOLVED')

    def test_constants_nested_and_unknown(self):
        script=pathlib.Path(__file__).resolve().parents[1]/'architecture_source_tokens.php'
        source=r"""<?php
register_rest_route('x/v1','/a',[
 ['methods'=>\WP_REST_Server::READABLE,'callback'=>'read','permission_callback'=>'allow'],
 ['methods'=>WP_REST_Server::EDITABLE,'callback'=>[$this,'edit']],
 ['methods'=>$dynamic,'callback'=>'unknown'],
],true);
register_rest_route('x/v1','/b',array('methods'=>array('DELETE','HEAD')));
register_rest_route('x/v1','/c',['methods'=>WP_REST_Server::ALLMETHODS]);
register_rest_route('x/v1','/d',['methods'=>['GET'] + ['POST']]);
register_rest_route('x/v1','/e',['methods'=>'GET', ...$dynamic]);
register_rest_route('x/v1','/f',['methods'=>WP_REST_Server::CREATABLE]);
register_rest_route('x/v1','/g',['methods'=>WP_REST_Server::DELETABLE]);
"""
        rows=json.loads(subprocess.check_output(['php',str(script)],input=source.encode()))['evidence']
        self.assertEqual(rows[0]['methods'],['GET','POST','PUT','PATCH'])
        self.assertEqual(rows[0]['method_resolution'],'UNRESOLVED')
        self.assertEqual(rows[0]['endpoints'][0]['callback'],'read')
        self.assertEqual(rows[0]['endpoints'][0]['permission_callback'],'allow')
        self.assertTrue(rows[0]['override'])
        self.assertIsNone(rows[0]['endpoints'][1]['callback'])
        self.assertEqual(rows[1]['methods'],['DELETE','HEAD'])
        self.assertEqual(rows[2]['methods'],['GET','POST','PUT','PATCH','DELETE'])
        self.assertEqual(rows[3]['method_resolution'],'UNRESOLVED')
        self.assertEqual(rows[4]['method_resolution'],'UNRESOLVED')
        self.assertEqual(rows[5]['methods'],['POST'])
        self.assertEqual(rows[6]['methods'],['DELETE'])
