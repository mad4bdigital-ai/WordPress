import io
import sys
from pathlib import Path
import unittest
from unittest import mock

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"tools"))
from generic_plugin_contract_preflight import (contract_preflight, compare_plugin_state, ContractError)
from test_generic_plugin_source_review import GenericSourceReviewTests
import mad4b_local_release_router as router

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
