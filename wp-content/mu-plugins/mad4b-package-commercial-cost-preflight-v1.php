<?php
/**
 * Plugin Name: MAD4B Package Commercial Cost Preflight
 * Version: 1.0.1
 * Description: Read-only complete-stage Cost Composition gap ledger; never promotes indicative Property References or historical Tour Rates into a sale price.
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Package_Commercial_Cost_Preflight_V1',false)){
final class MAD4B_Package_Commercial_Cost_Preflight_V1 {
    public const CONTRACT='mad4b.package-commercial-cost-preflight.v1';
    /** Pure stage-key join. No draft/selling Rate or supplier signature inferred. */
    public static function join(array $planStages,array $hotelPreview,array $savedBindings=[]):array {
        $lookup=[];$invalid=[];
        foreach((array)($hotelPreview['stages']??[]) as $h){
            if(!is_array($h))continue;
            $key=(string)($h['stage_key']??'');
            if(!$key || isset($lookup[$key])){$invalid[]='duplicate_or_missing_hotel_preview_key';continue;}
            $lookup[$key]=$h;
        }
        $bindings=[];
        foreach($savedBindings as $b){
            if(!is_array($b))continue;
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
                    if($auto>0&&$rate>0&&is_numeric($cost)&&
                       is_finite((float)$cost)&&(float)$cost>0&&
                       ($h['commercially_approved']??false)===false){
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
        $joined=self::join($plan['stages'],$hotel,$saved['bindings']);
        $out=array_replace($out,$joined);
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
            $coverage=MAD4B_Package_Transport_Needs_V2::coverage($trans,$reference);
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
            $out['unified_component_reference_preview']=['context'=>$ctx,'native'=>$native,'fx_snapshot'=>$fx?['source'=>$fx['source']??null,'fetched_at'=>$fx['fetched_at']??null,'commercially_approved'=>false]:null,'margin_deferred'=>true,'complete_package_cost'=>null,'approved_price'=>null];
        }


        $out['status']=$joined['source_errors']?'source_stage_join_review_required':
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
