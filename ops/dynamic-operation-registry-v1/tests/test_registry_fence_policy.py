import importlib.util
from pathlib import Path
import unittest

BASE=Path(__file__).resolve().parents[1]/'integrations'

def load(name):
    spec=importlib.util.spec_from_file_location(name,BASE/(name+'.py'))
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

class RegistryFencePolicyTests(unittest.TestCase):
    def test_both_worker_helpers_use_canonical_enrolled_lock(self):
        policy=load('registry_fence_policy')
        for name in ('registry_digest_subprocess','registry_claimed_execution_subprocess'):
            helper=load(name)
            self.assertEqual(helper.enforce_lock_namespace(policy.ENROLLED_SWAP_LOCK),policy.ENROLLED_SWAP_LOCK)
            with self.assertRaisesRegex(RuntimeError,'REGISTRY_SWAP_LOCK_NAMESPACE_MISMATCH'):
                helper.enforce_lock_namespace(Path('/tmp/alternate-registry.lock'))
