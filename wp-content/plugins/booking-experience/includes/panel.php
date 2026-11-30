<?php
namespace BookingExperience;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** Cross-environment Elementor Shortcode/Fluent Forms adapter; no cart/order/charge writes. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/rate-form-bank.php';

/** Augment the EXISTING server-authoritative Tours preview response, never client-submitted money. */
add_filter('rest_request_after_callbacks',static function($response,$handler,$request){
 if(!($request instanceof WP_REST_Request)||$request->get_route()!=='/shared-product/v1/booking-preview'
  ||is_wp_error($response)||!($response instanceof WP_REST_Response)
  ||$response->get_status()>=400)return $response;
 $data=$response->get_data();
 if(!is_array($data)||empty($data['tour_id'])||empty($data['rate_id']))return $response;
 $policy=booking_experience_policy_resolve((int)$data['tour_id'],0,(int)$data['rate_id']);
 if(is_wp_error($policy)){
  $data['payment_policy_note']=$policy->get_error_code();$response->set_data($data);return $response;
 }
 $data['experience_mode']=$policy['effective']['display_mode'];
 // A mixed-currency quote explicitly refuses deposit breakdown: no unapproved FX assumptions.
 if(!empty($data['mixed_currency'])){
  $data['payment_policy_note']='mixed_currency_no_deposit_preview';
 }else{
  $preview=booking_experience_deposit_preview($data,$policy['effective']);
  if(is_wp_error($preview))$data['payment_policy_note']=$preview->get_error_code();
  else $data['payment_preview']=$preview;
 }
 $response->set_data($data);
 return $response;
},20,3);

$booking_experience_render_panel = static function($atts){
 $a=shortcode_atts(['post_id'=>'0','rate_id'=>'0','unit_id'=>'0','dynamic_rates'=>'no'],$atts,'booking_experience_panel');
 $post_id=absint($a['post_id']);
 if(!$post_id){
  $qid=get_queried_object_id();
  $post_id=booking_experience_type_is_managed(get_post_type($qid))?(int)$qid:(int)get_the_ID();
 }
 $policy=booking_experience_policy_resolve($post_id,absint($a['unit_id']),absint($a['rate_id']));
 if(is_wp_error($policy)){
  return current_user_can('manage_options')?'<p class="shared-booking-panel-error">'.esc_html($policy->get_error_code()).'</p>':'';
 }
 $cfg=$policy['effective'];$id='booking-experience-actions-'.wp_generate_uuid4();
 $mode=$cfg['display_mode'];
 $types=in_array($mode,['dual_tabs','dual_select'],true)?['inquiry','booking']:
  [$mode==='booking_only'?'booking':'inquiry'];
 $available=[];
 foreach($types as $type)if($policy['forms'][$type])$available[]=$type;
 if(!$available){
  return current_user_can('manage_options')?'<p>Forms unavailable. Check configured Fluent Form IDs.</p>':'';
 }
 $selected=$available[0];
 $labels=['inquiry'=>'Ask a question','booking'=>'Request booking'];
 $plan=$cfg['payment_plan'];
 $bank=$a['dynamic_rates']==='yes'?booking_experience_rate_form_bank($policy):null;
 ob_start();
 ?>
 <section class="booking-experience-panel" id="<?php echo esc_attr($id); ?>" data-domain="<?php echo esc_attr($policy['context']['domain']); ?>"
  data-product="<?php echo esc_attr($policy['context']['product_id']); ?>" data-layout="<?php echo esc_attr($mode); ?>">
  <style>
   #<?php echo esc_attr($id); ?>{border:1px solid #dce6ec;border-radius:16px;padding:22px;background:#fff;color:#10263f}
   #<?php echo esc_attr($id); ?> .shared-booking-modes{display:flex;gap:9px;margin:0 0 16px}
   #<?php echo esc_attr($id); ?> .shared-booking-modes button{border:1px solid #dce6ec;border-radius:8px;background:#f7f9fc;padding:12px 18px;cursor:pointer;flex:1;color:#10263f}
   #<?php echo esc_attr($id); ?> .shared-booking-modes button[aria-selected="true"]{background:#10263f;color:#fff}
   #<?php echo esc_attr($id); ?> select.shared-booking-switch{width:100%;margin-bottom:16px;max-width:100%;padding:12px}
   #<?php echo esc_attr($id); ?> [hidden]{display:none!important}
   #<?php echo esc_attr($id); ?> .shared-booking-quote-note{background:#f4f7fa;padding:12px;border-radius:8px;font-size:14px;margin:12px 0}
   #<?php echo esc_attr($id); ?> .shared-booking-customer-note{color:#596a7a;font-size:13px;margin:10px 0}
   @media(max-width:767px){#<?php echo esc_attr($id); ?>{padding:14px}}
  </style>
  <?php if(count($available)>1&&$mode==='dual_tabs'):?>
    <div class="shared-booking-modes" role="tablist" aria-label="Inquiry or booking">
     <?php foreach($available as $type):?>
      <button type="button" role="tab" id="<?php echo esc_attr($id.'-tab-'.$type); ?>" aria-controls="<?php echo esc_attr($id.'-panel-'.$type); ?>" aria-selected="<?php echo $type===$selected?'true':'false'; ?>" tabindex="<?php echo $type===$selected?'0':'-1'; ?>" data-mode="<?php echo esc_attr($type); ?>"><?php echo esc_html($labels[$type]); ?></button>
     <?php endforeach;?>
    </div>
  <?php elseif(count($available)>1&&$mode==='dual_select'):?>
    <label for="<?php echo esc_attr($id.'-chooser'); ?>">How would you like to continue?</label>
    <select class="shared-booking-switch" id="<?php echo esc_attr($id.'-chooser'); ?>">
     <?php foreach($available as $type):?><option value="<?php echo esc_attr($type); ?>"><?php echo esc_html($labels[$type]); ?></option><?php endforeach;?>
    </select>
  <?php endif;?>
  <?php foreach($available as $type):?>
   <div id="<?php echo esc_attr($id.'-panel-'.$type); ?>" class="shared-booking-panel-body" data-body="<?php echo esc_attr($type); ?>" role="<?php echo $mode==='dual_tabs'?'tabpanel':'region'; ?>"
    <?php if($mode==='dual_tabs')echo 'aria-labelledby="'.esc_attr($id.'-tab-'.$type).'"'; ?>
    <?php
    // The native panel identifies its exact rendered booking form; no template ID or guessed field names.
    $projectionOwner='Commerce\\Composition\\RequestAdvancePayments';$paymentOwner='Commerce\\Composition\\SingleFluentPaymentRouter';
    $nonfinancial=false;
    if($type==='booking'&&($policy['context']['domain']??null)==='tour'&&is_callable([$projectionOwner,'policy'])){
     $nonfinancial=true;
     foreach(array_unique([0,(int)$policy['context']['rate_id']]) as $rid){
      $p=$projectionOwner::policy((int)$policy['context']['product_id'],$rid);
      if(($p['enabled']??null)!=='no'&&($p['mode']??null)!=='request_only')$nonfinancial=false;
     }
     if(is_callable([$paymentOwner,'config'])){$pc=$paymentOwner::config();if(($pc['enabled']??'no')==='yes'&&(int)($pc['form_id']??0)===(int)$cfg['booking_form_id'])$nonfinancial=false;}
    }
    if(!$bank&&$nonfinancial&&is_callable(['Commerce_Operations_Intake_Source_Bridge','verified_mapping'])){
      $fid=(int)$cfg['booking_form_id'];$mapping=\Commerce_Operations_Intake_Source_Bridge::verified_mapping($fid);
      if(!is_wp_error($mapping)&&($mapping['date_meaning']??null)==='requested_arrival'&&isset($mapping['date'],$mapping['adults'],$mapping['children'],$mapping['infants'])){
       $binding=['formId'=>$fid,'tourId'=>(int)$policy['context']['product_id'],'rateId'=>(int)$policy['context']['rate_id'],'fields'=>array_intersect_key($mapping,array_flip(['date','adults','children','infants','flex_to']))];
       echo ' data-mad4b-native-booking-binding="'.esc_attr(wp_json_encode($binding)).'"';
      }
    }
    echo $type!==$selected?'hidden':''; ?>>
    <h3><?php echo esc_html($labels[$type]); ?></h3>
    <div class="shared-booking-quote-note" role="status" aria-live="polite" data-price-preview hidden></div>
    <?php if($type==='booking'):?>
     <p class="shared-booking-customer-note">Booking request only. Availability, final price and payment are confirmed separately.</p>
     <?php if($plan!=='request_only'):?>
      <div class="shared-booking-quote-note" role="status" aria-live="polite" data-payment-preview>
       <?php echo esc_html('Advance payment: '.str_replace('_',' ',$plan).'. Select an eligible rate to preview the amounts. No payment is collected here.'); ?>
      </div>
     <?php endif;?>
    <?php endif;?>
    <?php
      // Fluent Forms shortcode is reconstructed from an integer vetted against its published registry.
      $form_id=(int)$cfg[$type.'_form_id'];
      $render=static fn()=>do_shortcode('[fluentform id="'.$form_id.'"]');
      $owner='Commerce\\Composition\\RequestAdvancePayments';
      $context=$policy['context'];
      if($type==='booking'&&$bank)echo booking_experience_render_rate_form_bank($bank);
      elseif(($context['domain']??null)==='tour'&&!empty($context['rate_id'])&&is_callable([$owner,'withNativeRenderScope']))
       echo $owner::withNativeRenderScope((int)$context['product_id'],(int)$context['rate_id'],$form_id,$render);
      else echo $render();
    ?>
    <?php if($type==='booking'):?><p class="shared-booking-customer-note">Submitting this form sends a request; it does not reserve inventory or charge a deposit.</p><?php endif;?>
   </div>
  <?php endforeach;?>
 </section>
 <script>
 (function(){'use strict';
 const root=document.getElementById(<?php echo wp_json_encode($id); ?>);
 if(!root)return;
 const buttons=[...root.querySelectorAll('[role="tab"][data-mode]')];
 const chooser=root.querySelector('select.shared-booking-switch');
 function show(type){
  for(const panel of root.querySelectorAll('[data-body]'))panel.hidden=panel.dataset.body!==type;
  buttons.forEach(b=>{const active=b.dataset.mode===type;b.setAttribute('aria-selected',String(active));b.tabIndex=active?0:-1;});
  if(chooser)chooser.value=type;
 }
 buttons.forEach(b=>{b.addEventListener('click',()=>show(b.dataset.mode));b.addEventListener('keydown',e=>{
  if(!['ArrowRight','ArrowLeft','Home','End'].includes(e.key))return;
  e.preventDefault();const i=buttons.indexOf(b);
  const next=e.key==='Home'?0:e.key==='End'?buttons.length-1:(i+(e.key==='ArrowRight'?1:-1)+buttons.length)%buttons.length;
  buttons[next].focus();show(buttons[next].dataset.mode);
 });});
 if(chooser)chooser.addEventListener('change',()=>show(chooser.value));
 const pay=root.querySelector('[data-payment-preview]');
 const amountBoxes=[...root.querySelectorAll('[data-price-preview]')];
 const waiting=pay?.textContent||'';
 const handlePricePreview=e=>{
  if(Number(e.detail?.productId??e.detail?.tourId)!==Number(root.dataset.product))return;
  const q=e.detail?.paymentPreview;
  if(!q || !['illustrative_deposit_only_not_payable','request_only_no_deposit'].includes(q.status)){
   amountBoxes.forEach(box=>{box.hidden=true;box.textContent='';});if(pay)pay.textContent=waiting;return;
  }
  const fmt=n=>Number(n).toLocaleString(undefined,{minimumFractionDigits:q.scale,maximumFractionDigits:q.scale});
  amountBoxes.forEach(box=>{box.hidden=false;box.textContent='Server price preview: '+q.currency+' '+fmt(q.total)+'. Final availability and amount require confirmation.';});
  if(!pay)return;
  if(q.status!=='illustrative_deposit_only_not_payable'){pay.textContent=waiting;return;}
  pay.textContent='Server estimate · '+q.currency+' '+fmt(q.total)+
    ' total · '+q.percentage+'% initial amount: '+q.currency+' '+fmt(q.preview_initial_amount)+
    ' · Remaining balance: '+q.currency+' '+fmt(q.preview_balance_amount)+
    '. Preview only. No payment, confirmation or reservation.';
 };
 document.addEventListener('booking-experience-price-preview',handlePricePreview);
 document.addEventListener('shared-booking-price-preview',handlePricePreview);
 })();
 </script>
 <?php return ob_get_clean();
};
add_shortcode('booking_experience_panel',$booking_experience_render_panel);
add_shortcode('shared_booking_action_panel',$booking_experience_render_panel);
