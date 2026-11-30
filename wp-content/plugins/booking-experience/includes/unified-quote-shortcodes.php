<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Portable UI component: real price is always calculated by the REST server. */
add_shortcode('booking_experience_transport_quote',static function($attrs){
 $attrs=shortcode_atts(['id'=>0],$attrs,'booking_experience_transport_quote');
 $id=absint($attrs['id'])?:get_the_ID();
 if(function_exists('service_channel_allowed')&&!service_channel_allowed('transportations','standalone'))return '';
 if(get_post_type($id)!=='transportations'||get_post_status($id)!=='publish')return '';
 if(get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!==''&&
    !current_user_can('manage_woocommerce'))return '';
 if(!function_exists('shared_product_resolve_price_unit'))return '';
 $unit=\shared_product_resolve_price_unit($id);if(is_wp_error($unit))return '';
 $field=['per_person'=>'persons','per_room'=>'rooms','per_cabin'=>'cabins',
  'per_vehicle'=>'vehicles','per_day'=>'days','per_trip'=>'trips','table'=>'tables'][$unit['unit']]??null;
 if(!$field)return '';
 $key='transport-preview-'.wp_generate_uuid4();$endpoint=rest_url('booking-experience/v1/quote-preview');
 ob_start();?>
 <section id="<?php echo esc_attr($key); ?>" class="booking-experience-transport-quote"
  data-quote-endpoint="<?php echo esc_url($endpoint); ?>" data-transport-id="<?php echo (int)$id; ?>"
  data-quantity-field="<?php echo esc_attr($field); ?>">
  <label><?php echo esc_html($unit['label']); ?>
   <input type="number" min="1" max="999" step="1" value="1" class="transport-quote-quantity"></label>
  <button type="button" class="transport-quote-action"><?php esc_html_e('Preview price','woocommerce'); ?></button>
  <output class="transport-quote-result" aria-live="polite"></output>
  <small><?php esc_html_e('Price preview only; availability and booking are not confirmed.','woocommerce'); ?></small>
 </section>
 <script>(function(){
 const root=document.getElementById(<?php echo wp_json_encode($key); ?>);if(!root)return;
 const btn=root.querySelector('.transport-quote-action'),out=root.querySelector('.transport-quote-result');
 btn.addEventListener('click',async function(){
  const n=Number(root.querySelector('.transport-quote-quantity').value);
  if(!Number.isInteger(n)||n<1||n>999){out.textContent='Invalid quantity';return;}
  out.textContent='Calculating…';btn.disabled=true;
  try{const res=await fetch(root.dataset.quoteEndpoint,{method:'POST',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({domain:'transportation',transport_id:Number(root.dataset.transportId),
    quantities:{[root.dataset.quantityField]:n}})});
   const data=await res.json();
   out.textContent=res.ok&&data.preview_price!==undefined
     ?new Intl.NumberFormat(undefined,{style:'currency',currency:data.currency}).format(Number(data.preview_price))
     :'Price on request';
  }catch(e){out.textContent='Price on request';}finally{btn.disabled=false;}
 });
 })();</script>
 <?php return ob_get_clean();
});
