/* MAD4B Transport Day / Tour Rate Draft Inspection — admin UI, read-only. */
(function(w,d){
'use strict';
const cfg=w.MAD4BTransportPricingInspectorV1||{};
if(!cfg.url||!cfg.nonce||!cfg.action||!d)return;
const isAR=cfg.language==='ar';
const i18n={
 en:{head:'Transportation by Tour & Package Level · Draft Inspector',intro:'This inspector uses saved itinerary day requirements. Text hints are NOT assigned automatically. Choose a tour and level to examine transport candidates.',tour:'Tour',level:'Package level',program:'Cruise program',inspect:'Review itinerary',loading:'Loading...',empty:'Choose a tour to inspect',all:'Choose level (no tier filtering)',none:'No program / tour itinerary',days:'Itinerary entries',review:'Need review',route:'From → To saved',candidates:'Draft candidates',title:'Itinerary day',need:'Transport need',mode:'Transport mode / title hint',fromto:'Route',cand:'Eligible draft suggestions',state:'Status / blocker',missing:'Not specified',noCandidates:'No qualified draft candidates',noPricing:'No approved cost',hint:'Title suggests',hintWarn:'Text only; verify route and mode',source:'Tour editor',generator:'Tour Rate Generator',sourceOwner:'Edit verified itinerary source',refresh:'Refresh',notice:'Draft recommendations only. No supplier availability, stock, route pickup, Rate approval, price mutation, or booking.',emptySource:'No transport requirements are saved in any of these itinerary rows. Author the need and From / To in the Tour editor.',unassigned:'The selected package level is not assigned to this Tour.',service:'Services',status:'Publication',reviewAll:'All saved days require transport review until a need is authored',modePrice:'Price examples are internal company costs and standalone indicative offers, NOT approved package prices',requestLabel:'Passenger source',requestRef:'Form submission / Order ID',requestNone:'No customer request selected',requestForm:'Fluent Form 6 submission',requestOrder:'Linked WooCommerce Order',partyNotSet:'Group size is unknown until you select a verified customer request.',partyVerified:'Verified group',partyError:'Passenger request needs review',bagsInput:'Large bags (manual estimate)',vehicleSizing:'Planning capacity by vehicle type',maxPax:'Pax cap',maxBags:'Bag cap',vehicleCount:'Vehicles',notBookable:'Supplier fleet, bags and child seats are not verified for booking',paxTotal:'Travelers',paxAdults:'Adults',paxChildren:'Children',paxInfants:'Infants',capacityPending:'Vehicle seating/capacity must be verified independently',internal:'Company cost',indicative:'Indicative isolated offer'},
 ar:{head:'مراجعة النقل حسب الرحلة ومستوى الباقة · ترشيحات غير تجارية',intro:'يعرض احتياجات النقل المحفوظة داخل كل يوم. التلميحات من عنوان اليوم ليست تعيينات تلقائية. اختر الرحلة والمستوى.',tour:'الرحلة',level:'مستوى الباقة',program:'برنامج الكروز',inspect:'راجع الانتقالات',loading:'جار التحميل...',empty:'اختر الرحلة للمراجعة',all:'اختر مستوى الباقة (دون ترشيح)',none:'بدون برنامج / برنامج الرحلة',days:'صفوف البرنامج',review:'تحتاج مراجعة',route:'مسارات From / To مكتملة',candidates:'مرشحون مبدئيون',title:'اليوم',need:'حالة النقل',mode:'فئة الوسيلة / تلميح العنوان',fromto:'من ← إلى',cand:'وسائل مؤهلة مبدئيًا',state:'الحالة / سبب الإيقاف',missing:'غير محدد',noCandidates:'لا يوجد مرشح مؤهل مبدئيًا',noPricing:'لا توجد تكلفة معتمدة',hint:'العنوان يشير إلى',hintWarn:'تلميح نصي فقط؛ يلزم تأكيد المسار والوسيلة',source:'تعديل الرحلة',generator:'Tour Rate Generator',sourceOwner:'Edit verified itinerary source',refresh:'تحديث',notice:'هذه ترشيحات للتخطيط فقط؛ لا تؤكد توافر المورد أو المخزون أو نقطة الالتقاء أو اعتماد سعر Rate ولا تغير الحجز.',emptySource:'لا توجد حالات احتياج نقل محفوظة لأيام البرنامج. حدّد الحاجة وFrom / To داخل محرر الرحلة.',unassigned:'مستوى الباقة المختار غير مسند إلى الرحلة.',service:'الخدمات',status:'حالة النشر',reviewAll:'الأيام بحاجة للمراجعة حتى يتم تحديد حالة النقل',modePrice:'التكاليف داخلية، وأسعار العرض استرشادية منفصلة وليست أسعار باقات معتمدة',requestLabel:'مصدر عدد المسافرين',requestRef:'رقم نموذج الطلب أو الأوردر',requestNone:'بدون طلب عميل',requestForm:'طلب Fluent Form 6',requestOrder:'أوردر WooCommerce مرتبط',partyNotSet:'عدد المسافرين غير محدد حتى اختيار طلب عميل متحقق منه.',partyVerified:'مجموعة مؤكدة المصدر',partyError:'طلب الركاب يحتاج مراجعة',bagsInput:'عدد الحقائب الكبيرة (تقدير يدوي)',vehicleSizing:'تقدير سعة المركبات للطلب',maxPax:'حد الركاب',maxBags:'حد الحقائب',vehicleCount:'مركبات',notBookable:'المركبة الفعلية والحقائب ومقاعد الأطفال غير معتمدة للحجز',paxTotal:'إجمالي المسافرين',paxAdults:'بالغين',paxChildren:'أطفال',paxInfants:'رُضّع',capacityPending:'سعة المركبة ومقاعد الرضع يلزم التحقق منها بشكل مستقل',internal:'تكلفة الشركة',indicative:'عرض استرشادي منفصل'},
 es:{head:'Transporte por tour y nivel de paquete · Vista previa',intro:'Los candidatos solo se calculan desde necesidades guardadas. Las pistas del texto no se asignan solas.',tour:'Tour',level:'Nivel del paquete',program:'Programa de crucero',inspect:'Revisar itinerario',loading:'Cargando...',empty:'Seleccione un tour',all:'Seleccione nivel',none:'Sin programa',days:'Elementos',review:'Por revisar',route:'Rutas completas',candidates:'Candidatos preliminares',title:'Día',need:'Necesidad',mode:'Modo / pista',fromto:'Origen → Destino',cand:'Candidatos',state:'Estado',missing:'Sin definir',noCandidates:'Sin candidatos',noPricing:'Costo no aprobado',hint:'El título sugiere',hintWarn:'Solo una pista',source:'Editar tour',generator:'Generar tarifa',sourceOwner:'Editar itinerario de origen',refresh:'Actualizar',notice:'Solo vista previa; no confirma disponibilidad ni precio.',emptySource:'Faltan necesidades guardadas para los días.',unassigned:'El nivel no está asignado al tour.',service:'Servicios',status:'Publicación',reviewAll:'Todos los días requieren revisión',modePrice:'Costos internos y ofertas indicativas, no precios finales',requestLabel:'Fuente de pasajeros',requestRef:'ID de formulario / pedido',requestNone:'Sin solicitud',requestForm:'Envío de Fluent Form 6',requestOrder:'Pedido WooCommerce vinculado',partyNotSet:'Número de pasajeros desconocido sin solicitud verificada.',partyVerified:'Grupo verificado',partyError:'Solicitud requiere revisión',bagsInput:'Maletas grandes (estimación manual)',vehicleSizing:'Capacidad estimada por categoría',maxPax:'Límite pasajeros',maxBags:'Límite maletas',vehicleCount:'Vehículos',notBookable:'Flota, maletas y sillas infantiles sin confirmar para reserva',paxTotal:'Viajeros',paxAdults:'Adultos',paxChildren:'Niños',paxInfants:'Bebés',capacityPending:'Confirmar capacidad del vehículo y asientos infantiles por separado',internal:'Costo empresa',indicative:'Oferta orientativa'}
};
const tr=i18n[cfg.language]||i18n.en;
const $=s=>d.querySelector(s);
const mk=(tag,cls,txt)=>{
 const el=d.createElement(tag);
 if(cls)el.className=cls;
 if(txt!==undefined&&txt!==null)el.textContent=String(txt);
 return el;
};
function stat(label,count){
 const box=mk('div','mad4b-tr-stat');
 box.append(mk('strong',null,String(count)),mk('span',null,label));
 return box;
}
function accessUrl(path){
 try{
  const url=new URL(path,w.location.origin);
  return url.origin===w.location.origin&&/^https?:$/.test(url.protocol)?url.href:null;
 }catch{return null;}
}
async function request(task,extra={}){
 const form=new URLSearchParams(Object.assign({action:cfg.action,nonce:cfg.nonce,task},extra));
 const r=await fetch(cfg.url,{method:'POST',body:form,credentials:'same-origin',
   headers:{Accept:'application/json'},cache:'no-store'});
 const x=await r.json();
 if(!r.ok||x?.success!==true)throw new Error(String(x?.data?.code||r.status));
 return x.data;
}
function option(value,text){
 const opt=d.createElement('option');
 opt.value=String(value);opt.textContent=String(text);return opt;
}
function selectField(text,attr){
 const label=mk('label',null,text);
 const sel=mk('select');sel.setAttribute('data-tr',attr);
 label.append(sel);
 return {label,sel};
}
function mount(){
 if($('#mad4b-transport-rate-inspector-v1'))return true;
 // The existing unified Pricing workspace MOVES the Transportation panel
 // into its own tab. Mount as its CHILD so the inspector travels with it.
 // Do not attach to the outer JetEngine page (that would leave a hidden orphan).
 const root=cfg.page==='dpc' ?
   $('#mad4b-transport-self-controls') :
   ($('#shared-rate-generation-fields')||$('#wpbody-content .wrap'));
 if(!root)return false;
 const details=mk('details','mad4b-tr-inspector');
 details.id='mad4b-transport-rate-inspector-v1';
 const heading=mk('summary',null,tr.head);
 const main=mk('div','mad4b-tr-body');
 main.append(mk('p','mad4b-tr-muted',tr.intro));
 const tools=mk('div','mad4b-tr-tools');
 const tour=selectField(tr.tour,'tour');
 const level=selectField(tr.level,'tier');
 const program=selectField(tr.program,'program');
 // Request context is optional in template planning; it is REQUIRED
 // for a real traveler quantity. Never use the Woo fee item quantity.
 const requestType=selectField(tr.requestLabel,'request-kind');
 requestType.sel.add(option('',tr.requestNone));
 requestType.sel.add(option('fluent_form6',tr.requestForm));
 requestType.sel.add(option('woocommerce_order',tr.requestOrder));
 const requestIdLabel=mk('label',null,tr.requestRef);
 const requestId=mk('input');
 requestId.type='number';requestId.min='1';
 requestId.step='1';requestId.placeholder='ID';requestId.setAttribute('data-tr','request-id');
 requestId.disabled=true;
 requestIdLabel.append(requestId);
 const bagLabel=mk('label',null,tr.bagsInput);
 const bagField=mk('input');
 bagField.type='number';bagField.min='0';
 bagField.step='1';bagField.placeholder='?';
 bagField.setAttribute('data-tr','large-bags');
 bagLabel.append(bagField);
 requestType.sel.addEventListener('change',()=>{
   requestId.disabled=!requestType.sel.value;
   if(requestId.disabled)requestId.value='';
   requestStatus.textContent=tr.partyNotSet;
   requestStatus.className='mad4b-tr-muted';
 });
 const go=mk('button','button button-primary',tr.inspect);go.type='button';
 const reload=mk('button','button',tr.refresh);reload.type='button';
 tools.append(tour.label,level.label,program.label,requestType.label,requestIdLabel,bagLabel,go,reload);
 const status=mk('p','mad4b-tr-muted',tr.empty);status.setAttribute('role','status');
 const cards=mk('div','mad4b-tr-summary');
 const warning=mk('p','mad4b-tr-warning');
 const requestStatus=mk('p','mad4b-tr-muted',tr.partyNotSet);
 requestStatus.setAttribute('role','status');
 const vehicleSizing=mk('div','mad4b-tr-vehicle-sizing');
 const links=mk('div','mad4b-tr-links');
 const body=mk('div','mad4b-tr-table');
 main.append(tools,status,cards,warning,requestStatus,vehicleSizing,links,body,mk('p','mad4b-tr-muted',tr.notice));
 details.append(heading,main);
 if(cfg.page==='dpc'&&root.id==='mad4b-transport-self-controls'){
   root.append(details);
 }else if(cfg.page==='rate_generator'&&root.id==='shared-rate-generation-fields'){
   root.insertAdjacentElement('beforebegin',details);
 }else root.append(details);
 tour.sel.add(option('',tr.empty));level.sel.add(option('',tr.all));program.sel.add(option('',tr.none));
 program.label.hidden=true;
 let cache=[],programSelection=[],inflight=0;
 let active=null;
 const nativeTour=$('input[name="parent_id"]');
 const nativeTier=$('input[name="package_term_id"]');
 const urlTour=Number(new URLSearchParams(w.location.search).get('source_tour_id')||0);
 const formatMoney=n=>n==null?'—':Number(n).toLocaleString(cfg.language==='ar'?'ar-EG':'en-US',
   {minimumFractionDigits:2,maximumFractionDigits:2})+' EGP';
 function refreshPrograms(){
  const tourInfo=cache.find(x=>x.id===Number(tour.sel.value));
  program.sel.replaceChildren(option('',tr.none));
  programSelection=Array.isArray(tourInfo?.programs)?tourInfo.programs:[];
  programSelection.forEach(p=>program.sel.add(option(p.id,p.name)));
  program.label.hidden=programSelection.length===0;
 }
 function refreshTiers(){
  const selected=Number(tour.sel.value||0),data=cache.find(x=>x.id===selected);
  level.sel.querySelectorAll('option').forEach(o=>{
   if(!o.value)return;
   const slug=o.dataset.slug;
   o.textContent=o.dataset.originalText+(data&&Array.isArray(data.tier_slugs)&&
     !data.tier_slugs.includes(slug)?' · '+tr.unassigned:'');
  });
 }
 async function init(){
  status.textContent=tr.loading;
  try{
   const savedTour=tour.sel.value;
   const savedTier=level.sel.value;
   const savedProgram=program.sel.value;
   const data=await request('list');
   cache=Array.isArray(data.tours)?data.tours:[];
   tour.sel.replaceChildren(option('',tr.empty));
   cache.forEach(p=>tour.sel.add(option(p.id,
    p.name+' · '+p.language.toUpperCase()+' · #'+p.id)));
   level.sel.replaceChildren(option('',tr.all));
   (data.tiers||[]).forEach(p=>{
    const el=option(p.id,p.name);el.dataset.slug=p.slug;
    el.dataset.originalText=p.name;level.sel.add(el);
   });
   const nativeId=Number(savedTour||nativeTour?.value||urlTour||0);
   if(nativeId&&cache.some(x=>x.id===nativeId)){
     tour.sel.value=String(nativeId);
     refreshPrograms();refreshTiers();
   }
   if(savedTier||nativeTier?.value){
    const id=String(savedTier||nativeTier.value);
    if(Array.from(level.sel.options).some(x=>x.value===id))level.sel.value=id;
   }
   if(savedProgram&&Array.from(program.sel.options).some(x=>x.value===savedProgram))
     program.sel.value=savedProgram;
   status.textContent=cache.length+' '+tr.service+' · '+tr.intro;
  }catch(e){status.textContent=tr.fail||('Error: '+e.message);}
 }
 function display(x){
  active=x;
  const stats=x.stats||{};
  const sizing=x.vehicle_sizing||{};
  vehicleSizing.replaceChildren();
  if(sizing.status==='approved_for_internal_planning_only'&&
     Array.isArray(sizing.vehicles)&&sizing.vehicles.length){
    const h=mk('h4',null,tr.vehicleSizing);
    const tbl=mk('table','widefat striped');
    const thead=mk('thead'),hr=mk('tr');
    for(const name of [tr.vehicleSizing,tr.maxPax,tr.maxBags,tr.vehicleCount]){
      hr.append(mk('th',null,name));
    }
    thead.append(hr);tbl.append(thead);
    const tbody=mk('tbody');
    for(const v of sizing.vehicles){
      const line=mk('tr');
      for(const value of [
         v.vehicle_label,v.passenger_capacity_planning_limit,
         v.large_bags_planning_limit,v.vehicles_planning_estimate
      ])line.append(mk('td',null,String(value)));
      tbody.append(line);
    }
    tbl.append(tbody);
    vehicleSizing.append(h,tbl,mk('p','mad4b-tr-warning',tr.notBookable));
  }else if(sizing.status && sizing.status!=='request_not_selected'){
    vehicleSizing.append(mk('p','mad4b-tr-warning',String(sizing.status)));
  }
  const party=x.request_party||{};
  const verified=String(party.status||'').startsWith('verified_')&&party.counts;
  if(verified){
    const c=party.counts;
    requestStatus.textContent=tr.partyVerified+': '+tr.paxAdults+' '+c.adults+
      ' · '+tr.paxChildren+' '+c.children+' · '+tr.paxInfants+' '+c.infants+
      ' · '+tr.paxTotal+' '+c.total+' · '+tr.capacityPending;
    requestStatus.className='mad4b-tr-muted';
  }else if(party.status==='requires_review'){
    requestStatus.textContent=tr.partyError+': '+String(party.reason||'unverified');
    requestStatus.className='mad4b-tr-warning';
  }else{
    requestStatus.textContent=tr.partyNotSet;
    requestStatus.className='mad4b-tr-muted';
  }
  cards.replaceChildren(
   stat(tr.days,stats.total||0),
   stat(cfg.language==='ar'?'أيام معتمدة البنية':(cfg.language==='es'?'Días verificados':'Verified day units'),stats.verified_day_units||0),
   stat(tr.review,stats.review||0),
   stat(tr.route,stats.route_complete||0),
   stat(tr.candidates,stats.draft_candidates||0)
  );
  if(verified)cards.append(stat(tr.paxTotal,party.counts.total));
  warning.textContent=x.tier_not_assigned_to_tour?tr.unassigned:
     (stats.review===stats.total?tr.reviewAll:'');
  links.replaceChildren();
  [['sourceOwner',x.itinerary_source_edit_url],
    ['source',x.tour_edit_url],
    ['generator',x.rate_generator_url]].forEach(([k,uri])=>{
   const href=accessUrl(uri);
   if(!href)return;
   const a=mk('a',null,tr[k]);a.href=href;
   a.target='_blank';a.rel='noopener';links.append(a);
  });
  const table=mk('table','widefat striped');
  const head=mk('thead'),headRow=mk('tr');
  for(const t of [tr.title,tr.need,tr.mode,tr.fromto,tr.cand,tr.state]){
   headRow.append(mk('th',null,t));
  }
  head.append(headRow);table.append(head);
  const tbody=mk('tbody');
  for(const item of (x.days||[])){
   const line=mk('tr');
   const label=(item.row_role==='stop_within_one_day'?
     (cfg.language==='ar'?'محطة ضمن يوم واحد: ':'Stop within one day: '):'')+
     (item.title||item.day_key);
   line.append(mk('td',null,label),mk('td',null,item.need||tr.missing));
   let hint=String(item.mode||tr.missing);
   if(item.title_hint?.suggested_mode)hint+=' · '+tr.hint+': '+
     item.title_hint.suggested_mode+' ('+tr.hintWarn+')';
   line.append(mk('td',null,hint));
   line.append(mk('td',null,(item.from_name||tr.missing)+' → '+
     (item.to_name||tr.missing)));
   const cell=mk('td');
   if(item.candidates?.length){
    item.candidates.slice(0,4).forEach(c=>{
     const div=mk('div',null,(c.source_key||'')+' · '+c.vehicle);
     cell.append(div);
     if(c.cost_egp!=null)
       cell.append(mk('small','mad4b-tr-muted',
         tr.internal+': '+formatMoney(c.cost_egp)));
     if(c.indicative_selling_egp!=null)
       cell.append(mk('small','mad4b-tr-muted',
         ' · '+tr.indicative+': '+formatMoney(c.indicative_selling_egp)));
     cell.append(mk('div','mad4b-tr-muted','Not commercially approved'));
    });
    if(item.candidates.length>4)cell.append(mk('small','mad4b-tr-muted',
      '+'+(item.candidates.length-4)));
   }else cell.append(mk('span','mad4b-tr-empty',tr.noCandidates));
   line.append(cell,mk('td','mad4b-tr-warning',item.status||tr.missing));
   tbody.append(line);
  }
  table.append(tbody);body.replaceChildren(table);
  status.textContent=String(x.title||'')+' · '+String(x.model_status||'')+
    ' · '+tr.modePrice;
  details.open=true;
 }
 async function run(){
  const tourId=Number(tour.sel.value);
  if(!tourId){status.textContent=tr.empty;return;}
  const serial=++inflight;status.textContent=tr.loading;
  go.disabled=true;reload.disabled=true;
  try{
   const x=await request('inspect',{
    tour_id:String(tourId),tier_id:String(level.sel.value||0),
    program_id:String(program.sel.value||0),
    request_kind:String(requestType.sel.value||''),
    request_id:String(requestType.sel.value?requestId.value||0:0),
    large_bags:String(bagField.value||'')
   });
   if(serial!==inflight)return;
   display(x);
  }catch(e){
   if(serial===inflight){
    status.textContent=(tr.fail||'Could not inspect')+': '+e.message;
    cards.replaceChildren();body.replaceChildren();
   }
  }finally{if(serial===inflight){go.disabled=false;reload.disabled=false;}}
 }
 tour.sel.addEventListener('change',()=>{
  refreshPrograms();refreshTiers();
  requestStatus.textContent=tr.partyNotSet;
  requestStatus.className='mad4b-tr-muted';
  status.textContent=tr.empty;cards.replaceChildren();body.replaceChildren();
 });
 requestId.addEventListener('input',()=>{
  requestStatus.textContent=tr.partyNotSet;
  requestStatus.className='mad4b-tr-muted';
  vehicleSizing.replaceChildren();
 });
 bagField.addEventListener('input',()=>vehicleSizing.replaceChildren());
 go.addEventListener('click',run);
 reload.addEventListener('click',async()=>{await init();if(tour.sel.value)await run();});
 program.sel.addEventListener('change',()=>{if(active)status.textContent=tr.empty;});
 if(nativeTour)nativeTour.addEventListener('change',()=>{
  const id=String(nativeTour.value||'');
  if(cache.some(x=>String(x.id)===id)){
   tour.sel.value=id;refreshPrograms();refreshTiers();
  }
 });
 init();
 return true;
}
function boot(){
 if(mount())return;
 const observer=new MutationObserver(()=>{
  if(mount())observer.disconnect();
 });
 observer.observe(d.body,{childList:true,subtree:true});
 w.setTimeout(()=>observer.disconnect(),8000);
}
if(d.readyState==='loading')d.addEventListener('DOMContentLoaded',boot,{once:true});
else boot();
})(window,document);

