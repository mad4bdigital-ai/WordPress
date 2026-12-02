import pathlib, subprocess, json, unittest
class RestMethodsTest(unittest.TestCase):
    def test_literal_and_dynamic_methods(self):
        script=pathlib.Path(__file__).resolve().parents[1]/'architecture_source_tokens.php'
        source="<?php register_rest_route('x/v1','/a',['methods'=>'GET, POST']); register_rest_route('x/v1','/a',['methods'=>$dynamic]);"
        result=json.loads(subprocess.check_output(['php',str(script)],input=source.encode()))['evidence']
        self.assertEqual(result[0]['methods'],['GET','POST'])
        self.assertEqual(result[1]['method_resolution'],'UNRESOLVED')
