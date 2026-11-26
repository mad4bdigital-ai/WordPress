<?php
// Real quote, age, inventory and glossary code with synthetic WP, JetEngine and database relation fixtures.
define('ABSPATH',__DIR__);class WP_Error{function __construct(public string $code,...$a){}function get_error_code(){return $this->code;}}function is_wp_error($v){return $v instanceof WP_Error;}function add_action(...$a){}function add_shortcode(...$a){}function add_filter($k,$fn,$p=10,$n=1){$GLOBALS['filters'][$k][$p][]=[$fn,$n];}function apply_filters($k,$v,...$a){$g=$GLOBALS['filters'][$k]??[];ksort($g);foreach($g as $rows)foreach($rows as [$fn,$n])$v=$fn(...array_slice([$v,...$a],0,$n));return $v;}function is_admin(){return false;}function absint($v){return abs((int)$v);}function wp_json_encode($v){return json_encode($v);}function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}function get_post_type($id){return [61=>'fixture-properties',71=>'fixture-units',81=>'fixture-rates'][$id]??false;}function get_post_status($id){return get_post_type($id)?'publish':false;}function get_post($id){return get_post_type($id)?(object)['ID'=>$id,'post_type'=>get_post_type($id),'post_status'=>'publish','post_password'=>$GLOBALS['passwords'][$id]??'']:null;}function get_post_meta($id,$k,$s=true){return $GLOBALS['meta'][$id][$k]??'';}function maybe_unserialize($v){return $v;}
class DB{public $prefix='fixture_';function prepare($q,...$a){return [$q,$a];}function get_var($a){return $a[1]===[987,61,71]?($GLOBALS['relation_count']??1):0;}}$GLOBALS['wpdb']=new DB;
class Cpts{function get_items(){return [['slug'=>'fixture-rates','meta_fields'=>[['name'=>'prop_price_unit','options_source'=>'glossary','glossary_id'=>88]]]];}}class Glossaries{function get_items(){return [['id'=>88,'meta_fields'=>array_map(fn($v)=>['value'=>$v,'label'=>$v],['per_room_night','per_cabin_night','per_person','per_person_night','per_stay'])]];}}function jet_engine(){return (object)['cpt'=>(object)['data'=>new Cpts],'glossaries'=>(object)['data'=>new Glossaries]];}
add_filter('abk_entity_map',fn($m)=>array_replace($m,['property_post_type'=>'fixture-properties','unit_post_type'=>'fixture-units','rate_post_type'=>'fixture-rates','relation_id'=>987]));
$p=dirname(__DIR__,3).'/wp-content/plugins/';require $p.'mad4b-age-occupancy-registry/mad4b-age-occupancy-registry.php';foreach(['099-entity-map','098-price-unit-margin','104-accommodation-shadow-quote','120-accommodation-sharing','122-sharing-compatibility-preview','105-accommodation-inventory','109-sailing-availability'] as $f)require $p.'accommodation-booking-core/includes/'.$f.'.php';
$GLOBALS['opts']['mad4b_age_occupancy_policy_global_v1']=['age_pricing_enabled'=>true,'bands'=>[['id'=>'infant','min_age'=>0,'max_age'=>2.99,'price_factor'=>0,'count_in_capacity'=>false],['id'=>'child','min_age'=>3,'max_age'=>11.99,'price_factor'=>0.5],['id'=>'adult','min_age'=>12,'max_age'=>120]]];
$calendar=[];foreach(['2027-08-15','2027-08-16','2027-08-17'] as $day)$calendar[$day]=['allotment'=>5,'sold'=>1,'held'=>1];$GLOBALS['meta']=[61=>['prop_supports_overnight_stay'=>'supported'],71=>['unit_readiness'=>'validated','unit_max_occupancy'=>'2','unit_inventory_calendar'=>$calendar],81=>['prop_related_unit_id'=>71,'prop_related_property_id'=>61,'valid_from'=>'2027-08-01','valid_to'=>'2027-08-31','prop_min_nights'=>1,'prop_max_nights'=>30,'prop_max_adults'=>2,'prop_max_children'=>1,'prop_inventory_policy'=>'allotment','prop_price_unit'=>'per_room_night','base_amount'=>100,'currency'=>'USD']];
$input=['rate_id'=>81,'checkin'=>'2027-08-15','checkout'=>'2027-08-18','adults'=>2,'children'=>2,'rooms'=>2,'child_ages'=>[7.5,1.25],'room_occupancy'=>[['adults'=>1,'children'=>1,'child_ages'=>[7.5]],['adults'=>1,'children'=>1,'child_ages'=>[1.25]]]];$n=0;function ck($ok,$msg){global $n;if(!$ok)throw new RuntimeException($msg);echo 'PASS '.$msg.PHP_EOL;$n++;}function err($v,$c){return is_wp_error($v)&&$v->get_error_code()===$c;}
$q=abk_accommodation_shadow_quote($input);ck(is_array($q)&&$q['total']===600.0&&$q['nights']===3&&$q['rooms']===2,'native room-night calculation');ck($q['inventory_status']==='calendar_validated_shadow_only'&&$q['inventory_receipt']['days'][0]['available']===3&&!$q['checkout_ready'],'mapped unit inventory read-only');ck($q['age_policy_receipt']['capacity_children']===[1,0],'age-aware capacity per room');
$GLOBALS['meta'][81]['prop_price_unit']='per_person_night';$q=abk_accommodation_shadow_quote($input);ck($q['total']===750.0,'native age-adjusted person-night price');$GLOBALS['meta'][81]['prop_price_unit']='per_person';ck(abk_accommodation_shadow_quote($input)['total']===250.0,'native person pricing');$GLOBALS['meta'][81]['prop_price_unit']='per_stay';ck(err(abk_accommodation_shadow_quote($input),'stay_per_stay_multi_unit_not_certified'),'multiroom per-stay not inferred');$GLOBALS['meta'][81]['prop_price_unit']='per_room_night';
$one=array_replace($input,['adults'=>1,'children'=>1,'rooms'=>1,'child_ages'=>[7.5],'room_occupancy'=>[['adults'=>1,'children'=>1,'child_ages'=>[1.25]]]]);ck(err(abk_accommodation_shadow_quote($one),'stay_age_assignment_mismatch'),'single-room conflicting ages refused');$one['child_ages']=[1.25];ck(abk_accommodation_shadow_quote($one)['total']===300.0,'matching one-room ages accepted');$bad=$input;$bad['room_occupancy'][0]['adults']=2;ck(err(abk_accommodation_shadow_quote($bad),'stay_room_capacity_exceeded'),'room capacity enforced');$bad=$input;$bad['room_occupancy'][0]['adults']=0;ck(err(abk_accommodation_shadow_quote($bad),'stay_room_capacity_exceeded'),'room adult allocation enforced');
$GLOBALS['meta'][71]['unit_inventory_calendar']['item-9']=['unit_inventory_date'=>'2027-08-15','unit_allotment'=>10,'unit_sold'=>0,'unit_held'=>0];$q=abk_accommodation_shadow_quote($input);ck($q['inventory_status']==='inventory_unverified_price_only'&&$q['inventory_issue']==='stay_inventory_duplicate_or_invalid_date'&&!$q['checkout_ready'],'duplicate calendar date never implies available');$GLOBALS['meta'][71]['unit_inventory_calendar']=$calendar;$GLOBALS['meta'][71]['unit_inventory_calendar']['2027-08-16']['held']=4;$q=abk_accommodation_shadow_quote($input);ck($q['total']===600.0&&$q['inventory_status']==='unavailable_price_only','stock failure independent from price');$q=abk_accommodation_shadow_quote($input+['availability_mode'=>'price_only']);ck($q['inventory_status']==='not_checked_price_only'&&!$q['availability_checked'],'explicit price only does not check stock');
$GLOBALS['meta'][61]['prop_accommodation_schedule_mode']='sailing';$GLOBALS['meta'][81]['prop_price_unit']='per_cabin_night';$GLOBALS['meta'][81]['prop_sailing_departures']=[['prop_departure_date'=>'2027-08-15','prop_return_date'=>'2027-08-18']];$GLOBALS['meta'][71]['unit_sailing_allotments']=[['unit_related_rate_id'=>81,'unit_departure_date'=>'2027-08-15','unit_allotment'=>5,'unit_sold'=>1,'unit_held'=>1]];$q=abk_accommodation_shadow_quote($input);ck($q['total']===600.0&&$q['inventory_status']==='sailing_cabin_inventory_shadow_only'&&$q['inventory_receipt']['available_cabins']===3,'mapped cabin nightly price and sailing inventory');ck(err(abk_accommodation_shadow_quote(array_replace($input,['checkout'=>'2027-08-19'])),'stay_sailing_departure_unavailable_or_ambiguous'),'exact sailing schedule required');$GLOBALS['meta'][71]['unit_sailing_allotments'][]=$GLOBALS['meta'][71]['unit_sailing_allotments'][0];$q=abk_accommodation_shadow_quote($input);ck($q['inventory_issue']==='stay_sailing_cabin_allotment_missing_or_ambiguous','duplicate cabin allocation not available');$GLOBALS['passwords'][71]='fixture';ck(err(abk_accommodation_shadow_quote($input),'stay_source_protected'),'protected unit refused');unset($GLOBALS['passwords']);$GLOBALS['relation_count']=2;ck(err(abk_accommodation_shadow_quote($input),'stay_relation_223_missing'),'duplicate native relation refused');$GLOBALS['relation_count']=1;ck(err(abk_accommodation_shadow_quote(array_replace($input,['rooms'=>true])),'stay_occupancy_not_allowed'),'boolean room count refused');// One actual party, two alternative unit allocations. No occupancy label used as a party size.
$GLOBALS['meta'][81]['prop_max_adults']=4;$GLOBALS['meta'][71]['unit_max_occupancy']=4;
$fixed=['rate_id'=>81,'checkin'=>'2027-08-15','checkout'=>'2027-08-18','adults'=>3,'children'=>0,'rooms'=>1,'room_occupancy'=>[['adults'=>3,'children'=>0]],'availability_mode'=>'price_only'];
$split=array_replace($fixed,['rooms'=>2,'room_occupancy'=>[['adults'=>1,'children'=>0],['adults'=>2,'children'=>0]]]);
$q=abk_accommodation_shadow_quote($fixed);$r=abk_accommodation_shadow_quote($split);
ck(is_array($q)&&is_array($r)&&$q['total']===300.0&&$r['total']===600.0&&$q['adults']===$r['adults'],'same three travelers cabin triple versus single plus double');
$GLOBALS['meta'][61]['prop_accommodation_schedule_mode']='overnight';$GLOBALS['meta'][81]['prop_price_unit']='per_room_night';
$q=abk_accommodation_shadow_quote($fixed);$r=abk_accommodation_shadow_quote($split);
ck(is_array($q)&&is_array($r)&&$q['total']===300.0&&$r['total']===600.0,'same native allocation validator for hotel rooms');
$four=array_replace($fixed,['adults'=>4,'room_occupancy'=>[['adults'=>4,'children'=>0]]]);ck(abk_accommodation_shadow_quote($four)['total']===300.0,'capacity-driven allocation supports four adults without fixed triple limit');
$bad=array_replace($split,['adults'=>4]);ck(err(abk_accommodation_shadow_quote($bad),'stay_room_guest_totals_mismatch'),'allocation totals must match fixed party');

// A shared place is a different offer from a private unit; no actual matching.
$shared=['rate_id'=>81,'checkin'=>'2027-08-15','checkout'=>'2027-08-18','adults'=>1,'children'=>0,'infants'=>0,
 'sharing'=>['mode'=>'shared','consent'=>true,'target_occupancy'=>2]];
$rateMeta=&$GLOBALS['meta'][81];$policy=['schema'=>1,'mode'=>'shared_opt_in','matching_rules'=>['same_gender_preference','adult_age_compatibility','traveler_preferences'],'unmatched_policy'=>'wait_for_match'];
ck(err(abk_accommodation_sharing_preview($shared),'stay_shared_rate_offer_unverified'),'no inferred shared fare from whole-unit price');
$rateMeta['prop_price_unit']='per_person_night';$rateMeta['base_amount']=50;$rateMeta['_abk_shared_rate_offer_v1']=['schema'=>1,'target_occupancy'=>2,'basis'=>'per_person_night','currency'=>'USD','amount'=>'50.00'];
$debug=abk_accommodation_sharing_preview($shared);if(is_wp_error($debug)&&$debug->get_error_code()!=='stay_sharing_not_enabled')throw new RuntimeException($debug->get_error_code());ck(err($debug,'stay_sharing_not_enabled'),'missing policy defaults to private');
$GLOBALS['opts']['abk_accommodation_sharing_policy_v1']=$policy;
$q=abk_accommodation_sharing_preview($shared);
ck(is_array($q)&&$q['shared_price_reference']===150.0&&$q['booking_adults']===1&&$q['intended_unit_occupancy']===2&&$q['unfilled_places']===1,'solo traveler explicit double sharing fare');
ck(!$q['matching_verified']&&!$q['checkout_ready']&&!$q['availability_checked']&&!$q['single_supplement_applied']&&!$q['consent_persisted']&&!isset($q['total']),'pending matching separate from unit booking and inventory');
$bad=$shared;$bad['sharing']['consent']=false;ck(err(abk_accommodation_sharing_preview($bad),'stay_sharing_explicit_consent_required'),'no sharing without consent');
$bad=$shared;$bad['sharing']['consent']='true';ck(err(abk_accommodation_sharing_preview($bad),'stay_sharing_explicit_consent_required'),'truthy string is not consent');
$bad=$shared;$bad['children']=1;ck(err(abk_accommodation_sharing_preview($bad),'stay_sharing_party_invalid'),'minor cannot enter stranger sharing preview');
$bad=$shared;$bad['sharing']['target_occupancy']=3;ck(err(abk_accommodation_sharing_preview($bad),'stay_shared_rate_offer_unverified'),'cannot substitute triple for double fare');
$bad=$shared;$bad['adults']=2;ck(err(abk_accommodation_sharing_preview($bad),'stay_sharing_party_invalid'),'fully occupied same-booking unit is not stranger sharing');
$bad=$shared;$bad['sharing']['match_verified']=true;ck(err(abk_accommodation_sharing_preview($bad),'stay_sharing_explicit_consent_required'),'client cannot assert roommate matching');
ck(err(abk_accommodation_shadow_quote($fixed),'stay_shared_rate_requires_sharing_preview'),'ordinary private quote cannot consume shared fare');
ck(err(abk_accommodation_shadow_quote($shared),'stay_use_explicit_sharing_preview'),'explicit sharing requires distinct preview contract');
$rateMeta['base_amount']=55;ck(err(abk_accommodation_sharing_preview($shared),'stay_shared_rate_offer_changed'),'changed rate invalidates explicit sharing offer');$rateMeta['base_amount']=50;
$GLOBALS['meta'][71]['_abk_accommodation_sharing_policy_v1']=array_replace($policy,['mode'=>'private_only']);ck(err(abk_accommodation_sharing_preview($shared),'stay_sharing_not_enabled'),'unit overrides company sharing policy');
$rateMeta['_abk_accommodation_sharing_policy_v1']=array_replace($policy,['unmatched_policy'=>'offer_private_requote']);$q=abk_accommodation_sharing_preview($shared);ck($q['policy']['source']==='rate'&&$q['unmatched_policy']==='offer_private_requote'&&!$q['single_supplement_applied'],'rate override requests new private quote, never automatic surcharge');
$rateMeta['_abk_accommodation_sharing_policy_v1']['matching_rules']=['unknown'];ck(err(abk_accommodation_sharing_preview($shared),'stay_sharing_policy_invalid'),'unrecognized matching rule denied');
$rateMeta['_abk_accommodation_sharing_policy_v1']=array_replace($policy,['unmatched_policy'=>'company_absorbs_difference']);
$rateMeta['_abk_shared_rate_offer_v1']['target_occupancy']=3;$shared['sharing']['target_occupancy']=3;$shared['adults']=2;
$q=abk_accommodation_sharing_preview($shared);ck(is_array($q)&&$q['shared_price_reference']===300.0&&$q['unfilled_places']===1&&$q['unmatched_policy']==='company_absorbs_difference','two travelers share triple unit with third pending');
$rateMeta['prop_max_adults']=2;ck(err(abk_accommodation_sharing_preview($shared),'stay_room_capacity_exceeded'),'target occupancy must fit actual unit capacity');$rateMeta['prop_max_adults']=4;
$GLOBALS['meta'][61]['prop_accommodation_schedule_mode']='sailing';$q=abk_accommodation_sharing_preview($shared);ck(is_array($q)&&$q['shared_price_reference']===300.0&&!$q['inventory_hold_authorized'],'same shared place contract works for cabin sailing schedule');
$bad=$shared;$bad['checkout']='2027-08-19';ck(err(abk_accommodation_sharing_preview($bad),'stay_sailing_departure_unavailable_or_ambiguous'),'shared cabin must use actual sailing dates');
// Anonymized candidate review, not persisted consent or actual allocation.
$rateMeta['_abk_shared_rate_offer_v1']['target_occupancy']=2;$shared['sharing']['target_occupancy']=2;$shared['adults']=1;
$preview=abk_accommodation_sharing_preview($shared);
$left=['booking_ref'=>'fixture-A','departure_ref'=>'fixture-departure','stage_key'=>'cairo','preview'=>$preview,'rule_reviews'=>[]];
$right=array_replace($left,['booking_ref'=>'fixture-B']);
$q=abk_sharing_compatibility_preview($left,$right);ck($q['state']==='review_required'&&count($q['pending_rules'])===3,'unreviewed preferences require review');
$left['rule_reviews']=$right['rule_reviews']=array_fill_keys($policy['matching_rules'],'compatible');
$q=abk_sharing_compatibility_preview($left,$right);ck($q['state']==='candidate_compatible_preview'&&$q['combined_declared_adults']===2&&$q['remaining_places']===0,'two consenting candidate previews fit one double unit');
ck(!$q['matching_verified']&&!$q['allocation_authorized']&&!$q['consent_verified']&&!$q['inventory_hold_authorized']&&!$q['checkout_ready'],'compatibility never grants booking authority');
$bad=$right;$bad['rule_reviews']['traveler_preferences']='incompatible';ck(in_array('incompatible_rule:traveler_preferences',abk_sharing_compatibility_preview($left,$bad)['blockers'],true),'one-sided refusal blocks compatibility');
$bad=$right;$bad['booking_ref']=$left['booking_ref'];ck(in_array('same_booking_not_stranger_match',abk_sharing_compatibility_preview($left,$bad)['blockers'],true),'same booking not treated as stranger');
$bad=$right;$bad['departure_ref']='other-departure';ck(in_array('different_departure_ref',abk_sharing_compatibility_preview($left,$bad)['blockers'],true),'different departure incompatible');
$bad=$right;$bad['stage_key']='luxor';ck(in_array('different_stage_key',abk_sharing_compatibility_preview($left,$bad)['blockers'],true),'different stage incompatible');
$bad=$right;$bad['preview']['consent_declared']=false;ck(err(abk_sharing_compatibility_preview($left,$bad),'sharing_candidate_preview_invalid'),'missing declared consent denied');
$bad=$right;$bad['preview']['shared_price_reference']=1;ck(err(abk_sharing_compatibility_preview($left,$bad),'sharing_candidate_preview_changed'),'accidentally changed preview rejected');
$bad=$right;$bad['rule_reviews']['unknown']='compatible';ck(err(abk_sharing_compatibility_preview($left,$bad),'sharing_candidate_review_invalid'),'unknown rule review denied');
$rateMeta['_abk_shared_rate_offer_v1']['target_occupancy']=3;$shared['sharing']['target_occupancy']=3;$shared['adults']=2;
$left['preview']=$right['preview']=abk_accommodation_sharing_preview($shared);$q=abk_sharing_compatibility_preview($left,$right);ck(in_array('capacity_exceeded',$q['blockers'],true),'four travelers cannot share three places');
$shared['adults']=1;$right['preview']=abk_accommodation_sharing_preview($shared);$q=abk_sharing_compatibility_preview($left,$right);ck($q['state']==='candidate_compatible_preview'&&$q['remaining_places']===0,'two plus one in shared triple cabin');
// Group plan: re-resolve current native offers and assess every pair.
$shared['adults']=1;$shared['sharing']['target_occupancy']=3;
$preview=abk_accommodation_sharing_preview($shared);
$members=[];foreach(['fixture-A','fixture-B','fixture-C'] as $ref)$members[]=['state'=>'active','candidate'=>array_replace($left,['booking_ref'=>$ref,'preview'=>$preview,'rule_reviews'=>[]])];
$review=array_fill_keys($policy['matching_rules'],'compatible');
$pair=static fn($a,$b)=>['left_ref'=>$a,'right_ref'=>$b,'left_reviews'=>$review,'right_reviews'=>$review];
$pairs=[$pair('fixture-A','fixture-B'),$pair('fixture-A','fixture-C'),$pair('fixture-B','fixture-C')];
$q=abk_sharing_group_plan($members,$pairs);ck(is_array($q)&&$q['state']==='candidate_group_full'&&$q['remaining_places']===0&&$q['declared_adults']===3,'three independent bookings fill a triple accommodation unit');
ck(!$q['matching_verified']&&!$q['inventory_hold_authorized']&&!$q['allocation_authorized']&&!$q['checkout_ready'],'group plan is never a confirmed allocation');
$copy=$pairs;array_pop($copy);$r=abk_sharing_group_plan($members,$copy);ck($r['state']==='review_required'&&in_array('pair_review_missing',$r['pending_rules'],true),'each pair has distinct bilateral review');
$copy=$pairs;$copy[2]['left_reviews']['traveler_preferences']='incompatible';ck(abk_sharing_group_plan($members,$copy)['state']==='revalidation_required','one incompatible pair prevents entire group allocation');
$copy=$members;$copy[2]['state']='withdrawn';$r=abk_sharing_group_plan($copy,[$pairs[0]]);ck($r['state']==='waiting_for_match'&&$r['remaining_places']===1&&$r['withdrawn_request_count']===1,'withdrawal reopens one place without changing traveler count in other bookings');
$r=abk_sharing_group_plan($copy,[$pairs[0]],true);ck($r['state']==='unmatched_policy_review'&&$r['unmatched_action_candidate']==='review_company_cost_difference'&&!$r['single_supplement_applied'],'closed matching window proposes company policy review without charge');
$solo=[$members[0]];ck(abk_sharing_group_plan($solo,[])['remaining_places']===2,'solo request waits without inventing a companion');
$solo[0]['state']='withdrawn';ck(abk_sharing_group_plan($solo,[])['state']==='no_active_requests','all withdrawn requests close proposed group');
$copy=$members;$copy[]=$members[0];ck(err(abk_sharing_group_plan($copy,$pairs),'sharing_group_duplicate_booking'),'same booking cannot fill two places');
$copy=$pairs;$copy[]=$pair('fixture-B','fixture-A');ck(err(abk_sharing_group_plan($members,$copy),'sharing_group_pair_duplicate'),'reversed duplicate pair denied');
$copy=$members;$copy[]=['state'=>'active','candidate'=>array_replace($members[0]['candidate'],['booking_ref'=>'fixture-D'])];$r=abk_sharing_group_plan($copy,$pairs);ck(in_array('group_capacity_exceeded',$r['blockers'],true),'aggregate capacity enforced beyond pair capacity');
$rateMeta['base_amount']=55;$r=abk_sharing_group_plan($members,$pairs);ck(in_array('active_offer_changed',$r['blockers'],true)&&$r['state']==='revalidation_required','current native rate changes invalidate old group plan');$rateMeta['base_amount']=50;
$rateMeta['_abk_accommodation_sharing_policy_v1']=array_replace($policy,['unmatched_policy'=>'offer_private_requote']);
$solo=[['state'=>'active','candidate'=>array_replace($members[0]['candidate'],['preview'=>abk_accommodation_sharing_preview($shared)])]];
$r=abk_sharing_group_plan($solo,[],true);ck($r['unmatched_action_candidate']==='prepare_new_private_quote_for_consent'&&!$r['single_supplement_applied'],'private requote candidate never an automatic supplement');
$rateMeta['_abk_accommodation_sharing_policy_v1']=$policy;
$solo[0]['candidate']['preview']=abk_accommodation_sharing_preview($shared);
$r=abk_sharing_group_plan($solo,[],true);ck($r['unmatched_action_candidate']==='review_waiting_window','explicit wait policy remains wait review');
// Selling references remain distinct from supplier costs and payable amounts.
foreach($members as &$m)$m['candidate']['preview']=abk_accommodation_sharing_preview($shared);unset($m);
$q=abk_sharing_member_price_preview($members,$pairs);
ck(is_array($q)&&$q['group_selling_reference_minor']===45000&&count($q['member_references'])===3&&$q['required_physical_units']===1,'three separate requests compose three selling references for one cabin');
ck($q['member_references'][0]['selling_reference_minor']===15000&&$q['member_references'][0]['payable_amount_minor']===null,'individual fare retained without payment authorization');
ck($q['supplier_cost_minor']===null&&$q['profit_minor']===null&&!$q['supplier_cost_verified']&&!$q['rate_generation_ready'],'selling reference never treated as supplier cost or profit');
$copy=$members;$copy[2]['state']='withdrawn';
$q=abk_sharing_member_price_preview($copy,[$pairs[0]]);
ck($q['group_selling_reference_minor']===30000&&$q['unfilled_place_reference_minor']===15000&&$q['member_references'][0]['selling_reference_minor']===15000&&!$q['single_supplement_applied'],'withdrawal preserves other selling references without supplement');
$q=abk_sharing_member_price_preview([$members[0]],[],true);
ck($q['group_selling_reference_minor']===15000&&$q['unfilled_place_reference_minor']===30000&&$q['unmatched_action_candidate']==='review_waiting_window','vacancy is potential selling reference not automatic charge');
$q=abk_sharing_member_price_preview($members,[]);
ck($q['group_selling_reference_minor']===null&&$q['member_references']===[],'unreviewed groups do not compose selling references');
$copy=$members;$copy[0]['candidate']['preview']['shared_price_reference']=1;
ck(err(abk_sharing_member_price_preview($copy,$pairs),'sharing_candidate_preview_changed'),'tampered member reference refused');
$rateMeta['mad4b_rate_price_kind_v1']='cost';
ck(err(abk_accommodation_sharing_preview($shared),'stay_shared_supplier_cost_not_sellable'),'supplier cost Rate cannot become shared selling offer');
$q=abk_sharing_member_price_preview($members,$pairs);
ck($q['state']==='revalidation_required'&&$q['group_selling_reference_minor']===null,'changed rate role invalidates group selling reference');
unset($rateMeta['mad4b_rate_price_kind_v1']);
$rateMeta['base_amount']=55;$q=abk_sharing_member_price_preview($members,$pairs);
ck($q['state']==='revalidation_required'&&$q['member_references']===[],'price change requires fresh member preview');$rateMeta['base_amount']=50;
$two=$members[0];$shared['adults']=2;$two['candidate']['preview']=abk_accommodation_sharing_preview($shared);$shared['adults']=1;
$q=abk_sharing_member_price_preview([$two,$members[1]],[$pairs[0]]);
ck($q['group_selling_reference_minor']===45000&&$q['member_references'][0]['selling_reference_minor']===30000&&$q['member_references'][1]['selling_reference_minor']===15000,'2 plus 1 independent bookings retain their own traveler totals');
// Group stock must consume one physical unit, regardless of booking count.
foreach($members as &$m)$m['candidate']['preview']=abk_accommodation_sharing_preview($shared);unset($m);
$rateMeta['prop_inventory_policy']='allotment';
$GLOBALS['meta'][71]['unit_sailing_allotments']=[['unit_related_rate_id'=>81,'unit_departure_date'=>'2027-08-15','unit_allotment'=>1,'unit_sold'=>0,'unit_held'=>0]];
$q=abk_sharing_group_stock_preview($members,$pairs);
ck($q['stock_status']==='one_unit_stock_shadow_available'&&$q['required_physical_units']===1&&$q['requested_places']===3&&$q['native_stock_receipt']['requested_cabins']===1,'three separate bookings require one available cabin');
ck(!$q['allocation_authorized']&&!$q['inventory_hold_authorized']&&!$q['checkout_ready'],'stock observation never authorizes hold');
$copy=$members;$copy[2]['state']='withdrawn';$q=abk_sharing_group_stock_preview($copy,[$pairs[0]]);
ck($q['required_physical_units']===1&&$q['remaining_places_in_candidate_unit']===1&&$q['requested_places']===2,'withdrawal leaves one place in proposed unit, not one extra physical unit');
$GLOBALS['meta'][71]['unit_sailing_allotments'][0]['unit_sold']=1;$q=abk_sharing_group_stock_preview($members,$pairs);
ck($q['stock_status']==='unit_stock_unavailable'&&$q['native_stock_receipt']===null,'sold out sailing cabin not available');
$GLOBALS['meta'][71]['unit_sailing_allotments'][0]['unit_sold']=0;
$GLOBALS['meta'][71]['unit_sailing_allotments'][]=$GLOBALS['meta'][71]['unit_sailing_allotments'][0];
$q=abk_sharing_group_stock_preview($members,$pairs);ck($q['stock_status']==='unit_stock_unverified'&&$q['stock_issue']==='stay_sailing_cabin_allotment_missing_or_ambiguous','duplicate sailing stock is not counted');
array_pop($GLOBALS['meta'][71]['unit_sailing_allotments']);
$rateMeta['prop_inventory_policy']='on_request';ck(abk_sharing_group_stock_preview($members,$pairs)['stock_status']==='on_request_unconfirmed','on request kept separate from available');
$rateMeta['prop_inventory_policy']='allotment';
$GLOBALS['meta'][61]['prop_accommodation_schedule_mode']='overnight';
$GLOBALS['meta'][71]['unit_inventory_calendar']=array_fill_keys(['2027-08-15','2027-08-16','2027-08-17'],['allotment'=>1,'sold'=>0,'held'=>0]);
$q=abk_sharing_group_stock_preview($members,$pairs);ck($q['stock_status']==='one_unit_stock_shadow_available'&&$q['native_stock_receipt']['requested_rooms']===1&&$q['native_stock_receipt']['nights']===3,'same group uses one hotel room per night');
$GLOBALS['meta'][71]['unit_inventory_calendar']['2027-08-16']['held']=1;
ck(abk_sharing_group_stock_preview($members,$pairs)['stock_status']==='unit_stock_unavailable','one unavailable hotel night blocks stock preview');
$GLOBALS['meta'][71]['unit_inventory_calendar']['2027-08-16']['held']=0;
$q=abk_sharing_group_stock_preview($members,[]);ck($q['stock_status']==='group_not_ready'&&$q['required_physical_units']===null,'unreviewed pairs do not qualify stock check');
$GLOBALS['meta'][61]['prop_accommodation_schedule_mode']='sailing';
// Real sharing source provider, synthetic original request context and stage plan.
require $p.'commerce-composition/includes/RequestSharingProjection.php';
$cls=\Commerce\Composition\RequestSharingProjection::class;
$fields=['mode'=>'stay_mode','consent'=>'share_consent','stage'=>'stay_stage','rate'=>'stay_rate','target_occupancy'=>'share_places'];
$binding=['schema'=>1,'form_id'=>91,'fields'=>$fields];
$schema=['fields'=>[]];foreach($fields as $key=>$name)$schema['fields'][]=['element'=>in_array($key,['rate','target_occupancy'],true)?'input_number':'input_radio','attributes'=>['name'=>$name]];
ck($cls::validateFormFields($binding,$schema)===true,'explicit mapped native sharing fields');
$GLOBALS['meta'][31]['_commerce_shared_accommodation_fields_v1']=$binding;
$sharedData=['stay_mode'=>'shared','share_consent'=>'shared_opt_in','stay_stage'=>'cairo','stay_rate'=>'81','share_places'=>'3'];
ck($cls::paymentBlocker(31,91,$sharedData)==='advance_shared_accommodation_review_required','shared choice does not authorize ordinary advance');
ck($cls::paymentBlocker(31,91,['stay_mode'=>'private','share_consent'=>'shared_opt_in'])==='advance_shared_accommodation_review_required','contradictory private choice cannot hide sharing opt in');
ck($cls::paymentBlocker(31,91,[])==='advance_sharing_choice_unverified','missing choice on sharing mapped Rate fails closed');
ck($cls::paymentBlocker(31,91,['stay_mode'=>'private','stay_rate'=>'81'])==='advance_sharing_choice_unverified','private choice with shared offer is ambiguous');
ck($cls::paymentBlocker(31,91,['stay_mode'=>'private'])===null,'explicit private choice preserves ordinary payment checks');
ck($cls::paymentBlocker(31,91,['stay_mode'=>'same_booking','share_consent'=>'no'])===null,'same booking stays on ordinary payment path');
ck($cls::paymentBlocker(31,92,$sharedData)==='advance_sharing_mapping_unverified','different form cannot reuse sharing mapping');
ck($cls::paymentBlocker(32,91,[])===null,'unmapped Rate retains existing behavior');
$badMapping=$binding;$badMapping['fields']['consent']=$badMapping['fields']['mode'];$GLOBALS['meta'][31]['_commerce_shared_accommodation_fields_v1']=$badMapping;
ck($cls::paymentBlocker(31,91,$sharedData)==='advance_sharing_mapping_unverified','ambiguous duplicate field binding denied');
unset($GLOBALS['meta'][31]['_commerce_shared_accommodation_fields_v1']);

$bad=$schema;$bad['fields'][]=$schema['fields'][0];ck(err($cls::validateFormFields($binding,$bad),'sharing_request_form_field_changed'),'duplicate form field fails closed');
$counts=['adults'=>'n_adults','children'=>'n_children','infants'=>'n_infants'];
$ctx=['source_id'=>11,'rate_id'=>31,'intent'=>['tour_id'=>11,'rate_id'=>31,'source_form_id'=>91,'checkout_ready'=>false,'accommodation_applicable'=>true,'travel_date'=>'2027-08-13'],'data'=>['stay_mode'=>'shared','share_consent'=>'shared_opt_in','stay_stage'=>'cairo','stay_rate'=>'81','share_places'=>'3','n_adults'=>'1','n_children'=>'0','n_infants'=>'0','email'=>'fixture@example.invalid']];
$plan=['tour_id'=>11,'rate_id'=>31,'mode'=>'multi_stage','stages'=>[['key'=>'cairo','traveler_group'=>'all','day_offset'=>2,'nights'=>3,'properties'=>[61]]]];
$q=$cls::project($ctx,91,$binding,$counts,$plan);ck(is_array($q)&&$q['preview']['checkin']==='2027-08-15'&&$q['preview']['checkout']==='2027-08-18'&&$q['preview']['shared_price_reference']===150.0,'source request dates derived from native stage and native shared rate');
ck(!$q['consent_verified']&&!$q['matching_verified']&&!$q['checkout_authority']&&!isset($q['data'],$q['email']),'projection does not disclose raw answers or authorize booking');
$bad=$ctx;$bad['data']['share_consent']='yes';ck(err($cls::project($bad,91,$binding,$counts,$plan),'sharing_request_not_opted_in'),'explicit saved consent choice required');
$bad=$ctx;$bad['data']['n_children']='1';ck(err($cls::project($bad,91,$binding,$counts,$plan),'sharing_request_adult_only'),'minor party not admitted');
$bad=$plan;$bad['stages'][0]['properties']=[62];ck(err($cls::project($ctx,91,$binding,$counts,$bad),'sharing_request_property_not_in_stage'),'stage property mismatch denied');
$bad=$plan;$bad['stages'][0]['traveler_group']='other';ck(err($cls::project($ctx,91,$binding,$counts,$bad),'sharing_request_stage_unlinked_or_split_party'),'split party requires separate allocation');
$bad=$ctx;$bad['intent']['rate_id']=32;ck(err($cls::project($bad,91,$binding,$counts,$plan),'sharing_request_context_invalid'),'sealed source rate mismatch denied');
$bad=$ctx;unset($bad['data']['n_infants']);ck(err($cls::project($bad,91,$binding,$counts,$plan),'sharing_request_party_invalid'),'missing infant count never inferred zero');
// Actual WordPress admin renderer and native one-place price provider.
function current_user_can($cap,...$args){return !in_array($args[0]??$cap,$GLOBALS['sim_denied']??[],true);}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function esc_attr($v){return esc_html($v);}
function __($v,$domain=''){return $v;}
function esc_html__($v,$domain=''){return esc_html($v);}
require $p.'accommodation-booking-core/includes/124-sharing-simulator-admin.php';
$sim=abk_sharing_simulator_source(81,'2027-08-15','2027-08-18');
ck(is_array($sim)&&$sim['capacity']===3&&$sim['perPlaceMinor']===15000&&$sim['currency']==='USD','admin simulator native shared source and capacity');
$GLOBALS['sim_denied']=['manage_options'];ck(err(abk_sharing_simulator_source(81,'2027-08-15','2027-08-18'),'sharing_simulator_access_denied'),'admin simulator permission required');
$GLOBALS['sim_denied']=[71];ck(err(abk_sharing_simulator_source(81,'2027-08-15','2027-08-18'),'sharing_simulator_access_denied'),'admin simulator unit permission required');
$GLOBALS['sim_denied']=[];
ck(err(abk_sharing_simulator_source(81,'2027-08-15','2027-08-19'),'stay_sailing_departure_unavailable_or_ambiguous'),'admin simulator uses native sailing dates');
$rateMeta['base_amount']=55;ck(err(abk_sharing_simulator_source(81,'2027-08-15','2027-08-18'),'stay_shared_rate_offer_changed'),'admin simulator rejects stale price marker');$rateMeta['base_amount']=50;
ob_start();abk_sharing_simulator_panel($sim);$html=ob_get_clean();
ck(substr_count($html,'type="radio"')===3&&str_contains($html,'aria-live="polite"')&&str_contains($html,'data-abk-simulator'),'native rendered panel with accessible occupancy controls');
if(getenv('ABK_SIMULATOR_RENDER'))echo "SIMULATOR_HTML_BEGIN".PHP_EOL.$html.PHP_EOL."SIMULATOR_HTML_END".PHP_EOL;
unset($rateMeta['_abk_shared_rate_offer_v1'],$rateMeta['_abk_accommodation_sharing_policy_v1'],$GLOBALS['meta'][71]['_abk_accommodation_sharing_policy_v1']);$rateMeta['prop_price_unit']='per_cabin_night';$rateMeta['base_amount']=100;$onePrivate=array_replace($fixed,['adults'=>1,'room_occupancy'=>[['adults'=>1,'children'=>0]]]);ck(abk_accommodation_shadow_quote($onePrivate)['total']===300.0,'private sole use retains native whole-unit price');
$GLOBALS['opts']['mad4b_age_occupancy_policy_global_v1']['bands'][2]['id']='child';ck(err(MAD4B_Age_Occupancy_Registry::policy(),'age_band_duplicate_id'),'duplicate band identity rejected');

function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower($s));}
function wp_has_ability($n){return isset($GLOBALS['registered_abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['registered_abilities'][$n]??null;}
function wp_register_ability($n,$d){$GLOBALS['registered_abilities'][$n]=new class($d){
 function __construct(private array $d){}function get_meta(){return $this->d['meta'];}function get_category(){return $this->d['category'];}
 function get_input_schema(){return $this->d['input_schema'];}function get_label(){return $this->d['label'];}function get_description(){return $this->d['description'];}
 function execute($i){return ($this->d['execute_callback'])($i);}
};}
require_once $p.'accommodation-booking-core/includes/147-native-abilities.php';
require_once $p.'mad4b-site-control-plane/includes/class-mad4b-scp-ability-contract-inspector.php';
abk_native_register_abilities();
ck(count($GLOBALS['registered_abilities'])===10,'ten callable read capabilities registered in native ability registry fixture');
foreach($GLOBALS['registered_abilities'] as $name=>$ability){
 $d=MAD4B_SCP_Ability_Contract_Inspector::inspect($name);
 ck(is_array($d)&&$d['lane']==='read'&&$d['execution_eligible']&&$ability->get_meta()['show_in_rest']===true,'existing catalog inspector admits '.$name.' as read');
}
abk_native_register_abilities();ck(count($GLOBALS['registered_abilities'])===10,'idempotent native registration');
$inv=wp_get_ability('mad4b/accommodation-inventory-read');
$ii=['unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-18','rooms'=>1];
$GLOBALS['meta'][71]['unit_inventory_calendar']=$calendar;
ck($inv->execute($ii)===abk_stay_inventory_check(71,$ii['checkin'],$ii['checkout'],1),'registered callback reuses actual native inventory result');
$GLOBALS['sim_denied']=[71];ck(err($inv->execute($ii),'accommodation_operation_denied'),'entity permission enforced by registered callback');
$GLOBALS['sim_denied']=['manage_options'];ck(err($inv->execute($ii),'accommodation_operation_denied'),'actor permission enforced by registered callback');
$GLOBALS['sim_denied']=[];
ck(err($inv->execute($ii+['company_id'=>123]),'accommodation_operation_input_invalid'),'unknown parameters rejected');
ck(err($inv->execute(array_replace($ii,['rooms'=>true])),'accommodation_operation_input_invalid'),'boolean count rejected');
ck(err(abk_native_read_execute('member-transfer',$ii),'accommodation_operation_unavailable'),'unapproved write not registered');
echo 'NATIVE_ACCOMMODATION_CONTRACT: PASS '.$n.PHP_EOL;
