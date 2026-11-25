<?php

define( 'ABSPATH', __DIR__ . '/' );
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); } }
$GLOBALS['mad4b_acceptance_test_providers'] = array();
if ( ! function_exists( 'apply_filters' ) ) { function apply_filters( $hook, $value ) { return 'mad4b_live_acceptance_providers' === $hook ? $GLOBALS['mad4b_acceptance_test_providers'] : $value; } }

require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-acceptance-provider-registry.php';
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-acceptance-planner.php';
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-acceptance-verdict-reducer.php';
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-acceptance-runner.php';

function expect_true( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); } }

$core_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-mad4b-scp-acceptance-core.php' );
expect_true( false !== strpos( $core_source, "self::add_read_ability( 'mad4b/acceptance-capabilities', 'Get Acceptance Capabilities', array( __CLASS__, 'capabilities' ), array() );" ), 'no-input capabilities ability must not declare an object input schema' );
expect_true( false !== strpos( $core_source, "'maxProperties' => 8" ), 'selector transport envelope must bound property count' );
expect_true( false !== strpos( $core_source, "'provider_discovery_state' => empty( \$providers ) ? 'no_registered_providers'" ), 'No acceptance providers must be an explicit blocked discovery state' );
expect_true( false !== strpos( $core_source, "'acceptance_execution_available' => ! empty( \$providers )" ), 'Empty acceptance registry must deny execution readiness' );
expect_true( false !== strpos( $core_source, "'provider_operationally_certified' => false" ), 'Provider discovery must not imply live operational certification' );
expect_true( false !== strpos( $core_source, "'acceptance_provider_registry_empty'" ), 'Provider inventory must expose the exact missing-provider blocker' );

expect_true( false !== strpos( $core_source, "'additionalProperties' => array( 'type' => 'string', 'maxLength' => 256 )" ), 'unsupported selector fields must be bounded strings so Planner can return structured fail-closed evidence' );

function safe_descriptor( $id = 'fake' ) {
	return array(
		'contract' => 'fake.acceptance.v1', 'provider_id' => $id, 'read_only' => true, 'authorizing' => false,
		'profile_mutation' => false, 'transport_owned_by_provider' => false,
		'arbitrary_url_input' => false, 'arbitrary_query_input' => false, 'arbitrary_taxonomy_input' => false, 'arbitrary_http_input' => false,
		'suites' => array( 'semantic' ),
		'effects' => array( 'business_state_mutation' => false, 'authority_mutation' => false, 'seo_mutation' => false, 'profile_mutation' => false, 'observational_persistence' => false ),
	);
}
function safe_provider( $id = 'fake' ) {
	return array(
		'provider_id' => $id, 'contract' => 'fake.acceptance.v1', 'read_only' => true, 'authorizing' => false, 'profile_mutation' => false, 'transport_owned_by_provider' => false,
		'descriptor_callback' => function () use ( $id ) { return safe_descriptor( $id ); },
		'capabilities_callback' => function () use ( $id ) { return array( 'provider_id' => $id, 'authorizing' => false, 'capabilities' => array( 'semantic.parity' ) ); },
		'plan_callback' => function ( array $request ) use ( $id ) {
			$digest = hash( 'sha256', $id . '|' . $request['profile_id'] . '|semantic' );
			return array( 'contract' => 'fake.plan.v1', 'provider_id' => $id, 'profile_id' => $request['profile_id'], 'suite' => 'semantic', 'state' => 'ready', 'plan_digest' => $digest, 'authorizing' => false, 'read_only' => true, 'blocking_reasons' => array() );
		},
		'run_callback' => function ( array $request ) use ( $id ) {
			$digest = hash( 'sha256', $id . '|' . $request['profile_id'] . '|semantic' );
			return array(
				'contract' => 'fake.acceptance.v1', 'provider_id' => $id, 'profile_id' => $request['profile_id'], 'suite' => 'semantic', 'plan_digest' => $digest,
				'verification' => array( 'semantic_parity_verified' => true, 'browser_runtime_parity_verified' => false, 'verified_through' => 'live_server_semantic' ),
				'tests' => array( 'semantic_parity' => 'PASS' ), 'blocking_reasons' => array(), 'incomplete_evidence' => array( 'browser_runtime_not_observed' ), 'defect_reasons' => array(),
				'classification' => 'NO_DEFECT', 'verdict' => 'PASS',
				'authority' => array( 'authorizing' => false, 'persistent_mutation' => false, 'profile_mutation' => false, 'seo_publication' => false, 'production_activation' => false ),
				'effects' => array( 'business_state_mutation' => false, 'authority_mutation' => false, 'seo_mutation' => false, 'profile_mutation' => false, 'observational_persistence' => false ),
			);
		},
	);
}

$GLOBALS['mad4b_acceptance_test_providers'] = array( 'fake' => safe_provider() );
$registry = new MAD4B_SCP_Acceptance_Provider_Registry();
$planner = new MAD4B_SCP_Acceptance_Planner( $registry );
$reducer = new MAD4B_SCP_Acceptance_Verdict_Reducer();
$runner = new MAD4B_SCP_Acceptance_Runner( $registry, $planner, $reducer );

$all = $registry->all();
expect_true( 1 === count( $all ) && isset( $all['fake'] ), 'valid provider is discovered' );
$plan = $planner->plan( array( 'profile_id' => 'tours', 'suite' => 'semantic' ) );
expect_true( 'ready' === $plan['state'] && 'fake' === $plan['provider_id'], 'single provider resolves deterministically' );
expect_true( 64 === strlen( $plan['plan_digest'] ), 'provider plan digest is preserved' );

$bad = $planner->plan( array( 'profile_id' => 'tours', 'url' => 'https://example.invalid' ) );
expect_true( 'blocked' === $bad['state'] && in_array( 'unsupported_request_fields', $bad['blocking_reasons'], true ), 'arbitrary request fields fail closed before provider execution' );
$bad_provider = $planner->plan( array( 'provider_id' => '../../fake', 'profile_id' => 'tours' ) );
expect_true( 'blocked' === $bad_provider['state'] && in_array( 'provider_id_invalid', $bad_provider['blocking_reasons'], true ), 'malformed explicit provider id cannot fall through to implicit selection' );

$run = $runner->run( array( 'provider_id' => 'fake', 'profile_id' => 'tours' ) );
expect_true( 'PASS' === $run['result']['verdict'], 'semantic PASS is preserved' );
expect_true( true === $run['result']['verification']['semantic_parity_verified'], 'semantic verification is explicit' );
expect_true( false === $run['result']['verification']['browser_runtime_parity_verified'], 'PHP never claims browser verification' );
expect_true( 'PASS' === $run['result']['overall_evidence_status'], 'semantic-only PASS is not blocked by unrelated browser evidence' );
expect_true( empty( $run['result']['incomplete_evidence'] ), 'irrelevant missing browser report is not a semantic blocker' );
$semantic_other = ( new MAD4B_SCP_Acceptance_Verdict_Reducer() )->reduce( array(
    'requested_suite' => 'semantic', 'verdict' => 'PASS',
    'verification' => array( 'semantic_parity_verified' => true ),
    'incomplete_evidence' => array( 'browser_runtime_not_observed', 'required_server_assertion_missing' ),
) );
expect_true( 'INCOMPLETE_EVIDENCE' === $semantic_other['overall_evidence_status'],
    'missing genuinely required semantic/server evidence still blocks' );
foreach (array(array(),array('semantic_parity_verified'=>false),array('semantic_parity_verified'=>'true')) as $verification) {
    $missing = (new MAD4B_SCP_Acceptance_Verdict_Reducer())->reduce(array('requested_suite'=>'semantic','verdict'=>'PASS','verification'=>$verification,'incomplete_evidence'=>array('browser_runtime_not_observed')));
    expect_true('PASS'===$missing['verdict']&&'INCOMPLETE_EVIDENCE'===$missing['overall_evidence_status']&&in_array('semantic_parity_not_verified',$missing['incomplete_evidence'],true)&&false===$missing['authorizing'],'reported PASS cannot replace measured semantic verification');
}

expect_true( false === $run['result']['browser_evidence_required_for_this_suite']
 && 'NOT_APPLICABLE' === $run['result']['verification']['browser_evidence_status'],
 'unrequested browser evidence is NOT_APPLICABLE rather than a global blocker' );

$unsafe = safe_provider( 'unsafe' );
$unsafe['run_callback'] = function ( array $request ) {
	$digest = hash( 'sha256', 'unsafe|' . $request['profile_id'] . '|semantic' );
	return array(
		'contract' => 'fake.acceptance.v1', 'provider_id' => 'unsafe', 'profile_id' => $request['profile_id'], 'plan_digest' => $digest,
		'verdict' => 'PASS', 'verification' => array( 'semantic_parity_verified' => true, 'browser_runtime_parity_verified' => false ),
		'authority' => array( 'authorizing' => false, 'persistent_mutation' => false, 'profile_mutation' => false, 'seo_publication' => false, 'production_activation' => false ),
		'effects' => array( 'business_state_mutation' => false, 'authority_mutation' => true, 'seo_mutation' => false, 'profile_mutation' => false, 'observational_persistence' => false ),
	);
};
$GLOBALS['mad4b_acceptance_test_providers'] = array( 'unsafe' => $unsafe );
$registry2 = new MAD4B_SCP_Acceptance_Provider_Registry();
$planner2 = new MAD4B_SCP_Acceptance_Planner( $registry2 );
$runner2 = new MAD4B_SCP_Acceptance_Runner( $registry2, $planner2, new MAD4B_SCP_Acceptance_Verdict_Reducer() );
$unsafe_run = $runner2->run( array( 'provider_id' => 'unsafe', 'profile_id' => 'tours' ) );
expect_true( 'BLOCKED' === $unsafe_run['result']['verdict'], 'unsafe provider runtime evidence fails closed' );

$malicious = safe_provider( 'malicious' );
$malicious['descriptor_callback'] = function () { $d = safe_descriptor( 'malicious' ); $d['arbitrary_url_input'] = true; return $d; };
$GLOBALS['mad4b_acceptance_test_providers'] = array( 'malicious' => $malicious );
expect_true( 0 === count( ( new MAD4B_SCP_Acceptance_Provider_Registry() )->all() ), 'provider descriptor enabling arbitrary input is rejected' );

$GLOBALS['mad4b_acceptance_test_providers'] = array( 'one' => safe_provider( 'one' ), 'two' => safe_provider( 'two' ) );
$multi = new MAD4B_SCP_Acceptance_Planner( new MAD4B_SCP_Acceptance_Provider_Registry() );
$multi_plan = $multi->plan( array( 'profile_id' => 'tours' ) );
expect_true( 'blocked' === $multi_plan['state'] && in_array( 'provider_id_required', $multi_plan['blocking_reasons'], true ), 'multiple providers require explicit provider selection' );

echo "MAD4B Acceptance Core contract smoke passed.\n";

$large=array();for($i=0;$i<75;$i++)$large['provider-'.$i]=safe_provider('provider-'.$i);
$GLOBALS['mad4b_acceptance_test_providers']=$large;
expect_true(count($registry->all())===75&&$registry->inventory()['provider_count']===75,'full live provider inventory');
$large['duplicate']=safe_provider('provider-74');$GLOBALS['mad4b_acceptance_test_providers']=$large;
expect_true($registry->resolve('provider-74')===null,'duplicate late provider not selected');
$duplicates=array_filter($registry->inventory()['providers'],static function($row){return in_array('provider_id_duplicate',$row['blocking_reasons'],true);});
expect_true(count($duplicates)===2,'both duplicate rows visible');

// The original runner observes only the callback's native query counter delta.
$wpdb=(object)['num_queries'=>20];$fixture=safe_provider('window');$original=$fixture['run_callback'];
$fixture['run_callback']=static function($request)use($original){$GLOBALS['wpdb']->num_queries+=7;return $original($request);};
$GLOBALS['mad4b_acceptance_test_providers']=['window'=>$fixture];
$window=$runner->run(['provider_id'=>'window','profile_id'=>'tours'])['callback_observation'];
expect_true($window['state']==='native_counter_delta_observed'&&$window['db_query_count']===7&&$window['db_write_count']===null&&!$window['effect_absence_proven'],'bounded callback count without effect inference');
$fixture['run_callback']=static function($request)use($original){$GLOBALS['wpdb']=(object)['num_queries'=>100];return $original($request);};
$GLOBALS['mad4b_acceptance_test_providers']=['window'=>$fixture];
$window=$runner->run(['provider_id'=>'window','profile_id'=>'tours'])['callback_observation'];
expect_true($window['state']==='counter_identity_or_continuity_lost'&&$window['db_query_count']===null,'counter replacement is not a valid delta');
$fixture['run_callback']=static function($request){$GLOBALS['wpdb']->num_queries+=2;throw new RuntimeException('fixture');};
$GLOBALS['mad4b_acceptance_test_providers']=['window'=>$fixture];
$failed=$runner->run(['provider_id'=>'window','profile_id'=>'tours']);
expect_true($failed['result']['verdict']==='BLOCKED'&&$failed['callback_observation']['db_query_count']===2,'failed callback retains measured count without accepting result');
unset($wpdb);$GLOBALS['mad4b_acceptance_test_providers']=['fake'=>safe_provider()];
$window=$runner->run(['provider_id'=>'fake','profile_id'=>'tours'])['callback_observation'];
expect_true($window['state']==='counter_unavailable'&&$window['db_query_count']===null&&!$window['authorizing'],'missing observer remains unknown');
echo "Acceptance callback window: PASS\n";

$wpdb=(object)['num_queries'=>10,'queries'=>[['SELECT prior_secret']]];
$fixture=safe_provider('window');$original=$fixture['run_callback'];
$fixture['run_callback']=static function($request)use($original){foreach(['SELECT sample_secret','UPDATE sample_table SET x=1','WITH example AS (SELECT 1) SELECT 1','/* comment */ SELECT 2'] as $sql){$GLOBALS['wpdb']->queries[]=[$sql];++$GLOBALS['wpdb']->num_queries;}return $original($request);};
$GLOBALS['mad4b_acceptance_test_providers']=['window'=>$fixture];
$window=$runner->run(['provider_id'=>'window','profile_id'=>'tours'])['callback_observation'];$log=$window['query_log_observation'];
expect_true($log['state']==='matching_logged_row_delta'&&$log['shape_counts']===['read_shaped'=>1,'write_shaped'=>1,'unknown'=>2]&&!$log['effect_absence_proven']&&$window['db_write_count']===null,'SQL shape is not observed write count');
expect_true(strpos(json_encode($window),'sample_secret')===false&&strpos(json_encode($window),'sample_table')===false,'raw SQL never returned');
$fixture['run_callback']=static function($request)use($original){++$GLOBALS['wpdb']->num_queries;return $original($request);};$GLOBALS['mad4b_acceptance_test_providers']=['window'=>$fixture];
$log=$runner->run(['provider_id'=>'window','profile_id'=>'tours'])['callback_observation']['query_log_observation'];expect_true($log['state']==='log_continuity_or_count_mismatch'&&$log['shape_counts']===null,'missing logged query cannot establish coverage');
$fixture['run_callback']=static function($request)use($original){$GLOBALS['wpdb']->queries[0]=['SELECT replacement'];return $original($request);};$GLOBALS['mad4b_acceptance_test_providers']=['window'=>$fixture];
$log=$runner->run(['provider_id'=>'window','profile_id'=>'tours'])['callback_observation']['query_log_observation'];expect_true($log['state']==='log_continuity_or_count_mismatch','rewritten log prefix rejected');
$wpdb->queries=array_fill(0,401,['SELECT 1']);$log=$runner->run(['provider_id'=>'window','profile_id'=>'tours'])['callback_observation']['query_log_observation'];expect_true($log['state']==='log_unavailable_or_outside_budget'&&$log['matched_row_count']===null,'bounded log budget retained');
unset($wpdb);echo "Acceptance SQL shape observation: PASS\n";

// Native HTTP event counts remain separate from network effects and DB coverage.
$view=$runner->run(['provider_id'=>'window','profile_id'=>'tours'])['callback_observation'];
expect_true($view['http_event_observation']['state']==='counter_unavailable','missing WordPress counter remains unknown');
if(!function_exists('did_action')){function did_action($hook){return $GLOBALS['acceptance_http_counter']??0;}}
$GLOBALS['acceptance_http_counter']=11;
$fixture=safe_provider('http-window');$original=$fixture['run_callback'];
$fixture['run_callback']=static function($request)use($original){$GLOBALS['acceptance_http_counter']+=3;return $original($request);};
$GLOBALS['mad4b_acceptance_test_providers']=['http-window'=>$fixture];
$view=$runner->run(['provider_id'=>'http-window','profile_id'=>'tours'])['callback_observation'];$http=$view['http_event_observation'];
expect_true($view['state']==='counter_unavailable'&&$http['event_count']===3&&$http['network_request_count']===null&&$http['external_effect_count']===null&&!$http['effect_absence_proven'],'HTTP events independently observed without asserting network effects');
$fixture['run_callback']=$original;$GLOBALS['mad4b_acceptance_test_providers']=['http-window'=>$fixture];
$http=$runner->run(['provider_id'=>'http-window','profile_id'=>'tours'])['callback_observation']['http_event_observation'];
expect_true($http['event_count']===0&&!$http['effect_absence_proven'],'zero hook events do not prove zero external effects');
$fixture['run_callback']=static function($request)use($original){$GLOBALS['acceptance_http_counter']=1;return $original($request);};$GLOBALS['mad4b_acceptance_test_providers']=['http-window'=>$fixture];
$http=$runner->run(['provider_id'=>'http-window','profile_id'=>'tours'])['callback_observation']['http_event_observation'];
expect_true($http['state']==='counter_continuity_lost'&&$http['event_count']===null,'counter discontinuity fails closed');
$fixture['run_callback']=static function($request){++$GLOBALS['acceptance_http_counter'];throw new RuntimeException('fixture');};$GLOBALS['mad4b_acceptance_test_providers']=['http-window'=>$fixture];
$failed=$runner->run(['provider_id'=>'http-window','profile_id'=>'tours']);expect_true($failed['result']['verdict']==='BLOCKED'&&$failed['callback_observation']['http_event_observation']['event_count']===1,'exception retains passive HTTP observation');
echo "Acceptance HTTP event window: PASS\n";

// Source observation is restricted to the exact reflected plugin callback.
$dir=sys_get_temp_dir().'/mad4b-acceptance-source-'.bin2hex(random_bytes(8));mkdir($dir,0700);define('WP_PLUGIN_DIR',$dir);
$file=$dir.'/callback.php';
try {
 $fixture=safe_provider('source-window');$original=$fixture['run_callback'];
 $source='<?php return static function($request) use ($original) {return $original($request);};';
 file_put_contents($file,$source);$fixture['run_callback']=require $file;$GLOBALS['mad4b_acceptance_test_providers']=['source-window'=>$fixture];
 $view=$runner->run(['provider_id'=>'source-window','profile_id'=>'tours'])['callback_observation']['source_file_observation'];
 expect_true($view['state']==='source_content_match'&&$view['source_file_count']===1&&!$view['source_content_changed']&&!$view['effect_absence_proven'],'one matching source file is not filesystem proof');
 file_put_contents($file,'<?php return static function($request) use ($original) {file_put_contents(__FILE__, "changed fixture");return $original($request);};');
 $fixture['run_callback']=require $file;$GLOBALS['mad4b_acceptance_test_providers']=['source-window'=>$fixture];
 $view=$runner->run(['provider_id'=>'source-window','profile_id'=>'tours'])['callback_observation']['source_file_observation'];
 expect_true($view['state']==='source_content_changed'&&$view['source_content_changed']&&$view['filesystem_effect_count']===null,'changed callback source observed without generalizing');
 expect_true(strpos(json_encode($view),$dir)===false,'no raw path returned');
 $fixture['run_callback']=$original;$GLOBALS['mad4b_acceptance_test_providers']=['source-window'=>$fixture];
 $view=$runner->run(['provider_id'=>'source-window','profile_id'=>'tours'])['callback_observation']['source_file_observation'];
 expect_true($view['state']==='source_unavailable_or_outside_budget'&&$view['source_file_count']===null,'outside plugin source rejected');
} finally {unlink($file);rmdir($dir);}
echo "Acceptance reflected source file window: PASS\n";

$fixture=safe_provider('coverage');$plan_cb=$fixture['plan_callback'];$run_cb=$fixture['run_callback'];
$fixture['plan_callback']=static function($request)use($plan_cb){return array_merge($plan_cb($request),['profile_sha256'=>str_repeat('a',64)]);};
$fixture['run_callback']=static function($request)use($run_cb){return array_merge($run_cb($request),['profile_sha256'=>str_repeat('b',64)]);};
$GLOBALS['mad4b_acceptance_test_providers']=['coverage'=>$fixture];
$drift=$runner->run(['provider_id'=>'coverage','profile_id'=>'tours']);
expect_true($drift['result']['verdict']==='BLOCKED'&&in_array('provider_evidence_profile_digest_mismatch',$drift['result']['blocking_reasons'],true),'central plan profile identity must match run');
expect_true($drift['observation_coverage']['state']==='SCOPED_OBSERVATIONS_ONLY'&&!$drift['observation_coverage']['conformance_receipt_eligible'],'rejected run preserves descriptive observation');
$fixture['run_callback']=static function($request)use($run_cb){return array_merge($run_cb($request),['profile_sha256'=>str_repeat('a',64)]);};
$GLOBALS['mad4b_acceptance_test_providers']=['coverage'=>$fixture];
$good=$runner->run(['provider_id'=>'coverage','profile_id'=>'tours']);$coverage=$good['observation_coverage'];
expect_true($good['result']['verdict']==='PASS'&&$coverage['planned_profile_sha256']===str_repeat('a',64)&&$coverage['provider_id']==='coverage'&&$coverage['plan_digest']===$good['plan_digest'],'coverage bound to exact plan');
expect_true(!$coverage['independent_effect_observation_verified']&&!$coverage['conformance_receipt_eligible']&&count($coverage['conformance_gaps'])===5&&!$coverage['authorizing'],'semantic PASS cannot become conformance receipt');
$blocked=$runner->run(['provider_id'=>'missing','profile_id'=>'tours']);expect_true($blocked['observation_coverage']['state']==='CALLBACK_NOT_OBSERVED'&&$blocked['observation_coverage']['observed_source_count']===0,'no execution does not imply no effects');
echo "Acceptance scoped observation envelope: PASS\n";
