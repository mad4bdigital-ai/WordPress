import json
import io
from contextlib import redirect_stdout
import subprocess
import sys
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import stdio_routing as routing
import stdio_probe_auto as auto
import stdio_scope as scope

class DiagnosticTests(unittest.TestCase):
    def failure(self, argv, expected, stderr='', stdout='', rc=1, payload=None):
        with patch.object(routing.subprocess,'run',return_value=SimpleNamespace(returncode=rc,stdout=stdout,stderr=stderr)):
            with self.assertRaises(RuntimeError) as caught:
                routing.run(argv,payload=payload)
        self.assertEqual(str(caught.exception),expected)
        self.assertNotIn('SECRET_FIXTURE',str(caught.exception))

    def test_stage_and_reason(self):
        for detail,reason in [('Error: mcp-adapter is not a registered wp command','WPCLI_COMMAND_UNAVAILABLE'),
                              ('PHP Fatal error: SECRET_FIXTURE','PHP_FATAL'),
                              ('permission denied SECRET_FIXTURE','PERMISSION_DENIED'),
                              ('No such container: SECRET_FIXTURE','CONTAINER_UNAVAILABLE'),
                              ('unknown SECRET_FIXTURE','NONZERO_EXIT')]:
            self.failure(['wp','mcp-adapter','list'],'MCP_STDIO_PROBE_UNAVAILABLE:SERVER_LIST:'+reason,stderr=detail)
        self.failure(['wp','mcp-adapter','serve'],'MCP_STDIO_PROBE_UNAVAILABLE:TOOLS_LIST:ACTOR_REJECTED',
                     stderr='Error: Invalid user SECRET_FIXTURE',payload=json.dumps({'id':2,'method':'tools/list'}))
        self.failure(['wp','mcp-adapter','serve'],'MCP_STDIO_PROBE_UNAVAILABLE:TOOLS_CALL:NONZERO_EXIT',
                     payload=json.dumps({'id':2,'method':'tools/call','params':{'secret':'SECRET_FIXTURE'}}))
        self.failure(['wp','eval','SECRET_FIXTURE'],'MCP_STDIO_PROBE_UNAVAILABLE:OBSERVATION_STORE:NONZERO_EXIT')

    def test_busy_compatibility(self):
        self.failure(['wp','mcp-adapter','serve'],'MCP_STDIO_READ_SLOT_BUSY',stdout='STAGING_WPCLI_BUSY')

    def test_generic_busy_marker_in_both_readers(self):
        self.failure(['wp','mcp-adapter','serve'],'MCP_STDIO_READ_SLOT_BUSY',stderr='WPCLI_BUSY')
        failure=SimpleNamespace(returncode=75,stdout='',stderr='WPCLI_BUSY')
        with patch.object(scope.subprocess,'run',return_value=failure):
            with self.assertRaisesRegex(RuntimeError,'^CENTRAL_WORDPRESS_BUSY$'):
                scope.run(['docker','ps'])

    def test_busy_completion_is_deferred_not_verified(self):
        for reason in sorted(auto.BUSY_REASONS):
            def execute():raise RuntimeError(reason)
            with redirect_stdout(io.StringIO()) as buf:
                self.assertEqual(auto.main(execute),75)
            result=json.loads(buf.getvalue())
            self.assertEqual(result['state'],'READ_PROBE_DEFERRED')
            self.assertFalse(result['original_313_verified'])
            self.assertFalse(result['authorization_granted'])

    def test_nonbusy_completion_is_failure(self):
        def execute():raise RuntimeError('WPCLI_DYNAMIC_ACTOR_READBACK_DENIED')
        with redirect_stdout(io.StringIO()) as buf:
            self.assertEqual(auto.main(execute),2)
        self.assertEqual(json.loads(buf.getvalue())['state'],'READ_PROBE_UNAVAILABLE')

    def test_timeout_and_launch_failure_redacted(self):
        for error,kind in [(subprocess.TimeoutExpired(['SECRET_FIXTURE'],35),'TIMEOUT'),(OSError('SECRET_FIXTURE'),'PROCESS_START_FAILED')]:
            with patch.object(routing.subprocess,'run',side_effect=error):
                with self.assertRaisesRegex(RuntimeError,'^MCP_STDIO_PROBE_UNAVAILABLE:SERVER_LIST:'+kind+'$'):
                    routing.run(['wp','mcp-adapter','list'])

    def test_output_limit(self):
        self.failure(['wp','mcp-adapter','list'],'MCP_STDIO_PROBE_UNAVAILABLE:SERVER_LIST:OUTPUT_LIMIT',
                     stdout='x'*5000001,rc=0)

    def test_invalid_registry_json(self):
        with self.assertRaisesRegex(RuntimeError,'^MCP_STDIO_SERVER_REGISTRY_INVALID_JSON$'):
            routing.server_ids('php-test',1,runner=lambda *a,**k:'SECRET_FIXTURE')

if __name__=='__main__':unittest.main()
