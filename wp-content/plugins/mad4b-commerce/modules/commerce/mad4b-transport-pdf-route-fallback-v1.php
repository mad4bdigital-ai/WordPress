<?php
/**
 * Plugin Name: MAD4B Verified PDF Route Cost Fallback
 * Description: Read-only, direction-aware, source-backed route cost reference for Google Routes outages; never writes an itinerary, supplier assignment, Tour Rate, or checkout price.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Transport_PDF_Route_Fallback_V1', false)) {
final class MAD4B_Transport_PDF_Route_Fallback_V1 {
    public const CONTRACT='mad4b.transport-pdf-route-cost-fallback.v1';
    private static ?array $sourceIndex=null;
    private static function sourceIndex():array {
        if(self::$sourceIndex!==null)return self::$sourceIndex;
        $ids=get_posts([
            'post_type'=>'transportations','post_status'=>'publish',
            'posts_per_page'=>650,'fields'=>'ids','suppress_filters'=>true,
            'no_found_rows'=>true,'meta_key'=>'_mad4b_transfer_pdf_2026_sha256',
            'meta_value'=>MAD4B_Transport_Self_Pricing_Controls_V1::SHA
        ]);
        $by=[];
        foreach((array)$ids as $id){
            $id=(int)$id;
            if(get_post_meta($id,'_mad4b_transfer_pdf_2026_provider_id',true)!=='self'||
               (string)get_post_meta($id,'_mad4b_transfer_pdf_2026_editorial_language',true)!=='en'||
               (string)get_post_meta($id,'trans_use_in_tour_rate_generation',true)!=='1')continue;
            $key=(string)get_post_meta($id,'_mad4b_transfer_pdf_2026_source_key',true);
            if($key==='')continue;
            $by[$key][]=$id;
        }
        return self::$sourceIndex=$by;
    }
    /** One standalone indication from the existing GLOBAL target-gross-margin policy.
     * Never change the underlying PDF company cost or mark up an individual package component.
     */
    public static function companySellingPreview(float $cost):array {
        $base=['status'=>'company_profit_policy_not_ready',
            'basis'=>'standalone_transport_preview_not_package_price',
            'company_margin_applied_to_rate_component'=>false,
            'margin_already_added_to_cost'=>false,'checkout_authorized'=>false,
            'price_published'=>false];
        $site=(string)wp_parse_url(home_url('/'),PHP_URL_HOST);
        $expected=(array)get_option('mad4b_transport_pdf_expected_routes',[]);
        if(!isset($expected[$site]))return $base+['reason'=>'unknown_company_scope'];
        if(!class_exists('MAD4B_Company_Global_Profit_V1',false))
            return $base+['reason'=>'native_company_profit_policy_missing'];
        $policy=MAD4B_Company_Global_Profit_V1::current();
        if(is_wp_error($policy))return $base+['reason'=>$policy->get_error_code()];
        if(($policy['scope']??'')!=='company'||
           ($policy['kind']??'')!=='target_margin_percent'||
           ($policy['percent']??null)!==$expected[$site]||
           ($policy['component_level_markups']??true)!==false)
            return $base+['reason'=>'company_global_profit_policy_mismatch'];
        if(!is_finite($cost)||$cost<=0||$cost>10000000)
            return $base+['reason'=>'invalid_cost_reference'];
        $minor=(int)round($cost*100);
        $quote=MAD4B_Company_Global_Profit_V1::preview($minor,'EGP');
        if(is_wp_error($quote)||($quote['status']??'')!=='illustrative_preview_only'||
           ($quote['total_cost_minor']??null)!==$minor||
           ($quote['checkout_authorized']??true)!==false||
           ($quote['rate_created']??true)!==false)
            return $base+['reason'=>'global_profit_preview_unavailable'];
        $price=(int)$quote['indicative_selling_price_minor'];
        return array_merge($base,[
            'status'=>'company_indicative_selling_price_ready',
            'company'=>$site,'company_margin_percent'=>(int)$policy['percent'],
            'company_margin_kind'=>'target_gross_margin',
            'company_profit_rule_id'=>(string)$policy['rule_id'],
            'company_profit_policy_revision'=>(int)$policy['policy_revision'],
            'company_profit_registry_revision'=>(int)$policy['registry_revision'],
            'company_cost_egp'=>round($minor/100,2),
            'indicative_selling_price_egp'=>round($price/100,2),
            'indicative_profit_egp'=>round(($price-$minor)/100,2),
            'currency'=>'EGP',
            'company_margin_once_on_standalone_cost'=>true,
            'price_source'=>'MAD4B_Company_Global_Profit_V1::preview',
            'package_total_profit_must_be_applied_only_once'=>true,
        ]);
    }
    public static function resolve(int $from,int $to,string $vehicle,
         string $kind='transfer',string $selectedKey='',bool $roundTrip=false):array {
        $out=[
            'contract'=>self::CONTRACT,'status'=>'pdf_source_unavailable',
            'provider'=>'source_pdf_2026','fallback'=>true,'currency'=>'EGP',
            'price_role'=>'self_cost','alternatives'=>[],'selected_source_key'=>null,
            'source_post_assigned'=>false,'source_rate_assigned'=>false,
            'availability_checked'=>false,'cost_receipt_approved'=>false,
            'checkout_ready'=>false,'distance_km'=>null,'drive_minutes'=>null,
            'route_exact_points_verified'=>false,'vehicle_price_type'=>'fixed_route',
            'requires_commercial_review'=>true,
            'supplier_rebate_applies_to_company_cost_only'=>true,
            'traveler_discount_percent'=>0,
            'customer_promotion_applied'=>false,
            'supplier_rebate_customer_visible'=>false,
            'company_margin_applied_to_component_cost'=>false,
        ];
        if(!class_exists('MAD4B_Transport_Tour_Rate_Routing_V1',false)||
           !class_exists('MAD4B_Transport_Self_Pricing_Controls_V1',false)||
           !class_exists('MAD4B_Transport_Distance_Time_V1',false))return $out;
        if($from<1||$to<1||$from===$to||
           !in_array($vehicle,MAD4B_Transport_Distance_Time_V1::VEHICLES,true)||
           !in_array($kind,['any','transfer','sightseeing','facility','extra'],true))
            return $out+['error'=>'pdf_route_request_invalid'];
        $policy=MAD4B_Transport_Self_Pricing_Controls_V1::current();
        $src=MAD4B_Transport_Tour_Rate_Routing_V1::source();
        if(empty($src['route']['entries'])||($src['route']['source_sha256']??'')!==
             MAD4B_Transport_Self_Pricing_Controls_V1::SHA ||
           ($policy['source_sha256']??'')!==MAD4B_Transport_Self_Pricing_Controls_V1::SHA ||
           ($policy['currency']??'')!=='EGP'||($policy['price_role']??'')!=='self_cost')
            return $out+['error'=>'pdf_source_policy_integrity_or_cost_basis_invalid'];
        $index=self::sourceIndex();
        $matches=[];$excluded=[];
        foreach($src['route']['entries'] as $key=>$e){
            $pdf=$src['pdf'][$key]??null;
            if(!is_array($pdf)||!isset($e['origin_slug'],$e['dest_slugs'],$e['route_shape']))continue;
            $shape=(string)$e['route_shape'];
            if(!in_array($shape,['one_way_city','round_trip'],true))continue;
            if($roundTrip!==($shape==='round_trip'))continue;
            if(!empty($e['has_alternative_destinations'])||count((array)$e['dest_slugs'])!==1||
                empty($e['eligible_for_city_candidate']))continue;
            if(($e['direction_confidence']??'')!==($roundTrip?'explicit_return':'city_to_city'))
                continue;
            if(!MAD4B_Transport_Tour_Rate_Routing_V1::term_within_slug($from,(string)$e['origin_slug'])||
               !MAD4B_Transport_Tour_Rate_Routing_V1::term_within_slug($to,(string)$e['dest_slugs'][0]))
                continue;
            $service=(string)($pdf['service_kind']??'');
            if(!$roundTrip){
                if(!in_array($service,['intercity_transfer','package_bundle'],true)||
                   !in_array($kind,['transfer','any'],true))continue;
            } else {
                if($service!=='sightseeing_disposal'||!in_array($kind,['sightseeing','any'],true))continue;
            }
            $ids=$index[$key]??[];
            if(count($ids)!==1){$excluded[]=['key'=>$key,'reason'=>'english_source_post_missing_or_duplicate'];continue;}
            $id=(int)$ids[0];
            $native=get_post_meta($id,'_mad4b_transfer_pdf_2026_raw_vehicles',true);
            $raw=$pdf['vehicle_rates_unverified'][$vehicle]??null;
            if(!is_int($raw)||$raw<=0){
                $excluded[]=['key'=>$key,'reason'=>'vehicle_not_priced_in_pdf'];
                continue;
            }
            if(!is_array($native)||!array_key_exists($vehicle,$native)||
               !is_numeric($native[$vehicle])||(float)$native[$vehicle]!== (float)$raw){
                $excluded[]=['key'=>$key,'reason'=>'post_pdf_vehicle_price_integrity_mismatch'];
                continue;
            }
            $quote=MAD4B_Transport_Self_Pricing_Controls_V1::preview([
                'key'=>$key,'vehicle'=>$vehicle,'quantity'=>1
            ]);
            if(is_wp_error($quote)||($quote['status']??'')!=='source_preview'||
               ($quote['currency']??'')!=='EGP'||($quote['price_role']??'')!=='self_cost'||
               ($quote['source_sha256']??'')!==MAD4B_Transport_Self_Pricing_Controls_V1::SHA||
               ($quote['source_amount']??null)!==$raw||
               !is_numeric($quote['after_discount']??null)){
                $excluded[]=['key'=>$key,'reason'=>'native_pdf_cost_quote_unavailable'];
                continue;
            }
            $companyPrice=self::companySellingPreview((float)$quote['after_discount']);
            $matches[]=[
                'company_selling_preview'=>$companyPrice,
                'source_key'=>$key,
                'description'=>sanitize_text_field((string)($pdf['titles']['en']??$pdf['source_ar']??$key)),
                'service_kind'=>$service,'route_shape'=>$shape,
                'includes_visits'=>$service==='package_bundle'||$roundTrip,
                'raw_pdf_cost_egp'=>(float)$raw,
                // Legacy field retained for existing callers; this is a supplier
                // rebate taken by the COMPANY, never a traveler discount.
                'company_discount_pct'=>(float)$quote['source_discount_pct'],
                'supplier_rebate_pct'=>(float)$quote['source_discount_pct'],
                'supplier_rebate_savings_egp'=>round((float)$raw-(float)$quote['after_discount'],2),
                'supplier_rebate_beneficiary'=>'company_only',
                'traveler_discount_percent'=>0,
                'customer_promotion_applied'=>false,
                'cost_after_discount_egp'=>(float)$quote['after_discount'],
                'currency'=>'EGP','price_role'=>'self_cost',
                'published_english_source_verified'=>true,
                'operator_review_required'=>true,'chosen_in_itinerary'=>false,
            ];
        }
        usort($matches,static fn($a,$b)=>strcmp($a['source_key'],$b['source_key']));
        $out['alternatives']=$matches;
        $out['rejected_route_reasons']=$excluded;
        if(!$matches){
            $out['status']='no_verified_pdf_route_cost';
            return $out;
        }
        $chosen=null;
        if($selectedKey!==''){
            foreach($matches as $m)if($m['source_key']===$selectedKey){$chosen=$m;break;}
            if(!$chosen){
                $out['status']='pdf_route_selection_out_of_scope';
                return $out;
            }
        }elseif(count($matches)===1 && !$matches[0]['includes_visits']){
            $chosen=$matches[0];
        }else{
            $out['status']='pdf_route_choice_required';
            return $out;
        }
        $out['status']='pdf_route_cost_reference_ready';
        $out['selected_source_key']=$chosen['source_key'];
        $out['selected_description']=$chosen['description'];
        $out['raw_pdf_cost_egp']=$chosen['raw_pdf_cost_egp'];
        $out['company_discount_pct']=$chosen['company_discount_pct'];
        $out['supplier_rebate_pct']=$chosen['supplier_rebate_pct'];
        $out['supplier_rebate_savings_egp']=$chosen['supplier_rebate_savings_egp'];
        $out['supplier_rebate_beneficiary']='company_only';
        $out['cost_after_discount_egp']=$chosen['cost_after_discount_egp'];
        $out['company_selling_preview']=$chosen['company_selling_preview'];
        $out['includes_visits']=$chosen['includes_visits'];
        $out['price_origin']='original_pdf_2026_native_policy_v1';
        $out['source_policy_revision']=(int)($policy['revision']??0);
        return $out;
    }
}
}

