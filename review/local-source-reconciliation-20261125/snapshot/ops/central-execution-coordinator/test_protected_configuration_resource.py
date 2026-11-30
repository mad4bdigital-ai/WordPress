import copy,json,unittest
from guard_baseline_review import canonical,digest,inventory,proposal
from protected_configuration_resource import inspect_candidate,decode

class ProtectedConfigurationTests(unittest.TestCase):
    def setUp(self):
        self.old={"contract":"mad4b.live-first-forward-only-guard.v4",
            "release_approved":False,"versions_promoted":False,"write_rights_changed":False,
            "sites":{"fixture":{"root":"/fixture","code_invariants_checked":["must_fail_closed"],
              "protected_files":{"x":{"path":"wp-content/x.php","sha256":digest(b"old")},
                "y":{"path":"wp-content/y.php","sha256":digest(b"stable")}}}}}
        self.new=copy.deepcopy(self.old)
        self.new["sites"]["fixture"]["protected_files"]["x"]["sha256"]=digest(b"new")
        self.raw=canonical(self.old)
        rows=inventory(self.old,lambda p: b"new" if p.name=="x.php" else b"stable")
        self.obs=proposal(self.raw,"a"*64,rows,{"contract":"mad4b.forward-only-candidate-gate.v1",
          "site":"both","mutation_performed":False,"release_approved":False,"checked_live_files":2,
          "state":"DENIED_REGRESSION_OR_LIVE_DRIFT","errors":["fixture:x:LIVE_GUARD_DRIFT"]},2)
    def result(self):return inspect_candidate(self.raw,canonical(self.new),observation=self.obs)
    def test_exact_change_non_authorizing(self):
        r=self.result()
        self.assertEqual(r["state"],"STRUCTURAL_REVIEW_MATCH_ONLY")
        for k in ("authorizing","publication_authorized","baseline_changed",
                  "independent_signature_verified","behavioral_qualification_verified",
                  "owner_resource_enrollment_verified"):
            self.assertIs(r[k],False)
    def test_scope_change(self):
        self.new["sites"]["other"]=self.new["sites"]["fixture"]
        with self.assertRaises(ValueError): self.result()
    def test_removed_protection(self):
        del self.new["sites"]["fixture"]["protected_files"]["y"]
        with self.assertRaises(ValueError):self.result()
    def test_invariant_change(self):
        self.new["sites"]["fixture"]["code_invariants_checked"]=[]
        with self.assertRaises(ValueError):self.result()
    def test_path_change(self):
        self.new["sites"]["fixture"]["protected_files"]["x"]["path"]="wp-content/other.php"
        with self.assertRaises(ValueError):self.result()
    def test_root_change(self):
        self.new["sites"]["fixture"]["root"]="/other"
        with self.assertRaises(ValueError):self.result()
    def test_extra_digest(self):
        self.new["sites"]["fixture"]["protected_files"]["y"]["sha256"]=digest(b"other")
        with self.assertRaises(ValueError):self.result()
    def test_wrong_digest(self):
        self.new["sites"]["fixture"]["protected_files"]["x"]["sha256"]=digest(b"other")
        with self.assertRaises(ValueError):self.result()
    def test_authority_change(self):
        self.new["release_approved"]=True
        with self.assertRaises(ValueError):self.result()
    def test_preimage_changed(self):
        self.raw+=b" "
        with self.assertRaises(ValueError):self.result()
    def test_duplicate_key(self):
        with self.assertRaises(ValueError):decode(b'{"contract":"a","contract":"b"}')
    def test_nonfinite_json(self):
        with self.assertRaises(ValueError):decode(b'{"value":NaN}')
    def test_invalid_observation(self):
        self.obs["additional_guard_failures"]=["other"]
        with self.assertRaises(ValueError):self.result()
    def test_tampered_observation(self):
        self.obs["proposal_sha256"]="c"*64
        with self.assertRaises(ValueError):self.result()
    def test_unsupported_resource(self):
        with self.assertRaises(ValueError):inspect_candidate(self.raw,canonical(self.new),observation=self.obs,resource_type="arbitrary_json")
    def test_no_transition(self):
        self.new=copy.deepcopy(self.old)
        with self.assertRaises(ValueError):self.result()
    def test_metadata_preserved(self):
        self.new["unreviewed_metadata"]=True
        with self.assertRaises(ValueError):self.result()

if __name__=="__main__":unittest.main()
