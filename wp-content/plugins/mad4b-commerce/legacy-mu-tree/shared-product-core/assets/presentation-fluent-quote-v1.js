/** Governed runtime: server-calculated nonfinancial quote beside original Fluent Form #6. */
(() => {
 'use strict';
 const cfg=window.SharedPresentationFluentConfigV1;
 const broker=window.SharedPresentationSelectionV1;
 if(!cfg?.quoteEndpoint||!broker||window.SharedPresentationFluentQuoteV1||
    cfg.scope!=='tour_single_booking'||
    !document.body.classList.contains('single-tours-and-activities')||
    !cfg.formScopeSelector)return;
 // All accommodation requests share the tour's display currency and current party.
 const stayCurrency=()=>{
  const picker=document.querySelector('.pricing-currency-select');
  const cookie=(document.cookie.match(/(?:^|;\s*)wcml_client_currency=([A-Z]{3})(?:;|$)/)||[])[1];
  for(const candidate of [new URLSearchParams(location.search).get('wcmlc'),picker?.value,cfg.displayCurrency,cookie,cfg.currency]){
   const code=String(candidate||'').trim().toUpperCase();
   if(/^[A-Z]{3}$/.test(code))return code;
  }
  return 'USD';
 };
 const stayAdults=()=>Math.max(1,Number(document.querySelector('#fluentform_6 [name="no_of_adults"],form.fluent_form_6 [name="no_of_adults"]')?.value)||2);
 const stayKey=(rate,n,c)=>[rate,n,c].join(':');
 const stayRequests=new Map();
 const currentStayPrices=new Map();
 function shipPrices(rate){
  const entry=currentStayPrices.get(Number(rate));
  if(!entry||entry.key!==stayKey(rate,stayAdults(),stayCurrency()))return null;
  const state=states.get(document.querySelector('#fluentform_6'));
  return {prices:entry.prices,occupancy:state?.occupancy?.value||''};
 }
 function stayData(rate,adults,currency){
  const key=stayKey(rate,adults,currency);
  if(stayRequests.has(key))return stayRequests.get(key);
  const params=new URLSearchParams({tour_id:cfg.tourId||0,rate_id:rate,adults,currency});
  const task=fetch('/wp-json/mad4b-pricing/v1/ops/hotel-alternatives?'+params)
   .then(r=>r.ok?r.json():null)
   .then(d=>{
    if(!d||!Array.isArray(d.items)||(d.currency&&d.currency!==currency))return null;
    if(d.items.some(i=>(i.currency&&i.currency!==currency)||(i.units||[]).some(u=>u.currency&&u.currency!==currency)))return null;
    if(key===stayKey(rate,stayAdults(),stayCurrency())){
     const prices=new Map();
     for(const row of d.items){
      const amounts={};
      for(const unit of row.units||[]){
       if(['single','double','triple'].includes(unit.occupancy)&&Number.isFinite(Number(unit.amount))&&Number(unit.amount)>0)
        amounts[unit.occupancy]=Number(unit.amount);
      }
      prices.set(Number(row.property_id),amounts);
     }
     currentStayPrices.set(Number(rate),{key,prices});
     document.dispatchEvent(new CustomEvent('mad4b-stay-prices-ready',{detail:{rateId:Number(rate)}}));
    }
    return d;
   }).finally(()=>stayRequests.delete(key));
  stayRequests.set(key,task);
  return task;
 }


 const activeUrlContext=()=>{
  const p=new URLSearchParams(location.search);
  const out={};
  const wcmlc=((p.get('wcmlc')||cfg.displayCurrency||'').trim().toUpperCase());
  if(/^[A-Z]{3}$/.test(wcmlc))out.wcmlc=wcmlc;
  const lang=(p.get('lang')||document.documentElement.lang||'').trim().slice(0,2).toLowerCase();
  if(/^[a-z]{2}$/.test(lang))out.lang=lang;
  return out;
 };
 const withActiveContext=(rawUrl)=>{
  const u=new URL(rawUrl,location.href);
  const ctx=activeUrlContext();
  if(ctx.wcmlc&&!u.searchParams.has('wcmlc'))u.searchParams.set('wcmlc',ctx.wcmlc);
  if(ctx.lang&&!u.searchParams.has('lang'))u.searchParams.set('lang',ctx.lang);
  return u.toString();
 };
 const language=String(document.documentElement.lang||'en').split(/[-_]/)[0].toLowerCase();
 const messages={"en":{"estimate":"Estimated price","adults":"Adult subtotal: ","unpriced":"Adults only · child/infant prices are not included · final total on request","calcAdults":"Calculating adult price…","final":"Final price to confirm","priceOnRequest":"Price on request","calculating":"Calculating…","chooseDate":"Select travel date","chooseRoom":"Select date & occupancy","room":"Room occupancy ","chooseOccupancy":"Choose occupancy","single":"Single","double":"Double","triple":"Triple","noPayment":"No payment required","extras":"Extra activities","transport":"Transport options","from":"From ","tourEstimate":"Tour estimate · subject to confirmation","estimateAvailability":"Estimate · subject to availability","included":"Included","inPackage":"In package","extraToConfirm":"Extras to confirm","noMatchingRates":"No matching rate for this selection · Price on request"},"fr":{"estimate":"Prix estimé","adults":"Sous-total adultes : ","unpriced":"Adultes uniquement · tarifs enfants/bébés non inclus · total définitif sur demande","calcAdults":"Calcul du prix adultes…","final":"Prix final à confirmer","priceOnRequest":"Prix sur demande","calculating":"Calcul en cours…","chooseDate":"Choisissez la date de voyage","chooseRoom":"Choisissez la date et l’occupation","room":"Occupation ","chooseOccupancy":"Choisir l’occupation","single":"Individuelle","double":"Double","triple":"Triple","noPayment":"Aucun paiement requis","extras":"Activités supplémentaires","transport":"Transports","from":"À partir de ","tourEstimate":"Prix indicatif du circuit · à confirmer","estimateAvailability":"Estimation · sous réserve de disponibilité","included":"Inclus","inPackage":"Dans le forfait","extraToConfirm":"Extras à confirmer","noMatchingRates":"Aucun tarif correspondant · Prix sur demande"},"de":{"estimate":"Geschätzter Preis","adults":"Zwischensumme Erwachsene: ","unpriced":"Nur Erwachsene · Kinder-/Babypreise nicht enthalten · Endpreis auf Anfrage","calcAdults":"Erwachsenenpreis wird berechnet…","final":"Endpreis muss bestätigt werden","priceOnRequest":"Preis auf Anfrage","calculating":"Berechnung läuft…","chooseDate":"Reisedatum wählen","chooseRoom":"Datum und Belegung wählen","room":"Zimmerbelegung ","chooseOccupancy":"Belegung wählen","single":"Einzel","double":"Doppel","triple":"Dreibett","noPayment":"Keine Zahlung erforderlich","extras":"Zusatzaktivitäten","transport":"Transportoptionen","from":"Ab ","tourEstimate":"Unverbindlicher Reisepreis · Bestätigung erforderlich","estimateAvailability":"Schätzung · vorbehaltlich Verfügbarkeit","included":"Inklusive","inPackage":"Im Paket","extraToConfirm":"Extras noch zu bestätigen","noMatchingRates":"Kein passender Tarif für diese Auswahl · Preis auf Anfrage"},"es":{"estimate":"Precio estimado","adults":"Subtotal de adultos: ","unpriced":"Solo adultos · no incluye precios de niños/bebés · total final a consultar","calcAdults":"Calculando precio de adultos…","final":"Precio final por confirmar","priceOnRequest":"Precio a consultar","calculating":"Calculando…","chooseDate":"Elige la fecha del viaje","chooseRoom":"Elige fecha y ocupación","room":"Ocupación ","chooseOccupancy":"Elegir ocupación","single":"Individual","double":"Doble","triple":"Triple","noPayment":"No se requiere pago","extras":"Actividades adicionales","transport":"Opciones de transporte","from":"Desde ","tourEstimate":"Precio orientativo · sujeto a confirmación","estimateAvailability":"Estimación · sujeta a disponibilidad","included":"Incluido","inPackage":"En el paquete","extraToConfirm":"Extras por confirmar","noMatchingRates":"No hay tarifa disponible para esta selección · Precio a consultar"},"it":{"estimate":"Prezzo stimato","adults":"Subtotale adulti: ","unpriced":"Solo adulti · prezzi bambini/neonati esclusi · totale finale su richiesta","calcAdults":"Calcolo del prezzo adulti…","final":"Prezzo finale da confermare","priceOnRequest":"Prezzo su richiesta","calculating":"Calcolo in corso…","chooseDate":"Seleziona la data di viaggio","chooseRoom":"Seleziona data e occupazione","room":"Occupazione ","chooseOccupancy":"Scegli occupazione","single":"Singola","double":"Doppia","triple":"Tripla","noPayment":"Nessun pagamento richiesto","extras":"Attività extra","transport":"Opzioni di trasporto","from":"Da ","tourEstimate":"Prezzo indicativo · soggetto a conferma","estimateAvailability":"Stima · soggetta a disponibilità","included":"Incluso","inPackage":"Nel pacchetto","extraToConfirm":"Extra da confermare","noMatchingRates":"Nessuna tariffa disponibile per questa selezione · Prezzo su richiesta"},"ar":{"estimate":"السعر التقديري","adults":"إجمالي البالغين المرجعي: ","unpriced":"البالغون فقط · أسعار الأطفال والرضع غير مشمولة · الإجمالي النهائي عند التأكيد","calcAdults":"جارٍ حساب سعر البالغين…","final":"السعر النهائي يحتاج تأكيدًا","priceOnRequest":"السعر عند الطلب","calculating":"جارٍ الحساب…","chooseDate":"اختر تاريخ الرحلة","chooseRoom":"اختر التاريخ والإشغال","room":"إشغال الغرفة ","chooseOccupancy":"اختر الإشغال","single":"فردية","double":"مزدوجة","triple":"ثلاثية","noPayment":"لا يلزم الدفع الآن","extras":"الأنشطة الإضافية","transport":"خيارات النقل","from":"يبدأ من ","tourEstimate":"سعر الرحلة تقديري ويحتاج تأكيدًا","estimateAvailability":"سعر تقديري حسب التوفر","included":"مشمول","inPackage":"ضمن الباقة","extraToConfirm":"إضافات تحتاج تأكيدًا","noMatchingRates":"لا يوجد سعر مطابق للاختيار الحالي · السعر عند الطلب"}};
 const extraToggleLabels={
   en:{remove:'Remove',restore:'Restore',removed:'Removed'},
   ar:{remove:'إزالة',restore:'استرجاع',removed:'مُزال'},
   fr:{remove:'Retirer',restore:'Restaurer',removed:'Retiré'},
   de:{remove:'Entfernen',restore:'Wiederherstellen',removed:'Entfernt'},
   es:{remove:'Quitar',restore:'Restaurar',removed:'Quitado'},
   it:{remove:'Rimuovi',restore:'Ripristina',removed:'Rimosso'}
 };
 const extraLbl=k=>(extraToggleLabels[language]||extraToggleLabels.en)[k]||extraToggleLabels.en[k];
 const ageEstimateLabels={
   en:'Age-adjusted estimate · subject to confirmation',
   ar:'سعر تقديري يشمل قواعد أعمار الأطفال · يحتاج تأكيدًا',
   fr:'Estimation ajustée selon l’âge · à confirmer',
   de:'Altersabhängige Preisschätzung · vorbehaltlich Bestätigung',
   it:'Stima in base all’età · da confermare',
   es:'Estimación ajustada por edad · sujeta a confirmación'
 };
 const t=key=>key==='ageEstimate'
   ?(cfg.i18n?.ageEstimate??ageEstimateLabels[language]??ageEstimateLabels.en)
   :String(cfg.i18n?.[key]??messages[language]?.[key]??messages.en[key]??key);
 const scopeLabels={
  en:{pricedStays:'Tour + priced stays · more to confirm',stayPending:'Stay price on request',extraStays:'Tour + extras · stays to confirm',estimateStays:'Tour estimate · stays to confirm'},
  ar:{pricedStays:'الرحلة والإقامة المسعّرة · تفاصيل إضافية تحتاج تأكيدًا',stayPending:'سعر الإقامة عند الطلب',extraStays:'الرحلة والإضافات · الإقامة تحتاج تأكيدًا',estimateStays:'تقدير الرحلة · الإقامة تحتاج تأكيدًا'},
  de:{pricedStays:'Reise und berechnete Unterkünfte · weitere Bestätigung erforderlich',stayPending:'Unterkunftspreis auf Anfrage',extraStays:'Reise mit Extras · Unterkunft noch zu bestätigen',estimateStays:'Reiseschätzung · Unterkunft noch zu bestätigen'},
  fr:{pricedStays:'Circuit et hébergements chiffrés · confirmation supplémentaire',stayPending:'Prix de l’hébergement sur demande',extraStays:'Circuit avec extras · hébergement à confirmer',estimateStays:'Estimation du circuit · hébergement à confirmer'},
  es:{pricedStays:'Tour y alojamientos calculados · pendiente de confirmación',stayPending:'Precio del alojamiento a consultar',extraStays:'Tour con extras · alojamiento por confirmar',estimateStays:'Estimación del tour · alojamiento por confirmar'},
  it:{pricedStays:'Tour e soggiorni calcolati · ulteriori conferme',stayPending:'Prezzo del soggiorno su richiesta',extraStays:'Tour con extra · soggiorno da confermare',estimateStays:'Stima del tour · soggiorno da confermare'}
 };
 const scope=key=>String(cfg.i18n?.[key]??scopeLabels[language]?.[key]??scopeLabels.en[key]??key);
 const transportLabels={
  en:{added:'Added',additional:'Additional',toConfirm:'To confirm'},
  ar:{added:'تمت الإضافة',additional:'إضافي',toConfirm:'يحتاج تأكيدًا'},
  fr:{added:'Ajouté',additional:'Supplémentaire',toConfirm:'À confirmer'},
  de:{added:'Hinzugefügt',additional:'Zusätzlich',toConfirm:'Zu bestätigen'},
  es:{added:'Añadido',additional:'Adicional',toConfirm:'Por confirmar'},
  it:{added:'Aggiunto',additional:'Aggiuntivo',toConfirm:'Da confermare'}
 };
 const transportText=key=>String(cfg.i18n?.[key]??transportLabels[language]?.[key]??transportLabels.en[key]??key);
 const numberLocale=document.documentElement.lang||'en';
 const allowedForm=form=>!!(form&&form.matches(cfg.formScopeSelector));
 const bound=new WeakSet(),forms=new Set(),states=new WeakMap();
 const asInt=v=>/^(0|[1-9][0-9]{0,2})$/.test(String(v??''))?Number(v):null;
 // Original Tour Rate post IDs are not traveler counts (many exceed 999).
 const asRateId=v=>/^[1-9][0-9]{0,11}$/.test(String(v??''))&&
   Number.isSafeInteger(Number(v))?Number(v):null;
 const pricingBasisCopy={
  en:{title:'Pricing occupancy · per person',choose:'Choose pricing tier',note:'Rate tier only · room assignment is not confirmed'},
  ar:{title:'فئة التسعير · للفرد',choose:'اختر فئة التسعير',note:'فئة سعر فقط · لا تعني تخصيص غرفة'},
  es:{title:'Ocupación para tarifa · por persona',choose:'Elige la tarifa de ocupación',note:'Solo base de precio · no confirma habitación'},
  fr:{title:'Base tarifaire · par personne',choose:'Choisir la catégorie tarifaire',note:'Base de prix uniquement · aucune chambre confirmée'},
  de:{title:'Preisbelegung · pro Person',choose:'Preiskategorie wählen',note:'Nur Preisbasis · kein Zimmer zugewiesen'},
  it:{title:'Categoria tariffaria · per persona',choose:'Scegli la categoria tariffaria',note:'Solo base di prezzo · nessuna camera assegnata'}
 };
 const pricingText=key=>pricingBasisCopy[language]?.[key]??pricingBasisCopy.en[key];
 const pricedTiers=rate=>{
  if(!rate)return [];
  const raw=cfg.ratePricingBasisChoices?.[String(rate)];
  return Array.isArray(raw)?['single','double','triple'].filter(x=>raw.includes(x)):[];
 };
 // The original Elementor price rows are the primary price-tier control
 // while expanded. Do not create another tier choice or calculate money here.
 const tierNames=['single','double','triple'];
const MAD4B_OCC_POLICY_DEFAULT={schema:'mad4b.occupancy-priority-policy.v1',tie_breaker:'double',shared_triple_requires_lower_price:true,weights:{double:100,triple:100,single:10},bonuses:{triple_lower_than_double:25,triple_higher_than_double:-25,unit_backed_bonus:15,explicit_single_pref_boost:200}};
(function ensureMad4bFfNativeCss(){
 if(typeof document==='undefined'||typeof document.getElementById!=='function'||document.getElementById('mad4b-ff-quote-native-css'))return;
 const st=document.createElement('style');
 st.id='mad4b-ff-quote-native-css';
 st.textContent=[
  '.mad4b-ff-occ-hint{margin-top:6px;padding:6px 10px;border-radius:8px;font-size:12px;line-height:1.4;color:#6e4f16;background:rgba(181,140,66,.12);border:1px solid rgba(181,140,66,.45)}',
  '.mad4b-ff-stay-summary{margin:10px 0 4px;padding:10px 12px;border:1px solid #d7e0e8;border-radius:10px;background:#f7f9fc}',
  '.mad4b-ff-quote-panel{padding:12px;margin-block:12px;border:1px solid var(--e-global-color-secondary,#ddd);border-radius:10px}',
  '.mad4b-ff-rate-row{margin-block:12px}',
  '.mad4b-ff-rate-caption{display:block;font-weight:600;margin-bottom:5px}',
  '.mad4b-ff-rate-select{display:block;width:100%;max-width:100%;min-height:44px}',
  '.mad4b-ff-quote-output{display:block;margin-block:10px;font-weight:600}',
  '.mad4b-extra-adult-pref-wrap{margin-top:6px;margin-bottom:6px}',
  '.mad4b-native-tier-choice{cursor:pointer;border-radius:10px;padding-inline:10px;transition:background-color .15s ease,box-shadow .15s ease}',
  '.mad4b-native-tier-choice:hover{background-color:rgba(181,140,66,.06)}',
  '.mad4b-native-tier-choice[aria-pressed="true"],.mad4b-native-tier-choice.is-price-tier-selected{background-color:rgba(181,140,66,.10)!important;box-shadow:inset 0 0 0 2px var(--e-global-color-accent,#b58c42)!important}',
  '.mad4b-native-tier-choice:focus-visible{outline:3px solid var(--e-global-color-accent,#b58c42);outline-offset:2px}'
 ].join('\n');
 (document.head||document.documentElement).appendChild(st);
})();
const MAD4B_OCC_POLICY=(function(){const db=(typeof window!=='undefined'&&window)?window.MAD4B_OCC_POLICY_FROM_DB:null;if(!db||typeof db!=='object')return MAD4B_OCC_POLICY_DEFAULT;return {schema:db.schema||MAD4B_OCC_POLICY_DEFAULT.schema,tie_breaker:db.tie_breaker||'double',shared_triple_requires_lower_price:(db.shared_triple_requires_lower_price!==false),weights:Object.assign({},MAD4B_OCC_POLICY_DEFAULT.weights,db.weights||{}),bonuses:Object.assign({},MAD4B_OCC_POLICY_DEFAULT.bonuses,db.bonuses||{})};})();
function readTierBasePrices(){
 const out={};
 for(const t of tierNames){
  const el=document.querySelector('.mad4b-native-tier-choice.tour-occupancy-'+t+' [data-mad4b-base-amount],.mad4b-native-tier-choice[data-mad4b-tier="'+t+'"] [data-mad4b-base-amount]');
  const amt=el?parseFloat(String(el.getAttribute('data-mad4b-base-amount')||'').replace(/[^0-9.]/g,'')):NaN;
  if(Number.isFinite(amt)&&amt>0)out[t]=amt;
 }
 return out;
}
function rankOccupancyByPolicy(candidates,unitTiers,epVal,remCount,prices){
 const p=prices||readTierBasePrices();
 const w=MAD4B_OCC_POLICY.weights;
 const b=MAD4B_OCC_POLICY.bonuses;
 const tp=Number(p.triple||0), dp=Number(p.double||0);
 const scored=candidates.map(t=>{
  let score=w[t]||0;
  const reasons=['base:'+score];
  if(t==='triple'&&tp>0&&dp>0){
   if(tp<dp){score+=b.triple_lower_than_double;reasons.push('triple_cheaper:+'+b.triple_lower_than_double);}
   else if(tp>dp){score+=b.triple_higher_than_double;reasons.push('triple_pricier:'+b.triple_higher_than_double);}
   else{reasons.push('equal_price_tie_to_double');}
  }else if(t==='triple'){
   reasons.push('no_price_advantage_tie_to_double');
  }
  if(unitTiers&&unitTiers.size>0&&unitTiers.has(t)){score+=b.unit_backed_bonus;reasons.push('unit_backed:+'+b.unit_backed_bonus);}
  if(t==='single'&&epVal==='single'&&remCount===1){score+=b.explicit_single_pref_boost;reasons.push('explicit_single:+'+b.explicit_single_pref_boost);}
  return {tier:t,score,price:(Number(p[t]||0)||null),reasons};
 });
 scored.sort((x,y)=>{
  if(y.score!==x.score)return y.score-x.score;
  // Tie-breaker: double ALWAYS beats triple and single when weights are equal
  const ord={double:0,triple:1,single:2};
  return (ord[x.tier]??9)-(ord[y.tier]??9);
 });
 return scored;
}
 const rateCardSelector='#tour_rates_accordion, #tour_rates';
 const tierRows=()=>[...document.querySelectorAll(
   tierNames.map(tier=>rateCardSelector.split(', ').map(region=>
     region+' .tour-occupancy-'+tier).join(', ')).join(', ')
 )];
 const nativeTierInfo=node=>{
   const rate=asRateId(node?.closest('.jet-listing-grid__item[data-post-id]')?.dataset.postId);
   const tier=tierNames.find(k=>node?.classList.contains('tour-occupancy-'+k));
   return rate&&tier&&pricedTiers(rate).includes(tier)?{rate,tier}:null;
 };
 const tierRowVisible=node=>{
  if(!node?.isConnected||node.closest('[hidden],[inert],[aria-hidden="true"]'))return false;
  const rect=node.getBoundingClientRect(),style=getComputedStyle(node);
  return rect.width>0&&rect.height>0&&style.visibility==='visible'&&
    style.display!=='none'&&style.opacity!=='0'&&
    (typeof node.checkVisibility!=='function'||node.checkVisibility({opacityProperty:true,visibilityProperty:true}));
 };
 const eligibleNativeRate=(state,rate)=>!!rate&&!state.sourcePending&&!state.sourceNeedsApply&&
   state.sourceContext?.source==='rate'&&
   Array.isArray(state.sourceContext.eligible_rate_ids)&&
   state.sourceContext.eligible_rate_ids.some(id=>Number(id)===rate);
 const nativeTierAvailable=(state,rate)=>eligibleNativeRate(state,rate)&&
   pricedTiers(rate).every(tier=>tierRows().some(node=>{
    const identity=nativeTierInfo(node);
    return identity?.rate===rate&&identity.tier===tier&&tierRowVisible(node);
   }));
 const nativeRateButtonsCover=(state)=>{
  const ids=(state.sourceContext?.eligible_rate_ids||[]).map(asRateId);
  if(!ids.length||ids.some(rate=>!eligibleNativeRate(state,rate)))return false;
  const buttons=[...document.querySelectorAll(
    '#tour_rates_accordion .mad4b-rate-header-select,'+
    '#tour_rates .mad4b-rate-header-select'
  )];
  return ids.every(rate=>buttons.some(node=>asRateId(node.dataset.rateId)===rate&&
    !node.disabled&&node.getAttribute('aria-disabled')!=='true'&&tierRowVisible(node)));
 };
 function renderOriginalPriceChoices(rate,choice){
  for(const row of tierRows()){
   const identity=nativeTierInfo(row);
   if(!identity){
    row.classList.remove('mad4b-native-tier-choice','is-price-tier-selected');
    row.removeAttribute('data-mad4b-rate-tier');row.removeAttribute('data-mad4b-rate-id');
    row.removeAttribute('role');row.removeAttribute('aria-pressed');
    row.removeAttribute('tabindex');continue;
   }
   const active=identity.rate===rate&&identity.tier===choice;
   row.classList.add('mad4b-native-tier-choice');
   row.classList.toggle('is-price-tier-selected',active);
   row.dataset.mad4bRateTier=identity.tier;
   row.dataset.mad4bRateId=String(identity.rate);
   row.setAttribute('role','button');row.setAttribute('tabindex','0');
   row.setAttribute('aria-pressed',String(active));
   row.setAttribute('aria-label',
     (language==='ar'?'اختر فئة سعر ':'Choose ')+
     (messages[language]?.[identity.tier]||messages.en[identity.tier])+
     (language==='ar'?' للفرد':' price per person'));
  }
 }
 const tierHintCopy={
  en:{pickDate:'Select a Fixed Arrival Date first to choose this occupancy.',checking:'Checking rate availability for this date…',unavailable:'This rate is not eligible for the selected date.'},
  ar:{pickDate:'يرجى اختيار تاريخ وصول محدد (Fixed Date) أولاً لتحديد فئة الإشغال.',checking:'جارٍ التحقق من إتاحة هذا السعر للتاريخ المختار…',unavailable:'هذا السعر غير متاح للتاريخ المختار.'},
  fr:{pickDate:'Choisissez d’abord une date d’arrivée fixe pour sélectionner cette occupation.',checking:'Vérification de la disponibilité pour cette date…',unavailable:'Ce tarif n’est pas disponible pour la date choisie.'},
  de:{pickDate:'Bitte zuerst ein festes Anreisedatum wählen, um diese Belegung auszuwählen.',checking:'Tarifverfügbarkeit für dieses Datum wird geprüft…',unavailable:'Dieser Tarif ist für das gewählte Datum nicht verfügbar.'},
  es:{pickDate:'Primero elige una fecha de llegada fija para seleccionar esta ocupación.',checking:'Comprobando la disponibilidad para esta fecha…',unavailable:'Esta tarifa no está disponible para la fecha elegida.'},
  it:{pickDate:'Seleziona prima una data di arrivo fissa per scegliere questa occupazione.',checking:'Verifica della disponibilità per questa data…',unavailable:'Questa tariffa non è disponibile per la data selezionata.'}
 };
 const tierHintText=key=>tierHintCopy[language]?.[key]??tierHintCopy.en[key];
 function clearTierHint(scopeNode){
  (scopeNode||document).querySelectorAll?.('.mad4b-tier-date-hint').forEach(el=>el.remove());
 }
 function showTierHint(row,form,key){
  clearTierHint(row.closest('.jet-listing-grid__item')||document);
  if(typeof document==='undefined'||typeof document.createElement!=='function')return;
  const hint=document.createElement('div');
  hint.className='mad4b-tier-date-hint';
  hint.setAttribute('role','status');
  hint.setAttribute('aria-live','polite');
  hint.textContent=tierHintText(key);
  hint.classList.add('mad4b-ff-occ-hint');
  row.insertAdjacentElement('afterend',hint);
  setTimeout(()=>{if(hint.isConnected)hint.remove();},6000);
  if(key==='pickDate'&&form){
   const raw=form.querySelector('[name="datetime"]');
   const grp=raw?.closest('.ff-el-group')||raw;
   if(grp&&typeof grp.scrollIntoView==='function'){
    grp.scrollIntoView({behavior:'smooth',block:'center'});
    const prevOutline=grp.style.outline,prevRadius=grp.style.borderRadius,prevOffset=grp.style.outlineOffset;
    grp.style.outline='2px solid #b58c42';
    grp.style.outlineOffset='4px';
    grp.style.borderRadius='8px';
    setTimeout(()=>{
     grp.style.outline=prevOutline;
     grp.style.outlineOffset=prevOffset;
     grp.style.borderRadius=prevRadius;
    },2500);
   }
   // Only focus the date input if it is empty; focusing an already-populated Flatpickr input re-opens the calendar popup.
   if(!iso(raw?.value)){
    const focusTarget=raw&&(raw.type!=='hidden'&&raw.offsetParent!==null)
     ?raw:(grp?.querySelector('input:not([type="hidden"]),button,[tabindex="0"]')||null);
    if(focusTarget&&typeof focusTarget.focus==='function'){
     try{focusTarget.focus({preventScroll:true});}catch(_){}
    }
   }
  }
 }
 function chooseOriginalPriceTier(node){
  const identity=nativeTierInfo(node);
  if(!identity||!tierRowVisible(node))return;
  if(!cfg.rateChoices?.some(x=>Number(x.id)===identity.rate))return;
  const candidates=[...forms].filter(x=>states.has(x)&&tierRowVisible(x));
  // A card outside a Form 6 cannot unambiguously choose between multiple forms.
  if(candidates.length!==1)return;
  const form=candidates[0],state=states.get(form);
  if(!appliedDateReadyForQuote(form)){
   showTierHint(node,form,'pickDate');
   return;
  }
  if(state.sourcePending){
   showTierHint(node,form,'checking');
   return;
  }
  if(!eligibleNativeRate(state,identity.rate)||
     effectivePricingMode(state)!=='existing_rates'){
   showTierHint(node,form,'unavailable');
   return;
  }
  clearTierHint(node.closest('.jet-listing-grid__item')||document);
  const current=asRateId(broker.getSnapshot().selectedRateId);
  if(current!==identity.rate){
   document.dispatchEvent(new CustomEvent('rate-selection-request',{
    detail:{tourId:Number(cfg.tourId),rateId:identity.rate,remove:false}
   }));
  }
  // The original broker must actually accept the requested Rate.
  if(asRateId(broker.getSnapshot().selectedRateId)!==identity.rate)return;
  // An explicit click on the existing original price card is the only source
  // of this tier choice; never silently preselect a retail price on Rate change.
  state.lastPricingRate=identity.rate;
  state.occupancy.value=identity.tier;
  renderOriginalPriceChoices(identity.rate,identity.tier);
  state.occupancy.dispatchEvent(new Event('change',{bubbles:true}));
  schedule(form);
 }
 document.addEventListener('click',e=>{
  const row=e.target.closest?.('.mad4b-native-tier-choice');
  if(!row||e.target.closest('a,button,input,textarea,select,summary'))return;
  chooseOriginalPriceTier(row);
 });
 document.addEventListener('keydown',e=>{
  if(!['Enter',' '].includes(e.key)||e.repeat)return;
  const row=e.target.closest?.('.mad4b-native-tier-choice');
  if(!row||e.target!==row)return;
  e.preventDefault();chooseOriginalPriceTier(row);
 });
 // Accommodation comes from MU Presentation source policy, not an
 // unconditional Fluent Form field or the presence of a Tour Rate.
 function hasAccommodation(rate){
  return !!(rate&&cfg.accommodationPolicy?.rates_with_stay?.[String(rate)]===true);
 }
 function syncAccommodationContext(state,snapshot,adults){
  const rate=asRateId(snapshot.selectedRateId);
  const realStay=hasAccommodation(rate);
  const available=pricedTiers(rate);
  const hasPricingChoice=!!(rate&&available.length);
  // Price tier comes from the authenticated server's Rate presentation,
  // independently from whether any accommodation stages are configured.
  renderOriginalPriceChoices(rate,state.occupancy.value);
  const originalCardOwnsTier=hasPricingChoice&&nativeTierAvailable(state,rate)&&
    [...forms].filter(x=>states.has(x)&&tierRowVisible(x)&&appliedDateReadyForQuote(x)).length===1&&
    [...forms].filter(x=>states.has(x)&&tierRowVisible(x)).length===1;
  state.occupancyLabel.hidden=!hasPricingChoice;
  if(state.occupancyLabel.hidden)
   state.occupancyLabel.style.setProperty('display','none','important');
  else state.occupancyLabel.style.removeProperty('display');
  state.occupancy.disabled=!hasPricingChoice;
  for(const option of state.occupancy.options) {
   if(!option.value)continue;
   option.disabled=!available.includes(option.value);
   option.hidden=!available.includes(option.value);
  }
  if(hasPricingChoice){
   if(state.lastPricingRate!==rate || !available.includes(state.occupancy.value)){
    const _adEl=state.form?.querySelector('[name="no_of_adults"]');
    const _chEl=state.form?.querySelector('[name="no_of_children"]');
    const _cpEl=state.form?.querySelector('[name="no_of_couples"],[name="mad4b_couples_count"]');
    const _adN=Math.max(1,parseInt(_adEl?.value||'2',10)||2);
    const _chN=Math.max(0,parseInt(_chEl?.value||'0',10)||0);
    const _cpN=Math.min(Math.floor(_adN/2),Math.max(0,parseInt(_cpEl?.value||'0',10)||0));
    const _totPax=_adN+_chN;
    const _epEl=state.form?.querySelector('[name="mad4b_extra_adult_pref"]');
    const _epVal=_epEl?.value||'shared';
    // Discover occupancy tiers backed by linked units on currently selected property cards
    const _unitTiers=new Set();
    document.querySelectorAll('.mad4b-tl-v2-card.is-selected .mad4b-tl-v13-ucard .mad4b-tl-v13-uradio').forEach(ur=>{
     const lbl=String(ur.dataset.unitLabel||'').toLowerCase();
     if(/triple|3\s*(bed|pax|adult)|ثلاث/.test(lbl))_unitTiers.add('triple');
     if(/double|twin|king|queen|2\s*(bed|pax|adult)|ثنائ|مزدو/.test(lbl))_unitTiers.add('double');
     if(/single|solo|1\s*(bed|pax|adult)|مفرد/.test(lbl))_unitTiers.add('single');
    });
    const _remPax=Math.max(0,_adN-(_cpN*2));
    const _rankedA=rankOccupancyByPolicy(available.length?available:['double','triple','single'],_unitTiers,_epVal,_remPax,readTierBasePrices());
    const prefOrder=_rankedA.map(r=>r.tier);
    let best='', bestAmt=Infinity;
    try{
     const saved=JSON.parse(sessionStorage.getItem('mad4b_tour_sel_'+(cfg.tourId||0))||'null');
     if(saved&&saved.userPickedOccupancy&&Number(saved.rateId)===Number(rate)&&available.includes(saved.occupancy)){
      state.occupancy.value=saved.occupancy;
      state.userPickedOccupancy=true;
     }
    }catch(_e){}
    if(!available.includes(state.occupancy.value)||(!state.userPickedOccupancy&&state.lastPricingRate!==rate)){
     best=prefOrder.find(t=>available.includes(t))||'';
     if(!best){
      for(const tier of available){
       const el=document.querySelector('.mad4b-native-tier-choice.tour-occupancy-'+tier+' [data-mad4b-base-amount],.mad4b-native-tier-choice[data-mad4b-tier="'+tier+'"] [data-mad4b-base-amount]');
       const amt=el?parseFloat(String(el.getAttribute('data-mad4b-base-amount')||'').replace(/[^0-9.]/g,'')):NaN;
       if(Number.isFinite(amt)&&amt>0){
        if(amt<bestAmt||(amt===bestAmt&&prefOrder.indexOf(tier)<prefOrder.indexOf(best))){bestAmt=amt;best=tier;}
       }
      }
     }
     if(!best){best=available[0]||'';}
     state.occupancy.value=best;
    }
   }
  }else{
   // Direct per-person pricing retains its previous neutral server basis.
   // A Rate without a certified available tier does not become bookable.
   state.occupancy.value=rate?'':'single';
  }
  state.roomContext=realStay;
  state.lastPricingRate=rate;
  state.panel.dataset.accommodation=realStay?'linked':'none';
  state.panel.dataset.pricingBasis=hasPricingChoice?'selectable':'unavailable';
  state.panel.dataset.tierChoiceSurface=originalCardOwnsTier?'native_rate_card':'form_fallback';
  renderOriginalPriceChoices(rate,state.occupancy.value);
 }
 function selectedStays(snapshot,rate,state){
   const row=(snapshot.rates||[]).find(x=>x.rateId===rate);
   if(!row||!hasAccommodation(rate))return [];
   const plans=cfg.accommodationPolicy?.plans_by_rate?.[String(rate)]?.stages||[];
   const allowed=new Map(plans.map(x=>[String(x.key),
      new Set((x.options||[]).map(o=>Number(o.id)))]));
   return Object.entries(row.stages||{})
     .filter(([key,id])=>/^[a-z0-9_-]{2,45}$/.test(key)&&asRateId(id)&&
       allowed.get(key)?.has(Number(id)))
     .sort(([a],[b])=>a.localeCompare(b))
     .map(([stage_key,property_id])=>{
       const obj={stage_key,property_id:Number(property_id)};
       const choice=state?.stayChoices.get(rate+'|'+stage_key+'|'+property_id);
       if(choice?.unit_id)obj.unit_id=choice.unit_id;
       if(choice?.board_id)obj.board_id=choice.board_id;
       if(choice?.rooms)obj.rooms=choice.rooms;
       if(Array.isArray(choice?.amenities)&&choice.amenities.length)
         obj.amenities=choice.amenities;
       return obj;
     });
 }
 const iso=v=>{
  const x=String(v??'').trim();
  let m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(x);
  if(!m)m=/^(\d{1,2})-([A-Za-z]{3})-(\d{2,4})$/.exec(x);
  if(!m)return null;
  if(x.includes('-')&&/^[0-9]{4}/.test(x)){
   const d=new Date(x+'T00:00:00Z');return !Number.isNaN(d.getTime())&&d.toISOString().slice(0,10)===x?x:null;
  }
  const months={jan:1,feb:2,mar:3,apr:4,may:5,jun:6,jul:7,aug:8,sep:9,oct:10,nov:11,dec:12};
  const mo=months[m[2].toLowerCase()];if(!mo)return null;
  const yy=Number(m[3]);const y=yy<100?2000+yy:yy;
  const value=[y,String(mo).padStart(2,'0'),String(m[1]).padStart(2,'0')].join('-');
  const d=new Date(value+'T00:00:00Z');
  return !Number.isNaN(d.getTime())&&d.toISOString().slice(0,10)===value?value:null;
 };
 // The pricing endpoint accepts a single departure date, never an
 // unconfirmed flexible search window. An incomplete or pending date must
 // not be passed to Quote, Last Minute or advance-routing projections.
 function appliedDateReadyForQuote(form){
  const date=window.MAD4BUnifiedDateV1;
  if(!date||date.context!=='single')return true;
  if(form.dataset.mad4bDateDraftInvalid==='1'||
     form.dataset.mad4bDatePending==='1')return false;
  const fieldIso=iso(form.querySelector('[name="datetime"]')?.value);
  const intent=date.request;
  if(intent?.status==='valid'&&intent.mode==='fixed'&&Boolean(intent.from)&&fieldIso===intent.from)return true;
  // Also accept an explicitly populated valid arrival date when the Flex radio is not selected
  // and URL intent is missing/stale after a direct Flatpickr selection or reload.
  if(fieldIso){
   const flexChecked=!!form.querySelector('input[type="radio"][value="flex"]:checked,input[type="radio"][value="flexible"]:checked');
   if(!flexChecked && (!intent || intent.mode!=='flex'))return true;
  }
  return false;
 }

 // Read the live JetEngine tour-rates query result rendered in the DOM
 // (#tour_rates_accordion or #tour_rates) so Form #6 rate options reflect the
 // actual filtered query result (Date/Package/Season/0-result) rather than a
 // static PHP list. Never treat an unhydrated lazy-load placeholder as 0 results.
 function readLiveRateQueryState(){
  if(typeof document.querySelector!=='function')
   return {present:false,hydrated:false,noData:false,ids:null};
  const region=document.querySelector(rateCardSelector);
  if(!region)return {present:false,hydrated:false,noData:false,ids:null};
  const ids=[];
  const seen=new Set();
  const addId=raw=>{
   const id=asRateId(raw);
   if(id&&!seen.has(id)){seen.add(id);ids.push(id);}
  };
  for(const node of region.querySelectorAll(
   '[data-rate-actions],.mad4b-rate-header-select[data-rate-id],'
   +'.rate-select-actions[data-rate-id],.jet-listing-grid__item[data-post-id]'
  )){
   addId(node.dataset?.rateActions||node.dataset?.rateId||node.dataset?.postId);
  }
  const explicitEmpty=Boolean(region.querySelector(
   '.jet-listing-not-found,.jet-listing-grid__no-results'
  ))||/no data was found/i.test(region.textContent||'');
  const lazyPending=Boolean(region.querySelector(
   '.jet-listing-grid--lazy-load:not(.jet-listing-grid--lazy-load-completed)'
  ));
  if(lazyPending&&!ids.length&&!explicitEmpty){
   return {present:true,hydrated:false,noData:false,ids:null};
  }
  if(!ids.length&&!explicitEmpty){
   const itemsWrap=region.querySelector('.jet-listing-grid__items');
   if(!itemsWrap)return {present:true,hydrated:false,noData:false,ids:null};
   return {present:true,hydrated:true,noData:true,ids:[]};
  }
  return {present:true,hydrated:true,noData:ids.length===0,ids};
 }
 function resolveAllowedRateIds(state,sourceMode,queryState){
  if(sourceMode!=='existing_rates')return new Set();
  const liveAllowed=queryState?.hydrated
   ?new Set((queryState.noData?[]:(queryState.ids||[])).map(String)):null;
  const serverAllowed=state?.sourceContext
   ?new Set((state.sourceContext.eligible_rate_ids||[]).map(String)):null;
  if(liveAllowed&&serverAllowed)
   return new Set([...liveAllowed].filter(id=>serverAllowed.has(id)));
  if(liveAllowed)return liveAllowed;
  if(serverAllowed)return serverAllowed;
  return null;
 }
 // Server source context is date-scoped and nonfinancial. It does not
 // replace the original price quote or authorize checkout.
 function effectivePricingMode(state){
  const source=state?.sourceContext?.source;
  if(source==='rate')return 'existing_rates';
  if(source==='direct')return 'direct_per_person';
  if(source==='unavailable')return 'unavailable';
  return cfg.pricingEntryEffectiveMode;
 }
 function syncSourceContext(form,state){
  const date=iso(form.querySelector('[name="datetime"]')?.value);
  if(!date||!cfg.sourceContextEndpoint){
   if(state.sourceDate||state.sourcePending){
    ++state.sourceRequestId;state.sourceController?.abort();
    state.sourceController=null;state.sourceDate='';
    state.sourceContext=null;state.sourcePending=false;
    state.sourceNeedsApply=false;
   }
   return;
  }
  if(!appliedDateReadyForQuote(form)){
   ++state.sourceRequestId;state.sourceController?.abort();
   state.sourceController=null;state.sourceDate='';
   state.sourceContext=null;state.sourcePending=true;
   state.sourceNeedsApply=true;
   return;
  }
  state.sourceNeedsApply=false;
  if(date===state.sourceDate)return;
  ++state.sourceRequestId;
  const id=state.sourceRequestId;
  state.sourceController?.abort();
  state.sourceDate=date;state.sourceContext=null;state.sourcePending=true;
  const controller=new AbortController();state.sourceController=controller;
  const url=new URL(withActiveContext(cfg.sourceContextEndpoint),location.href);
  url.searchParams.set('tour_id',String(cfg.tourId));
  url.searchParams.set('travel_date',date);
  fetch(url.toString(),{credentials:'same-origin',cache:'no-store',
    signal:controller.signal})
   .then(async response=>{
     if(!response.ok)throw new Error('source_context_unavailable');
     return response.json();
   })
   .then(data=>{
     if(id!==state.sourceRequestId||!form.isConnected||state.sourceDate!==date)return;
     if(data?.contract!=='mad4b.form6.source-date-context.v1'||
        Number(data.tour_id)!==Number(cfg.tourId)||
        data.travel_date!==date||
        !['direct','rate','unavailable'].includes(data.source)||
        !Array.isArray(data.eligible_rate_ids))
        throw new Error('source_context_invalid');
     state.sourcePending=false;state.sourceController=null;
     state.sourceContext=data;
     const chosen=asRateId(broker.getSnapshot().selectedRateId);
     if(chosen&&(data.source!=='rate'||
       !data.eligible_rate_ids.some(value=>Number(value)===chosen))){
       // Do not carry an ineligible Rate into Pickup or the next quote.
       document.dispatchEvent(new CustomEvent('rate-selection-request',{
        detail:{tourId:Number(cfg.tourId),rateId:chosen,remove:true}
       }));
     }
     document.dispatchEvent(new CustomEvent('shared-presentation-source-context-changed',{
       detail:{tourId:Number(cfg.tourId),travelDate:date,source:data.source,
         eligibleRateIds:data.eligible_rate_ids,
         readOnly:true,checkoutAuthorized:false}
     }));
     schedule(form);
   })
   .catch(error=>{
     if(id!==state.sourceRequestId||!form.isConnected||
        error.name==='AbortError')return;
     state.sourcePending=false;state.sourceController=null;
     // Unavailable source means no financial preview. No silent fallback.
     state.sourceContext={source:'unavailable',eligible_rate_ids:[]};
     document.dispatchEvent(new CustomEvent('shared-presentation-source-context-changed',{
      detail:{tourId:Number(cfg.tourId),travelDate:date,source:'unavailable',
       eligibleRateIds:[],readOnly:true,checkoutAuthorized:false}
     }));
     schedule(form);
   });
 }
 window.SharedPresentationSourceContextV1=Object.freeze({
  get:form=>{
   const state=states.get(form);
   if(!state)return null;
   return state.sourcePending?{pending:true,source:'unavailable'}:
     (state.sourceContext?{pending:false,source:state.sourceContext.source,
      travelDate:state.sourceDate}:null);
  }
 });

 function intentPayload(form){
  if(!appliedDateReadyForQuote(form))return null;
  const n=name=>form.querySelector('[name="'+name+'"]')?.value;
  const adults=asInt(n('no_of_adults')),children=asInt(n('no_of_children')),infants=asInt(n('no_of_infants'));
  const snap=broker.getSnapshot(),rate=asRateId(snap.selectedRateId);
  const st=states.get(form);
  if(!st||!st.occupancy.value)return null;
  if(st.sourcePending||effectivePricingMode(st)==='unavailable')return null;
  if(st.sourceContext?.source==='rate'&&
     (!rate||!st.sourceContext.eligible_rate_ids.some(id=>Number(id)===rate)))return null;
  if(st.sourceContext?.source==='direct'&&rate)return null;
  const liveQuery=readLiveRateQueryState();
  if(rate&&liveQuery.hydrated&&!liveQuery.ids.includes(rate))return null;
  if(adults===null||adults<1||adults>100||children===null||infants===null)return null;
  const travelDate=iso(n('datetime'));if(!travelDate)return null;
  const extras=[...snap.extras].map(id=>{
   const item=st.extras.get(String(id));
   const persons=item?asInt(item.value):adults;
   return {tour_id:Number(id),persons:persons===null?0:persons};
  });
  // Optional activity attendance may include children; their retail
  // age pricing stays review-only until the selected activity is eligible.
  if(extras.some(x=>!x.tour_id||x.persons<1||
      x.persons>Math.min(100,adults+children)))return null;
  return {tour_id:Number(cfg.tourId),source:rate?'rate':'direct',rate_id:rate||null,
    travel_date:travelDate,adults,children,infants,occupancy:st.occupancy.value,
    extras,stay_stages:rate?selectedStays(snap,rate,st):[]};
 }
 function selected(form){
  const payload=intentPayload(form);
  if(!payload||payload.children!==0||payload.infants!==0)return null;
  // Stay preferences are saved for human review, not accepted as money.
  // Existing quote endpoints retain their exact pricing contract.
  const {stay_stages,...priceOnly}=payload;
  return priceOnly;
 }
 function amount(value,currency){
  try{return new Intl.NumberFormat(numberLocale,{style:'currency',currency,maximumFractionDigits:2}).format(value);}
  catch(_){return String(value)+' '+currency;}
 }

 function childrenOrInfants(form){
   return Number(form.querySelector('[name="no_of_children"]')?.value||0)>0||
     Number(form.querySelector('[name="no_of_infants"]')?.value||0)>0;
 }
 function indicativeExtraUnit(id){
  const source=cfg.extraDetails?.[String(id)]?.preview_price;
  if(!source||!Number.isFinite(Number(source.amount))||
     Number(source.amount)<=0||!/^[A-Z]{3}$/.test(source.currency||''))return null;
  return t('from')+amount(Number(source.amount),source.currency)
    +(source.unit==='per_person'?' / person':'');
 }
 function resetExtraPrices(state){
  for(const row of state.extraWrap.querySelectorAll('.shared-extra-item')){
   const text=row.querySelector('.shared-extra-unit-price');
   if(!text)continue;
   const possible=indicativeExtraUnit(row.dataset.extraTourId);
   text.textContent=possible||t('priceOnRequest');
   text.dataset.priceStatus=possible?'indicative':'unverified';
  }
 }
 function selectedTransportOptions(snapshot){
  // Preferences are tour-scoped. A selected Rate only resolves their
  // policies; Direct/Seed/Inquiry tours must not manufacture one.
  const groups=snapshot.transportIntent||{};
  const selected=Object.entries(groups).flatMap(([group,ids])=>
    (Array.isArray(ids)?ids:[]).map(id=>({id:String(id),group})));
  const native=window.BookingComponentSelection?.getSelections?.()||[];
  return selected.filter(x=>/^transport-(vehicles|train|air)$/.test(x.group)
      &&cfg.transportDetails?.[x.id])
    .slice(0,60).map(x=>{
     const detail=cfg.transportDetails[x.id];
     const chosen=native.find(n=>n.componentType==='transport'&&
       String(n.optionId)===x.id&&n.groupKey===x.group);
     return {id:Number(x.id),group:x.group,mode:detail.mode,
       name:detail.name,policy:chosen?.included?'included':
         ['included','additional','inquiry'].includes(chosen?.policy)?chosen.policy:'inquiry'};
    });
 }
 function transportAllocationInfo(group,state){
  const paxInput=name=>Math.max(0,parseInt(state?.form?.querySelector(`[name="${name}"]`)?.value||'0',10)||0);
  const adults=paxInput('numeric_field_1')||paxInput('adults')||2;
  const children=paxInput('numeric_field_2')||paxInput('children')||0;
  const travelers=Math.max(1,adults+children);
  const isPerTraveler=(group==='transport-train'||group==='transport-air');
  return {
   allocation:isPerTraveler?'per_traveler':'per_group_or_capacity',
   travelers_count:travelers,
   label:isPerTraveler?(`× ${travelers} pax`):(`group (${travelers} pax)`)
  };
 }
 function renderTransports(state,snapshot){
  const seenIds=new Set();
  const rawOptions=selectedTransportOptions(snapshot);
  const options=[];
  for(const o of rawOptions){
   const key=`${o.id}:${o.group}`;
   if(seenIds.has(key))continue;
   seenIds.add(key);
   const isPkg=(o.policy==='included');
   const scope=isPkg?'package_bound':'optional_free';
   options.push({...o,scope,...transportAllocationInfo(o.group,state)});
  }
  state.transportPicker.hidden=options.length===0;
  const fingerprint=JSON.stringify(options);
  if(state.transportFingerprint!==fingerprint){
   state.transportWrap.replaceChildren();
   for(const option of options){
    const row=document.createElement('div');
    row.className='shared-transport-option';
    row.dataset.selected='true';row.dataset.pricingPolicy=option.policy;
    row.dataset.allocation=option.allocation;
    row.dataset.transportScope=option.scope;
    const name=document.createElement('span');name.className='shared-transport-name';
    name.textContent=option.name;
    const badge=document.createElement('span');badge.className='shared-transport-status';
    const added=document.createElement('span');added.className='shared-transport-added';
    added.textContent='✓ '+(option.policy==='included'?t('included'):transportText('added'));
    const policy=document.createElement('small');policy.className='shared-transport-policy';
    const scopeTxt=(option.scope==='package_bound')?t('inPackage'):'Optional Add-on · Independent of Package';
    const baseTxt=option.policy==='included'?scopeTxt:
      (option.policy==='additional'?`${scopeTxt} · ${transportText('additional')}`:`${scopeTxt} · ${transportText('toConfirm')}`);
    policy.textContent=`${baseTxt} · ${option.label}`;
    badge.append(added,policy);
    row.append(name,badge);state.transportWrap.append(row);
   }
   state.transportFingerprint=fingerprint;
  }
  state.transportIntent.value=JSON.stringify({
   tour_id:Number(cfg.tourId),
   rate_id:asRateId(snapshot.selectedRateId)||0,
   options:options.map(o=>({
    transport_id:o.id,
    group:o.group,
    scope:o.scope,
    allocation:o.allocation,
    travelers_count:o.travelers_count
   }))
  });
 }
 function showPrice(state,data,partial){
   state.output.replaceChildren();
   const label=document.createElement('span');
   label.className='shared-price-amount';
   label.setAttribute('dir','auto');
   const wooTax=data.tax?.applied===true ? data.tax : null;
   const baseShown=Number(wooTax?wooTax.total_with_tax:(data.display_amount??data.total));
   state.output.dataset.baseTotal=Number.isFinite(baseShown)?String(baseShown):'';
   state.output.dataset.currency=String(data.currency||'USD');
   if(state.hotelDeltaCurrency&&state.hotelDeltaCurrency!==state.output.dataset.currency)state.hotelDeltas={};
   const sumHotelDelta=Object.values(state.hotelDeltas||{}).reduce((acc,v)=>acc+(Number.isFinite(Number(v))?Number(v):0),0);
   label.textContent=amount(Number.isFinite(baseShown)?baseShown+sumHotelDelta:(wooTax?wooTax.total_with_tax:(data.display_amount??data.total)),data.currency);
   state.output.append(label);
   if(wooTax){
     const rows=document.createElement('div');
     rows.className='shared-woo-tax-breakdown';
     const terms={
       en:['Subtotal before tax','Estimated total including tax'],
       ar:['السعر قبل الضريبة','الإجمالي التقديري شامل الضريبة'],
       es:['Subtotal antes de impuestos','Total estimado con impuestos'],
       fr:['Sous-total hors taxes','Total estimé TTC'],
       de:['Zwischensumme ohne Steuer','Geschätzter Gesamtbetrag inkl. Steuer'],
       it:['Subtotale imposte escluse','Totale stimato tasse incluse']
     };
     const labels=terms[language]||terms.en;
     const itemTerms={
       en:['Base tour','Optional extras'],
       ar:['الرحلة الأساسية','الإضافات الاختيارية'],
       es:['Tour base','Extras opcionales'],
       fr:['Circuit de base','Options supplémentaires'],
       de:['Basistour','Optionale Extras'],
       it:['Tour base','Extra opzionali']
     };
     const itemLabels=itemTerms[language]||itemTerms.en;
     const linesArr=Array.isArray(data.lines)?data.lines:[];
     const baseLineAmt=linesArr.filter(l=>l&&l.kind==='base'&&Number.isFinite(Number(l.amount))).reduce((s,l)=>s+Number(l.amount),0);
     const extrasLineAmt=linesArr.filter(l=>l&&l.kind==='extra'&&Number.isFinite(Number(l.amount))).reduce((s,l)=>s+Number(l.amount),0);
     const baseSub=Number(wooTax.subtotal||0);
     const baseTax=Number(wooTax.tax_total||0);
     const taxRate=baseSub>0?baseTax/baseSub:0;
     state.output.dataset.baseSubtotal=String(baseSub);
     state.output.dataset.baseTax=String(baseTax);
     state.output.dataset.taxRate=String(taxRate);
     const hotelTerms={en:'Accommodation adjustment',ar:'فرق سعر الإقامة',es:'Ajuste de alojamiento',fr:'Ajustement hébergement',de:'Preisanpassung der Unterkunft',it:'Adeguamento alloggio'};
     const values=[];
     if(baseLineAmt>0){
       values.push(['base',itemLabels[0],baseLineAmt]);
     }else if(baseSub>0){
       values.push(['base',itemLabels[0],baseSub]);
     }
     if(extrasLineAmt>0){
       values.push(['extras',itemLabels[1],extrasLineAmt]);
     }
     values.push(['hotel_delta',hotelTerms[language]||hotelTerms.en,sumHotelDelta]);
     const adjSub=baseSub+sumHotelDelta;
     const adjTax=Number((adjSub*taxRate).toFixed(2));
     const adjTot=Number((adjSub+adjTax).toFixed(2));
     if(baseSub>0)label.textContent=amount(adjTot,data.currency);
     values.push(
       ['subtotal',labels[0],adjSub],
       ['tax',String(wooTax.label||'Tax'),adjTax],
       ['total',labels[1],adjTot]
     );
     for(const [role,title,value] of values){
       const line=document.createElement('div');
       line.className='shared-woo-tax-line';
       line.dataset.mad4bTaxRole=role;
       if(role==='hotel_delta'&&Number(value)===0)line.hidden=true;
       const name=document.createElement('span');
       const figure=document.createElement('strong');
       name.textContent=title;
       figure.textContent=(role==='hotel_delta'&&Number(value)>0?'+':'')+amount(value,data.currency);
       line.append(name,figure);rows.append(line);
     }
     state.output.append(rows);
   }
   if(data.tax_state==='requires_review'){
     const warning=document.createElement('small');
     warning.className='shared-price-tax-pending';
     warning.textContent=language==='ar'
       ?'الضريبة تحتاج تحديدًا من إعدادات WooCommerce قبل اعتماد الدفع'
       :'Tax determination is pending WooCommerce settings before payment approval';
     state.output.append(warning);
   }
   const note=document.createElement('small');
   note.className='shared-price-scope';
   note.textContent=partial&&!state.roomContext
     ?(data.extras_pending_count>0?t('extraToConfirm'):t('tourEstimate'))
     :partial?
     (data.stay_additional_included?scope('pricedStays'):
       data.stay_pending_count>0?scope('stayPending'):
       data.extras_included?scope('extraStays'):
       data.extras_pending_count>0?t('extraToConfirm'):
       scope('estimateStays')):
     t('estimateAvailability');
   state.output.append(note);
   for(const row of state.extraWrap.querySelectorAll('.shared-extra-item')){
    const id=row.dataset.extraTourId;
    const target=row.querySelector('.shared-extra-unit-price');
    const source=data.extra_prices?.[id];
    if(!target)continue;
    if(source&&Number.isFinite(Number(source.amount))&&
       /^[A-Z]{3}$/.test(source.currency||'')){
     target.textContent=amount(source.amount,source.currency);
     if(source.unit==='per_person')target.textContent+=' / person';
     target.dataset.priceStatus='verified';
    }else{
     const value=indicativeExtraUnit(id);
     target.textContent=value||t('priceOnRequest');
     target.dataset.priceStatus=value?'indicative':'unverified';
    }
   }
 }
 async function indicativePreview(state,payload,sequence,signal){
   if(!cfg.indicativeEndpoint)return false;
   try{
     const url=new URL(withActiveContext(cfg.indicativeEndpoint),location.href);
     for(const key of ['tour_id','source','rate_id','travel_date',
       'adults','children','infants','occupancy'])
       url.searchParams.set(key,String(payload[key]??''));
     url.searchParams.set('extras',JSON.stringify(payload.extras||[]));
     url.searchParams.set('stay_stages',JSON.stringify(payload.stay_stages||[]));
     const reply=await fetch(url.toString(),{
       method:'GET',credentials:'same-origin',signal});
     const estimate=await reply.json();
     if(sequence!==state.seq)return true;
     if(reply.ok&&estimate.status==='indicative_preview_only'&&
       Number.isFinite(Number(estimate.total))&&/^[A-Z]{3}$/.test(estimate.currency||'')){
       showPrice(state,estimate,true);
       state.lastSettledPriceSignature=state.activePriceSignature;
       return true;
     }
   }catch(error){if(error.name==='AbortError')return true;}
   return false;
 }

 function applyHotelDeltaTotal(state){
   const baseRaw=state?.output?.dataset?.baseTotal;
   const cur=state?.output?.dataset?.currency||stayCurrency();
   if(cur!==stayCurrency())return;
   if(!baseRaw)return;
   const baseVal=Number(baseRaw);
   if(!Number.isFinite(baseVal))return;
   const delta=Object.values(state.hotelDeltas||{}).reduce((acc,v)=>acc+(Number.isFinite(Number(v))?Number(v):0),0);
   const el=state.output.querySelector('.shared-price-amount');
   if(el)el.textContent=amount(baseVal+delta,cur);
   const note=state.output.querySelector('.shared-price-scope');
   if(note){
     if(delta!==0){
       note.textContent=language==='ar'
         ?'يشمل فرق سعر الإقامة التقديري ('+(delta>0?'+':'')+amount(delta,cur)+') · يخضع للتأكيد'
         :'Includes estimated accommodation adjustment ('+(delta>0?'+':'')+amount(delta,cur)+') · subject to confirmation';
     }else if(state.output.dataset.origScope){
       note.textContent=state.output.dataset.origScope;
     }
   }
   // Zone 4: Exact Wayfa-parity tax breakdown reconciliation (.shared-woo-tax-line)
   const taxWrap=state.output.querySelector('.shared-woo-tax-breakdown');
   if(taxWrap){
     const bSub=Number(state.output.dataset.baseSubtotal||0);
     const tRate=Number(state.output.dataset.taxRate||0);
     const adjSub=Number((bSub+delta).toFixed(2));
     const adjTax=Number((adjSub*tRate).toFixed(2));
     const adjTot=Number((adjSub+adjTax).toFixed(2));
     if(el && bSub>0)el.textContent=amount(adjTot,cur);
     const setRole=(role,val,hideIfZero)=>{
       const ln=taxWrap.querySelector('[data-mad4b-tax-role="'+role+'"]');
       if(!ln)return;
       if(hideIfZero)ln.hidden=(Number(val)===0);
       const fg=ln.querySelector('strong');
       if(fg)fg.textContent=(role==='hotel_delta'&&Number(val)>0?'+':'')+amount(val,cur);
     };
     setRole('hotel_delta',delta,true);
     if(bSub>0){
       setRole('subtotal',adjSub,false);
       setRole('tax',adjTax,false);
       setRole('total',adjTot,false);
     }
   }
   // Zone 1: Responsive broadcast to occupancy boxes, Elementor tags, and Shortcodes (currency-aware)
   const adjustedTotal=Number((baseVal+delta).toFixed(2));
   const targets=document.querySelectorAll('[data-mad4b-hotel-delta-target],[data-mad4b-base-price],[data-pricing-role="tour_rate_price"],.mad4b-native-tier-choice .pricing-field-amount,.mad4b-native-tier-choice .price-amount');
   const fxCache=state.fxByCur||{};
   for(const target of targets){
     if(state.output.contains(target))continue;
     if(!target.dataset.mad4bBaseAmount){
       const rawTxt=String(target.dataset.mad4bBasePrice||target.textContent||'').replace(/[^0-9.-]/g,'');
       const parsed=Number(rawTxt);
       if(!Number.isFinite(parsed)||parsed<=0)continue;
       target.dataset.mad4bBaseAmount=String(parsed);
     }
     if(!target.dataset.mad4bBaseText)target.dataset.mad4bBaseText=target.textContent||'';
     const tBase=Number(target.dataset.mad4bBaseAmount);
     if(!Number.isFinite(tBase))continue;
     const tCur=String(target.dataset.mad4bCurrency||((/EGP|ج\.م/i.test(target.dataset.mad4bBaseText))?'EGP':cur)).toUpperCase();
     const toFx=tCur==='USD'?1:Number(fxCache[tCur]);
     const fromFx=cur==='USD'?1:Number(fxCache[cur]);
     const fx=tCur===cur?1:(toFx>0&&fromFx>0?toFx/fromFx:0);
     const tDelta=delta*fx;
     if(delta!==0 && fx>0){
       const nextAmt=tCur==='EGP'?Math.round(tBase+tDelta):Number((tBase+tDelta).toFixed(2));
       target.textContent=amount(nextAmt,tCur);
       target.dataset.mad4bDeltaApplied=String(Number(tDelta.toFixed(2)));
     }else if(delta===0 && target.dataset.mad4bBaseText!==undefined){
       target.textContent=target.dataset.mad4bBaseText;
       target.dataset.mad4bDeltaApplied='0';
     }
   }
   document.dispatchEvent(new CustomEvent('mad4b:hotel-delta-update',{
     detail:{tourId:Number(cfg.tourId||0),delta,currency:cur,baseTotal:baseVal,adjustedTotal}
   }));
 }
 async function refreshStageHotelDelta(state,stage,values,nextId,hint,labelPolicy,stayHints,adults){
   state.hotelDeltas=state.hotelDeltas||{};
   state.hotelDeltaCtrl=state.hotelDeltaCtrl||{};
   const key=String(stage.key||'simple');
   if(state.hotelDeltaCtrl[key]){try{state.hotelDeltaCtrl[key].abort();}catch(_){}}
   const baseId=asRateId(values?.[0]?.id);
   const baseHint=(stayHints[language]||stayHints.en)[labelPolicy];
   if(!nextId||!baseId||nextId===baseId){
     state.hotelDeltas[key]=0;
     if(hint)hint.textContent=baseHint;
     applyHotelDeltaTotal(state);
     return;
   }
   const ctrl=new AbortController();
   state.hotelDeltaCtrl[key]=ctrl;
   const cur=stayCurrency();
   const nights=Math.max(1,Number(stage.nights||1));
   const note=state.output?.querySelector?.('.shared-price-scope');
   if(note&&!state.output.dataset.origScope)state.output.dataset.origScope=note.textContent||'';
   try{
     const res=await fetch('/wp-json/mad4b-pricing/v1/multi-stage-rate-cost/hotel-delta',{
       method:'POST',headers:{'Content-Type':'application/json'},signal:ctrl.signal,
       body:JSON.stringify({tour_id:Number(cfg.tourId||0),base_property_id:baseId,selected_property_id:nextId,nights,adults:Math.max(1,Number(adults||2)),currency:cur})
     });
     if(!res.ok)throw new Error('http');
     const d=await res.json();
     if(ctrl.signal.aborted||state.hotelDeltaCtrl[key]!==ctrl||cur!==stayCurrency()||(d?.currency&&d.currency!==cur))return;
     if(d&&d.status==='estimate_preview_only'&&Number.isFinite(Number(d.delta_selling))){
       const dv=Number(d.delta_selling);
       if(state.hotelDeltaCurrency!==cur){state.hotelDeltas={};state.hotelDeltaCurrency=cur;}
       state.hotelDeltas[key]=dv;
       if(hint){
         const sign=dv>0?'+':'';
         hint.textContent=dv===0
           ?(language==='ar'?'ضمن السعر الحالي · يخضع لتأكيد التوفر':'Included in selected rate · subject to availability')
           :(language==='ar'
             ?sign+amount(dv,d.currency||cur)+' تقديري مقابل مكان الإقامة الأساسي · يخضع للتأكيد'
             :sign+amount(dv,d.currency||cur)+' est. vs included accommodation · subject to confirmation');
       }
       applyHotelDeltaTotal(state);
       return;
     }
   }catch(e){if(e&&e.name==='AbortError')return;}
   state.hotelDeltas[key]=0;
   if(hint)hint.textContent=baseHint;
   applyHotelDeltaTotal(state);
 }

 function syncStayOptions(form,state,snap,adults){
  const rate=asRateId(snap.selectedRateId);
  // This is a view of the SAME Presentation Selection broker used by the
  // original Elementor Rate widgets. Never create a parallel stay store.
  const plan=rate?cfg.accommodationPolicy?.plans_by_rate?.[String(rate)]:null;
  const planStages=Array.isArray(plan?.stages)?plan.stages:[];
  const selectedRow=(snap.rates||[]).find(x=>x.rateId===rate);
  const selectedMap=selectedRow?.stages||{};
  const existing=state.stayChoiceWrap;
  // Set DOM visibility synchronously even when a combined stylesheet is stale.
  const setVisible=(node,show)=>{
    node.hidden=!show;
    if(show)node.style.removeProperty('display');
    else node.style.setProperty('display','none','important');
  };
  const updatePickerVisibility=()=>{
    setVisible(state.stayPicker,[...state.stayChoiceWrap.children,...state.stayWrap.children]
      .some(node=>!node.hidden));
  };
  const detectPackageTierSlug=rateId=>{
    const pick=(val)=>{
      const s=String(val||'').toLowerCase();
      if(/\bdiamond\b|diamond-package|ماسي|دايموند|diamant|diamante/.test(s))return 'diamond';
      if(/\bplatinum\b|platinum-package|بلاتين|platine|platino/.test(s))return 'platinum';
      if(/\bgold\b|gold-package|ذهبي|جولد|\bor\b/.test(s))return 'gold';
      if(/\bsilver\b|silver-package|فضي|سيلفر|argent|argento|silber|plata/.test(s))return 'silver';
      return '';
    };
    const choices=Array.isArray(cfg?.rateChoices)?cfg.rateChoices:[];
    const match=choices.find(x=>Number(x?.id)===Number(rateId));
    if(match){
      const hit=pick(match.package_level||match.tier||match.tier_slug||match.slug||match.label||'');
      if(hit)return hit;
    }
    const card=document.querySelector('[data-post-id="'+rateId+'"]');
    if(card){
      const badge=card.querySelector('[class*="package"],[class*="tier"],[class*="level"],[data-package-level]');
      const hit=pick((badge?.dataset?.packageLevel||'')+' '+(badge?.textContent||'')+' '+card.className);
      if(hit)return hit;
    }
    return '';
  };
  const activePackageTier=detectPackageTierSlug(rate);
  const wanted=new Set();
  for(const stage of planStages){
    if(!/^[a-z0-9_-]{2,45}$/.test(String(stage.key||'')))continue;
    const values=(stage.options||[]).filter(o=>asRateId(o.id)&&typeof o.name==='string');
    if(!values.length)continue;
    const token=String(rate)+'|'+stage.key;
    wanted.add(token);
    let row=existing.querySelector('[data-stay-source-stage="'+token+'"]');
    if(!row){
      row=document.createElement('label');
      row.className='shared-stay-source-selection';
      row.dataset.staySourceStage=token;
      const title=document.createElement('span');
      const list=document.querySelector('[data-post-id="'+rate+'"] .booking-choice-list[data-stay-copy]');
      const copy=list?JSON.parse(list.dataset.stayCopy):null;
      const kinds=new Set(values.map(v=>copy?.kinds?.[v.id]||'stay'));
      const kind=kinds.size===1?[...kinds][0]:'stay';
      const headings={en:'Preferred accommodation',ar:'مكان الإقامة المفضل',es:'Alojamiento preferido',fr:'Hébergement préféré',de:'Bevorzugte Unterkunft',it:'Alloggio preferito'};
      title.textContent=stage.key==='simple'?(copy?.words?.[kind]?.summary||headings[language]||headings.en):String(stage.label||stage.key);
      title.className='shared-stay-source-title';
      const select=document.createElement('select');
      select.className='shared-stay-source-hotel';
      select.setAttribute('aria-label',title.textContent);
      const prompt=document.createElement('option');
      const defaultOptions={
        en:'Let our team choose',ar:'اترك الاختيار لفريق الحجز',
        es:'Dejar la elección a nuestro equipo',
        fr:'Laisser notre équipe choisir',
        de:'Unser Team entscheidet',it:'Lascia scegliere al nostro team'
      };
      prompt.value='';prompt.textContent=defaultOptions[language]||defaultOptions.en;
      select.append(prompt);
      for(const value of values){
        const opt=document.createElement('option');
        opt.value=String(value.id);opt.textContent=value.name;
        select.append(opt);
      }
      const hint=document.createElement('small');
      hint.className='shared-stay-source-policy';
      const stayHints={
        en:{included:'Included by Rate · accommodation subject to confirmation',
          additional:'Additional stay · approved quote required',
          inquiry:'Accommodation preference for review · no extra charge confirmed'},
        ar:{included:'ضمن سعر الـRate · الإقامة تحتاج تأكيدًا',
          additional:'إقامة إضافية · التكلفة تحتاج اعتمادًا',
          inquiry:'تفضيل إقامة للمراجعة · لا توجد رسوم إضافية معتمدة'},
        es:{included:'Incluido en la tarifa · alojamiento por confirmar',
          additional:'Alojamiento adicional · precio por aprobar',
          inquiry:'Preferencia de alojamiento · precio por confirmar'},
        fr:{included:'Inclus dans le tarif · hébergement à confirmer',
          additional:'Hébergement supplémentaire · prix à valider',
          inquiry:'Préférence d’hébergement · prix à confirmer'},
        de:{included:'Im Tarif enthalten · Unterkunft zu bestätigen',
          additional:'Zusatzunterkunft · Preisfreigabe erforderlich',
          inquiry:'Unterkunftswunsch · Preis noch offen'},
        it:{included:'Incluso nella tariffa · alloggio da confermare',
          additional:'Soggiorno aggiuntivo · prezzo da approvare',
          inquiry:'Preferenza alloggio · prezzo da confermare'}
      };
      const labelPolicy=['included','additional'].includes(stage.price_policy)?
        stage.price_policy:'inquiry';
      hint.textContent=(stayHints[language]||stayHints.en)[labelPolicy];
      select.addEventListener('change',()=>{
        const snapshot=broker.getSnapshot();
        if(Number(snapshot.selectedRateId)!==rate)return;
        const selected=(snapshot.rates||[]).find(x=>x.rateId===rate);
        const previous=asRateId(selected?.stages?.[stage.key]);
        const next=asRateId(select.value);
        if(previous===next)return;
        if(previous)document.dispatchEvent(new CustomEvent('booking-option-selection-change',{
          detail:{tourId:Number(cfg.tourId),contextId:rate,stageKey:stage.key,
            optionId:previous,selected:false}}));
        if(next)document.dispatchEvent(new CustomEvent('booking-option-selection-change',{
          detail:{tourId:Number(cfg.tourId),contextId:rate,stageKey:stage.key,
            optionId:next,selected:true}}));
        refreshStageHotelDelta(state,stage,values,next,hint,labelPolicy,stayHints,adults);
      });
      row.append(title,select,hint);
      existing.append(row);
    }
    if(activePackageTier){row.dataset.packageTier=activePackageTier;}else{delete row.dataset.packageTier;}
    const control=row.querySelector('select');
    const current=String(selectedMap[stage.key]||'');
    if(current&&!values.some(o=>String(o.id)===current)){
      document.dispatchEvent(new CustomEvent('booking-option-selection-change',{
        detail:{tourId:Number(cfg.tourId),contextId:rate,stageKey:stage.key,
          optionId:Number(current),selected:false}
      }));
    }
    if(control && current && ![...control.options].some(o=>o.value===current)){
      const cardEl=document.querySelector('[data-post-id="'+current+'"]');
      const cardTitle=cardEl?(cardEl.querySelector('.elementor-heading-title,h2,h3,h4')?.textContent||'').trim():'';
      if(cardTitle){const dynOpt=document.createElement('option');dynOpt.value=current;dynOpt.textContent=cardTitle;control.append(dynOpt);}
    }
    if(control && control.value!==current)control.value=current;
    // Also trigger live hotel-delta when JetEngine Listing (booking-option-selection-change) updates selection programmatically
    state.lastHotelDeltaProp=state.lastHotelDeltaProp||{};
    const nextPropId=asRateId(current);
    const deltaKey=String(rate)+':'+String(stage.key)+':'+String(adults||2);
    if(state.lastHotelDeltaProp[deltaKey]!==nextPropId){
      state.lastHotelDeltaProp[deltaKey]=nextPropId;
      const stageHint=row.querySelector('.shared-stay-source-policy');
      const lp=['included','additional'].includes(stage.price_policy)?stage.price_policy:'inquiry';
      const sh={
        en:{included:'Included by Rate · accommodation subject to confirmation',additional:'Additional stay · approved quote required',inquiry:'Accommodation preference for review · no extra charge confirmed'},
        ar:{included:'ضمن سعر الـRate · الإقامة تحتاج تأكيدًا',additional:'إقامة إضافية · التكلفة تحتاج اعتمادًا',inquiry:'تفضيل إقامة للمراجعة · لا توجد رسوم إضافية معتمدة'}
      };
      refreshStageHotelDelta(state,stage,values,nextPropId,stageHint,lp,sh,adults);
    }
    // Zone 2: Enrich Hotel alternatives radio cards as unified, theme-proof interactive accordions
  const enrichHotelAccordions=async(stateObj,rateId,adultsNum)=>{
    if(!rateId)return;
    stateObj.hotelAccLoaded=stateObj.hotelAccLoaded||{};
    const dispCur=stayCurrency();
    adultsNum=stayAdults();
    const cacheKey=stayKey(rateId,adultsNum,dispCur);
    if(stateObj.hotelAccLoaded[cacheKey])return;
    stateObj.hotelAccLoaded[cacheKey]=true;
    try{
      /* Accordion CSS moved natively to JetEngine Listing #46402 custom_css */
      const data=await stayData(rateId,adultsNum,dispCur);
      if(stayCurrency()!==dispCur||stayAdults()!==adultsNum){delete stateObj.hotelAccLoaded[cacheKey];return;}
      if(!data||!Array.isArray(data.items)||!data.items.length){delete stateObj.hotelAccLoaded[cacheKey];return;}
      stateObj.fxByCur=stateObj.fxByCur||{};
      if(Number(data.fx_usd_to_target)>0)stateObj.fxByCur[dispCur]=Number(data.fx_usd_to_target);
      const rateGrid=document.querySelector('.jet-listing-grid__items.jet-listing-grid--46402[data-queried-id="'+rateId+'|WP_Post"]');
      const tplStagesHost=document.querySelector('#mad4b-tour-section-59e3135 [class*="elementor-"] .e-con-inner')||document.querySelector('[data-elementor-type="loop-item"] .e-con-inner, .mad4b-accom-stages-host .e-con-inner');
      if(tplStagesHost&&Array.isArray(data.stages)&&data.stages.length){
       let sbox=tplStagesHost.querySelector('.mad4b-accom-stages-box');
       if(!sbox){
        sbox=document.createElement('div');
        sbox.className='mad4b-accom-stages-box';
        sbox.classList.add('mad4b-ff-stay-summary');
        tplStagesHost.appendChild(sbox);
       }
       sbox.dataset.rateId=String(rateId);
       const kindLbl={hotel:'Hotel',cruise:'Nile Cruise',sleeper_train:'Sleeper Train'};
       const rowsHtml=data.stages.map((st,idx)=>{
        const k=kindLbl[st.lodging_kind]||st.lodging_kind;
        const props=(st.properties||[]).map(p=>{
         const tag=p.category==='cruise'?' (Cabins · Price on request)':'';
         return '<strong>'+String(p.name||'')+'</strong>'+tag;
        }).join(', ')||'<em>Provider pending confirmation</em>';
        const badge=st.board?' · '+st.board:'';
        return '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 0;'+(idx?'border-top:1px solid #e6edf3;':'')+'font-size:12px">'+
          '<span style="color:#0f2e4a;font-weight:700">Stage '+(idx+1)+': '+String(st.destination||k)+' ('+st.nights+'N'+badge+')</span>'+
          '<span style="color:#334e68;text-align:right">'+props+'</span></div>';
       }).join('');
       sbox.innerHTML='<div style="font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#587188;margin-bottom:4px">Accommodation Stages</div>'+rowsHtml;
      }
      const byName=new Map(data.items.map(it=>[String(it.name||'').trim().toLowerCase(),it]));
      const byId=new Map(data.items.map(it=>[String(it.property_id),it]));
      const cards=rateGrid?[...rateGrid.querySelectorAll('.jet-listing-grid__item')]:[...document.querySelectorAll('#single_tour_rate_related_properties_tier .jet-listing-grid__item')];
      const syncSelected=()=>cards.forEach(c=>{
        const r=c.querySelector('input[type="radio"]');
        c.classList.toggle('is-selected',Boolean(r&&r.checked));
      });
      for(const card of cards){
        const prevBar=card.querySelector('.mad4b-hotel-acc-bar');const prevPanel=card.querySelector('.mad4b-hotel-acc-panel');if(prevBar){if(prevBar.dataset.mad4bAccKey===cacheKey)continue;prevBar.remove();if(prevPanel)prevPanel.remove();}
        const inp=card.querySelector('input[type="radio"]');
        const labelTxt=(card.textContent||'').replace(/\s+/g,' ').trim().toLowerCase();
        const postId=card.dataset?card.dataset.postId:'';
        let item=(postId&&byId.get(String(postId)))||(inp&&byId.get(String(inp.value)))||byName.get(labelTxt);
        if(!item){
          for(const [nm,it] of byName.entries()){if(nm&&labelTxt.includes(nm)){item=it;break;}}
        }
        if(!item)continue;
        if(card.closest('.mad4b-property-units-disclosure,.jet-listing-grid--70099,.mad4b-rate-unit-original-style'))continue;
        if(card.querySelector(':scope > .mad4b-hotel-acc-bar')||card.querySelector('.mad4b-hotel-acc-bar'))continue;
        card.classList.add('mad4b-hotel-acc-card');
        if(inp&&!inp.dataset.mad4bAccBound){
          inp.dataset.mad4bAccBound='1';
          inp.addEventListener('change',syncSelected);
        }
        const bar=document.createElement('div');bar.className='mad4b-hotel-acc-bar';
        const meta=document.createElement('div');meta.className='mad4b-hotel-acc-meta';
        const badge=document.createElement('span');
        const dv=item.delta_selling;
        const hasDelta=(dv!==null&&dv!==''&&dv!==undefined&&Number.isFinite(Number(dv)));
        const _n=item.delta_nights||1,_a=item.delta_adults||adultsNum||2;
        const _basis=language==='ar'?'تقديري للمجموعة':'est. / group';
        if(hasDelta&&Number(dv)===0){
          badge.className='mad4b-hotel-delta-badge';
          badge.textContent=language==='ar'?(item.is_lowest?'الأقل تقديريًا':'الأساسي (تقديري)'):(item.is_lowest?'Lowest est.':'Base est.');
          badge.title=(language==='ar'?'فرق السعر مقارنة بأقل تقدير مزدوج · ':'Estimate diff vs lowest double · ')+_n+(language==='ar'?' ليالٍ · ':' nights · ')+_a+(language==='ar'?' بالغين · يخضع للتأكيد':' adults · subject to confirmation');
        }else if(hasDelta){
          const num=Number(dv);
          badge.className='mad4b-hotel-delta-badge '+(num>0?'is-plus':'is-minus');
          badge.textContent=(num>0?'+':'')+amount(num,item.currency||dispCur)+' · '+_basis;
          badge.title=(language==='ar'?'فرق السعر التقديري مقارنة بأقل خيار · ':'Estimated diff vs lowest option · ')+_n+(language==='ar'?' ليالٍ · ':' nights · ')+_a+(language==='ar'?' بالغين · يخضع للتأكيد':' adults · subject to confirmation');
        }else{
          badge.className='mad4b-hotel-delta-badge is-missing';
          badge.textContent=language==='ar'?'السعر عند الطلب':'Price on request';
        }
        meta.append(badge);
        if(item.stars){
          const star=document.createElement('span');star.className='mad4b-hotel-star-tag';
          star.textContent=String(item.stars);
          meta.append(star);
        }
        bar.append(meta);
        const hasDetails=(Array.isArray(item.units)&&item.units.length>0)||(Array.isArray(item.meals)&&item.meals.length>0);
        let panel=null;
        if(hasDetails){
          const toggle=document.createElement('button');
          toggle.type='button';toggle.className='mad4b-hotel-acc-toggle';
          toggle.setAttribute('aria-expanded','false');
          const gLabel=language==='ar'?item.unit_group_label_ar:item.unit_group_label;
          const lblTxt=gLabel+(item.meals?.length?(language==='ar'?' والوجبات':' & Meals'):'');
          const chev=document.createElement('span');chev.className='mad4b-hotel-acc-chevron';chev.textContent='▸';
          const lbl=document.createElement('span');lbl.textContent=lblTxt;
          toggle.append(chev,lbl);
          panel=document.createElement('div');
          panel.className='mad4b-hotel-acc-panel';panel.hidden=true;
          if(item.units?.length){
            const t=document.createElement('div');t.className='mad4b-hotel-acc-section-title';
            t.textContent=gLabel;panel.append(t);
            const grid=document.createElement('div');grid.className='mad4b-hotel-acc-grid';
            for(const u of item.units){
              const uc=document.createElement('div');uc.className='mad4b-hotel-acc-unit';
              const un=document.createElement('span');un.className='mad4b-hotel-acc-unit-name';un.textContent=u.label;
              const up=document.createElement('span');up.className='mad4b-hotel-acc-unit-price';up.textContent=amount(u.amount,u.currency||dispCur);
              uc.append(un,up);grid.append(uc);
            }
            panel.append(grid);
          }
          if(item.meals?.length){
            const mrow=document.createElement('div');mrow.className='mad4b-hotel-acc-meals';
            for(const m of item.meals){
              const mp=document.createElement('span');mp.className='mad4b-hotel-acc-meal-pill';
              mp.textContent=(language==='ar'?'الوجبات: ':'Meal: ')+m;
              mrow.append(mp);
            }
            panel.append(mrow);
          }
          toggle.addEventListener('click',ev=>{
            ev.preventDefault();ev.stopPropagation();
            const open=panel.hidden;
            panel.hidden=!open;
            toggle.setAttribute('aria-expanded',open?'true':'false');
          });
          bar.append(toggle);
        }
        bar.dataset.mad4bAccCur = dispCur;bar.dataset.mad4bAccKey=cacheKey;
        card.append(bar);
        if(panel)card.append(panel);
      }
      syncSelected();
      applyHotelDeltaTotal(stateObj);
    }catch(_){delete stateObj.hotelAccLoaded[cacheKey];}
  };
  if(rate)enrichHotelAccordions(state,rate,adults);
  // A one-property stage is already controlled by the main Select Rate.
    // Do not ask for the same hotel again in Fluent Form #6.
    setVisible(row,true);
    if(control){
      const sole=values.length===1;
      const promptOpt=control.querySelector('option[value=""]');
      if(promptOpt){promptOpt.disabled=sole;promptOpt.hidden=sole;}
      if(sole){
        const soleVal=String(values[0].id);
        if(control.value!==soleVal)control.value=soleVal;
        control.setAttribute('aria-readonly','true');
        row.dataset.soleIncluded='1';
        const hintEl=row.querySelector('.shared-stay-source-policy');
        if(hintEl)hintEl.textContent=language==='ar'?'مشمول في السعر · يخضع لتأكيد التوفر':'Included in rate · subject to availability';
      }else{
        control.removeAttribute('aria-readonly');
        delete row.dataset.soleIncluded;
      }
    }
    if(values.length===1&&!current&&!state.sourcePending){
      document.dispatchEvent(new CustomEvent('booking-option-selection-change',{
        detail:{tourId:Number(cfg.tourId),contextId:rate,stageKey:stage.key,
          optionId:Number(values[0].id),selected:true,
          source:'sole_property_form_projection'}
      }));
    }
  }
  for(const row of [...existing.querySelectorAll('[data-stay-source-stage]')])
    if(!wanted.has(row.dataset.staySourceStage))row.remove();
  const stages=rate?selectedStays(snap,rate,state):[];
  // Server-issued property-vs-room presentation contract; never infer an
  // extra charge or room editor merely because the Rate links a Property.
  const needsStayDetail=stage=>{
    const spec=planStages.find(x=>String(x.key)===stage.stage_key);
    return spec?.ui_contract?.contract==='shared.form6.stay-ui.v1' &&
      spec.ui_contract.detail_controls==='verified_catalog_only';
  };
  const visibleStages=stages.filter(needsStayDetail);
  setVisible(state.stayPicker,!!wanted.size||!!visibleStages.length);
  const keys=new Set(visibleStages.map(x=>rate+'|'+x.stage_key+'|'+x.property_id));
  for(const row of [...state.stayWrap.querySelectorAll('.shared-stay-row')])
   if(!keys.has(row.dataset.stayToken))row.remove();
  const option=(id,name)=>{const x=document.createElement('option');x.value=String(id);x.textContent=name;return x;};
  const fill=(select,items,prompt)=>{select.replaceChildren(option('',prompt));
   for(const x of items)select.append(option(x.id,x.name));};
  for(const stage of visibleStages){
   const token=rate+'|'+stage.stage_key+'|'+stage.property_id;
   if([...state.stayWrap.children].some(x=>x.dataset.stayToken===token))continue;
   const row=document.createElement('section');row.className='shared-stay-row';row.dataset.stayToken=token;
   // Do not show empty, unverified room/meal controls during AJAX loading.
   setVisible(row,false);
   const title=document.createElement('strong');title.className='shared-stay-heading';
   title.textContent=stage.stage_key.replace(/_stay$/,'').replace(/_/g,' ')+' stay';
   const field=(name,tag)=>{
    const label=document.createElement('label');label.className='shared-stay-field';
    const text=document.createElement('span');text.textContent=name;
    const input=document.createElement(tag);label.append(text,input);return [label,input];
   };
   const [unitLabel,unit]=field('Room type','select');
   const [boardLabel,board]=field('Meals','select');
   const [roomsLabel,rooms]=field('Rooms','input');
   setVisible(unitLabel,false);setVisible(boardLabel,false);setVisible(roomsLabel,false);
   const stayCopy={
     en:{room:'Room type',cabin:'Cabin type',rooms:'Number of rooms',cabins:'Number of cabins',request:'Price to confirm'},
     ar:{room:'نوع الغرفة',cabin:'نوع الكابينة',rooms:'الغرف',cabins:'الكبائن',request:'السعر يحتاج تأكيدًا'},
     fr:{room:'Type de chambre',cabin:'Type de cabine',rooms:'Chambres',cabins:'Cabines',request:'Prix à confirmer'},
     de:{room:'Zimmertyp',cabin:'Kabinentyp',rooms:'Zimmer',cabins:'Kabinen',request:'Preis zu bestätigen'},
     it:{room:'Tipo di camera',cabin:'Tipo di cabina',rooms:'Camere',cabins:'Cabine',request:'Prezzo da confermare'},
     es:{room:'Tipo de habitación',cabin:'Tipo de cabina',rooms:'Habitaciones',cabins:'Cabinas',request:'Precio por confirmar'}
   };
   const unitsText=stayCopy[language]||stayCopy.en;
   const reflectStayBasis=entry=>{
     const choice=(entry?.boards||[]).find(x=>String(x.id)===board.value)||
       (entry?.boards||[])[0];
     const cabin=choice?.price_unit==='per_cabin_night';
     unitLabel.firstElementChild.textContent=cabin?unitsText.cabin:unitsText.room;
     roomsLabel.firstElementChild.textContent=cabin?unitsText.cabins:unitsText.rooms;
   };
   unit.className='shared-stay-unit';board.className='shared-stay-board';
   rooms.type='number';rooms.className='shared-stay-rooms';rooms.min='1';rooms.max='50';rooms.step='1';
   rooms.value='1';rooms.inputMode='numeric';board.disabled=true;rooms.disabled=true;
   fill(unit,[],'Loading rooms…');fill(board,[],'Choose meals');
   const hint=document.createElement('small');hint.className='shared-stay-hint';
   hint.textContent=unitsText.request;
   const amenityWrap=document.createElement('div');
   amenityWrap.className='shared-stay-amenities';
   amenityWrap.hidden=true;
   row.append(title,unitLabel,boardLabel,roomsLabel,amenityWrap,hint);
   state.stayWrap.append(row);
   const current=()=>state.stayChoices.get(token)||{};
   const save=obj=>{state.stayChoices.set(token,{...current(),...obj});schedule(form);};
   const updateAmenities=entry=>{
     amenityWrap.replaceChildren();
     const items=Array.isArray(entry?.amenities)?entry.amenities:[];
     amenityWrap.hidden=!items.length;
     if(!items.length)return;
     const heading=document.createElement('strong');
     heading.textContent=language==='ar'?'مرافق وخدمات إضافية · للمراجعة فقط':'Optional amenities · review only';
     amenityWrap.append(heading);
     const previous=new Map((current().amenities||[]).map(a=>[a.term_id,a]));
     const collect=()=>[...amenityWrap.querySelectorAll('input[type="checkbox"]:checked')]
       .map(check=>{
         const id=Number(check.dataset.termId);
         const quantity=amenityWrap.querySelector('input[data-quantity-for="'+id+'"]');
         return {term_id:id,quantity:Math.max(1,Math.min(100,Number(quantity?.value)||1))};
       });
     for(const item of items){
       if(!Number.isInteger(item.term_id)||!item.label)continue;
       const label=document.createElement('label');
       label.className='shared-stay-amenity-choice';
       const check=document.createElement('input');
       check.type='checkbox';check.dataset.termId=String(item.term_id);
       check.checked=previous.has(item.term_id);
       const text=document.createElement('span');
       let note=item.mode==='included'?(language==='ar'?' · مشمول':' · Included'):
         item.mode==='on_request'?(language==='ar'?' · عند الطلب':' · On request'):
         ' · '+String(item.price??'')+' '+String(item.currency||'')+
         ' / '+String(item.basis||'')+' · '+(language==='ar'?'تقديري':'Estimate');
       if(item.fulfillment==='pay_at_property')
         note+=(language==='ar'?' · الدفع بالفندق':' · Pay at property');
       text.textContent=String(item.label)+note;
       label.append(check,text);
       if(item.basis==='per_use'&&item.mode==='paid'){
         const qty=document.createElement('input');qty.type='number';qty.min='1';
         qty.max='100';qty.step='1';qty.inputMode='numeric';
         qty.setAttribute('data-quantity-for',String(item.term_id));
         qty.value=String(previous.get(item.term_id)?.quantity||1);
         qty.setAttribute('aria-label',language==='ar'?'عدد مرات الاستخدام':'Number of uses');
         qty.addEventListener('change',()=>save({amenities:collect()}));
         label.append(qty);
       }
       check.addEventListener('change',()=>save({amenities:collect()}));
       amenityWrap.append(label);
     }
   };
   const updateBoard=()=>{
    const entry=state.stayCatalog.get(token)?.units?.find(x=>x.id===Number(unit.value));
    const boards=Array.isArray(entry?.boards)?entry.boards:[];
    fill(board,boards.map(x=>({id:x.id,name:x.name})),'Choose meals');
    setVisible(boardLabel,boards.length>0);
    board.disabled=!boards.length;
    setVisible(roomsLabel,!!entry);
    rooms.disabled=!entry;
    const saved=current();
    if((entry?.boards||[]).some(x=>x.id===saved.board_id))board.value=String(saved.board_id);
    reflectStayBasis(entry);
    updateAmenities(entry);
    if(entry){
     const min=Math.max(1,Math.ceil((adults||1)/Math.max(1,entry.capacity)));
     rooms.min=String(min);rooms.value=String(Math.max(min,Math.min(50,saved.rooms||min)));
    }
    const policy=state.stayCatalog.get(token)?.price_policy;
    hint.textContent=policy==='included'?'Included · selection to confirm':
     policy==='inquiry'?'Price on request':'Price subject to availability';
   };
   unit.addEventListener('change',()=>{
    save({unit_id:Number(unit.value)||null,board_id:null,rooms:null,amenities:[]});
    updateBoard();
   });
   board.addEventListener('change',()=>{
     const entry=state.stayCatalog.get(token)?.units?.find(x=>x.id===Number(unit.value));
     reflectStayBasis(entry);
     save({board_id:Number(board.value)||null,rooms:Number(rooms.value)||1});
   });
   rooms.addEventListener('change',()=>{
    const entry=state.stayCatalog.get(token)?.units?.find(x=>x.id===Number(unit.value));
    const min=Math.max(1,Math.ceil((adults||1)/Math.max(1,entry?.capacity||1)));
    const count=Math.max(min,Math.min(50,asInt(rooms.value)||min));
    rooms.value=String(count);save({rooms:count});
   });
   const load=async()=>{
    try{
     const url=new URL(withActiveContext(cfg.stayOptionsEndpoint),location.href);
     for(const [key,value] of Object.entries({tour_id:Number(cfg.tourId),
      rate_id:rate,stage_key:stage.stage_key,property_id:stage.property_id}))
      url.searchParams.set(key,String(value));
     const response=await fetch(url.toString(),{credentials:'same-origin',cache:'no-store'});
     const data=await response.json();
     if(!response.ok||!Array.isArray(data.units)||!row.isConnected)return;
     state.stayCatalog.set(token,data);
     const units=data.units.filter(x=>Number.isSafeInteger(Number(x?.id))&&Number(x.id)>0);
     fill(unit,units.map(x=>({id:x.id,
       name:String(x.name).replace(/^QA ONLY\s*[·:-]\s*/i,'')})),'Choose room type');
     if(!units.length){
       row.remove();
       state.stayCatalog.delete(token);
       updatePickerVisibility();
       return;
     }
     // Only validated room/board options can instantiate a real detail card.
     setVisible(row,true);
     setVisible(unitLabel,true);
     if(units.some(x=>x.id===current().unit_id))unit.value=String(current().unit_id);
     updateBoard();updatePickerVisibility();schedule(form);
    }catch(e){if(row.isConnected){setVisible(row,false);
      setVisible(unitLabel,false);setVisible(boardLabel,false);setVisible(roomsLabel,false);
      hint.textContent='Continue for a quote';updatePickerVisibility();}}
   };
   if(cfg.stayOptionsEndpoint)load();else{setVisible(row,false);updatePickerVisibility();}
  }
  updatePickerVisibility();
 }

 async function refresh(form){
  const state=states.get(form);if(!state)return;
  const adults=asInt(form.querySelector('[name="no_of_adults"]')?.value);
  syncSourceContext(form,state);
  const snapshot=broker.getSnapshot();
  const sourceMode=effectivePricingMode(state);
  const queryState=readLiveRateQueryState();
  const allowedRates=resolveAllowedRateIds(state,sourceMode,queryState);
  const currentRate=asRateId(snapshot.selectedRateId);
  if(!state.sourcePending && currentRate &&
     (sourceMode!=='existing_rates'||
      (allowedRates!==null && !allowedRates.has(String(currentRate))))){
    document.dispatchEvent(new CustomEvent('rate-selection-request',{
      detail:{tourId:Number(cfg.tourId),rateId:currentRate,remove:true}
    }));
    return;
  }
  let enabledRateCount=0;
  if(state.rateSelect){
   for(const option of state.rateSelect.options){
    if(!option.value)continue;
    const enabled=sourceMode==='existing_rates'&&(allowedRates===null||allowedRates.has(option.value));
    option.disabled=!enabled;
    option.hidden=!enabled;
    if(enabled)enabledRateCount++;
   }
  }
  if(state.rateRow) {
    // The original Select Rate action owns Rate selection when available.
    // Keep the form selector as a fallback for lazy/absent native cards,
    // and hide it whenever the live query or source context yields 0 rates.
    state.rateRow.hidden=state.sourcePending||
      sourceMode!=='existing_rates'||enabledRateCount===0;
    if(state.rateRow.hidden)state.rateRow.style.setProperty('display','none','important');
    else state.rateRow.style.removeProperty('display');
  }
  if(state.rateSelect){
   const selected=asRateId(snapshot.selectedRateId);
   const displayed=selected&&[...state.rateSelect.options].some(o=>o.value===String(selected)&&!o.disabled)
     ?String(selected):'';
   if(state.rateSelect.value!==displayed)state.rateSelect.value=displayed;
  }
  syncAccommodationContext(state,snapshot,adults);
  // Keep Woo advance's optional source router in sync with the SAME form UI.
  // These are untrusted selections, not amounts. Server recomputes, validates
  // date/rate/occupancy and seals any payable reference independently.
  const forPayment=asRateId(snapshot.selectedRateId);
  state.paymentRate.value=appliedDateReadyForQuote(form)&&
    forPayment&&pricedTiers(forPayment).length?String(forPayment):'';
  state.paymentOccupancy.value=state.paymentRate.value?state.occupancy.value:'';
  const selectedIds=new Set([...snapshot.extras].map(String));
  // Only optional activities picked in the native Elementor/JetEngine section.
  // The source registry validates the selection; allowed-but-unpicked items
  // are not customer order lines and must not appear in Fluent Form #6.
  const allowed=new Set((window.SharedPresentationSelectionConfigV1?.allowedExtraTourIds||[]).map(String));
  if(!state.removedExtras)state.removedExtras=new Map();
  // If an extra is re-selected externally, clear its removed marker.
  for(const rid of [...state.removedExtras.keys()]){
   if(selectedIds.has(rid))state.removedExtras.delete(rid);
  }
  const activeOptions=[...selectedIds].filter(id=>allowed.has(id)&&
    (cfg.extraDetails?.[id]||cfg.extraNames?.[id])).slice(0,30);
  const removedOptions=[...state.removedExtras.keys()].filter(id=>allowed.has(id)&&
    !selectedIds.has(id)&&(cfg.extraDetails?.[id]||cfg.extraNames?.[id]));
  const combinedSet=new Set([...activeOptions,...removedOptions]);
  const existingOrder=[...state.extras.keys()].filter(id=>combinedSet.has(id));
  const options=[...new Set([...existingOrder,...activeOptions,...removedOptions])].slice(0,30);
  syncStayOptions(form,state,snapshot,adults);
  if(state.sourcePending){
   state.stayPicker.hidden=true;
   state.occupancyLabel.hidden=true;
   state.occupancy.disabled=true;
  }
  renderTransports(state,snapshot);
  state.picker.hidden=options.length===0;
  state.picker.dataset.selectedCount=String(activeOptions.length);
  state.picker.dataset.removedCount=String(removedOptions.length);
  state.picker.classList.toggle('has-many-extras',options.length>=4);
  state.picker.classList.toggle('has-one-extra',options.length===1);
  for(const [id,field] of state.extras){
   if(options.includes(id))continue;
   field.closest('.shared-extra-item')?.remove();
   state.extras.delete(id);
  }
  const children=asInt(form.querySelector('[name="no_of_children"]')?.value)??0;
  const maximum=adults!==null&&adults>0?
    Math.min(adults+children,100):1;
  options.forEach((key,index)=>{
   const detail=cfg.extraDetails?.[key]||{};
   const name=detail.name||cfg.extraNames?.[key]||'Activity '+(index+1);
   let field=state.extras.get(key);
   if(!field){
    const row=document.createElement('div');row.className='shared-extra-item';
    row.dataset.extraTourId=key;
    const media=document.createElement('span');media.className='shared-extra-media';
    if(detail.image&&/^(https?:\/\/|\/wp-content\/uploads\/)/.test(detail.image)){
     const img=document.createElement('img');img.src=detail.image;img.alt='';
     img.loading='lazy';img.decoding='async';media.append(img);
    }else{
     media.classList.add('shared-extra-media-placeholder');
     media.textContent='✦';media.setAttribute('aria-hidden','true');
    }
    const content=document.createElement('div');content.className='shared-extra-content';
    const title=document.createElement('span');title.className='shared-extra-name';
    title.textContent=name;
    const price=document.createElement('span');price.className='shared-extra-unit-price';
    // No client-rendered CPT raw price: the effective unit amount may
    // depend on dates, package, FX and Rate source arbitration.
    price.textContent=indicativeExtraUnit(key)||t('priceOnRequest');
    price.dataset.priceStatus=indicativeExtraUnit(key)?'indicative':'unverified';
    const controls=document.createElement('div');controls.className='shared-extra-counter';
    const decrease=document.createElement('button');decrease.type='button';
    decrease.className='shared-extra-minus';decrease.textContent='−';
    decrease.setAttribute('aria-label','Decrease guests for '+name);
    field=document.createElement('input');field.type='number';
    field.className='shared-extra-quantity';field.min='1';field.step='1';
    field.inputMode='numeric';field.value=String(maximum);
    field.setAttribute('aria-label','Guests for '+name);
    const increase=document.createElement('button');increase.type='button';
    increase.className='shared-extra-plus';increase.textContent='+';
    increase.setAttribute('aria-label','Increase guests for '+name);
    const change=delta=>{
     const current=asInt(field.value)??1;
     const next=Math.max(1,Math.min(Number(field.max)||1,current+delta));
     if(next===current)return;
     field.value=String(next);
     field.dispatchEvent(new Event('input',{bubbles:true}));
    };
    // Counts customize existing native selections. Deselect an activity from
    // the tour's Extra Activities section, not by silently changing a zero row.
    decrease.addEventListener('click',()=>change(-1));
    increase.addEventListener('click',()=>change(1));
    field.addEventListener('change',()=>{
     const value=asInt(field.value);
     field.value=String(Math.max(1,Math.min(Number(field.max)||1,value??1)));
     schedule(form);
    });
    field.addEventListener('input',()=>schedule(form));
    const actions=document.createElement('div');actions.className='shared-extra-actions';
    const toggleBtn=document.createElement('button');toggleBtn.type='button';
    toggleBtn.className='shared-extra-toggle';
    toggleBtn.dataset.extraTourId=key;
    toggleBtn.textContent=extraLbl('remove');
    toggleBtn.setAttribute('aria-label',extraLbl('remove')+' '+name);
    toggleBtn.addEventListener('click',()=>{
     const isRemoved=state.removedExtras.has(key);
     const targetTourId=Number(window.SharedPresentationSelectionConfigV1?.tourId||0);
     if(isRemoved){
      const saved=state.removedExtras.get(key);
      state.removedExtras.delete(key);
      if(saved&&saved.qty>0){
       field.value=String(Math.max(1,Math.min(Number(field.max)||1,saved.qty)));
      }
      if(targetTourId>0){
       document.dispatchEvent(new CustomEvent('shared-extra-selection-change',{
        detail:{tourId:targetTourId,extraTourId:Number(key),selected:true,source:'fluent-form-extra-restore'}
       }));
      }
      row.classList.remove('is-removed');
     }else{
      const savedQty=asInt(field.value)??1;
      state.removedExtras.set(key,{qty:savedQty});
      if(targetTourId>0){
       document.dispatchEvent(new CustomEvent('shared-extra-selection-change',{
        detail:{tourId:targetTourId,extraTourId:Number(key),selected:false,source:'fluent-form-extra-remove'}
       }));
      }
      row.classList.add('is-removed');
      const priceEl=row.querySelector('.shared-extra-unit-price');
      if(priceEl){
       if(!priceEl.dataset.prevText)priceEl.dataset.prevText=priceEl.textContent||'';
       priceEl.textContent=extraLbl('removed');
      }
     }
     schedule(form);
    });
    actions.append(price,toggleBtn);
    controls.append(decrease,field,increase);
    content.append(title,controls);
    row.append(media,content,actions);
    state.extraWrap.append(row);state.extras.set(key,field);
   }
   const row=field.closest('.shared-extra-item');
   if(row&&state.extraWrap.lastElementChild!==row)state.extraWrap.append(row);
   field.max=String(maximum);
   const active=selectedIds.has(key);
   const isRemoved=!active&&state.removedExtras.has(key);
   const current=asInt(field.value);
   const value=Math.max(1,Math.min(maximum,current&&current>0?current:maximum));
   if(field.value!==String(value))field.value=String(value);
   if(row){
    row.classList.toggle('is-selected',active);
    row.classList.toggle('is-removed',isRemoved);
    row.dataset.removed=isRemoved?'1':'0';
    field.disabled=isRemoved;
    const controlsWrap=row.querySelector('.shared-extra-counter');
    if(controlsWrap)controlsWrap.hidden=isRemoved;
    const buttons=row.querySelectorAll('.shared-extra-counter button');
    if(buttons[0])buttons[0].disabled=isRemoved||value<=1;
    if(buttons[1])buttons[1].disabled=isRemoved||value>=maximum;
    const priceEl=row.querySelector('.shared-extra-unit-price');
    if(priceEl){
     if(isRemoved){
      if(!priceEl.dataset.prevText&&priceEl.textContent!==extraLbl('removed'))priceEl.dataset.prevText=priceEl.textContent||'';
      priceEl.textContent=extraLbl('removed');
     }else if(priceEl.dataset.prevText){
      priceEl.textContent=priceEl.dataset.prevText;
      delete priceEl.dataset.prevText;
     }
    }
    const toggleBtn=row.querySelector('.shared-extra-toggle');
    if(toggleBtn){
     const labelText=isRemoved?extraLbl('restore'):extraLbl('remove');
     toggleBtn.textContent=labelText;
     toggleBtn.classList.toggle('is-restore',isRemoved);
     toggleBtn.setAttribute('aria-pressed',isRemoved?'true':'false');
     toggleBtn.setAttribute('aria-label',labelText+' '+name);
    }
   }
  });
  // Editor-only Draft can customize Extras in the same original compact
  // Fluent Form picker. Never send a quote/pricing request, generate payable
  // booking intent, or suggest the Draft is commercially available.
  if(cfg.previewOnly===true){
   state.seq++;state.controller?.abort();state.controller=null;
   state.lastSettledPriceSignature=null;state.inFlightPriceSignature=null;
   state.intent.value='';state.paymentRate.value='';state.paymentOccupancy.value='';
   state.panel.hidden=true;
   resetExtraPrices(state);
   return;
  }
  if(state.sourcePending||sourceMode==='unavailable'){
   state.seq++;state.controller?.abort();state.controller=null;
   state.intent.value='';state.paymentRate.value='';state.paymentOccupancy.value='';
   state.activePriceSignature=null;state.lastSettledPriceSignature=null;
   state.output.textContent=state.sourcePending?
      (state.sourceNeedsApply?'Apply your travel date to refresh the price and accommodation':
        'Checking eligible pricing for this travel date…'):
      'Price source unavailable for this travel date';
   return;
  }
  if(sourceMode==='existing_rates'&&!asRateId(snapshot.selectedRateId)){
   state.seq++;state.controller?.abort();state.controller=null;
   state.activePriceSignature=null;state.lastSettledPriceSignature=null;
   state.inFlightPriceSignature=null;state.intent.value='';
   if(enabledRateCount===0&&(allowedRates!==null||!Array.isArray(cfg.rateChoices)||!cfg.rateChoices.length)){
    state.occupancyLabel.hidden=true;state.occupancy.disabled=true;
    state.panel.dataset.priceScope='no_matching_rates';
    state.output.textContent=t('noMatchingRates');
   }else{
    state.panel.dataset.priceScope='rate_selection_required';
    state.output.textContent=(Array.isArray(cfg.rateChoices)&&cfg.rateChoices.length)
      ?(cfg.rateSelectionPrompt||'Select a tour rate to see an estimate'):t('priceOnRequest');
   }
   resetExtraPrices(state);return;
  }
  const payload=selected(form);
  const intent=intentPayload(form);
  // A known Direct Tour retail price can still be shown as an adult-only
  // lower-bound when child/infant pricing requires a human review.
  // Never turn that subtotal into the form's commercial total.
  const minorAges=(key)=>[...form.querySelectorAll('input[name="'+key+'[]"]')]
      .filter(el=>!el.disabled).map(el=>String(el.value??'').trim());
  const partialAdults=(!payload&&intent&&
    (intent.children>0||intent.infants>0)&&
    (intent.source==='direct'||(intent.source==='rate'&&asRateId(intent.rate_id))))?
    {...intent,child_ages:minorAges('mad4b_child_ages'),
      infant_ages:minorAges('mad4b_infant_ages'),
      extras:Array.isArray(intent.extras)?intent.extras:[],stay_stages:[]}:null;
  state.intent.value=intent?JSON.stringify(intent):'';
  // A transport-only preference does not change the price inputs.
  // Keep the last source-validated amount instead of blanking it to
  // Calculating and re-fetching an identical quote.
  const signature=(payload||partialAdults)?JSON.stringify({
    price:payload||partialAdults,stays:intent?.stay_stages||[],
    scope:partialAdults?'adults_only_unpriced_minors':'full_estimate'
  }):null;
  if(signature&&state.lastSettledPriceSignature===signature&&
     state.output.querySelector('.shared-price-amount'))return;
  // Repeated Fluent Form, age-stepper or projection events must never abort
  // and restart an identical outstanding quote forever.
  if(signature&&state.inFlightPriceSignature===signature&&
     state.controller&&!state.controller.signal.aborted)return;
  const seq=++state.seq;
  state.activePriceSignature=signature;
  state.inFlightPriceSignature=signature;
  state.controller?.abort();state.controller=null;
  if(!payload&&!partialAdults){
   state.lastSettledPriceSignature=null;
   state.inFlightPriceSignature=null;
   delete state.panel.dataset.priceScope;
   state.output.textContent=asRateId(snapshot.selectedRateId) &&
     pricedTiers(asRateId(snapshot.selectedRateId)).length &&
     !state.occupancy.value ? pricingText('choose') :
     (state.roomContext ? t('chooseRoom') : t('chooseDate'));
   resetExtraPrices(state);
   return;
  }
  if(partialAdults){
   state.output.textContent=t('calcAdults');
   resetExtraPrices(state);
   const controller=new AbortController();state.controller=controller;
   const deadline=setTimeout(()=>controller.abort(),15000);
   try{
    const {stay_stages,...adultPrice}=partialAdults;
    const response=await fetch(withActiveContext(cfg.quoteEndpoint),{
      method:'POST',headers:{'Content-Type':'application/json'},
      credentials:'same-origin',body:JSON.stringify(adultPrice),signal:controller.signal
    });
    const quote=await response.json();
    if(seq!==state.seq)return;
    if(response.ok&&quote.status==='age_adjusted_price_preview_only'&&
       quote.display_kind==='age_adjusted_nonbinding_estimate'&&
       quote.checkout_ready===false&&quote.order_created===false&&
       quote.children_count===intent.children&&quote.infants_count===intent.infants&&
       Number.isFinite(Number(quote.display_amount))&&quote.display_amount>0&&
       /^[A-Z]{3}$/.test(quote.currency||'')){
      showPrice(state,quote,true);
      const scope=document.createElement('small');
      scope.className='shared-price-scope';
      scope.textContent=t('ageEstimate');
      state.output.append(scope);
      state.panel.dataset.priceScope='age_adjusted_nonbinding_estimate';
      state.lastSettledPriceSignature=signature;
    }else if(response.ok&&quote.status==='partial_price_preview_only'&&
       quote.display_kind==='adults_only_reference'&&quote.total===null&&
       quote.checkout_ready===false&&quote.order_created===false&&
       quote.children_count===intent.children&&quote.infants_count===intent.infants&&
       Number.isFinite(Number(quote.display_amount))&&quote.display_amount>0&&
       /^[A-Z]{3}$/.test(quote.currency||'')){
      showPrice(state,quote,true);
      const scope=document.createElement('small');
      scope.className='shared-price-scope';
      scope.textContent=t('unpriced');
      state.output.append(scope);
      state.panel.dataset.priceScope='adults_only_unpriced_minors';
      state.lastSettledPriceSignature=signature;
    }else{
      state.output.textContent=t('final');
      state.lastSettledPriceSignature=null;
    }
   }catch(error){
    // AbortError from an actual timeout (same request sequence) is a
    // terminal estimate failure, not permission to leave a spinner visible.
    if(seq===state.seq){
      state.output.textContent=t('final');
      state.lastSettledPriceSignature=null;
    }
   }finally{
     clearTimeout(deadline);
     if(seq===state.seq){
       state.inFlightPriceSignature=null;
       if(controller.signal.aborted)state.output.textContent=t('final');
     }
   }
   return;
  }
  state.output.textContent=t('calculating');
  // Avoid keeping a stale confirmed per-person price after changing dates,
  // occupancy, activity count, or Rate selection.
  resetExtraPrices(state);
  const controller=new AbortController();state.controller=controller;
  const deadline=setTimeout(()=>controller.abort(),15000);
  // Pure read-only estimate is allowed through the governed preview gateway;
  // POST authorization for booking/Fluent Forms remains deliberately closed.
  if(await indicativePreview(state,{...payload,stay_stages:intent?.stay_stages||[]},seq,controller.signal))return;
  try{
   const qUrl=withActiveContext(cfg.quoteEndpoint);
   const qInit={method:'POST',headers:{'Content-Type':'application/json'},
     credentials:'same-origin',body:JSON.stringify(payload),signal:controller.signal};
   let response=await fetch(qUrl,qInit);
   if(!response.ok&&response.status>=500&&seq===state.seq){
     response=await fetch(qUrl,qInit);
   }
   const data=await response.json();if(seq!==state.seq)return;
   const isPartialExtras=response.ok&&
     data.status==='partial_price_preview_only'&&
     data.display_kind==='partial_price_excludes_request_only_extras'&&
     data.checkout_ready===false&&data.order_created===false&&
     Number.isFinite(Number(data.display_amount))&&Number(data.display_amount)>0&&
     /^[A-Z]{3}$/.test(data.currency||'');
   if(!response.ok||(data.status!=='price_preview_only'&&!isPartialExtras)){
     if(seq===state.seq)state.output.textContent=t('priceOnRequest');
     return;
   }
   showPrice(state,data,Boolean(isPartialExtras||data.component_adjustments_certified===false));
   state.panel.dataset.priceScope=isPartialExtras
     ?'partial_price_excludes_request_only_extras'
     :'nonbinding_tour_estimate';
   state.lastSettledPriceSignature=state.activePriceSignature;
   // Read-only UI event for the existing Form #6 submission-mode controller.
   // The server still rechecks/signs any submitted financial intent.
   document.dispatchEvent(new CustomEvent('mad4b-form6-price-verified',{
     detail:{tourId:Number(cfg.tourId)}
   }));
  }catch(err){
   if(seq!==state.seq)return;
   state.output.textContent=t('priceOnRequest');
   state.lastSettledPriceSignature=null;
  }finally{
   clearTimeout(deadline);
   if(seq===state.seq){
     state.inFlightPriceSignature=null;
     if(controller.signal.aborted)state.output.textContent=t('priceOnRequest');
   }
  }
 }
 function schedule(form){
  const state=states.get(form);if(!state)return;
  clearTimeout(state.timer);state.timer=setTimeout(()=>refresh(form),260);
 }
 function attach(form){
  if(!allowedForm(form)||bound.has(form))return;
  // Elementor Popup may clone an already-enhanced form. Throw away copied
  // pricing UI/hidden fields and attach one fresh controller to the clone.
  form.querySelectorAll('.shared-fluent-server-quote,.shared-extra-picker,.shared-transport-picker').forEach(x=>x.remove());
  form.querySelectorAll('input[name="shared_tour_selection_v2"],input[name="shared_transport_preferences_v1"],input[name="mad4b_route_rate_id"],input[name="mad4b_route_occupancy"]').forEach(x=>x.remove());
  bound.add(form);forms.add(form);
  const panel=document.createElement('div');panel.className='shared-fluent-server-quote shared-price-first-preview';
  panel.classList.add('mad4b-ff-quote-panel');
  const title=document.createElement('strong');title.className='shared-price-title';
  title.textContent=t('estimate');
  // Accessible form-local Rate control uses the same selection broker as the
  // Elementor cards. It is never a pricing authority and does not auto-select.
  const rateRow=document.createElement('label');
  rateRow.className='shared-form6-rate-chooser';
  rateRow.classList.add('ff-el-group','mad4b-ff-rate-row');
  const rateLabel={en:'Choose tour rate',ar:'اختر سعر الرحلة',
   fr:'Choisir le tarif',de:'Tarif auswählen',es:'Elegir tarifa',it:'Scegli tariffa'};
  const rateCaption=document.createElement('span');
  rateCaption.textContent=rateLabel[language]||rateLabel.en;
  rateCaption.classList.add('ff-el-input--label','mad4b-ff-rate-caption');
  const rateSelect=document.createElement('select');
  rateSelect.className='shared-form6-rate-selector';
  rateSelect.classList.add('ff-el-form-control','mad4b-ff-rate-select');
  const choose=document.createElement('option');
  choose.value='';choose.textContent=cfg.rateSelectionPrompt||'Choose a rate';
  rateSelect.append(choose);
  for(const rate of (Array.isArray(cfg.rateChoices)?cfg.rateChoices:[])){
   if(!asRateId(rate?.id)||typeof rate?.label!=='string')continue;
   const option=document.createElement('option');
   option.value=String(rate.id);
   const _lbl=String(rate.label).slice(0,200);
   option.textContent=/&(#\d+|#x[0-9a-f]+|[a-z]+);/i.test(_lbl)?(new DOMParser().parseFromString(_lbl,'text/html').documentElement.textContent||_lbl):_lbl;
   rateSelect.append(option);
  }
  rateRow.hidden=cfg.tourRatesAllowedForQuote===false||rateSelect.options.length<=1||
    (cfg.pricingEntryEffectiveMode!=='existing_rates'&&cfg.previewOnly!==true);
  rateRow.append(rateCaption,rateSelect);
  rateSelect.addEventListener('change',()=>{
   const current=asRateId(broker.getSnapshot().selectedRateId);
   const requested=asRateId(rateSelect.value);
   if(requested===current)return;
   try{const s=JSON.parse(sessionStorage.getItem('mad4b_tour_sel_'+(cfg.tourId||0))||'{}');s.rateId=requested||0;sessionStorage.setItem('mad4b_tour_sel_'+(cfg.tourId||0),JSON.stringify(s));}catch(_e){}
   if(requested){
    document.dispatchEvent(new CustomEvent('rate-selection-request',{
     detail:{tourId:Number(cfg.tourId),rateId:requested,remove:false}
    }));
   }else if(current){
    document.dispatchEvent(new CustomEvent('rate-selection-request',{
     detail:{tourId:Number(cfg.tourId),rateId:current,remove:true}
    }));
   }
  });
  const label=document.createElement('label');
  label.className='shared-pricing-basis-field';label.hidden=true;
  const labelText=document.createElement('span');
  labelText.className='shared-pricing-basis-title';
  labelText.textContent=pricingText('title');
  const occupancy=document.createElement('select');
  occupancy.className='shared-pricing-basis-select';
  [['',pricingText('choose')],['single',t('single')],['double',t('double')],['triple',t('triple')]].forEach(([value,name])=>{
   const el=document.createElement('option');el.value=value;el.textContent=name;occupancy.append(el);
  });
  const helper=document.createElement('small');
  helper.className='shared-pricing-basis-note';
  helper.textContent=pricingText('note');
  // Auto-select rate when user picks an item or unit inside Composite Product Configurator
  document.addEventListener('mad4b:auto-select-rate',ev=>{
   const d=ev?.detail||{};
   const reqRate=asRateId(d.rateId);
   if(!reqRate)return;
   if(d.tourId&&Number(d.tourId)!==Number(cfg.tourId))return;
   const curRate=asRateId(broker.getSnapshot().selectedRateId);
   if(rateSelect&&[...rateSelect.options].some(o=>o.value===String(reqRate)&&!o.disabled)){
    if(rateSelect.value!==String(reqRate))rateSelect.value=String(reqRate);
   }
   if(reqRate!==curRate){
    try{const s=JSON.parse(sessionStorage.getItem('mad4b_tour_sel_'+(cfg.tourId||0))||'{}');s.rateId=reqRate;sessionStorage.setItem('mad4b_tour_sel_'+(cfg.tourId||0),JSON.stringify(s));}catch(_e){}
    document.dispatchEvent(new CustomEvent('rate-selection-request',{detail:{tourId:Number(cfg.tourId),rateId:reqRate,remove:false}}));
   }
  });
  // Bind native Fluent Form #6 No. of Couples stepper + smart state-driven visibility
  if(!form.dataset.mad4bCouplesBound){
   const adInput=form.querySelector('input[name="no_of_adults"]');
   const adGroup=adInput?adInput.closest('.ff-el-group'):null;
   if(adInput&&adGroup){
    form.dataset.mad4bCouplesBound='1';
    const cpTexts={
     en:{hint:'Allocates Double rooms for couples; remaining travelers default to Triple/Double.',rem:'remaining',soloHint:'Solo traveler allocation'},
     ar:{hint:'يخصص غرفاً ثنائية للكابلز، ويوزع باقي المسافرين تلقائياً (ثلاثي/ثنائي).',rem:'متبقٍ',soloHint:'تخصيص مسافر منفرد'},
     fr:{hint:'Alloue des chambres Double aux couples ; le reste est réparti en Triple/Double.',rem:'restants',soloHint:'Allocation voyageur solo'},
     de:{hint:'Weist Paaren Doppelzimmer zu; übrige Reisende erhalten Dreibett/Doppelzimmer.',rem:'übrig',soloHint:'Alleinreisender-Zuteilung'},
     es:{hint:'Asigna habitaciones Dobles a las parejas; el resto se reparte en Triple/Doble.',rem:'restantes',soloHint:'Asignación viajero solo'},
     it:{hint:'Assegna camere Doppie alle coppie; gli altri viaggiatori vanno in Tripla/Doppia.',rem:'restanti',soloHint:'Allocazione viaggiatore solo'}
    };
    const prefTexts={
     en:{
      shared:'Extra adult: Shared unit (Triple — default)',
      single:'Extra adult: Private Single room (preference)',
      soloShared:'Room preference: Shared unit (Double — default)',
      soloSingle:'Room preference: Private Single room (preference)'
     },
     ar:{
      shared:'الفرد الإضافي: وحدة مشتركة / ثلاثية (افتراضي)',
      single:'الفرد الإضافي: غرفة مفردة مستقلة (تفضيل المسافر)',
      soloShared:'تفضيل الغرفة: وحدة مشتركة / ثنائية (افتراضي)',
      soloSingle:'تفضيل الغرفة: غرفة مفردة مستقلة (تفضيل المسافر)'
     },
     fr:{
      shared:'Adulte suppl. : Unité partagée (Triple — défaut)',
      single:'Adulte suppl. : Chambre Individuelle (préférence)',
      soloShared:'Préférence chambre : Unité partagée (Double — défaut)',
      soloSingle:'Préférence chambre : Chambre Individuelle (préférence)'
     },
     de:{
      shared:'Zusatzperson: Gemeinsames Zimmer (Dreibett — Standard)',
      single:'Zusatzperson: Einzelzimmer (Präferenz)',
      soloShared:'Zimmerpräferenz: Gemeinsames Zimmer (Doppel — Standard)',
      soloSingle:'Zimmerpräferenz: Einzelzimmer (Präferenz)'
     },
     es:{
      shared:'Adulto extra: Unidad compartida (Triple — defecto)',
      single:'Adulto extra: Habitación Individual (preferencia)',
      soloShared:'Preferencia de habitación: Unidad compartida (Doble — defecto)',
      soloSingle:'Preferencia de habitación: Habitación Individual (preferencia)'
     },
     it:{
      shared:'Adulto extra: Unità condivisa (Tripla — predefinito)',
      single:'Adulto extra: Camera Singola (preferenza)',
      soloShared:'Preferenza camera: Unità condivisa (Doppia — predefinito)',
      soloSingle:'Preferenza camera: Camera Singola (preferenza)'
     }
    };
    const ct=cpTexts[language]||cpTexts.en;
    const pt=prefTexts[language]||prefTexts.en;
    // Use native Fluent Form #6 input[name="no_of_couples"] (ff-stepper) when present
    let cpInput=form.querySelector('input[name="no_of_couples"]');
    let cpGroup=cpInput?cpInput.closest('.ff-el-group'):null;
    if(!cpInput){
     // Minimal native-styled fallback only if Form #6 lacks no_of_couples
     cpGroup=document.createElement('div');
     cpGroup.className='ff-el-group mad4b-ff-couples-field';
     const cpLblWrap=document.createElement('div');
     cpLblWrap.className='ff-el-input--label ff-el-is-right';
     const cpLbl=document.createElement('label');
     cpLbl.textContent='No. of Couples';
     cpLblWrap.append(cpLbl);
     const cpCtrlWrap=document.createElement('div');
     cpCtrlWrap.className='ff-el-input--content';
     cpInput=document.createElement('input');
     cpInput.type='number';cpInput.name='no_of_couples';cpInput.min='0';cpInput.step='1';cpInput.value='0';
     cpInput.className='ff-el-form-control ff-stepper';
     cpCtrlWrap.append(cpInput);
     cpGroup.append(cpLblWrap,cpCtrlWrap);
     adGroup.insertAdjacentElement('afterend',cpGroup);
    }
    const cpContent=cpGroup.querySelector('.ff-el-input--content')||cpGroup;
    let cpHint=cpGroup.querySelector('.mad4b-couples-hint');
    if(!cpHint){
     cpHint=document.createElement('small');
     cpHint.className='ff-el-help-message mad4b-couples-hint';
     cpContent.append(cpHint);
    }
    // Native Fluent Form styled preference select group (extra adult OR solo traveler)
    let epWrap=form.querySelector('.mad4b-extra-adult-pref-wrap');
    let epSelect=epWrap?epWrap.querySelector('select[name="mad4b_extra_adult_pref"]'):null;
    if(!epWrap){
     epWrap=document.createElement('div');
     epWrap.className='ff-el-group mad4b-extra-adult-pref-wrap';
     epWrap.hidden=true;
     const epContent=document.createElement('div');
     epContent.className='ff-el-input--content';
     epSelect=document.createElement('select');
     epSelect.name='mad4b_extra_adult_pref';
     epSelect.className='ff-el-form-control';
     [['shared',pt.shared],['single',pt.single]].forEach(([v,lbl])=>{
      const o=document.createElement('option');o.value=v;o.textContent=lbl;epSelect.append(o);
     });
     const epHint=document.createElement('small');
     epHint.className='ff-el-help-message mad4b-solo-mix-hint';
     epHint.hidden=true;
     epContent.append(epSelect,epHint);
     epWrap.append(epContent);
     cpGroup.insertAdjacentElement('afterend',epWrap);
    }
    const soloHintEl=epWrap.querySelector('.mad4b-solo-mix-hint');
    const setHidden=(nm,val)=>{
     let el=form.querySelector('input[type="hidden"][name="'+nm+'"]');
     if(!el){el=document.createElement('input');el.type='hidden';el.name=nm;form.append(el);}
     el.value=String(val);
    };
    const syncPrefLabels=(isSolo)=>{
     const oShared=epSelect.querySelector('option[value="shared"]');
     const oSingle=epSelect.querySelector('option[value="single"]');
     if(oShared)oShared.textContent=isSolo?pt.soloShared:pt.shared;
     if(oSingle)oSingle.textContent=isSolo?pt.soloSingle:pt.single;
    };
    const updateCouplesMix=(triggerQuote)=>{
     const ad=Math.max(1,parseInt(adInput.value||'2',10)||2);
     const isSolo=(ad<2);
     const maxCp=isSolo?0:Math.floor(ad/2);
     cpInput.max=String(maxCp);
     let cp=isSolo?0:(parseInt(cpInput.value||'0',10)||0);
     cp=Math.max(0,Math.min(maxCp,cp));
     if(String(cpInput.value)!==String(cp))cpInput.value=String(cp);
     // Smart state-driven visibility: hide No. of Couples completely for solo traveler (adults < 2)
     cpGroup.hidden=isSolo;
     cpGroup.style.display=isSolo?'none':'block';
     cpGroup.setAttribute('aria-hidden',isSolo?'true':'false');
     const rem=Math.max(0,ad-(cp*2));
     const ep=(epSelect.value==='single')?'single':'shared';
     const _uTiers=new Set();
     document.querySelectorAll('.mad4b-tl-v2-card.is-selected .mad4b-tl-v13-ucard .mad4b-tl-v13-uradio').forEach(ur=>{
      const lb=String(ur.dataset.unitLabel||'').toLowerCase();
      if(/triple|3\s*(bed|pax|adult)|ثلاث/.test(lb))_uTiers.add('triple');
      if(/double|twin|king|queen|2\s*(bed|pax|adult)|ثنائ|مزدو/.test(lb))_uTiers.add('double');
      if(/single|solo|1\s*(bed|pax|adult)|مفرد/.test(lb))_uTiers.add('single');
     });
     const _tierPrices=readTierBasePrices();
     const _candTiers=(_uTiers.size>0?[..._uTiers]:['double','triple','single']);
     const _rankedMix=rankOccupancyByPolicy(_candTiers,_uTiers,ep,rem,_tierPrices);
     const _topTier=(_rankedMix[0]&&_rankedMix[0].tier)||'double';
     const _tripleBeatsDouble=(Number(_tierPrices.triple||0)>0&&Number(_tierPrices.double||0)>0&&Number(_tierPrices.triple)<Number(_tierPrices.double));
     const hasTier=(t)=>_uTiers.size===0||_uTiers.has(t);
     const hasLoneExtra=(rem===1);
     syncPrefLabels(isSolo);
     epWrap.hidden=!hasLoneExtra;
     epWrap.style.display=hasLoneExtra?'':'none';
     let dbl=cp, trp=0, sgl=0, sharedWithCouple=false, sharedSolo=false;
     if(rem===1){
      if(ep==='single'){sgl=1;}
      else if(cp>0&&hasTier('triple')&&_tripleBeatsDouble){dbl=cp-1;trp=1;sharedWithCouple=true;}
      else if(_topTier==='triple'&&hasTier('triple')){trp+=1;sharedSolo=true;}
      else if(hasTier('double')){dbl+=1;sharedSolo=true;}
      else if(hasTier('triple')){trp+=1;sharedSolo=true;}
      else{sgl=1;}
     }else if(rem===2){
      dbl+=1;
     }else if(rem===3){
      if(hasTier('triple')&&(_tripleBeatsDouble||!hasTier('double'))){trp=1;}
      else{dbl+=1;trp=0;sgl=1;}
     }else if(rem===4){
      dbl+=2;
     }else if(rem>=5){
      const rMod=rem%3;
      if(_tripleBeatsDouble){
       if(rMod===0){trp=rem/3;}
       else if(rMod===2){trp=Math.floor(rem/3);dbl+=1;}
       else{trp=Math.floor(rem/3)-1;dbl+=2;}
      }else{
       dbl+=Math.floor(rem/2);
       if(rem%2===1){sgl=1;}
      }
     }
     const pref=(rem===1&&ep==='single')?'single':_topTier;
     const _dynChain=_rankedMix.map(r=>(r.tier==='triple'?'shared_triple':(r.tier==='double'?'shared_double':'single')));
     const mix={adults:ad,couples:cp,remaining_adults:rem,extra_adult_pref:ep,shared_with_couple:sharedWithCouple,shared_solo:sharedSolo,double_rooms:dbl,triple_rooms:trp,single_rooms:sgl,preferred_occupancy:pref,priority_chain:_dynChain,policy_schema:MAD4B_OCC_POLICY.schema,tie_breaker:'double',triple_beats_double:_tripleBeatsDouble,tier_prices:_tierPrices,policy_weights:_rankedMix,unit_backed_tiers:[..._uTiers],allocation_basis:_uTiers.size>0?'property_units':'rate_tiers'};
     setHidden('mad4b_couples_count',cp);
     setHidden('mad4b_extra_adult_pref',ep);
     setHidden('mad4b_room_mix_json',JSON.stringify(mix));
     const parts=[];
     if(dbl>0)parts.push(dbl+'× Double'+(sharedSolo&&trp===0?' (Shared)':''));
     if(trp>0)parts.push(trp+'× Triple'+((sharedWithCouple||sharedSolo)?' (Shared)':''));
     if(sgl>0)parts.push(sgl+'× Single');
     const summary=parts.length?parts.join(' + '):'';
     if(isSolo){
      cpHint.textContent='';
      if(soloHintEl){soloHintEl.hidden=false;soloHintEl.textContent=summary?(summary+' · '+ct.soloHint):ct.soloHint;}
     }else{
      if(soloHintEl){soloHintEl.hidden=true;soloHintEl.textContent='';}
      cpHint.textContent=summary+(cp>0?(' · '+rem+' '+ct.rem):' · '+ct.hint);
     }
     const mixState=states.get(form);if(mixState&&!mixState.userPickedOccupancy){mixState.lastPricingRate=0;}
     if(triggerQuote)schedule(form);
    };
    const bindStepperClicks=(grp,trigger)=>{
     grp.querySelectorAll('.ff-stepper-btn').forEach(btn=>{
      btn.addEventListener('click',()=>setTimeout(()=>updateCouplesMix(trigger),0));
     });
    };
    cpInput.addEventListener('change',()=>updateCouplesMix(true));
    cpInput.addEventListener('input',()=>updateCouplesMix(true));
    epSelect.addEventListener('change',()=>updateCouplesMix(true));
    adInput.addEventListener('change',()=>updateCouplesMix(false));
    adInput.addEventListener('input',()=>updateCouplesMix(false));
    bindStepperClicks(cpGroup,true);
    bindStepperClicks(adGroup,false);
    updateCouplesMix(false);
   }
  }
  occupancy.addEventListener('change',ev=>{const state=states.get(form);if(!state)return;if(ev&&ev.isTrusted)state.userPickedOccupancy=true;const curRate=asRateId(broker.getSnapshot().selectedRateId);if(curRate)renderOriginalPriceChoices(curRate,occupancy.value);try{const s=JSON.parse(sessionStorage.getItem('mad4b_tour_sel_'+(cfg.tourId||0))||'{}');s.occupancy=occupancy.value;s.userPickedOccupancy=Boolean(state.userPickedOccupancy);s.rateId=curRate||s.rateId||0;sessionStorage.setItem('mad4b_tour_sel_'+(cfg.tourId||0),JSON.stringify(s));}catch(_e){}schedule(form);});
  label.append(labelText,occupancy,helper);
  const picker=document.createElement('section');picker.className='shared-extra-picker';
  picker.hidden=true;picker.dataset.selectedCount='0';
  picker.setAttribute('aria-label','Selected extra activities');
  const pickerTitle=document.createElement('h3');pickerTitle.className='shared-extra-picker-title';
  pickerTitle.textContent=t('extras');
  const extraWrap=document.createElement('div');extraWrap.className='shared-fluent-extras-quantities';
  picker.append(pickerTitle,extraWrap);
  const transportPicker=document.createElement('section');
  transportPicker.className='shared-transport-picker';transportPicker.hidden=true;
  transportPicker.setAttribute('aria-label','Selected transport options');
  const transportTitle=document.createElement('h3');
  transportTitle.className='shared-transport-heading';
  transportTitle.textContent=t('transport');
  const transportWrap=document.createElement('div');
  transportWrap.className='shared-transport-list';
  transportPicker.append(transportTitle,transportWrap);
  const transportIntent=document.createElement('input');
  transportIntent.type='hidden';transportIntent.name='shared_transport_preferences_v1';
  transportIntent.autocomplete='off';form.append(transportIntent);
  const stayPicker=document.createElement('section');stayPicker.className='shared-stay-picker';
  stayPicker.hidden=true;stayPicker.setAttribute('aria-label','Stay preferences');
  const stayChoiceWrap=document.createElement('div');
  stayChoiceWrap.className='shared-stay-source-options';
  const stayWrap=document.createElement('div');stayWrap.className='shared-stay-options';
  stayPicker.append(stayChoiceWrap,stayWrap);
  const output=document.createElement('output');output.setAttribute('aria-live','polite');
  output.classList.add('mad4b-ff-quote-output');
  const note=document.createElement('small');note.className='shared-price-note';
  note.textContent=t('noPayment');
  const paymentRate=document.createElement('input');
  paymentRate.type='hidden';paymentRate.name='mad4b_route_rate_id';paymentRate.autocomplete='off';
  const paymentOccupancy=document.createElement('input');
  paymentOccupancy.type='hidden';paymentOccupancy.name='mad4b_route_occupancy';paymentOccupancy.autocomplete='off';
  form.append(paymentRate,paymentOccupancy);
  const intent=document.createElement('input');
  intent.type='hidden';intent.name='shared_tour_selection_v2';intent.autocomplete='off';
  form.append(intent);
  form.addEventListener('submit',()=>{
   const snap=broker.getSnapshot();
   const rate=asRateId(snap.selectedRateId);
   const available=pricedTiers(rate);
   paymentRate.value=appliedDateReadyForQuote(form)&&rate&&available.length?String(rate):'';
   paymentOccupancy.value=paymentRate.value&&available.includes(occupancy.value)?occupancy.value:'';
   const payload=intentPayload(form);
   intent.value=payload?JSON.stringify(payload):'';
  },true);
  panel.append(title,rateRow,label,output,note);
  const description=form.querySelector('textarea[name="description"]')?.closest('.ff-el-group');
  if(description){description.insertAdjacentElement('beforebegin',picker);
   picker.insertAdjacentElement('afterend',transportPicker);
   transportPicker.insertAdjacentElement('afterend',stayPicker);
  }else{form.append(picker,transportPicker,stayPicker);}
  const sibling=form.querySelector('[data-presentation-form-projection-v1]');
  if(sibling)sibling.insertAdjacentElement('afterend',panel);else form.append(panel);
  states.set(form,{occupancy,occupancyLabel:label,rateSelect,rateRow,
    sourceDate:'',sourceContext:null,sourcePending:false,
    sourceNeedsApply:false,sourceRequestId:0,sourceController:null,
    roomContext:false,lastPricingRate:null,
    panel,picker,extraWrap,extras:new Map(),removedExtras:new Map(),
    transportPicker,transportWrap,transportIntent,transportFingerprint:'',
    stayPicker,stayChoiceWrap,stayWrap,stayChoices:new Map(),stayCatalog:new Map(),
    output,intent,paymentRate,paymentOccupancy,seq:0,controller:null,timer:null,
    inFlightPriceSignature:null,lastSettledPriceSignature:null});
  // Unified Date may consume the bubbled change while committing a draft.
  // Capture its raw date input at the form boundary to mask stale Rate/stays
  // immediately, without treating an un-applied draft as a financial date.
  form.addEventListener('change',()=>schedule(form),true);
  form.addEventListener('input',()=>schedule(form),true);
  // The native Unified Date bridge owns draft/applied separation and may
  // stop browser events. Watch its explicit pending flag, not a guessed date.
  new MutationObserver(records=>{
    if(!records.some(record=>record.attributeName==='data-mad4b-date-pending'||
      record.attributeName==='data-mad4b-date-draft-invalid'))return;
    const state=states.get(form);
    if(state&&(form.dataset.mad4bDatePending==='1'||
      form.dataset.mad4bDateDraftInvalid==='1')){
      // Synchronous presentation-only draft mask: do not leave the previous
      // Rate's accommodation and price looking current while AJAX applies.
      state.sourcePending=true;state.sourceNeedsApply=true;
      state.sourceContext=null;
      state.sourceController?.abort();state.sourceController=null;
      state.rateRow.hidden=true;state.stayPicker.hidden=true;
      state.occupancyLabel.hidden=true;state.occupancy.disabled=true;
      state.intent.value='';state.paymentRate.value='';
      state.paymentOccupancy.value='';
      state.seq++;state.controller?.abort();state.controller=null;
      state.output.textContent='Apply your travel date to refresh the price and accommodation';
    }
    schedule(form);
  }).observe(form,{attributes:true,attributeFilter:[
    'data-mad4b-date-pending','data-mad4b-date-draft-invalid']});
  document.addEventListener('mad4b-travel-date-changed',()=>{
    if(form.isConnected)schedule(form);
  });
  schedule(form);
 }
 function initialize(){
  document.querySelectorAll(cfg.formScopeSelector).forEach((form,index)=>{
   // Elementor sticky creates an invisible clone as its spacer. It must not
   // become another live form, quote controller or duplicate HTML ID.
   if(form.closest('.elementor-sticky__spacer')){
    form.inert=true;form.setAttribute('aria-hidden','true');
    form.id='fluentform_6_sticky_spacer_'+index;
    return;
   }
   attach(form);
  });
 }
 document.addEventListener('shared-presentation-form-projected',e=>{if(e.target?.matches?.('form.fluent_form_6'))schedule(e.target);});
 document.addEventListener('shared-presentation-selection-changed',()=>{for(const form of forms)if(form.isConnected)schedule(form);});
 // JetTabs visibility and JetEngine's lazy Rate grid determine which tier
 // surface is available. Only refresh existing form controllers.
 const refreshTierSurfaces=()=>{
  if(typeof watchRateRegions==='function')watchRateRegions();
  for(const form of forms)if(form.isConnected)schedule(form);
 };
 const scheduleTierRefresh=()=>{
  refreshTierSurfaces();
  setTimeout(refreshTierSurfaces,140);
 };
 document.addEventListener('click',event=>{
   if(event.target.closest?.('#tour_rates_accordion .jet-toggle__control,'+
      '#tour_rates .jet-toggle__control'))
    setTimeout(refreshTierSurfaces,390);
 });
 ['jet-filter-content-rendered','jet-engine/listing-grid/after-lazy-load',
  'shared-presentation-rehydration-requested'].forEach(type=>
   document.addEventListener(type,scheduleTierRefresh));
 if(window.jQuery){
  window.jQuery(document).on(
   'jet-filter-content-rendered.mad4bPFQ jet-engine/listing-grid/after-lazy-load.mad4bPFQ',
   scheduleTierRefresh
  );
 }
 // Market, passport and selected-country preferences are server owned.
 // On a persisted change, invalidate the stable quote signature and re-quote.
 // Never infer market pricing or converted amounts from the browser.
 const refreshMarketQuotes=()=>{
  for(const form of forms){
   if(!form.isConnected)continue;
   const state=states.get(form);
   if(!state)continue;
   ++state.sourceRequestId;state.sourceController?.abort();
   state.sourceController=null;
   state.sourceDate='';state.sourceContext=null;state.sourcePending=Boolean(cfg.sourceContextEndpoint);
   state.sourceNeedsApply=false;
   ++state.seq;
   state.lastSettledPriceSignature=null;
   state.activePriceSignature=null;
   state.inFlightPriceSignature=null;
   state.controller?.abort();state.controller=null;
   state.intent.value='';state.paymentRate.value='';state.paymentOccupancy.value='';
   delete state.panel.dataset.priceScope;
   state.output.textContent=t('calculating');
   schedule(form);
  }
 };
 window.addEventListener('visitor-market:changed',refreshMarketQuotes);
 document.addEventListener('visitor-preferences:saved',refreshMarketQuotes);
 const refreshFromRateQuery=()=>{for(const form of forms)schedule(form);};
 document.addEventListener('mad4b-rate-query-results-updated',refreshFromRateQuery);
 document.addEventListener('mad4b:date-intent-applied',()=>{
  for(const [form,state] of states.entries()){
   delete form.dataset.mad4bDatePending;
   if(state){state.sourceDate='';state.sourceContext=null;}
   if(typeof schedule==='function')schedule(form);
  }
  if(typeof refreshFromRateQuery==='function')refreshFromRateQuery();
 });
 const observedRateRegions=new WeakSet();
 const watchRateRegions=()=>{
  if(typeof MutationObserver!=='function'||typeof document.querySelectorAll!=='function')return;
  for(const region of document.querySelectorAll(rateCardSelector)){
   if(observedRateRegions.has(region))continue;
   observedRateRegions.add(region);
   new MutationObserver(refreshFromRateQuery).observe(region,{childList:true,subtree:true});
  }
 };
 watchRateRegions();
 initialize();
 new MutationObserver(()=>initialize()).observe(document.body,{subtree:true,childList:true});
 const autoEnrichVisibleRateWidgets=()=>{
  try{
   const grids=[...document.querySelectorAll('.jet-listing-grid__items.jet-listing-grid--46402[data-queried-id$="|WP_Post"]')];
   if(!grids.length)return;
   const firstForm=[...forms][0]||null;
   const anyState=firstForm?states.get(firstForm):null;
   const dispCur=stayCurrency();
   const adultsNum=stayAdults();
   for(const grid of grids){
    const raw=String(grid.getAttribute('data-queried-id')||'');
    const rId=Number(raw.split('|')[0]||0);
    if(!rId)continue;
    const key=stayKey(rId,adultsNum,dispCur);
    if(grid.dataset.mad4bAccKey===key&&grid.querySelector('.mad4b-hotel-acc-bar')&&!grid.querySelector('.mad4b-hotel-acc-bar:not([data-mad4b-acc-key="'+key+'"])'))continue;
    grid.dataset.mad4bAccKey=key;
    stayData(rId,adultsNum,dispCur)
     .then(data=>{
      if(!grid.isConnected||grid.dataset.mad4bAccKey!==key||stayCurrency()!==dispCur||stayAdults()!==adultsNum)return;
      if(!data||!Array.isArray(data.items)){delete grid.dataset.mad4bAccKey;return;}
      /* Accommodation Stages box now renders natively via SSR shortcode inside Template #25183 (Important Links -> Accomodation) */
      const byId=new Map(data.items.map(it=>[String(it.property_id),it]));
      const byName=new Map(data.items.map(it=>[String(it.name||'').trim().toLowerCase(),it]));
      const fmtAmt=(val,cur)=>{try{return new Intl.NumberFormat(language==='ar'?'ar-EG':'en-US',{style:'currency',currency:cur||dispCur}).format(Number(val));}catch(_){return String(val)+' '+(cur||dispCur);}};
      const cards=[...grid.querySelectorAll('.jet-listing-grid__item')];
      for(const card of cards){
       const prevBar=card.querySelector('.mad4b-hotel-acc-bar');const prevPanel=card.querySelector('.mad4b-hotel-acc-panel');if(prevBar){if(prevBar.dataset.mad4bAccKey===key)continue;prevBar.remove();if(prevPanel)prevPanel.remove();}
       const postId=card.dataset?card.dataset.postId:'';
       const txt=(card.textContent||'').replace(/\s+/g,' ').trim().toLowerCase();
       let item=(postId&&byId.get(String(postId)))||byName.get(txt);
       if(!item){for(const [nm,it] of byName.entries()){if(nm&&txt.includes(nm)){item=it;break;}}}
       if(!item)continue;
       if(card.closest('.mad4b-property-units-disclosure,.jet-listing-grid--70099,.mad4b-rate-unit-original-style'))continue;
       if(card.querySelector(':scope > .mad4b-hotel-acc-bar')||card.querySelector('.mad4b-hotel-acc-bar'))continue;
       card.classList.add('mad4b-hotel-acc-card');
       const bar=document.createElement('div');bar.className='mad4b-hotel-acc-bar';
       const meta=document.createElement('div');meta.className='mad4b-hotel-acc-meta';
       const badge=document.createElement('span');
       const dv=item.delta_selling;
       const hasDelta=(dv!==null&&dv!==''&&dv!==undefined&&Number.isFinite(Number(dv)));
       const _n2=item.delta_nights||1,_a2=item.delta_adults||adultsNum||2;
       const _basis2=language==='ar'?'تقديري للمجموعة':'est. / group';
       if(hasDelta&&Number(dv)===0){
        badge.className='mad4b-hotel-delta-badge';
        badge.textContent=language==='ar'?(item.is_lowest?'الأقل تقديريًا':'الأساسي (تقديري)'):(item.is_lowest?'Lowest est.':'Base est.');
        badge.title=(language==='ar'?'فرق السعر مقارنة بأقل تقدير مزدوج · ':'Estimate diff vs lowest double · ')+_n2+(language==='ar'?' ليالٍ · ':' nights · ')+_a2+(language==='ar'?' بالغين · يخضع للتأكيد':' adults · subject to confirmation');
       }else if(hasDelta){
        const num=Number(dv);
        badge.className='mad4b-hotel-delta-badge '+(num>0?'is-plus':'is-minus');
        badge.textContent=(num>0?'+':'')+fmtAmt(num,item.currency||dispCur)+' · '+_basis2;
        badge.title=(language==='ar'?'فرق السعر التقديري مقارنة بأقل خيار · ':'Estimated diff vs lowest option · ')+_n2+(language==='ar'?' ليالٍ · ':' nights · ')+_a2+(language==='ar'?' بالغين · يخضع للتأكيد':' adults · subject to confirmation');
       }else{
        badge.className='mad4b-hotel-delta-badge is-missing';
        badge.textContent=language==='ar'?'السعر عند الطلب':'Price on request';
       }
       meta.append(badge);
       if(item.stars){
        const star=document.createElement('span');star.className='mad4b-hotel-star-tag';
        star.textContent=String(item.stars);meta.append(star);
       }
       bar.append(meta);
       const hasDetails=(Array.isArray(item.units)&&item.units.length>0)||(Array.isArray(item.meals)&&item.meals.length>0);
       let panel=null;
       if(hasDetails){
        const toggle=document.createElement('button');
        toggle.type='button';toggle.className='mad4b-hotel-acc-toggle';
        toggle.setAttribute('aria-expanded','false');
        const gLabel=language==='ar'?(item.unit_group_label_ar||item.unit_group_label||'Rooms'):(item.unit_group_label||'Rooms');
        const lblTxt=gLabel+(item.meals?.length?(language==='ar'?' والوجبات':' & Meals'):'');
        const chev=document.createElement('span');chev.className='mad4b-hotel-acc-chevron';chev.textContent='▸';
        const lbl=document.createElement('span');lbl.textContent=lblTxt;
        toggle.append(chev,lbl);
        panel=document.createElement('div');panel.className='mad4b-hotel-acc-panel';panel.hidden=true;
        if(item.units?.length){
         const t=document.createElement('div');t.className='mad4b-hotel-acc-section-title';t.textContent=gLabel;panel.append(t);
         const ugrid=document.createElement('div');ugrid.className='mad4b-hotel-acc-grid';
         for(const u of item.units){
          const uc=document.createElement('div');uc.className='mad4b-hotel-acc-unit';
          const un=document.createElement('span');un.className='mad4b-hotel-acc-unit-name';un.textContent=u.label;
          const up=document.createElement('span');up.className='mad4b-hotel-acc-unit-price';up.textContent=fmtAmt(u.amount,u.currency||dispCur);
          uc.append(un,up);ugrid.append(uc);
         }
         panel.append(ugrid);
        }
        if(item.meals?.length){
         const mrow=document.createElement('div');mrow.className='mad4b-hotel-acc-meals';
         for(const m of item.meals){
          const mp=document.createElement('span');mp.className='mad4b-hotel-acc-meal-pill';
          mp.textContent=(language==='ar'?'الوجبات: ':'Meal: ')+m;mrow.append(mp);
         }
         panel.append(mrow);
        }
        toggle.addEventListener('click',ev=>{
         ev.preventDefault();ev.stopPropagation();
         const open=panel.hidden;panel.hidden=!open;toggle.setAttribute('aria-expanded',open?'true':'false');
        });
        bar.append(toggle);
       }
       bar.dataset.mad4bAccCur = dispCur;bar.dataset.mad4bAccKey=key;
       card.append(bar);
       if(panel)card.append(panel);
      }
     })
     .catch(()=>{if(grid.dataset.mad4bAccKey===key)delete grid.dataset.mad4bAccKey;});
   }
  }catch(e){if(window.console&&console.warn)console.warn('MAD4B autoEnrichVisibleRateWidgets:',e);}
 };
 let stayTimer;
 const scheduleStayRefresh=e=>{
  if(!e.target.matches?.('.pricing-currency-select,[name="no_of_adults"]'))return;
  clearTimeout(stayTimer);
  stayTimer=setTimeout(autoEnrichVisibleRateWidgets,180);
 };
 document.addEventListener('input',scheduleStayRefresh,true);
 document.addEventListener('change',scheduleStayRefresh,true);
 window.addEventListener('pageshow',e=>{if(e.persisted)autoEnrichVisibleRateWidgets()});
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',autoEnrichVisibleRateWidgets);
 else autoEnrichVisibleRateWidgets();
 document.addEventListener('mad4b-rate-query-results-updated',()=>setTimeout(autoEnrichVisibleRateWidgets,120));
 window.SharedPresentationFluentQuoteV1=Object.freeze({version:'1.0.0',readOnly:true,getPayload:selected,enrichWidgets:autoEnrichVisibleRateWidgets,shipPrices});
})();
