/** Scoped, keyboard-accessible native Tour-Single quick preview; never a card-selection event. */
(()=>{'use strict';
 if(window.__mad4bExtraQuickPreviewV1)return;
 window.__mad4bExtraQuickPreviewV1=true;
 let dialog=null,trigger=null,frame=null,currentExtra=0,currentParent=0,committing=false;
 let currentKind='extra',currentTransport=0,currentTransportGroup='';
 let currentUnit=0,currentUnitProperty=0,currentUnitRate=0;
 const transportRequestType='mad4b-transport-preview-select-request';
 const transportResultType='mad4b-transport-preview-select-result';
 const transportStateType='mad4b-transport-preview-state';
 function close(){
   if(dialog?.open)dialog.close();
 }
 function clear(closed=dialog){
   // A delayed close event for a previous modal must not clear its replacement.
   if(!dialog||closed!==dialog)return;
   frame?.removeAttribute('src');
   dialog.remove();dialog=null;frame=null;
   try{trigger?.focus({preventScroll:true});}catch(_){/* focus target may have been re-rendered */}
   trigger=null;currentExtra=0;currentParent=0;committing=false;
   currentKind='extra';currentTransport=0;currentTransportGroup='';currentUnit=0;currentUnitProperty=0;currentUnitRate=0;
 }
 function replacePreview(){
   if(!dialog)return;
   const previous=dialog;
   close();
   clear(previous);
 }
 // Wait for useful, same-origin native content, not for every image or asset.
 function previewDocumentState(iframe,kind,loaded){
   try{
     const doc=iframe.contentDocument;
     if(!doc)return loaded?'error':'loading';
     if(doc.URL==='about:blank')return 'loading';
     const expected=new URL(iframe.src,location.href),actual=new URL(doc.URL,location.href);
     if(actual.origin!==location.origin)return 'error';
     const key=kind==='transport'?'mad4b_transport_quickview':kind==='unit'?'mad4b_unit_quickview':'mad4b_extra_quickview';
     if(actual.searchParams.get(key)!=='1')return loaded?'error':'loading';
     // Preserve the exact request's parent, component and any editor nonce.
     for(const [name,value] of expected.searchParams){
       if(name.startsWith('mad4b_')&&actual.searchParams.get(name)!==value)
         return loaded?'error':'loading';
     }
     if(doc.readyState==='loading'||!doc.body)return 'loading';
     if(doc.body.classList.contains('error404')||doc.querySelector('#error-page'))return 'error';
     if(kind!=='unit' && !doc.body.classList.contains(kind==='transport'?'mad4b-transport-quickview-frame':'mad4b-extra-quickview-frame'))
       return loaded?'error':'loading';
     return doc.body.childElementCount>0?'ready':loaded?'error':'loading';
   }catch(_){return loaded?'error':'loading';}
 }
 function create(kind='extra'){
   const d=document.createElement('dialog');d.className='mad4b-extra-quick-preview-dialog';
   d.setAttribute('aria-label',kind==='transport'?'Transport quick preview':kind==='unit'?'Room quick preview':'Optional experience quick preview');
   const wrap=document.createElement('div');wrap.className='mad4b-extra-quick-preview-shell';
   const header=document.createElement('header');header.className='mad4b-extra-quick-preview-toolbar';
   const title=document.createElement('strong');title.textContent=kind==='transport'?'Transportation':kind==='unit'?'Room & Cabin':'Optional experience';
   const back=document.createElement('small');back.textContent='Explore details without leaving your tour';
   const exit=document.createElement('button');exit.type='button';exit.className='mad4b-extra-quick-preview-close';exit.textContent='Close';exit.setAttribute('aria-label','Close quick preview');
   header.append(title,back,exit);
   const iframe=document.createElement('iframe');iframe.title=kind==='transport'
     ?'Transport details (original Elementor Single template)'
     :kind==='unit'?'Room details (original JetEngine Unit Listing)'
     :'Optional experience details (original Tour Single template)';
   iframe.className='mad4b-extra-quick-preview-frame';iframe.loading='eager';iframe.referrerPolicy='same-origin';
   // No allow-forms: a preview cannot submit the embedded quote/payment form.
   iframe.setAttribute('sandbox','allow-scripts allow-same-origin');
   // Transportation and Activities both own their CTA inside the original
   // Elementor Single iframe, not in a second footer outside that template.
   const status=document.createElement('div');status.className='mad4b-extra-quick-preview-status';
   status.setAttribute('role','status');status.setAttribute('aria-live','polite');
   status.textContent='Loading preview…';iframe.hidden=true;d.setAttribute('aria-busy','true');
   let timer=null;
   function observe(loaded=false){
     if(timer!==null){window.clearTimeout(timer);timer=null;}
     if(dialog!==d||!d.open)return;
     const state=previewDocumentState(iframe,kind,loaded);
     d.dataset.previewState=state;
     d.setAttribute('aria-busy',String(state==='loading'));
     iframe.hidden=state!=='ready';
     status.hidden=state==='ready';
     if(state==='error')status.textContent='Preview could not load. Close and try again.';
     else if(state==='loading'){status.textContent='Loading preview…';timer=window.setTimeout(()=>observe(false),150);}
     else sendTransportState();
   }
   iframe.addEventListener('load',()=>observe(true));
   wrap.append(header,status,iframe);d.append(wrap);
   exit.addEventListener('click',close);
   d.addEventListener('close',()=>{if(timer!==null)window.clearTimeout(timer);clear(d);});
   d.addEventListener('click',e=>{if(e.target===d)close();});
   document.body.append(d);
   dialog=d;frame=iframe;return {d,title,iframe,open(url){iframe.src=url;d.showModal();observe(false);}};
 }
 // Transport choices are tour-scoped native preferences, even when a Tour
 // has no Rate. Verify in both the shared selection broker and the original
 // Form #6 projection before closing the same native Quick View dialog.
 function transportSelected(){
   const snapshot=window.SharedPresentationSelectionV1?.getSnapshot?.();
   return Number(snapshot?.tourId)===currentParent&&
     Array.isArray(snapshot.transportIntent?.[currentTransportGroup])&&
     snapshot.transportIntent[currentTransportGroup].some(id=>Number(id)===currentTransport);
 }
 function transportInForm(){
   const projected=window.SharedPresentationFormProjectionV1?.getAll?.();
   if(!Array.isArray(projected)||!projected.length)return false;
   return projected.some(view=>Number(view?.tourId)===currentParent&&
     view.components?.some(c=>c.kind==='transport'&&
       c.groupKey===currentTransportGroup&&
       c.optionIds?.some(id=>Number(id)===currentTransport)));
 }
 function originalTransportButton(){
   const card=trigger?.closest?.('.jet-listing-grid__item[data-post-id]');
   if(!card||Number(card.dataset.postId)!==currentTransport)return null;
   return card.querySelector('.mad4b-transport-select-button .elementor-button');
 }
 function sendTransportState(){
   if(!dialog?.open||!frame?.contentWindow||currentKind!=='transport')return;
   const native=originalTransportButton();
   frame.contentWindow.postMessage({
     type:transportStateType,transportId:currentTransport,
     parentTourId:currentParent,groupKey:currentTransportGroup,
     selected:transportSelected(),
     included:!!native?.classList?.contains('is-included'),
     disabled:!native||native.getAttribute('aria-disabled')==='true',
     labels:window.MAD4BTransportSelectLabelsV1||{}
   },location.origin);
 }
 async function commitTransport(){
   if(!dialog?.open||currentKind!=='transport'||committing)return false;
   const native=originalTransportButton();
   if(!native||native.getAttribute('aria-disabled')==='true')return false;
   const next=!transportSelected();
   if(!window.SharedPresentationSelectionV1||!window.SharedPresentationFormProjectionV1||
     !document.querySelector('form.fluent_form_6,form#fluentform_6'))return false;
   committing=true;
   try{
     native.click(); // Existing Elementor card Select/Remove is the only owner
     await Promise.resolve();
     // Both the shared Tour intent and the actual Form #6 projection must
     // reflect the intended action before the iframe/dialog can be closed.
     if(dialog?.open&&transportSelected()===next&&transportInForm()===next){
       close();return true;
     }
     return false;
   }catch(_){return false;}
   finally{committing=false;sendTransportState();}
 }
 document.addEventListener('shared-presentation-selection-changed',sendTransportState);
 // A frame request is never treated as a booking command. The parent
 // clicks the original, source-owned Select extra control, then verifies
 // that the existing Fluent Form 6 projection actually contains the ID.
 const galleryStateType='mad4b-extra-preview-gallery-state';
 const requestType='mad4b-extra-preview-select-request';
 const resultType='mad4b-extra-preview-select-result';
 function confirmInForm(cfg,id){
   const forms=[...document.querySelectorAll('form.fluent_form_6,form#fluentform_6')];
   return forms.some(form=>{
     const input=[...form.querySelectorAll('input[name]')]
       .find(el=>el.name===cfg.field);
     if(!input)return false;
     try{
       const obj=JSON.parse(input.value);
       return Number(obj.tour_id)===cfg.tourId &&
         Array.isArray(obj.extra_ids) && obj.extra_ids.includes(id);
     }catch(_){return false;}
   });
 }
 function respond(ok){
   frame?.contentWindow?.postMessage({
     type:resultType,ok,extraTourId:currentExtra,parentTourId:currentParent
   },location.origin);
 }
 window.addEventListener('message',async event=>{
   if(!dialog?.open||!frame||event.source!==frame.contentWindow||
      event.origin!==location.origin||committing)return;
   if(event.data?.type===galleryStateType){
     if(currentKind==='extra')dialog.classList.toggle('mad4b-extra-quick-preview-gallery-active',event.data.open===true);
     return;
   }
   if(event.data?.type===transportRequestType){
     if(currentKind!=='transport'||Number(event.data.transportId)!==currentTransport||
        Number(event.data.parentTourId)!==currentParent||
        event.data.groupKey!==currentTransportGroup)return;
     const requestedTransport=currentTransport,requestedParent=currentParent;
     const ok=await commitTransport();
     if(!ok&&dialog?.open&&frame?.contentWindow)
       frame.contentWindow.postMessage({type:transportResultType,ok:false,
         transportId:requestedTransport,parentTourId:requestedParent},location.origin);
     return;
   }
   if(currentKind!=='extra'||event.data?.type!==requestType)return;
   if(event.data.extraTourId!==currentExtra ||
      event.data.parentTourId!==currentParent)return;
   committing=true;
   try{
     const cfg=window.MAD4BExtraForm6ConfigV1;
     if(!cfg||!window.__mad4bExtraForm6Bound||cfg.formId!==6||
        cfg.tourId!==currentParent||!Array.isArray(cfg.allowed)||
        !cfg.allowed.some(item=>Number(item.id)===currentExtra)||
        !document.querySelector('form.fluent_form_6,form#fluentform_6')){
       respond(false);return;
     }
     const groups=[...document.querySelectorAll(
       '.shared-extra-feature-carousel [data-extra-actions][data-parent-tour]')];
     const group=groups.find(g=>g.dataset.extraActions===String(currentExtra)&&
       g.dataset.parentTour===String(currentParent));
     const select=group?.querySelector('[data-extra-select]');
     if(!select){respond(false);return;}
     if(!confirmInForm(cfg,currentExtra)&&!select.hidden)select.click();
     await Promise.resolve();
     if(dialog?.open && confirmInForm(cfg,currentExtra)){close();return;}
     respond(false);
   }catch(_){respond(false);}
   finally{committing=false;}
 });
 document.addEventListener('click',event=>{
   // Same <dialog>, iframe, focus handling and CSS as Optional Experiences.
   // The trigger is an Elementor Button inside the original Transport Listing.
   const transportLink=event.target.closest?.(
     '.booking-component-list a[data-mad4b-transport-preview-url]');
   if(transportLink&&!event.ctrlKey&&!event.metaKey&&!event.altKey&&!event.shiftKey
     &&event.button===0){
     let url;
     try{url=new URL(transportLink.dataset.mad4bTransportPreviewUrl,location.href);}
     catch(_){return;}
     if(url.origin!==location.origin||url.protocol!==location.protocol||
       url.searchParams.get('mad4b_transport_quickview')!=='1')return;
     const parent=Number(transportLink.dataset.mad4bTransportPreviewParent||0);
     const id=Number(transportLink.dataset.mad4bTransportPreviewId||0);
     const group=transportLink.dataset.mad4bTransportPreviewGroup||'';
     if(!Number.isSafeInteger(id)||id<=0||!Number.isSafeInteger(parent)||parent<=0||
       !/^transport-(vehicles|train|air)$/.test(group))return;
     event.preventDefault();event.stopPropagation();
     replacePreview();
     trigger=transportLink;currentKind='transport';currentTransport=id;
     currentTransportGroup=group;currentParent=parent;
     const active=create('transport');
     const card=transportLink.closest('.jet-listing-grid__item[data-post-id]');
     const name=card?.querySelector('.elementor-heading-title, .jet-listing-dynamic-field__content')?.textContent;
     if(name?.trim())active.title.textContent=name.trim().slice(0,130);
     active.open(url.href);
     sendTransportState();return;
   }
   let button=event.target.closest?.('.shared-extra-feature-carousel [data-mad4b-extra-preview-url]');
   let focusSource=button;
   // The original card's image/title links open the same preview. Only
   // hijack the extra tour permalink; never destination/filter links or
   // modified/new-tab clicks, and never the Select/Remove controls.
   if(!button && !event.defaultPrevented && event.button===0 &&
      !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey){
     const link=event.target.closest?.('.shared-extra-feature-carousel .jet-listing-grid__item a[href]');
     const card=link?.closest('.jet-listing-grid__item');
     const candidate=card?.querySelector('button.mad4b-extra-preview-open[data-mad4b-extra-preview-url]');
     if(link && candidate && link.getAttribute('target')!=='_blank'){
       try {
         const dest=new URL(link.getAttribute('href'),location.href);
         const extra=new URL(candidate.getAttribute('data-mad4b-extra-preview-url'),location.href);
         if(dest.origin===location.origin && dest.pathname===extra.pathname){
           button=candidate;focusSource=link;
         }
       } catch(_){/* invalid link: keep native navigation */}
     }
   }
   if(!button || button.tagName!=='BUTTON' || button.disabled)return;
   const raw=button.getAttribute('data-mad4b-extra-preview-url');if(!raw)return;
   let url;try{url=new URL(raw,location.href);}catch(_){return;}
   if(url.origin!==location.origin||url.protocol!==location.protocol||url.searchParams.get('mad4b_extra_quickview')!=='1')return;
   event.preventDefault();event.stopPropagation();
   replacePreview();
   trigger=focusSource;
   const active=create();
   const card=button.closest('.jet-listing-grid__item');
   const native=card?.querySelector('[data-extra-actions][data-parent-tour]');
   currentExtra=Number(button.getAttribute('data-mad4b-extra-preview')||0);
   currentParent=Number(native?.dataset.parentTour||0);
   // Use the source-owned translated tour title, never a listing badge.
   const name=button.getAttribute('data-mad4b-extra-preview-title');
   if(name?.trim())active.title.textContent=name.trim().slice(0,130);
   active.open(url.href);
 },true);
 // Reuse this same original Quick View dialog/iframe for the native Unit Listing.
 document.addEventListener('mad4b-unit-quickview-open',event=>{
   const d=event.detail||{};
   const safe=v=>Number.isSafeInteger(Number(v))&&Number(v)>=0;
   if(!d.trigger||!d.trigger.isConnected||!safe(d.tourId)||
     !safe(d.rateId)||!safe(d.propertyId)||!safe(d.unitId)||
     !Number(d.tourId)||!Number(d.propertyId)||!Number(d.unitId))return;
   let url;
   try{url=new URL(String(d.url||''),location.href);}catch(_){return;}
   if(url.origin!==location.origin||url.protocol!==location.protocol||
     url.searchParams.get('mad4b_unit_quickview')!=='1')return;
   replacePreview();
   trigger=d.trigger;currentKind='unit';currentParent=Number(d.tourId);
   currentUnit=Number(d.unitId);currentUnitProperty=Number(d.propertyId);
   currentUnitRate=Number(d.rateId);
   const active=create('unit');
   active.title.textContent=String(d.title||'Room & Cabin').slice(0,130);
   active.open(url.href);
 });
 window.addEventListener('message',event=>{
   if(!dialog?.open||currentKind!=='unit'||!frame||event.source!==frame.contentWindow||
     event.origin!==location.origin||event.data?.type!=='mad4b-unit-preview-select-request'||committing)return;
   const d=event.data;
   if(Number(d.tourId)!==currentParent||Number(d.rateId)!==currentUnitRate||
     Number(d.propertyId)!==currentUnitProperty||Number(d.unitId)!==currentUnit)return;
   const result=window.MAD4BRateUnitChoices?.choose?.({
    tourId:currentParent,rateId:currentUnitRate,
    propertyId:currentUnitProperty,unitId:currentUnit,source:'quickview'
   })||{ok:false,message:'Room selection is currently unavailable'};
   if(result.ok){close();return;}
   frame.contentWindow?.postMessage({
     type:'mad4b-unit-preview-select-result',ok:false,unitId:currentUnit,
     message:String(result.message||'Choose the Rate and hotel before selecting a room')
   },location.origin);
 });
})();
