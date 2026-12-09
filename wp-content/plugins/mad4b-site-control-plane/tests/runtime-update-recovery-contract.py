"""Execute standalone recovery/broker fixtures; never treat them as PHPUnit."""
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[1]
for fixture in ('runtime-update-recovery-runtime.php', 'dynamic-first-party-enrollment-runtime.php',
                'native-update-routing-runtime.php', 'adaptive-operation-router-runtime.php',
                'post-manual-update-guidance-runtime.php', 'plugin-operation-readiness-runtime.php',
                'upgrade-authority-diagnostic-lanes-hermetic.php',
                'read-callback-boundary-runtime.php', 'gateway-regression-runtime.php',
                'context-scan-completeness-runtime.php', 'drive-scan-continuation-runtime.php'):
    # Unicode-dependent context scan and drive scan require the configured PHP CLI extensions.
    # Use the same configured CLI environment for that exact hermetic case.
    # Keep php -n for every other source-only fixture.
    args = ['php', str(root / 'tests' / fixture)] if fixture in ('drive-scan-continuation-runtime.php', 'context-scan-completeness-runtime.php') else [
        'php', '-n', str(root / 'tests' / fixture)]
    result = subprocess.run(args, capture_output=True, text=True, check=False)
    if result.returncode:
        raise RuntimeError(
            "Hermetic PHP fixture failed: " + fixture
            + " exit=" + str(result.returncode)
            + " stdout_tail=" + repr(result.stdout[-3500:])
            + " stderr_tail=" + repr(result.stderr[-3500:])
        )
    print(result.stdout, end="")
parity = (root / 'includes/class-mad4b-scp-remote-operation-parity.php').read_text()
enrollment_mount = parity.split('public static function enrollment_abilities()', 1)[1].split('public static function register_abilities()', 1)[0]
assert 'array_keys( MAD4B_SCP_Governed_Ability_Census::eligible() )' in enrollment_mount
assert '$registry_ready' in enrollment_mount
update = (root / 'includes/class-mad4b-scp-self-update.php').read_text()
native = update.split('public static function native_apply', 1)[1].split('public static function bootstrap_native_apply', 1)[0]
planner = update.split('public static function native_plan', 1)[1].split('public static function native_apply', 1)[0]
assert planner.index("$plan['plan_sha256'] =") < planner.index("$plan['execution_guidance'] =")
assert ': self::can_bootstrap_native_apply( $input );' in native
assert 'MAD4B_SCP_Runtime_Release_Set::revalidate_control_plane_bootstrap( $input )' in native
assert '(bool) $bootstrap_revalidate && empty( $runtime_bootstrap )' in native
replacement = update.split('private static function apply_verified_archive', 1)[1]
assert replacement.index('MAD4B_SCP_Runtime_Release_Set::revalidate_control_plane_bootstrap( array() )') < replacement.index('$upgrader->install(')
print('RUNTIME_UPDATE_RECOVERY_CONTRACT_PASS; hermetic only, live acceptance pending')

includes = root / 'includes'
assert "$checkpoint['repair_guidance'] = self::repair_guidance(" in (includes / 'class-mad4b-scp-staging-write-authority.php').read_text()
assert "$result['repair_guidance'] = self::repair_guidance( $result, self::persisted_status() );" in (includes / 'class-mad4b-scp-skill-runtime-certification.php').read_text()
assert "$public['verification_guidance'] = self::connection_verification_guidance( $status );" in (includes / 'class-mad4b-scp-google-drive-context.php').read_text()

read_consistency = (includes / 'class-mad4b-scp-read-consistency.php').read_text()
assert "'wp_register_ability_args', array( 'MAD4B_SCP_Connector_Resilience', 'wrap_read_registration' ), 180, 2" in read_consistency
abilities = (includes / 'class-mad4b-scp-abilities.php').read_text()
registration = (includes / 'trait-mad4b-scp-abilities-registration.php').read_text()
assert "require_once __DIR__ . '/trait-mad4b-scp-abilities-registration.php';" in abilities
assert "use MAD4B_SCP_Abilities_Registration_Trait;" in abilities
assert "$this->register_source_abilities();" in abilities
assert "trait MAD4B_SCP_Abilities_Registration_Trait" in registration
assert "'prepare_execution' => array( 'type' => 'boolean', 'default' => true )" in registration
assert "array_key_exists( 'prepare_execution', $input ) && false === $input['prepare_execution']" in abilities

provider = (includes / 'class-mad4b-scp-context-provider-gateway.php').read_text()
assert 'MAD4B_SCP_Google_Drive_Context::scan_source_page( $source, $continuation )' in provider
admin = (includes / 'class-mad4b-scp-context-admin-ui.php').read_text()
handler = admin.split('public static function handle_scan_source()',1)[1].split('public static function handle_remove_source()',1)[0]
assert handler.index('self::require_admin( self::ACTION_SCAN_SOURCE )') < handler.index('MAD4B_SCP_Drive_Scan_Admin::step')
assert 'source_scan_apply_admission' in handler
authority = (includes / 'class-mad4b-scp-context-authority.php').read_text()
assert "isset( $scan['expected_registry_revision'] ) && (int) $scan['expected_registry_revision'] !== self::registry_revision()" in authority


# Same-PR Production Readiness evidence for the newly cataloged passive Brand
# Core status ability. Source assertions are deliberately non-authorizing:
# no fake owner approval, signed Host receipt, credential or release verdict.
brand = (includes / 'class-mad4b-scp-brand-core-remote-recovery.php').read_text()
assert "const STATUS_ABILITY = 'mad4b/brand-core-remote-recovery-status';" in brand
assert "self::STATUS_ABILITY => array(" in brand
status_registration = brand.split("self::STATUS_ABILITY => array(", 1)[1].split("self::ALTERNATIVES_ABILITY => array(", 1)[0]
assert "'callback' => 'status'" in status_registration
assert "'required' => array()" in status_registration
assert "'category' => 'mad4b-read'" in brand
assert "'permission_callback' => array( __CLASS__, 'can_read' )" in brand
assert "'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true )" in brand
status_function = brand.split("public static function status( $input = array() )", 1)[1].split("public static function prepare(", 1)[0]
assert "if ( ! self::can_read() )" in status_function
assert "'candidate_sha'" in status_function
assert "'include_host_challenge'" in status_function
assert "production_authorized" in status_function
assert not any(x in status_function for x in ("wp_update_post(", "update_option(", "file_put_contents(", "$wpdb->query("))
print("BRAND_CORE_REMOTE_RECOVERY_STATUS_IMPACT_CONTRACT_PASS: CI-only, no release authority")
