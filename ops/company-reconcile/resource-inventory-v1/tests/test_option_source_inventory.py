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
