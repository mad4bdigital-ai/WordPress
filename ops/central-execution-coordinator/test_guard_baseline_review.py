import unittest
from guard_baseline_review import proposal, inventory, digest, canonical

class GuardReviewTests(unittest.TestCase):
    def setUp(self):
        self.raw = b"exact prior baseline"
        self.code = "c"*64
        self.row = {"site":"Tours.dev","component":"supplier","path":"wp-content/mu-plugins/supplier.php",
                    "prior_sha256":"a"*64,"observed_sha256":"b"*64}
        self.v = {"contract":"mad4b.forward-only-candidate-gate.v1","site":"both",
                  "mutation_performed":False,"release_approved":False,"checked_live_files":1,
                  "state":"DENIED_REGRESSION_OR_LIVE_DRIFT","errors":["Tours.dev:supplier:LIVE_GUARD_DRIFT"]}
    def make(self):
        return proposal(self.raw,self.code,[self.row],self.v,2)
    def test_drift_is_review_only(self):
        p=self.make()
        self.assertEqual(p["state"],"PENDING_INDEPENDENT_BASELINE_REVIEW")
        self.assertTrue(p["independent_signed_transition_required"])
        for k in ("authorizing","baseline_changed","release_approved","mutation_performed"):
            self.assertIs(p[k],False)
    def test_exact_generation(self):
        first=self.make()["proposal_sha256"]
        self.row["observed_sha256"]="d"*64
        self.assertNotEqual(first,self.make()["proposal_sha256"])
    def test_stable_digest(self):
        p=self.make()
        sha=p.pop("proposal_sha256")
        self.assertEqual(sha,digest(canonical(p)))
    def test_wrong_verdict(self):
        self.v["errors"]=[]
        with self.assertRaises(ValueError): self.make()
    def test_no_approval_claim(self):
        self.v["release_approved"]=True
        with self.assertRaises(ValueError): self.make()
    def test_additional_regression_blocks(self):
        self.v["errors"].append("Tours.dev:supplier:LIVE_SEMANTIC_REGRESSION")
        self.assertEqual(self.make()["state"],"BLOCKED_ADDITIONAL_GUARD_FAILURES")
    def test_no_drift(self):
        self.row["observed_sha256"]=self.row["prior_sha256"]
        self.v.update(state="PASS_READ_ONLY",errors=[])
        p=proposal(self.raw,self.code,[self.row],self.v,0)
        self.assertEqual(p["state"],"NO_BASELINE_CHANGE")
        self.assertFalse(p["release_approved"])
    def test_path_traversal(self):
        m={"contract":"mad4b.live-first-forward-only-guard.v4","release_approved":False,
           "sites":{"test":{"root":"/tmp","protected_files":{"x":{"path":"wp-content/../a","sha256":"a"*64}}}}}
        with self.assertRaises(ValueError):inventory(m,lambda p:b"file")
    def test_count_mismatch(self):
        self.v["checked_live_files"]=2
        with self.assertRaises(ValueError):self.make()



class LifecycleTests(unittest.TestCase):
    def setUp(self):
        from guard_baseline_review import lifecycle_state
        self.classify=lifecycle_state
        self.p={"state":"PENDING_INDEPENDENT_BASELINE_REVIEW","proposal_sha256":"a"*64,
                "original_guard_state":"DENIED_REGRESSION_OR_LIVE_DRIFT"}
        self.e={"state":"MATCHED_REVIEW_EVIDENCE","reviewed_development_head":"old"}
        self.c={"contract":"mad4b.remote-owner-intent-catalog.v1",
                "authorization_conferred":False,"operations":[]}
    def state(self):
        return self.classify(self.p,self.e,self.c,"new","selected")
    def test_missing_operation(self):
        self.assertEqual(self.state()["state"],"BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED")
    def test_catalog_presence_not_authority(self):
        self.c["operations"]=[{"operation":"guard.baseline.transition","registration_verified":True}]
        r=self.state()
        self.assertEqual(r["state"],"AWAITING_INDEPENDENT_SIGNED_TRANSITION")
        for k in ("transition_signature_verified","authorizing","baseline_changed","release_approved","deployment_allowed_by_review"):
            self.assertIs(r[k],False)
    def test_evidence_stale(self):
        self.e["state"]="REVIEW_EVIDENCE_UNVERIFIED_OR_STALE"
        self.assertEqual(self.state()["state"],"BLOCKED_REVIEW_EVIDENCE")
    def test_original_unavailable(self):
        self.c=None
        self.assertEqual(self.state()["state"],"BLOCKED_ORIGINAL_CATALOG_UNAVAILABLE")
    def test_no_change_not_release_approval(self):
        self.p["state"]="NO_BASELINE_CHANGE"
        self.assertEqual(self.state()["state"],"NO_TRANSITION_REQUIRED")
        self.assertFalse(self.state()["release_approved"])
    def test_other_guard_failure(self):
        self.p["state"]="BLOCKED_ADDITIONAL_GUARD_FAILURES"
        self.assertEqual(self.state()["state"],"BLOCKED_GUARD_OBSERVATION")
    def test_reviewed_head_not_selected(self):
        self.assertFalse(self.state()["review_matches_selected_head"])
    def test_ambiguous_operation(self):
        self.c["operations"]=[{"operation":"guard.baseline.transition"}]*2
        self.assertEqual(self.state()["state"],"BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED")

class LifecycleEvidenceTests(unittest.TestCase):
    def setUp(self):
        import guard_baseline_review as g
        self.g=g
        self.fixture=b"isolated test"
        self.name="mad4b-package-supplier-admission-v1.php"
        self.deps={n:g.digest(n.encode()) for n in (self.name,
            "mad4b-accommodation-weight-policies-v1.php",
            "mad4b-package-company-self-supplier-v1.php",
            "mad4b-package-cost-receipt-gate-v1.php",
            "mad4b-package-stage-sourcing-v1.php")}
        self.manifest={"sites":{"fixture":{"root":"/fixture"}}}
        self.p={"proposal_sha256":"a"*64,"prior_manifest_sha256":"b"*64,
            "guard_code_sha256":"c"*64,"checked_files":1,"original_guard_state":"DENIED_REGRESSION_OR_LIVE_DRIFT",
            "changed_files":[{"site":"fixture","component":"package_supplier_admission",
                "prior_sha256":"d"*64,"observed_sha256":self.deps[self.name]}]}
        self.e={"contract":"mad4b.supplier-admission-bound-review-evidence.v1",
            "review_only":True,"signed_transition_verified":False,"release_approved":False,
            "baseline_changed":False,"live_mutation":False,"guard_proposal_sha256":"a"*64,
            "guard_manifest_sha256":"b"*64,"guard_code_sha256":"c"*64,"checked_protected_files":1,
            "guard_verdict":self.p["original_guard_state"],"isolated_fixture_sha256":g.digest(self.fixture),
            "exact_current_dependency_hashes":self.deps,"site_evidence":[{"site":"fixture",
            "supplier_pinned_sha256":"d"*64,"supplier_current_sha256":self.deps[self.name],
            "historical_receipt_signed_authority_verified":False,
            "pinned_to_intermediate_signed_transition_verified":False}],
            "reviewed_development_head":"old","test_scope":"fixture"}
    def seal(self):
        self.e.pop("review_evidence_sha256",None)
        self.e["review_evidence_sha256"]=self.g.digest(self.g.canonical(self.e))
    def match(self,reader=lambda p:p.name.encode()):
        self.seal()
        return self.g.evidence_match(self.p,self.e,self.manifest,reader,self.fixture)
    def test_exact_current_evidence(self):
        self.assertEqual(self.match()["state"],"MATCHED_REVIEW_EVIDENCE")
    def test_dependency_changed(self):
        with self.assertRaises(ValueError):self.match(lambda p:b"changed")
    def test_changed_guard_generation(self):
        self.p["proposal_sha256"]="e"*64
        with self.assertRaises(ValueError):self.match()
    def test_wrong_site(self):
        self.e["site_evidence"][0]["site"]="different"
        with self.assertRaises(ValueError):self.match()
    def test_authority_claim_rejected(self):
        self.e["signed_transition_verified"]=True
        with self.assertRaises(ValueError):self.match()
    def test_other_component_not_covered(self):
        self.p["changed_files"][0]["component"]="unknown"
        with self.assertRaises(ValueError):self.match()
    def test_fixture_changed(self):
        self.fixture=b"modified"
        with self.assertRaises(ValueError):self.match()

class UnifiedEvidenceTests(unittest.TestCase):
    def setUp(self):
        import guard_baseline_review as g
        self.g=g
        self.manifest={"contract":"mad4b.live-first-forward-only-guard.v4","release_approved":False,
            "sites":{"fixture":{"root":"/fixture","protected_files":{
              "new_component":{"path":"wp-content/new.php","sha256":g.digest(b"old")},
              "unchanged":{"path":"wp-content/stable.php","sha256":g.digest(b"stable")},
              "package_supplier_admission":{"path":"wp-content/supplier.php","sha256":g.digest(b"old")}}}}}
        self.bytes={"new.php":b"new","stable.php":b"stable","supplier.php":b"supplier"}
        self.rows=g.inventory(self.manifest,self.read)
        self.p={"proposal_sha256":"a"*64,"prior_manifest_sha256":"b"*64,
            "guard_code_sha256":"c"*64,"protected_inventory_sha256":g.digest(g.canonical(self.rows)),
            "checked_files":len(self.rows),"changed_files":[x for x in self.rows if x["prior_sha256"]!=x["observed_sha256"]]}
    def read(self,path):return self.bytes[path.name]
    def make(self,e=None):return self.g.component_evidence_inventory(self.p,self.manifest,self.read,e)
    def test_dynamic_components_share_contract(self):
        out=self.make()
        self.assertEqual(out["protected_component_count"],3)
        self.assertEqual(out["changed_component_evidence_pending_count"],2)
        self.assertEqual({p["contract"] for p in out["components"]},{self.g.EVIDENCE_CONTRACT})
        self.assertFalse(out["release_approved"])
    def test_unchanged_not_claimed_tested(self):
        p=next(x for x in self.make()["components"] if x["component"]=="unchanged")
        self.assertEqual(p["behavioral_review_state"],"NO_TRANSITION_REQUIRED")
        self.assertIsNone(p["behavioral_evidence_sha256"])
    def test_legacy_normalized_only_for_exact_scope(self):
        e={"state":"MATCHED_REVIEW_EVIDENCE","observed_sites":["fixture"],
           "review_evidence_sha256":"f"*64,"test_scope":"isolated"}
        out=self.make(e)
        self.assertEqual(out["changed_component_evidence_matched_count"],1)
        self.assertEqual(out["changed_component_evidence_pending_count"],1)
        self.assertFalse(out["authorizing"])
    def test_wrong_scope_not_credited(self):
        e={"state":"MATCHED_REVIEW_EVIDENCE","observed_sites":["other"]}
        self.assertEqual(self.make(e)["changed_component_evidence_matched_count"],0)
    def test_new_drift_invalidates_observation(self):
        self.bytes["stable.php"]=b"changed"
        with self.assertRaises(ValueError): self.make()
    def test_wrong_change_set_rejected(self):
        self.p["changed_files"]=[]
        with self.assertRaises(ValueError):self.make()
    def test_content_addressed_packets(self):
        out=self.make()
        for packet in out["components"]:
            sha=packet.pop("component_evidence_sha256")
            self.assertEqual(sha,self.g.digest(self.g.canonical(packet)))
            self.assertFalse(packet["independent_transition_signature_verified"])

if __name__=="__main__":unittest.main()


class OriginalGuardReviewTests(unittest.TestCase):
    def setUp(self):
        import guard_baseline_review as g
        self.g=g
        self.d={'guard':'guard_original_fixture_release.py','guard_sha256':'a'*64,
                'pinned_sha256':'b'*64,'vetted_sha256':'b'*64,'observed_sha256':'c'*64}
        self.m={'contract':'mad4b.original-guard-source-matrix.v1','read_only':True,
                'source_release_apply_executed_by_observer':False,'no_grants_issued':True,
                'no_jobs_created':True,'wordpress_content_mutated':False,'guard_count':1,
                'guards':[{'guard':self.d['guard'],'state':'DEFER','safe_observe_only':True,
                           'reason':'UNKNOWN_RELEASE_SOURCE_DO_NOT_OVERWRITE'}]}
        self.a=[{'pinned_sha256':'b'*64,'live_sha256':'c'*64}]
    def rows(self):
        return self.g.original_guard_review_rows(self.m,[self.d],self.a)
    def test_archive_match_not_approval(self):
        row=self.rows()[0]
        self.assertEqual(row['review_state'],'EXACT_ARCHIVE_MATCH_NEEDS_INDEPENDENT_TRANSITION')
        self.assertFalse(row['independent_transition_signature_verified'])
        self.assertFalse(row['release_approved'])
        self.assertFalse(row['authorizing'])
    def test_unknown_source_remains_unverified(self):
        self.a=[]
        self.assertEqual(self.rows()[0]['review_state'],'UNVERIFIED_SOURCE_REVIEW_REQUIRED')
    def test_pinned_match(self):
        self.d['observed_sha256']=self.d['pinned_sha256']
        self.m['guards'][0]['state']='PASS_ALREADY_CURRENT'
        self.assertEqual(self.rows()[0]['review_state'],'PINNED_CURRENT_OBSERVED')
    def test_vetted_changed(self):
        self.d['vetted_sha256']='d'*64
        with self.assertRaises(ValueError):self.rows()
    def test_disagreement_with_original_guard(self):
        self.m['guards'][0]['state']='PASS_ALREADY_CURRENT'
        with self.assertRaises(ValueError):self.rows()
    def test_ambiguous_archive(self):
        self.a=self.a*2
        with self.assertRaises(ValueError):self.rows()
    def test_guard_scope_mismatch(self):
        self.m['guards'][0]['guard']='other.py'
        with self.assertRaises(ValueError):self.rows()
    def test_declarations_never_execute(self):
        from pathlib import Path
        raw=b'CORE=Path("/fixture/live.php")\nVETTED=Path("/fixture/vetted.php")\nEXPECTED_NEW="'+b'b'*64+b'"\nraise RuntimeError("never executed")'
        d=self.g.original_guard_declaration(Path('/fixture/scripts/guard.py'),raw)
        self.assertEqual(d['EXPECTED_NEW'],'b'*64)
        with self.assertRaises(ValueError):
            self.g.original_guard_declaration(Path('/fixture/scripts/guard.py'),raw+b'\nEXPECTED_NEW="invalid"')
