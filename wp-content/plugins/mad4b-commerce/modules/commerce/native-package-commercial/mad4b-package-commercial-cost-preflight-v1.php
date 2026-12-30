<?php
/**
 * Plugin Name: MAD4B Package Commercial Cost Preflight
 * Version: 1.0.2
 * Description: Read-only complete-stage Cost Composition gap ledger; never promotes indicative Property References or historical Tour Rates into a sale price.
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Package_Commercial_Cost_Preflight_V1',false)){
final class MAD4B_Package_Commercial_Cost_Preflight_V1 {
    public const CONTRACT='mad4b.package-commercial-cost-preflight.v1';
    /** Pure stage-key join. No draft/selling Rate or supplier signature inferred. */
    public static function join(array $planStages,array $hotelPreview,array $savedBindings=[]):array {
        $lookup=[];$invalid=[];
        if(($hotelPreview['status']??'')==='duplicate_stage_keys_review_required')$invalid[]='hotel_preview_duplicate_stage_keys';
        foreach((array)($hotelPreview['stages']??[]) as $h){
            if(!is_array($h)){$invalid[]='invalid_hotel_preview_row';continue;}
            $key=(string)($h['stage_key']??'');
            if(!$key || isset($lookup[$key])){$invalid[]='duplicate_or_missing_hotel_preview_key';continue;}
            $lookup[$key]=$h;
        }
        $bindings=[];
        foreach($savedBindings as $b){
            if(!is_array($b)){$invalid[]='invalid_binding_row';continue;}
            $key=(string)($b['stage_key']??'');
            if(!$key || isset($bindings[$key])){$invalid[]='duplicate_or_missing_binding_key';continue;}
            $bindings[$key]=$b;
        }
        $rows=[];$seen=[];$subtotals=[];$costed=0;
        foreach($planStages as $p){
            if(!is_array($p)){$invalid[]='invalid_plan_stage';continue;}
            $key=(string)($p['stage_key']??'');
            if(!$key || isset($seen[$key])){$invalid[]='duplicate_or_missing_stage_key';continue;}
            $seen[$key]=true;
            $kind=(string)($p['lodging_kind']??'');
            $row=['stage_key'=>$key,'kind'=>$kind,'destination'=>$p['destination_key']??null,
                'nights'=>(int)($p['nights']??0),'source'=>'none',
                'pricing_property_id'=>null,'cost_rate_id'=>null,
                'reference_cost'=>null,'currency'=>null,
                'rate_ready'=>false,'supplier_receipt_qualified'=>false,
                'availability_confirmed'=>false,'commercial_sale_authorized'=>false,
                'missing'=>[]];
            $binding=$bindings[$key]??[];
            $receipt=$binding['supplier_cost_receipt']??null;
            $row['supplier_receipt_recorded']=is_array($receipt)&&
                ($receipt['status']??'')==='approved';
            // A recorded `status=approved` is not a cryptographic approval.
            // Cost Receipt Gate + signer must still admit each receipt.
            if(in_array($kind,['hotel','resort'],true)){
                $h=$lookup[$key]??null;
                if(!is_array($h)||($h['kind']??'')!==$kind||
                    (int)($h['nights']??0)!==$row['nights']){
                    $row['missing'][]='hotel_stage_preview_source_geometry_missing';
                }else{
                    $cost=$h['preliminary_cost']??null;
                    $auto=(int)($h['pricing_property_id']??0);
                    $rate=(int)($h['rate_id']??0);
                    $family=$h['family_room_reference']??null;
                    if(is_array($family)&&($family['status']??null)==='family_room_undated_acquisition_reference_only'&&($family['property_id']??null)===$auto&&$auto>0&&($family['unit_id']??null)===($h['selected_unit_id']??null)&&$family['unit_id']>0&&(int)($binding['selected_property_id']??0)===$auto&&in_array($family['unit_id'],array_map('intval',(array)($binding['bookable_unit_ids']??[])),true)&&is_numeric($family['reference_cost']??null)&&is_finite((float)$family['reference_cost'])&&$family['reference_cost']>0&&in_array($family['currency']??null,['USD','EGP','EUR','GBP'],true)&&($family['commercially_approved']??null)===false){
                        $row['pricing_property_id']=$auto;$row['source']=$family['status'];$row['reference_cost']=$family['reference_cost'];$row['currency']=$family['currency'];$row['family_room_reference']=$family;$row['family_room_trip_start_date']=$hotelPreview['start_date']??null;
                        $row['missing'][]='family_room_date_and_meal_scope_unverified';
                    }elseif($auto>0&&$rate>0&&is_numeric($cost)&&
                       is_finite((float)$cost)&&(float)$cost>0&&
                       ($h['commercially_approved']??null)===false){
                        $row['pricing_property_id']=$auto;
                        $row['cost_rate_id']=$rate;
                        $row['source']='dated_property_cost_reference_only';
                        $row['reference_cost']=round((float)$cost,2);
                        $row['currency']=$h['currency']??null;
                        $currency=$row['currency'];
                        if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency)||
                           (isset($hotelPreview['currency'])&&$hotelPreview['currency']!==$currency)){
                            $invalid[]='hotel_preview_currency_mismatch_or_missing';
                            $row['reference_cost']=null;
                            $row['missing'][]='qualified_currency_reference_missing';
                        }else{
                            $subtotals[$currency]=($subtotals[$currency]??0.0)+(float)$row['reference_cost'];
                            $costed++;
                        }
                    }else $row['missing'][]='qualified_dated_property_cost_reference_missing';
                }
                $row['missing'][]='signed_supplier_cost_receipt_and_allotment_required';
            }elseif($kind==='cruise'){
                $row['missing'][]='cruise_vessel_sailing_program_and_cost_receipt_required';
            }elseif($kind==='sleeper_train'){
                $row['missing'][]='sleeper_train_dated_route_class_and_cost_receipt_required';
            }else{
                $row['missing'][]='unknown_source_stage_kind_requires_component_provider';
            }
            $rows[]=$row;
        }
        foreach(array_keys($bindings) as $k)if(!isset($seen[$k]))$invalid[]='orphan_source_binding';
        foreach(array_keys($lookup) as $k)if(!isset($seen[$k]))$invalid[]='orphan_hotel_cost_preview';
        if(count($subtotals)>1)$invalid[]='mixed_currency_hotel_references_not_summable';
        $subtotals=array_map(static fn($amount)=>round($amount,2),$subtotals);
        return ['stages'=>$rows,'source_errors'=>array_values(array_unique($invalid)),
            'stage_count'=>count($rows),'hotel_costed_stage_count'=>$costed,
            'preliminary_hotel_reference_subtotal'=>count($subtotals)===1&&!$invalid?reset($subtotals):null,
            'preliminary_hotel_reference_subtotals_by_currency'=>$subtotals,
            'complete_qualified_stage_cost_minor'=>null,
            'all_stage_keys_covered'=>!$invalid&&count($rows)>0&&count($rows)===count($planStages),
            'all_supplier_receipts_qualified'=>false];
    }
    /** Selected non-hotel sources, with no inferred cabin allocation or commercial admission. */
    public static function nonHotelReference(int $tour,int $tier,array $stage,array $binding,array $hotel):array {
        $kind=$stage['lodging_kind']??'';$key=$stage['stage_key']??'';
        $out=['status'=>'nonhotel_source_selection_required','kind'=>$kind,'reference_cost'=>null,'currency'=>null,'commercially_approved'=>false,'schedule_confirmed'=>false,'inventory_confirmed'=>false];
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$tour)||($binding['stage_key']??null)!==$key||($binding['lodging_kind']??null)!==$kind)return $out;
        $g='MAD4B_Generic_Cost_Composition_V1';if(!class_exists($g,false))return array_replace($out,['status'=>'composition_provider_missing']);
        $nights=$g::number($stage['nights']??null,1,30);$day=$g::number($stage['source_day_start']??null,1,366);
        $start=$hotel['start_date']??null;
        if(!$nights||!$day||!is_string($start)||!class_exists('MAD4B_Transport_Cost_Bridge_V1',false))return array_replace($out,['status'=>'nonhotel_service_date_required']);
        $date=MAD4B_Transport_Cost_Bridge_V1::stage_date($start,$day-1);if(is_wp_error($date)||$date==='')return array_replace($out,['status'=>'nonhotel_service_date_required']);
        $out['service_date']=$date;$out['nights']=$nights;
        if($kind==='sleeper_train'){
            $id=$g::number($binding['selected_train_id']??null,1,999999999);
            if(!$id||$nights!==1||get_post_type($id)!=='transportations'||get_post_status($id)!=='publish'||!current_user_can('edit_post',$id)||!class_exists('MAD4B_Package_Stage_Sourcing_V1',false))return $out;
            $discovery=MAD4B_Package_Stage_Sourcing_V1::inspect($tour,$stage,$tier);
            $matches=array_values(array_filter((array)($discovery['train_candidates']??[]),static fn($c)=>($c['id']??null)===$id&&!empty($c['proposed_travel_segment'])&&empty($c['proposed_segment_ambiguous'])&&empty($c['native_terminal_needs_schedule_revalidation'])));
            if(count($matches)!==1)return array_replace($out,['status'=>'sleeper_train_segment_review_required']);
            $out['train_id']=$id;$out['segment']=$matches[0]['proposed_travel_segment'];$out['cabin_class']=$binding['selected_train_cabin_class']??null;
            $out['status']='sleeper_train_dated_segment_cost_required';
            if(class_exists('MAD4B_Transport_Start_Price_Roles_V1',false)&&MAD4B_Transport_Start_Price_Roles_V1::canEdit($id)){
                $p=MAD4B_Transport_Start_Price_Roles_V1::inspect($id);
                $out['planning_unit_reference']=['source'=>$p['planning_cost_source'],'amount'=>$p['planning_cost_amount'],'currency'=>$p['planning_cost_currency'],'unit'=>$p['planning_cost_unit']];
            }
            $party=$g::context($hotel);
            if($party['children']===null||$party['infants']===null||!$party['adults'])return array_replace($out,['status'=>'rail_party_cabin_policy_required']);
            $minors=($party['children']||$party['infants'])?['children'=>$party['children'],'infants'=>$party['infants'],'scenario'=>$hotel['rail_age_allocation']??[]]:[];
            if($minors&&empty($minors['scenario']))return array_replace($out,['status'=>'rail_party_cabin_policy_required']);
            if(!in_array($out['cabin_class'],['Standard','Elite'],true))return array_replace($out,['status'=>'rail_cabin_class_required']);
            $cost=MAD4B_Transport_Cost_Bridge_V1::rail_cost_reference($id,(int)$out['segment']['boarding_station_id'],(int)$out['segment']['arrival_station_id'],$out['cabin_class'],$date,$party['adults'],$g::number($hotel['rail_cabins']??null,1,30),$minors);
            if(is_wp_error($cost))return array_replace($out,['status'=>$cost->get_error_code()]);
            return array_replace($out,$cost); // General unit reference remains separate.

        }
        if($kind!=='cruise')return $out;
        $id=$g::number($binding['selected_vessel_id']??null,1,999999999);$unit=$g::number($binding['selected_cabin_unit_id']??0,0,999999999);
        $program=$binding['cruise_program']??[];$term=$g::number($program['program_term_id_en']??null,1,999999999);
        $from=$program['route_from']??null;$to=$program['route_to']??null;
        if(!$id||$unit===null||!$term||!is_string($from)||!is_string($to)||$from===''||$to===''||empty($program['source_first_and_last_days_direction_checked'])||!current_user_can('edit_post',$id)||($unit&&!current_user_can('edit_post',$unit))||!class_exists('MAD4B_Property_Cruise_Runs_V1',false)||!class_exists('MAD4B_Cruise_Price_Source_Fallback_V1',false))return $out;
        if(!MAD4B_Property_Cruise_Runs_V1::isCruise($id)||get_post_status($id)!=='publish')return array_replace($out,['status'=>'cruise_vessel_unavailable']);
        if(($program['vessel_id']??0)&& (int)$program['vessel_id']!==$id)return array_replace($out,['status'=>'cruise_program_vessel_mismatch']);
        if(($program['cabin_unit_id']??0)&& (int)$program['cabin_unit_id']!==$unit)return array_replace($out,['status'=>'cruise_program_cabin_mismatch']);
        $levels=wp_get_object_terms($id,'package_levels',['fields'=>'ids']);
        if(!$tier||is_wp_error($levels)||!in_array($tier,array_map('intval',(array)$levels),true))return array_replace($out,['status'=>'cruise_tier_assignment_required']);
        $raw=get_term_meta($term,'program_itinerary',true);$expected=is_array($raw)?count($raw)-1:0;
        if(class_exists('MAD4B_Cruise_Program_Composer_V1',false)){$definition=MAD4B_Cruise_Program_Composer_V1::definition($term);if(is_array($definition)&&!empty($definition['expected_nights']))$expected=(int)$definition['expected_nights'];}
        if($expected!==$nights||!get_term($term,'programs') instanceof WP_Term)return array_replace($out,['status'=>'cruise_program_duration_mismatch']);
        $sailing=MAD4B_Property_Cruise_Runs_V1::sailings($id,$term,$date,['from'=>$from,'to'=>$to,'variant'=>$program['route_variant']??'']);
        $matches=(array)($sailing['matches']??[]);
        $out['schedule_status']=$sailing['status']??'unknown';$out['schedule_confirmed']=count($matches)===1&&($matches[0]['operator_schedule_status']??'')==='operator_confirmed'&&!empty($matches[0]['operator_evidence_present'])&&empty($matches[0]['exceptions']['issues']);
        $out['vessel_id']=$id;$out['cabin_unit_id']=$unit?:null;$out['program_id']=$term;
        $party=$g::context(array_replace($hotel,['date'=>$start,'nights'=>$nights]));
        if(!$party['adults']||$party['adults']>20||$party['children']===null||$party['infants']===null)return array_replace($out,['status'=>'cruise_party_cabin_policy_required']);
        $mixed=$party['children']>0||$party['infants']>0;
        // Dated native cost Rates are independent of the existing retail fallback. Start with one exact adult cabin.
        $dated=null;
        if(!$mixed&&$unit&&is_callable(['MAD4B_Stay_Layered_Pricing_V1','datedUnitCost'])){
            $cabins=$g::number($hotel['cruise_cabins']??null,1,30);
            if($cabins===1){
                $dated=MAD4B_Stay_Layered_Pricing_V1::datedUnitCost($id,$unit,$date,$nights,$party['adults']);
                if(is_wp_error($dated))return array_replace($out,['status'=>$dated->get_error_code()]);
            }
        }
        $price=$dated?[]:MAD4B_Cruise_Price_Source_Fallback_V1::preview($id,$date,$nights,$party['adults'],$unit);
        $cost=$dated??($price['cost_reference']??null);
        if(!is_array($cost)||($cost['price_kind']??null)!=='cost'||!in_array($cost['source']??null,['unit_direct','property_direct','unit_rate','property_rate'],true)||!in_array($cost['currency']??null,$g::CUR,true))return array_replace($out,['status'=>'cruise_explicit_acquisition_cost_missing']);
        $out['unit_reference']=array_intersect_key($cost,array_flip(['source','id','amount','currency','price_unit','source_contract']));
        $basis=$cost['price_unit']??null;$allocation=null;
        if($basis==='per_cabin_night'){
            $cabins=$g::number($hotel['cruise_cabins']??null,1,30);
            if(!$unit||!in_array($cost['source'],['unit_direct','unit_rate','property_rate'],true)||!$cabins||!function_exists('abk_meta'))return array_replace($out,['status'=>'cruise_explicit_cabin_or_trip_basis_required']);
            $capacity=$g::number(abk_meta($unit,'max_occupancy'),1,60);
            if(!$capacity)return array_replace($out,['status'=>'cruise_cabin_capacity_required']);
            $allocation=$mixed?$g::mixedStayAllocation($id,$unit,0,$party,$cabins,$capacity,$date,(array)($hotel['cruise_age_allocation']??[])):$g::adultUnitAllocation($party['adults'],$cabins,$capacity);
            if(is_wp_error($allocation))return array_replace($out,['status'=>$allocation->get_error_code()]);
            $party['cabins']=$cabins;
            if($mixed){
                $out['unit_allocation']=$allocation;
                $savedCost=get_post_meta($unit,'_mad4b_direct_cost_v1',true);
                if(($cost['source_contract']??null)!=='mad4b.private-direct-acquisition-cost.v1'||!is_array($savedCost)||($savedCost['contract']??null)!=='mad4b.private-direct-acquisition-cost.v1'||($savedCost['minor_cost_treatment']??null)!=='included_in_unit_cost'||!is_string($savedCost['source_reference']??null)||trim($savedCost['source_reference'])==='')return array_replace($out,['status'=>'cruise_minor_acquisition_cost_policy_required']);
                $out['minor_cost_treatment']='included_in_unit_cost';
            }
        }elseif($mixed&&$basis==='per_person_night'){
            $cabins=$g::number($hotel['cruise_cabins']??null,1,30);$savedCost=$unit?get_post_meta($unit,'_mad4b_direct_cost_v1',true):null;
            if(!$unit||!$cabins||$cost['source']!=='unit_direct'||($cost['source_contract']??null)!=='mad4b.private-direct-acquisition-cost.v1'||!is_array($savedCost)||!function_exists('abk_meta'))return array_replace($out,['status'=>'cruise_party_cabin_policy_required']);
            $capacity=$g::number(abk_meta($unit,'max_occupancy'),1,60);if(!$capacity)return array_replace($out,['status'=>'cruise_cabin_capacity_required']);
            $scenario=(array)($hotel['cruise_age_allocation']??[]);$allocation=$g::mixedStayAllocation($id,$unit,0,$party,$cabins,$capacity,$date,$scenario);
            if(is_wp_error($allocation))return array_replace($out,['status'=>$allocation->get_error_code()]);
            $weighted=$g::supplierAgeCost($savedCost,$party,$allocation,$scenario,$nights,$date);
            if(is_wp_error($weighted))return array_replace($out,['status'=>$weighted->get_error_code(),'unit_allocation'=>$allocation]);
            return array_replace($out,$weighted,['status'=>'cruise_supplier_age_cost_reference_only','unit_allocation'=>$allocation,'meal_plan_verified'=>false,'date_coverage_verified'=>false]);
        }elseif($mixed)return array_replace($out,['status'=>'cruise_party_cabin_policy_required']);
        elseif($basis!=='per_person_night')return array_replace($out,['status'=>'cruise_explicit_cabin_or_trip_basis_required']);
        $qty=$g::quantity(['quantity_source'=>'basis'],$basis,$party);
        if(!$qty)return array_replace($out,['status'=>'cruise_party_cabin_policy_required']);
        $line=$g::line('cruise:'.$key,$cost['amount'],$cost['currency'],$qty,$cost['currency'],null);
        if(!is_int($line['source_total_minor']))return array_replace($out,['status'=>'cruise_cost_arithmetic_invalid']);
        $result=array_replace($out,['status'=>$dated?'cruise_dated_acquisition_reference_only':'cruise_undated_acquisition_reference_only','reference_cost'=>$line['source_total_minor']/100,'currency'=>$cost['currency'],'quantity'=>$qty,'price_unit'=>$basis,'unit_allocation'=>$allocation,'meal_plan_verified'=>false,'date_coverage_verified'=>$dated!==null]);
        if($dated)$result['dated_rate_evidence']=['rate_id'=>$dated['id'],'source'=>$dated['source'],'valid_from'=>$dated['valid_from'],'valid_to'=>$dated['valid_to'],'board_type'=>$dated['board_type'],'rate_board_matched'=>true,'raw_unit_amount'=>$dated['raw_unit_amount']];
        return $result;
    }
    /** Same occupancy as the hotel preview; only the selected rate's saved transport inputs. */
    public static function transportReference(int $tour,int $tier,int $rate,array $hotel,?int $bags=null):array {
        $out=['status'=>'transport_rate_selection_required','selected_tour_rate_id'=>$rate?:null,'cost_egp'=>null,'lines'=>[],'commercial_cost_approved'=>false,'whole_itinerary_covered'=>false];
        if(!$rate)return $out;
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$tour)||!current_user_can('edit_post',$rate)||get_post_type($rate)!=='tour-rates'||
           !class_exists('MAD4B_Transport_Native_Cost_Inheritance_V1',false)||MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'related_tour_id',true))!==$tour||MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'related_package_term_id',true))!==$tier){$out['status']='transport_rate_scope_mismatch';return $out;}
        if(!class_exists('MAD4B_Transport_Package_Workflow_V1',false)){$out['status']='transport_package_provider_unavailable';return $out;}
        $date=$hotel['start_date']??null;$party=['large_bags'=>$bags];
        foreach(['adults','children','infants'] as $key){if(!is_int($hotel[$key]??null)){$out['status']='transport_occupancy_required';return $out;}$party[$key]=$hotel[$key];}
        if(!is_string($date)||$date===''){$out['status']='transport_travel_date_required';return $out;}
        $quote=MAD4B_Transport_Package_Workflow_V1::selected_cost_preview($rate,$date,$party);
        if(is_wp_error($quote)){$out['status']=$quote->get_error_code();return $out;}
        return array_replace($out,['status'=>'selected_transport_cost_reference_only','cost_egp'=>$quote['total_selected_company_cost_egp'],'lines'=>$quote['lines'],'trip_start_date'=>$date,'party'=>$party,'saved_selection_coverage_verified'=>$quote['saved_selection_coverage_verified'],'selected_route_inputs'=>$quote['selected_route_inputs'],'receipt_sha256'=>$quote['receipt_sha256']]);
    }
    public static function referenceSubtotals(array $hotel,array $transport):array {
        $parts=[];if(empty($hotel['source_errors']))foreach((array)($hotel['preliminary_hotel_reference_subtotals_by_currency']??[]) as $currency=>$cost){if(in_array($currency,['EGP','USD','EUR','GBP'],true)&&is_numeric($cost)&&is_finite((float)$cost)&&$cost>0)$parts[$currency]['accommodation']=round((float)$cost,2);}
        if(($transport['status']??'')==='selected_transport_cost_reference_only'&&is_numeric($transport['cost_egp']??null)&&is_finite((float)$transport['cost_egp'])&&$transport['cost_egp']>0)$parts['EGP']['transportation']=round((float)$transport['cost_egp'],2);
        $out=[];foreach($parts as $currency=>$costs)$out[$currency]=['components'=>$costs,'partial_cost_reference_subtotal'=>round(array_sum($costs),2)];
        return ['by_currency'=>$out,'complete_package_cost'=>null,'margin_applied'=>false,'approved_price'=>null,'guide_alternatives_not_summed'=>true,'fx_applied'=>false,'full_itinerary_coverage_verified'=>false];
    }
    /** A legacy or absent transport provider must not turn a readiness review into a fatal error or zero-cost proof. */
    public static function transportCoverage(array $needs,array $reference):array {
        if(is_callable(['MAD4B_Package_Transport_Needs_V2','coverage']))return MAD4B_Package_Transport_Needs_V2::coverage($needs,$reference);
        return ['status'=>'transport_coverage_provider_unavailable','required_count'=>null,'matched_count'=>0,'matches'=>[],'blockers'=>['transport_coverage_provider_unavailable'],'unmatched_saved_stages'=>[],'declared_requirements_covered'=>false,'pickup_dropoff_confirmed'=>false,'commercially_approved'=>false];
    }
    public static function extendReport(array $report,int $tour,int $tier):array {
        $out=['contract'=>self::CONTRACT,'tour_id'=>$tour,'tier_id'=>$tier,
            'status'=>'source_stage_plan_unavailable','stage_count'=>0,
            'stage_costs_qualified'=>0,'hotel_costed_stage_count'=>0,
            'preliminary_hotel_reference_subtotal'=>null,
            'complete_supplier_cost_total'=>null,'approved_price'=>null,
            'new_tour_rate_ready'=>false,'form6_final_price_ready'=>false,
            'woo_advance_allowed_by_this_source'=>false,
            'no_legacy_tour_rate_cost_fallback'=>true,
            'no_property_assignment_written'=>true,
            'missing_groups'=>['source_stage_plan'],
            'stages'=>[],'source_errors'=>[]];
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$tour)){
            $out['status']='pricing_admin_permission_required';
            $report['commercial_cost_preflight']=$out;return $report;
        }
        $plan=get_post_meta($tour,'_mad4b_package_accommodation_source_plan_v1',true);
        $saved=get_post_meta($tour,'_mad4b_package_stay_verified_room_program_links_v1',true);
        if(!is_array($plan)||!is_array($plan['stages']??null)||
           !is_array($saved)||!is_array($saved['bindings']??null)||
           ($saved['schema']??'')!=='mad4b.package-stay-unit-program-bindings.v1'||
           (int)($saved['tour_id']??0)!==$tour){
            $report['commercial_cost_preflight']=$out;return $report;
        }
        $expected=hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        if(!hash_equals($expected,(string)($saved['source_plan_sha256']??''))){
            $out['status']='source_plan_bindings_stale';
            $out['source_errors'][]='source_digest_mismatch';
            $report['commercial_cost_preflight']=$out;return $report;
        }
        $hotel=(array)($report['hotel_cost_preview']??[]);
        if(($hotel['contract']??null)!=='mad4b.package-hotel-stage-cost-preview.v1'){
            $out['status']='original_hotel_cost_preview_missing';
            $report['commercial_cost_preflight']=$out;return $report;
        }
        foreach(['cruise_cabins','rail_cabins'] as $field){$raw=$_POST[$field]??'';$hotel[$field]=is_scalar($raw)&&$raw!==''?filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>30]]):null;}
        foreach(['cruise_age_allocation','rail_age_allocation'] as $field){$raw=$_POST[$field]??'';
        if(is_string($raw)&&strlen($raw)<=12000&&$raw!==''){$decoded=json_decode(wp_unslash($raw),true,16);if(is_array($decoded))$hotel[$field]=$decoded;}}
        $joined=self::join($plan['stages'],$hotel,$saved['bindings']);
        $out=array_replace($out,$joined);
        $byStage=[];$byBinding=[];
        foreach($plan['stages'] as $p)if(is_array($p))$byStage[$p['stage_key']??'']=$p;
        foreach($saved['bindings'] as $b)if(is_array($b))$byBinding[$b['stage_key']??'']=$b;
        if(!$joined['source_errors'])foreach($out['stages'] as &$row){
            if(!in_array($row['kind'],['cruise','sleeper_train'],true))continue;
            $key=$row['stage_key'];$ref=self::nonHotelReference($tour,$tier,$byStage[$key]??[],$byBinding[$key]??[],$hotel);
            $row['nonhotel_reference']=$ref;
            if($ref['reference_cost']!==null){$row['reference_cost']=$ref['reference_cost'];$row['currency']=$ref['currency'];$row['source']=$ref['status'];$row['pricing_property_id']=$ref['vessel_id']??null;$row['cost_rate_id']=$ref['rate_id']??null;}
        }unset($row);

        $out['currency']=$hotel['currency']??null;
        $out['start_date']=$hotel['start_date']??null;
        $out['company_profit_policy']=$hotel['company_profit_policy']??null;
        $out['existing_tour_rates_ignored']=true;
        // Original self-supplier guide costs are source-backed internal cost
        // references, not a selling price. Guide language is traveller-chosen,
        // never inferred from the site UI; currencies are NEVER mixed here.
        $guide=['source_status'=>'unavailable','priced_language_options'=>[],
            'money_is_supplier_reference_not_selling'=>true,
            'included_in_usd_hotel_reference_subtotal'=>false,
            'guide_count_used_for_reference'=>1];
        if(class_exists('MAD4B_Guide_Service_Composition_V1',false)){
            $source=MAD4B_Guide_Service_Composition_V1::source($tour);
            if(is_wp_error($source))$guide['source_status']=$source->get_error_code();
            else{
                $savedGuide=MAD4B_Guide_Service_Composition_V1::saved($source);
                $guide['source_status']=is_wp_error($savedGuide)
                    ?$savedGuide->get_error_code():'original_day_classification_available';
                if(!is_wp_error($savedGuide)){
                    $guide['day_status_counts']=array_count_values((array)($savedGuide['statuses']??[]));
                    $zero=MAD4B_Guide_Service_Composition_V1::guide($tour,0);
                    if(is_array($zero)&&($zero['tier']??null)==='not_required'&&($zero['cost']??null)===0)$guide['zero_cost_reference']=$zero;
                    $langs=wp_get_post_terms($tour,'guide-languages',['fields'=>'all']);
                    foreach(array_slice(is_wp_error($langs)?[]:(array)$langs,0,12) as $language){
                        if(!($language instanceof WP_Term))continue;
                        $priced=MAD4B_Guide_Service_Composition_V1::guide($tour,(int)$language->term_id);
                        $guide['priced_language_options'][]=[
                            'language_id'=>(int)$language->term_id,
                            'language'=>(string)$language->name,
                            'currency'=>is_wp_error($priced)?null:($priced['currency']??null),
                            'internal_cost'=>is_wp_error($priced)?null:($priced['cost']??null),
                            'status'=>is_wp_error($priced)?$priced->get_error_code():
                                'internal_source_cost_reference_not_commercial_approval',
                            'selling_price_approved'=>false,'fx_conversion_applied'=>false];
                    }
                }
            }
        }
        $out['native_guide_cost_references']=$guide;
        $transport=['status'=>'original_transport_provider_missing',
            'requirements_total'=>0,'day_status_counts'=>[],
            'commercial_cost_approved'=>false];
        if(class_exists('MAD4B_Package_Transport_Needs_V2',false)){
            $trans=MAD4B_Package_Transport_Needs_V2::inspect($tour,$tier,0,(string)($out['start_date']??''));
            $transport['status']=(string)($trans['status']??'unknown');
            $transport['requirements_total']=(int)($trans['requirements_total']??0);
            $transport['qualified_candidate_total']=(int)($trans['qualified_candidate_total']??0);
            foreach((array)($trans['days']??[]) as $day){
                $status=(string)($day['status']??'unknown');
                $transport['day_status_counts'][$status]=($transport['day_status_counts'][$status]??0)+1;
            }
        }
        $out['native_transport_cost_readiness']=$transport;
        $rawRate=$_POST['transport_tour_rate_id']??'';$rawBags=$_POST['transport_large_bags']??'';
        $rate=$rawRate===''?0:filter_var($rawRate,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $bags=$rawBags===''?null:filter_var($rawBags,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>480]]);
        $reference=($rate===false||$bags===false)?['status'=>'transport_preview_input_invalid','cost_egp'=>null]:self::transportReference($tour,$tier,$rate,$hotel,$bags);
        if(isset($trans)&&class_exists('MAD4B_Package_Transport_Needs_V2',false)){
            $coverage=self::transportCoverage($trans,$reference);
            if($rate&&get_post_meta($rate,'related_program_term_id',true)){$coverage['declared_requirements_covered']=false;$coverage['status']='transport_program_scope_review_required';$coverage['blockers'][]='alternate_program_scope_unverified';}
            $out['transport_itinerary_coverage']=$coverage;
            $reference['declared_requirements_covered']=$coverage['declared_requirements_covered'];
        }
        $out['selected_transport_cost_reference']=$reference;
        $out['partial_component_cost_references']=self::referenceSubtotals($out,$reference);
        $out['mixed_currency_costs_not_summed']=true;
        $out['missing_groups']=['signed_stage_cost_receipts','supplier_inventory_or_allotment',
            'included_transfers_and_transport','guide_and_required_visit_services',
            'complete_same_occupancy_cost_composition','commercial_approval_for_new_tour_rate'];
        // Reuse original arithmetic and one public FX snapshot; never apply
        // the company margin to this incomplete package reference.
        if(class_exists('MAD4B_Generic_Cost_Composition_V1',false)){
            $g=MAD4B_Generic_Cost_Composition_V1::class;
            $options=['date'=>$out['start_date']??'','currency'=>$hotel['currency']??null,'tier_id'=>$tier];
            foreach(['adults','children','infants','rooms'] as $k)$options[$k]=$hotel[$k]??null;
            $options['guide_language_id']=filter_var($_POST['component_guide_language_id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999999999]])?:null;
            $options['guides']=filter_var($_POST['component_guide_count']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>30]])?:null;
            $nat=$_POST['component_nationality']??'';
            $options['nationality']=is_string($nat)&&preg_match('/^[A-Z]{2}$/D',$nat)?$nat:'';
            $options['entrance_cohorts']=is_string($_POST['component_entrance_cohorts']??null)?$_POST['component_entrance_cohorts']:'';
            $ctx=$g::context($options);$fx=$g::fxSnapshot();
            // Same source, occupancy, date, currency and FX snapshot as the native composition.
            if(class_exists('MAD4B_Daily_Cost_Components_V1',false)&&$options['date']!==''){
                $daily=MAD4B_Daily_Cost_Components_V1::inspect($tour,$options,['snapshot'=>$fx]);
                $out['daily_component_cost_review']=is_wp_error($daily)?['status'=>$daily->get_error_code()]:['status'=>'daily_reference_review','rows'=>$daily['rows'],'days'=>$daily['days'],'inspection_context'=>$daily['inspection_context'],'inspection_fx_sha256'=>$daily['inspection_fx_sha256'],'fresh'=>$daily['fresh'],'unmapped_days'=>$daily['unmapped_days'],'included_in_native_total'=>false];
                // Do not mix a selected alternate-program transport cost with the default itinerary.
                if($rate&&get_post_meta($rate,'related_program_term_id',true)&&is_array($out['daily_component_cost_review']))$out['daily_component_cost_review']['fresh']=false;
            }
            $native=$g::native($out,$ctx,$fx,false);
            if(isset($out['daily_component_cost_review'])){
                $out['daily_component_cost_review']['included_component_keys']=$native['included_daily_component_keys']??[];
                $out['daily_component_cost_review']['included_in_native_total']=!empty($native['included_daily_component_keys']);
            }
            $out['reference_coverage_summary']=$g::coverageSummary($out+['tier_id'=>$tier],$native);
            $out['native_service_cost_evidence']=$g::serviceCostEvidence($tour,$out+['tier_id'=>$tier],$ctx,$native);
            if($options['nationality']!==''&&$ctx['children']===0&&$ctx['infants']===0&&in_array($ctx['adults'],[1,2,3],true)&&empty($options['entrance_cohorts'])){
                $entry=$g::verifiedEntranceComposition($tour,$tier,$ctx['date'],$ctx['adults'],$options['nationality']);
                $out['verified_entrance_cost_composition']=is_wp_error($entry)?['error'=>$entry->get_error_code()]:$entry;
                $services=$g::verifiedDailyServiceComposition($tour,$tier,$ctx['date'],$ctx['adults'],$options['nationality']);
                $out['verified_daily_service_cost_composition']=is_wp_error($services)?['error'=>$services->get_error_code()]:$services;
                if($rate!==false&&$bags!==false){
                    $package=$g::verifiedPackageComposition($tour,$tier,$ctx['date'],$ctx['adults'],$options['nationality'],(int)$rate,$bags,$ctx['guide_language_id'],$ctx['guides']);
                    $out['verified_package_cost_composition']=is_wp_error($package)?['error'=>$package->get_error_code()]:$package;
                    if(is_array($package)&&$package['declared_component_cost_coverage_complete']){
                        $coverage=$g::verifiedPackageCoverageReadback($tour,$tier,$ctx['date'],$ctx['adults'],$options['nationality'],(int)$rate,$bags,$ctx['guide_language_id'],$ctx['guides']);
                        $out['verified_package_coverage']=is_wp_error($coverage)?['error'=>$coverage->get_error_code()]:$coverage;
                        if(is_array($coverage)&&$ctx['currency']){
                            $commercialFx=$g::verifiedPackageFxReadback($tour,$tier,$ctx['date'],$ctx['adults'],$options['nationality'],$ctx['currency'],(int)$rate,$bags,$ctx['guide_language_id'],$ctx['guides']);
                            $out['verified_package_fx']=is_wp_error($commercialFx)?['error'=>$commercialFx->get_error_code()]:$commercialFx;
                            if(is_array($commercialFx)&&($_POST['component_tax_scenario']??null)==='base_standard'){
                                $financial=$g::packageFinancialComposition($tour,$tier,$ctx['date'],$ctx['adults'],$options['nationality'],$ctx['currency'],(int)$rate,$bags,$ctx['guide_language_id'],$ctx['guides'],'base_standard');
                                $out['verified_package_financial_composition']=is_wp_error($financial)?['error'=>$financial->get_error_code()]:$financial;
                            }

                        }

                    }

                }

            }

            if(is_int($rate)&&$rate>0&&is_int($bags)&&$ctx['children']===0&&$ctx['infants']===0&&in_array($ctx['adults'],[1,2,3],true)){
                $road=$g::verifiedRoadComposition($tour,$tier,$rate,$ctx['date'],$ctx['adults'],$bags);
                $out['verified_road_cost_composition']=is_wp_error($road)?['error'=>$road->get_error_code()]:$road;
            }

            $out['financial_reference_illustration']=$g::financialIllustration($native,$ctx,($_POST['component_tax_scenario']??null)==='base_standard');
            $out['unified_component_reference_preview']=['context'=>$ctx,'native'=>$native,'fx_snapshot'=>$fx?['source'=>$fx['source']??null,'fetched_at'=>$fx['fetched_at']??null,'commercially_approved'=>false]:null,'margin_deferred'=>true,'complete_package_cost'=>null,'approved_price'=>null];
        }


        if(class_exists('MAD4B_Completeness_Gates_V1',false)&&method_exists('MAD4B_Completeness_Gates_V1','check_occupancy_monotonicity')){
            $mq=['post_type'=>'tour-rates','post_status'=>'publish','fields'=>'ids','posts_per_page'=>30,'orderby'=>'ID','order'=>'DESC','meta_query'=>[['key'=>'related_tour_id','value'=>$tour]]];
            if($tier>0)$mq['meta_query'][]=['key'=>'related_package_term_id','value'=>$tier];
            $rateIds=get_posts($mq);
            $occViolations=[];
            foreach((array)$rateIds as $rid){
                $chk=MAD4B_Completeness_Gates_V1::check_occupancy_monotonicity((int)$rid);
                if(!$chk['ok'])$occViolations[]=$chk;
            }
            $out['occupancy_monotonicity_gate']=[
                'status'=>empty($occViolations)?(empty($rateIds)?'no_rates_checked':'pass'):'violation',
                'checked_count'=>count((array)$rateIds),
                'violation_count'=>count($occViolations),
                'violations'=>array_slice($occViolations,0,10),
            ];
            if(!empty($occViolations)&&!in_array('occupancy_monotonicity_violation',$out['source_errors'],true)){
                $out['source_errors'][]='occupancy_monotonicity_violation';
            }
        }else{
            $out['occupancy_monotonicity_gate']=['status'=>'provider_unavailable','checked_count'=>0,'violation_count'=>0,'violations'=>[]];
        }
        $out['status']=!empty($out['source_errors'])?(in_array('occupancy_monotonicity_violation',$out['source_errors'],true)&&empty($joined['source_errors'])?'occupancy_monotonicity_review_required':'source_stage_join_review_required'):
            ($out['start_date']===null?'travel_date_required':
            'preliminary_references_only_commercial_cost_missing');
        // A hotel-only reference is NEVER a full Package cost. Profit preview
        // stays isolated in hotel_cost_preview and is not re-applied here.
        $report['commercial_cost_preflight']=$out;
        return $report;
    }
    public static function boot():void {
        add_filter('mad4b/package_lab/inspected_report',[self::class,'extendReport'],50,3);
    }
}
MAD4B_Package_Commercial_Cost_Preflight_V1::boot();
}
