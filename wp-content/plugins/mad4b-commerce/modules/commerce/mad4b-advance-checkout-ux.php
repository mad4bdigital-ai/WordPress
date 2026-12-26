<?php
/**
 * Plugin Name: MAD4B Advance Checkout Responsive UI
 * Description: A scoped presentation layer for advance order-pay, retaining WooCommerce/Stripe controls and the original legal snapshot.
 * Version: 1.4.1
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Advance_Checkout_UI', false)) {
final class MAD4B_Advance_Checkout_UI {
    /** Render WooCommerce's unchanged native terms template once, inside our consent component. */
    private static bool $renderingNativeTerms=false;

    public static function nativeTermsVisibility(bool $show):bool {
        if (!self::active()) return $show;
        // Woo form-pay prints terms.php before the advance payment hook.
        // Suppress only that first display; keep other plugins' false decisions.
        return self::$renderingNativeTerms ? $show : false;
    }

    private static function order() {
        if (!function_exists('wc_get_order')) return false;
        $id = absint(get_query_var('order-pay'));
        if (!$id) {
            global $wp;
            $id = absint($wp->query_vars['order-pay'] ?? 0);
        }
        return $id ? wc_get_order($id) : false;
    }
    private static function active(): bool {
        if (!function_exists('is_wc_endpoint_url') || !is_wc_endpoint_url('order-pay')) return false;
        $o = self::order();
        return $o instanceof \WC_Order
            && class_exists('\Commerce\Composition\RequestAdvancePayments')
            && \Commerce\Composition\RequestAdvancePayments::isAdvance($o)
            && self::validOrderKey($o);
    }
    private static function validOrderKey($o):bool {
        $key=$_GET['key']??null;
        $saved=(string)$o->get_order_key();
        return $saved!=='' && is_string($key) && strlen($key)<=256 &&
            hash_equals($saved,(string)wp_unslash($key));
    }
    /** Use the immutable order payment schedule, not the generic 50% policy. */
    private static function fullDueNow($order):bool {
        return $order instanceof \WC_Order
            && class_exists('\Commerce\Composition\RequestAdvancePayments')
            && \Commerce\Composition\RequestAdvancePayments::isAdvance($order)
            && $order->get_meta('_request_payment_schedule')==='full_due_now';
    }
    public static function paymentButtonText($text):string {
        return self::active() && self::fullDueNow(self::order())
            ? __('Pay Full Est. Amount','commerce-composition')
            : (string)$text;
    }
    public static function fullOrderTotals($rows,$order,$tax='') {
        if (self::active() && $order instanceof \WC_Order &&
            $order->get_id()===self::order()->get_id() && self::fullDueNow($order)) {
            if (isset($rows['order_total']))
                $rows['order_total']['label']=__('Full Est. Payment Due:','commerce-composition');
            if (isset($rows['request_balance'])) {
                $rows['request_balance']['label']=__('Balance on verified reference:','commerce-composition');
                $rows['request_balance']['value']=wc_price(0,['currency'=>$order->get_currency()]);
            }
        }
        return $rows;
    }
    public static function boot():void {
        // The existing payment validation, policy fingerprint and Woo/Stripe flow are unchanged.
        $native=['Commerce\Composition\RequestAdvancePayments','terms'];
        if(!is_callable($native)||has_action('woocommerce_pay_order_before_submit',$native)!==10)return;
        remove_action('woocommerce_pay_order_before_submit',$native,10);
        add_action('woocommerce_pay_order_before_submit',[self::class,'terms'],10);
        add_filter('woocommerce_checkout_show_terms',[self::class,'nativeTermsVisibility'],1000,1);
        add_action('woocommerce_pay_order_before_payment',[self::class,'heading'],10);
        add_filter('woocommerce_pay_order_button_text',[self::class,'paymentButtonText'],1001,1);
        add_filter('woocommerce_get_order_item_totals',[self::class,'fullOrderTotals'],1001,3);
        add_filter('body_class',[self::class,'bodyClass']);
        add_action('wp_enqueue_scripts',[self::class,'assets'],110);
    }
    public static function bodyClass(array $classes):array {
        if (self::active()) $classes[]='mad4b-advance-checkout-ui';
        return $classes;
    }
    public static function assets():void {
        if (!self::active())return;
        $relative='plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-advance-checkout-ux.css';
        $file=WP_CONTENT_DIR.'/'.$relative;
        if (!is_readable($file)) {
            $relative='mu-plugins/assets/mad4b-advance-checkout-ux.css';
            $file=WP_CONTENT_DIR.'/'.$relative;
        }
        if (!is_readable($file))return;
        wp_enqueue_style('mad4b-advance-checkout-ux',
            content_url($relative),
            [],(string)filemtime($file));
    }
    public static function heading():void {
        if (!self::active())return;
        $stripe=(array)get_option('woocommerce_stripe_settings',[]);
        echo '<div class="mad4b-advance-heading"><span class="mad4b-advance-eyebrow">'
            .esc_html__('Secure payment','woocommerce').'</span>';
        if (self::fullDueNow(self::order())) {
            echo '<h2>'.esc_html__('Pay the full estimated request amount','commerce-composition').'</h2>';
            echo '<p>'.esc_html__('The full verified request amount, including applicable taxes, is due now for this short-notice arrival. Payment records your request; travel availability and the booking will be confirmed separately.','commerce-composition').'</p>';
        } else {
            echo '<h2>'.esc_html__('Pay your tour advance','commerce-composition').'</h2>';
            echo '<p>'.esc_html__('Only the advance is payable now. Availability and the final itinerary are confirmed separately.','commerce-composition').'</p>';
        }
        if (($stripe['testmode']??'no')==='yes')echo '<span class="mad4b-advance-sandbox">'.esc_html__('Stripe test environment — no live charge','commerce-composition').'</span>';
        echo '</div>';
    }
    private static function policyBody(string $html):string {
        if ($html==='' || !class_exists('\DOMDocument')) return wp_kses_post($html);
        // The immutable snapshot contains its own compact summary. Suppress that
        // duplicate in the expanded view, but preserve all narrative paragraphs/tables.
        $doc=new \DOMDocument();
        $htmlUtf8='<?xml encoding="UTF-8"><div id="mad4b-policy-body-root">'.$html.'</div>';
        $old=libxml_use_internal_errors(true);
        $ok=$doc->loadHTML($htmlUtf8,LIBXML_HTML_NOIMPLIED|LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();libxml_use_internal_errors($old);
        if(!$ok)return wp_kses_post($html);
        $xp=new \DOMXPath($doc);
        $root=$xp->query('//*[@id="mad4b-policy-body-root"]')->item(0);
        if(!$root)return wp_kses_post($html);
        foreach ($xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," mad4b-policy-controls ") or contains(concat(" ",normalize-space(@class)," ")," mad4b-policy-notice ")]',$root) as $node) {
            if($node->parentNode)$node->parentNode->removeChild($node);
        }
        $out='';
        foreach($root->childNodes as $node)$out.=$doc->saveHTML($node);
        return wp_kses_post($out);
    }

    /**
     * The arrival date is taken from the ORIGINAL verified Fluent Forms submission.
     * For new rate-routed orders it must also match the signed server quote and
     * the immutable WooCommerce reference. Never use query strings or browser dates.
     */
    public static function arrivalDateForOrder($o): ?\DateTimeImmutable {
        if (!$o instanceof \WC_Order ||
            !class_exists('\Commerce\Composition\RequestAdvancePayments')) return null;
        $fid=(int)$o->get_meta('_request_form_id');
        $sid=(int)$o->get_meta('_request_submission_id');
        $source=(int)$o->get_meta('_request_source_id');
        if ($fid<1 || $sid<1 || $source<1) return null;
        $verified=\Commerce\Composition\RequestAdvancePayments::submissionContext($fid,$sid);
        if (is_wp_error($verified) || (int)($verified['source_id']??0)!==$source) return null;
        if ((int)$o->get_meta('_request_rate_id')!==(int)($verified['rate_id']??0))return null;
        $response=$verified['data']??null;
        if(!is_array($response))return null;
        $ref=$o->get_meta('_mad4b_single_fluent_reference_v1');
        $cfg=class_exists('\Commerce\Composition\SingleFluentPaymentRouter')
            ?\Commerce\Composition\SingleFluentPaymentRouter::config():[];
        $field=($fid===(int)($cfg['form_id']??0) && is_string($cfg['date_field']??null))
            ? $cfg['date_field']:'datetime';
        $original=$response[$field]??null;
        if(!is_string($original) || strlen($original)>35)return null;
        $arrival=null;
        foreach(['d-M-y','d-M-Y','Y-m-d'] as $fmt){
            $dt=\DateTimeImmutable::createFromFormat('!'.$fmt,trim($original),wp_timezone());
            if($dt && $dt->format($fmt)===trim($original)){
                $arrival=$dt;break;
            }
        }
        if(!$arrival)return null;
        $date=$arrival->format('Y-m-d');
        if(is_array($ref) && ($ref['adapter']??'')==='server_rate_v1'){
            if((int)($ref['form_id']??0)!==$fid ||
               (int)($ref['source']??0)!==$source ||
               (int)($ref['rate']??0)!==(int)($verified['rate_id']??0) ||
               ($ref['date']??'')!==$date)return null;
            $intent=$verified['intent']??null;
            if(!is_array($intent)||
               ($intent['travel_date']??'')!==$date ||
               (int)($intent['tour_id']??0)!==$source ||
               (int)($intent['rate_id']??0)!==(int)($ref['rate']??0))return null;
        }
        return $arrival;
    }

    public static function terms():void {
        $o=self::order();
        if (!self::active()) {
            // Preserve the original native consent owner outside qualified UI context.
            if(is_callable(['Commerce\Composition\RequestAdvancePayments','terms']))
                \Commerce\Composition\RequestAdvancePayments::terms();
            return;
        }
        $snapshot=$o->get_meta('_request_customer_policy_snapshot');
        $snap=is_array($snapshot)?$snapshot:[];
        $rules=(array)($snap['rules']??[]);
        $mode=(string)($rules['mode']??'');
        $percent=(float)($rules['percent']??0);
        $days=(int)($rules['balance_due_days']??0);
        $fullDue=self::fullDueNow($o);
        echo '<section class="mad4b-advance-agreement" aria-label="'.esc_attr__('Booking advance terms','commerce-composition').'">';
        echo '<h3>'.esc_html__('Your payment agreement','commerce-composition').'</h3>';
        echo '<p class="mad4b-advance-intro">'.esc_html__('Payment records your request and does not confirm a booking.','commerce-composition').'</p>';
        echo '<dl class="mad4b-advance-facts">';
        if($fullDue) {
            echo '<div><dt>'.esc_html__('Full Est. Payment Due Now','commerce-composition').'</dt><dd>100%</dd></div>';
            echo '<div><dt>'.esc_html__('Remaining on this verified reference','commerce-composition').'</dt><dd>'.
                wp_kses_post(wc_price(0,['currency'=>$o->get_currency()])).'</dd></div>';
        } elseif($mode==='percent' && $percent>0) {
            echo '<div><dt>'.esc_html__('Advance due now','commerce-composition').'</dt><dd>'.esc_html(wc_format_decimal($percent,0)).'%</dd></div>';
        }
        $reference=$o->get_meta('_mad4b_single_fluent_reference_v1');
        $shortNotice=is_array($reference)&&
            ($reference['payment_schedule']??'')==='balance_on_written_confirmation';
        if($fullDue) {
            echo '<p class="mad4b-advance-due-context">'.esc_html__(
                'For this short-notice request, the full estimated amount is due now instead of the usual 50% advance. The amount shown includes applicable taxes. We will confirm availability and your booking in writing. Any additional charge requires your approval.',
                'commerce-composition').'</p>';
        } elseif($shortNotice) {
            echo '<div><dt>'.esc_html__('Balance due','commerce-composition').'</dt><dd>'.
                 esc_html__('Upon written confirmation of the trip','commerce-composition').'</dd></div>';
            echo '<p>'.esc_html__('For this short-notice request, the approved written-confirmation schedule replaces the standard advance balance deadline. The trip is not yet confirmed.','commerce-composition').'</p>';
        } elseif(($rules['balance_due_mode']??'')==='days_before_arrival' && $days>0) {
            $arrival=self::arrivalDateForOrder($o);
            if($arrival) {
                $due=$arrival->modify('-'.$days.' days');
                echo '<div><dt>'.esc_html__('Balance due','commerce-composition').'</dt>';
                echo '<dd><time datetime="'.esc_attr($due->format('Y-m-d')).'">'.esc_html(wp_date('F j, Y',$due->getTimestamp(),wp_timezone())).'</time></dd>';
                echo '<small class="mad4b-advance-due-context">'.esc_html(sprintf(__('%1$d days before arrival on %2$s','commerce-composition'),$days,wp_date('F j, Y',$arrival->getTimestamp(),wp_timezone()))).'</small>';
                echo '</div>';
            } else {
                echo '<div><dt>'.esc_html__('Balance due','commerce-composition').'</dt><dd>'.esc_html(sprintf(__('%d days before arrival','commerce-composition'),$days)).'</dd></div>';
            }
        }
        echo '</dl>';
        if(!empty($snap['html']) && is_string($snap['html'])) {
            $details=self::policyBody($snap['html']);
            echo '<details class="mad4b-advance-policy-details">';
            echo '<summary>'.esc_html__('Read the full booking, cancellation and refund policy','commerce-composition').'</summary>';
            echo '<div class="mad4b-advance-policy-content">'.$details.'</div>';
            echo '</details>';
        } else {
            // Legacy records with no HTML snapshot still need the actual terms.
            $plain=(string)$o->get_meta('_request_advance_terms');
            if($plain!=='') {
                echo '<details class="mad4b-advance-policy-details"><summary>'.esc_html__('Read the applicable terms','commerce-composition').'</summary><div class="mad4b-advance-policy-content">';
                echo wpautop(esc_html($plain));
                echo '</div></details>';
            }
        }
        echo '</section>'; // Keep the payment facts/policy outside the checkbox card.
        echo '<section class="mad4b-unified-consents" aria-label="'.
            esc_attr__('Payment agreements','commerce-composition').'">';
        echo '<h3 class="mad4b-unified-consents-title">'.
            esc_html__('Payment agreements','commerce-composition').'</h3>';
        // Reuse WooCommerce's actual checkout/terms.php template and its hooks.
        // The original first call above was suppressed only on advance order-pay.
        // This does not clone fields or change WooCommerce's name="terms" validator.
        self::$renderingNativeTerms=true;
        try {
            wc_get_template('checkout/terms.php');
        } finally {
            self::$renderingNativeTerms=false;
        }
        echo '<label class="mad4b-advance-accept">';
        echo '<input type="checkbox" name="request_advance_accept" value="1" required />';
        echo '<span>'.esc_html($fullDue
            ? __('I have reviewed and accept the booking, full payment, cancellation and refund terms. I understand payment does not confirm the trip.','commerce-composition')
            : __('I have reviewed and accept the booking, advance payment, cancellation and refund terms. I understand this payment does not confirm the trip.','commerce-composition')
        ).'</span>';
        echo '</label></section>';
    }
}
add_action('plugins_loaded',['MAD4B_Advance_Checkout_UI','boot'],100);
}
