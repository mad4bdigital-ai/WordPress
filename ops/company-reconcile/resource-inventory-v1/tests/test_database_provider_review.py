import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_provider_review import references,review
class ProviderReviewTests(unittest.TestCase):
    def test_exact_literal_references_only(self):
        lines=["a:wp-content/plugins/one/src/a.php:5:$wpdb->prefix . 'items';",
               "a:wp-content/plugins/two/src/b.php:7:$wpdb->prefix.'items';",
               "a:wp-content/plugins/three/tests/a.php:5:$wpdb->prefix.'items';",
               "a:wp-content/plugins/four/src/a.php:5:$wpdb->prefix.'items' . $suffix;"]
        self.assertEqual([x['component'] for x in references(lines,{'items'})['items']],['one','two'])
    def test_reference_does_not_establish_owner(self):
        c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,
            'target_site_uuid':'target','target_environment':'production','tables':[{'table':'items','state':'SOURCE_ONLY_PROVIDER_REVIEW'},{'table':'local','state':'PRESERVE_TARGET_ONLY'}]}
        r=review(c,'a'*40,{'items':[{'component':'one'}]})
        self.assertFalse(r['tables'][0]['owner_verified'])
        self.assertFalse(r['tables'][0]['migration_eligible'])
        self.assertEqual(r['tables'][1]['state'],'PRESERVE_TARGET_ONLY')
    def test_unknown_remains_unknown(self):
        c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,
            'target_site_uuid':'target','target_environment':'production','tables':[{'table':'unknown','state':'SOURCE_ONLY_PROVIDER_REVIEW'}]}
        self.assertEqual(review(c,'a'*40,{})['tables'][0]['state'],'PROVIDER_NOT_IDENTIFIED')
