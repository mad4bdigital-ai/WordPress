import sys
import unittest
from graphlib import CycleError
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from dependency_plan import schedule


class ScheduleTests(unittest.TestCase):
    checks = [{'check': k} for k in ('view','schema','independent')]
    graph = {'view':['schema']}

    def test_change_propagates_to_dependent_only(self):
        self.assertEqual(schedule(self.checks,self.graph,{'schema':'new'},{'schema':'old'}),
                         ['schema','view'])

    def test_stable_baseline(self):
        self.assertEqual(schedule(self.checks,self.graph,{'schema':'x'},{'schema':'x'}),[])

    def test_lost_fingerprint_rechecks_dependents(self):
        self.assertEqual(schedule(self.checks, self.graph, {}, {'schema': 'old'}),
                         ['schema', 'view'])

    def test_invalid_dependencies(self):
        with self.assertRaises(CycleError):
            schedule(self.checks,{'view':['schema'],'schema':['view']},{})
        with self.assertRaises(ValueError):
            schedule(self.checks,{'view':['missing']},{})
