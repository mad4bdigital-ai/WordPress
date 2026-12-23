import unittest
from tools.audit_pricing_surface_parity import audit

class TestPricingSurfaceParityContract(unittest.TestCase):
    def test_all_primary_pricing_modules_have_four_surface_parity(self):
        errors = audit()
        self.assertEqual(errors, [], f"Pricing surface parity violations: {errors}")

if __name__ == "__main__":
    unittest.main()
