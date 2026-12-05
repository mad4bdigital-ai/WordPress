import io
import sys
from pathlib import Path
import unittest
from unittest import mock

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"tools"))
from generic_plugin_contract_preflight import (contract_preflight, compare_plugin_state, ContractError)
from test_generic_plugin_source_review import GenericSourceReviewTests

UUID="a3a7cc36-db7e-4a14-8456-b41857def05c"
def dest(company="sample-company",env="staging"):
    return {"state":"DESTINATION_VERIFIED_EXACT_RELEASE_GRANT_REQUIRED","destination":{
      "company_id":company,"environment":env,"site_id":"primary","site_uuid":UUID,
      "canonical_origin":"https://example.test","binding_id":"fixture","binding_fingerprint":"a"*64,
      "provider":"docker_wpcli","host_id":"fixture"}}
def state(status="active",version="1.2.7",digest="b"*64):
    return {"site_uuid":UUID,"canonical_origin":"https://example.test","environment":"staging",
            "binding_fingerprint":"a"*64,"plugin_slug":"sample-plugin","status":status,
            "version":version,"tree_sha256":digest,"plugin_directory_exists":status!="not_installed"}

class GenericContractTests(GenericSourceReviewTests):
    def test_generic_preflight_multiple_targets(self):
        for company,env in (("sample-company","staging"),("other-company","production")):
            row=contract_preflight(self.repo,"sample-plugin",self.commit,None,company+":"+env,UUID,dest(company,env))
            self.assertEqual(row["destination"]["company_id"],company)
            self.assertFalse(row["execution_authorized"])
            self.assertFalse(row["original_313_certified"])
    def test_missing_destination_remains_blocked(self):
        row=contract_preflight(self.repo,"sample-plugin",self.commit,None,"sample-company:staging",UUID,{"state":"NO_UNIQUE_VERIFIED_INSTALL_DESTINATION"})
        self.assertIn("ORIGINAL_DESTINATION_NOT_ESTABLISHED",row["blockers"])
        self.assertFalse(row["release_registered"])
    def test_atomic_scope_from_exact_committed_source(self):
        from generic_plugin_contract_preflight import observe_atomic_source_scope
        scope=self.repo/"ops/native-atomic-package-v1";scope.mkdir(parents=True)
        (scope/"package_transaction.py").write_text("PLUGIN='mad4b-site-control-plane'\n")
        (scope/"package_admission.py").write_text("def check(plan):\n    return plan.get('environment')=='staging'\n")
        commit=self.save()
        for plugin,env,expected in (("mad4b-site-control-plane","staging",True),("sample-plugin","staging",False),("mad4b-site-control-plane","production",False)):
            row=observe_atomic_source_scope(self.repo,commit,plugin,env)
            self.assertTrue(row["source_scope_verified"])
            self.assertEqual(row["source_scope_matches"],expected)
            self.assertFalse(row["authorizing"])
        row=contract_preflight(self.repo,"sample-plugin",commit,None,"sample-company:staging",UUID,dest())
        self.assertIn("ORIGINAL_ATOMIC_SOURCE_SCOPE_MISMATCH",row["blockers"])
        self.assertFalse(row["execution_authorized"])
        (scope/"package_transaction.py").write_text("PLUGIN='sample-plugin'\n")
        self.assertFalse(observe_atomic_source_scope(self.repo,commit,"sample-plugin","staging")["source_scope_matches"])
        self.assertIn("ORIGINAL_ATOMIC_SOURCE_SCOPE_UNVERIFIED",contract_preflight(self.repo,"sample-plugin",self.commit,None,"sample-company:staging",UUID,dest())["blockers"])

    def test_versioned_component_candidate_is_not_admission(self):
        scope=self.repo/"ops/native-atomic-package-v1";scope.mkdir(parents=True)
        actual=Path(__file__).resolve().parents[1]/"ops/native-atomic-package-v1"
        for name in ("package_admission.py","package_transaction.py"):
            (scope/name).write_bytes((actual/name).read_bytes())
        commit=self.save()
        row=contract_preflight(self.repo,"sample-plugin",commit,None,"sample-company:staging",UUID,dest())
        candidate=row["atomic_source_scope"]["versioned_component_candidate"]
        self.assertEqual(candidate["group_id"],"sample-plugin-package")
        self.assertEqual(candidate["path"],"wp-content/plugins/sample-plugin")
        self.assertTrue(candidate["environment_scope_matches"])
        self.assertFalse(candidate["runtime_provider_registered"])
        self.assertFalse(row["execution_authorized"])
        self.assertIn("ORIGINAL_ATOMIC_SOURCE_SCOPE_MISMATCH",row["blockers"])
        self.assertIn("ORIGINAL_ATOMIC_V2_PROVIDER_ADMISSION_NOT_VERIFIED",row["blockers"])
        prod=contract_preflight(self.repo,"sample-plugin",commit,None,"sample-company:production",UUID,dest(env="production"))
        self.assertFalse(prod["atomic_source_scope"]["versioned_component_candidate"]["environment_scope_matches"])
        self.assertFalse(prod["execution_authorized"])
        tx=scope/"package_transaction.py"
        tx.write_text(tx.read_text().replace("plugin,group,path=package_identity(plan)","plugin,group,path=PLUGIN,'legacy','legacy'"))
        broken=self.save()
        row=contract_preflight(self.repo,"sample-plugin",broken,None,"sample-company:staging",UUID,dest())
        self.assertNotIn("versioned_component_candidate",row["atomic_source_scope"])
        self.assertFalse(row["execution_authorized"])

    def test_package_target_review_is_exact_and_non_authorizing(self):
        def make(company="sample-company",env="staging",observation=None,commit=None):
            return contract_preflight(self.repo,"sample-plugin",commit or self.commit,None,company+":"+env,UUID,observation if observation is not None else dest(company,env))["package_target_review"]
        original=make();self.assertEqual(original,make())
        self.assertFalse(original["authorizing"]);self.assertFalse(original["execution_authorized"])
        for changed in (make(company="other-company"),make(env="production"),make(observation={"state":"NO_UNIQUE_VERIFIED_INSTALL_DESTINATION"})):
            self.assertNotEqual(original["review_sha256"],changed["review_sha256"])
        altered=dest();altered["destination"]["binding_fingerprint"]="c"*64
        self.assertNotEqual(original["review_sha256"],make(observation=altered)["review_sha256"])
        altered=dest();altered["destination"]["canonical_origin"]="https://other.example.test"
        self.assertNotEqual(original["review_sha256"],make(observation=altered)["review_sha256"])
        (self.plugin/"part.css").write_text("b{}")
        self.assertNotEqual(original["review_sha256"],make(commit=self.save())["review_sha256"])
        self.assertEqual(original,make())

    def test_wrong_scope_rejected(self):
        with self.assertRaisesRegex(ContractError,"DESTINATION_SCOPE_MISMATCH"):
            contract_preflight(self.repo,"sample-plugin",self.commit,None,"other-company:staging",UUID,dest())
    def test_restore_existing_plugin(self):
        expected=state("inactive","1.2.5","c"*64)
        self.assertEqual(compare_plugin_state(expected,expected)["state"],"OBSERVATIONS_MATCH")
        actual=state()
        r=compare_plugin_state(expected,actual)
        self.assertEqual(r["different_fields"],["status","tree_sha256","version"])
        self.assertFalse(r["original_313_certified"])
    def test_restore_absent_plugin(self):
        before=state("not_installed","","")
        r=compare_plugin_state(before,before)
        self.assertEqual(r["state"],"OBSERVATIONS_MATCH")
        self.assertFalse(r["database_restoration_verified"])
        self.assertEqual(compare_plugin_state(before,state())["state"],"OBSERVATIONS_DIFFER")
    def test_readback_identity_mismatch(self):
        before=state(); after={**before,"binding_fingerprint":"d"*64}
        self.assertEqual(compare_plugin_state(before,after)["different_fields"],["binding_fingerprint"])
    def test_stored_archive_tamper_rejected(self):
        from generic_plugin_source_review import build_candidate
        row,raw=build_candidate(self.repo,"sample-plugin",self.commit)
        changed=raw[:-1]+bytes([raw[-1]^1])
        with self.assertRaisesRegex(ContractError,"ARCHIVE_SOURCE_MISMATCH"):
            contract_preflight(self.repo,"sample-plugin",self.commit,None,"sample-company:staging",UUID,dest(),changed)

if __name__=="__main__":
    unittest.main()
