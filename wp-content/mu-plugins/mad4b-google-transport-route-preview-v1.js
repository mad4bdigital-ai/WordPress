/* MAD4B Transport — Source-verified PDF route costs first, then Google road metrics. Editorial only. */
(function(w,$){
 'use strict';
 const c=w.MAD4BGoogleRouteCostV1||{};
 if(!$||!w.document||!c.url||!c.nonce)return;
 const f={
  need:'mad4b_transport_need_v1',from:'mad4b_transport_from_term_v1',
  to:'mad4b_transport_to_term_v1',vehicle:'mad4b_transport_vehicle_v1',
  scope:'mad4b_transport_scope_v2',kind:'mad4b_transport_service_v1'
 };
 const ar=c.language==='ar';
 const l=ar?{
  choose:'اختر نوع المركبة',go:'احسب تكلفة الانتقال',google:'Google — مسافة الطريق',
  pdf:'تكلفة المسار من PDF',pick:'حدد عرض PDF الصحيح',
  use:'استخدم هذا العرض للمعاينة',noGoogle:'تم استخدام سعر المسار من PDF بالأولوية',
  noPrice:'لا يوجد سعر PDF موثق لهذا المسار والمركبة',pending:'تجري المراجعة',
  km:'كم',minutes:'دقيقة',currency:'جنيه',cost:'صافي تكلفة الشركة بعد خصم المورّد',
  source:'مرجع تكلفة فقط؛ ليس سعر بيع ولا اعتماد حجز',
  fail:'تعذّر الحساب',wait:'جار حساب التكلفة...',
  stale:'تغيرت بيانات المسار؛ أعد الحساب',chooseAll:'حدّد From وTo والمركبة',
  roundTrip:'ذهاب وعودة إلى نقطة البداية',profileMissing:'لا يوجد سعر/كم ودقيقة (جرّب PDF)',
  raw:'سعر المورّد الأساسي',discount:'خصم المورّد لصالح الشركة (داخلي)',variants:'عروض PDF المؤهلة',
  approval:'الخصم ليس للمسافر. سعر العرض استرشادي فقط؛ ربح الباقة النهائية يُطبّق مرة واحدة على إجمالي التكلفة ولا ينشئ Tour Rate',
  indicative:'سعر عرض النقل الاسترشادي',margin:'هامش الشركة المستهدف',
  noSale:'سياسة الربح غير جاهزة؛ سعر العرض غير محسوب'
 }:{
  choose:'Select vehicle type',go:'Calculate transport cost',
  google:'Google road distance',pdf:'PDF route cost',pick:'Choose the correct PDF option',
  use:'Preview selected PDF offer',noGoogle:'Verified PDF route price used first',
  noPrice:'No verified PDF price for this route and vehicle',pending:'Needs review',
  km:'km',minutes:'min',currency:'EGP',cost:'Net company cost after supplier rebate',
  source:'Cost reference only — not a selling price or approved booking',
  fail:'Cannot calculate',wait:'Calculating cost...',stale:'Route changed; calculate again',
  chooseAll:'Select From, To and vehicle',
  roundTrip:'Round trip back to origin',profileMissing:'Km/min tariff missing (PDF may work)',
  raw:'Supplier PDF price',discount:'Internal supplier rebate (company only)',variants:'Eligible PDF options',
  approval:'Supplier rebate is NOT a traveler discount. Standalone indicative offer only; final package margin applies once to total costs. No Transportation post or Tour Rate created',
  indicative:'Indicative standalone transport offer',margin:'Company target gross margin',
  noSale:'Company margin policy unavailable; no indicative offer'
 };
 const row='.cx-ui-repeater-item';
 const select=(r,k)=>$(r).find('[data-repeater-control-name="'+f[k]+'"] select.cx-ui-select').first();
 const langNum=n=>Number(n).toLocaleString(ar?'ar-EG':'en-US',{maximumFractionDigits:2});
 function rowPayload($container,isRate,$vehicle,$roundTrip){
  const $r=isRate?$container:$container.closest(row);
  const from=String(isRate?$container.attr('data-from'):select($r,'from').val()||'');
  const to=String(isRate?$container.attr('data-to'):select($r,'to').val()||'');
  const kind=String(isRate?($container.attr('data-service-kind')||'transfer'):
   (select($r,'kind').val()||'transfer'));
  const vehicle=String($vehicle.val()||'');
  const scope=String(isRate?($container.attr('data-road')||'highway'):
   (select($r,'scope').val()||'auto'));
  return {from,to,kind,vehicle,
   road:scope==='city'?'city':'highway',
   return_to_origin:$roundTrip.prop('checked')?'1':'0'};
 }
 function mount($container,isRate){
  if($container.find('.mad4b-google-route-editor').length)return;
  const $panel=$('<div class="mad4b-google-route-editor" style="margin:9px 0;padding:10px;border-inline-start:3px solid #2271b1;background:#f6f8fc"></div>');
  const $vehicle=$('<select class="mad4b-route-vehicle" style="min-width:175px;max-width:98%"></select>');
  $vehicle.append($('<option>').attr('value','').text(l.choose));
  (c.vehicles||[]).forEach(v=>{
   const note=v.calibrated?'':' · '+l.profileMissing;
   $vehicle.append($('<option>').attr('value',String(v.value)).text(String(v.label)+note));
  });
  const $roundLabel=$('<label style="display:inline-flex;gap:5px;align-items:center;margin:5px 8px"></label>');
  const $roundTrip=$('<input type="checkbox" class="mad4b-pdf-roundtrip">');
  $roundLabel.append($roundTrip,$('<span>').text(l.roundTrip));
  const $btn=$('<button type="button" class="button button-secondary" style="margin:5px 5px"></button>').text(l.go);
  const $result=$('<div class="mad4b-google-route-result" role="status" aria-live="polite" style="margin-top:8px"></div>');
  $panel.append($vehicle,$roundLabel,$btn,$result);
  $container.append($panel);
  let pdfKey='';
  const clear=()=>{pdfKey='';$result.empty();};
  $vehicle.on('change',clear);$roundTrip.on('change',clear);
  $panel.on('mad4b:clear-route',clear);
  function showPDFChoices(options){
   $result.empty().append($('<strong>').text(l.pick));
   const $choices=$('<select class="mad4b-pdf-source-choice" style="display:block;max-width:100%;margin:6px 0"></select>');
   $choices.append($('<option value="">').text(l.variants));
   options.forEach(o=>{
    const amount=langNum(o.cost_after_discount_egp)+' '+l.currency;
    const sale=o.company_selling_preview||{};
    const offer=sale.status==='company_indicative_selling_price_ready'
      ? (' · '+l.indicative+': '+langNum(sale.indicative_selling_price_egp)+' '+l.currency)
      : (' · '+l.noSale);
    $choices.append($('<option>').val(o.source_key)
      .text(o.description+' · '+o.source_key+' · '+l.cost+': '+amount+offer));
   });
   const $pick=$('<button type="button" class="button button-small"></button>').text(l.use);
   $pick.on('click',()=>{
     pdfKey=String($choices.val()||'');
     if(!pdfKey)return;
     $btn.trigger('click');
   });
   $result.append($choices,$pick,$('<p>').text(l.approval));
  }
  $btn.on('click',async function(){
   const p=rowPayload($container,isRate,$vehicle,$roundTrip);
   if(!p.from||!p.to||p.from==='0'||p.to==='0'||!p.vehicle){
    $result.text(l.chooseAll);return;
   }
   const signature=JSON.stringify(p);const currentKey=pdfKey;
   const data=new URLSearchParams(Object.assign({
    action:'mad4b_google_transport_draft_quote_v1',
    nonce:String(c.nonce),tour_id:String(c.tour_id||0),
    rate_id:String(c.rate_id||0),program_id:String(c.program_id||0),
    pdf_source_key:currentKey
   },p));
   $btn.prop('disabled',true);$result.text(l.wait);
   try{
    const response=await fetch(c.url,{
      method:'POST',body:data,credentials:'same-origin',cache:'no-store',
      headers:{Accept:'application/json'}
    });
    const json=await response.json();
    if(signature!==JSON.stringify(rowPayload($container,isRate,$vehicle,$roundTrip))||
       currentKey!==pdfKey){$result.text(l.stale);return;}
    if(!json.success){
      $result.text(l.fail+' · '+String(json?.data?.status||response.status));return;
    }
    const x=json.data||{};
    if(x.status==='pdf_route_choice_required'&&Array.isArray(x.pdf_alternatives)){
      showPDFChoices(x.pdf_alternatives);return;
    }
    if(x.status==='pdf_route_cost_fallback_draft_only'&&
       typeof x.cost_estimate_egp==='number'){
      const sale=x.pdf_company_selling_preview||{};
      const selling=sale.status==='company_indicative_selling_price_ready'
       ? l.indicative+': '+langNum(sale.indicative_selling_price_egp)+' '+l.currency+
         ' · '+l.margin+': '+String(sale.company_margin_percent)+'%'
       : l.noSale;
      $result.empty().append(
       $('<strong>').text(l.noGoogle+' · '+l.pdf),
       $('<div>').text(String(x.pdf_route_description||x.pdf_source_key)+' · '+
           String(x.pdf_source_key)),
       $('<div>').text(l.raw+': '+langNum(x.pdf_raw_cost_egp)+' '+l.currency+
           ' · '+l.discount+': '+String(x.pdf_supplier_rebate_pct)+'%'),
       $('<div>').text(l.cost+': '+langNum(x.cost_estimate_egp)+' '+l.currency),
       $('<div>').append($('<strong>').text(selling)),
       $('<p>').text(l.source+' · '+l.approval)
      );
      return;
    }
    if(x.status==='google_road_cost_draft_only'&&
       typeof x.cost_estimate_egp==='number'){
      $result.empty().append(
       $('<strong>').text(l.google+' · '+langNum(x.distance_km)+' '+l.km+
         ' · '+langNum(x.drive_minutes)+' '+l.minutes),
       $('<div>').text(l.cost+': '+langNum(x.cost_estimate_egp)+' '+l.currency),
       $('<small>').text('© Google Maps Platform · '+l.source)
      );
      return;
    }
    $result.text(l.noPrice+' · '+String(x.status||l.pending));
   }catch(e){$result.text(l.fail+' · request_failed');}
   finally{$btn.prop('disabled',false);}
  });
 }
 function refresh(){
  $(row).each(function(){
   const $r=$(this);
   if(!select($r,'from').length)return;
   const need=String(select($r,'need').val()||'review');
   const $target=$r.find('[data-repeater-control-name="'+f.to+'"]').first();
   if(!$target.length)return;
   const show=need==='required'||need==='optional';
   if(show&&!$r.find('.mad4b-google-route-editor').length)mount($target,false);
   $r.find('.mad4b-google-route-editor').first().toggle(show);
   const preferred=String(select($r,'vehicle').val()||'auto');
   const $choice=$r.find('.mad4b-route-vehicle').first();
   if(preferred!=='auto'&&$choice.find('option').filter(function(){
     return $(this).val()===preferred;
   }).length)$choice.val(preferred);
  });
  $('.mad4b-google-route-request').each(function(){mount($(this),true);});
 }
 $(function(){
  refresh();
  const names=[f.need,f.from,f.to,f.vehicle,f.scope,f.kind];
  $(document).on('change.mad4bPDFRoutes',
    names.map(n=>'[data-repeater-control-name="'+n+'"] select.cx-ui-select').join(','),
    function(){
     const $r=$(this).closest(row);
     $r.find('.mad4b-google-route-editor').trigger('mad4b:clear-route');
     refresh();
    });
  $(w).on('cx-repeater-change.mad4bPDFRoutes',()=>w.setTimeout(refresh,0));
  if(w.MutationObserver){
   const observer=new MutationObserver(records=>{
    if(records.some(rec=>Array.from(rec.addedNodes).some(n=>
      n.nodeType===1&&(n.matches?.(row)||n.querySelector?.(row)))))
      w.setTimeout(refresh,0);
   });
   document.querySelectorAll('.cx-ui-repeater-list').forEach(el=>observer.observe(el,{childList:true}));
  }
 });
})(window,typeof jQuery==='undefined'?null:jQuery);
