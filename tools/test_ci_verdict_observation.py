import copy
import unittest
from ci_verdict_observation import observe
from ci_runtime_evidence import WORKFLOW

class Tests(unittest.TestCase):
    def setUp(self):
        self.scope=dict(repository="owner/repo",head="a"*40,branch="feature",event="pull_request",pr_number=7)
        self.report=dict(contract="mad4b.exact-head-action-jobs.v2",repository="owner/repo",
                         head_sha="a"*40,head_branch="feature",event_name="pull_request",
                         pull_request=7,poll_reused_completed_runs=0,source="github_actions_runs_jobs_api",
                         run_admission_diagnostics={"rows":[dict(workflow_path=WORKFLOW,event="pull_request",
                          run_id=42,run_attempt=2,state="COMPLETED_SUCCESS",status="completed",conclusion="success")]})
        self.calls=[]
        self.bindings=[dict(source="a"*40,run_id=42,run_attempt=2,job_id=i,artifact_id=i+100,
                            state="SUCCESSFUL_JOB_OBSERVATION_BOUND",reuse_authorized=False,
                            skip_authorized=False,release_authorized=False) for i in (5,6)]
    def collect(self,args):
        self.calls.append(args)
        return dict(contract="mad4b.ci-runtime-evidence-collection.v1",
                    state="SUCCESSFUL_JOB_OBSERVATIONS_BOUND",bindings=self.bindings)
    def run_observe(self):
        r=observe(self.report,**self.scope,collector=self.collect)
        for k in ("affects_release_authority","reuse_authorized","skip_authorized","release_authorized"):
            self.assertIs(r[k],False)
        return r
    def test_success(self):
        self.assertEqual(self.run_observe()["state"],"SUCCESSFUL_JOB_OBSERVATIONS_BOUND")
        self.assertEqual(len(self.calls),1)
        self.assertEqual(self.calls[0].environment,"all")
    def test_no_workflow(self):
        self.report["run_admission_diagnostics"]["rows"]=[]
        self.assertEqual(self.run_observe()["state"],"PILOT_WORKFLOW_NOT_TRIGGERED")
        self.assertEqual(self.calls,[])
    def test_active_failed(self):
        for status,conclusion in (("in_progress",None),("completed","failure")):
            self.report["run_admission_diagnostics"]["rows"][0].update(status=status,conclusion=conclusion)
            self.assertEqual(self.run_observe()["state"],"LATEST_RUN_NOT_SUCCESSFUL")
        self.assertEqual(self.calls,[])
    def test_cached(self):
        self.report["poll_reused_completed_runs"]=1
        self.assertEqual(self.run_observe()["state"],"EXACT_HEAD_OBSERVATION_REQUIRED")
        self.assertEqual(self.calls,[])
    def test_wrong_head(self):
        self.report["head_sha"]="b"*40
        self.assertEqual(self.run_observe()["state"],"EXACT_HEAD_OBSERVATION_REQUIRED")
    def test_wrong_attempt(self):
        self.bindings[0]["run_attempt"]=3
        self.assertEqual(self.run_observe()["state"],"OBSERVATION_UNAVAILABLE")
    def test_duplicate_job(self):
        self.bindings[1]["job_id"]=self.bindings[0]["job_id"]
        self.assertEqual(self.run_observe()["state"],"OBSERVATION_UNAVAILABLE")
    def test_authorizing_receipt(self):
        self.bindings[0]["skip_authorized"]=True
        self.assertEqual(self.run_observe()["state"],"OBSERVATION_UNAVAILABLE")
    def test_duplicate_latest(self):
        self.report["run_admission_diagnostics"]["rows"]*=2
        self.assertEqual(self.run_observe()["state"],"AMBIGUOUS_LATEST_RUN")
        self.assertEqual(self.calls,[])
    def test_api_failure(self):
        def broken(args):
            raise RuntimeError("private diagnostic")
        r=observe(self.report,**self.scope,collector=broken)
        self.assertEqual(r["state"],"OBSERVATION_UNAVAILABLE")
        self.assertNotIn("private diagnostic",str(r))
    def test_manual_canonical_push(self):
        self.scope.update(branch="master",event="workflow_dispatch",pr_number=0)
        self.report.update(head_branch="master",event_name="workflow_dispatch",pull_request=0)
        self.report["run_admission_diagnostics"]["rows"][0]["event"]="push"
        self.assertEqual(self.run_observe()["state"],"SUCCESSFUL_JOB_OBSERVATIONS_BOUND")
        self.assertEqual(self.calls[0].event,"push")

if __name__=="__main__":
    unittest.main(verbosity=2)
