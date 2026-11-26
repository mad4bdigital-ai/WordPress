"""Historical receipt diagnostics; synthetic read-only fixtures, no live authority."""
import hashlib
import json
import tempfile
import unittest
from pathlib import Path
from catalog_observation import compare_site_receipts


class LegacyReceiptClassification(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.directory = Path(self.tmp.name)
        self.row = dict(request_id='11111111-1111-4111-8111-111111111111',
                        site_uuid='22222222-2222-4222-8222-222222222222',
                        company_code='fixture', environment='staging',
                        operation='site.identity.read', state='COMPLETED',
                        plan_sha256='a'*64, result_contract='fixture.v1',
                        original_313_certified=False)
        self.host = dict(self.row, contract='mad4b.company.site-operations.v1.host-receipt', result={'fixture': True})
        digest = hashlib.sha256(json.dumps(dict(request_id=self.host['request_id'],
            state=self.host['state'], contract=self.host['result_contract'], result=self.host['result']),
            sort_keys=True, ensure_ascii=False, separators=(',', ':')).encode()).hexdigest()
        self.row['evidence_sha256'] = self.host['evidence_sha256'] = digest

    def verify(self, expected, matched=False):
        p = self.directory / (self.row['request_id']+'.json')
        p.write_text(json.dumps(self.host))
        p.chmod(0o600)
        before = p.read_bytes()
        counts, scopes = compare_site_receipts([self.row], self.directory)
        self.assertEqual(counts, {expected: 1})
        self.assertEqual(next(iter(scopes.values()))['matched_states'], {'COMPLETED': 1} if matched else {})
        self.assertEqual(p.read_bytes(), before)

    def test_exact_match(self):
        self.verify('MATCHED_HISTORICAL_RECEIPT', True)

    def test_missing_binding(self):
        del self.host['plan_sha256']
        self.verify('LEGACY_HOST_PLAN_BINDING_MISSING')

    def test_missing_binding_with_wrong_scope(self):
        del self.host['plan_sha256']
        self.host['company_code'] = 'other'
        self.verify('CENTRAL_HOST_RECEIPT_MISMATCH')

    def test_invalid_expected_plan(self):
        del self.host['plan_sha256']
        self.row['plan_sha256'] = 'invalid'
        self.verify('CENTRAL_HOST_RECEIPT_MISMATCH')

    def test_missing_binding_not_certified(self):
        del self.host['plan_sha256']
        self.host['original_313_certified'] = True
        self.verify('CENTRAL_HOST_RECEIPT_MISMATCH')

    def test_invalid_receipt_integrity(self):
        del self.host['plan_sha256']
        self.host['result'] = {'changed': True}
        self.verify('HOST_RECEIPT_INTEGRITY_MISMATCH')

    def test_explicit_wrong_plan(self):
        self.host['plan_sha256'] = 'b'*64
        self.verify('CENTRAL_HOST_RECEIPT_MISMATCH')

    def test_exact_binding_authority_mismatch(self):
        self.host['original_313_certified'] = True
        self.verify('RECEIPT_AUTHORITY_MISMATCH')
