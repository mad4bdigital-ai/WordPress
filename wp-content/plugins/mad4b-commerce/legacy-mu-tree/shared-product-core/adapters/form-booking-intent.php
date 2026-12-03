<?php
/** runtime-authorized Fluent Forms compatibility and optional per-traveler collection. */
if (!defined('ABSPATH') || (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || MAD4B_COMMERCE_RUNTIME_ENABLED!==true)) return;
/**
 * Fluent Form Arrival Date datetime uses d-M-y, e.g. 15-Aug-26.
 * Normalize strictly to ISO at intake. Booking v2 calls it travel_date.
 */
function shared_product_fluent_arrival_iso($raw){
 if(!is_scalar($raw) && $raw!==null)return new WP_Error('invalid_booking_date');
 $value=trim((string)($raw??''));
 if($value==='')return '';
 if(preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$value,$parts)){
  $year=(int)$parts[1];$month=(int)$parts[2];$day=(int)$parts[3];
 }elseif(preg_match('/^([0-9]{1,2})-([A-Za-z]{3})-([0-9]{2}|[0-9]{4})$/D',$value,$parts)){
  $months=['jan'=>1,'feb'=>2,'mar'=>3,'apr'=>4,'may'=>5,'jun'=>6,
           'jul'=>7,'aug'=>8,'sep'=>9,'oct'=>10,'nov'=>11,'dec'=>12];
  $month=$months[strtolower($parts[2])]??0;
  $day=(int)$parts[1];$year=(int)$parts[3];
  if(strlen($parts[3])===2)$year+=2000;
 }else{return new WP_Error('invalid_booking_date');}
 if($year<2000||$year>2100||!checkdate($month,$day,$year))
  return new WP_Error('invalid_booking_date');
 return sprintf('%04d-%02d-%02d',$year,$month,$day);
}
/** Resolve an explicitly mapped, published native Fluent form. No booking grant. */
function shared_product_booking_intake_mapping($form_id){
 if((!is_int($form_id)&&!is_string($form_id))||!($id=filter_var($form_id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])))return new WP_Error('unsupported_booking_form');
 if(!is_callable(['Commerce_Operations_Intake_Source_Bridge','verified_mapping']))return new WP_Error('booking_intake_mapping_provider_unavailable');
 return Commerce_Operations_Intake_Source_Bridge::verified_mapping($id);
}
/** Context is supplied by the native server caller, never copied from submitted fields. */
function shared_product_form_booking_intent($form_id,$input,array $context=[]){
 if(!is_array($input))return new WP_Error('unsupported_booking_form');
 $mapping=shared_product_booking_intake_mapping($form_id);if(is_wp_error($mapping))return $mapping;
 $id=(int)$form_id;$kind='request';
 if($context){
  if(array_diff(array_keys($context),['product_id','rate_id'])||!is_int($context['product_id']??null)||$context['product_id']<1||!is_int($context['rate_id']??0)||($context['rate_id']??0)<0)return new WP_Error('booking_intake_context_invalid');
  $router='Commerce\\Composition\\FormRouter';
  if(!is_callable([$router,'templateIdentity']))return new WP_Error('booking_intake_policy_provider_unavailable');
  $identity=$router::templateIdentity($context['product_id'],$context['rate_id']??null);
  if(is_wp_error($identity))return $identity;
  $book=($identity['booking_form_id']??null)===$id;$inquiry=($identity['inquiry_form_id']??null)===$id;
  if((!$book&&!$inquiry)||($identity['checkout_authority']??null)!==false)return new WP_Error('booking_intake_form_context_mismatch');
  if($book&&!$inquiry&&$mapping['date_meaning']==='requested_arrival')$kind='booking_candidate';
 }
 $counts=[];
 foreach(['adults','children','infants'] as $k){
  // Do not silently classify uncollected children/infants as zero.
  if(!isset($mapping[$k])||!array_key_exists($mapping[$k],$input))return new WP_Error('booking_intake_counts_incomplete');
  $v=$input[$mapping[$k]];
  if(!is_int($v)&&!is_string($v))return new WP_Error('invalid_traveler_count');
  $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$k==='adults'?1:0,'max_range'=>100]]);
  if($n===false)return new WP_Error('invalid_traveler_count');$counts[$k]=$n;
 }
 $total=array_sum($counts);if($total>100)return new WP_Error('too_many_travelers');
 $date=shared_product_fluent_arrival_iso($input[$mapping['date']]??'');
 $end=shared_product_fluent_arrival_iso(isset($mapping['flex_to'])?($input[$mapping['flex_to']]??''):'');
 if(is_wp_error($date))return $date;if(is_wp_error($end))return $end;
 $flex=$end!==''||($input['tour_date_flexibility']??'false')==='true';
 if(!$date)return new WP_Error('booking_intake_date_missing');
 if($flex&&(!$end||$end<$date))return new WP_Error('invalid_flexible_window');
 $opt_in=filter_var($input['shared_traveler_details_opt_in']??false,FILTER_VALIDATE_BOOLEAN);
 $rows=$input['shared_traveler_details']??[];
 if(!$opt_in && $rows)return new WP_Error('traveler_details_without_optin');
 if(!is_array($rows)||count($rows)>$total)return new WP_Error('traveler_rows_out_of_range');
 $travelers=[];
 if($opt_in){
  foreach($rows as $i=>$row){
   if(!is_array($row))return new WP_Error('invalid_traveler_row');
   $name=$row['name']??'';
   if(!is_string($name)||strlen($name)>480||!preg_match('/^[^\p{C}]*$/uD',$name))return new WP_Error('invalid_traveler_name');
   $name=trim($name);
   if($name!==''&&(!preg_match('/\p{L}/u',$name)||preg_match('/[<>]/',$name)||preg_match('/^.{121}/us',$name)))return new WP_Error('invalid_traveler_name');
   $age=$row['age']??null;$gender=$row['gender']??'';$nationality=$row['nationality']??'';
   if($age!==null&&$age!==''&&filter_var($age,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>120]])===false)return new WP_Error('invalid_traveler_age');
   if(!in_array($gender,['','female','male','other','prefer_not_to_say'],true))return new WP_Error('invalid_traveler_gender');
   if(!is_string($nationality)||($nationality!==''&&!preg_match('/^[A-Z]{2}$/D',$nationality)))return new WP_Error('invalid_traveler_nationality');
   $travelers[]=['name'=>$name,'age'=>$age===''?null:($age===null?null:(int)$age),'gender'=>$gender,'nationality'=>$nationality];
  }
 }
 $services=array_values(array_intersect((array)($input['checkbox_Services']??[]),['Tours','Properties','Transportations']));
 $mode=$flex||!empty($services)?'request':$kind;
 return ['schema'=>1,'source_form_id'=>$id,'source_date_field'=>$mapping['date'],'date_meaning'=>$mapping['date_meaning'],'mode'=>$mode,'counts'=>$counts,'total_travelers'=>$total,
  'dates'=>['start'=>$date,'flexible'=>$flex,'end'=>$flex?$end:null],
  'services'=>$services,'selected_posts'=>array_filter(array_map('absint',[$input['cpt_selection']??0,$input['cpt_selection_1']??0,$input['cpt_selection_2']??0])),
  'traveler_details_opt_in'=>$opt_in,'traveler_details'=>$travelers,'status'=>'normalized_only_not_checkout_authority'];
}
/** Embed beside an existing Fluent Form; optional rows never replace server-side validation. */
add_shortcode('shared_product_traveler_repeater',static function($a){
 $a=shortcode_atts(['form_id'=>''],$a);
 $id=$a['form_id'];
 if($id===''){
  $router='Commerce\\Composition\\FormRouter';$product=function_exists('get_queried_object_id')?(int)get_queried_object_id():0;
  if(!$product||!is_callable([$router,'templateIdentity']))return '';
  $identity=$router::templateIdentity($product);if(is_wp_error($identity))return '';
  $id=$identity['booking_form_id']??$identity['inquiry_form_id']??0;
 }
 $mapping=shared_product_booking_intake_mapping($id);if(is_wp_error($mapping)||!isset($mapping['adults'],$mapping['children'],$mapping['infants']))return '';
 $id=(int)$id;$adult=$mapping['adults'];$child=$mapping['children'];$infant=$mapping['infants'];
 $uid='shared-travelers-'.wp_generate_uuid4();
 ob_start(); ?>
 <section id="<?php echo esc_attr($uid); ?>" class="shared-traveler-repeater" data-form-id="<?php echo esc_attr($id); ?>" data-count-fields="<?php echo esc_attr(implode(',',[$adult,$child,$infant])); ?>">
  <label><input type="checkbox" name="shared_traveler_details_opt_in" value="1"> <?php esc_html_e('Add individual traveler details (optional)','woocommerce'); ?></label>
  <div class="shared-traveler-rows" aria-live="polite"></div>
 </section>
 <style>.shared-traveler-rows{display:grid;gap:12px;margin-top:12px}.shared-traveler-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:10px;padding:12px;border:1px solid #ddd;border-radius:8px}.shared-traveler-row label{display:grid;gap:4px}.shared-traveler-row input,.shared-traveler-row select{max-width:100%;min-width:0}</style>
 <script>(function(){const root=document.getElementById(<?php echo wp_json_encode($uid); ?>);if(!root)return;const form=root.closest('form')||document.querySelector('form.fluent_form_'+root.dataset.formId);if(!form)return;const box=root.querySelector('input[type=checkbox]'),out=root.querySelector('.shared-traveler-rows');const names=root.dataset.countFields.split(',');function render(){const count=Math.min(100,names.reduce((sum,n)=>sum+Math.max(0,parseInt(form.querySelector('[name="'+n+'"]')?.value||'0',10)||0),0));const old=Array.from(out.children).map(el=>({name:el.querySelector('[data-field=name]')?.value||'',age:el.querySelector('[data-field=age]')?.value||'',gender:el.querySelector('[data-field=gender]')?.value||'',nationality:el.querySelector('[data-field=nationality]')?.value||''}));out.replaceChildren();if(!box.checked)return;for(let i=0;i<count;i++){const row=document.createElement('div');row.className='shared-traveler-row';const fields=[['name','text','Traveler full name (optional)'],['age','number','Age'],['gender','select','Gender'],['nationality','text','Nationality (ISO country code)']];fields.forEach(([field,type,label])=>{const wrap=document.createElement('label');wrap.textContent=label;let input;if(type==='select'){input=document.createElement('select');[['','Prefer not to specify'],['female','Female'],['male','Male'],['other','Other'],['prefer_not_to_say','Prefer not to say']].forEach(([v,t])=>input.add(new Option(t,v)));}else{input=document.createElement('input');input.type=type;if(field==='age'){input.min='0';input.max='120';}if(field==='name'){input.maxLength=120;input.autocomplete='off';}if(field==='nationality'){input.maxLength=2;input.placeholder='EG';}}input.name='shared_traveler_details['+i+']['+field+']';input.dataset.field=field;input.value=old[i]?.[field]||'';wrap.append(input);row.append(wrap);});out.append(row);}}box.addEventListener('change',render);names.forEach(n=>form.querySelector('[name="'+n+'"]')?.addEventListener('input',render));render();})();</script>
 <?php return ob_get_clean();
});
