import unittest
from registry import Registry, RegistryDenied
class Qualify(unittest.TestCase):
    def setUp(self):
        self.reg=Registry.__new__(Registry)
        self.reg.manifests={"company.code.release":{}}
        self.c={"contract":"mad4b.native-resource-provider-candidate.v1","operation_id":"sql.execute",
            "resource_kind":"sql","target_scope":"database","plan_contract":"mad4b.sql.exact-resource-plan.v1",
            "payload_sha256":"a"*64,"context_sha256":"b"*64,"source_sha256":"c"*64,"execution_enabled":False}
    def test_valid_non_authorizing(self):
        out=self.reg.qualify_resource_candidate(self.c)
        for k in ("owner_registration_required_for_descriptor_review","provider_enrolled","execution_authorized","grant_issued","job_issued"):
            self.assertIs(out[k],False)
        self.assertEqual(set(self.reg.manifests),{"company.code.release"})
        with self.assertRaisesRegex(RegistryDenied,"PROVIDER_NOT_ENROLLED"):self.reg.resolve("sql.execute")
    def test_types(self):
        for op,kind,scope,plan in (("shell.execute","shell","host","mad4b.shell.exact-resource-plan.v1"),("database.schema.migrate","schema","database","mad4b.schema.exact-resource-plan.v1")):
            x=dict(self.c,operation_id=op,resource_kind=kind,target_scope=scope,plan_contract=plan)
            self.assertEqual(self.reg.qualify_resource_candidate(x)["operation_id"],op)
    def test_backup_candidate_does_not_enroll(self):
        c=dict(self.c,operation_id="database.backup.capture",resource_kind="database_backup",
               plan_contract="mad4b.database.transactional-backup-plan.v1")
        self.assertFalse(self.reg.qualify_resource_candidate(c)["provider_enrolled"])
        with self.assertRaisesRegex(RegistryDenied,"PROVIDER_NOT_ENROLLED"):
            self.reg.resolve(c["operation_id"])
        with self.assertRaises(RegistryDenied):
            self.reg.qualify_resource_candidate(dict(c,execution_enabled=True))
        with self.assertRaises(RegistryDenied):
            self.reg.qualify_resource_candidate(dict(c,resource_kind="sql"))
    def test_guard_candidate_is_discovery_only(self):
        c=dict(self.c,operation_id="guard.baseline.transition",resource_kind="protected_configuration",target_scope="host",plan_contract="mad4b.original-source-guard-transition-review.v1")
        self.assertFalse(self.reg.qualify_resource_candidate(c)["execution_authorized"])
        with self.assertRaisesRegex(RegistryDenied,"PROVIDER_NOT_ENROLLED"):self.reg.resolve(c["operation_id"])
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(dict(c,execution_enabled=True))
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(dict(c,target_scope="wordpress"))
    def test_policy_scope_review_candidate_is_discovery_only(self):
        c=dict(self.c,operation_id="company.code.release.scope.review",resource_kind="protected_configuration",target_scope="host",plan_contract="mad4b.company-code-release.scope-review.v1")
        self.assertFalse(self.reg.qualify_resource_candidate(c)["execution_authorized"])
        with self.assertRaisesRegex(RegistryDenied,"PROVIDER_NOT_ENROLLED"):self.reg.resolve(c["operation_id"])
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(dict(c,execution_enabled=True))
    def test_policy_scope_review_context_requires_non_authorizing_evidence(self):
        from catalog_observation import _candidate_context_matches
        c=dict(self.c,operation_id="company.code.release.scope.review")
        plan={"contract":"mad4b.company-code-release.scope-review.v1","policy_sha256":c["context_sha256"],"state":"OWNER_POLICY_REVIEW_REQUIRED","read_only":True,"authorizing":False,"policy_changed":False,"release_authorized":False}
        self.assertTrue(_candidate_context_matches(c,plan))
        self.assertFalse(_candidate_context_matches(c,dict(plan,policy_sha256="d"*64)))
        for flag in ("authorizing","policy_changed","release_authorized"):
            self.assertFalse(_candidate_context_matches(c,dict(plan,**{flag:True})))
    def test_rejects_execution(self):
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(dict(self.c,execution_enabled=True))
    def test_rejects_embedded_command(self):
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(dict(self.c,command="SELECT 1"))
    def test_rejects_wrong_scope(self):
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(dict(self.c,target_scope="host"))
    def test_rejects_invalid_digest(self):
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(dict(self.c,payload_sha256="a"))
    def test_rejects_enrolled_collision(self):
        self.reg.manifests["sql.execute"]={}
        with self.assertRaises(RegistryDenied):self.reg.qualify_resource_candidate(self.c)
    def test_digest_changes(self):
        self.assertNotEqual(self.reg.qualify_resource_candidate(self.c)["candidate_sha256"],self.reg.qualify_resource_candidate(dict(self.c,context_sha256="d"*64))["candidate_sha256"])
if __name__=="__main__":unittest.main()
