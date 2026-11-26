<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** The existing Fluent parser owns payment-field discovery. No schema guessing. */
function booking_experience_bank_binding(int $fid,int $tour,int $rate):?array {
 $provider='Commerce_Operations_Intake_Source_Bridge';$parser='FluentForm\\App\\Services\\Parser\\Form';
 if(!is_callable([$provider,'verified_mapping'])||!class_exists($parser))return null;
 $m=$provider::verified_mapping($fid);if(is_wp_error($m)||($m['date_meaning']??null)!=='requested_arrival'||!isset($m['date'],$m['adults'],$m['children'],$m['infants']))return null;
 global $wpdb;$record=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}fluentform_forms WHERE id=%d AND status='published' LIMIT 1",$fid));
 if(!is_object($record))return null;
 try{if((new $parser($record))->hasPaymentFields())return null;}catch(\Throwable $e){return null;}
 return ['formId'=>$fid,'tourId'=>$tour,'rateId'=>$rate,'fields'=>array_intersect_key($m,array_flip(['date','adults','children','infants','flex_to']))];
}
/** Plan from the native eligible Rate query and original policy, not request attributes. */
function booking_experience_rate_form_bank(array $policy):?array {
 $c=$policy['context'];$cfg=$policy['effective'];$tour=(int)$c['product_id'];$owner='Commerce\\Composition\\RequestAdvancePayments';$router='Commerce\\Composition\\FormRouter';
 if($c['domain']!=='tour'||$c['rate_id']||!$policy['forms']['booking']||!in_array($cfg['display_mode'],['booking_only','dual_tabs','dual_select'],true)||$cfg['payment_plan']!=='request_only'||!function_exists('shared_product_eligible_tour_rate_ids')||!is_callable([$owner,'nativeRateMountToken'])||!is_callable([$router,'templateIdentity']))return null;
 $p=$owner::policy($tour,0);if(($p['enabled']??null)!=='no'&&($p['mode']??null)!=='request_only')return null;
 $base=$router::templateIdentity($tour);if(is_wp_error($base)||!is_int($base['booking_form_id']??null)||$base['booking_form_id']===$base['inquiry_form_id'])return null;
 $fid=$base['booking_form_id'];$payment='Commerce\\Composition\\SingleFluentPaymentRouter';if(is_callable([$payment,'config'])){$pc=$payment::config();if(($pc['enabled']??'no')==='yes'&&(int)($pc['form_id']??0)===$fid)return null;}
 $binding=booking_experience_bank_binding($fid,$tour,0);if(!$binding)return null;
 $contexts=['0'=>['binding'=>$binding,'mount'=>null]];$forms=[$fid=>0];$blocked=[];
 // Bound by distinct rendered form cost, not number of native Rates. Opt-in review only.
 $budget=max(1,min(8,(int)apply_filters('booking_experience_rate_form_bank_budget',4,$tour)));
 foreach(\shared_product_eligible_tour_rate_ids($tour) as $rid){
  if(!is_int($rid)||$rid<1)continue;
  $route=$router::templateIdentity($tour,$rid);$rp=booking_experience_policy_resolve($tour,0,$rid);
  if(is_wp_error($route)||is_wp_error($rp)||$route['mode']!==$base['mode']||$route['inquiry_form_id']!==$base['inquiry_form_id']||$rp['effective']['payment_plan']!=='request_only'||!is_int($route['booking_form_id']??null)||$route['booking_form_id']===$route['inquiry_form_id']){$blocked[]=$rid;continue;}
  $id=$route['booking_form_id'];$mount=$owner::nativeRateMountToken($tour,$rid,$id);
  if(!$mount||(!isset($forms[$id])&&count($forms)>=$budget)){$blocked[]=$rid;continue;}
  $b=booking_experience_bank_binding($id,$tour,$rid);if(!$b){$blocked[]=$rid;continue;}
  $contexts[(string)$rid]=['binding'=>$b,'mount'=>$mount];if(!isset($forms[$id]))$forms[$id]=$rid;
 }
 if(count($contexts)<2)return null;
 return ['tour'=>$tour,'contexts'=>$contexts,'forms'=>$forms,'blocked_rates'=>$blocked];
}
function booking_experience_render_rate_form_bank(array $bank):string {
 $owner='Commerce\\Composition\\RequestAdvancePayments';$asset=dirname(__DIR__).'/assets/rate-form-bank.js';if(!is_readable($asset))return '';
 wp_enqueue_script('booking-experience-rate-form-bank',plugins_url('assets/rate-form-bank.js',dirname(__DIR__).'/booking-experience.php'),[],(string)filemtime($asset),true);
 ob_start();echo '<div data-mad4b-rate-form-bank="'.esc_attr(wp_json_encode((object)$bank['contexts'])).'" data-tour="'.esc_attr($bank['tour']).'">';
 echo '<p data-rate-form-status role="status" aria-live="polite" hidden>'.esc_html(__('Booking form unavailable for this rate. Choose another rate or use the inquiry option.','booking-experience')).'</p>';
 foreach($bank['forms'] as $fid=>$rid){
  $render=static fn()=>do_shortcode('[fluentform id="'.(int)$fid.'"]');
  echo '<div data-rate-form-slot="'.esc_attr($fid).'"'.($rid?' hidden inert':' data-mad4b-native-booking-binding="'.esc_attr(wp_json_encode($bank['contexts']['0']['binding'])).'"').'>';
  echo $rid?$owner::withNativeRenderScope($bank['tour'],$rid,(int)$fid,$render):$render();echo '</div>';
 }
 echo '</div>';return ob_get_clean();
}
