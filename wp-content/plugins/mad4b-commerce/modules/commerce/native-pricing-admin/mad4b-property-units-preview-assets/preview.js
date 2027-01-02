/**
 * Property -> Units presentation, using the original JetEngine Grid and
 * existing Elementor Property card. Preview data is isolated in memory.
 * No new Rate, Property relationship, booking field or pricing authority.
 */
(() => {
 'use strict';
 let scheduled=false;
 const asId=v=>/^[1-9][0-9]{0,11}$/.test(String(v??''))?Number(v):0;
 const lang=String(document.documentElement.lang||'en').split(/[-_]/)[0].toLowerCase();
 const copy={
  en:{title:'Cabin options',realTitle:'Rooms & Cabins',units:'units',sample:'sample layouts',
    note:'Illustrative cabin layouts only. The ship, cabin category and availability are confirmed with your travel specialist.'},
  ar:{title:'خيارات الكبائن',realTitle:'الغرف والكبائن',units:'وحدات',sample:'أمثلة للكبائن',
    note:'صور وتخطيطات توضيحية فقط. يتم تأكيد السفينة وفئة الكابينة والتوافر مع مسؤول الرحلة.'},
  es:{title:'Opciones de cabina',realTitle:'Habitaciones y cabinas',units:'unidades',sample:'ejemplos',
    note:'Distribuciones ilustrativas; categoría, barco y disponibilidad sujetos a confirmación.'},
  fr:{title:'Options de cabines',realTitle:'Chambres et cabines',units:'unités',sample:'exemples',
    note:'Cabines présentées à titre indicatif; catégorie et disponibilité à confirmer.'},
  de:{title:'Kabinenoptionen',realTitle:'Zimmer & Kabinen',units:'Einheiten',sample:'Beispiele',
    note:'Die Kabinen sind Beispiele; Schiff, Kategorie und Verfügbarkeit sind zu bestätigen.'},
  it:{title:'Opzioni cabine',realTitle:'Camere e cabine',units:'unità',sample:'esempi',
    note:'Disposizioni indicative; categoria, nave e disponibilità da confermare.'}
 };
 const t=copy[lang]||copy.en;
 const unitCfg=window.MAD4BUnitPreviewConfig||{};
 const nativeClass=unitCfg.nativeSelector||'.mad4b-unit-host';
 const gridClass=unitCfg.gridSelector||'.mad4b-unit-grid';
 function nestDemoInActualProperty(){
  const sample=document.getElementById('mad4b-staging-units-sample');
  if(!sample)return;
  const rateId=asId(sample.dataset.mad4bTargetRate);
  const propertyId=asId(sample.dataset.mad4bTargetProperty);
  const sourceProperty=asId(sample.dataset.mad4bQaProperty);
  if(rateId!==61070||propertyId!==35964||sourceProperty!==66998)return;
  const rate=document.querySelector('.jet-listing-dynamic-post-'+rateId);
  const list=rate?.querySelector('.booking-choice-list');
  let plan;try{plan=JSON.parse(list?.dataset.bookingChoicePlan||'null');}catch(_){}
  if(!plan?.stages?.some(stage=>(stage.properties||[]).map(Number).includes(propertyId)))return;
  const property=list?.querySelector(
   '.jet-listing-grid__item[data-post-id="'+propertyId+'"] .booking-choice-item');
  const host=property?.querySelector(nativeClass);
  const sourceGrid=sample.querySelector(nativeClass+' '+gridClass);
  if(!host||!sourceGrid||!sourceGrid.querySelector('.jet-listing-grid__item[data-post-id]'))return;
  if(host.querySelector('.jet-listing-grid__item[data-post-id]')){
   // Real authored Units take precedence. A demo can never overwrite them.
   sample.remove();return;
  }
  host.dataset.mad4bUnitPreview='1';
  host.dataset.mad4bPreviewSourceProperty=String(sourceProperty);
  host.dataset.mad4bPreviewDisplayProperty=String(propertyId);
  host.dataset.mad4bPreviewRate=String(rateId);
  host.replaceChildren(sourceGrid);
  host.hidden=false;
  const note=document.createElement('p');
  note.className='mad4b-cabin-preview-note';
  note.textContent=t.note;
  host.prepend(note);
  sample.remove();
  document.dispatchEvent(new CustomEvent('mad4b-unit-preview-nested',{
    detail:{rateId,propertyId,previewOnly:true,bookingAuthorized:false}
  }));
 }
 function adapt(){
  nestDemoInActualProperty();
  document.querySelectorAll(nativeClass).forEach(host=>{
   const firstGrid=host.querySelector(gridClass+' .jet-listing-grid__items');
   const units=firstGrid?[...firstGrid.children].filter(el=>
    el.classList.contains('jet-listing-grid__item')&&asId(el.dataset.postId)):[];
   if(!units.length){host.hidden=true;return;}
   host.hidden=false;
   let details=host.querySelector('.mad4b-property-units-disclosure');
   if(details)return;
   const preview=host.dataset.mad4bUnitPreview==='1';
   const existing=[...host.childNodes].filter(node=>node.nodeType!==1||
    !node.classList?.contains('mad4b-cabin-preview-note'));
   details=document.createElement('details');
   details.className='mad4b-property-units-disclosure';
   details.open=preview;
   const summary=document.createElement('summary');
   summary.className='mad4b-property-units-summary';
   const label=document.createElement('span');label.textContent=preview?t.title:t.realTitle;
   const count=document.createElement('span');count.className='mad4b-property-units-count';
   count.textContent=String(units.length)+' '+(preview?t.sample:t.units);
   summary.append(label,count);
   const body=document.createElement('div');body.className='mad4b-property-units-body';
   existing.forEach(node=>body.append(node));
   details.append(summary,body);host.prepend(details);
   host.addEventListener('click',ev=>{if(ev.target.closest?.('.jet-listing-grid__slider-icon,.swiper-button-next,.swiper-button-prev'))ev.stopPropagation();});
   details.addEventListener('toggle',()=>{
    if(!details.open)return;
    requestAnimationFrame(()=>{
     host.querySelectorAll('.swiper,.swiper-container').forEach(el=>{
      const slider=el.swiper;
      if(!slider||typeof slider.update!=='function')return;
      slider.params.autoHeight=true;
      slider.update();
      if(typeof slider.updateAutoHeight==='function')slider.updateAutoHeight(0);
      if(!el.dataset.mad4bRateUnitHeightBound&&typeof slider.on==='function'){
       const sync=()=>{if(typeof slider.updateAutoHeight==='function')slider.updateAutoHeight(120);};
       slider.on('slideChangeTransitionEnd',sync);
       slider.on('breakpoint',sync);
       slider.on('slidesLengthChange',sync);
       const wrap=el.querySelector('.swiper-wrapper');
       if(wrap&&typeof ResizeObserver==='function'){
        const ro=new ResizeObserver(()=>requestAnimationFrame(sync));
        wrap.querySelectorAll('.swiper-slide').forEach(s=>ro.observe(s));
       }
       if(wrap&&typeof MutationObserver==='function'){
        const mo=new MutationObserver(()=>requestAnimationFrame(sync));
        mo.observe(wrap,{childList:true,subtree:true,characterData:true});
       }
       el.dataset.mad4bRateUnitHeightBound='1';
      }
     });
    });
   });
  });
 }
 function schedule(){
  if(scheduled)return;
  scheduled=true;
  requestAnimationFrame(()=>{scheduled=false;adapt();});
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',schedule,{once:true});
 else schedule();
 document.addEventListener('jet-filter-content-rendered',schedule);
 document.addEventListener('jet-engine/listing-grid/after-load-more',schedule);
 document.addEventListener('jet-engine/listing-grid/after-lazy-load',schedule);
 document.addEventListener('elementor/popup/show',schedule);
 const observer=new MutationObserver(records=>{
  if(records.some(r=>[...r.addedNodes].some(n=>n.nodeType===1&&
   (n.matches?.(nativeClass+',.jet-listing-dynamic-post-61070,#mad4b-staging-units-sample')||
    n.querySelector?.(nativeClass+',.jet-listing-dynamic-post-61070,#mad4b-staging-units-sample')))))schedule();
 });
 if(document.body)observer.observe(document.body,{childList:true,subtree:true});
 else document.addEventListener('DOMContentLoaded',()=>
  observer.observe(document.body,{childList:true,subtree:true}),{once:true});
})();
