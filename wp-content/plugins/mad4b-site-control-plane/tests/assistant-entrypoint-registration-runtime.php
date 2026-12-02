<?php
/** Hermetic integration of the real main bootstrap contract and both GA/GB hooks.
 * This is not a substitute for disposable WordPress/MCP certification.
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['assistant_hooks'] = array();
$GLOBALS['assistant_abilities'] = array();
$GLOBALS['assistant_register_calls'] = 0;
$GLOBALS['assistant_action_runs'] = array();
function add_action( $hook, $callback, $priority = 10 ) {
    $GLOBALS['assistant_hooks'][ $hook ][] = array( 'callback' => $callback, 'priority' => $priority );
    return true;
}
function has_action( $hook, $callback ) {
    foreach ( $GLOBALS['assistant_hooks'][ $hook ] ?? array() as $row ) {
        if ( $row['callback'] === $callback ) return $row['priority'];
    }
    return false;
}
function did_action( $name ) { return $GLOBALS['assistant_action_runs'][ $name ] ?? 0; }
function wp_register_ability( $name, $args ) {
    ++$GLOBALS['assistant_register_calls'];
    $GLOBALS['assistant_abilities'][ $name ] = $args;
    return true;
}
function wp_has_ability( $name ) { return isset( $GLOBALS['assistant_abilities'][ $name ] ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class WP_Error {
    private $code;
    public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
class MAD4B_SCP_Adapter_Base {}
class AssistantEntryRegistry {
    public $registered = array();
    public function get( $name ) { return $this->registered[ $name ] ?? null; }
    public function register( $adapter ) {
        if ( ! $adapter instanceof MAD4B_SCP_Adapter_Base ) return false;
        $this->registered[ $adapter->id() ] = $adapter;
        return true;
    }
}
class MAD4B_SCP_Adapter_Registry {
    public static $current;
    public static function instance() { return self::$current; }
}
function assistant_check( $value, $message ) {
    if ( ! $value ) { fwrite( STDERR, 'FAIL ' . $message . PHP_EOL ); exit( 1 ); }
}
function assistant_action( $name, $argument = null ) {
    $GLOBALS['assistant_action_runs'][ $name ] = ( $GLOBALS['assistant_action_runs'][ $name ] ?? 0 ) + 1;
    $hooks = isset( $GLOBALS['assistant_hooks'][ $name ] ) ? $GLOBALS['assistant_hooks'][ $name ] : array();
    usort( $hooks, static function ( $left, $right ) { return $left['priority'] <=> $right['priority']; } );
    foreach ( $hooks as $row ) {
        if ( 'mad4b_scp_register_adapters' === $name ) call_user_func( $row['callback'], $argument );
        else call_user_func( $row['callback'] );
    }
}
$plugin = dirname( __DIR__ );
$main = file_get_contents( $plugin . '/mad4b-site-control-plane.php' );
$agent = file_get_contents( $plugin . '/includes/class-mad4b-scp-agent-registry.php' );
assistant_check( is_string( $main ) && is_string( $agent ), 'bootstrap sources readable' );
foreach ( array( 'class-mad4b-scp-assistant-planning.php', 'class-mad4b-scp-assistant-bootstrap-diagnostic.php',
                 'class-mad4b-scp-assistant-convergence.php', 'class-mad4b-scp-assistant-task-contract.php',
                 'MAD4B_SCP_Assistant_Planning::boot();', 'MAD4B_SCP_Assistant_Bootstrap_Diagnostic::boot();',
                 'MAD4B_SCP_Assistant_Convergence::boot();' ) as $needle ) {
    assistant_check( false !== strpos( $main, $needle ), 'entrypoint loads and boots: ' . $needle );
}
assistant_check( false === strpos( $agent, 'MAD4B_SCP_Assistant_Planning::boot();' ) &&
    false === strpos( $agent, 'MAD4B_SCP_Assistant_Bootstrap_Diagnostic::boot();' ),
    'agent registry cannot register read tools by implicit side effect' );
require_once $plugin . '/includes/class-mad4b-scp-assistant-planning.php';
require_once $plugin . '/includes/class-mad4b-scp-assistant-bootstrap-diagnostic.php';
require_once $plugin . '/includes/class-mad4b-scp-assistant-convergence.php';
require_once $plugin . '/includes/class-mad4b-scp-assistant-task-contract.php';
assistant_check( array() === $GLOBALS['assistant_hooks'], 'loading assistant definitions cannot bind hooks implicitly' );
MAD4B_SCP_Assistant_Planning::boot();
MAD4B_SCP_Assistant_Bootstrap_Diagnostic::boot();
MAD4B_SCP_Assistant_Convergence::boot();
MAD4B_SCP_Assistant_Planning::boot();
MAD4B_SCP_Assistant_Bootstrap_Diagnostic::boot();
MAD4B_SCP_Assistant_Convergence::boot();
assistant_check( 3 === count( $GLOBALS['assistant_hooks']['wp_abilities_api_init'] ), 'three native WordPress Abilities callbacks bound' );
assistant_check( 3 === count( $GLOBALS['assistant_hooks']['mad4b_scp_register_adapters'] ), 'three governed adapters callbacks bound' );
$registry = new AssistantEntryRegistry();
MAD4B_SCP_Adapter_Registry::$current = $registry;
assistant_action( 'mad4b_scp_register_adapters', $registry );
assistant_check( isset( $registry->registered['assistant-planning'], $registry->registered['assistant-bootstrap'], $registry->registered['assistant-convergence'] ), 'all read adapters registered' );
assistant_action( 'wp_abilities_api_init' );
assistant_check( 3 === $GLOBALS['assistant_register_calls'], 'three read abilities registered exactly once' );
foreach ( array( 'mad4b/assistant-plan', 'mad4b/assistant-bootstrap-diagnostic', 'mad4b/assistant-convergence-preview' ) as $name ) {
    assistant_check( isset( $GLOBALS['assistant_abilities'][ $name ] ), 'native ability registered: ' . $name );
    $ability = $GLOBALS['assistant_abilities'][ $name ];
    assistant_check( true === $ability['meta']['annotations']['readonly'] &&
        false === $ability['meta']['annotations']['destructive'] &&
        false === $ability['meta']['public'] &&
        false === $ability['meta']['mcp']['public'] &&
        'read' === $ability['meta']['mcp']['surface'] &&
        $ability['permission_callback'] === array( 'MAD4B_SCP_Policy', 'can_read' ),
        'read-only, private, governed identity: ' . $name );
    assistant_check( wp_has_ability( $name ), 'catalog lookup: ' . $name );
}
foreach ( $registry->registered as $adapter ) {
    $names = $adapter->ability_names();
    assistant_check( array() === $names['content'] && array() === $names['admin'] &&
        1 === count( $names['read'] ), 'no executable abilities in assistant adapter' );
    $adapter->register_abilities();
}
assistant_check( 3 === $GLOBALS['assistant_register_calls'], 'adapter lifecycle does not duplicate WordPress Ability definitions' );
// Runtime identity is verified by a read-only fixture, not an external grant.
// All three assistants must remain locally registered for preview eligibility.
class MAD4B_SCP_Site_Profile {
    public static $configured = true;
    public static function configured() { return self::$configured; }
    public static function origin_enrolled() { return true; }
    public static function site_urls_match_enrollment() { return true; }
    public static function current_environment() { return 'staging'; }
}
class MAD4B_SCP_Adaptive_Operations_Context {
    public static function current() { return array( 'contract' => 'mad4b.adaptive-operations-context.v1' ); }
}
$witness = MAD4B_SCP_Assistant_Bootstrap_Diagnostic::status();
assistant_check( $witness['exact_runtime_evidence_ready'] && $witness['preview_eligible'],
    'native read catalog and verified runtime identity permit preview only' );
assistant_check( ! empty( $witness['assistant_read_registration']['read_catalog_local_ready'] )
    && ! $witness['assistant_read_registration']['external_mcp_catalog_verified']
    && ! $witness['ready_for_mutation'], 'local dual-registration evidence never certifies external MCP or execution' );
MAD4B_SCP_Site_Profile::$configured = false;
$standalone = MAD4B_SCP_Assistant_Bootstrap_Diagnostic::status();
assistant_check( 'ready' === $standalone['diagnostic_scopes']['local_registration']['state']
    && false === $standalone['diagnostic_scopes']['local_registration']['requires_enrolled_profile']
    && array() === $standalone['diagnostic_scopes']['local_registration']['blockers'],
    'local registration witness remains healthy without enrolled profile' );
assistant_check( 'not_configured' === $standalone['diagnostic_scopes']['enrolled_site_preview']['state']
    && in_array( 'site_profile_unconfigured', $standalone['diagnostic_scopes']['enrolled_site_preview']['blockers'], true )
    && !$standalone['preview_eligible'] && !$standalone['authorizing'],
    'missing enrolled-site evidence is isolated and does not confer preview authority' );
MAD4B_SCP_Site_Profile::$configured = true;
unset( $registry->registered['assistant-bootstrap'] );
$missing = MAD4B_SCP_Assistant_Bootstrap_Diagnostic::status();
assistant_check( ! $missing['assistant_read_registration']['read_catalog_local_ready']
    && ! $missing['preview_eligible']
    && in_array( 'assistant_runtime_registration_unverified', $missing['blockers'], true ),
    'lost adapter blocks preview despite a valid runtime binding' );
$registry->registered['assistant-bootstrap'] = new class extends MAD4B_SCP_Adapter_Base {
    public function id() { return 'assistant-bootstrap'; }
    public function ability_names() { return array( 'read' => array( 'mad4b/assistant-bootstrap-diagnostic' ),
        'content' => array(), 'admin' => array( 'mad4b/unexpected-writer' ) ); }
};
$widened = MAD4B_SCP_Assistant_Bootstrap_Diagnostic::status();
assistant_check( ! $widened['preview_eligible']
    && ! $widened['assistant_read_registration']['bootstrap_adapter_visible'],
    'writable injected bootstrap adapter cannot qualify as a READ-only witness' );
// An adapter with the wrong ID cannot impersonate the expected registry slot.
$registry->registered['assistant-bootstrap'] = new class extends MAD4B_SCP_Adapter_Base {
    public function id() { return 'foreign-bootstrap'; }
    public function ability_names() { return array( 'read' => array( 'mad4b/assistant-bootstrap-diagnostic' ),
        'content' => array(), 'admin' => array() ); }
};
$foreign = MAD4B_SCP_Assistant_Bootstrap_Diagnostic::status();
assistant_check( ! $foreign['preview_eligible'],
    'foreign adapter ID cannot impersonate assistant-bootstrap' );
$registry->registered['assistant-bootstrap'] = new class extends MAD4B_SCP_Adapter_Base {
    public function id() { return 'assistant-bootstrap'; }
    public function ability_names() { return array( 'read' => array( 'mad4b/assistant-bootstrap-diagnostic' ),
        'content' => array(), 'admin' => array() ); }
};
unset( $registry->registered['assistant-convergence'] );
$missingConvergence = MAD4B_SCP_Assistant_Bootstrap_Diagnostic::status();
assistant_check( ! $missingConvergence['preview_eligible']
    && ! $missingConvergence['assistant_read_registration']['convergence_adapter_visible'],
    'convergence must be present before all-assistant preview is eligible' );
echo 'ASSISTANT_ENTRYPOINT_REGISTRATION: PASS' . PHP_EOL;
