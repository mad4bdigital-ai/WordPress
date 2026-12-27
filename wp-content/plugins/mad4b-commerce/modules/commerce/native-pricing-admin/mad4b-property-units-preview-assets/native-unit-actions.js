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
   selectRate:'Select a Tour Rate first',selectHotel:'Select this hotel in the active Rate first',
   notCertified:'This room is not available in the validated accommodation catalog. Request a quote.'},
  ar:{view:'معاينة سريعة',select:'اختر الغرفة',selected:'تم الاختيار',qaSelected:'تم الاختيار للمعاينة',
    qaNote:'مثال توضيحي فقط، لم يُضَف إلى الحجز',
    selectRate:'اختر سعر الرحلة أولاً',selectHotel:'اختر الفندق من سعر الرحلة أولاً',
    notCertified:'هذه الوحدة ليست ضمن كتالوج الإقامة المعتمد؛ اطلب عرض سعر.'},
  es:{view:'Vista rápida',select:'Elegir habitación',selected:'Seleccionado',qaSelected:'Seleccionado para vista',qaNote:'Ejemplo; no forma parte de la reserva',
    selectRate:'Elige primero una tarifa',selectHotel:'Selecciona primero el hotel',
    notCertified:'Habitación pendiente de confirmación; solicita presupuesto.'},
  fr:{view:'Aperçu rapide',select:'Choisir la chambre',selected:'Sélectionnée',qaSelected:'Sélectionné pour aperçu',qaNote:'Exemple uniquement · non ajouté à la réservation',
    selectRate:'Choisissez d’abord un tarif',selectHotel:'Choisissez d’abord l’hôtel',
    notCertified:'Chambre non validée ; demandez un devis.'},
  de:{view:'Schnellansicht',select:'Zimmer auswählen',selected:'Ausgewählt',qaSelected:'Für Vorschau gewählt',qaNote:'Nur Beispiel · nicht zur Buchung hinzugefügt',
    selectRate:'Zuerst Rate wählen',selectHotel:'Zuerst Hotel wählen',
    notCertified:'Zimmer ist nicht bestätigt; bitte Angebot anfordern.'},
  it:{view:'Anteprima',select:'Seleziona camera',selected:'Selezionata',qaSelected:'Selezionato per anteprima',qaNote:'Solo esempio · non aggiunto alla prenotazione',
    selectRate:'Seleziona prima la tariffa',selectHotel:'Seleziona prima l’hotel',
    notCertified:'Camera non confermata; richiedi un preventivo.'}
 };
 const lang=String(document.documentElement.lang||'en').split(/[-_]/)[0].toLowerCase();
 const i18n=strings[lang]||strings.en;
 const marker='.elementor-element:has(.mad4b-property-units-disclosure)';
 const unitRowSelector='.elementor-widget-jet-listing-grid .jet-listing-grid__item[data-post-id]';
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
  if(!list||!stage||!propertyId||!rateId||!unitId)return null;
  let plan;
  try{plan=JSON.parse(list.dataset.bookingChoicePlan||'null');}catch(_){return null;}
  const valid=(plan?.stages||[]).some(group=>group.key===stage.dataset.bookingChoiceStage&&
    Array.isArray(group.properties)&&group.properties.map(Number).includes(propertyId));
  if(!valid)return null;
  const stageKey=stage.dataset.bookingChoiceStage;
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
  const actions=card.querySelector('.elementor-widget-button');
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
     const type=row.querySelector('.jet-listing-dynamic-field__content');
     if(type){
      const raw=type.textContent.trim();
      if(raw==='Twin Room')type.textContent='Twin Cabin';
      if(raw==='Family Room')type.textContent='Family Cabin';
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
  const broker=window.SharedPresentationSelectionV1;
  const snapshot=broker?.getSnapshot?.();
  if(!snapshot||Number(snapshot.tourId)!==tourId||
     Number(snapshot.selectedRateId)!==info.rateId) {
   status(info,i18n.selectRate);
   return{ok:false,message:i18n.selectRate};
  }
  const selectedRate=snapshot.rates?.find(x=>Number(x.rateId)===info.rateId);
  if(Number(selectedRate?.stages?.[info.stageKey])!==info.propertyId){
   status(info,i18n.selectHotel);
   return{ok:false,message:i18n.selectHotel};
  }
  // The only actual Unit preference owner is the existing Fluent Form 6
  // stay picker, populated by the server tour-form-stay-options catalog.
  const token=[info.rateId,info.stageKey,info.propertyId].join('|');
  const stay=[...document.querySelectorAll('.shared-stay-row')].find(el=>el.dataset.stayToken===token);
  const nativeSelect=stay?.querySelector('.shared-stay-field select');
  const permitted=[...(nativeSelect?.options||[])].some(x=>asId(x.value)===info.unitId);
  if(!nativeSelect||!permitted){
   status(info,i18n.notCertified);
   return{ok:false,message:i18n.notCertified};
  }
  nativeSelect.value=String(info.unitId);
  nativeSelect.dispatchEvent(new Event('change',{bubbles:true}));
  if(asId(nativeSelect.value)!==info.unitId){
   status(info,i18n.notCertified);
   return{ok:false,message:i18n.notCertified};
  }
  selections.set(info.key,info.unitId);
  render();status(info,'Room preference added to Form 6 · subject to supplier confirmation');
  notify(info,'existing-form6-room-select');
  return{ok:true,qaOnly:false};
 }
 function quickView(info){
  const url=new URL(location.pathname,location.origin);
  url.searchParams.set('mad4b_unit_quickview','1');
  url.searchParams.set('mad4b_parent',String(info.tourId));
  url.searchParams.set('mad4b_rate',String(info.rateId));
  url.searchParams.set('mad4b_property',String(info.propertyId));
  url.searchParams.set('mad4b_unit',String(info.unitId));
  if(info.qa)url.searchParams.set('mad4b_units_preview','1');
  const title=info.row.querySelector('h3')?.textContent?.trim()||'Room & Cabin';
  document.dispatchEvent(new CustomEvent('mad4b-unit-quickview-open',
   {detail:{tourId,rateId:info.rateId,propertyId:info.propertyId,unitId:info.unitId,
    title,url:url.toString(),trigger:info.button}}));
 }
 document.addEventListener('click',event=>{
  const clicked=event.target.closest?.(
   '.elementor-element:has(.mad4b-property-units-disclosure) .elementor-widget-button .elementor-button');
  if(!clicked)return;
  if(clicked.closest('.mad4b-rate-unit-preview-btn')){
   const info=itemContext(clicked);if(!info)return;
   event.preventDefault();event.stopPropagation();quickView(info);
  }else if(clicked.closest('.mad4b-rate-unit-select-btn')){
   const info=itemContext(clicked);if(!info)return;
   event.preventDefault();event.stopPropagation();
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
    (node.matches?.('.elementor-element:has(.mad4b-property-units-disclosure),.elementor-widget-button,.jet-listing-grid__item')||
     node.querySelector?.('.elementor-element:has(.mad4b-property-units-disclosure),.elementor-widget-button')))))schedule();
 });
 const observe=()=>document.body&&observer.observe(document.body,{subtree:true,childList:true});
 if(document.body)observe();else document.addEventListener('DOMContentLoaded',observe,{once:true});
 window.MAD4BRateUnitChoices=Object.freeze({
  version:'0.1.0-qa',choose,getSelections:()=>[...selections].map(([key,unitId])=>({key,unitId})),
  presentationOnly:true
 });
})();
