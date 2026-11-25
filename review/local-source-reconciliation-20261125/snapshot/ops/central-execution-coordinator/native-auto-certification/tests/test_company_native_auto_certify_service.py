"""Unit-test real automatic reconciliation trigger without service side effects."""
from __future__ import annotations
import importlib.util
import json
from pathlib import Path
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import patch

HERE=Path(__file__).resolve().parents[1]
SPEC=importlib.util.spec_from_file_location(
    "original_native_auto_certify_service",
    HERE/"scripts/company_native_auto_certify.py")
SERVICE=importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(SERVICE)
SITE="wayfatours:production"
UUID="a3a7cc36-db7e-4a14-8456-b41857def05c"
ORIGIN="https://wayfatours.com"

def source(receipt=None):
    return {"contract":"mad4b.company-native-original-provider-bridge-observation.v1",
       "targets":{
        SITE:{
            "company":"wayfatours","environment":"production",
            "site_uuid":UUID,"canonical_origin":ORIGIN,
            "scopes":{x:{
                "original_305_ready":True,
                "current_central_manager_delegation_verified":True,
                "provider_registered":True,
                "original_312_handler_verified":(x=="content.write"),
                "original_313_write_verified":(x=="content.write" and receipt is not None),
                "original_313_receipt_sha256":receipt if x=="content.write" else None,
                "blockers":[]
            } for x in ("content.write","strategy.write","operations.write","commerce.write")}
        }
    }}

def jobs(*args):
    return {"contract":"mad4b.original-native-domain-job-observer.v1",
            "company":"wayfatours","environment":"production",
            "site_uuid":UUID,"canonical_origin":ORIGIN,"jobs":{}}

class AutocertServiceTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name)
        self.report=self.root/"status.json"
        self.marker=self.root/"last.json"

    def execute(self,receipt):
        with (patch.object(SERVICE,"REPORT",self.report),
              patch.object(SERVICE,"MARKER",self.marker),
              patch.object(SERVICE,"observe_jobs",side_effect=jobs),
              patch.object(SERVICE.os,"geteuid",return_value=0),
              patch.object(SERVICE.subprocess,"run",
                 return_value=SimpleNamespace(returncode=0,stdout="",stderr="")) as runner):
            result=SERVICE.run(read_bridge=lambda:source(receipt))
        return result,runner

    def test_new_original_313_receipt_triggers_existing_reconcile_once(self):
        first,runner=self.execute("a"*64)
        self.assertEqual(first["newly_certified_scopes"],[SITE+":content.write"])
        self.assertTrue(first["reconcile_triggered"])
        self.assertEqual(runner.call_count,1)
        second,runner=self.execute("a"*64)
        self.assertFalse(second["reconcile_triggered"])
        self.assertEqual(runner.call_count,0)
        self.assertEqual(second["accepted_receipts_sha256_by_scope"],{
            SITE+":content.write":"a"*64})

    def test_new_receipt_for_same_scope_retriggers(self):
        self.execute("a"*64)
        again,runner=self.execute("b"*64)
        self.assertTrue(again["reconcile_triggered"])
        self.assertEqual(again["newly_certified_scopes"],[SITE+":content.write"])
        self.assertEqual(runner.call_count,1)

    def test_no_313_never_triggers_service_or_issues_jobs(self):
        result,runner=self.execute(None)
        self.assertFalse(result["reconcile_triggered"])
        self.assertFalse(result["new_305_jobs_issued"])
        self.assertFalse(result["new_grants_created"])
        self.assertEqual(runner.call_count,0)

    def test_failed_reconcile_remains_retryable(self):
        with (patch.object(SERVICE,"REPORT",self.report),
              patch.object(SERVICE,"MARKER",self.marker),
              patch.object(SERVICE,"observe_jobs",side_effect=jobs),
              patch.object(SERVICE.os,"geteuid",return_value=0),
              patch.object(SERVICE.subprocess,"run",
                 return_value=SimpleNamespace(returncode=2,stdout="",stderr=""))):
            result=SERVICE.run(read_bridge=lambda:source("c"*64))
        self.assertFalse(result["reconcile_triggered"])
        self.assertFalse(self.marker.exists())
        self.assertEqual(result["reconcile_state"],"EXISTING_NATIVE_RECONCILE_NOT_ACCEPTED")

    def test_temporarily_missing_scope_does_not_erase_reconcile_history(self):
        old='another-company:staging:operations.write'
        self.marker.write_text(json.dumps({'receipt_sha256_by_scope':{old:'d'*64}}))
        result,runner=self.execute('a'*64)
        self.assertTrue(result['reconcile_triggered'])
        self.assertNotIn(old,result['accepted_receipts_sha256_by_scope'])
        self.assertEqual(json.loads(self.marker.read_text())['receipt_sha256_by_scope'][old],'d'*64)
        second,runner=self.execute('a'*64)
        self.assertFalse(second['reconcile_triggered'])

    def test_observation_lock_released_before_reconcile(self):
        from contextlib import contextmanager
        state={'locked':False}
        @contextmanager
        def observation():
            state['locked']=True
            try:yield
            finally:state['locked']=False
        def bridge():
            self.assertTrue(state['locked']);return source('e'*64)
        def reconcile(*a,**kw):
            self.assertFalse(state['locked']);return SimpleNamespace(returncode=0)
        with (patch.object(SERVICE,'REPORT',self.report),patch.object(SERVICE,'MARKER',self.marker),patch.object(SERVICE,'observe_jobs',side_effect=jobs),patch.object(SERVICE.os,'geteuid',return_value=0),patch.object(SERVICE.subprocess,'run',side_effect=reconcile)):
            r=SERVICE.run(read_bridge=bridge,observation_context=observation,confirm_reconcile=lambda _:False)
            self.assertFalse(r['reconcile_triggered']);self.assertFalse(self.marker.exists())
            r=SERVICE.run(read_bridge=bridge,observation_context=observation,confirm_reconcile=lambda _:True)
            self.assertTrue(r['reconcile_triggered']);self.assertTrue(self.marker.exists())
    def test_priority_rechecked_inside_lock(self):
        import os,fcntl
        lock=self.root/'central.lock';calls=[]
        def admit():
            calls.append(1)
            if len(calls)==2:raise SERVICE.ObservationDeferred('priority')
        with patch.object(SERVICE,'CENTRAL_LOCK',lock),patch.object(SERVICE,'admit_optional',side_effect=admit):
            with self.assertRaises(SERVICE.ObservationDeferred):
                with SERVICE.admitted_observation(wait=0):self.fail('must defer')
        self.assertEqual(len(calls),2)
        fd=os.open(lock,os.O_RDWR)
        try:fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        finally:os.close(fd)

    def test_unrelated_site_must_fail_closed(self):
        unsafe=source()
        unsafe["targets"][SITE]["site_uuid"]="b0725ffa-87e1-47e3-b0c0-c4aa4eb8882b"
        with (patch.object(SERVICE,"REPORT",self.report),
              patch.object(SERVICE,"MARKER",self.marker),
              patch.object(SERVICE,"observe_jobs",side_effect=jobs),
              patch.object(SERVICE.os,"geteuid",return_value=0)):
            with self.assertRaises(RuntimeError):
                SERVICE.run(read_bridge=lambda:unsafe)

if __name__=="__main__":
    unittest.main()
