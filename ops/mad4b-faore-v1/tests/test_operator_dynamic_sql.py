import hashlib
import importlib.util
import sys
import tempfile
import types
import unittest
from pathlib import Path
from root_owned_fixture import fixture_owner
from unittest.mock import patch

ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
SPEC=importlib.util.spec_from_file_location(
    "faore_native_operator",ROOT/"integrations/vps-native-operator.py")
OP=importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(OP)


class NativeOperatorIntegrationTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.command=Path(self.tmp.name)/"command.sql"
        self.readback=Path(self.tmp.name)/"readback.sql"
        self.command.write_bytes(b"SELECT 1;\n")
        self.readback.write_bytes(b"SELECT 1;\n")
        self.command.chmod(0o600)
        self.readback.chmod(0o600)
        owner=fixture_owner([self.command,self.readback]);owner.start();self.addCleanup(owner.stop)
        self.args=types.SimpleNamespace(
            kind="sql",intent="read",company="wayfatours",
            environment="production",
            file=str(self.command),
            sha256=hashlib.sha256(self.command.read_bytes()).hexdigest(),
            readback_file=str(self.readback),
            expected_readback_sha256="a"*64,
            correlation_id="fake-correlation-0001",
        )
        self.policy={
            "allow_raw_sql":True,"allow_general_shell":True,
            "scopes":{"wayfatours:production":{
                "allow_operator":True,"allow_sql":True,
                "allow_mutation":True,"allow_production_mutation":True
            }}
        }
        self.target={
            "site_uuid":"a3a7cc36-db7e-4a14-8456-b41857def05c",
            "canonical_origin":"https://wayfatours.com",
            "coolify_service_uuid":"a"*24,
            "target_container_id":"b"*64,
            "database_container_id":"c"*64,
        }

    def tearDown(self):
        self.tmp.cleanup()

    def test_untrusted_owner_rejected_without_sql_execution(self):
        with fixture_owner([self.command],uid=1000),patch.object(OP,"scoped_sql_runtime",return_value=self.target),patch.object(OP,"sql_exec") as execute:
            with self.assertRaisesRegex(RuntimeError,"UNSAFE_COMMAND_FILE"):
                OP.preflight(self.args,self.policy)
            execute.assert_not_called()

    def test_no_hardcoded_target_map(self):
        self.assertFalse(hasattr(OP,"TARGETS"))

    def test_read_plan_pins_dynamic_docker_id(self):
        with patch.object(OP,"scoped_sql_runtime",return_value=self.target):
            plan=OP.preflight(self.args,self.policy)
        self.assertEqual(plan["runtime_target"]["database_container_id"],"c"*64)
        self.assertFalse(plan["execution_performed"])
        self.assertFalse(plan["mutating"])

    def test_permission_denial_precedes_runtime_probe(self):
        policy={**self.policy,"scopes":{"wayfatours:production":{
            "allow_operator":False,"allow_sql":False}}}
        with patch.object(OP,"scoped_sql_runtime") as fn:
            with self.assertRaises(RuntimeError):
                OP.preflight(self.args,policy)
            fn.assert_not_called()

    def test_container_changed_between_plan_and_apply_denied_before_execution(self):
        with patch.object(OP,"scoped_sql_runtime",return_value=self.target):
            plan=OP.preflight(self.args,self.policy)
        stale={**self.target,"database_container_id":"d"*64}
        with patch.object(OP,"scoped_sql_runtime",return_value=stale):
            with self.assertRaisesRegex(RuntimeError,"RUNTIME_TARGET_CHANGED"):
                OP.apply(self.args,plan)

    def test_verified_bytes_remain_immutable_after_path_change(self):
        self.args.timeout=15
        self.args.expected_readback_sha256=hashlib.sha256(b"1\n").hexdigest()
        audit=Path(self.tmp.name)/"receipts"
        observed=[]
        def fake_sql(container, data, timeout, read_only):
            observed.append((data,read_only))
            return types.SimpleNamespace(returncode=0,stdout=b"1\n",stderr=b"")
        def fake_journal(job,event,data):
            if event=="OPERATOR_EXECUTION_ATTEMPTED":
                self.command.write_bytes(b"SELECT 2;\n")
                self.readback.write_bytes(b"SELECT 3;\n")
        with patch.object(OP,"scoped_sql_runtime",return_value=self.target), \
             patch.object(OP,"AUDIT",audit),patch.object(OP,"journal",side_effect=fake_journal), \
             patch.object(OP,"sql_exec",side_effect=fake_sql):
            plan=OP.preflight(self.args,self.policy)
            result=OP.apply(self.args,plan)
        self.assertEqual(observed,[(b"SELECT 1;\n",True),(b"SELECT 1;\n",True)])
        self.assertEqual(result["state"],"VERIFIED")
        self.assertFalse(result["mutation_performed"])

    def test_changed_expected_readback_rejected_before_execution(self):
        with patch.object(OP,"scoped_sql_runtime",return_value=self.target):
            plan=OP.preflight(self.args,self.policy)
            self.args.expected_readback_sha256="b"*64
            with patch.object(OP,"sql_exec") as runner:
                with self.assertRaisesRegex(RuntimeError,"EXPECTED_READBACK_CHANGED"):
                    OP.apply(self.args,plan)
                runner.assert_not_called()


if __name__=="__main__":
    unittest.main()
