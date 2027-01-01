/**
 * Native Property -> Unit choice adapter.
 * Uses the original Elementor buttons and existing Form 6 Room Type select.
 * QA fixture selection stays local and cannot create a booking/price.
 */
(() => {
 'use strict';
 const cfg=window.MAD4BNativeUnitChoiceConfigV1;
 if(!cfg||!Number.isSafeInteger(Number(cfg.tourId))||
   Number(cfg.tourId)<1||window.MAD4BRateUnitChoices)return;
 const tourId=Number(cfg.tourId),selections=new Map();
 const asId=v=>/^[1-9][0-9]*$/.test(String(v??''))?Number(v):0;
 const strings={
  en:{view:'Quick View',select:'Select Room',selected:'Selected',qaSelected:'Selected for preview',qaNote:'Example only · not added to your booking',
   selectRate:'Select a Tour Rate first',selectHotel:'Choose this accommodation in the selected package first',
   notCertified:'This room is not available in the validated accommodation catalog. Request a quote.'},
  ar:{view:'معاينة سريعة',select:'اختر الغرفة',selected:'تم الاختيار',qaSelected:'تم الاختيار للمعاينة',
    qaNote:'مثال توضيحي فقط، لم يُضَف إلى الحجز',
    selectRate:'اختر سعر الرحلة أولاً',selectHotel:'اختر مكان الإقامة من الباقة المحددة أولًا',
    notCertified:'هذه الوحدة ليست ضمن كتالوج الإقامة المعتمد؛ اطلب عرض سعر.'},
  es:{view:'Vista rápida',select:'Elegir habitación',selected:'Seleccionado',qaSelected:'Seleccionado para vista',qaNote:'Ejemplo; no forma parte de la reserva',
    selectRate:'Elige primero una tarifa',selectHotel:'Elige primero el alojamiento',
    notCertified:'Habitación pendiente de confirmación; solicita presupuesto.'},
  fr:{view:'Aperçu rapide',select:'Choisir la chambre',selected:'Sélectionnée',qaSelected:'Sélectionné pour aperçu',qaNote:'Exemple uniquement · non ajouté à la réservation',
    selectRate:'Choisissez d’abord un tarif',selectHotel:'Choisissez d’abord l’hébergement',
    notCertified:'Chambre non validée ; demandez un devis.'},
  de:{view:'Schnellansicht',select:'Zimmer auswählen',selected:'Ausgewählt',qaSelected:'Für Vorschau gewählt',qaNote:'Nur Beispiel · nicht zur Buchung hinzugefügt',
    selectRate:'Zuerst Rate wählen',selectHotel:'Zuerst Unterkunft wählen',
    notCertified:'Zimmer ist nicht bestätigt; bitte Angebot anfordern.'},
  it:{view:'Anteprima',select:'Seleziona camera',selected:'Selezionata',qaSelected:'Selezionato per anteprima',qaNote:'Solo esempio · non aggiunto alla prenotazione',
    selectRate:'Seleziona prima la tariffa',selectHotel:'Seleziona prima la struttura',
    notCertified:'Camera non confermata; richiedi un preventivo.'}
 };
 const lang=String(document.documentElement.lang||'en').split(/[-_]/)[0].toLowerCase();
 const i18n=strings[lang]||strings.en;
 const unitCfg=window.MAD4BUnitPreviewConfig||{};
 const marker=unitCfg.nativeSelector||'.mad4b-unit-host';
 const gridSel=unitCfg.gridSelector||'.mad4b-unit-grid';
 const actionsSel=unitCfg.actionsSelector||'.mad4b-unit-actions';
 const typeSel=unitCfg.typeSelector||'.mad4b-unit-type';
 const unitRowSelector=gridSel+' .jet-listing-grid__item[data-post-id]';
 const optionsById=(unitId,scope)=>[...(scope?.querySelectorAll(unitRowSelector)||[])]
   .filter(el=>asId(el.dataset.postId)===unitId);
 function itemContext(button) {
  const host=button.closest(marker),unitRow=button.closest('.jet-listing-grid__item[data-post-id]');
  if(!host||!unitRow)return null;
  const unitId=asId(unitRow.dataset.postId);
  const preview=host.dataset.mad4bUnitPreview==='1';
  if(preview){
   // Display inside the authentic Blue Shadow Property card, while the
   // draft unit relation remains with the isolated fixture Property.
   const propertyId=asId(host.dataset.mad4bPreviewSourceProperty);
   const displayPropertyId=asId(host.dataset.mad4bPreviewDisplayProperty);
   const displayRateId=asId(host.dataset.mad4bPreviewRate);
   const displayed=asId(host.closest('.jet-listing-grid__item[data-post-id]')?.dataset.postId);
   const rateRow=host.closest('.jet-listing-dynamic-post-61070');
   if(propertyId!==66998||displayPropertyId!==35964||displayed!==displayPropertyId||
     displayRateId!==61070||!rateRow||unitId===0)return null;
   return{unitId,propertyId,displayPropertyId,rateId:0,tourId,stageKey:'qa',qa:true,
    host,row:unitRow,button,key:'preview|'+displayRateId+'|'+displayPropertyId};
  }
  const list=host.closest('.booking-choice-list');
  const propertyRow=host.closest('.jet-listing-grid__item[data-post-id]');
  const rateRow=list?.closest('.jet-listing-grid__item[data-post-id]');
  const stage=host.closest('[data-booking-choice-stage]');
  const propertyId=asId(propertyRow?.dataset.postId),rateId=asId(rateRow?.dataset.postId);
  if(!list||!propertyId||!rateId||!unitId)return null;
  const stageKey=stage?.dataset.bookingChoiceStage||'';
  let plan=null;
  try{plan=JSON.parse(list.dataset.bookingChoicePlan||'null');}catch(_){plan=null;}
  if(plan&&Array.isArray(plan.stages)&&plan.stages.length&&stageKey){
   const valid=plan.stages.some(group=>group.key===stageKey&&
     Array.isArray(group.properties)&&group.properties.map(Number).includes(propertyId));
   if(!valid)return null;
  }
  return{unitId,propertyId,rateId,tourId,stageKey,qa:false,host,row:unitRow,button,
   key:[rateId,stageKey,propertyId].join('|')};
 }
 function contextOfUnit(selection){
  const wanted=asId(selection.unitId),propertyId=asId(selection.propertyId);
  const rateId=Number(selection.rateId||0);
  const tour=asId(selection.tourId);
  if(!wanted||!propertyId||tour!==tourId)return null;
  const buttons=[...document.querySelectorAll(marker+' '+unitRowSelector+
    ' .mad4b-rate-unit-select-btn .elementor-button')];
  return buttons.map(itemContext).find(x=>x&&x.unitId===wanted&&x.propertyId===propertyId&&
    x.rateId===rateId)||null;
 }
 function status(info,message){
  const card=info.row.querySelector('.mad4b-rate-unit-original-style')||info.row;
  const actions=card.querySelector(actionsSel);
  if(!actions)return;
  let output=actions.querySelector('.mad4b-unit-selection-status');
  if(!output){output=document.createElement('output');output.className='mad4b-unit-selection-status';
    output.setAttribute('aria-live','polite');actions.append(output);}
  output.textContent=message;
 }
 function render() {
  document.querySelectorAll(marker).forEach(host=>{
   const rows=host.querySelectorAll(unitRowSelector);
   rows.forEach(row=>{
    if(host.dataset.mad4bUnitPreview==='1'){
     const title=row.querySelector('h3.jet-listing-dynamic-field__content');
     if(title&&/^QA ONLY\s*·\s*/i.test(title.textContent.trim())){
      let name=title.textContent.trim().replace(/^QA ONLY\s*·\s*/i,'');
      if(!/cabin|suite/i.test(name))name+=' Cabin';
      title.textContent=name;
     }
     const type=row.querySelector(typeSel+' .jet-listing-dynamic-field__content');
     if(type){
      const raw=type.textContent.trim();
      if(raw==='Twin Room')type.textContent='Twin Cabin';
      if(raw==='Family Room')type.textContent='Family Cabin';
     }
    }
    const unitType=row.querySelector(typeSel+' .jet-listing-dynamic-field__content');
    if(unitType){
     const raw=unitType.textContent.trim();
     if(/^[a-z0-9]+(?:_[a-z0-9]+)+$/.test(raw)){
      unitType.textContent=raw.replace(/_/g,' ').replace(/\b[a-z]/g,c=>c.toUpperCase());
     }
    }
    for(const cls of ['mad4b-rate-unit-preview-btn','mad4b-rate-unit-select-btn']){
     const anchor=row.querySelector('.'+cls+' a.elementor-button');
     if(!anchor)continue;
     const info=itemContext(anchor);if(!info)continue;
     anchor.setAttribute('href','#');
     anchor.setAttribute('role','button');
     if(cls==='mad4b-rate-unit-preview-btn'){
      anchor.setAttribute('aria-haspopup','dialog');
      anchor.setAttribute('aria-label',i18n.view+': '+(row.querySelector('h3')?.textContent?.trim()||'Room'));
      const label=anchor.querySelector('.elementor-button-text');
      if(label&&label.textContent!==i18n.view)label.textContent=i18n.view;
     }else{
      const selected=selections.get(info.key)===info.unitId;
      anchor.classList.toggle('is-selected',selected);
      anchor.setAttribute('aria-pressed',String(selected));
      const label=selected?(info.qa?i18n.qaSelected:i18n.selected):i18n.select;
      const txt=anchor.querySelector('.elementor-button-text');
      if(txt&&txt.textContent!==label)txt.textContent=label;
      const card=row.querySelector('.mad4b-rate-unit-original-style');
      card?.classList.toggle('is-selected',selected);
      // QA status remains explicit, including after AJAX/lazy rehydration.
      if(info.qa&&selected)status(info,i18n.qaNote);
     }
    }
   });
  });
 }
 function notify(info,kind){
  document.dispatchEvent(new CustomEvent('mad4b-native-unit-choice-change',{
   detail:{schemaVersion:1,tourId,rateId:info.rateId,propertyId:info.propertyId,
    stageKey:info.stageKey,unitId:info.unitId,
    selected:selections.get(info.key)===info.unitId,qaOnly:info.qa,
    status:info.qa?'qa_local_only':'form6_room_choice_requires_server_validation',
    bookingAuthorized:false,priceAuthority:false,kind}
  }));
 }
 let pendingRoom=null;
 function matchesRoom(info){
  const snapshot=window.SharedPresentationSelectionV1?.getSnapshot?.();
  return Number(snapshot?.selectedRateId)===info.rateId&&Number(snapshot.rates?.find(r=>Number(r.rateId)===info.rateId)?.stages?.[info.stageKey])===info.propertyId;
 }
 function clearRoom(){
  if(!pendingRoom)return;
  const old=pendingRoom;pendingRoom=null;
  old.controller.abort();selections.delete(old.info.key);
  if(old.field)old.field.remove();old.label?.remove();status(old.info,'');render();
 }
 document.addEventListener('shared-presentation-selection-changed',()=>{
  if(pendingRoom&&!matchesRoom(pendingRoom.info))clearRoom();
 });
 document.addEventListener('reset',clearRoom,true);
 function requestRoom(info){
  const f=document.querySelector('#fluentform_6');
  if(!f||!matchesRoom(info))return;
  const value={tour:tourId,rate:info.rateId,property:info.propertyId,unit:info.unitId,stage:info.stageKey};
  const current={info,controller:new AbortController()};pendingRoom=current;
  status(info,'Checking room preference…');
  fetch('/wp-json/mad4b-pricing/v1/unit-preference?'+new URLSearchParams(value),{signal:current.controller.signal})
   .then(r=>r.ok?r.json():null).then(data=>{
    if(current!==pendingRoom||!matchesRoom(info))return;
    if(!data||data.status!=='request_only'||Object.keys(value).some(k=>value[k]!==data[k]))throw Error();
    const field=document.createElement('input');field.type='hidden';field.name='mad4b_unit_preference';field.value=JSON.stringify(value);
    current.field=field;f.append(field);
    const label=document.createElement('div');label.setAttribute('role','status');label.dataset.roomRequest='';
    label.textContent=data.name+' · Room request subject to confirmation';current.label=label;
    (f.querySelector('[data-vessel-summary]')||f.elements.no_of_adults?.closest('.ff-el-group'))?.after(label);
    selections.set(info.key,info.unitId);render();status(info,'Room requested · Subject to confirmation');
    field.dispatchEvent(new Event('change',{bubbles:true}));notify(info,'inquiry-room-preference');
   }).catch(()=>{if(current===pendingRoom){clearRoom();status(info,i18n.notCertified)}});
 }
 function choose(input){
  const info=contextOfUnit(input);
  if(!info)return{ok:false,message:'Unit does not belong to the displayed hotel option'};
  if(info.qa) {
   const selected=selections.get(info.key)===info.unitId;
   if(selected)selections.delete(info.key);
   else selections.set(info.key,info.unitId);
   render();status(info,i18n.qaNote);notify(info,'qa-only');
   return {ok:true,qaOnly:true};
  }
  const same=pendingRoom?.info.key===info.key&&pendingRoom.info.unitId===info.unitId;
  clearRoom();if(same)return{ok:true,removed:true};
  const broker=window.SharedPresentationSelectionV1;
  let snapshot=broker?.getSnapshot?.();
  let autoPromoted=false;
  // Auto-parent adaptive select: choosing a child Unit promotes its parent
  // Tour Rate and Property through the existing native selection events.
  if(!snapshot||Number(snapshot.tourId)!==tourId||
     Number(snapshot.selectedRateId)!==info.rateId) {
   document.dispatchEvent(new CustomEvent('rate-selection-request',{
    detail:{tourId,rateId:String(info.rateId),remove:false}
   }));
   autoPromoted=true;
   snapshot=broker?.getSnapshot?.();
   if(!snapshot||Number(snapshot.tourId)!==tourId||
      Number(snapshot.selectedRateId)!==info.rateId) {
    status(info,i18n.selectRate);
    return{ok:false,message:i18n.selectRate};
   }
  }
  let selectedRate=snapshot.rates?.find(x=>Number(x.rateId)===info.rateId);
  if(info.stageKey&&Number(selectedRate?.stages?.[info.stageKey])!==info.propertyId){
   document.dispatchEvent(new CustomEvent('booking-option-selection-change',{
    detail:{tourId,contextId:String(info.rateId),stageKey:info.stageKey,
     optionId:String(info.propertyId),selected:true}
   }));
   autoPromoted=true;
   snapshot=broker?.getSnapshot?.();
   selectedRate=snapshot?.rates?.find(x=>Number(x.rateId)===info.rateId);
   if(Number(selectedRate?.stages?.[info.stageKey])!==info.propertyId){
    status(info,i18n.selectHotel);
    return{ok:false,message:i18n.selectHotel};
   }
  }
  const list=info.host.closest('.booking-choice-list');
  if(list?.hasAttribute('data-vessel-config'))document.dispatchEvent(new CustomEvent('mad4b-parent-unit',{detail:{list,tourId,propertyId:info.propertyId}}));
  // Prefer the verified price catalog. An independent request never grants price authority.

  // stay picker, populated by the server tour-form-stay-options catalog.
  const token=[info.rateId,info.stageKey,info.propertyId].join('|');
  const applyUnit=()=>{
   const stay=[...document.querySelectorAll('.shared-stay-row')].find(el=>el.dataset.stayToken===token);
   const nativeSelect=stay?.querySelector('.shared-stay-field select');
   const permitted=[...(nativeSelect?.options||[])].some(x=>asId(x.value)===info.unitId);
   if(!nativeSelect||!permitted)return false;
   nativeSelect.value=String(info.unitId);
   nativeSelect.dispatchEvent(new Event('change',{bubbles:true}));
   if(asId(nativeSelect.value)!==info.unitId)return false;
   selections.set(info.key,info.unitId);
   render();status(info,'Room preference added to Form 6 · subject to supplier confirmation');
   notify(info,autoPromoted?'auto-parent-form6-room-select':'existing-form6-room-select');
   return true;
  };
  if(applyUnit())return{ok:true,qaOnly:false,autoPromoted};
  if(autoPromoted){
   // Wait briefly for Form 6 stay row hydration after auto-selecting Rate/Hotel.
   let tries=0;
   const retry=()=>{
    tries++;
    if(applyUnit())return;
    if(tries<6)window.setTimeout(retry,120);
    else requestRoom(info);
   };
   status(info,'Updating selected rate & hotel…');
   window.setTimeout(retry,80);
   return{ok:true,pending:true,autoPromoted:true};
  }
  requestRoom(info);
  return{ok:true,pending:true,autoPromoted};
 }
 function ensureUnifiedQvStyles(){
  if(document.getElementById('mad4b-unified-unit-qv-css'))return;
  const st=document.createElement('style');
  st.id='mad4b-unified-unit-qv-css';
  st.textContent=[
   '.mad4b-uqv-modal{position:fixed;inset:0;z-index:999999;background:rgba(15,23,42,.64);display:none;align-items:center;justify-content:center;padding:16px;backdrop-filter:blur(2px)}',
   '.mad4b-uqv-modal.is-open{display:flex}',
   '.mad4b-uqv-dialog{position:relative;width:min(680px,100%);max-height:92vh;overflow:auto;background:#fff;border-radius:16px;padding:20px 22px 22px;box-shadow:0 24px 60px rgba(15,23,42,.28);color:#0f2e4a;font-family:inherit}',
   '.mad4b-uqv-close{position:sticky;top:0;float:right;margin:-2px -2px 0 8px;width:30px!important;min-width:30px!important;max-width:30px!important;height:30px!important;min-height:30px!important;padding:0!important;border-radius:50%!important;border:1px solid #cbd5e1!important;background:#fff!important;color:#0f2e4a!important;font-size:18px!important;font-weight:400!important;line-height:1!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;cursor:pointer;z-index:5;box-shadow:none!important;text-transform:none!important}',
   '.mad4b-uqv-close:hover{background:#0f2e4a!important;color:#fff!important;border-color:#0f2e4a!important}',
   '.mad4b-uqv-kicker{font-size:10px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#b28b4d;margin-bottom:3px}',
   '.mad4b-uqv-title{margin:0 36px 2px 0;font-size:18px!important;line-height:1.25!important;font-weight:700!important;color:#0f2e4a!important}',
   '.mad4b-uqv-sub{font-size:12px;color:#475569;margin-bottom:10px}',
   '.mad4b-uqv-gal{position:relative;border-radius:12px;overflow:hidden;background:#f1f5f9;margin-bottom:8px;aspect-ratio:16/10}',
   '.mad4b-uqv-gal img{width:100%;height:100%;object-fit:cover;display:block;cursor:zoom-in}',
   '.mad4b-uqv-nav{position:absolute;top:50%;transform:translateY(-50%);width:32px!important;min-width:32px!important;max-width:32px!important;height:32px!important;min-height:32px!important;padding:0!important;border-radius:50%!important;border:1px solid rgba(15,46,74,.18)!important;background:rgba(255,255,255,.94)!important;color:#0f2e4a!important;font-size:20px!important;font-weight:600!important;line-height:1!important;cursor:pointer;display:flex!important;align-items:center!important;justify-content:center!important;box-shadow:0 2px 8px rgba(15,23,42,.18)!important}',
   '.mad4b-uqv-nav:hover{background:#0f2e4a!important;color:#fff!important}',
   '.mad4b-uqv-nav.is-prev{left:10px}.mad4b-uqv-nav.is-next{right:10px}',
   '.mad4b-uqv-count{position:absolute;right:10px;bottom:10px;background:rgba(15,23,42,.72);color:#fff;font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px}',
   '.mad4b-uqv-thumbs{display:flex;gap:8px;overflow-x:auto;padding-bottom:4px;margin-bottom:10px}',
   '.mad4b-uqv-thumb{flex:0 0 68px!important;width:68px!important;min-width:68px!important;height:48px!important;min-height:48px!important;border-radius:8px!important;overflow:hidden;border:2px solid transparent!important;padding:0!important;background:none!important;cursor:pointer;opacity:.72;box-shadow:none!important}',
   '.mad4b-uqv-thumb.is-active{border-color:#0f2e4a!important;opacity:1}',
   '.mad4b-uqv-thumb img{width:100%;height:100%;object-fit:cover;display:block}',
   '.mad4b-uqv-note{font-size:11px;color:#64748b;margin:-2px 0 8px}',
   '.mad4b-uqv-pills{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 14px}',
   '.mad4b-uqv-pill{font-size:11px;font-weight:600;line-height:1.2;padding:4px 9px;border-radius:999px;background:#f8fafc;color:#1e3a4c;border:1px solid #cbd5e1}',
   '.mad4b-uqv-pill.is-type{background:#eff6ff;border-color:#bfdbfe;color:#0f2e4a}',
   '.mad4b-uqv-pill.is-board{background:#fef3c7;border-color:#fcd34d;color:#78350f}',
   '.mad4b-uqv-pill.is-amenity{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}',
   '.mad4b-uqv-cta{width:100%!important;min-height:40px!important;height:40px!important;padding:0 16px!important;border:0!important;border-radius:8px!important;background:#0f2e4a!important;color:#fff!important;font-size:13px!important;font-weight:700!important;line-height:1!important;letter-spacing:.01em!important;cursor:pointer;transition:background .15s;box-shadow:none!important;text-transform:none!important}',
   '.mad4b-uqv-cta:hover{background:#174a55!important}',
   '.mad4b-uqv-empty{padding:36px 16px;text-align:center;background:#f8fafc;border-radius:12px;color:#64748b;font-size:13px;margin-bottom:12px}',
   '.mad4b-uqv-lb{position:fixed;inset:0;z-index:1000000;background:rgba(15,23,42,.92);display:none;align-items:center;justify-content:center;padding:20px}',
   '.mad4b-uqv-lb.is-open{display:flex}',
   '.mad4b-uqv-lb img{max-width:94vw;max-height:90vh;border-radius:10px;box-shadow:0 20px 60px rgba(0,0,0,.5)}',
   '.mad4b-uqv-lb-close{position:fixed;top:18px;right:20px;width:40px;height:40px;border-radius:50%;border:1px solid rgba(255,255,255,.35);background:rgba(15,23,42,.7);color:#fff;font-size:24px;line-height:1;cursor:pointer}'
  ].join('');
  document.head.appendChild(st);
 }
 function ensureUnifiedQvModal(){
  ensureUnifiedQvStyles();
  let m=document.getElementById('mad4b-unified-unit-qv-modal');
  if(m)return m;
  m=document.createElement('div');
  m.id='mad4b-unified-unit-qv-modal';
  m.className='mad4b-uqv-modal';
  m.innerHTML='<div class="mad4b-uqv-dialog" role="dialog" aria-modal="true" aria-label="Room Quick View">'
   +'<button type="button" class="mad4b-uqv-close" aria-label="Close">×</button>'
   +'<div class="mad4b-uqv-body"></div></div>';
  document.body.appendChild(m);
  const lb=document.createElement('div');
  lb.id='mad4b-unified-unit-qv-lb';
  lb.className='mad4b-uqv-lb';
  lb.innerHTML='<button type="button" class="mad4b-uqv-lb-close" aria-label="Close image">×</button><img alt="" />';
  document.body.appendChild(lb);
  const closeAll=()=>{m.classList.remove('is-open');lb.classList.remove('is-open');};
  m.addEventListener('click',ev=>{if(ev.target===m||ev.target.closest('.mad4b-uqv-close'))m.classList.remove('is-open');});
  lb.addEventListener('click',ev=>{if(ev.target===lb||ev.target.closest('.mad4b-uqv-lb-close'))lb.classList.remove('is-open');});
  document.addEventListener('keydown',ev=>{
   if(ev.key==='Escape'){
    if(lb.classList.contains('is-open'))lb.classList.remove('is-open');
    else if(m.classList.contains('is-open'))closeAll();
   }
  });
  return m;
 }
 function escHtml(v){
  return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 }
 function renderUnifiedQv(m,data,info){
  const body=m.querySelector('.mad4b-uqv-body');
  const gal=Array.isArray(data.gallery)?data.gallery.filter(Boolean):[];
  let idx=0;
  let h='<div class="mad4b-uqv-kicker">'+(data.qaOnly?'Cabin layout preview':'Room &amp; cabin details')+'</div>';
  h+='<h3 class="mad4b-uqv-title">'+escHtml(data.title||'Room & Cabin')+'</h3>';
  if(data.propertyTitle)h+='<div class="mad4b-uqv-sub">'+escHtml(data.propertyTitle)+'</div>';
  if(gal.length){
   h+='<div class="mad4b-uqv-gal"><img class="mad4b-uqv-main" src="'+escHtml(gal[0])+'" alt="'+escHtml(data.title||'')+'" />';
   if(gal.length>1){
    h+='<button type="button" class="mad4b-uqv-nav is-prev" aria-label="Previous photo">‹</button>';
    h+='<button type="button" class="mad4b-uqv-nav is-next" aria-label="Next photo">›</button>';
    h+='<span class="mad4b-uqv-count">1 / '+gal.length+'</span>';
   }
   h+='</div>';
   if(gal.length>1){
    h+='<div class="mad4b-uqv-thumbs">'+gal.map((u,i)=>'<button type="button" class="mad4b-uqv-thumb'+(i===0?' is-active':'')+'" data-idx="'+i+'"><img src="'+escHtml(u)+'" alt="" /></button>').join('')+'</div>';
   }
   if(data.isPropertyFallback)h+='<div class="mad4b-uqv-note">Representative property photos</div>';
  }else{
   h+='<div class="mad4b-uqv-empty">No room photos attached yet</div>';
  }
  const pills=[];
  if(data.boardType)pills.push('<span class="mad4b-uqv-pill is-board">'+escHtml(data.boardType)+'</span>');
  if(data.roomType)pills.push('<span class="mad4b-uqv-pill is-type">'+escHtml(data.roomType)+'</span>');
  (data.specs||[]).forEach(sp=>pills.push('<span class="mad4b-uqv-pill">'+escHtml(sp)+'</span>'));
  (data.amenities||[]).forEach(am=>pills.push('<span class="mad4b-uqv-pill is-amenity">'+escHtml(am)+'</span>'));
  if(pills.length)h+='<div class="mad4b-uqv-pills">'+pills.join('')+'</div>';
  h+='<button type="button" class="mad4b-uqv-cta">'+(data.qaOnly?'Select for preview':'Select This Room')+'</button>';
  body.innerHTML=h;
  const mainImg=body.querySelector('.mad4b-uqv-main');
  const countEl=body.querySelector('.mad4b-uqv-count');
  const thumbBtns=[...body.querySelectorAll('.mad4b-uqv-thumb')];
  const setIdx=n=>{
   if(!gal.length||!mainImg)return;
   idx=(n+gal.length)%gal.length;
   mainImg.src=gal[idx];
   if(countEl)countEl.textContent=(idx+1)+' / '+gal.length;
   thumbBtns.forEach((b,bi)=>b.classList.toggle('is-active',bi===idx));
  };
  body.querySelector('.mad4b-uqv-nav.is-prev')?.addEventListener('click',()=>setIdx(idx-1));
  body.querySelector('.mad4b-uqv-nav.is-next')?.addEventListener('click',()=>setIdx(idx+1));
  thumbBtns.forEach(b=>b.addEventListener('click',()=>setIdx(Number(b.dataset.idx)||0)));
  if(mainImg)mainImg.addEventListener('click',()=>{
   const lb=document.getElementById('mad4b-unified-unit-qv-lb');
   const lbImg=lb?.querySelector('img');
   if(lb&&lbImg){lbImg.src=gal[idx];lbImg.alt=data.title||'';lb.classList.add('is-open');}
  });
  body.querySelector('.mad4b-uqv-cta')?.addEventListener('click',()=>{
   const res=choose(info);
   if(res.ok){m.classList.remove('is-open');}
   else status(info,res.message);
  });
 }
 function quickView(info){
  const m=ensureUnifiedQvModal();
  const body=m.querySelector('.mad4b-uqv-body');
  const fallbackTitle=info.row.querySelector('h3')?.textContent?.trim()||'Room & Cabin';
  const fallbackImg=info.row.querySelector('img')?.currentSrc||info.row.querySelector('img')?.src||'';
  body.innerHTML='<div class="mad4b-uqv-kicker">Room &amp; cabin details</div>'
   +'<h3 class="mad4b-uqv-title">'+escHtml(fallbackTitle)+'</h3>'
   +'<div class="mad4b-uqv-empty">Loading room details…</div>';
  m.classList.add('is-open');
  const url=new URL(location.pathname,location.origin);
  url.searchParams.set('mad4b_unit_qv_json','1');
  url.searchParams.set('mad4b_parent',String(info.tourId));
  url.searchParams.set('mad4b_rate',String(info.rateId));
  url.searchParams.set('mad4b_property',String(info.propertyId));
  url.searchParams.set('mad4b_unit',String(info.unitId));
  if(info.qa)url.searchParams.set('mad4b_units_preview','1');
  fetch(url.toString(),{credentials:'same-origin'})
   .then(r=>r.json())
   .then(json=>{
    if(json&&json.success&&json.data)renderUnifiedQv(m,json.data,info);
    else renderUnifiedQv(m,{title:fallbackTitle,gallery:fallbackImg?[fallbackImg]:[],specs:[],amenities:[],qaOnly:info.qa},info);
   })
   .catch(()=>{
    renderUnifiedQv(m,{title:fallbackTitle,gallery:fallbackImg?[fallbackImg]:[],specs:[],amenities:[],qaOnly:info.qa},info);
   });
 }
 document.addEventListener('click',event=>{
  const clicked=event.target.closest?.(
   marker+' '+actionsSel+' .elementor-button');
  if(!clicked)return;
  if(clicked.closest('.mad4b-rate-unit-preview-btn')){
   event.preventDefault();event.stopPropagation();
   const info=itemContext(clicked);if(!info)return;
   quickView(info);
  }else if(clicked.closest('.mad4b-rate-unit-select-btn')){
   event.preventDefault();event.stopPropagation();
   const info=itemContext(clicked);if(!info)return;
   const result=choose(info);
   if(!result.ok)status(info,result.message);
  }
 },true);
 let queued=false;
 function schedule(){if(queued)return;queued=true;
  requestAnimationFrame(()=>{queued=false;render();});
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',schedule,{once:true});
 else schedule();
 document.addEventListener('jet-filter-content-rendered',schedule);
 document.addEventListener('shared-presentation-selection-changed',schedule);
 document.addEventListener('jet-engine/listing-grid/after-lazy-load',schedule);
 const observer=new MutationObserver(records=>{
  if(records.some(record=>[...record.addedNodes].some(node=>node.nodeType===1&&
    (node.matches?.(marker+','+actionsSel+',.jet-listing-grid__item')||
     node.querySelector?.(marker+','+actionsSel)))))schedule();
 });
 const observe=()=>document.body&&observer.observe(document.body,{subtree:true,childList:true});
 if(document.body)observe();else document.addEventListener('DOMContentLoaded',observe,{once:true});
 window.MAD4BRateUnitChoices=Object.freeze({
  version:'0.1.0-qa',choose,getSelections:()=>[...selections].map(([key,unitId])=>({key,unitId})),
  presentationOnly:true
 });
})();
