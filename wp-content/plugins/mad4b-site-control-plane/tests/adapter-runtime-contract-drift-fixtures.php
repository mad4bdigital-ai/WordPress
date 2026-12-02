<?php
/** Isolated negative fixtures for the exact runtime self-test comparison helper. */
if ( PHP_SAPI !== 'cli' ) exit( 2 );
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-adapter-ability-contract-check.php';
class MAD4B_Test_Ability {
    private $meta;
    private $category;
    public function __construct( $meta, $category = 'mad4b-fixture' ) { $this->meta = $meta; $this->category = $category; }
    public function get_category() { return $this->category; }
    public function get_meta() { return $this->meta; }
}
class MAD4B_Test_Adapter {
    public function id() { return 'fixture'; }
    public function ability_names() { return array( 'read' => array( 'fixture/status' ), 'content' => array( 'fixture/write' ) ); }
    public function reversible_contracts() { return array( 'fixture/write' => 'mad4b.rollback.fixture.v1' ); }
}
$adapter = new MAD4B_Test_Adapter();
$baseline = array(
    'fixture/status' => new MAD4B_Test_Ability( array( 'mcp' => array( 'surface' => 'read' ) ) ),
    'fixture/write' => new MAD4B_Test_Ability( array( 'mcp' => array( 'surface' => 'content', 'mad4b_reversible_contract' => 'mad4b.rollback.fixture.v1' ) ) ),
);
$check = static function ( $abilities, $expected ) use ( $adapter ) {
    $drift = MAD4B_SCP_Adapter_Ability_Contract_Check::compare( array( $adapter ), $abilities );
    $actual = array_column( $drift, 'reason' );
    sort( $actual ); sort( $expected );
    if ( $actual !== $expected ) throw new RuntimeException( 'Unexpected drift: ' . json_encode( $drift ) );
};
$check( $baseline, array() );
$extra = $baseline;
$extra['fixture/hidden'] = new MAD4B_Test_Ability( array( 'mcp' => array( 'surface' => 'read' ) ) );
$check( $extra, array( 'unlisted_registered_ability' ) );
$foreign = $baseline;
$foreign['other/ability'] = new MAD4B_Test_Ability( array(), 'other-provider' );
$check( $foreign, array() );
$surface = $baseline;
$surface['fixture/status'] = new MAD4B_Test_Ability( array( 'mcp' => array( 'surface' => 'admin' ) ) );
$check( $surface, array( 'surface_mismatch' ) );
$rollback = $baseline;
$rollback['fixture/write'] = new MAD4B_Test_Ability( array( 'mcp' => array( 'surface' => 'content', 'mad4b_reversible_contract' => 'mad4b.rollback.other.v1' ) ) );
$check( $rollback, array( 'rollback_metadata_mismatch' ) );
$both = $baseline;
$both['fixture/write'] = new MAD4B_Test_Ability( array( 'mcp' => array( 'surface' => 'admin' ) ) );
$check( $both, array( 'surface_mismatch', 'rollback_metadata_mismatch' ) );
$missing = $baseline;
unset( $missing['fixture/status'] );
$check( $missing, array( 'missing_registration' ) );
$duplicate_adapter = new class extends MAD4B_Test_Adapter {
    public function ability_names() { return array( 'read' => array( 'fixture/status', 'fixture/status' ), 'content' => array( 'fixture/write' ) ); }
};
$duplicate = MAD4B_SCP_Adapter_Ability_Contract_Check::compare( array( $duplicate_adapter ), $baseline );
if ( array_column( $duplicate, 'reason' ) !== array( 'duplicate_inventory_name' ) ) throw new RuntimeException( 'Duplicate inventory not detected' );
$orphan_adapter = new class extends MAD4B_Test_Adapter {
    public function reversible_contracts() { return parent::reversible_contracts() + array( 'fixture/ghost' => 'mad4b.rollback.ghost.v1' ); }
};
$orphan = MAD4B_SCP_Adapter_Ability_Contract_Check::compare( array( $orphan_adapter ), $baseline );
if ( array_column( $orphan, 'reason' ) !== array( 'orphan_rollback_contract' ) ) throw new RuntimeException( 'Orphan rollback not detected' );
// The skill read-only MCP endpoint must declare the same non-public surface
// used by adapter contract introspection; avoid silent metadata drift.
$skill_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-mad4b-scp-skill-abilities.php' );
if ( false === $skill_source || false === strpos( $skill_source, "'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' )" ) ) {
    throw new RuntimeException( 'Skill tool lost explicit private read-only surface' );
}
echo "PASS adapter runtime surface and rollback drift negative fixtures\n";
