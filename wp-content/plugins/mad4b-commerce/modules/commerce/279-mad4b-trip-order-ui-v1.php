<?php
/**
 * Plugin Name: MAD4B Trip Order — Scenario-driven Admin UI
 * Version: 1.3.3
 * Description: Operator-facing interface only; financial accounting remains in MU 278.
 */
defined('ABSPATH') || exit;
$m4b_qa = is_file(__DIR__.'/mad4b-trip-ui-v1/query-adapter.php') ? __DIR__.'/mad4b-trip-ui-v1/query-adapter.php' : (defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/mu-plugins' : dirname(__DIR__, 4) . '/mu-plugins')).'/mad4b-trip-ui-v1/query-adapter.php';
if (is_file($m4b_qa)) require_once $m4b_qa;
unset($m4b_qa);
final class MAD4B_Trip_Order_UI_V1 {
    private const BOX='mad4b_trip_amendments_v1';
    public static function boot():void {
        if(!class_exists('MAD4B_Trip_Order_Amendments_V1',false))return;
        add_action('add_meta_boxes_shop_order',[self::class,'registerBox'],90);
        add_action('add_meta_boxes_woocommerce_page_wc-orders',[self::class,'registerBox'],90);
        add_action('admin_enqueue_scripts',[self::class,'enqueue']);
        add_action('wp_ajax_mad4b_trip_search_service_v1',[self::class,'search']);
        // Enforce the current invoice snapshot before a manual send even when
        // the older MU 278 version lacks its own pre-send freshness guard.
        add_action('admin_post_mad4b_trip_amend_v1',[self::class,'preflightSend'],1);
    }
    public static function registerBox():void {
        if(!current_user_can('manage_woocommerce'))return;
        $hpos=class_exists('Automattic\WooCommerce\Utilities\OrderUtil') &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        $screen=$hpos?'woocommerce_page_wc-orders':'shop_order';
        remove_meta_box(self::BOX,$screen,'normal');
        add_meta_box(self::BOX,'Trip adjustments & payment balance',[self::class,'render'],
            $screen,'normal','high');
    }
    public static function enqueue():void {
        $screen=function_exists('get_current_screen')?get_current_screen():null;
        if(!$screen || !in_array($screen->id,['shop_order','woocommerce_page_wc-orders'],true))return;
        $base=content_url('/mu-plugins/mad4b-trip-ui-v1/assets/');
        wp_enqueue_style('mad4b-trip-ui-v1',$base.'ui.css',[],'1.3.2');
        wp_enqueue_script('mad4b-trip-ui-v1',$base.'ui.js',[],'1.3.2',true);
        wp_localize_script('mad4b-trip-ui-v1','mad4bTripUI',[
          'ajax'=>admin_url('admin-ajax.php'),
          'nonce'=>wp_create_nonce('mad4b_trip_service_search_v1')
        ]);
    }
    public static function preflightSend():void {
        $operation=isset($_POST['operation'])?sanitize_key(wp_unslash((string)$_POST['operation'])):'';
        if($operation!=='send_invoice')return;
        if(!current_user_can('manage_woocommerce')||!current_user_can('commerce_manage_pricing'))
            wp_die('Insufficient payment notification permission',403);
        $parentId=absint($_POST['order_id']??0);
        $childId=absint($_POST['invoice_id']??0);
        check_admin_referer('mad4b_trip_amend_'.$parentId);
        if(!MAD4B_Trip_Order_Amendments_V1::canAccessOrder($parentId) ||
           !MAD4B_Trip_Order_Amendments_V1::canAccessOrder($childId))
            wp_die('Linked order scope denied','Denied',['response'=>403]);
        $parent=wc_get_order($parentId);
        $child=wc_get_order($childId);
        if(!$parent||!$child||(int)$child->get_meta('_mad4b_trip_parent_order_id',true)!==$parentId)
            wp_die('The linked balance invoice was not found',422);
        if(MAD4B_Trip_Order_Amendments_V1::balancePayable($child)!==true)
            wp_die('Payment balance changed: review the invoice before emailing',409);
    }
    /**
     * One authorized AJAX endpoint for native types, taxonomies, term
     * suggestions and service results. Read-only WP/JetEngine data owner.
     */
    public static function search():void {
        if(!current_user_can('manage_woocommerce') || !current_user_can('commerce_manage_pricing'))
            wp_send_json_error(['message'=>'Pricing permission required'],403);
        check_ajax_referer('mad4b_trip_service_search_v1','nonce');
        $input=[];
        foreach(['mode','kind','type','taxonomy','term','q','page','filters','id'] as $key){
            if(!isset($_GET[$key]) || !is_scalar($_GET[$key]))continue;
            $input[$key]=sanitize_text_field(wp_unslash((string)$_GET[$key]));
        }
        $result=MAD4B_Trip_Order_Native_Query_V1::dispatch($input);
        if(is_wp_error($result)){
            wp_send_json_error(['message'=>$result->get_error_code()],422);
        }
        wp_send_json_success($result);
    }
    public static function pendingValidity(array $s):array {
        $out=[];
        foreach($s['children']??[] as $child) {
            if(!in_array($child['id']??0,$s['pending']??[],true))continue;
            $order=wc_get_order((int)$child['id']);
            $valid=$order && MAD4B_Trip_Order_Amendments_V1::balancePayable($order)===true;
            $out[]=['id'=>(int)$child['id'],'valid'=>$valid,
               'status'=>(string)$child['status'],'gross'=>(float)$child['gross'],
               'link'=>$valid&&$order?$order->get_checkout_payment_url():'',
               'reason'=>$valid?'Invoice matches agreed amount and verified receipts':
                    'Invoice amount or previous receipts no longer reconcile'];
        }
        return $out;
    }
    public static function scenario(WC_Order $order,array $s,bool $canEdit):array {
        $closed=!empty($s['closed']);$pending=!empty($s['pending']);
        $paid=!empty($s['original_paid']);$agreed=!empty($s['agreed']);
        $due=round((float)($s['due']??0),2);$credit=(float)($s['credit']??0);
        $revise=$canEdit&&!$closed&&!$pending;
        $executionGated=$order->get_meta('_commerce_composition_execution_gate',true)==='required';
        $issue=$revise&&$paid&&$agreed&&$due>0&&!$executionGated;
        $invoices=self::pendingValidity($s);
        $good=array_filter($invoices,static fn($x)=>$x['valid']&&$x['status']==='pending');
        $send=$canEdit&&!$closed&&count($invoices)===1&&count($good)===1;
        if($closed){
            $state=['closed','Order closed','Historical receipts are retained. This order cannot create a new charge.',
                'Use an active request if a new trip needs to be booked.'];
        }elseif($pending&&!$send){
            $state=['needs_reconciliation','Invoice needs reconciliation',
                'The linked invoice differs from the current agreed amount or payment history.',
                'Review or cancel the linked invoice before sending a payment request.'];
        }elseif($pending){
            $state=['awaiting_balance','Awaiting balance payment',
                'An unpaid linked invoice exists; financial edits are locked to prevent two different payment requests.',
                'Review invoice details, then explicitly send the customer a payment request.'];
        }elseif($credit>0){
            $state=['credit','Potential customer credit',
                'Verified receipts exceed the current trip amount. No automatic refund or charge will be created.',
                'Review the overpayment and use the authorized refund workflow if needed.'];
        }elseif(!$paid){
            $state=['no_payment','No verified advance received',
                'You can draft changes but cannot request an additional balance before the first payment is received.',
                'Verify the initial order payment first.'];
        }elseif(!$agreed){
            $state=['review','Final trip price not agreed',
                'A payment was received, but the revised trip price still needs traveler agreement.',
                'Review services, then approve the final amount.'];
        }elseif($due>0&&$executionGated){
            $state=['needs_reconciliation','Native execution approval required',
                'The parent order is governed by the native commercial execution gate.',
                'Use the original approved financial execution path.'];
        }elseif($due>0){
            $state=['ready','Balance invoice can be created',
                'The amount is agreed and the verified payment has been credited.',
                'Create a linked invoice for the difference; email it only after review.'];
        }else{
            $state=['settled','Trip price financially settled',
                'The agreed trip total is paid. Supplier and booking confirmation remain separate.',
                'Complete the operational confirmations before confirming the booking.'];
        }
        $reasonRevise=$revise?'Changes the commercial statement; never alters an existing Stripe receipt':
            ($closed?'Closed order':($pending?'A linked balance invoice is outstanding':'Pricing permission required'));
        $reasonIssue=$issue?'Creates an unpaid linked Woo invoice; does not send email or charge the card':
            ($closed?'Original request is closed':($pending?'Resolve the current invoice first':
            (!$paid?'No verified original payment':(!$agreed?'Approve the final price first':
            ($due<=0?'There is no positive balance due':'Pricing permission required')))));
        if($executionGated)$reasonIssue='Native commercial execution gate requires the original approved path';
        return ['code'=>$state[0],'title'=>$state[1],'message'=>$state[2],'next'=>$state[3],
            'edit'=>$canEdit,'revise'=>$revise,'issue'=>$issue,'send'=>$send,
            'pending_items'=>$invoices,'reason_revise'=>$reasonRevise,
            'reason_issue'=>$reasonIssue,'paid'=>$paid,'agreed'=>$agreed,
            'closed'=>$closed,'pending'=>$pending,'due'=>$due,'credit'=>$credit];
    }
    public static function editOrderUrl(int $orderId):string {
        $hpos=class_exists('Automattic\WooCommerce\Utilities\OrderUtil') &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        return $hpos
            ?admin_url('admin.php?page=wc-orders&action=edit&id='.$orderId)
            :admin_url('post.php?post='.$orderId.'&action=edit');
    }
    /**
     * Audit-only Woo tax breakdown. Never recompute or rewrite the original
     * order's stored VAT, and never treat a gross agreed base as a net price.
     * The original Woo request may be a deposit, not the final full-tour tax.
     */
    public static function taxParts(WC_Order $order,array $statement):array {
        $originalGross=round((float)$order->get_total(),2);
        $originalTax=round((float)$order->get_total_tax(),2);
        $originalNet=round($originalGross-$originalTax,2);
        $addedTax=round((float)($statement['extra_tax']??0),2);
        $base=round((float)($statement['base']??0),2);
        $basisMatch=abs($base-$originalGross)<=0.011;
        $advance=(array)$order->get_meta('_request_advance_money',true);
        $fullMode=(string)($advance['mode']??'')==='full';
        $rateNames=[];
        foreach($order->get_items('tax') as $tax){
            if(!$tax instanceof WC_Order_Item_Tax)continue;
            $name=trim((string)$tax->get_label());
            $percent=(float)$tax->get_rate_percent();
            $part=($name!==''?$name:'Tax').' ('.rtrim(rtrim(number_format($percent,2,'.',''),'0'),'.').'%)';
            $rateNames[$part]=true;
        }
        return [
            'original_gross'=>$originalGross,
            'original_net'=>$originalNet,
            'original_vat'=>$originalTax,
            'added_vat'=>$addedTax,
            'component_vat'=>round($originalTax+$addedTax,2),
            'base_matches_original_woo'=>$basisMatch,
            'full_original_request'=>$fullMode,
            'rate_labels'=>array_keys($rateNames),
            'display_scope'=>$fullMode && $basisMatch?
                'Original Woo request plus additional services':
                'Historic original Woo request plus proposed additional services',
        ];
    }

    public static function money(float $value,string $currency):string {
        return wp_kses_post(wc_price($value,['currency'=>$currency]));
    }
    /** Do not put a form inside the WooCommerce order edit form. */
    public static function openAction(string $op,int $id,int $rev,string $nonce,array $extras=[]):void {
        echo '<div class="mad4b-amend-action" data-endpoint="'.esc_url(admin_url('admin-post.php')).'">';
        foreach((['action'=>'mad4b_trip_amend_v1','order_id'=>$id,'revision'=>$rev,
            'operation'=>$op,'_wpnonce'=>$nonce]+$extras) as $key=>$val) {
            echo '<input type="hidden" name="'.esc_attr((string)$key).'" value="'.esc_attr((string)$val).'">';
        }
    }
    public static function action(string $op,int $id,int $rev,string $nonce,string $label,
        string $style='button',array $extras=[],bool $disabled=false,string $why=''):void {
        self::openAction($op,$id,$rev,$nonce,$extras);
        echo '<button type="button" data-financial-submit="1" class="'.esc_attr($style).'"'.
            ($disabled?' disabled aria-disabled="true"':'').
            ($why?' title="'.esc_attr($why).'"':'').'>'.
            esc_html($label).'</button></div>';
    }
    public static function render($object):void {
        $o=$object instanceof WC_Order?$object:($object instanceof WP_Post?wc_get_order($object->ID):null);
        if(!$o instanceof WC_Order || !MAD4B_Trip_Order_Amendments_V1::canAccessOrder($o->get_id()))return;
        if(!MAD4B_Trip_Order_Amendments_V1::eligible($o)){
            echo '<p>Only signed travel-request orders support these adjustments.</p>';return;
        }
        $s=MAD4B_Trip_Order_Amendments_V1::statement($o);
        if(is_wp_error($s)){echo '<p role="alert">'.esc_html($s->get_error_message()).'</p>';return;}
        if(!MAD4B_Trip_Order_Amendments_V1::canAccessStatement($s))return;
        $can=current_user_can('manage_woocommerce')&&current_user_can('commerce_manage_pricing');
        $ux=self::scenario($o,$s,$can);
        $id=(int)$o->get_id();$rev=(int)$s['revision'];$cur=(string)$s['currency'];
        $nonce=wp_create_nonce('mad4b_trip_amend_'.$id);
        $taxParts=self::taxParts($o,$s);
        $original=MAD4B_Trip_Order_Native_Query_V1::originalOrder($o,$s);
        include __DIR__.'/mad4b-trip-ui-v1/panel.php';
    }
}
add_action('plugins_loaded',['MAD4B_Trip_Order_UI_V1','boot'],30);
