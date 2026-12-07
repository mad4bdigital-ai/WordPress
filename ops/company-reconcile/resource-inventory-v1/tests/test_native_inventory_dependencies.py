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

    def test_different_local_id_is_only_a_candidate(self):
        a=self.fixture();b=copy.deepcopy(a)
        a["jet_definition_families"]["glossary"][0]["definition_sha256"]="a"*64
        b["jet_definition_families"]["glossary"][0].update(local_id="77",definition_sha256="b"*64)
        row=review(a,b)["option_reference_review"]["rows"][0]
        self.assertEqual(row["target_candidate_local_id"],"77")
        self.assertEqual(row["state"],"TARGET_REFERENCE_CANDIDATE_REVIEW")
        self.assertFalse(row["definition_fingerprint_matches"])
        self.assertFalse(row["mutation_eligible"])
        self.assertFalse(row["effective_domain_verified"])
    def test_duplicate_target_label_is_not_selected(self):
        a=self.fixture();b=copy.deepcopy(a)
        b["jet_definition_families"]["glossary"].append({"identity":"Currencies","local_id":"77"})
        row=review(a,b)["option_reference_review"]["rows"][0]
        self.assertEqual(row["state"],"TARGET_PROVIDER_IDENTITY_AMBIGUOUS")
        self.assertIsNone(row["target_candidate_local_id"])
    def test_missing_provider_is_not_inferred_from_same_numeric_id(self):
        a=self.fixture();b=copy.deepcopy(a)
        b["jet_definition_families"]["glossary"][0]["identity"]="Different"
        row=review(a,b)["option_reference_review"]["rows"][0]
        self.assertEqual(row["state"],"TARGET_PROVIDER_NOT_FOUND")
        self.assertIsNone(row["target_candidate_local_id"])
    def test_query_projection_conflict_is_explicit(self):
        a=self.fixture();b=copy.deepcopy(a)
        for inv,local,label in ((a,"18","name"),(b,"77","slug")):
            inv["jet_definition_families"]["query"]=[{"identity":"Seasons","local_id":local}]
            inv["jet_definition_families"]["post_type"][0]["option_sources"]["currency"]={
                "source":"query","query_id":local,"query_value_field":"term_id","query_label_field":label}
        row=review(a,b)["option_reference_review"]["rows"][0]
        self.assertEqual(row["state"],"QUERY_PROJECTION_DIFFERS")
        self.assertFalse(row["mutation_eligible"])
    def test_target_only_reference_preserved(self):
        a=self.fixture();b=copy.deepcopy(a)
        a["jet_definition_families"]["post_type"][0]["option_sources"]={}
        row=review(a,b)["option_reference_review"]["rows"][0]
        self.assertEqual(row["state"],"PRESERVE_TARGET_ONLY_REFERENCE")

    def test_invalid_local_ids_never_form_provider_candidates(self):
        for local in (True, False, 0, -1, "01", "0", " 18", 18.0, None):
            with self.subTest(local=local):
                a=self.fixture()
                a["jet_definition_families"]["glossary"][0]["local_id"]=local
                a["jet_definition_families"]["post_type"][0]["option_sources"]["currency"]["glossary_id"]=local
                nodes,_,issues=project(a)
                self.assertFalse(any(x["identity"]==ident("native_candidate","glossary","Currencies") for x in nodes))
                self.assertTrue(any(x["reason"]=="LOCAL_REFERENCE_NOT_UNIQUE" for x in issues))
                row=review(a,self.fixture())["option_reference_review"]["rows"][0]
                self.assertEqual(row["state"],"SOURCE_REFERENCE_UNRESOLVED")
                self.assertIsNone(row["target_candidate_local_id"])

    def test_blank_provider_labels_never_form_candidates(self):
        for label in ("", " ", "\t"):
            with self.subTest(label=label):
                a=self.fixture()
                a["jet_definition_families"]["glossary"][0]["identity"]=label
                nodes,_,_=project(a)
                self.assertFalse(any(x["identity"]==ident("native_candidate","glossary",label) for x in nodes))
                row=review(a,copy.deepcopy(a))["option_reference_review"]["rows"][0]
                self.assertEqual(row["state"],"SOURCE_PROVIDER_IDENTITY_AMBIGUOUS")

    def test_integer_and_string_provider_ids_share_identity(self):
        a=self.fixture();b=copy.deepcopy(a)
        a["jet_definition_families"]["glossary"][0]["local_id"]=18
        nodes,_,_=project(a)
        self.assertTrue(any(x["identity"]==ident("native_candidate","glossary","Currencies") for x in nodes))
        row=review(a,b)["option_reference_review"]["rows"][0]
        self.assertEqual(row["state"],"CURRENT_REFERENCE_CANDIDATE_REVIEW")
        self.assertFalse(row["mutation_eligible"])

    def test_meta_box_reference_review_uses_declared_scope(self):
        a=self.fixture();b=copy.deepcopy(a)
        box={"identity":"Rate options","coverage":{"object_type":"post",
             "declared_selectors":{"allowed_post_type":["tour-rates"]},"field_scan_complete":True},
             "field_types":{"currency":"select"},"option_sources":{"currency":{"source":"glossary","glossary_id":"18"}},
             "definition_sha256":"a"*64}
        a["jet_meta_boxes"]=[box];b["jet_meta_boxes"]=[copy.deepcopy(box)]
        b["jet_definition_families"]["glossary"][0]["local_id"]="77"
        def box_row():
            return next(x for x in review(a,b)["option_reference_review"]["rows"] if x["consumer"][0]=="meta_box")
        r=box_row()
        self.assertEqual(r["target_candidate_local_id"],"77")
        self.assertFalse(r["mutation_eligible"])
        nodes,requested,_=project(a)
        key=ident("jet_definition","meta_box","Rate options")
        self.assertIn(key,requested)
        self.assertIn(ident("meta_box_scope","Rate options"),next(x for x in nodes if x["identity"]==key)["dependencies"])
        b["jet_meta_boxes"][0]["coverage"]["declared_selectors"]["allowed_post_type"]=["properties"]
        self.assertEqual(box_row()["state"],"META_BOX_SCOPE_DIFFERS")
        b["jet_meta_boxes"][0]["coverage"]["field_scan_complete"]=False
        self.assertEqual(box_row()["state"],"META_BOX_SCOPE_UNOBSERVED")
        b["jet_meta_boxes"]*=2
        self.assertEqual(box_row()["state"],"CONSUMER_NOT_UNIQUELY_MATCHED")

    def test_provider_id_matches_inventory_length_bound(self):
        a=self.fixture()
        oversized="9"*19
        a["jet_definition_families"]["glossary"][0]["local_id"]=oversized
        a["jet_definition_families"]["post_type"][0]["option_sources"]["currency"]["glossary_id"]=oversized
        row=review(a,copy.deepcopy(a))["option_reference_review"]["rows"][0]
        self.assertEqual(row["state"],"SOURCE_REFERENCE_UNRESOLVED")
