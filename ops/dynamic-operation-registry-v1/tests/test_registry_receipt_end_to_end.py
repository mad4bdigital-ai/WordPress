"""Signed candidate qualification and verifier integration; never swap live root."""
import json
from pathlib import Path
import subprocess
import sys
import unittest

BASE=Path(__file__).resolve().parents[1]/'integrations'
ENROLLED=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
PLANS=Path('/var/lib/mad4b/dynamic-operation-registry/plans')

class RegistryReceiptEndToEndTests(unittest.TestCase):
    def test_qualified_candidate_signed_and_verified_in_isolated_interpreter(self):
        script=r'''
import importlib.util,json,hashlib,shutil,tempfile
from cryptography.exceptions import InvalidSignature
from pathlib import Path
from unittest.mock import patch
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
import sys
base=Path(sys.argv[1]);enrolled=Path(sys.argv[2]);plans=Path(sys.argv[3])
def load(filename,name):
    spec=importlib.util.spec_from_file_location(name,base/filename)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module
with tempfile.TemporaryDirectory(prefix='mad4b-registry-e2e-') as td:
    root=Path(td)
    candidate=root/'candidate'
    baseline=root/'baseline'
    shutil.copytree(enrolled,candidate,symlinks=True)
    shutil.copytree(enrolled,baseline,symlinks=True)
    candidate.chmod(0o700)
    baseline.chmod(0o700)
    key=Ed25519PrivateKey.generate()
    pub=root/'qualifier.pub'
    pub.write_bytes(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw))
    issuer=load('registry_qualification_receipt.py','issuer_e2e')
    receipt=issuer.issue(candidate,baseline,key,plans)
    verifier=load('registry_enrolled_exchange.py','verifier_e2e')
    with patch.object(verifier,'QUALIFIER_PUBLIC_KEY',pub),patch.object(verifier,'ENROLLED',baseline):
        assert verifier.verify_candidate_receipt(candidate,receipt)
        (candidate/'admission.py').write_bytes(b'tampered')
        try:verifier.verify_candidate_receipt(candidate,receipt)
        except RuntimeError as exc:assert 'DIGEST_MISMATCH' in str(exc)
        else:raise AssertionError('tampered candidate accepted')
    # Restore the candidate: isolate authority mismatch from content tampering.
    shutil.copy2(baseline/'admission.py',candidate/'admission.py')
    assert hashlib.sha256((candidate/'admission.py').read_bytes()).hexdigest()==receipt['candidate_sha256']['admission.py']
    # An otherwise valid receipt must not be accepted under another authority.
    other=Ed25519PrivateKey.generate()
    pub.write_bytes(other.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw))
    with patch.object(verifier,'QUALIFIER_PUBLIC_KEY',pub),patch.object(verifier,'ENROLLED',baseline):
        try:verifier.verify_candidate_receipt(candidate,receipt)
        except RuntimeError as exc:
            assert 'SIGNATURE_UNVERIFIED' in str(exc)
            assert isinstance(exc.__cause__,InvalidSignature)
        else:raise AssertionError('unrelated qualification authority accepted')
    print(json.dumps({'verified':True,'tampering_rejected':True,'wrong_authority_rejected':True}))
'''
        proc=subprocess.run([sys.executable,'-I','-c',script,str(BASE),str(ENROLLED),str(PLANS)],
                            capture_output=True,text=True,timeout=45)
        self.assertEqual(proc.returncode,0,proc.stderr)
        self.assertTrue(json.loads(proc.stdout)['tampering_rejected'])
        self.assertTrue(json.loads(proc.stdout)['wrong_authority_rejected'])
