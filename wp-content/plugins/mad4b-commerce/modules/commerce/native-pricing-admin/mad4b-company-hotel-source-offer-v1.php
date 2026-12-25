<?php
/**
 * Plugin Name: MAD4B Company Hotel Cost-Based Offer Preview
 * Description: Company-policy-backed indicative Property offers from owner-approved sheet cost cells; does not create Rates, inventory or checkout.
 * Version: 1.0.2
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Company_Hotel_Source_Offer_V1', false)) {
final class MAD4B_Company_Hotel_Source_Offer_V1 {
    public const ACTION='mad4b_company_hotel_offer_preview_v1';
    private static bool $frontRendered=false;

    public static function evaluate(int $property, bool $private=false) {
        if ($property<1 || get_post_type($property)!=='properties'
            || get_post_status($property)!=='publish') return new WP_Error('hotel_offer_property_not_published');
        $m=get_post_meta($property,'_mad4b_company_sheet_property_cost_sources_v1',true);
        if (!is_array($m) || ($m['contract']??'')!=='mad4b.company-property-cost-source-matrix.v1'
            || ($m['state']??'')!=='owner_price_values_confirmed_property_link_only'
            || (int)($m['property_id']??0)!==$property
            || ($m['checkout_authorized']??true)!==false
            || ($m['source_sheet_id']??'')!=='1PxrMcF2CuZrRGZ6R-2ZEeuqHXoqL6dT150XkhZk04-c')
            return new WP_Error('hotel_offer_cost_source_not_verified');
        if (!class_exists('MAD4B_Company_Global_Profit_V1',false))
            return new WP_Error('hotel_offer_company_profit_missing');
        $policy=MAD4B_Company_Global_Profit_V1::current();
        if (is_wp_error($policy)) return $policy;
        if (($policy['scope']??'')!=='company' || ($policy['kind']??'')!=='target_margin_percent')
            return new WP_Error('hotel_offer_not_company_margin');
        if (current_user_can('commerce_manage_pricing')
            && class_exists('MAD4B_Accommodation_Stay_Margin_V1',false)) {
            $detail=MAD4B_Accommodation_Stay_Margin_V1::inventory();
            if (is_wp_error($detail) || ($detail['configured_count']??-1)!==0)
                return new WP_Error('hotel_offer_detailed_policy_requires_review');
        }
        $basisReceipt=get_option('mad4b_company_hotels_uniform_template_nightly_basis_20261122_v1',null);
        if(!is_array($basisReceipt)
           || ($basisReceipt['contract']??'')!=='mad4b.company-owner-approved-inferred-hotel-nightly-cost-basis.v1'
           || ($basisReceipt['site']??'')!==home_url()
           || ($basisReceipt['basis']??'')!=='per_person_per_night'
           || ($basisReceipt['method']??'')!=='owner_approved_uniform_hotels_template_inference'
           || (int)($basisReceipt['sheet_cell_count']??0)!==253
           || count($basisReceipt['entries']??[])!==253)
           return new WP_Error('hotel_offer_uniform_sheet_nightly_basis_missing');
        $basisCells=[];
        foreach($basisReceipt['entries'] as $basis){
            if(!is_array($basis) || !preg_match('/^[CHM][0-9]{1,4}$/D',(string)($basis['cell']??'')))
                return new WP_Error('hotel_offer_uniform_sheet_basis_cell_invalid');
            if(isset($basisCells[$basis['cell']]))
                return new WP_Error('hotel_offer_uniform_sheet_basis_duplicate_cell');
            $basisCells[$basis['cell']]=$basis;
        }
        $rows=[];$keys=[];
        foreach ((array)($m['sources']??[]) as $source) {
            if (!is_array($source) || ($source['source_tab']??'')!=='Hotels') continue;
            if (($source['cost_value_owner_approved']??false)!==true
               || ($source['checkout_authorized']??true)!==false
               || ($source['source_kind']??'')!=='sheet_cost_value_reference_not_sellable'
               || ($source['unit_id']??null)!==null
               || ($source['cruise_program_id']??null)!==null)
               return new WP_Error('hotel_offer_unverified_source_cell');
            $cell=(string)($source['source_cell']??'');
            if (!preg_match('/^[CHM][0-9]{1,4}$/D',$cell))
                return new WP_Error('hotel_offer_invalid_source_reference');
            $season=(string)($source['source_season']??'');
            if (!in_array($season,['summer','winter_2026_27','peak'],true))
                return new WP_Error('hotel_offer_unknown_source_season');
            // Shared Commerce mapping owns label semantics; never changes source data.
            if (class_exists('MAD4B_Commerce_Source_Semantic_Map_V1',false)) {
                $occMap=MAD4B_Commerce_Source_Semantic_Map_V1::occupancy($source['source_occupancy_label']??null);
                if (!$occMap['valid']) return new WP_Error('hotel_offer_unknown_source_occupancy');
                $occupancy=$occMap['normalized'];
                $rawMeal=(string)($source['source_meal_label']??'');
                $mealMap=MAD4B_Commerce_Source_Semantic_Map_V1::meal($rawMeal);
                // Empty meal remains unspecified; unknown nonempty labels are rejected.
                if (trim($rawMeal)!=='' && !$mealMap['valid'])
                    return new WP_Error('hotel_offer_unknown_meal_plan');
                $board=$mealMap['normalized']??'';
            } else {
                $occupancy=strtolower(trim((string)($source['source_occupancy_label']??'')));
                if (!in_array($occupancy,['single','double','triple'],true))
                    return new WP_Error('hotel_offer_unknown_source_occupancy');
                $board=strtoupper(trim((string)($source['source_meal_label']??'')));
                if ($board!=='' && !in_array($board,['BB','HB','FB','AI'],true))
                    return new WP_Error('hotel_offer_unknown_meal_plan');
            }
            $amount=$source['source_amount_usd']??null;
            if (!is_numeric($amount) || !is_finite((float)$amount) ||
                (float)$amount<=0 || (float)$amount>100000 ||
                abs(round((float)$amount*100)-(float)$amount*100)>0.0001)
                return new WP_Error('hotel_offer_invalid_source_value');
            $key=$season.':'.$occupancy.':'.$board;
            if (isset($keys[$key]))return new WP_Error('hotel_offer_ambiguous_source_values');
            $keys[$key]=true;
            $unit=(string)($source['time_basis']??'unverified');
            if(!in_array($unit,['owner_verified_per_person_night','unverified'],true))
                return new WP_Error('hotel_offer_duration_basis_changed');
            $basis=$basisCells[$cell]??null;
            if(!is_array($basis)
               || ($basis['source_entity']??'')!==$source['source_entity']
               || ($basis['season']??'')!==$season
               || ($basis['occupancy']??'')!==$occupancy
               || ($basis['rate_basis']??'')!=='per_person_per_night'
               || ($basis['evidence']??'')!=='uniform_hotels_template_owner_approved'
               || (int)($basis['source_cost_usd_cents']??0)!==(int)round((float)$amount*100)
               || ($basis['checkout_authorized']??true)!==false)
                return new WP_Error('hotel_offer_approved_basis_source_cell_conflict');
            $perNight=true;
            $basisProvenance=$unit==='owner_verified_per_person_night'
                ? 'explicitly_owner_verified'
                : 'uniform_hotels_template_inferred_owner_approved';
            $quote=MAD4B_Company_Global_Profit_V1::preview((int)round((float)$amount*100),'USD');
            if (is_wp_error($quote) || ($quote['checkout_authorized']??true)!==false
                || ($quote['rate_created']??true)!==false
                || ($quote['status']??'')!=='illustrative_preview_only')
                return new WP_Error('hotel_offer_profit_preview_failed');
            $row=[
                'season'=>$season, 'occupancy'=>$occupancy,'meal_plan'=>$board!==''?$board:'not_specified',
                'currency'=>'USD','offer_amount_minor'=>(int)$quote['indicative_selling_price_minor'],
                'offer_amount'=>number_format((int)$quote['indicative_selling_price_minor']/100,2,'.',''),
                'price_unit'=>'per_person','time_basis'=>'per_person_per_night',
                'time_basis_provenance'=>$basisProvenance,
                'date_and_inventory_approved'=>false,'checkout_authorized'=>false
            ];
            if ($private) {
                $row['source_cell']=$cell;
                $row['approved_cost_amount_usd']=number_format((float)$amount,2,'.','');
                $row['native_property_rate_id']=$source['native_property_rate_id']??null;
            }
            $rows[]=$row;
        }
        if (!$rows)return new WP_Error('hotel_offer_no_owner_approved_hotel_costs');
        $weight=['winter_2026_27'=>0,'peak'=>1,'summer'=>2];
        $occ=['double'=>0,'single'=>1,'triple'=>2];
        usort($rows,static fn($a,$b)=>
            (($weight[$a['season']]??9)<=>($weight[$b['season']]??9))
            ?: (($occ[$a['occupancy']]??9)<=>($occ[$b['occupancy']]??9))
            ?:strcmp($a['meal_plan'],$b['meal_plan']));
        return [
            'contract'=>'mad4b.company-hotel-cost-based-price-offer.v1',
            'status'=>'indicative_cost_based_offer_not_a_booking_quote',
            'property_id'=>$property,
            'hotel_name'=>html_entity_decode(wp_strip_all_tags((string)get_the_title($property)),ENT_QUOTES,'UTF-8'),
            'company_profit_percent'=>(int)$policy['percent'],
            'profit_basis'=>'target_gross_margin',
            'profit_application'=>'one_time_on_selected_source_value',
            'currency'=>'USD',
            'offer_count'=>count($rows),
            'offers'=>$rows,
            'calendar_dates_certified'=>false,'inventory_confirmed'=>false,
            'room_unit_selected'=>false, 'time_basis_proven_for_all'=>false,
            'time_basis_owner_approved_from_uniform_sheet'=>true,
            'public_price_saved'=>false, 'checkout_authorized'=>false
        ];
    }

    private static function publicEnabled():bool {
        if (is_admin() || !is_singular('properties') || is_404())return false;
        if (function_exists('service_channel_allowed')
            && !service_channel_allowed('properties','standalone'))return false;
        $id=(int)get_queried_object_id();
        return $id>0 && get_post_status($id)==='publish';
    }

    public static function html(int $id):string {
        if ($id<1 || get_post_status($id)!=='publish')return '';
        $q=self::evaluate($id,false);
        if (is_wp_error($q))return '';
        $current=array_values(array_filter($q['offers'],
            static fn($v)=>$v['season']==='winter_2026_27' && $v['meal_plan']!=='not_specified'));
        $shown=$current ?: [];
        $style='border:1px solid #d9dce4;border-radius:12px;padding:18px 22px;margin:24px auto;max-width:960px;background:#fff;color:#182536;';
        $out='<section class="mad4b-company-hotel-offer" style="'.esc_attr($style).'" aria-label="Hotel price indication">';
        $out.='<h2 style="margin:0 0 10px;font-size:1.35rem">'.esc_html__('Indicative hotel price','mad4b').'</h2>';
        if ($shown) {
            $out.='<p style="margin:0 0 12px">'.esc_html__('Winter 2026–27 · per person · subject to travel dates','mad4b').'</p>';
            $out.='<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th scope="col">'.esc_html__('Occupancy','mad4b').'</th><th scope="col">'.esc_html__('Meal plan','mad4b').'</th><th scope="col">'.esc_html__('Indicative price (USD)','mad4b').'</th></tr></thead><tbody>';
            foreach($shown as $x){
                $out.='<tr><th scope="row">'.esc_html(ucfirst($x['occupancy'])).'</th><td>'.esc_html($x['meal_plan']).'</td>';
                $out.='<td><strong>$'.esc_html($x['offer_amount']).'</strong>';
                if($x['time_basis']==='per_person_per_night')
                    $out.=' <small>'.esc_html__('per person/night','mad4b').'</small>';
                $out.='</td></tr>';
            }
            $out.='</tbody></table></div>';
        } else {
            $out.='<p>'.esc_html__('Please request a price for your travel dates. No current-season reference is available.','mad4b').'</p>';
        }
        $out.='<p style="font-size:.85rem;opacity:.8;margin:12px 0 0">'
            .esc_html__('Illustrative price based on confirmed company source values and the company-wide profit rule. Per-person nightly pricing is inferred from the uniform Hotels quotation template and approved by the company. Travel-date conditions, room availability and actual booking eligibility are not yet confirmed.','mad4b')
            .'</p></section>';
        return $out;
    }

    public static function content($content) {
        if(!is_string($content) || self::$frontRendered || !self::publicEnabled())return $content;
        if(current_filter()==='the_content' && (!in_the_loop() || !is_main_query()))return $content;
        $markup=self::html((int)get_queried_object_id());
        if($markup==='')return $content;
        self::$frontRendered=true;
        return $content.$markup;
    }

    public static function fallback():void {
        if (self::$frontRendered || !self::publicEnabled())return;
        $markup=self::html((int)get_queried_object_id());
        if($markup==='')return;
        self::$frontRendered=true;
        echo '<div id="mad4b-company-hotel-price-fallback" class="mad4b-company-hotel-price-fallback">'.$markup.'</div>';
        echo '<script>document.addEventListener("DOMContentLoaded",function(){var e=document.getElementById("mad4b-company-hotel-price-fallback"),main=document.querySelector("main.site-main,main#main,.site-content,main");if(e&&main&& !main.contains(e))main.appendChild(e);});</script>';
    }

    public static function shortcode($attrs):string {
        if(!self::publicEnabled())return '';
        $html=self::html((int)get_queried_object_id());
        if($html!=='') self::$frontRendered=true;
        return $html;
    }

    public static function adminAjax():void {
        if(!current_user_can('commerce_manage_pricing')) wp_send_json_error(['code'=>'hotel_offer_forbidden'],403);
        check_ajax_referer(self::ACTION,'nonce');
        $id=isset($_POST['property_id'])?absint($_POST['property_id']):0;
        if(!$id || !current_user_can('edit_post',$id)) wp_send_json_error(['code'=>'hotel_offer_property_forbidden'],403);
        $result=self::evaluate($id,true);
        if(is_wp_error($result))wp_send_json_error(['code'=>$result->get_error_code()],400);
        wp_send_json_success($result);
    }

    public static function assets():void {
        $page=isset($_GET['page'])?sanitize_key((string)$_GET['page']):'';
        if(!in_array($page,['dynamic-pricing-controls','etg-dynamic-pricing-controls'],true)
          || !current_user_can('commerce_manage_pricing')
          || !wp_script_is('mad4b-stay-pricing-inline','enqueued'))return;
        wp_add_inline_script('mad4b-stay-pricing-inline',
            'window.MAD4BCompanyHotelOfferV1='.wp_json_encode([
                'ajax_url'=>admin_url('admin-ajax.php'),
                'action'=>self::ACTION,
                'nonce'=>wp_create_nonce(self::ACTION),
            ]).';','before');
    }
}
add_action('wp_ajax_'.MAD4B_Company_Hotel_Source_Offer_V1::ACTION,
           ['MAD4B_Company_Hotel_Source_Offer_V1','adminAjax']);
add_action('admin_enqueue_scripts',['MAD4B_Company_Hotel_Source_Offer_V1','assets'],90);
add_action('wp_footer',['MAD4B_Company_Hotel_Source_Offer_V1','fallback'],99);
add_shortcode('mad4b_company_hotel_offer',['MAD4B_Company_Hotel_Source_Offer_V1','shortcode']);
}

