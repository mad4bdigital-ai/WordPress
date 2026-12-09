from pathlib import Path
import re
import subprocess
ROOT=Path(__file__).resolve().parents[1]
life=(ROOT/'includes/class-mad4b-scp-schema-lifecycle.php').read_text(encoding='utf-8')
lease=(ROOT/'includes/class-mad4b-scp-runtime-maintenance-lease.php').read_text(encoding='utf-8')
main=(ROOT/'mad4b-site-control-plane.php').read_text(encoding='utf-8')
for marker in ('package_identity()', 'MAD4B_SCP_Schema::is_ready()', 'wp_schedule_single_event', 'maybe_reconcile_admin_lifecycle', 'reconcile_scheduled', 'mark_current_package_applied', 'retry_due()', 'restart_grace()', 'admin_package_lifecycle', 'next_attempt_at', 'MAD4B_SCP_Schema::install_or_upgrade()', 'applied_package_identity', 'wp_clear_scheduled_hook'):
    assert marker in life, marker
assert "MAD4B_SCP_Schema_Lifecycle::boot();" in main
plugin=(ROOT/'includes/class-mad4b-scp-plugin.php').read_text(encoding='utf-8')
activation = plugin.split("public static function activate()", 1)[1].split("public static function boot()", 1)[0]
assert "MAD4B_SCP_Schema_Lifecycle::complete_after_schema( 'activation' )" in activation
assert "MAD4B_SCP_Audit::ensure_head_initialized()" not in activation
assert "MAD4B_SCP_Crypto_Profile::provision_for_lifecycle(" not in activation
assert activation.index("::complete_after_schema( 'activation' )") < activation.index("::activation_bootstrap()")
assert "self::prepare_lifecycle_storage( $state )" in life
assert "return true === self::complete_after_schema( $source );" in life
build=(ROOT/'MAD4B-RUNTIME-BUILD.txt').read_text(encoding='utf-8')
release_lines=[line.strip() for line in build.splitlines() if line.strip().startswith('release=')]
assert len(release_lines)==1, release_lines
release=release_lines[0].split('=',1)[1].strip()
assert re.fullmatch(r'(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)', release), release
assert f"Version: {release}" in main
assert f"define( 'MAD4B_SCP_VERSION', '{release}' );" in main
assert 'hash_file' not in life
assert 'lstat(' not in life
assert 'hash_file' not in life
assert 'MAD4B_SCP_Schema::MIGRATION_ID' in life and 'MAD4B_SCP_Schema::VERSION' in life
assert "MAD4B_SCP_Schema::migration_contract_sha256()" in life
assert "MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'schema_lifecycle' )" in life
assert "MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $token, 'schema_lifecycle' )" in life
assert "mad4b_scp_runtime_maintenance_lock_v1" in lease
assert "HARD_TTL = 1200" in lease
assert "MAD4B_SCP_Self_Update::managed_apply_in_progress()" in life
assert "if ( ! empty( $grace['active'] ) ) return;" in life
# The runtime contract is intentionally independent of the plugin release.
identity_body = life.split('public static function package_identity() {', 1)[1].split('public static function mark_current_package_applied', 1)[0]
assert 'MAD4B_SCP_VERSION' not in identity_body
test = ROOT / 'tests/schema-lifecycle-noop-runtime.php'
def schema_key(version):
    result = subprocess.run(['php', str(test), version], check=True, text=True, capture_output=True)
    return next(line.split('=', 1)[1] for line in result.stdout.splitlines() if line.startswith('SCHEMA_CONTRACT_IDENTITY='))
assert schema_key('0.4.147') == schema_key('0.4.148')
print('Code-only release change: PASS (same schema identity)')
print('mad4b.schema-lifecycle-same-version.v1: PASS')
