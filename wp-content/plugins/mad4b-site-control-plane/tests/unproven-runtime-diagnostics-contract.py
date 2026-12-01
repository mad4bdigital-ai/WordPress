#!/usr/bin/env python3
from pathlib import Path
s=(Path(__file__).resolve().parents[1]/'includes/class-mad4b-scp-reconnect-hardening.php').read_text()
a=s.index('private static function unproven_runtime_diagnostic_admission(')
b=s.index('private static function historical_authenticated_read_tool_admission(',a)
part=s[a:b]
for x in ('! $post_auth_phase','missing_build_provenance','is_user_logged_in()','current_user_can( \'read\' )','mad4b-site-info','mad4b-session-safe-diagnostics'):
 assert x in part,x
for x in ('mad4b-read-execute','mad4b-enrollment-execute','mad4b-write-execute','mad4b-control-plane-native-apply'):
 assert x not in part,x
assert 'self::unproven_runtime_diagnostic_admission( $request, $restart_grace, $post_auth_phase )' in s
print('unproven-runtime-diagnostics-contract: PASS')
