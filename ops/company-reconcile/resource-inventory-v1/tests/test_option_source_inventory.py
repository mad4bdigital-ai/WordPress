import json,pathlib,subprocess,unittest
ROOT=pathlib.Path(__file__).resolve().parents[1]
class OptionSourceInventory(unittest.TestCase):
    def run_php(self,body):
        source=(ROOT/'inventory-read.php').read_text().split('global $wpdb;require_once ABSPATH.',1)[0]
        return json.loads(subprocess.check_output(['php'],input=(source+'\nfunction is_serialized($v){return false;} function wp_json_encode($v){return json_encode($v);}\n'+body).encode()))
    def test_nested_legacy_and_extension_sources(self):
        r=self.run_php('''echo json_encode(mad4b_inventory_option_sources([['name'=>'rows','type'=>'repeater','repeater-fields'=>[['name'=>'choice','type'=>'select','options_from_glossary'=>true,'glossary_id'=>7,'default'=>'private-value'],['name'=>'extension','type'=>'future','options_source'=>'future_provider','api_token'=>'private-value']]]]));''')
        self.assertEqual(r['rows/choice']['source_state'],'LEGACY_GLOSSARY')
        self.assertEqual(r['rows/choice']['glossary_id'],'7')
        self.assertEqual(r['rows/extension']['source'],'future_provider')
        self.assertNotIn('private-value',json.dumps(r))
    def test_registry_array_and_conflict(self):
        r=self.run_php('''class FixtureTag{} class OtherTag{} echo json_encode(mad4b_inventory_registered_providers(['tag'=>['class'=>FixtureTag::class,'instance'=>new FixtureTag()], 'conflict'=>['class'=>OtherTag::class,'instance'=>new FixtureTag()]]));''')
        self.assertEqual(r['tag']['class'],'fixturetag')
        self.assertEqual(r['conflict']['state'],'REGISTRY_CLASS_CONFLICT')
    def test_glossary_local_identity_not_field_schema(self):
        r=self.run_php('''echo json_encode(mad4b_inventory_jet_families([['id'=>'11','status'=>'glossary','labels'=>'{"name":"Choice"}','meta_fields'=>'[{"value":"private-value","label":"private-label"}]']]));''')
        self.assertEqual(r['glossary'][0]['local_id'],'11')
        self.assertEqual(r['glossary'][0]['glossary_option_count'],1)
        self.assertNotIn('private-value',json.dumps(r))

    def test_provider_hook_reflection_does_not_call_callback(self):
        import base64
        fixture="""<?php
class BaseFixture {public function apply_options($options,$field){throw new RuntimeException('must not run');}}
class ChildFixture extends BaseFixture {public $source_name='future';}
function fixture_cb(){return static function($options,$field){if(($field['options_source']??'')!=='shared_dynamic')return $options;throw new RuntimeException('must not run');};}
"""
        encoded=base64.b64encode(fixture.encode()).decode()
        body="$tmp=sys_get_temp_dir().'/mad4b-option-fixture-'.bin2hex(random_bytes(8));mkdir($tmp,0700);$path=$tmp.'/provider.php';file_put_contents($path,base64_decode('"+encoded+"'));try{define('WP_PLUGIN_DIR',$tmp);require $path;$GLOBALS['wp_filter']=['jet-engine/meta-fields/field-options'=>(object)['callbacks'=>[10=>[['function'=>[new ChildFixture(),'apply_options'],'accepted_args'=>2]],50=>[['function'=>fixture_cb(),'accepted_args'=>2]]]]];echo json_encode(mad4b_inventory_option_source_providers());}finally{unlink($path);rmdir($tmp);}"
        r=self.run_php(body)
        self.assertEqual(r[0]['source_name'],'future')
        self.assertEqual(r[0]['declaring_method_class'],'basefixture')
        self.assertEqual(r[0]['provider_class_source']['class'],'childfixture')
        self.assertEqual(r[1]['selector_candidates'],['shared_dynamic'])
        self.assertTrue(all(not x['callback_executed'] for x in r))
