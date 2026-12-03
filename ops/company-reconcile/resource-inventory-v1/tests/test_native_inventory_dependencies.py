import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from native_inventory_dependencies import review,project,ident
class InventoryDependencyTests(unittest.TestCase):
    def fixture(self):
        return {"languages":["en","fr"],"default_language":"en",
                "post_types":{"tour-rates":{"public":True}},
                "taxonomies":{"season":{"object_types":["tour-rates"]}},
                "wpml_translation_policy":{"custom_posts_sync_option":{"tour-rates":1},
                    "taxonomies_sync_option":{"season":1},"custom_fields_translation":{"currency":1}},
                "jet_definition_families":{"post_type":[{"identity":"tour-rates","field_types":{"currency":"select"},
                    "option_sources":{"currency":{"source":"glossary","glossary_id":"18"}},
                    "definition_sha256":"a"*64}],"glossary":[{"identity":"Currencies","local_id":"18"}]},
                "jet_definitions":{"jet_taxonomies":[{"slug":"season","field_types":{},"option_sources":[],
                    "definition_sha256":"b"*64}]}}
    def test_translation_drift_precedes_schema(self):
        a=self.fixture();b=copy.deepcopy(a);b["wpml_translation_policy"]["taxonomies_sync_option"]["season"]=0
        r=review(a,b);p=r["plan"];ix={x["identity"]:x for x in p["resources"]}
        k=ident("wpml","taxonomies_sync_option","season");s=ident("registered_schema","taxonomy","season")
        self.assertEqual(ix[k]["state"],"NATIVE_OWNER_REVIEW_REQUIRED")
        self.assertEqual(ix[s]["state"],"WAIT_FOR_DEPENDENCY_READBACK")
        self.assertLess(p["order"].index(k),p["order"].index(s))
        self.assertFalse(r["authorizing"])
    def test_numeric_glossary_identity_never_assumed(self):
        a=self.fixture();b=copy.deepcopy(a)
        b["jet_definition_families"]["glossary"][0]["local_id"]="77"
        b["jet_definition_families"]["post_type"][0]["option_sources"]["currency"]["glossary_id"]="77"
        r=review(a,b);p=r["plan"];ix={x["identity"]:x for x in p["resources"]}
        k=ident("native_candidate","glossary","Currencies")
        self.assertEqual(ix[k]["state"],"FINGERPRINT_UNRESOLVED")
        self.assertFalse(p["closure_verified"])
    def test_duplicate_definition_is_not_equal(self):
        a=self.fixture();a["jet_definition_families"]["post_type"]*=2
        n,_,issues=project(a)
        self.assertTrue(any(x["reason"]=="DUPLICATE_DEFINITION" for x in issues))
        self.assertIsNone(next(x["fingerprint"] for x in n if x["identity"]==ident("jet_definition","post_type","tour-rates")))
    def test_missing_policy_stays_unresolved(self):
        a=self.fixture();b=copy.deepcopy(a);del b["wpml_translation_policy"]["taxonomies_sync_option"]["season"]
        r=review(a,b)
        self.assertEqual(next(x["state"] for x in r["plan"]["resources"] if x["identity"]==ident("wpml","taxonomies_sync_option","season")),"FINGERPRINT_UNRESOLVED")
    def test_no_inventory_not_complete(self):
        r=review({},{});self.assertIsNone(r["plan"]);self.assertFalse(r["automatic_projection_complete"])
