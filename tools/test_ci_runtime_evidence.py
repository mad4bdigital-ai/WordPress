#!/usr/bin/env python3
import copy
import hashlib
import io
import json
import unittest
import zipfile
from ci_runtime_evidence import bind, artifact_name, JOBS, WORKFLOW, REQUIRED_INPUTS
from ci_qualification_identity import canonical_digest

class EvidenceTests(unittest.TestCase):
    def setUp(self):
        head, tree = "a"*40, "b"*40
        repository, branch = "owner/repo", "feature"
        inputs = {k:"c"*64 for k in REQUIRED_INPUTS}
        self.data = {
            "contract":"mad4b.ci-runtime-input-observation.v1",
            "source":head,"source_tree":tree,
            "context":{"GITHUB_REPOSITORY":repository,"GITHUB_RUN_ID":"42",
                       "GITHUB_RUN_ATTEMPT":"1","GITHUB_JOB":"runtime-staging",
                       "GITHUB_EVENT_NAME":"pull_request",
                       "GITHUB_WORKFLOW_REF":repository+"/"+WORKFLOW+"@refs/pull/7/merge"},
            "inputs":inputs,"input_digest":canonical_digest(inputs),
            "unknown_inputs":["unverified runner image"],
            **{k:False for k in ("runtime_evidence_verified","reuse_authorized","skip_authorized","release_authorized")}
        }
        self.args = dict(repository=repository,repo_id=3,head=head,tree=tree,branch=branch,
                         event="pull_request",pr_number=7,environment="staging",
                         run=dict(id=42,run_attempt=1,head_sha=head,head_branch=branch,
                                  event="pull_request",path=WORKFLOW,pull_requests=[{"number":7}],
                                  repository={"id":3},head_repository={"id":3},
                                  status="completed",conclusion="success"),
                         jobs=[dict(id=51,name=JOBS["staging"],run_id=42,run_attempt=1,head_sha=head,
                                    status="completed",conclusion="success",
                                    steps=[dict(name=n,status="completed",conclusion="success")
                                           for n in ("Observe installed runtime inputs","Upload installed runtime input observation")])],
                         artifact=dict(id=66,name=artifact_name("staging",head,1),expired=False,
                                       workflow_run=dict(id=42,head_sha=head,head_branch=branch,
                                                         repository_id=3,head_repository_id=3)))
        self.repack()
    def repack(self, extra=False):
        b=io.BytesIO()
        with zipfile.ZipFile(b,"w") as z:
            z.writestr("mad4b-runtime-staging.json",json.dumps(self.data))
            if extra:z.writestr("unexpected.txt","unexpected")
        self.args["archive"]=b.getvalue()
        self.args["artifact"]["digest"]="sha256:"+hashlib.sha256(b.getvalue()).hexdigest()
    def reject(self, reason):
        with self.assertRaisesRegex(ValueError,reason):
            bind(**self.args)
    def test_success(self):
        r=bind(**self.args)
        self.assertEqual(r["state"],"SUCCESSFUL_JOB_OBSERVATION_BOUND")
        for flag in ("dependency_closure_verified","runtime_identity_complete","reuse_authorized","skip_authorized","release_authorized"):
            self.assertIs(r[flag],False)
    def test_wrong_head(self):
        self.args["run"]["head_sha"]="d"*40
        self.reject("RUN_SCOPE_MISMATCH")
    def test_wrong_pr(self):
        self.args["run"]["pull_requests"]=[{"number":8}]
        self.reject("RUN_SCOPE_MISMATCH")
    def test_wrong_repo(self):
        self.args["run"]["head_repository"]["id"]=4
        self.reject("REPOSITORY_MISMATCH")
    def test_run_incomplete(self):
        self.args["run"]["status"]="in_progress"
        self.reject("RUN_NOT_SUCCESSFUL")
    def test_failed_run(self):
        self.args["run"]["conclusion"]="failure"
        self.reject("RUN_NOT_SUCCESSFUL")
    def test_wrong_attempt(self):
        self.args["jobs"][0]["run_attempt"]=2
        self.reject("JOB_NOT_SUCCESSFUL_OR_WRONG_ATTEMPT")
    def test_failed_job(self):
        self.args["jobs"][0]["conclusion"]="failure"
        self.reject("JOB_NOT_SUCCESSFUL_OR_WRONG_ATTEMPT")
    def test_duplicate_job(self):
        self.args["jobs"].append(copy.deepcopy(self.args["jobs"][0]))
        self.reject("JOB_MISSING_OR_AMBIGUOUS")
    def test_skipped_step(self):
        self.args["jobs"][0]["steps"][0]["conclusion"]="skipped"
        self.reject("OBSERVATION_STEP_NOT_SUCCESSFUL")
    def test_wrong_artifact_run(self):
        self.args["artifact"]["workflow_run"]["id"]=43
        self.reject("ARTIFACT_RUN_MISMATCH")
    def test_wrong_artifact_name(self):
        self.args["artifact"]["name"]=artifact_name("staging",self.args["head"],2)
        self.reject("ARTIFACT_NAME_MISMATCH")
    def test_digest_mismatch(self):
        self.args["artifact"]["digest"]="sha256:"+"f"*64
        self.reject("ARCHIVE_DIGEST_MISMATCH")
    def test_expired(self):
        self.args["artifact"]["expired"]=True
        self.reject("ARTIFACT_EXPIRED_OR_UNKNOWN")
    def test_extra_member(self):
        self.repack(extra=True)
        self.reject("ARCHIVE_MEMBER_MISMATCH")
    def test_wrong_context(self):
        self.data["context"]["GITHUB_RUN_ATTEMPT"]="2"
        self.repack()
        self.reject("OBSERVATION_CONTEXT_MISMATCH")
    def test_wrong_tree(self):
        self.data["source_tree"]="d"*40
        self.repack()
        self.reject("SOURCE_MISMATCH")
    def test_missing_input(self):
        del self.data["inputs"]["php_binary"]
        self.repack()
        self.reject("RUNTIME_INPUTS_MISSING")
    def test_wrong_input_digest(self):
        self.data["inputs"]["php_binary"]="d"*64
        self.repack()
        self.reject("INPUT_DIGEST_MISMATCH")
    def test_forged_authority(self):
        self.data["skip_authorized"]=True
        self.repack()
        self.reject("OBSERVATION_MUST_NOT_AUTHORIZE")

if __name__=="__main__":
    unittest.main(verbosity=2)
