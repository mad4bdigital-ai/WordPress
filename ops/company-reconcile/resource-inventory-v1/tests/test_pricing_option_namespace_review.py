import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from pricing_option_namespace_review import review,CONTRACT

class NamespaceTests(unittest.TestCase):
    def setUp(self):
        self.o={'contract':CONTRACT,'read_only':True,'source_slug':'old-pricing',
                'destination_slug':'dynamic-pricing-controls','storage_type':'separate','option_prefix':True,
                'stored_fields':['tax_percent','service_fee_percent','pricing_engine_enabled'],
                'runtime_fields':['tax_percent','service_fee_percent','pricing_engine_enabled','new_repeater'],
                'prepared_fields':['tax_percent','service_fee_percent','pricing_engine_enabled','new_repeater','tab_layout'],
                'destination_registered':False,'physical_options':[
                    {'name':'old-pricing_tax_percent','bytes':1,'autoload':'on'},
                    {'name':'old-pricing_new_repeater','bytes':250,'autoload':'off'},
                    {'name':'old-pricing_old_mode','bytes':0,'autoload':'no'}]}
    def test_dynamic_exact_namespace(self):
        r=review(self.o);self.assertEqual(r['physical_option_count'],3)
        self.assertEqual(r['outside_runtime'],['old_mode'])
        self.assertEqual(r['runtime_without_physical_option'],['pricing_engine_enabled','service_fee_percent'])
        self.assertEqual(r['physical_bytes'],251)
        self.assertFalse(r['authorizing']);self.assertFalse(r['raw_value_equality_verified'])
    def test_destination_collision(self):
        self.o['physical_options'].append({'name':'dynamic-pricing-controls_tax_percent','bytes':1,'autoload':'on'})
        r=review(self.o);self.assertEqual(r['state'],'CONFLICT_REVIEW')
        self.assertEqual([x['state'] for x in r['mapping'] if x['source'].endswith('tax_percent')],['DESTINATION_EXISTS'])
    def test_unmapped_destination_conflict(self):
        self.o['physical_options'].append({'name':'dynamic-pricing-controls_other','bytes':0,'autoload':'off'})
        self.assertEqual(review(self.o)['state'],'CONFLICT_REVIEW')
    def test_registered_destination(self):
        self.o['destination_registered']=True;self.assertEqual(review(self.o)['state'],'CONFLICT_REVIEW')
    def test_group_conflict(self):
        self.o['physical_options'].append({'name':'old-pricing','bytes':1,'autoload':'off'})
        self.assertEqual(review(self.o)['state'],'CONFLICT_REVIEW')
    def test_reject_duplicate_rows(self):
        self.o['physical_options'].append(copy.deepcopy(self.o['physical_options'][0]))
        with self.assertRaisesRegex(ValueError,'METADATA_INVALID'):review(self.o)
    def test_reject_actual_values(self):
        self.o['physical_options'][0]['value']='fixture'
        with self.assertRaisesRegex(ValueError,'METADATA_ONLY'):review(self.o)
    def test_reject_other_namespace(self):
        self.o['physical_options'][0]['name']='other_option'
        with self.assertRaisesRegex(ValueError,'OUTSIDE'):review(self.o)
    def test_reject_unprefixed(self):
        self.o['option_prefix']=False
        with self.assertRaisesRegex(ValueError,'PREFIXED'):review(self.o)
    def test_dynamic_large_inventory(self):
        self.o['physical_options'] += [{'name':f'old-pricing_extra_{i}','bytes':0,'autoload':'off'} for i in range(1200)]
        self.assertEqual(review(self.o)['physical_option_count'],1203)
