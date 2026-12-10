<?php
function sanitize_key($value){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$value));}
function sanitize_text_field($value){return trim(strip_tags((string)$value));}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function absint($value){return abs((int)$value);}
$GLOBALS['etg_listing_config_test_meta']=array();
function get_post_meta($postId,$key,$single=true){
    if('_elementor_data'!==$key){return $single?'':array();}
    return $GLOBALS['etg_listing_config_test_meta'][(int)$postId]??'';
}
require_once __DIR__ . '/../includes/Diagnostics/RuntimeInventory.php';
require_once __DIR__ . '/../includes/Diagnostics/InventoryReconciler.php';
use DynamicFilterSEOBridge\Diagnostics\InventoryReconciler;
use DynamicFilterSEOBridge\Diagnostics\RuntimeInventory;

function check($condition,$message){if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);}}
function refreshFingerprint(array &$snapshot){
    $map=array('post_types'=>count((array)($snapshot['inventory']['post_types']??array())),'taxonomies'=>count((array)($snapshot['inventory']['taxonomies']??array())),'languages'=>count((array)($snapshot['inventory']['languages']??array())),'query_builder'=>count((array)($snapshot['inventory']['query_builder']['queries']??array())));
    foreach($map as $section=>$count){if(empty($snapshot['inventory']['completeness'][$section]['truncated'])){$snapshot['inventory']['completeness'][$section]['observed_count']=$count;$snapshot['inventory']['completeness'][$section]['included_count']=$count;}}
    $snapshot['snapshot_fingerprint']=hash('sha256',json_encode($snapshot['inventory'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
}
function inventory(array $overrides=array()){
    $base=array(
        'contract'=>RuntimeInventory::CONTRACT,'authorizing'=>false,'read_only'=>true,'profile_mutation'=>false,
        'snapshot_fingerprint'=>'snap-a',
        'inventory'=>array(
            'post_types'=>array(
                'property'=>array('publicly_queryable'=>true,'has_archive'=>true,'taxonomies'=>array('property_city','property_type'),'archive_paths'=>array('en'=>'/properties/','ar'=>'/ar/عقارات/')),
                'product'=>array('publicly_queryable'=>true,'has_archive'=>true,'taxonomies'=>array('brand'),'archive_paths'=>array('en'=>'/shop/')),
            ),
            'taxonomies'=>array(
                'property_city'=>array('object_type'=>array('property')),
                'property_type'=>array('object_type'=>array('property')),
                'brand'=>array('object_type'=>array('product')),
            ),
            'languages'=>array(array('code'=>'en','url_path'=>'/'),array('code'=>'ar','url_path'=>'/ar/')),
            'query_builder'=>array(
                'available'=>true,'source'=>'test','identity_conflict_count'=>0,'identity_conflicts_truncated'=>false,'identity_conflicts'=>array(),
                'queries'=>array(
                    array('id'=>'10','custom_query_id'=>'property_archive','identity_key'=>'property_archive','type'=>'posts','post_types'=>array('property'),'post_type_bounded'=>true,'taxonomies'=>array('property_city')),
                    array('id'=>'20','custom_query_id'=>'product_archive','identity_key'=>'product_archive','type'=>'posts','post_types'=>array('product'),'post_type_bounded'=>true,'taxonomies'=>array('brand')),
                ),
            ),
            'completeness'=>array(
                'post_types'=>array('observed_count'=>2,'included_count'=>2,'limit'=>RuntimeInventory::MAX_POST_TYPES,'truncated'=>false),
                'taxonomies'=>array('observed_count'=>3,'included_count'=>3,'limit'=>RuntimeInventory::MAX_TAXONOMIES,'truncated'=>false),
                'languages'=>array('observed_count'=>2,'included_count'=>2,'limit'=>RuntimeInventory::MAX_LANGUAGES,'truncated'=>false),
                'query_builder'=>array('observed_count'=>2,'included_count'=>2,'limit'=>RuntimeInventory::MAX_QUERIES,'truncated'=>false),
                'archive_path_translations'=>array('observed_count'=>3,'included_count'=>3,'limit'=>RuntimeInventory::MAX_ARCHIVE_PATH_TRANSLATIONS,'truncated'=>false),
            ),
        ),
    );
    $out=array_replace_recursive($base,$overrides);
    $out['snapshot_fingerprint']=hash('sha256',json_encode($out['inventory'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    return $out;
}
$profile=array(
    'id'=>'properties','enabled'=>true,'post_types'=>array('property'),'taxonomy_rules'=>array('property_city'=>array(),'property_type'=>array()),
    'archive_paths'=>array('/properties/','/ar/عقارات/'),'routes'=>array(array('provider'=>'jet-engine','query_id'=>'property_archive')),
);
$r=new InventoryReconciler();
$out=$r->analyze(inventory(),array('properties'=>$profile));
check($out['contract']===InventoryReconciler::CONTRACT,'contract');
check($out['authorizing']===false && $out['profile_mutation']===false,'non-authorizing');
check($out['summary']['blocking']===0,'healthy profile should not block');
check(count($out['disabled_candidates'])===1,'unprofiled product candidate expected');
$c=$out['disabled_candidates'][0];
check($c['profile']['id']==='product' && $c['profile']['enabled']===false,'candidate disabled');
check($c['profile']['routes']===array() && $c['profile']['allowed_taxonomy_sets']===array() && $c['profile']['indexable_combinations']===array(),'candidate has no authority');
check($c['evidence']['suggested_routes'][0]['query_id']==='product_archive','route may be evidence only');

$unbounded=inventory(array('snapshot_fingerprint'=>'snap-b','inventory'=>array('query_builder'=>array('available'=>true,'source'=>'test','queries'=>array(
    array('id'=>'10','custom_query_id'=>'property_archive','identity_key'=>'property_archive','type'=>'posts','post_types'=>array('any'),'post_type_bounded'=>false,'taxonomies'=>array()),
))))); refreshFingerprint($unbounded);
$out2=$r->analyze($unbounded,array('properties'=>$profile),inventory());
$codes=array_column($out2['findings'],'code');
check(in_array('profile_query_unbounded_post_type',$codes,true),'current unbounded query blocks');
check(in_array('snapshot_query_became_unbounded',$codes,true),'boundedness downgrade blocks');
check($out2['state']==='blocked_drift' && $out2['summary']['blocking']>=2,'blocked drift state');

$missingTax=inventory(); unset($missingTax['inventory']['taxonomies']['property_type']); refreshFingerprint($missingTax);
$out3=$r->analyze($missingTax,array('properties'=>$profile));
check(in_array('profile_taxonomy_missing',array_column($out3['findings'],'code'),true),'missing taxonomy detected');

$mixed=inventory(array('inventory'=>array('query_builder'=>array('available'=>true,'source'=>'test','queries'=>array(
    array('id'=>'10','custom_query_id'=>'property_archive','identity_key'=>'property_archive','type'=>'posts','post_types'=>array('product','property'),'post_type_bounded'=>true,'taxonomies'=>array()),
))))); refreshFingerprint($mixed);
$out4=$r->analyze($mixed,array('properties'=>$profile));
check(in_array('profile_query_post_type_mismatch',array_column($out4['findings'],'code'),true),'mixed foreign post type detected');

$previous=inventory();
$changed=inventory(array('snapshot_fingerprint'=>'snap-c'));
$changed['inventory']['post_types']['property']['archive_paths']['ar']='/ar/عقارات-جديدة/';
$changed['inventory']['languages'][1]['url_path']='/ar-eg/';
unset($changed['inventory']['query_builder']['queries'][0]);
$changed['inventory']['query_builder']['queries']=array_values($changed['inventory']['query_builder']['queries']); refreshFingerprint($changed);
$outDrift=$r->analyze($changed,array('properties'=>$profile),$previous);
$driftCodes=array_column($outDrift['findings'],'code');
check(in_array('snapshot_post_types_changed',$driftCodes,true),'archive path drift detected');
check(in_array('snapshot_language_changed',$driftCodes,true),'language path drift detected');
check(in_array('snapshot_query_removed',$driftCodes,true),'query removal drift detected');


$archiveDrift=inventory();
$profileArchive=$profile;$profileArchive['archive_paths']=array('/listing-page/');
$outArchive=$r->analyze($archiveDrift,array('properties'=>$profileArchive));
check($outArchive['summary']['blocking']===0,'listing page archive mismatch is not blocking');
check(in_array('profile_archive_path_not_observed_as_post_type_archive',array_column($outArchive['findings'],'code'),true),'listing page archive warning recorded');

$tampered=inventory();$tampered['inventory']['post_types']['property']['label']='tampered';
$outTampered=$r->analyze($tampered,array('properties'=>$profile));
check($outTampered['state']==='invalid_inventory' && in_array('inventory_fingerprint_mismatch',$outTampered['errors'],true),'tampered fingerprint rejected');

$invalidPrevious=inventory();$invalidPrevious['snapshot_fingerprint']='bad';
$outPrevious=$r->analyze(inventory(),array('properties'=>$profile),$invalidPrevious);
check(in_array('previous_inventory_invalid',array_column($outPrevious['findings'],'code'),true),'invalid previous snapshot is visible');

$invalid=inventory();$invalid['authorizing']=true;
$out5=$r->analyze($invalid,array('properties'=>$profile));
check($out5['state']==='invalid_inventory' && in_array('inventory_must_be_non_authorizing',$out5['errors'],true),'authorizing inventory rejected');



$truncatedTax=inventory();
unset($truncatedTax['inventory']['taxonomies']['property_type']);
$truncatedTax['inventory']['completeness']['taxonomies']=array('observed_count'=>200,'included_count'=>2,'limit'=>RuntimeInventory::MAX_TAXONOMIES,'truncated'=>true);
refreshFingerprint($truncatedTax);
$outTruncated=$r->analyze($truncatedTax,array('properties'=>$profile));
$truncatedCodes=array_column($outTruncated['findings'],'code');
check(in_array('inventory_taxonomies_truncated',$truncatedCodes,true),'taxonomy truncation is blocking evidence');
check(in_array('profile_taxonomy_unresolved_inventory_truncated',$truncatedCodes,true),'missing taxonomy is unresolved when inventory truncated');
check(!in_array('profile_taxonomy_missing',$truncatedCodes,true),'truncated inventory must not assert false taxonomy missing');
check($outTruncated['disabled_candidates']===array(),'truncated inventory cannot generate candidates');

$collision=inventory();
$collision['inventory']['query_builder']['queries'][]=array('id'=>'11','custom_query_id'=>'property_archive','identity_key'=>'property_archive','type'=>'posts','post_types'=>array('product'),'post_type_bounded'=>true,'taxonomies'=>array());
$collision['inventory']['query_builder']['identity_conflict_count']=1;
$collision['inventory']['query_builder']['identity_conflicts']=array(array('identity_key'=>'property_archive','count'=>2,'records'=>array(array('id'=>'10','custom_query_id'=>'property_archive','type'=>'posts'),array('id'=>'11','custom_query_id'=>'property_archive','type'=>'posts'))));
$collision['inventory']['completeness']['query_builder']=array('observed_count'=>3,'included_count'=>3,'limit'=>RuntimeInventory::MAX_QUERIES,'truncated'=>false);
refreshFingerprint($collision);
$outCollision=$r->analyze($collision,array('properties'=>$profile));
$collisionCodes=array_column($outCollision['findings'],'code');
check(in_array('query_builder_identity_collision',$collisionCodes,true),'global query identity collision blocks inventory');
check(in_array('profile_query_identity_collision',$collisionCodes,true),'profile route collision blocks exact identity');
check(!in_array('profile_query_post_type_mismatch',$collisionCodes,true),'colliding query is never treated as a unique query');
check($outCollision['disabled_candidates']===array(),'ambiguous query inventory cannot generate candidates');

$unavailable=inventory();
$unavailable['inventory']['query_builder']['available']=false;
$unavailable['inventory']['query_builder']['source']='unavailable';
$unavailable['inventory']['query_builder']['queries']=array();
$unavailable['inventory']['completeness']['query_builder']=array('observed_count'=>0,'included_count'=>0,'limit'=>RuntimeInventory::MAX_QUERIES,'truncated'=>false);
refreshFingerprint($unavailable);
$outUnavailable=$r->analyze($unavailable,array('properties'=>$profile));
check(in_array('profile_query_inventory_unavailable',array_column($outUnavailable['findings'],'code'),true),'query inventory unavailable is not mislabeled missing');
check($outUnavailable['disabled_candidates']===array(),'unavailable query inventory cannot generate candidates');

$previousComplete=inventory();
$currentIncomplete=inventory();
unset($currentIncomplete['inventory']['taxonomies']['property_type']);
$currentIncomplete['inventory']['completeness']['taxonomies']=array('observed_count'=>200,'included_count'=>2,'limit'=>RuntimeInventory::MAX_TAXONOMIES,'truncated'=>true);
refreshFingerprint($currentIncomplete);
$outCompare=$r->analyze($currentIncomplete,array('properties'=>$profile),$previousComplete);
$compareCodes=array_column($outCompare['findings'],'code');
check(in_array('snapshot_taxonomies_comparison_skipped_incomplete_inventory',$compareCodes,true),'snapshot taxonomy comparison skipped when incomplete');
check(!in_array('snapshot_taxonomies_removed',$compareCodes,true),'incomplete snapshot must not report false removal');

$badCompleteness=inventory();
$badCompleteness['inventory']['completeness']['query_builder']['included_count']=99;
$badCompleteness['snapshot_fingerprint']=hash('sha256',json_encode($badCompleteness['inventory'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
$outBadCompleteness=$r->analyze($badCompleteness,array('properties'=>$profile));
check($outBadCompleteness['state']==='invalid_inventory' && in_array('inventory_query_builder_completeness_included_count_mismatch',$outBadCompleteness['errors'],true),'tampered completeness metadata rejected');

/* Listing configuration drift is evaluated only against verified topology bindings and runtime taxonomy authority. */
$listingInventory=inventory();
$listingInventory['inventory']['elementor_topology']=array(
    'contract'=>'etg.dfsb.runtime-topology.v1','authorizing'=>false,'read_only'=>true,'profile_mutation'=>false,'available'=>true,'truncated'=>false,
    'bindings'=>array(array(
        'provider'=>'jet-engine','provider_query_id'=>'property_archive','status'=>'verified','reason'=>'verified',
        'query_builder_internal_id'=>'10','query_builder_custom_query_id'=>'property_archive','query_type'=>'posts',
        'post_types'=>array('property'),'template_ids'=>array(9001),'evidence_count'=>1,
    )),
    'provider_group_drift'=>array(),'provider_group_drift_count'=>0,'provider_group_drift_truncated'=>false,
);
refreshFingerprint($listingInventory);
$GLOBALS['etg_listing_config_test_meta'][9001]=json_encode(array(
    array('id'=>'listing-stale','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>array(
        '_element_id'=>'property_archive','custom_query'=>'yes','custom_query_id'=>'10',
        'custom_post_types'=>array('product'),
        'posts_query'=>array(array('_id'=>'foreign-tax','type'=>'tax_query','tax_query_taxonomy'=>'brand')),
    )),
),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$outListing=$r->analyze($listingInventory,array('properties'=>$profile));
$listingFindings=array_values(array_filter($outListing['findings'],static function($finding){return 'profile_elementor_listing_configuration_drift'===(string)($finding['code']??'');}));
check(count($listingFindings)===1,'stale Listing configuration creates one route-scoped drift finding');
check($listingFindings[0]['severity']==='blocking','enabled profile fails closed on proven Listing configuration drift');
check($listingFindings[0]['details']['drift_count']===2,'post-type and taxonomy cloning debt are both preserved as evidence');
$listingReasons=array_column($listingFindings[0]['details']['drift'],'reason'); sort($listingReasons,SORT_STRING);
check($listingReasons===array('listing_custom_post_type_mismatch','listing_taxonomy_post_type_mismatch'),'Listing drift reasons distinguish local post type from local taxonomy mismatch');
check($listingFindings[0]['details']['authorizing']===false,'Listing configuration evidence remains non-authorizing');

$disabledProfile=$profile;$disabledProfile['enabled']=false;
$outListingDisabled=$r->analyze($listingInventory,array('properties'=>$disabledProfile));
$disabledListingFindings=array_values(array_filter($outListingDisabled['findings'],static function($finding){return 'profile_elementor_listing_configuration_drift'===(string)($finding['code']??'');}));
check(count($disabledListingFindings)===1 && $disabledListingFindings[0]['severity']==='warning','disabled profile preserves Listing drift as warning-only review evidence');
check($outListingDisabled['summary']['blocking']===0,'disabled profile does not turn Listing cloning debt into global activation authority');

$GLOBALS['etg_listing_config_test_meta'][9001]=json_encode(array(
    array('id'=>'listing-clean','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>array(
        '_element_id'=>'property_archive','custom_query'=>'yes','custom_query_id'=>'10',
        'custom_post_types'=>array('property'),
        'posts_query'=>array(array('_id'=>'property-tax','type'=>'tax_query','tax_query_taxonomy'=>'property_type')),
    )),
),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$outListingClean=$r->analyze($listingInventory,array('properties'=>$profile));
check(!in_array('profile_elementor_listing_configuration_drift',array_column($outListingClean['findings'],'code'),true),'matching saved Listing configuration does not create false drift');

$GLOBALS['etg_listing_config_test_meta'][9001]=json_encode(array(
    array('id'=>'listing-unknown-tax','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>array(
        '_element_id'=>'property_archive','custom_query'=>'yes','custom_query_id'=>'10',
        'custom_post_types'=>array('property'),
        'posts_query'=>array(array('_id'=>'unknown-tax','type'=>'tax_query','tax_query_taxonomy'=>'future_taxonomy')),
    )),
),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$outListingUnknown=$r->analyze($listingInventory,array('properties'=>$profile));
$unknownCodes=array_column($outListingUnknown['findings'],'code');
check(!in_array('profile_elementor_listing_configuration_drift',$unknownCodes,true),'unknown taxonomy authority is not promoted to a blocking Listing mismatch');
check(in_array('profile_elementor_listing_configuration_review',$unknownCodes,true),'unknown taxonomy authority remains explicit review evidence');

echo "Inventory reconciliation smoke tests passed.\n";


// Canonical travel geography is only a semantic role, never indexing authority.
require_once __DIR__.'/../includes/Context/FilterContextBuilder.php';
require_once __DIR__.'/../includes/Diagnostics/InventoryProfilePlanner.php';
$plannerClass=new ReflectionClass('DynamicFilterSEOBridge\Diagnostics\InventoryProfilePlanner');
$planner=$plannerClass->newInstanceWithoutConstructor();
$role=$plannerClass->getMethod('suggestedRole');
// PHP before 8.1 requires explicit Reflection access to private methods.
if(PHP_VERSION_ID<80100)$role->setAccessible(true);
check($role->invoke($planner,'destinations')==='location','canonical destination inventory role');
check($role->invoke($planner,'location_jet')==='location_jet','retired geography has no implicit travel role');
$builderClass=new ReflectionClass('DynamicFilterSEOBridge\Context\FilterContextBuilder');
$builder=$builderClass->newInstanceWithoutConstructor();
$role=$builderClass->getMethod('roleForTaxonomy');
// PHP before 8.1 requires explicit Reflection access to private methods.
if(PHP_VERSION_ID<80100)$role->setAccessible(true);
check($role->invoke($builder,'destinations',['composition_mode'=>'travel'])==='location','canonical destination context role');
check($role->invoke($builder,'location_jet',['composition_mode'=>'travel'])==='location_jet','no implicit legacy context role');
check($role->invoke($builder,'property_city',['taxonomy_rules'=>['property_city'=>['role'=>'location']]])==='location','explicit generic taxonomy remains supported');
echo 'CANONICAL_SEO_GEOGRAPHY_PASS'.PHP_EOL;

$native=inventory();
$native['inventory']['query_builder']['queries'][]=['id'=>'42','custom_query_id'=>'','identity_key'=>'42','type'=>'posts','post_types'=>['property'],'post_type_bounded'=>true,'taxonomies'=>['property_city']];
$native['inventory']['query_builder']['identity_index']=$native['inventory']['query_builder']['queries'];
$native['inventory']['query_builder']['identity_index_complete']=true;
$native['inventory']['elementor_topology']=['contract'=>'etg.dfsb.runtime-topology.v1','available'=>true,'native_internal_binding_revision'=>1,'bindings'=>[
 ['provider'=>'jet-engine','provider_query_id'=>'native-grid','status'=>'verified','query_builder_internal_id'=>'42','query_builder_custom_query_id'=>'','query_type'=>'posts','post_types'=>['property'],'template_ids'=>[9001]]],
 'query_surfaces'=>[['template_id'=>9001,'query_id'=>'native-grid','content_provider'=>'jet-engine','widget_type'=>'jet-smart-filters-checkboxes']]];
$GLOBALS['etg_listing_config_test_meta'][9001]=json_encode([['id'=>'native','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>'native-grid','custom_query'=>'yes','custom_query_id'=>'42']]]);
$np=$profile;$np['routes']=[['provider'=>'jet-engine','query_id'=>'native-grid']];
refreshFingerprint($native);
$out=$r->analyze($native,['properties'=>$np]);
check($out['summary']['blocking']===0&&in_array('profile_query_binding_verified',array_column($out['findings'],'code'),true),'native snapshot binding reconciliation failed');
$proposal=$planner->plan($native,['properties'=>$np])['proposals']['properties'];
check($proposal['safe_to_apply']&&$proposal['route_evidence'][0]['query_builder_internal_id']==='42'&&$proposal['proposed_profile']['routes'][0]['query_builder_query_id']==='','planner invented custom ID');
check($proposal['proposed_profile']['enabled']===false,'planner granted publication');
$bare=$np;$bare['routes'][0]['query_id']='42';
check($r->analyze($native,['properties'=>$bare])['summary']['blocking']>0,'bare internal ID accepted by reconciliation');
$bad=$native;$bad['inventory']['elementor_topology']['query_surfaces'][0]['template_id']=9002;refreshFingerprint($bad);
check(!$planner->plan($bad,['properties'=>$np])['proposals']['properties']['safe_to_apply'],'cross document accepted');
$bad=$native;$bad['inventory']['elementor_topology']['truncated']=true;refreshFingerprint($bad);
check(!$planner->plan($bad,['properties'=>$np])['proposals']['properties']['safe_to_apply'],'partial topology accepted');
$bad=$native;$bad['inventory']['query_builder']['identity_index'][]=$bad['inventory']['query_builder']['identity_index'][2];
check(!\DynamicFilterSEOBridge\Diagnostics\InventoryNativeQueryBinding::resolve('jet-engine','native-grid',$np['routes'][0],$bad['inventory']['query_builder'],$bad['inventory']['elementor_topology']),'duplicate internal identity accepted');
$custom=$native;$custom['inventory']['query_builder']['identity_index'][2]['custom_query_id']='renamed';
$custom['inventory']['query_builder']['identity_index'][2]['identity_key']='renamed';
$custom['inventory']['elementor_topology']['bindings'][0]['query_builder_custom_query_id']='renamed';
$bindingClass=\DynamicFilterSEOBridge\Diagnostics\InventoryNativeQueryBinding::class;
$customResult=$bindingClass::resolveSnapshotTopology('jet-engine','native-grid',$np['routes'][0],$custom['inventory']['query_builder'],$custom['inventory']['elementor_topology']);
check(!empty($customResult['resolved'])&&$customResult['source']==='elementor_runtime_topology'&&$customResult['query_builder_query_id']==='renamed','custom topology adapter failed');
$custom['inventory']['elementor_topology']['bindings'][0]['query_builder_internal_id']='43';
check(empty($bindingClass::resolveSnapshotTopology('jet-engine','native-grid',$np['routes'][0],$custom['inventory']['query_builder'],$custom['inventory']['elementor_topology'])['resolved']),'stale custom topology locator accepted');
echo 'NATIVE_INVENTORY_BINDING_PASS'.PHP_EOL;

$bigTopology=['available'=>true,'bindings'=>[['provider'=>'jet-engine','provider_query_id'=>'large-grid','status'=>'verified','post_types'=>['property'],'template_ids'=>range(10001,10060)]]];
for($i=10001;$i<=10060;$i++){
    $nodes=array_fill(0,100,['widgetType'=>'heading']);
    $nodes[]=['id'=>'grid','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>'large-grid','custom_query'=>'yes','custom_post_types'=>['product'],'posts_query'=>[['type'=>'tax_query','tax_query_taxonomy'=>'brand']]]];
    $GLOBALS['etg_listing_config_test_meta'][$i]=json_encode($nodes);
}
$bigInspection=(new \DynamicFilterSEOBridge\Diagnostics\ListingConfigurationInspector())->inspectRoute('large-grid',$bigTopology,['brand'=>['object_type'=>['product']]]);
check(!$bigInspection['truncated']&&$bigInspection['templates_scanned']===60&&$bigInspection['elements_scanned']===6060&&$bigInspection['drift_count']===120&&count($bigInspection['drift'])===120,'listing late drift clipped');
echo 'UNBOUNDED_LISTING_INSPECTION_PASS'.PHP_EOL;
