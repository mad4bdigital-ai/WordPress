<?php
if ( PHP_SAPI !== 'cli' ) exit( 2 );
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-staging-write-grant-reconciliation-plan.php';
function check( $ok, $why ) { if ( ! $ok ) throw new RuntimeException( $why ); }
$c = MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::class;
$count = 0;
foreach ( array( 'local', 'development', 'staging', 'production' ) as $env ) {
    $agent = array( 'id'=>7, 'slug'=>'chatgpt-governed-write', 'status'=>'enabled', 'environment'=>$env, 'wp_user_id'=>19 );
    check( array() === $c::agent_binding_blockers( $agent, $env, 19, true ), 'Valid binding' ); $count++;
    check( array('canonical_agent_missing') === $c::agent_binding_blockers( null, $env, 19, true ), 'Missing agent' ); $count++;
    foreach ( array('id'=>0, 'slug'=>'other', 'status'=>'disabled', 'environment'=>'foreign', 'wp_user_id'=>21) as $key=>$value ) {
        $expected = array('id'=>'canonical_agent_invalid', 'slug'=>'canonical_agent_invalid', 'status'=>'agent_not_enabled', 'environment'=>'agent_environment_mismatch', 'wp_user_id'=>'agent_user_mismatch');
        check( array($expected[$key]) === $c::agent_binding_blockers( array_replace($agent,array($key=>$value)), $env, 19, true ), $key ); $count++;
    }
    check( array('authenticated_user_not_enrolled') === $c::agent_binding_blockers($agent,$env,19,false), 'Not enrolled' ); $count++;
}
echo "Write grant agent binding diagnostics: PASS ($count cases)\n";
