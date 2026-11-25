<?php
/** Effect-free native fixture for conservative registered source coverage. */
define( 'ABSPATH', __DIR__ );
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function sanitize_key( $v ) { return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v)); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class MAD4B_SCP_Policy {
    public static function can_read() { return ! empty( $GLOBALS['fixture_can_read'] ); }
}
class MAD4B_SCP_ChatGPT_Tool_Projection {
    public static function all_site_ability_names() { return array( 'fixture/a', 'fixture/b' ); }
}
function wp_has_ability( $name ) {
    if ( ! empty( $GLOBALS['registration_faults'] ) ) {
        if ( 'fixture/a' === $name ) throw new RuntimeException( 'temporary' );
        if ( 'fixture/fault' === $name ) return new WP_Error( 'fixture_error' );
    }
    return 'fixture/new' !== $name;
}
class MAD4B_SCP_Provider_Compatibility_Certification {
    public static function runtime_candidate_graph() {
        ++$GLOBALS['adapter_scans'];
        $rows = array( array('ability'=>'fixture/a','policy_state'=>'REVIEWED_POLICY_OVERLAY'),
            array('ability'=>'fixture/new','policy_state'=>'UNCLASSIFIED_FAIL_CLOSED') );
        if ( ! empty( $GLOBALS['registration_faults'] ) ) {
            $rows[] = array('ability'=>'fixture/fault','policy_state'=>'REVIEWED_POLICY_OVERLAY');
            $rows[] = array('ability'=>'fixture/b','policy_state'=>'REVIEWED_POLICY_OVERLAY');
        }
        return array('candidate_count'=>count($rows),'candidates'=>$rows);
    }
}
class MAD4B_SCP_Capability_Descriptor_Registry {
    public static function binding( $name, $consumer ) {
        ++$GLOBALS['binding_reads'];
        if ( 'fixture/fault' === $name ) throw new RuntimeException('temporary');
        return array('ability_name'=>$name, 'consumer'=>$consumer,
            'descriptor_sha256'=>str_repeat('a',64), 'input_schema_sha256'=>str_repeat('b',64),
            'classification_sha256'=>str_repeat('c',64),
            'authorizing'=>false, 'authority_snapshot_is_grant'=>false, 'authority_revalidation_required'=>true);
    }
}
class MAD4B_SCP_Operation_Registry {
    public static function status() { ++$GLOBALS['operation_scans']; return array( 'ready' => false, 'state' => 'registered_ability_gap', 'count' => 3, 'missing_registered_abilities' => array('fixture/missing'), 'optional_unavailable_operations'=>array('fixture.optional') ); }
}
class MAD4B_SCP_Skill_Registry {
    const MAX_SCAN_SKILLS = 500;
    public static function status() { ++$GLOBALS['skill_scans']; return array( 'skill_count' => (int) ( $GLOBALS['fixture_skill_count'] ?? 500 ) ); }
}
class MAD4B_SCP_Remote_Operation_Parity {
    public static function status() {
        ++$GLOBALS['remote_scans']; return array( 'ready' => false, 'operation_count' => 12, 'rejected_registration_count' => 4 );
    }
}
require __DIR__ . '/../includes/class-mad4b-scp-capability-source-inventory.php';
$assert = static function ( $v, $message ) { if ( ! $v ) throw new RuntimeException( $message ); };
$GLOBALS['fixture_can_read'] = true;
$GLOBALS['operation_scans'] = $GLOBALS['skill_scans'] = $GLOBALS['remote_scans'] = $GLOBALS['adapter_scans'] = 0;
$x = MAD4B_SCP_Capability_Source_Inventory::inspect();
$assert( ! is_wp_error( $x ) && 'summary' === $x['mode'] && 6 === $x['source_count'], 'Summary source registry incomplete' );
$assert( 0 === $GLOBALS['operation_scans'] && 0 === $GLOBALS['skill_scans'] && 0 === $GLOBALS['remote_scans'] && 0 === $GLOBALS['adapter_scans'], 'Summary triggered costly provider census' );
$assert( $x['sources'][0]['coverage_state'] === 'NOT_INSPECTED', 'Summary claimed unverified coverage' );
$rows = array();
foreach ( array( 'wordpress_abilities', 'operation_registry', 'managed_skills', 'remote_operation_parity', 'runtime_adapter_declarations', 'host_authorized_external_federation' ) as $name ) {
    $detail = MAD4B_SCP_Capability_Source_Inventory::inspect( array( 'source_id' => $name ) );
    $assert( ! is_wp_error( $detail ) && 1 === $detail['source_count'], 'Detail must inspect exactly one source' );
    $rows[] = $detail['sources'][0];
}
$assert( 1 === $GLOBALS['operation_scans'] && 1 === $GLOBALS['skill_scans'] && 1 === $GLOBALS['remote_scans'], 'Selected providers scanned more than once' );
$x['sources'] = $rows;
$assert( ! is_wp_error( $x ) && $x['source_count'] === 6 && count( $x['sources'] ) === 6, 'Missing a registered source family' );
$lookup = array();
foreach ( $x['sources'] as $row ) $lookup[$row['source_id']] = $row;
$assert( $lookup['wordpress_abilities']['observed_count'] === 2, 'WordPress source count was omitted' );
$assert( $lookup['operation_registry']['coverage_state'] === 'PARTIAL_OR_UNAVAILABLE', 'Operation registry gaps were hidden' );
$assert( $lookup['operation_registry']['missing_registered_abilities'] === array('fixture/missing')
    && $lookup['operation_registry']['optional_unavailable_operations'] === array('fixture.optional'), 'Gap detail was omitted' );
$assert( $lookup['runtime_adapter_declarations']['coverage_state'] === 'PARTIAL_OR_UNCLASSIFIED'
    && $lookup['runtime_adapter_declarations']['unregistered_abilities'] === array('fixture/new')
    && $lookup['runtime_adapter_declarations']['unclassified_abilities'] === array('fixture/new')
    && 1 === $GLOBALS['adapter_scans'], 'New runtime capability gap must be observable without activation' );
$assert( $lookup['managed_skills']['coverage_state'] === 'INVENTORIED_NOT_CERTIFIED'
    && 500 === $lookup['managed_skills']['observed_count'],
    'Full Skills census must not claim certification or fabricate a truncation ceiling' );
// A larger current registry is counted without inventing a static capability
// boundary. Authorization and certification remain separate.
$GLOBALS['fixture_skill_count'] = 700;
$large_skills = MAD4B_SCP_Capability_Source_Inventory::inspect( array( 'source_id' => 'managed_skills' ) );
$assert( 700 === ( $large_skills['sources'][0]['observed_count'] ?? -1 )
    && 'INVENTORIED_NOT_CERTIFIED' === ( $large_skills['sources'][0]['coverage_state'] ?? '' )
    && empty( $large_skills['complete_federation_proven'] )
    && empty( $large_skills['mutation_performed'] ),
    'Large Skills registry must remain inventoried without becoming execution authority' );
$assert( $lookup['remote_operation_parity']['coverage_state'] === 'PARTIAL_OR_REJECTED', 'Rejected operation registration was hidden' );
$assert( $lookup['host_authorized_external_federation']['coverage_state'] === 'EXTERNAL_ATTESTATION_REQUIRED', 'Unconnected external federation was invented' );
$assert( !$x['complete_federation_proven'] && !$x['mutation_performed'], 'Source inventory claimed authorization' );
$assert( is_wp_error( MAD4B_SCP_Capability_Source_Inventory::inspect( array( 'source_id' => 'unknown' ) ) ), 'Unknown source was silently accepted' );
$GLOBALS['binding_reads'] = 0;
$scans_before = $GLOBALS['adapter_scans'];
$selected = MAD4B_SCP_Capability_Source_Inventory::inspect( array(
    'source_id'=>'runtime_adapter_declarations', 'ability_names'=>array('fixture/new','fixture/a','fixture/fault','fixture/a') ) );
$assert( 'selected_reinspection' === $selected['mode'] && 3 === $selected['sources'][0]['observed_count']
    && 1 === $selected['sources'][0]['structural_binding_count'] && 2 === $GLOBALS['binding_reads']
    && $scans_before === $GLOBALS['adapter_scans'], 'Selective reinspection must isolate faults and avoid full graph scan' );
$assert( 'PARTIAL_OR_UNCLASSIFIED' === $selected['sources'][0]['coverage_state']
    && false === $selected['complete_federation_proven'] && false === $selected['mutation_performed'], 'Partial reinspection misreported' );
$rows = array_column( $selected['sources'][0]['capabilities'], 'state', 'ability_name' );
$assert( $rows === array('fixture/a'=>'STRUCTURAL_BINDING_OBSERVED','fixture/fault'=>'DESCRIPTOR_UNAVAILABLE','fixture/new'=>'REGISTRATION_MISSING'), 'Exact reasons lost' );
$assert( is_wp_error( MAD4B_SCP_Capability_Source_Inventory::inspect( array('source_id'=>'runtime_adapter_declarations','ability_names'=>array_fill(0,17,'fixture/a')) ) ), 'Oversized reinspection accepted' );
$assert( is_wp_error( MAD4B_SCP_Capability_Source_Inventory::inspect( array('source_id'=>'runtime_adapter_declarations','ability_names'=>array('../bad')) ) ), 'Invalid identity accepted' );
echo "PASS selected structural reinspection; no full graph rescan; fault containment; missing registration\n";
$GLOBALS['registration_faults'] = true;
$degraded = MAD4B_SCP_Capability_Source_Inventory::inspect( array('source_id'=>'runtime_adapter_declarations') );
$assert( 'PARTIAL_OR_UNCLASSIFIED' === $degraded['sources'][0]['coverage_state']
    && 4 === $degraded['sources'][0]['observed_count']
    && array('fixture/a','fixture/fault') === $degraded['sources'][0]['registration_unknown_abilities']
    && array('fixture/new') === $degraded['sources'][0]['unregistered_abilities'],
    'Registry errors were confused with missing registration or lost neighboring capabilities' );
$selected_fault = MAD4B_SCP_Capability_Source_Inventory::inspect( array('source_id'=>'runtime_adapter_declarations','ability_names'=>array('fixture/fault')) );
$assert( 'REGISTRY_UNAVAILABLE' === $selected_fault['sources'][0]['capabilities'][0]['state'], 'Registry error was treated as missing registration' );
$GLOBALS['registration_faults'] = false;
$recovered = MAD4B_SCP_Capability_Source_Inventory::inspect( array('source_id'=>'runtime_adapter_declarations') );
$assert( 0 === $recovered['sources'][0]['registration_unknown_count'], 'Recovered registry remained unknown' );
echo "PASS per-ability registry fault isolation and recovery\n";
$GLOBALS['fixture_can_read'] = false;
$assert( is_wp_error( MAD4B_SCP_Capability_Source_Inventory::inspect() ), 'Unauthenticated source census succeeded' );
echo "PASS unified source inventory: lazy summary, per-source details, partial/rejected/unknown coverage and policy gate\\n";
