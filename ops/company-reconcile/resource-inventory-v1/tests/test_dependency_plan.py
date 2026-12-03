import sys
import unittest
from graphlib import CycleError
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from dependency_plan import schedule, native_dependency_closure, attach_native_dependency_plan


class ScheduleTests(unittest.TestCase):
    checks = [{'check': k} for k in ('view','schema','independent')]
    graph = {'view':['schema']}

    def test_change_propagates_to_dependent_only(self):
        self.assertEqual(schedule(self.checks,self.graph,{'schema':'new'},{'schema':'old'}),
                         ['schema','view'])

    def test_stable_baseline(self):
        self.assertEqual(schedule(self.checks,self.graph,{'schema':'x'},{'schema':'x'}),[])

    def test_lost_fingerprint_rechecks_dependents(self):
        self.assertEqual(schedule(self.checks, self.graph, {}, {'schema': 'old'}),
                         ['schema', 'view'])

    def test_invalid_dependencies(self):
        with self.assertRaises(CycleError):
            schedule(self.checks,{'view':['schema'],'schema':['view']},{})
        with self.assertRaises(ValueError):
            schedule(self.checks,{'view':['missing']},{})


class NativeClosureTests(unittest.TestCase):
    def resource(self,key,parents=(),sha="a",policy="native_projection",owner="native-owner"):
        return {"identity":key,"dependencies":list(parents),"fingerprint":sha*64,
                "policy":policy,"owner":owner}

    def test_transitive_settings_before_content(self):
        source=[self.resource("translation"),self.resource("query",["translation"]),
                self.resource("document",["query"])]
        target=[self.resource("translation",sha="b"),*source[1:]]
        r=native_dependency_closure(source,target,["document"])
        self.assertEqual(r["order"],["translation","query","document"])
        self.assertEqual([x["state"] for x in r["resources"]],
                         ["NATIVE_OWNER_REVIEW_REQUIRED","WAIT_FOR_DEPENDENCY_READBACK","WAIT_FOR_DEPENDENCY_READBACK"])
        self.assertFalse(r["authorizing"])
        self.assertFalse(r["closure_verified"])
        self.assertTrue(native_dependency_closure(source,source,["document"])["closure_verified"])

    def test_missing_resource_blocks_consumer(self):
        rows=[self.resource("document",["missing"])]
        r=native_dependency_closure(rows,rows,["document"])
        self.assertEqual([x["state"] for x in r["resources"]],
                         ["SOURCE_DEPENDENCY_UNRESOLVED","BLOCKED_BY_DEPENDENCY"])

    def test_local_policy_and_owner_drift(self):
        a=self.resource("option",policy="local_only")
        b=self.resource("option",sha="b",policy="local_only")
        self.assertEqual(native_dependency_closure([a],[b],["option"])["resources"][0]["state"],
                         "LOCAL_OR_REFERENCE_POLICY_REVIEW")
        b["owner"]="other"
        self.assertEqual(native_dependency_closure([a],[b],["option"])["resources"][0]["state"],
                         "NATIVE_CONTRACT_DRIFT")

    def test_cycle(self):
        rows=[self.resource("a",["b"]),self.resource("b",["a"])]
        with self.assertRaisesRegex(ValueError,"NATIVE_DEPENDENCY_CYCLE"):
            native_dependency_closure(rows,rows,["a"])

    def test_attach_scope(self):
        from compare import digest
        source={"site_uuid":"source"};target={"site_uuid":"target"}
        body={"contract":"mad4b.unified-resource-reconciliation-review.v1",
              "source_commit":"a"*40,"source_identity":source,
              "environments":{"target:staging":{"target":target}},
              "read_only":True,"authorizing":False,"mutation_performed":False}
        document={**body,"review_sha256":digest(body)}
        r=self.resource("schema")
        bundle={"contract":"mad4b.native-dependency-observation.v1","source_commit":"a"*40,
                "source_identity":source,"target_identity":target,"read_only":True,
                "authorizing":False,"mutation_performed":False,"source_resources":[r],
                "target_resources":[r],"requested":["schema"]}
        out=attach_native_dependency_plan(document,"target:staging",bundle)
        self.assertTrue(out["environments"]["target:staging"]["native_dependency_plan"]["closure_verified"])
        bundle["target_identity"]=source
        with self.assertRaisesRegex(ValueError,"SCOPE_MISMATCH"):
            attach_native_dependency_plan(document,"target:staging",bundle)
