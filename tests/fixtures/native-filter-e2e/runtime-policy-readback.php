<?php
/** Diagnostic observation of existing owners in the disposable native fixture. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require ABSPATH.'observer/architecture_runtime_policy.php';
if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
require ABSPATH.'wp-content/plugins/mad4b-platform/modules/presentation/098-service-visibility-elementor.php';
require ABSPATH.'wp-content/plugins/mad4b-commerce/modules/presentation/company-top-cities-eligibility.php';
MAD4B_SCP_Native_Presentation_Adapters::observe_queries();
$o=new MAD4B_Architecture_Runtime_Policy(ABSPATH);
$o->attach();
try {
    $m=\Jet_Engine\Query_Builder\Manager::instance();
    foreach(['service-ids.json'=>1,'term-policy-ids.json'=>2] as $manifest=>$expected){
        $seed=json_decode(file_get_contents(ABSPATH.$manifest),true);
        $q=$m->get_query_by_id($seed['query']);
        if(!is_object($q))throw new RuntimeException('missing query');
        $items=$q->get_items();
        if(!is_array($items)||count($items)!==$expected)throw new RuntimeException('fixture membership mismatch');
    }
}finally{$o->detach();}
$r=$o->report();
foreach(['service_post_type_scope.v1','service_channel_visibility.v1','home_destination_include.v1'] as $id)
    if(!in_array($id,array_column($r['events'],'policy_id'),true))throw new RuntimeException('missing policy '.$id);
if($r['unresolved']||$r['truncated'])throw new RuntimeException('unresolved observation');
echo wp_json_encode($r).PHP_EOL;
