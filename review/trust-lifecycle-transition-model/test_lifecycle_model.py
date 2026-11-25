import unittest
from lifecycle_model import Fixture, Stage, Rehearsal, LEGACY, PROPOSED, unresolved

class TestLifecycle(unittest.TestCase):
    def test_legacy_cycle(self):
        self.assertEqual(set(unresolved(LEGACY)),set(LEGACY))
    def test_proposed_acyclic(self):
        self.assertEqual(unresolved(PROPOSED),())
    def test_missing_dependency(self):
        self.assertEqual(unresolved({"runtime":{"unknown"}}),("runtime",))
    def test_independent_issuer_has_no_owner_dependency(self):
        self.assertEqual(PROPOSED["independent_issuer_review"],set())
    def test_cannot_skip_issuer(self):
        r=Rehearsal()
        with self.assertRaises(ValueError):r.observe(Fixture.BOOTSTRAP_ACCEPTANCE)
        self.assertEqual(r.stage,Stage.LEGACY_HOLD)
    def test_cannot_skip_registration(self):
        r=Rehearsal()
        r.observe(Fixture.INDEPENDENT_REVIEW)
        r.observe(Fixture.BOOTSTRAP_ACCEPTANCE)
        with self.assertRaises(ValueError):r.observe(Fixture.RUNTIME_ACCEPTANCE)
    def test_failure_returns_fixture_hold(self):
        r=Rehearsal()
        r.observe(Fixture.INDEPENDENT_REVIEW)
        r.observe(Fixture.BOOTSTRAP_ACCEPTANCE)
        self.assertEqual(r.observe(Fixture.FAILED_ACCEPTANCE)["fixture_stage"],"LEGACY_HOLD")
    def test_no_external_inputs(self):
        with self.assertRaises(ValueError):Rehearsal().observe({"signed":True})
    def test_success_is_not_real_authority(self):
        r=Rehearsal()
        for event in [Fixture.INDEPENDENT_REVIEW,Fixture.BOOTSTRAP_ACCEPTANCE,
                      Fixture.OWNER_ACCEPTANCE,Fixture.RUNTIME_ACCEPTANCE]:
            report=r.observe(event)
        self.assertEqual(report["fixture_stage"],"RUNTIME_REHEARSED")
        self.assertTrue(report["simulation_only"])
        for key in ["owner_registered","authority_conferred","guard_changed","release_approved","live_mutation"]:
            self.assertIs(report[key],False)

if __name__=="__main__":
    unittest.main()
