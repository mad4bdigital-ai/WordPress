"""No-network contract tests for the actual inline comment status listener."""
import copy
import io
import json
import os
from pathlib import Path
import tempfile
import textwrap
import unittest
from unittest.mock import patch
from urllib.parse import urlsplit

WORKFLOW = Path(__file__).resolve().parents[1] / '.github/workflows/mad4b-ci-comment-status.yml'
SCRIPT = textwrap.dedent(WORKFLOW.read_text().split("python3 - <<'PY'\n", 1)[1].split('\n          PY\n', 1)[0])
REPO = 'example/repository'
HEAD = 'a' * 40


class ListenerTests(unittest.TestCase):
    def setUp(self):
        user = {'type': 'User', 'login': 'maintainer', 'id': 7}
        self.event = {'action': 'created', 'comment': {'body': '/ci status', 'user': user},
                      'sender': user, 'repository': {'id': 1, 'full_name': REPO},
                      'issue': {'number': 12, 'pull_request': { 'url': 'fixture'}}}
        self.pr = {'state': 'open', 'head': {'sha': HEAD, 'ref': 'feature', 'repo': {'id': 1}}}
        self.permission = 'write'
        self.posts = []
        self.requests = []
        self.head_reads = 0
        self.change_head = False
        self.runs = [self.run_row(1, 10, 'failure'), self.run_row(1, 11, 'success'),
                     self.run_row(2, 12, 'failure')]
        self.total_count = None

    def run_row(self, workflow_id, run_id, state):
        return {'head_sha': HEAD, 'head_branch': 'feature', 'event': 'pull_request',
                'head_repository': {'id': 1}, 'pull_requests': [{'number': 12}],
                'workflow_id': workflow_id, 'id': run_id, 'conclusion': state}

    def fake_api(self, request, timeout):
        path = urlsplit(request.full_url).path
        prefix = '/repos/' + REPO
        self.assertTrue(path.startswith(prefix + '/'))
        self.requests.append(path)
        path = path[len(prefix):]
        if path == '/collaborators/maintainer/permission':
            response = {'permission': self.permission}
        elif path == '/pulls/12':
            self.head_reads += 1
            response = copy.deepcopy(self.pr)
            if self.change_head and self.head_reads > 1:
                response['head']['sha'] = 'b' * 40
        elif path == '/actions/runs':
            response = {'workflow_runs': self.runs,
                        'total_count': len(self.runs) if self.total_count is None else self.total_count}
        elif path == '/issues/12/comments' and request.get_method() == 'POST':
            self.posts.append(json.loads(request.data)['body'])
            response = {'id': 99}
        else:
            self.fail('Unexpected request: ' + path)
        return io.BytesIO(json.dumps(response).encode())

    def invoke(self):
        with tempfile.TemporaryDirectory() as d:
            event_path = Path(d) / 'event.json'
            event_path.write_text(json.dumps(self.event))
            with patch.dict(os.environ, {'GITHUB_EVENT_PATH': str(event_path), 'GITHUB_REPOSITORY': REPO,
                                         'GH_TOKEN': 'fixture-token'}), patch('urllib.request.urlopen', self.fake_api):
                exec(compile(SCRIPT, str(WORKFLOW), 'exec'), {})

    def test_latest_run_and_failure_link(self):
        self.invoke()
        self.assertEqual(len(self.posts), 1)
        self.assertIn('Workflow count: 2', self.posts[0])
        self.assertIn('/actions/runs/12', self.posts[0])
        self.assertNotIn('/actions/runs/10', self.posts[0])

    def test_read_permission_denied(self):
        self.permission = 'read'
        self.invoke()
        self.assertFalse(self.posts)
        self.assertEqual(len(self.requests), 1)

    def test_wrong_command_and_sender(self):
        self.event['comment']['body'] = '/ci full'
        self.invoke()
        self.event['comment']['body'] = '/ci status'
        self.event['sender'] = {'id': 8}
        self.invoke()
        self.assertFalse(self.requests)

    def test_fork_denied(self):
        self.pr['head']['repo']['id'] = 2
        self.invoke()
        self.assertFalse(self.posts)
        self.assertEqual(len(self.requests), 2)

    def test_changed_head_rejected(self):
        self.change_head = True
        with self.assertRaisesRegex(RuntimeError, 'head changed'):
            self.invoke()
        self.assertFalse(self.posts)

    def test_unbound_and_other_pr_excluded(self):
        self.runs += [dict(self.run_row(3, 13, 'failure'), pull_requests=[]),
                      dict(self.run_row(4, 14, 'failure'), pull_requests=[{'number': 13}])]
        self.invoke()
        self.assertIn('Workflow count: 2', self.posts[0])
        self.assertIn('Excluded runs without explicit PR association: 1', self.posts[0])
        self.assertNotIn('/actions/runs/13', self.posts[0])
        self.assertNotIn('/actions/runs/14', self.posts[0])

    def test_partial_results_disclosed(self):
        self.total_count = 101
        self.invoke()
        self.assertIn('Partial results:', self.posts[0])


if __name__ == '__main__':
    unittest.main()
