<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Elementor Shortcode widget; does not change existing transportation template. */
add_shortcode('booking_tour_stay_options',static function($attrs){
 $attrs=shortcode_atts(['tour_id'=>0,'rate_id'=>0,'context'=>'tour','display'=>'full'],$attrs,'booking_tour_stay_options');
 $scope=(string)$attrs['context'];
 if(!in_array($scope,['tour','rate'],true))return '';
 $tour=absint($attrs['tour_id']);
 $selected=absint($attrs['rate_id']);
 if($scope==='rate'){
  // This reusable section is rendered within a rate listing, not a tour
  // page. Resolve the current listing object and validate its relationship.
  if(!$selected&&function_exists('jet_engine')){
   $listing=jet_engine()->listings->data??null;
   if(is_object($listing)&&is_callable([$listing,'get_current_object'])){
    $object=$listing->get_current_object();
    if($object instanceof \WP_Post&&$object->post_type==='tour-rates')$selected=(int)$object->ID;
   }
  }
  if(!$selected){
   $current=absint(get_the_ID());
   if(get_post_type($current)==='tour-rates')$selected=$current;
  }
  if(!$selected){
   $queried=absint(get_queried_object_id());
   if(get_post_type($queried)==='tour-rates')$selected=$queried;
  }
  $ratePost=$selected?get_post($selected):null;
  if(!$ratePost||$ratePost->post_type!=='tour-rates'||$ratePost->post_status!=='publish')return '';
  $linkedTour=absint(get_post_meta($selected,'related_tour_id',true));
  if(!$linkedTour||($tour&&$tour!==$linkedTour))return '';
  $tour=$linkedTour;
  if(!elementor_eligible_rate($ratePost))return '';
  $rates=[$ratePost]; // each accordion item owns only its own selected Rate
 }else{
  if(!$tour){$queried=get_queried_object_id();$tour=get_post_type($queried)==='tours-and-activities'?$queried:absint(get_the_ID());}
  $rates=get_posts(['post_type'=>'tour-rates','post_status'=>'publish','posts_per_page'=>1000,'no_found_rows'=>true,
   'meta_key'=>'related_tour_id','meta_value'=>$tour,'orderby'=>'menu_order ID','order'=>'ASC']);
  $rates=array_values(array_filter($rates,static function($rate){return elementor_eligible_rate($rate)!==null;}));
  if(!$rates)return '';
  if(!$selected||!in_array($selected,array_column($rates,'ID'),true))$selected=$rates[0]->ID;
 }
 if(get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return '';
 if(!current_user_can('manage_woocommerce')&&
    (get_post_meta($tour,'_booking_experience_qa_pricing_fixture',true)!==''||
     get_post_meta($selected,'_booking_experience_qa_pricing_fixture',true)!==''))return '';
 $key='tour-stay-'.wp_generate_uuid4();
 $discover=discovery_enabled('tour');
 $discoveryConfig=$discover?discovery_settings():[];
 $destinations=$discover?destination_source_terms($tour):[];
 $discovery_url=rest_url('booking-experience/v1/destination-discovery');
 if($attrs['display']==='discovery'){
  if(!$destinations||($discoveryConfig['date_policy']??'optional')==='future_required')return '';
  ob_start();?>
  <div id="<?php echo esc_attr($key); ?>" data-tour="<?php echo (int)$tour; ?>">
  <div class="booking-follow-on-discovery" data-follow-on-discovery data-api="<?php echo esc_url($discovery_url); ?>">
   <h3><?php esc_html_e('Explore the destination after your tour','woocommerce'); ?></h3>
   <label><?php esc_html_e('Destination','woocommerce'); ?>
    <select data-follow-on-destination><option value=""><?php esc_html_e("Choose a destination","woocommerce"); ?></option><?php foreach($destinations as $location): ?>
     <option value="<?php echo (int)$location['id']; ?>"><?php echo esc_html($location['name']); ?></option>
    <?php endforeach; ?></select></label>
   <div data-follow-on-result aria-live="polite"></div>
   <p><small><?php esc_html_e('Suggestions are based on destination. Departure dates, prices and availability require confirmation.','woocommerce'); ?></small></p>
  </div>
  </div>
 <script>(function(){
  const root=document.getElementById(<?php echo wp_json_encode($key); ?>);
  const box=root?.querySelector('[data-follow-on-discovery]');if(!box)return;
  const button=box.querySelector('[data-follow-on-destination]'),result=box.querySelector('[data-follow-on-result]');
  const make=(tag,value)=>{const e=document.createElement(tag);if(value)e.textContent=value;return e};
  button.addEventListener('change',async()=>{if(!button.value){result.replaceChildren();return;}
   result.replaceChildren(make('p','Finding services and experiences…'));button.disabled=true;
   const url=new URL(box.dataset.api,window.location.href);
   url.searchParams.set('source_type','tour');url.searchParams.set('source_id',root.dataset.tour);
   url.searchParams.set('destination_id',box.querySelector('[data-follow-on-destination]').value);
   // Results limit is owned by the JetEngine option page.
   try{const response=await fetch(url.href,{credentials:'same-origin'});const payload=await response.json();
    if(!response.ok)throw Error(payload.code||'destination_unavailable');
    result.replaceChildren();
    for(const [field,heading] of [['properties','Stay options'],['transportations','Transport options'],['tours','Tours to explore next'],['supplier_offers','Licensed partner experiences']]){
     if(!Array.isArray(payload[field])||!payload[field].length)continue;
     result.append(make('h4',heading));const list=make('ul');
     for(const row of payload[field]){
      const li=make('li');
      if(row.url){const a=make('a',row.title);const href=new URL(row.url,window.location.href);if(href.origin===window.location.origin){a.href=href.href;li.append(a)}else li.append(make('span',row.title));}
      else li.append(make('span',row.title));
      li.append(make('small',row.relation==='explicit_tour_rate_relation'?' · Linked by Tour Rate':
       field==='tours'?' · Departure unconfirmed':' · Details and price on request'));
      if(field==='supplier_offers')li.append(make('small',' · Operated by '+row.supplier_name));
      list.append(li);
     }
     result.append(list);
    }
    if(!result.children.length)result.append(make('p','No verified destination matches. Request a customized option.'));
   }catch(e){result.replaceChildren(make('p','Destination suggestions could not be loaded.'))}
   finally{button.disabled=false;}
  });
 })();</script>
 <?php return ob_get_clean();
 }
 $boards=[];$terms=get_terms(['taxonomy'=>'board-type','hide_empty'=>false]);
 if(!is_wp_error($terms))foreach($terms as $t)$boards[$t->term_id]=$t->name;
 $endpoints=['options'=>rest_url('booking-experience/v1/tour-stay-options'),
  'quote'=>rest_url('booking-experience/v1/tour-stay-quote')];
 ob_start();?>
 <section id="<?php echo esc_attr($key); ?>" class="booking-tour-stay-options" data-booking-context-root
  data-tour="<?php echo (int)$tour; ?>" data-current-rate="<?php echo (int)$selected; ?>">
  <h3><?php esc_html_e('Accommodation, Rooms & Meals','woocommerce'); ?></h3>
  <p><?php esc_html_e('Choose accommodation for each itinerary stage. Price is a preview; availability is not confirmed.','woocommerce'); ?></p>
  <label><?php esc_html_e('Tour Rate','woocommerce'); ?> <select data-tour-stay-rate>
   <?php foreach($rates as $rate): ?>
   <option value="<?php echo (int)$rate->ID; ?>" <?php selected($selected,$rate->ID); ?>><?php echo esc_html($rate->post_title); ?></option>
   <?php endforeach; ?></select></label>
  <label><?php esc_html_e('Departure date','woocommerce'); ?> <input type="date" data-tour-stay-departure></label>
  <div data-tour-stay-stages aria-live="polite"></div>
  <h4><?php esc_html_e('Internal Transportations','woocommerce'); ?></h4>
  <div data-tour-stay-transport></div>
  <button type="button" data-tour-stay-action><?php esc_html_e('Preview selections','woocommerce'); ?></button>
  <output data-tour-stay-result aria-live="polite"></output>
  <p><small><?php esc_html_e('Inquiry / estimate only. Room inventory, supplier confirmation and payment are separate.','woocommerce'); ?></small></p>
  <noscript><?php esc_html_e('Enable JavaScript to select accommodation options.','woocommerce'); ?></noscript>
  <?php if($destinations): ?>
  <div class="booking-follow-on-discovery" data-follow-on-discovery data-api="<?php echo esc_url($discovery_url); ?>">
   <h3><?php esc_html_e('Explore the destination after your tour','woocommerce'); ?></h3>
   <label><?php esc_html_e('Destination','woocommerce'); ?>
    <select data-follow-on-destination><?php foreach(array_slice($destinations,0,12) as $location): ?>
     <option value="<?php echo (int)$location['id']; ?>"><?php echo esc_html($location['name']); ?></option>
    <?php endforeach; ?></select></label>
   <label><?php echo esc_html(($discoveryConfig['date_policy']??'optional')==='future_required'?__('Explore from date (required)','woocommerce'):__('Explore from date (optional)','woocommerce')); ?>
    <input type="date" data-follow-on-after<?php if(($discoveryConfig["date_policy"]??"optional")==="future_required"): ?> required<?php endif; ?>></label>
   <button type="button" data-follow-on-search><?php esc_html_e('Show stays, transfers and next experiences','woocommerce'); ?></button>
   <div data-follow-on-result aria-live="polite"></div>
   <p><small><?php esc_html_e('Suggestions are based on destination. Departure dates, prices and availability require confirmation.','woocommerce'); ?></small></p>
  </div>
  <?php endif; ?>
 </section>
 <script>
 (function(){
  const root=document.getElementById(<?php echo wp_json_encode($key); ?>);if(!root)return;
  const endpoints=<?php echo wp_json_encode($endpoints); ?>;
  const boards=<?php echo wp_json_encode($boards,JSON_UNESCAPED_UNICODE); ?>;
  const el=(tag,cls,txt)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(txt!==undefined)e.textContent=txt;return e};
  const rate=root.querySelector('[data-tour-stay-rate]'),departure=root.querySelector('[data-tour-stay-departure]');
  const stages=root.querySelector('[data-tour-stay-stages]'),trans=root.querySelector('[data-tour-stay-transport]');
  const action=root.querySelector('[data-tour-stay-action]'),out=root.querySelector('[data-tour-stay-result]');
  const stateKey='booking:tour-stay:'+root.dataset.tour+':'+root.dataset.currentRate;
  const legacyStateKey='booking:tour-stay:'+root.dataset.tour;
  let catalog=null,requestNumber=0;
  const contextNotify=(name,detail)=>{
   if(!window.BookingContextBridge){
    (window.BookingContextPendingSelections=window.BookingContextPendingSelections||[]).push({root,name,detail});
   }
   root.dispatchEvent(new CustomEvent(name,{bubbles:true,detail}));
  };

  const fresh=(select,items,empty)=>{select.replaceChildren();select.add(new Option(empty,''));for(const item of items)select.add(new Option(item.label,String(item.id)))};
  const makeSelect=(className,label,items,empty)=>{const wrap=el('label','tour-stay-field');wrap.append(el('span','',label));const s=el('select',className);fresh(s,items,empty);wrap.append(s);return [wrap,s]};
  const fields=(part)=>({property:part.querySelector('.stage-property'),unit:part.querySelector('.stage-unit'),
   rate:part.querySelector('.stage-unit-rate'),board:part.querySelector('.stage-board'),extras:part.querySelector('.stage-extras')});
  const save=()=>{try{const values=[];for(const part of stages.querySelectorAll('[data-stage-key]')){
   const f=fields(part);values.push({key:part.dataset.stageKey,property:f.property.value,unit:f.unit.value,rate:f.rate.value,
    board:f.board.value,extras:[...f.extras.querySelectorAll('input:checked')].map(x=>x.value),
    rooms:part.querySelector('.stage-rooms').value,adults:part.querySelector('.stage-adults').value,
    children:part.querySelector('.stage-children').value,checkin:part.querySelector('.stage-checkin')?.value||'',checkout:part.querySelector('.stage-checkout')?.value||''});}
   sessionStorage.setItem(stateKey,JSON.stringify({schema:1,rate:rate.value,departure:departure.value,values,savedAt:Date.now()}));
  }catch(e){}};
  let restored=null;try{const data=JSON.parse(sessionStorage.getItem(stateKey)||sessionStorage.getItem(legacyStateKey)||'null');if(data&&data.schema===1&&Date.now()-data.savedAt<86400000){restored=data;const exists=[...rate.options].some(x=>x.value===String(data.rate));if(exists)rate.value=String(data.rate);departure.value=data.departure||'';}}catch(e){}
  function stageCard(stage,properties,simple){
   const part=el('fieldset','tour-stay-stage');part.dataset.stageKey=stage.key;
   part.append(el('legend','',stage.label+(simple?' · choose one option':' · days '+(stage.day_offset+1)+'–'+(stage.day_offset+stage.nights))));
   const [propWrap,prop]=makeSelect('stage-property','Property',stage.properties.map(id=>({id,label:properties[id]?.name||('Property #'+id)})),'Select a property');part.append(propWrap);
   const [unitWrap,unit]=makeSelect('stage-unit','Unit / room',[],'Select a property first');part.append(unitWrap);
   const [rateWrap,rateSel]=makeSelect('stage-unit-rate','Property Rate',[],'Inquiry only / no Rate');part.append(rateWrap);
   const [boardWrap,board]=makeSelect('stage-board','Meals / board',[],'Included / no upgrade');part.append(boardWrap);
   const extras=el('div','stage-extras');part.append(extras);
   for(const [label,cls,min,value] of [['Rooms','stage-rooms',1,1],['Adults','stage-adults',1,2],['Children','stage-children',0,0]]){
    const wrap=el('label','tour-stay-field');wrap.append(el('span','',label));const input=el('input',cls);input.type='number';input.min=String(min);input.max='50';input.step='1';input.value=String(value);wrap.append(input);part.append(wrap);
   }
   if(simple)for(const [label,cls] of [['Check-in','stage-checkin'],['Check-out','stage-checkout']]){const w=el('label','tour-stay-field');w.append(el('span','',label));const input=el('input',cls);input.type='date';w.append(input);part.append(w)}
   const f=fields(part);
   const drawRate=()=>{const propData=properties[prop.value];const u=propData?.units?.find(x=>String(x.unit_id)===unit.value);
    fresh(rateSel,(u?.rates||[]).map(x=>({id:x.rate_id,label:x.title||('Rate '+x.rate_id)})),'Inquiry only / no Rate');drawExtras();};
   const drawExtras=()=>{f.extras.replaceChildren();fresh(board,unit.value?Object.entries(boards).map(([id,label])=>({id,label:label+' (request)'})):[],'Included / no upgrade');const propData=properties[prop.value];const u=propData?.units?.find(x=>String(x.unit_id)===unit.value);
    const r=u?.rates?.find(x=>String(x.rate_id)===rateSel.value);
    if(r){const meals=[...new Set((r.meal_options||[]).map(x=>Number(x.term_id)))];
     fresh(board,meals.map(id=>({id,label:boards[id]||('Meal #'+id)})),'Included / no upgrade');}
    for(const s of u?.services||[]){const l=el('label','tour-stay-service');const cb=el('input');cb.type='checkbox';cb.value=s.code;l.append(cb,el('span','',s.code+' ('+s.basis+')'));f.extras.append(l)}
    if(!u||(!u.rates.length&&!u.services.length))f.extras.append(el('small','','Room services / meal prices available on inquiry when a verified Unit Rate is configured'));
   };
   const announce=()=>{
    const selection={tour_rate_id:Number(rate.value),property_id:Number(prop.value),
     unit_id:Number(unit.value),stage_key:simple?'':stage.key};
    if(!selection.tour_rate_id||!selection.property_id||!selection.unit_id){
     contextNotify('booking-context:clear',{slot:stage.key});return;
    }
    contextNotify('booking-context:selection',{provider:'tour_stay',selection,slot:stage.key});
   };
   prop.addEventListener('change',()=>{contextNotify('booking-context:clear',{slot:stage.key});
    const p=properties[prop.value];fresh(unit,(p?.units||[]).map(x=>({id:x.unit_id,label:x.name})),'Select Unit / room');drawRate();save()});
   unit.addEventListener('change',()=>{drawRate();save();announce()});
   rateSel.addEventListener('change',()=>{drawExtras();save()});
   part.addEventListener('change',save);return part;
  }
  async function load(){const version=++requestNumber;out.textContent='';stages.textContent='Loading accommodation choices…';trans.replaceChildren();
   try{const response=await fetch(endpoints.options+'?rate_id='+encodeURIComponent(rate.value));const data=await response.json();if(version!==requestNumber)return;
    if(!response.ok)throw Error(data.code||'unavailable');catalog=data;stages.replaceChildren();
    const stageItems=data.plan.mode==='simple_or'?[{key:'simple',label:'Accommodation options',properties:data.plan.properties}]:data.plan.stages;
    for(const stage of stageItems)stages.append(stageCard(stage,data.properties,data.plan.mode==='simple_or'));
    for(const item of data.internal_transportations||[]){const label=el('label','tour-stay-transport-line');const cb=el('input','transport-choice');cb.type='checkbox';cb.value=String(item.id);
     const q=el('input','transport-qty');q.type='number';q.min='1';q.max='999';q.value='1';q.step='1';
     label.append(cb,el('span','',item.name+' ('+item.mode+'; '+(item.price_policy||'inquiry')+')'),q);
     if(item.route){const route=item.route;
      const text=(route.from||'—')+' → '+(route.to||'—')+' · '+(route.stops_count||0)+' stops';
      label.append(el('small','tour-stay-route-summary',text+' · Times and availability unconfirmed'));
     }
     cb.dataset.quantityField=item.quantity_field||'';
     if((item.rates||[]).length){
      const rateSelect=el('select','transport-rate-choice');
      rateSelect.add(new Option('Choose Transport Rate',''));
      for(const rate of item.rates)rateSelect.add(new Option(rate.name+' · '+rate.unit+' · '+rate.currency+
       (rate.approved?'':' · Approval required')+' · '+(rate.valid_from||'open')+' — '+(rate.valid_to||'open'),String(rate.rate_id)));
      rateSelect.addEventListener('change',()=>{
       const selected=item.rates.find(r=>String(r.rate_id)===rateSelect.value);
       cb.dataset.quantityField=selected?.quantity_field||'';
       q.disabled=!selected?.quantity_field;
      });
      label.append(rateSelect);
      q.disabled=true;
     }else if(!item.quantity_field){q.disabled=true;q.title='Unit quote unavailable; inquiry only';}
     if((item.stage_keys||[]).length){const stageSelect=el('select','transport-stage');
      for(const key of item.stage_keys)stageSelect.add(new Option('Stage: '+key,key));
      label.append(stageSelect);}
     trans.append(label);}
    if(!data.internal_transportations.length)trans.append(el('p','','No linked transportation services.'));
    if(restored&&restored.rate===rate.value){for(const p of restored.values||[]){const target=[...stages.querySelectorAll('[data-stage-key]')].find(x=>x.dataset.stageKey===p.key);if(!target)continue;
      const f=fields(target);if([...f.property.options].some(o=>o.value===p.property)){f.property.value=p.property;f.property.dispatchEvent(new Event('change'));
       if([...f.unit.options].some(o=>o.value===p.unit)){f.unit.value=p.unit;f.unit.dispatchEvent(new Event('change'));
        if([...f.rate.options].some(o=>o.value===p.rate)){f.rate.value=p.rate;f.rate.dispatchEvent(new Event('change'))}}
       if([...f.board.options].some(o=>o.value===p.board))f.board.value=p.board;
       for(const checkbox of f.extras.querySelectorAll('input'))checkbox.checked=(p.extras||[]).includes(checkbox.value);
      }
      for(const [cls,val] of [['stage-rooms',p.rooms],['stage-adults',p.adults],['stage-children',p.children],['stage-checkin',p.checkin],['stage-checkout',p.checkout]]){const field=target.querySelector('.'+cls);if(field&&val!==undefined)field.value=val;}
    }}
    out.textContent='Selections are estimates only; confirm availability separately.';
   }catch(e){stages.textContent='Stay options are not available for this Rate.';catalog=null;out.textContent=String(e.message||e);}
  }
  rate.addEventListener('change',()=>{contextNotify('booking-context:clear',{all:true});restored=null;save();load()});departure.addEventListener('change',save);
  action.addEventListener('click',async()=>{if(!catalog||!departure.value){out.textContent='Choose a departure date and Rate.';return;}
   const stays={},transportations=[];
   for(const part of stages.querySelectorAll('[data-stage-key]')){
    const f=fields(part);if(!f.property.value)continue;
    const value={property_id:Number(f.property.value),unit_id:Number(f.unit.value)||0,unit_rate_id:Number(f.rate.value)||0,
     rooms:Number(part.querySelector('.stage-rooms').value),adults:Number(part.querySelector('.stage-adults').value),
     children:Number(part.querySelector('.stage-children').value),board_type:Number(f.board.value)||0,
     extras:[...f.extras.querySelectorAll('input:checked')].map(x=>x.value)};
    const ci=part.querySelector('.stage-checkin'),co=part.querySelector('.stage-checkout');if(ci&&co){value.checkin=ci.value;value.checkout=co.value;}
    stays[part.dataset.stageKey]=value;
   }
   for(const choice of trans.querySelectorAll('.transport-choice:checked')){
    const line=choice.closest('.tour-stay-transport-line'),quantity=Number(line.querySelector('.transport-qty').value);
    if(!Number.isInteger(quantity)||quantity<1||quantity>999){out.textContent='Invalid transport quantity';return;}
    // Provider resolves the correct unit. Default entered count is passengers;
    // unsupported supplier price units remain inquiry-only server-side.
    transportations.push({id:Number(choice.value),rate_id:Number(line.querySelector('.transport-rate-choice')?.value)||0,
      stage_key:line.querySelector('.transport-stage')?.value||'',
      quantities:choice.dataset.quantityField?{[choice.dataset.quantityField]:quantity}:{}});
   }
   action.disabled=true;out.textContent='Preparing preview…';
   try{const response=await fetch(endpoints.quote,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({tour_rate_id:Number(rate.value),travel_date:departure.value,stays,transportations})});
    const data=await response.json();if(!response.ok)throw Error(data.code||'quote_unavailable');
    const money=Object.entries(data.additional_by_currency||{}).map(([c,v])=>c+' '+Number(v).toFixed(2)).join(' | ');
    out.textContent=(money?'Additional price preview: '+money+'. ':'')+(data.unpriced_requests.length?'On request: '+data.unpriced_requests.join(', ')+'. ':'')+'Not including the base Tour Rate. Availability not confirmed.';
    root.dispatchEvent(new CustomEvent('booking:tour-stay-quote-ready',{detail:{quote:data},bubbles:true}));save();
   }catch(e){out.textContent='Quote could not be verified: '+String(e.message||e)}finally{action.disabled=false;}
  });
  load();
 })();</script>
 <?php if($destinations): ?>
 <script>(function(){
  const root=document.getElementById(<?php echo wp_json_encode($key); ?>);
  const box=root?.querySelector('[data-follow-on-discovery]');if(!box)return;
  const button=box.querySelector('[data-follow-on-search]'),result=box.querySelector('[data-follow-on-result]');
  const make=(tag,value)=>{const e=document.createElement(tag);if(value)e.textContent=value;return e};
  button.addEventListener('click',async()=>{
   result.replaceChildren(make('p','Finding services and experiences…'));button.disabled=true;
   const url=new URL(box.dataset.api,window.location.href);
   url.searchParams.set('source_type','tour');url.searchParams.set('source_id',root.dataset.tour);
   url.searchParams.set('destination_id',box.querySelector('[data-follow-on-destination]').value);
   // Results limit is owned by the JetEngine option page.
   const date=box.querySelector('[data-follow-on-after]').value;
   if(box.querySelector('[data-follow-on-after]').required&&!date){result.replaceChildren(make('p','Choose a future date first.'));button.disabled=false;return;}
   if(date)url.searchParams.set('follow_on_after',date);
   try{const response=await fetch(url.href,{credentials:'same-origin'});const payload=await response.json();
    if(!response.ok)throw Error(payload.code||'destination_unavailable');
    result.replaceChildren();
    for(const [field,heading] of [['properties','Stay options'],['transportations','Transport options'],['tours','Tours to explore next'],['supplier_offers','Licensed partner experiences']]){
     if(!Array.isArray(payload[field])||!payload[field].length)continue;
     result.append(make('h4',heading));const list=make('ul');
     for(const row of payload[field]){
      const li=make('li');
      if(row.url){const a=make('a',row.title);const href=new URL(row.url,window.location.href);if(href.origin===window.location.origin){a.href=href.href;li.append(a)}else li.append(make('span',row.title));}
      else li.append(make('span',row.title));
      li.append(make('small',row.relation==='explicit_tour_rate_relation'?' · Linked by Tour Rate':
       field==='tours'?' · Departure unconfirmed':' · Details and price on request'));
      if(field==='supplier_offers')li.append(make('small',' · Operated by '+row.supplier_name));
      list.append(li);
     }
     result.append(list);
    }
    if(!result.children.length)result.append(make('p','No verified destination matches. Request a customized option.'));
   }catch(e){result.replaceChildren(make('p','Destination suggestions could not be loaded.'))}
   finally{button.disabled=false;}
  });
 })();</script>
 <?php endif; ?>
 <?php return ob_get_clean();
});
