import copy
import unittest

from execution_contract import CONTRACT, ContractError, digest, validate_job, validate_receipt


class ContractTests(unittest.TestCase):
    def setUp(self):
        self.identity = {
            "company": "sample-company", "environment": "production",
            "site_uuid": "12345678-1234-1234-1234-123456789abc",
            "origin": "https://example.invalid",
        }
        self.job = {
            "contract": CONTRACT, "job_id": "job-001", "operation": "apply",
            "source": dict(self.identity),
            "target": dict(self.identity, company="another-company"),
            "resource": {"provider": "jetengine", "type": "cpt", "key": "property-rates"},
            "expected_preimage_sha256": "a" * 64, "change": {"fields": []},
        }

    def test_dynamic_company_environment_and_resource(self):
        self.assertEqual(validate_job(self.job)["operation"], "apply")
        self.job["target"]["environment"] = "custom-preview"
        self.job["resource"]["key"] = "transport-rates"
        self.assertEqual(validate_job(self.job)["resource"]["key"], "transport-rates")

    def test_write_requires_preimage(self):
        self.job.pop("expected_preimage_sha256")
        with self.assertRaises(ContractError):
            validate_job(self.job)

    def test_receipt_binds_exact_target(self):
        receipt = {
            "contract": CONTRACT, "job_id": "job-001", "operation": "apply",
            "target": copy.deepcopy(self.job["target"]),
            "status": "completed", "readback_sha256": digest({"ok": True}),
        }
        self.assertEqual(validate_receipt(self.job, receipt)["status"], "completed")
        receipt["target"]["company"] = "different"
        with self.assertRaises(ContractError):
            validate_receipt(self.job, receipt)

    def test_readonly_operation_needs_no_change(self):
        self.job["operation"] = "inventory"
        self.job.pop("change")
        self.job.pop("expected_preimage_sha256")
        validate_job(self.job)


if __name__ == "__main__":
    unittest.main()
