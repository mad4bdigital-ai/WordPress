<?php
/**
 * Plugin Name: MAD4B Tour Order Amendments and Balance (Native Woo)
 * Description: Adds commercial line items and safe balance requests to paid travel orders without rewriting captured Stripe receipts.
 * Version: 0.1.2
 */
defined('ABSPATH') || exit;

final class MAD4B_Trip_Order_Amendments_V1 {
    private const ITEMS = '_mad4b_trip_amendments_v1';
    private const BASE  = '_mad4b_trip_final_base_gross_v1';
    private const REV   = '_mad4b_trip_revision_v1';
    private const AGREED= '_mad4b_trip_final_agreed_v1';
    private const PARENT= '_mad4b_trip_parent_order_id';
    private const LOCK_PREFIX='mad4b_trip_invoice_lock_v1_';

    public static function boot():void {
        if(!class_exists('WooCommerce') || !function_exists('wc_get_order'))return;
        add_action('add_meta_boxes_shop_order',[self::class,'registerBox']);
        add_action('add_meta_boxes_woocommerce_page_wc-orders',[self::class,'registerBox']);
        add_action('admin_post_mad4b_trip_amend_v1',[self::class,'handle']);
        add_filter('woocommerce_email_subject_customer_processing_order',[self::class,'supplementSubject'],10,2);
        add_filter('woocommerce_email_heading_customer_processing_order',[self::class,'supplementHeading'],10,2);
        add_filter('woocommerce_email_subject_customer_completed_order',[self::class,'supplementSubject'],10,2);
        add_filter('woocommerce_email_heading_customer_completed_order',[self::class,'supplementHeading'],10,2);
        add_filter('woocommerce_coming_soon_exclude',[self::class,'allowBalanceCheckout'],100,1);
        add_action('woocommerce_before_pay_action',[self::class,'validateSupplementPayment'],20,1);
        add_action('woocommerce_pay_order_before_payment',[self::class,'balanceCheckoutHeading'],12);
        add_action('woocommerce_order_refunded',[self::class,'refundReconciled'],25,1);
        add_action('woocommerce_payment_complete',[self::class,'paymentReceived'],20);
        add_action('woocommerce_order_status_processing',[self::class,'paymentReceived'],20);
        add_action('woocommerce_order_status_completed',[self::class,'paymentReceived'],20);
    }
    public static function eligible($order):bool {
        if(!$order instanceof WC_Order||$order->get_type()!=='shop_order')return false;
        if($order->get_meta(self::PARENT))return false;
        $advance=$order->get_meta('_request_advance_money',true);
        return is_array($advance)&&isset($advance['reference_amount']);
    }
    public static function canAccessOrder(int $id):bool {
        return $id>0 && is_user_logged_in() &&
            current_user_can('manage_woocommerce') && current_user_can('edit_post',$id);
    }
    private static function canEdit():bool {
        return current_user_can('manage_woocommerce') &&
               current_user_can('commerce_manage_pricing');
    }
    public static function registerBox():void {
        if(!current_user_can('manage_woocommerce'))return;
        $screen=class_exists('Automattic\WooCommerce\Utilities\OrderUtil') &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
            ?'woocommerce_page_wc-orders':'shop_order';
        add_meta_box('mad4b_trip_amendments_v1',
          'Trip invoice adjustments & remaining balance',
          [self::class,'renderBox'],$screen,'normal','high');
    }
    private static function children(WC_Order $parent):array|WP_Error {
        $args=['type'=>'shop_order','limit'=>-1,'orderby'=>'date','order'=>'ASC'];
        $hpos=class_exists('Automattic\WooCommerce\Utilities\OrderUtil') &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if($hpos)$args['meta_query']=[['key'=>self::PARENT,'value'=>(string)$parent->get_id(),'compare'=>'=']];
        else {$args['meta_key']=self::PARENT;$args['meta_value']=(string)$parent->get_id();}
        $orders=wc_get_orders($args);
        return is_array($orders)?$orders:new WP_Error('trip_balance_child_query_failed');
    }
    private static function charged(WC_Order $o):float {
        // Verified Woo money only; never count an unpaid or cancelled order.
        if(!$o->get_date_paid() || !in_array($o->get_status(),wc_get_is_paid_statuses(),true))return 0.0;
        return max(0.0,round((float)$o->get_total()-(float)$o->get_total_refunded(),2));
    }
    private static function quantity($v):int {
        $n=filter_var($v,FILTER_VALIDATE_INT);
        return ($n!==false && $n>=1)?$n:0;
    }
    private static function number($v):?float {
        if(!is_scalar($v)||!preg_match('/^-?[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',trim((string)$v)))return null;
        $n=(float)$v;
        return is_finite($n)&&abs($n)<1000000000?round($n,2):null;
    }
    private static function destination(WC_Order $order,string $taxClass=''):array {
        $country=(string)($order->get_billing_country()?:WC()->countries->get_base_country());
        $state=(string)($order->get_billing_state()?:WC()->countries->get_base_state());
        return ['country'=>$country,'state'=>$state,
          'postcode'=>(string)$order->get_billing_postcode(),
          'city'=>(string)$order->get_billing_city(),
          'tax_class'=>$taxClass];
    }
    private static function taxes(WC_Order $order,float $net,bool $taxable,string $class=''):float {
        if(!$taxable || !wc_tax_enabled() || $net<=0)return 0.0;
        $rates=WC_Tax::find_rates(self::destination($order,$class));
        $tax=WC_Tax::calc_tax($net,$rates,false);
        return round(array_sum(array_map('floatval',$tax)),wc_get_price_decimals());
    }
    public static function statement(WC_Order $order):array|\WP_Error {
        if(!self::eligible($order))return new WP_Error('not_travel_request_order');
        $advance=(array)$order->get_meta('_request_advance_money',true);
        $mode=(string)($advance['mode']??'percent');
        // Full upfront request is recorded gross, with all Woo tax. A percent
        // deposit carries its original full estimate in reference_amount.
        $estimate=$mode==='full'?(float)$order->get_total():
            (float)($advance['reference_amount']??0);
        if(!is_finite($estimate)||$estimate<=0)return new WP_Error('original_estimate_missing');
        $savedBase=$order->get_meta(self::BASE,true);
        $base=$savedBase!=='' ? self::number($savedBase):round($estimate,2);
        if($base===null || $base<0)return new WP_Error('invalid_agreed_trip_amount');
        $raw=$order->get_meta(self::ITEMS,true);
        $amendments=is_array($raw)?$raw:[];
        $lines=[];$extrasGross=0.0;$extrasTax=0.0;
        foreach($amendments as $item){
            if(!is_array($item))return new WP_Error('invalid_amendment_line');
            $qty=self::quantity($item['qty']??null);
            $unit=self::number($item['unit']??null);
            if(!$qty||$unit===null)return new WP_Error('invalid_amendment_amount');
            $net=round($unit*$qty,2);
            $taxable=$net>0 && !empty($item['taxable']);
            $tax=self::taxes($order,$net,$taxable,(string)($item['tax_class']??''));
            $gross=round($net+$tax,2);
            $extrasGross+=$gross;$extrasTax+=$tax;
            $lines[]=$item+['net'=>$net,'tax'=>$tax,'gross'=>$gross];
        }
        $gross=round($base+$extrasGross,2);
        $paidOriginal=self::charged($order);
        $children=self::children($order);
        if(is_wp_error($children))return $children;
        $seen=[];
        $collected=$paidOriginal;$pending=[];$history=[];
        foreach($children as $child){
            if(!$child instanceof WC_Order || $child->get_id()===$order->get_id() ||
               (int)$child->get_meta(self::PARENT,true)!==$order->get_id() ||
               isset($seen[$child->get_id()]) ||
               $child->get_created_via()!=='mad4b_trip_balance_v1' ||
               $child->get_currency()!==$order->get_currency())
                return new WP_Error('trip_balance_child_identity_or_currency_conflict');
            $seen[$child->get_id()]=true;
            $received=self::charged($child);
            $collected+=$received;
            $history[]=['id'=>$child->get_id(),'status'=>$child->get_status(),
              'gross'=>(float)$child->get_total(),'received'=>$received,
              'refunded'=>(float)$child->get_total_refunded(),
              'pay_link'=>$child->has_status(['pending','failed','on-hold'])?
                  $child->get_checkout_payment_url():null];
            if($child->has_status(['pending','failed','on-hold']))$pending[]=$child->get_id();
        }
        $collected=round($collected,2);
        // A fully refunded/cancelled financial order is closed. Its historic
        // estimate is not a collectible invoice balance.
        $closed=$order->has_status(['refunded','cancelled','failed']);
        return [
            'order'=>$order->get_id(),'currency'=>$order->get_currency(),
            'estimated_original'=>round($estimate,2),
            'base'=>$base,'lines'=>$lines,
            'extra_net'=>round($extrasGross-$extrasTax,2),
            'extra_tax'=>round($extrasTax,2),'extra_gross'=>round($extrasGross,2),
            'agreed_total'=>$gross,'collected'=>$collected,
            'paid_original'=>$paidOriginal,
            'due'=>$closed?0.0:max(0,round($gross-$collected,2)),
            'credit'=>$closed?0.0:max(0,round($collected-$gross,2)),
            'children'=>$history,'pending'=>$pending,
            'revision'=>(int)$order->get_meta(self::REV,true),
            'agreed'=>$order->get_meta(self::AGREED,true)==='yes',
            'original_paid'=>self::charged($order)>0,
            'refunded'=>$order->has_status('refunded'),
            'closed'=>$closed,
        ];
    }
    public static function availableOffers(string $term='',int $limit=150):array {
        $types=['tours-and-activities','transportations','units','product'];
        $types=array_values(array_filter($types,'post_type_exists'));
        $args=['post_type'=>$types,'post_status'=>'publish',
            'numberposts'=>max(1,min($limit,300)),'orderby'=>'title','order'=>'ASC',
            'fields'=>'ids','suppress_filters'=>true];
        if($term!=='')$args['s']=$term;
        $ids=get_posts($args);$out=[];
        foreach($ids as $id){
            $kind=get_post_type($id);
            $out[]=['id'=>(int)$id,'type'=>$kind,
                'label'=>get_the_title($id)];
        }
        return $out;
    }
    private static function editUrl(int $order):string {
        if(class_exists('Automattic\WooCommerce\Utilities\OrderUtil') &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled())
            return admin_url('admin.php?page=wc-orders&action=edit&id='.$order);
        return admin_url('post.php?post='.$order.'&action=edit');
    }
    private static function notice(WC_Order $order,string $code):void {
        wp_safe_redirect(add_query_arg(['mad4b_amend_notice'=>$code],self::editUrl($order->get_id()).'#mad4b_trip_amendments_v1'));
        exit;
    }
    private static function fmt($amount,$currency):string {
        return wc_price($amount,['currency'=>$currency]);
    }
    public static function renderBox($object):void {
        $order=$object instanceof WC_Order?$object:(($object instanceof WP_Post)?wc_get_order($object->ID):null);
        if(!$order instanceof WC_Order || !self::canAccessOrder($order->get_id()))return;
        if(!self::eligible($order)){echo '<p>Only signed travel request orders are supported.</p>';return;}
        $state=self::statement($order);
        if(is_wp_error($state)){echo '<p>'.esc_html($state->get_error_code()).'</p>';return;}
        if(!self::canAccessStatement($state))return;
        $id=$order->get_id();$cur=$state['currency'];
        $currency=static fn($n)=>self::fmt($n,$cur);
        $url=admin_url('admin-post.php');$nonce=wp_create_nonce('mad4b_trip_amend_'.$id);
        echo '<div class="mad4b-trip-balance">';
        // Delegated handler must exist on every actionable branch, including
        // pending invoices, where the box returns before the edit controls.
        echo '<script>(function(){document.addEventListener("click",function(event){'
            .'var button=event.target.closest(".mad4b-amend-action button[type=button]");'
            .'if(!button)return;var holder=button.closest(".mad4b-amend-action");'
            .'if(!holder)return;event.preventDefault();event.stopPropagation();'
            .'var op=holder.querySelector("input[name=operation]");'
            .'if(op&&(op.value==="issue_invoice"||op.value==="send_invoice") && '
            .'!window.confirm("Authorize this financial action for the current travel request?"))return;'
            .'var form=document.createElement("form");form.method="POST";'
            .'form.action=holder.dataset.endpoint;form.style.display="none";'
            .'holder.querySelectorAll("input[name],select[name],textarea[name]").forEach(function(input){'
            .'if(input.disabled)return;'
            .'if((input.type==="checkbox"||input.type==="radio")&&!input.checked)return;'
            .'var h=document.createElement("input");h.type="hidden";h.name=input.name;'
            .'h.value=input.value;form.appendChild(h);});'
            .'document.body.appendChild(form);form.submit();'
            .'},true);})();</script>';
        echo '<p><strong>Paid amounts are historical receipts.</strong> Add or revise trip services here; the captured advance and Stripe payment are never rewritten. Booking confirmation remains a separate operator decision.</p>';
        if(isset($_GET['mad4b_amend_notice']))
          echo '<div class="notice notice-info inline"><p>'.esc_html(sanitize_key(wp_unslash($_GET['mad4b_amend_notice']))).'</p></div>';
        echo '<table class="widefat striped"><tbody>';
        foreach([
         'Original full trip estimate'=>$state['estimated_original'],
         'Current agreed base trip amount'=>$state['base'],
         'Additional services and amendments (excl. added VAT)'=>$state['extra_net'],
         'VAT on additional services'=>$state['extra_tax'],
         'Updated total trip estimate'=>$state['agreed_total'],
         'Verified payments received, net of refunds'=>$state['collected'],
         'Balance due'=>$state['due'],
         'Potential overpayment / credit (no automatic refund)'=>$state['credit']
        ] as $label=>$value)echo '<tr><th>'.esc_html($label).'</th><td>'.wp_kses_post($currency($value)).'</td></tr>';
        echo '</tbody></table>';
        $settlement=$state['refunded']?'Closed — refunded'
            :($state['agreed'] && (float)$state['due']===0.0 && $state['original_paid']
              ?'Fully collected — travel confirmation still pending'
              :($state['original_paid']?'Advance/payment received — balance pending'
                 :'No verified payment received'));
        echo '<p><strong>Commercial statement:</strong> '.($state['agreed']?'Final agreed total':'Draft / still subject to agreement').
             ' &nbsp; | &nbsp; <strong>Settlement:</strong> '.esc_html($settlement).
             ' &nbsp; | &nbsp; <strong>Booking:</strong> Not automatically confirmed by payment.</p>';
        if($state['closed']){
            echo '<p>Closed order: financial editing and balance collection are disabled. Use an active order.</p></div>';
            return;
        }
        if($state['children']){
            echo '<h4>Linked balance invoices</h4><table class="widefat striped"><thead><tr><th>Invoice</th><th>Status</th><th>Total</th><th>Verified net collected</th></tr></thead><tbody>';
            foreach($state['children'] as $child)
                echo '<tr><td><a href="'.esc_url(self::editUrl($child['id'])).'">#'.esc_html((string)$child['id']).'</a></td><td>'.
                    esc_html($child['status']).'</td><td>'.wp_kses_post($currency($child['gross'])).'</td><td>'.
                    wp_kses_post($currency($child['received'])).'</td></tr>';
            echo '</tbody></table>';
        }
        if($state['lines']){
            echo '<h4>Added services and custom lines</h4><table class="widefat striped"><thead><tr><th>Source / Description</th><th>Qty</th><th>Unit net</th><th>VAT</th><th>Line gross</th><th></th></tr></thead><tbody>';
            foreach($state['lines'] as $line){
                echo '<tr><td>'.esc_html((string)$line['label']).
                 (!empty($line['source_id'])?' <small>· #'.esc_html((string)$line['source_id']).'</small>':'').'</td>'.
                 '<td>'.esc_html((string)$line['qty']).'</td><td>'.wp_kses_post($currency($line['unit'])).'</td>'.
                 '<td>'.wp_kses_post($currency($line['tax'])).'</td><td>'.wp_kses_post($currency($line['gross'])).'</td><td>';
                if(self::canEdit()&&!$state['pending']){
                    echo self::formStart($url,$id,$nonce,$state['revision'],'update').
                         '<input type="hidden" name="line_id" value="'.esc_attr((string)$line['id']).'">'.
                         '<input type="text" name="label" value="'.esc_attr((string)$line['label']).'" maxlength="180" style="width:170px" aria-label="Amendment description" required>'.
                         '<input type="number" name="qty" value="'.esc_attr((string)$line['qty']).'" min="1" max="100" style="width:55px" aria-label="Quantity" required>'.
                         '<input type="number" name="unit" value="'.esc_attr((string)$line['unit']).'" step="0.01" style="width:85px" aria-label="Unit price" required>'.
                         '<label><input type="checkbox" name="taxable" value="yes" '.checked(!empty($line['taxable']),true,false).'>VAT</label>'.
                         '<button type="button" class="button button-small">Update</button></div>';
                    echo self::formStart($url,$id,$nonce,$state['revision'],'remove').
                         '<input type="hidden" name="line_id" value="'.esc_attr((string)$line['id']).'">'.
                         '<button type="button" class="button button-small">Remove</button></div>';
                }
                echo '</td></tr>';
            } echo '</tbody></table>';
        }
        if(!self::canEdit()){
            echo '<p>Financial editing requires Woo management and MAD4B Pricing permission.</p></div>';return;
        }
        if($state['pending']){
            echo '<p><strong>Balance invoice pending:</strong> cancel or settle the existing linked invoice before changing the statement. This prevents two simultaneous payment links for different amounts.</p>';
            foreach($state['children'] as $child)if(in_array($child['id'],$state['pending'],true) && $child['pay_link']){
              $invoiceOrder=wc_get_order((int)$child['id']);
              if(!$invoiceOrder || self::balancePayable($invoiceOrder)!==true){
                  echo '<p>Payment reference #'.esc_html((string)$child['id']).' needs reconciliation; link suppressed.</p>';
                  continue;
              }
              echo '<p><a href="'.esc_url($child['pay_link']).'" target="_blank" rel="noopener">Customer payment link for #'.esc_html((string)$child['id']).'</a></p>';
              if($child['status']==='pending' && self::canEdit())
                echo self::formStart($url,$id,$nonce,$state['revision'],'send_invoice').
                   '<input type="hidden" name="invoice_id" value="'.esc_attr((string)$child['id']).'">'.
                   '<button class="button button-secondary" type="button">Send balance payment request by email</button></div>';
            }
            echo '</div>';return;
        }
        echo '<h4>1. Agree / revise final trip price</h4>';
        echo self::formStart($url,$id,$nonce,$state['revision'],'set_base');
        echo '<p><label>Agreed base trip amount (gross, '.esc_html($cur).') <input type="number" name="base" min="0" step="0.01" value="'.esc_attr((string)$state['base']).'" required></label> ';
        echo '<label><input type="checkbox" name="final_agreed" value="yes" '.checked($state['agreed'],true,false).'> Final amount reviewed and agreed with traveler</label> ';
        echo '<button type="button" class="button">Save commercial statement</button></p></div>';
        echo '<h4>2. Add a published offering or custom service</h4>';
        echo self::formStart($url,$id,$nonce,$state['revision'],'add');
        echo '<p><label>Source <select name="kind" id="mad4b-amend-kind"><option value="custom">Custom line</option><option value="offer">Published tour / transportation / unit</option><option value="product">WooCommerce product</option></select></label> ';
        echo '<label>Published item <select name="source_id" id="mad4b-amend-source"><option value="">— custom —</option>';
        foreach(self::availableOffers() as $offer)
            echo '<option value="'.esc_attr((string)$offer['id']).'" data-kind="'.esc_attr($offer['type']==='product'?'product':'offer').'">'.
                 esc_html($offer['label'].' · '.$offer['type'].' #'.$offer['id']).'</option>';
        echo '</select></label></p>';
        echo '<p><label>Line description <input type="text" name="label" maxlength="180" style="width:48%" placeholder="Airport transfer, additional hotel night…" required></label> ';
        echo '<label>Qty <input type="number" name="qty" min="1" max="100" value="1" style="width:72px" required></label> ';
        echo '<label>Unit net ('.esc_html($cur).') <input type="number" name="unit" min="-999999" max="999999" step="0.01" required style="width:110px"></label> ';
        echo '<label><input type="checkbox" name="taxable" value="yes"> Taxable (Woo tax rules)</label> ';
        echo '<button type="button" class="button button-primary">Add to commercial statement</button></p></div>';
        echo '<p><small>For published tours/services, the selected source is recorded for traceability; its sale price is never invented. Enter the agreed unit price. Negative custom lines represent non-taxable concessions.</small></p>';
        echo '<script>document.addEventListener("DOMContentLoaded",function(){var k=document.getElementById("mad4b-amend-kind"),s=document.getElementById("mad4b-amend-source");if(!k||!s)return;function update(){for(var o of s.options){if(!o.value)continue;o.hidden=o.dataset.kind!==k.value;}s.value="";}k.addEventListener("change",update);update();});</script>';
        echo '<h4>3. Issue only the remaining amount</h4>';
        if($state['agreed'] && $state['due']>0 && $state['original_paid']){
            echo '<p><strong>Balance to request:</strong> '.wp_kses_post($currency($state['due'])).'. A linked WooCommerce order is created; the original payment remains intact. No email or Stripe charge is sent by this button.</p>';
            echo self::formStart($url,$id,$nonce,$state['revision'],'issue_invoice').
                 '<button class="button button-primary" type="button">Create balance invoice (do not email yet)</button></div>';
        }else{
            echo '<p>To issue a balance, the original payment must be verified, a positive difference must remain and the final statement must be explicitly agreed.</p>';
        }
        echo '</div>';
    }
    private static function formStart(string $url,int $id,string $nonce,int $revision,string $op):string {
        // Woo order edit already has its own form. Never nest forms inside it.
        // A scoped button creates a detached top-level POST form on click.
        return '<div class="mad4b-amend-action" data-endpoint="'.esc_url($url).'">'.
          '<input type="hidden" name="action" value="mad4b_trip_amend_v1">'.
          '<input type="hidden" name="order_id" value="'.esc_attr((string)$id).'">'.
          '<input type="hidden" name="revision" value="'.esc_attr((string)$revision).'">'.
          '<input type="hidden" name="operation" value="'.esc_attr($op).'">'.
          '<input type="hidden" name="_wpnonce" value="'.esc_attr($nonce).'">';
    }
    private static function readInput(string $key):string {
        return isset($_POST[$key])&&is_scalar($_POST[$key])?
            sanitize_text_field(wp_unslash((string)$_POST[$key])):'';
    }
    public static function canAccessStatement(array $state):bool {
        foreach((array)($state['children']??[]) as $child)
            if(!self::canAccessOrder((int)($child['id']??0)))return false;
        return self::canAccessOrder((int)($state['order']??0));
    }
    public static function handle():void {
        if(!self::canEdit())wp_die('No financial editing permission','Denied',['response'=>403]);
        $id=absint(self::readInput('order_id'));
        if(!self::canAccessOrder($id))wp_die('Order scope denied','Denied',['response'=>403]);
        check_admin_referer('mad4b_trip_amend_'.$id);
        global $wpdb;
        $lock='mad4b_trip_statement_'.substr(hash('sha256',$wpdb->prefix.':'.$id),0,40);
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!=='1')
            wp_die('Commercial statement is being updated; reload before retrying','Conflict',['response'=>409]);
        // Existing redirect and wp_die paths can exit; release on shutdown as well.
        $released=false;
        $release=static function()use($wpdb,$lock,&$released){
            if(!$released){$released=true;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
        };
        register_shutdown_function($release);
        try {self::handleLocked($id);} finally {$release();}
    }
    private static function handleLocked(int $id):void {
        $order=wc_get_order($id);
        if($order instanceof WC_Order)$order->read_meta_data(true);
        if(!self::eligible($order))wp_die('Not an eligible travel order',422);
        if($order->has_status(['refunded','cancelled','failed']))wp_die('Closed orders cannot be amended',422);
        $state=self::statement($order);
        if(is_wp_error($state))wp_die('Unable to verify existing payment state',422);
        if(!self::canAccessStatement($state))
            wp_die('Linked order scope denied','Denied',['response'=>403]);
        $revision=self::readInput('revision');
        if(!preg_match('/^(0|[1-9][0-9]*)$/D',$revision) ||
           filter_var($revision,FILTER_VALIDATE_INT)===false ||
           (int)$revision!==$state['revision'] || (int)$revision===PHP_INT_MAX)
            wp_die('Commercial statement changed; reload the order','Conflict',['response'=>409]);
        $op=self::readInput('operation');
        if($op==='send_invoice'){
            self::sendInvoice($order,$state);return;
        }
        if($state['pending'])wp_die('Existing payment invoice must be resolved first',409);
        if($op==='set_base'){
            $base=self::number(self::readInput('base'));
            if($base===null||$base<0)wp_die('Invalid final trip base',422);
            $order->update_meta_data(self::BASE,(string)$base);
            $order->update_meta_data(self::AGREED,self::readInput('final_agreed')==='yes'?'yes':'no');
        }elseif($op==='add'){
            $kind=self::readInput('kind');$unit=self::number(self::readInput('unit'));
            $qty=self::quantity(self::readInput('qty'));
            $label=mb_substr(self::readInput('label'),0,180);
            $src=absint(self::readInput('source_id'));
            if(!in_array($kind,['custom','offer','product'],true)||!$qty||$unit===null||$label==='')
               wp_die('Invalid commercial line',422);
            $taxable=self::readInput('taxable')==='yes';
            if($unit<0 && ($kind!=='custom'||$taxable))wp_die('Only custom non-taxable discounts can be negative',422);
            $postType='';$taxClass='';
            if($kind==='product'){
                $p=wc_get_product($src);
                if(!$p||$p->get_status()!=='publish'||!$p->is_purchasable())
                    wp_die('Woo product is not approved for selling',422);
                $postType='product';$taxClass=$p->get_tax_class();
                if($taxable&&$p->get_tax_status()!=='taxable')wp_die('Product tax policy does not allow VAT',422);
            }elseif($kind==='offer'){
                $post=get_post($src);
                if(!$post||!in_array($post->post_type,['tours-and-activities','transportations','units'],true)
                   ||$post->post_status!=='publish')wp_die('Service offering not published',422);
                $postType=$post->post_type;
            }elseif($src)wp_die('Custom line must not claim a product source',422);
            $rows=$order->get_meta(self::ITEMS,true);
            if(!is_array($rows))$rows=[];
            $rows[]=['id'=>wp_generate_uuid4(),'kind'=>$kind,'source_id'=>$src,
               'source_type'=>$postType,'label'=>$label,'qty'=>$qty,
               'unit'=>number_format($unit,2,'.',''),'taxable'=>$taxable,
               'tax_class'=>$taxClass,'added_at'=>gmdate('c'),'actor'=>get_current_user_id()];
            $order->update_meta_data(self::ITEMS,$rows);
            $order->update_meta_data(self::AGREED,'no');
        }elseif($op==='update'){
            $uuid=self::readInput('line_id');
            $rows=$order->get_meta(self::ITEMS,true);
            if(!is_array($rows))$rows=[];
            $found=false;
            foreach($rows as &$item){
                if(($item['id']??'')!==$uuid)continue;
                $qty=self::quantity(self::readInput('qty'));
                $unit=self::number(self::readInput('unit'));
                $label=mb_substr(self::readInput('label'),0,180);
                $taxable=self::readInput('taxable')==='yes';
                if(!$qty || $unit===null || $label==='')
                    wp_die('Invalid amended line',422);
                if($unit<0 && ($item['kind']??'')!=='custom')
                    wp_die('Only custom discounts may reduce price',422);
                if($unit<0 && $taxable)wp_die('Negative taxable items require a separate tax credit workflow',422);
                if(($item['kind']??'')==='product'){
                    $product=wc_get_product((int)($item['source_id']??0));
                    if(!$product||$product->get_status()!=='publish')
                        wp_die('Linked product is no longer available',422);
                    if($taxable&&$product->get_tax_status()!=='taxable')
                        wp_die('Product tax policy forbids VAT',422);
                }
                $item['label']=$label;$item['qty']=$qty;
                $item['unit']=number_format($unit,2,'.','');
                $item['taxable']=$taxable;
                $item['revised_at']=gmdate('c');
                $item['revised_by']=get_current_user_id();
                $found=true;break;
            }
            unset($item);
            if(!$found)wp_die('Amendment line not found',404);
            $order->update_meta_data(self::ITEMS,$rows);
            $order->update_meta_data(self::AGREED,'no');
        }elseif($op==='remove'){
            $uuid=self::readInput('line_id');
            $rows=$order->get_meta(self::ITEMS,true);
            if(!is_array($rows))$rows=[];
            $kept=array_values(array_filter($rows,static fn($x)=>($x['id']??'')!==$uuid));
            if(count($rows)===count($kept))wp_die('Line not found',404);
            $order->update_meta_data(self::ITEMS,$kept);
            $order->update_meta_data(self::AGREED,'no');
        }elseif($op==='issue_invoice'){
            self::issueInvoice($order,$state);return;
        }else wp_die('Unknown commercial operation',400);
        $order->update_meta_data(self::REV,$state['revision']+1);
        $expected=[];
        foreach([self::BASE,self::ITEMS,self::AGREED,self::REV] as $key)
            $expected[$key]=$order->get_meta($key,true);
        $order->save_meta_data();
        $order->read_meta_data(true);
        foreach($expected as $key=>$value){
            $actual=$order->get_meta($key,true);
            if($key===self::REV ? (string)$actual!==(string)$value : $actual!==$value)
                wp_die('Commercial statement persistence could not be verified','Conflict',['response'=>409]);
        }
        $order->add_order_note('MAD4B trip commercial statement revised by authorized administrator; original payment receipt was not modified.',false);
        self::notice($order,'statement_saved');
    }
    private static function lock(int $id):void {
        // add_option is an atomic unique-key claim, not a get-then-set.
        $key=self::LOCK_PREFIX.$id;
        if(!add_option($key,(string)time(),'','no'))
            wp_die('A balance invoice operation is already in progress. Inspect linked orders before retrying.',409);
    }
    private static function unlock(int $id):void {
        delete_option(self::LOCK_PREFIX.$id);
    }
    private static function fee(WC_Order $order,string $label,float $amount,bool $taxable=false,string $class='',array $meta=[]):void {
        $item=new WC_Order_Item_Fee();
        $item->set_name($label);
        $item->set_amount($amount);
        $item->set_total($amount);
        $item->set_tax_status($taxable?'taxable':'none');
        if($taxable)$item->set_tax_class($class);
        foreach($meta as $k=>$v)$item->add_meta_data($k,$v,true);
        $order->add_item($item);
    }
    /**
     * Build invoice items in memory. Read-only preview used for QA and the
     * actual collection action. Never posts an order or sends mail here.
     */
    public static function planInvoice(WC_Order $parent,array $s):WC_Order|\WP_Error {
        if($parent->get_meta('_commerce_composition_execution_gate',true)==='required')
            return new WP_Error('native_commercial_execution_gate_required');
        if(!self::eligible($parent) || !$s['agreed'] || $s['due']<=0 || !$s['original_paid'])
            return new WP_Error('trip_balance_not_ready');
        $id=$parent->get_id();
        $child=new WC_Order();
        $child->set_status('pending');
        $child->set_created_via('mad4b_trip_balance_v1');
        $child->set_customer_id($parent->get_customer_id());
        $child->set_currency($parent->get_currency());
        $child->set_address($parent->get_address('billing'),'billing');
        $child->set_address($parent->get_address('shipping'),'shipping');
        $child->set_customer_note('Additional balance for travel request #'.$id.
            '. Payment does not confirm supplier availability or booking.');
        $child->update_meta_data(self::PARENT,(string)$id);
        $child->update_meta_data('_mad4b_trip_revision_v1',(int)$s['revision']);
        $child->update_meta_data('_mad4b_trip_statement_gross_v1',(string)$s['agreed_total']);
        $child->update_meta_data('_mad4b_trip_advance_credited_v1',(string)$s['collected']);
        $child->update_meta_data('_mad4b_trip_booking_is_confirmed_v1','no');
        $child->update_meta_data('_mad4b_trip_statement_lines_v1',$s['lines']);
        $priorPaidChildren=array_sum(array_map(static fn($x)=>(float)($x['received']??0),$s['children']));
        $allPositive=true;
        foreach($s['lines'] as $line)if((float)$line['net']<0)$allPositive=false;
        if($priorPaidChildren<=0 && $allPositive && $s['base']>=$s['paid_original']){
            $baseDue=round($s['base']-$s['paid_original'],2);
            if($baseDue>0)self::fee($child,'Remaining agreed tour balance — request #'.$id,$baseDue,false,'',
                ['Parent request'=>$id,'Advance already received'=>$s['paid_original']]);
            foreach($s['lines'] as $line){
                $net=(float)$line['net'];if($net<=0)continue;
                if($line['kind']==='product'){
                    $product=wc_get_product((int)$line['source_id']);
                    if(!$product||$product->get_status()!=='publish')
                        return new WP_Error('catalog_product_changed');
                    $item=new WC_Order_Item_Product();
                    $item->set_product($product);
                    $item->set_name((string)$line['label']);
                    $item->set_quantity((int)$line['qty']);
                    $item->set_subtotal($net);$item->set_total($net);
                    $item->add_meta_data('MAD4B amendment line',(string)$line['id'],true);
                    $child->add_item($item);
                }else{
                    self::fee($child,(string)$line['label'],$net,
                        (bool)$line['taxable'],(string)$line['tax_class'],[
                        'MAD4B amendment line'=>(string)$line['id'],
                        'Original service source'=>(int)$line['source_id'],
                        'Service type'=>(string)$line['source_type']]);
                }
            }
        }else{
            // Later revisions must deduct already paid supplements exactly
            // once; the full commercial itemization remains on parent/child.
            self::fee($child,'Outstanding amended trip balance — request #'.$id,(float)$s['due']);
        }
        // Critical: WC_Order::calculate_taxes()/calculate_totals() may call
        // save() on a new order. A preview MUST remain pure and never create
        // a Pending Order or trigger WooCommerce lifecycle webhooks.
        $netSum=0.0;$taxSum=0.0;
        foreach($child->get_items(['fee','line_item']) as $item){
            $net=(float)$item->get_total();
            $taxable=$item instanceof WC_Order_Item_Fee
                ?$item->get_tax_status()==='taxable'
                :($item instanceof WC_Order_Item_Product &&
                  ($product=wc_get_product($item->get_product_id())) &&
                  $product->get_tax_status()==='taxable');
            if($taxable && $net>0 && wc_tax_enabled()){
                $class=$item->get_tax_class();
                $rates=WC_Tax::find_rates(self::destination($parent,(string)$class));
                $taxes=WC_Tax::calc_tax($net,$rates,false);
                $item->set_taxes(['total'=>$taxes,'subtotal'=>$taxes]);
                $taxSum+=array_sum(array_map('floatval',$taxes));
            }
            $netSum+=$net;
        }
        $child->set_cart_tax(round($taxSum,2));
        $child->set_total(round($netSum+$taxSum,2));
        if(abs((float)$child->get_total()-(float)$s['due'])>0.02)
            return new WP_Error('tax_or_balance_mismatch','Computed Woo total differs from trip statement.');
        if((int)$child->get_id()!==0)
            return new WP_Error('preview_unexpectedly_persisted');
        return $child;
    }
    private static function issueInvoice(WC_Order $parent,array $state):void {
        if(!$state['agreed'] || $state['due']<=0 || !$state['original_paid'])
            wp_die('Agree the revised final amount before invoicing',422);
        if(!$parent->get_billing_email() || !is_email($parent->get_billing_email()))
            wp_die('Customer billing email is not verified',422);
        $id=$parent->get_id();
        self::lock($id);
        $error=null;$result=0;
        try {
            $fresh=wc_get_order($id);
            $s=self::statement($fresh);
            if(is_wp_error($s) || $s['revision']!==$state['revision'] ||
                $s['pending'] || !$s['agreed'] || $s['due']!==$state['due'])
                throw new RuntimeException('Commercial statement changed during invoice creation.');
            // A failed save can leave a partial child record. All later
            // attempts inspect linked orders under the atomic parent lock.
            $child=self::planInvoice($fresh,$s);
            if(is_wp_error($child))throw new RuntimeException($child->get_error_code());
            $result=(int)$child->save();
            if($result<1)throw new RuntimeException('WooCommerce did not save balance order.');
            $child->calculate_totals(false);
            if(abs((float)$child->get_total()-(float)$s['due'])>0.02){
                // No gateway call or notification has happened. Remove our own
                // unverified candidate; do not leave a bad payable order.
                $child->delete(true);
                throw new RuntimeException('Woo persisted invoice tax total differs from agreed statement.');
            }
            $child->add_order_note('MAD4B trip-balance invoice for request #'.$id.
              '. Verified earlier receipts '.wc_format_decimal($s['collected'],2).
              '; agreed total '.wc_format_decimal($s['agreed_total'],2).
              '; new balance '.wc_format_decimal($s['due'],2).
              '. Booking not confirmed.',false);
            $fresh->add_order_note('Additional payment invoice #'.$result.' created for '.
               $fresh->get_currency().' '.wc_format_decimal($s['due'],2).
               '. Original advance unchanged. Invoice email has not been sent.',false);
        } catch(Throwable $e){
            $error=$e->getMessage();
        } finally {
            self::unlock($id);
        }
        if($error!==null)wp_die(esc_html($error),409);
        self::notice($parent,'balance_invoice_created_'.$result);
    }
    private static function sendInvoice(WC_Order $parent,array $state):void {
        if(!self::canEdit()||!$state['pending'])wp_die('No pending balance invoice',422);
        $target=absint(self::readInput('invoice_id'));
        if(!in_array($target,$state['pending'],true)||!self::canAccessOrder($target))
            wp_die('Invoice does not belong to this request or scope','Denied',['response'=>403]);
        $child=wc_get_order($target);
        if(!$child||!$child->has_status('pending')||
            (string)$child->get_meta(self::PARENT)!==(string)$parent->get_id())wp_die('Invalid unpaid invoice',422);
        if(!is_email($child->get_billing_email()))wp_die('Recipient missing',422);
        $payable=self::balancePayable($child);
        if(is_wp_error($payable))wp_die('The existing balance amount changed; review the invoice before sending.',409);
        $email=WC()->mailer()->get_emails()['WC_Email_Customer_Invoice']??null;
        if(!$email)wp_die('WooCommerce customer invoice email missing',503);
        $previous=$email->enabled;
        try {
            // Only the explicitly requested trip invoice is enabled for this
            // call; the company-wide Woo setting is unchanged.
            $email->enabled='yes';
            $email->trigger($child->get_id(),$child);
        } finally {$email->enabled=$previous;}
        $child->add_order_note('Customer invoice email requested by authorized operator. Delivery is subject to SMTP receipt.',false);
        self::notice($parent,'invoice_email_requested_'.$target);
    }
    /**
     * Existing customer-facing Woo URLs are hidden under Coming Soon.
     * Allow the new balance payment endpoint ONLY for an exact Woo order
     * bearer key and a fully reconcilable pending supplement, never expose
     * /shop, /cart, /checkout, order listing, or any stale reference.
     */
    public static function allowBalanceCheckout($already):bool {
        if($already)return true;
        if(!function_exists('is_wc_endpoint_url') ||
            !is_wc_endpoint_url('order-pay'))return false;
        $id=absint(get_query_var('order-pay'));
        $key=is_string($_GET['key']??null) ?
            sanitize_text_field(wp_unslash($_GET['key'])):'';
        if($id<1||$key===''||strlen($key)>256)return false;
        $o=wc_get_order($id);
        if(!$o instanceof WC_Order || !$o->get_meta(self::PARENT))return false;
        $saved=(string)$o->get_order_key();
        if($saved===''||!hash_equals($saved,$key))return false;
        $result=self::balancePayable($o);
        if(is_wp_error($result))return false;
        nocache_headers();
        return true;
    }
    /** Pure read-side validation, used both before and during Woo payment. */
    public static function balancePayable(WC_Order $child):true|\WP_Error {
        $parentId=(int)$child->get_meta(self::PARENT,true);
        if(!$parentId || $child->get_created_via()!=='mad4b_trip_balance_v1')
            return new WP_Error('not_signed_balance_invoice');
        $parent=wc_get_order($parentId);
        if(!self::eligible($parent)||$parent->has_status(['refunded','cancelled','failed']))
            return new WP_Error('original_travel_request_unavailable');
        if($parent->get_meta('_commerce_composition_execution_gate',true)==='required')
            return new WP_Error('native_commercial_execution_gate_required');
        if(!$child->needs_payment() || !$child->has_status(['pending','failed']))
            return new WP_Error('balance_invoice_not_payable');
        if($child->get_currency()!==$parent->get_currency())
            return new WP_Error('balance_invoice_currency_mismatch');
        $current=self::statement($parent);
        if(is_wp_error($current)||!$current['agreed']||!$current['original_paid'])
            return new WP_Error('original_trip_agreement_not_verified');
        if(!in_array($child->get_id(),$current['pending'],true) ||
           count($current['pending'])!==1)
            return new WP_Error('balance_invoice_duplicate_or_stale');
        if($current['revision']!==(int)$child->get_meta('_mad4b_trip_revision_v1',true))
            return new WP_Error('balance_invoice_revision_changed');
        if(abs((float)$current['due']-(float)$child->get_total())>0.011 ||
           $current['due']<=0 ||
           abs((float)$current['agreed_total']-(float)$child->get_meta('_mad4b_trip_statement_gross_v1'))>0.011 ||
           abs((float)$current['collected']-(float)$child->get_meta('_mad4b_trip_advance_credited_v1'))>0.011)
            return new WP_Error('balance_invoice_amount_or_receipt_changed');
        return true;
    }
    public static function validateSupplementPayment($order):void {
        if(!$order instanceof WC_Order || !$order->get_meta(self::PARENT))return;
        $result=self::balancePayable($order);
        if(is_wp_error($result))
            throw new \Exception('The additional payment reference needs an updated review. Please contact our team.');
    }
    public static function balanceCheckoutHeading():void {
        if(!function_exists('is_wc_endpoint_url')||!is_wc_endpoint_url('order-pay'))return;
        $order=wc_get_order(absint(get_query_var('order-pay')));
        if(!$order instanceof WC_Order || !$order->get_meta(self::PARENT))return;
        if(is_wp_error(self::balancePayable($order)))return;
        echo '<section class="mad4b-trip-balance-payment" aria-label="Additional trip payment">'.
            '<h3>Additional travel balance</h3>'.
            '<p>This payment settles the amended travel balance only. The original advance has already been credited. Payment does not by itself confirm supplier arrangements or the final booking.</p>'.
            '</section>';
    }
    public static function refundReconciled(int $orderId):void {
        $order=wc_get_order($orderId);
        if(!$order instanceof WC_Order || !$order->get_meta(self::PARENT))return;
        $parent=wc_get_order((int)$order->get_meta(self::PARENT));
        if(!self::eligible($parent))return;
        $s=self::statement($parent);
        if(is_wp_error($s))return;
        $parent->update_meta_data('_mad4b_trip_total_collected_v1',(string)$s['collected']);
        $parent->save();
        $parent->add_order_note('Supplemental invoice #'.$orderId.
          ' refund updated. Verified net collected '.$parent->get_currency().' '.
          wc_format_decimal($s['collected'],2).
          '; remaining '.wc_format_decimal($s['due'],2).
          '. No automatic customer refund or booking-state change.',false);
    }
    public static function supplementSubject($text,$email) {
        $order=is_object($email)?($email->object??null):null;
        if($order instanceof WC_Order && $order->get_meta(self::PARENT))
            return 'Additional payment received — trip confirmation pending';
        return $text;
    }
    public static function supplementHeading($text,$email) {
        $order=is_object($email)?($email->object??null):null;
        if($order instanceof WC_Order && $order->get_meta(self::PARENT))
            return 'Additional travel payment received';
        return $text;
    }
    public static function paymentReceived(int $id):void {
        $child=wc_get_order($id);
        if(!$child || !$child->get_meta(self::PARENT))return;
        if(!self::charged($child))return;
        $parent=wc_get_order((int)$child->get_meta(self::PARENT));
        if(!self::eligible($parent))return;
        $s=self::statement($parent);
        if(is_wp_error($s))return;
        $fingerprint=hash('sha256',$child->get_id().'|'.$child->get_total().'|'.$child->get_total_refunded());
        if($parent->get_meta('_mad4b_trip_last_payment_reconciled_v1')===$fingerprint)return;
        $parent->update_meta_data('_mad4b_trip_last_payment_reconciled_v1',$fingerprint);
        $parent->update_meta_data('_mad4b_trip_total_collected_v1',(string)$s['collected']);
        $parent->save();
        $parent->add_order_note('Additional balance invoice #'.$id.' settled; net verified received '.
            $parent->get_currency().' '.wc_format_decimal($s['collected'],2).
            '. Remaining amount '.wc_format_decimal($s['due'],2).
            '. Booking confirmation remains operator-controlled.',false);
    }
}
add_action('plugins_loaded',['MAD4B_Trip_Order_Amendments_V1','boot'],24);
