<?php
/**
 * Plugin Name: MAD4B Signed Request Operating Schedule Bridge
 * Description: Single original Program Scheduling authority for the Fluent Form #6 / WooCommerce request-pay route.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Signed_Schedule_Bridge_V1',false)){
final class MAD4B_Signed_Schedule_Bridge_V1 {
    const MODE_OPTION='mad4b_scheduling_checkout_mode_v1';
    const VERSION='1.0.1';

    public static function policy_mode():string {
        $mode=(string)get_option(self::MODE_OPTION,'verified_only');
        return in_array($mode,['verified_only','disabled'],true)?$mode:'verified_only';
    }
    /**
     * One dynamic owner for booking lead days across Program Calendar REST,
     * JetEngine Pricing Workspace, Fluent Forms and signed Woo order-pay.
     * Site's own WordPress timezone is deliberately preserved.
     * More restrictive rate/property/transport/extra component deadlines
     * still win in the original Advance Notice::combine() max policy.
     */
    public static function with_site_lead_policy(int $tour,callable $evaluate) {
        if(!class_exists('MAD4B_Unified_Date_Intent_V1',false))
            return new WP_Error('booking_date_policy_provider_unavailable',
                'Booking date policy is temporarily unavailable.',['status'=>503]);
        $settings=MAD4B_Unified_Date_Intent_V1::settings($tour);
        if(!is_array($settings)||!is_numeric($settings['min_lead_days']??null))
            return new WP_Error('booking_date_policy_invalid',
                'Booking date policy is not configured.',['status'=>503]);
        $min=max(0,(int)$settings['min_lead_days']);
        $notice=static function($value,$name,$fallback)use($min){
            return $name==='lead_days'?$min:$value;
        };
        add_filter('shared_product_schedule_policy_value',$notice,60,3);
        try {
            return $evaluate();
        } finally {
            remove_filter('shared_product_schedule_policy_value',$notice,60);
        }
    }
    public static function verify(int $tour,string $date,string $source='direct',int $rate=0):array|WP_Error {
        if(self::policy_mode()==='disabled')return [
            'status'=>'not_enforced','reason_code'=>'site_policy_disabled',
            'booking_confirmed'=>false,'inventory_checked'=>false
        ];
        if(!class_exists('Shared_Product_Scheduling_Eligibility',false)||
           !class_exists('Shared_Product_Schedule_Policy',false) ||
           !class_exists('Shared_Product_Program_Schedule',false) ||
           !class_exists('Shared_Product_Advance_Notice',false) ||
           !class_exists('MAD4B_Cruise_Program_Context_V1',false))
            return new WP_Error('booking_schedule_provider_unavailable',
              'Operating schedule verification is temporarily unavailable.');
        if($tour<1||get_post_type($tour)!=='tours-and-activities'
           ||get_post_status($tour)!=='publish'
           ||!in_array($source,['rate','direct'],true))
            return new WP_Error('booking_schedule_identity_invalid');
        if($source==='direct'&&$rate!==0)return new WP_Error('booking_schedule_direct_rate_not_allowed');
        if($source==='rate'&&$rate<1)return new WP_Error('booking_schedule_rate_required');
        $canonical=MAD4B_Cruise_Program_Context_V1::canonical($tour);
        $family=MAD4B_Cruise_Program_Context_V1::family($tour);
        if(!$canonical||!in_array($tour,array_values($family),true))
            return new WP_Error('booking_schedule_wpml_family_unresolved');
        $scheduleTour=$canonical;
        if($rate>0) {
            $parent=(int)get_post_meta($rate,'related_tour_id',true);
            if(get_post_type($rate)!=='tour-rates'||get_post_status($rate)!=='publish'
              ||!in_array($parent,array_values($family),true))
                return new WP_Error('booking_schedule_rate_family_mismatch');
            // Keep rate identity intact for the ORIGINAL Rate/Price checks.
            $scheduleTour=$parent;
        }

        // The original Program resolver is the only program/direction owner.
        $program=MAD4B_Cruise_Program_Context_V1::resolve($tour,$rate);
        if(!empty($program['cruise'])) {
            $selected=(int)($program['selected_program_id']??0);
            $linked=array_map('intval',(array)($program['linked_program_ids']??[]));
            if(($program['selection_status']??'')!=='selected'||!$selected||
                ($linked&&!in_array($selected,$linked,true))||
                ($rate>0&&!($program['rate_reference_valid']??false)))
                return new WP_Error('booking_cruise_program_unresolved',
                  'The cruise program or rate is not confirmed for this request.');
            if(!empty($program['requires_supplier_confirmation'])||
               !in_array((string)($program['route_variant_status']??''),
                    ['not_applicable','ready'],true))
                return new WP_Error('booking_cruise_direction_unverified',
                  'The cruise direction or supplier schedule needs verification.');
        }
        // Unified Date Intent already checks the date based on company, Tour Mode
        // and original-language Tour. Preserve any *additional* component notice;
        // the general/default days in the original scheduling engine must agree
        // with that exact effective company rule, never reimpose an obsolete 5.
        $decision=self::with_site_lead_policy($tour,static function()
             use($scheduleTour,$date,$source,$rate){
            return Shared_Product_Scheduling_Eligibility::decide(
                $scheduleTour,$date,$source,$rate?:null,'request','general',[],[],[]);
        });
        if(is_wp_error($decision))return $decision;
        if(!is_array($decision))return new WP_Error('booking_schedule_bad_result');
        $booking=$decision['booking_eligibility']??[];
        $schedule=$decision['program_schedule']??[];
        $lead=$decision['request_lead_time']??[];
        if(($booking['status']??'')!=='eligible'
           ||($schedule['status']??'')!=='eligible'
           ||($lead['status']??'')!=='eligible'
           ||($decision['price_coverage']['status']??'')!=='eligible')
            return new WP_Error('booking_schedule_not_eligible',
              'The selected departure is not available for a payment request.',
              ['reason'=>(string)($booking['reason_code']??'unresolved'),
               'schedule_status'=>(string)($schedule['status']??'unknown')]);
        return [
            'status'=>'eligible','source'=>'original_program_scheduling',
            'reason_code'=>(string)$booking['reason_code'],
            'policy_version'=>(string)($decision['policy_version']??''),
            'tour_id'=>$tour,'evaluated_tour_id'=>$scheduleTour,
            'program_id'=>(int)($program['selected_program_id']??0),
            'travel_date'=>$date,'source_type'=>$source,'rate_id'=>$rate,
            'weekdays_verified'=>true,'lead_days'=>(int)$lead['days'],
            'booking_confirmed'=>false,'inventory_checked'=>false
        ];
    }
}
}
