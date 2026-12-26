<?php
/**
 * Plugin Name: MAD4B Transportation — Request Party Context
 * Description: Strict, read-only passenger counts from original Fluent Form 6 or explicitly linked WooCommerce request Orders.
 * Version: 1.0.2
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Transport_Request_Party_Context_V1',false)) {
final class MAD4B_Transport_Request_Party_Context_V1 {
    public const CONTRACT='mad4b.transport-request-party-context.v1';
    private static function authorize():bool {
        return is_user_logged_in() &&
          (current_user_can('manage_woocommerce') || current_user_can('edit_shop_orders'));
    }
    private static function parse($v,int $min):?int {
        if(!is_scalar($v)||is_bool($v))return null;
        $s=(string)$v;
        if(!preg_match('/^(0|[1-9][0-9]*)$/D',$s))return null;
        $n=filter_var($s,FILTER_VALIDATE_INT);
        return $n!==false && $n>=$min?$n:null;
    }
    public static function counts(array $data):array|WP_Error {
        $fields=['adults'=>'no_of_adults','children'=>'no_of_children','infants'=>'no_of_infants'];
        $counts=[];
        foreach($fields as $name=>$key) {
            // Explicit, saved values only. Empty/missing infants are not assumed zero.
            if(!array_key_exists($key,$data))return new WP_Error('transport_request_count_field_missing_'.$name);
            $n=self::parse($data[$key],$name==='adults'?1:0);
            if($n===null)return new WP_Error('transport_request_count_invalid_'.$name);
            $counts[$name]=$n;
        }
        // No arbitrary commercial headcount ceiling; only the platform's
        // safe integer range. Form 6 remains the authoritative validator.
        $total=0;
        foreach($counts as $n){
            if($n>PHP_INT_MAX-$total)return new WP_Error('transport_request_group_integer_overflow');
            $total+=$n;
        }
        return $counts+['total'=>$total];
    }
    private static function canonicalTour(int $id):int {
        if($id<1||get_post_type($id)!=='tours-and-activities')return 0;
        $en=apply_filters('wpml_object_id',$id,'tours-and-activities',false,'en');
        return is_numeric($en)&&get_post_type((int)$en)==='tours-and-activities'?(int)$en:$id;
    }
    public static function fromSubmission(int $id,int $tour=0):array|WP_Error {
        if(!self::authorize())return new WP_Error('transport_request_read_permission_denied');
        if($id<=0)return new WP_Error('transport_form6_submission_required');
        if(!class_exists('FluentForm\App\Modules\Acl\Acl') ||
           \FluentForm\App\Modules\Acl\Acl::hasPermission('fluentform_entries_viewer',6)!==true)
            return new WP_Error('transport_form6_scope_denied');
        return self::readVerifiedSubmission($id,$tour);
    }
    // Only reached through native Form 6 ACL or an authorized, verified order link.
    private static function readVerifiedSubmission(int $id,int $tour):array|WP_Error {
        if(!class_exists('Commerce\Composition\RequestAdvancePayments',false))
            return new WP_Error('transport_native_request_adapter_unavailable');
        $ctx=\Commerce\Composition\RequestAdvancePayments::submissionContext(6,$id);
        if(is_wp_error($ctx))return new WP_Error('transport_request_source_unverified');
        $linked=(int)($ctx['source_id']??0);
        if(self::canonicalTour($linked)===0)
            return new WP_Error('transport_request_source_not_tour');
        if($tour && self::canonicalTour($linked)!==self::canonicalTour($tour))
            return new WP_Error('transport_request_tour_mismatch');
        $data=$ctx['data']??null;
        if(!is_array($data))return new WP_Error('transport_request_form6_data_missing');
        $counts=self::counts($data);
        if(is_wp_error($counts))return $counts;
        $intent=$ctx['intent']??null;
        if(is_array($intent)){
            // Reconcile the complete HMAC-verified original Form 6 counts,
            // not only the adults-only pricing reference.
            foreach(['adults','children','infants'] as $field){
                if(array_key_exists($field,$intent) &&
                   (!is_scalar($intent[$field]) ||
                    (string)$intent[$field] !== (string)$counts[$field]))
                    return new WP_Error('transport_request_signed_'.$field.'_disagree');
            }
            if(!empty($intent['base_preview_adults']) &&
                (int)$intent['base_preview_adults']!==$counts['adults'])
                return new WP_Error('transport_request_signed_adults_disagree');
            if((int)($intent['tour_id']??0)!==$linked)
                return new WP_Error('transport_request_signed_tour_disagree');
        }
        return [
            'contract'=>self::CONTRACT,
            'status'=>'verified_original_form6_request',
            'authority'=>'fluentform_saved_response_verified_native_source',
            'source_form_id'=>6,'submission_id'=>$id,'source_tour_id'=>$linked,
            'counts'=>[
                'adults'=>$counts['adults'],'children'=>$counts['children'],
                'infants'=>$counts['infants'],'total'=>$counts['total']
            ],
            'party_size_for_capacity_review'=>$counts['total'],
            'vehicle_capacity_verified'=>false,
            'seats_or_additional_vehicles_required'=>'not_computed_without_capacity',
            'infant_seat_policy'=>'requires_vehicle_specific_verification',
            'age_based_price_policy_verified'=>false,
            'source_sensitive_fields_excluded'=>true,
            'transport_quantity_auto_committed'=>false,
            'order_fee_quantity_used'=>false,
            'vehicle_selected'=>false,'rates_mutated'=>false,
            'checkout_authorized'=>false
        ];
    }
    public static function fromOrder(int $id,int $tour=0):array|WP_Error {
        if(!self::authorize())return new WP_Error('transport_request_read_permission_denied');
        if($id<=0||!function_exists('wc_get_order'))
            return new WP_Error('transport_woocommerce_order_unavailable');
        $order=wc_get_order($id);
        if(!($order instanceof WC_Order))return new WP_Error('transport_order_not_found');
        if(!current_user_can('edit_post',$order->get_id()))
            return new WP_Error('transport_order_scope_denied');
        $parent=(int)$order->get_meta('_mad4b_trip_parent_order_id',true);
        if($parent>0){
            $root=wc_get_order($parent);
            if(!($root instanceof WC_Order)||$root->get_id()===$id)
                return new WP_Error('transport_order_parent_unverified');
            if(!current_user_can('edit_post',$root->get_id()))
                return new WP_Error('transport_order_scope_denied');
            if((int)$root->get_meta('_mad4b_trip_parent_order_id',true)>0)
                return new WP_Error('transport_order_parent_unverified');
            $order=$root;
        }
        if(!class_exists('Commerce\Composition\RequestAdvancePayments',false) ||
            !\Commerce\Composition\RequestAdvancePayments::isAdvance($order))
            return new WP_Error('transport_order_not_verified_request_advance');
        $fid=(int)$order->get_meta('_request_form_id',true);
        $sid=(int)$order->get_meta('_request_submission_id',true);
        $source=(int)$order->get_meta('_request_source_id',true);
        if($fid!==6||$sid<1||$source<1||
           (string)$order->get_meta('_request_advance_source',true)!=='6:'.$sid)
            return new WP_Error('transport_order_form6_link_incomplete');
        $form=self::readVerifiedSubmission($sid,$tour);
        if(is_wp_error($form))return $form;
        if((int)$form['source_tour_id']!==$source)
            return new WP_Error('transport_order_source_tour_conflict');
        $age=$order->get_meta('_request_traveller_ages_v1',true);
        if(is_array($age)&&($age['status']??'')==='policy_verified_collection'){
            if((int)($age['children']??-1)!==$form['counts']['children'] ||
               (int)($age['infants']??-1)!==$form['counts']['infants'])
                return new WP_Error('transport_order_verified_age_counts_conflict');
        }
        $form['status']='verified_woocommerce_order_backed_by_form6';
        $form['authority']='woocommerce_original_request_link_plus_fluentform_saved_response';
        $form['order_id']=$order->get_id();
        $form['requested_order_id']=$id;
        $form['order_status']=$order->get_status();
        $form['order_line_item_quantity_is_not_party_size']=true;
        return $form;
    }
    public static function resolve(string $kind,int $id,int $tour):array|WP_Error {
        if(!self::authorize())return new WP_Error('transport_request_read_permission_denied');
        if($tour<1||self::canonicalTour($tour)===0)
            return new WP_Error('transport_request_tour_invalid');
        return match($kind) {
          'fluent_form6'=>self::fromSubmission($id,$tour),
          'woocommerce_order'=>self::fromOrder($id,$tour),
          default=>new WP_Error('transport_request_kind_not_supported')
        };
    }
}
}
