import unittest
from unittest.mock import patch
from tools import master_component_certification_intake as intake


class HistoricalVerdict(unittest.TestCase):
    def setUp(self):
        self.sha = 'a' * 40
        self.run = dict(id=7, head_sha=self.sha, head_branch='master', event='push',
                        status='completed', conclusion='failure', run_attempt=1,
                        path='.github/workflows/mad4b-release-verdict.yml',
                        head_repository={'full_name': 'mad4bdigital-ai/WordPress'})
        self.jobs = [dict(id=i, run_id=7, head_sha=self.sha, run_attempt=1,
                          status='completed', conclusion=result, name=name)
                     for i, name, result in [
                         (1, 'Repository release verdict', 'success'),
                         (2, 'Bind original historical Master components to current Master', 'failure')]]
        self.jobs[0]['steps'] = [dict(name=n, conclusion='success') for n in
                                 ('Upload exact-head release verdict', 'Enforce release verdict')]

    def check_run(self):
        with patch.object(intake, 'github_api', return_value=[dict(total_count=2, jobs=self.jobs)]):
            return intake.exact_verdict_run(self.run, self.sha)

    def test_catalog_selects_only_matching_current_trees(self):
        rows = {'old': {'source_tree_sha': 'changed'}, 'current': {'source_tree_sha': 'same'}}
        with patch.object(intake.subprocess, 'check_output', return_value='same'):
            intake._check_catalog_scope('.', self.sha, rows, frozenset(['current']))
            for scope in (frozenset(), frozenset(['missing']), frozenset(rows)):
                with self.assertRaises(ValueError):
                    intake._check_catalog_scope('.', self.sha, rows, scope)

    def test_downstream_failure_only(self):
        self.assertEqual(self.check_run(), 7)
        with self.assertRaises(ValueError):
            intake.exact_historical_run(self.run, self.sha, 'mad4b-release-verdict.yml')

    def test_untrusted_or_incomplete(self):
        for row, field, value in [(self.run, 'event', 'pull_request'),
                                  (self.jobs[0], 'conclusion', 'failure'),
                                  (self.jobs[1], 'name', 'other failure'),
                                  (self.jobs[1], 'run_attempt', 2),
                                  (self.jobs[0], 'head_sha', 'b'*40),
                                  (self.jobs[0]['steps'][1], 'conclusion', 'skipped')]:
            with self.subTest(field=field), patch.dict(row, {field: value}):
                with self.assertRaises(ValueError):
                    self.check_run()
        self.jobs.pop()
        with self.assertRaises(ValueError):
            self.check_run()


if __name__ == '__main__':
    unittest.main()
