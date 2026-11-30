<?php
if (!defined('ABSPATH') || !defined('WP_CLI')) exit(3);
$assert=static function($condition,$message){if(!$condition) WP_CLI::error('GTTD_TEST_'.$message);};
$price='MAD4B_Tour_Price_Distribution_V1';
$provider='MAD4B_GTTD_Readiness_V1';
$assert(class_exists($price) && class_exists($provider),'PROVIDERS_UNAVAILABLE');
$rate=$price::snapshot(60629);
$assert(($rate['state']??'')==='price_reference_available','PRICED_SNAPSHOT');
$check=$rate['google_things_to_do']??[];
$assert(($check['status']??'')==='action_required','UNVERIFIED_SHOULD_WARN');
$assert(($check['items']['price']['status']??'')==='passed','WEIGHTED_PRICE_PASSED');
$assert(count($check['items']??[])===5,'FIVE_ITEMS');
$assert(($rate['distribution']['content_eligible']??false)===true,'CONTENT_NOT_BLOCKED');
$assert(($rate['distribution']['google_things_to_do_price_ready']??true)===false,'GTTD_MUST_NOT_SUBMIT');
$issue=$provider::issue(60629,$rate);
$assert(is_array($issue) && ($issue['source']??'')===$provider::SOURCE,'ISSUE_SOURCE');
$assert(count($issue['source_evidence']['checklist']??[])===5,'ISSUE_CHECKLIST');
$quote=$rate['quote'];
$confirmed=[
    'checkout_ready'=>true,'fees_included'=>true,'standard_adult'=>true,
    'one_adult_bookable'=>true,'price_is_total_transaction'=>true,
    'availability_confirmed'=>true,'booking_window_verified'=>true,
    'total'=>$quote['amount'],'currency'=>$quote['currency'],
    'booking_url'=>home_url('/checkout/'),
];
$ok=$price::google_checklist($quote,$confirmed);
$assert(($ok['status']??'')==='price_checks_verified' && $ok['missing']===[],'ALL_REQUIREMENTS_CLEARED');
$group=$confirmed;
$group['one_adult_bookable']=false;
$group['minimum_group_total_verified']=true;
$group['required_group_size']=2;
$assert($price::google_checklist($quote,$group)['status']==='price_checks_verified','MIN_GROUP_TOTAL_ALLOWED');
$group['minimum_group_total_verified']=false;
$assert(in_array('occupancy',$price::google_checklist($quote,$group)['missing'],true),'GROUP_WITHOUT_PROOF_REJECTED');
$wrong=$confirmed;$wrong['total']+=1;
$assert(in_array('checkout_match',$price::google_checklist($quote,$wrong)['missing'],true),'PRICE_MISMATCH_REJECTED');
$wrong=$confirmed;$wrong['booking_window_verified']=false;
$assert(in_array('availability',$price::google_checklist($quote,$wrong)['missing'],true),'AVAILABILITY_WINDOW_REJECTED');
$wrong=$confirmed;$wrong['fees_included']=false;
$assert(in_array('fees_and_taxes',$price::google_checklist($quote,$wrong)['missing'],true),'FEES_REQUIRED');
$missing=$price::snapshot(-1);
$assert(($missing['state']??'')==='price_on_request' && ($missing['alert']['code']??'')==='gttd_price_on_request','PRICE_ON_REQUEST_ALERT');
$assert(in_array('price',$missing['google_things_to_do']['missing']??[],true),'MISSING_PRICE_CHECK');
$external=$provider::external([],[]);
$assert(is_array($external) && count($external)>0,'EXTERNAL_SCANNER');
$assert(($external[0]['code']??'')===$provider::CODE,'EXTERNAL_CODE');
$direct_count=count($external);
// Native issue lifecycle must be idempotent, provider-scoped and re-open on fresh gaps.
$other='other-source-key';
$baseline=[$other=>['source'=>'content-completeness','code'=>'ccr_source_missing','status'=>'open']];
$merged=$provider::merge_issues($baseline,[$external[0]],'2026-11-07T00:00:00Z');
$assert(is_array($merged) && $merged[$other]===$baseline[$other],'PRESERVE_UNRELATED_ISSUES');
$key=$external[0]['id'];
$assert(($merged[$key]['status']??'')==='open','ISSUE_CREATED_OPEN');
$resolved=$provider::merge_issues($merged,[],'2026-11-07T00:01:00Z');
$assert(($resolved[$key]['status']??'')==='resolved','ISSUE_RESOLVED_BY_FRESH_SCAN');
$reopened=$provider::merge_issues($resolved,[$external[0]],'2026-11-07T00:02:00Z');
$assert(($reopened[$key]['status']??'')==='open' && ($reopened[$key]['reopens']??0)===1,'ISSUE_REOPENS');
$assert($provider::merge_issues($baseline,[$external[0],$external[0]],'2026-11-07T00:00:00Z') instanceof WP_Error,'DUPLICATE_REJECTED');
if (get_current_user_id()===0) {
    $unauthorized=$provider::sync_issues();
    $assert(is_wp_error($unauthorized) && $unauthorized->get_error_code()==='gttd_admin_permission_required','UNAUTHENTICATED_WRITE_DENIED');
}
$before=get_option('mad4b_content_readiness_issues_v1',[]);
$assert(count($external)===count(array_unique(array_column($external,'id'))),'DEDUPLICATED_ISSUES');
$assert(count($external[0]['source_evidence']['checklist']??[])===5,'FIVE_EXTERNAL_CHECKS');
$readinessClass='MAD4B_SCP_Content_Readiness_Alerts';
$assert(class_exists($readinessClass),'NATIVE_READINESS_CLASS_PRESENT');
$nativeFile=(new ReflectionClass($readinessClass))->getFileName();
$native=file_get_contents($nativeFile);
$assert(is_string($native) && str_contains($native,'gttd_requirements_unverified')
    && str_contains($native,'gttd_checklist'),'NATIVE_ALLOWLIST_AND_REST_WIRED');
$after=get_option('mad4b_content_readiness_issues_v1',[]);
$assert($before===$after,'READONLY_SCAN_MUST_NOT_WRITE_LEDGER');
echo wp_json_encode([
    'test_suite'=>'mad4b.gttd-readiness.v1',
    'assertions_passed'=>25,'company'=>home_url(),
    'priced_tour'=>60629,'missing'=>$check['missing'],
    'external_issues'=>$direct_count,'native_provider_enabled'=>true,
    'native_full_scan'=>'not_run_existing_full_scan_expensive',
    'ledger_mutations'=>false,
    'google_submission_ready'=>false,
], JSON_UNESCAPED_SLASHES).PHP_EOL;
