/* Native Fluent instances are rendered once by their original shortcode. */
(() => {
 'use strict';
 const semantic=['date','adults','children','infants','flex_to'];
 function control(form,name){if(typeof name!=='string'||!/^[A-Za-z][A-Za-z0-9_-]{0,119}$/.test(name))return null;const nodes=form.querySelectorAll('[name="'+name+'"]');return nodes.length===1&&['text','number','date'].includes(nodes[0].type)&&!nodes[0].disabled?nodes[0]:null;}
 function snapshot(form,b){const out={};if(form&&b)for(const k of semantic){const node=control(form,b.fields[k]);if(node)out[k]=node.value;}return out;}
 function apply(form,b,values){for(const k of semantic){if(!Object.hasOwn(values,k))continue;const node=control(form,b.fields[k]);if(!node||node.value===values[k])continue;const v=values[k];if(k==='date'||k==='flex_to'){if(node._flatpickr){if(!v){node._flatpickr.clear();continue;}if(!/^\d{4}-\d{2}-\d{2}$/.test(v))continue;node._flatpickr.setDate(v,true,'Y-m-d');continue;}if(node.type==='date'&&v&&!/^\d{4}-\d{2}-\d{2}$/.test(v))continue;}node.value=v;node.dispatchEvent(new Event('input',{bubbles:true}));node.dispatchEvent(new Event('change',{bubbles:true}));}}
 function bind(root){
  if(root.dataset.bankReady)return;
  let contexts;try{contexts=JSON.parse(root.dataset.mad4bRateFormBank);}catch(_){return;}
  if(!contexts?.['0']?.binding)return;
  const slots=new Map([...root.querySelectorAll('[data-rate-form-slot]')].map(el=>[Number(el.dataset.rateFormSlot),el]));
  const base=slots.get(contexts['0'].binding.formId);if(!base)return;
  const baseForm=base.querySelector('form[data-form_id]');if(!baseForm)return;
  const mountField=form=>{const a=form.querySelectorAll('[name="commerce_request_mount"]');return a.length===1?a[0]:null;};
  const baseMount=mountField(baseForm)?.value;if(!baseMount)return;
  let current=base,currentBinding=contexts['0'].binding,values={},lastRate=0;
  root.dataset.bankReady='1';
  function select(rate){
   if(!Number.isSafeInteger(rate)||rate<0)return;
   if(rate===lastRate)return;
   values={...values,...snapshot(current?.querySelector('form[data-form_id]'),currentBinding)};
   const ctx=contexts[String(rate)];const target=ctx?slots.get(ctx.binding.formId):null;
   const form=target?.querySelector('form[data-form_id]');const mount=form&&mountField(form);
   const valid=!!(form&&mount&&Number(form.getAttribute('data-form_id'))===ctx.binding.formId&&!form.classList.contains('fluentform_has_payment')&&(rate===0||ctx.mount?.rate_id===rate));
   for(const slot of slots.values()){
    const f=slot.querySelector('form[data-form_id]');
    if(f){for(const el of f.querySelectorAll('input[name="shared_tour_selection_v2"],input[name="shared_transport_preferences_v1"],input[name="mad4b_route_rate_id"],input[name="mad4b_route_occupancy"]'))el.value='';f.dispatchEvent(new CustomEvent('shared-presentation-native-form-context-changed',{bubbles:true}));}
    slot.hidden=true;slot.inert=true;delete slot.dataset.mad4bNativeBookingBinding;
   }
   current=null;currentBinding=null;lastRate=rate;
   const status=root.querySelector('[data-rate-form-status]');if(status)status.hidden=valid;
   if(!valid)return;
   target.dataset.mad4bNativeBookingBinding=JSON.stringify(ctx.binding);mount.value=rate===0?baseMount:JSON.stringify(ctx.mount);target.hidden=false;target.inert=false;
   current=target;currentBinding=ctx.binding;apply(form,currentBinding,values);
   document.dispatchEvent(new CustomEvent('shared-presentation-rehydration-requested'));
  }
  root.addEventListener('submit',e=>{if(!current||!current.contains(e.target)){e.preventDefault();e.stopImmediatePropagation();}},true);
  const update=()=>{const snap=window.SharedPresentationSelectionV1?.getSnapshot?.();if(snap&&Number(snap.tourId)===Number(root.dataset.tour))select(Number(snap.selectedRateId||0));};
  document.addEventListener('shared-presentation-selection-changed',update);update();
 }
 const init=()=>document.querySelectorAll('[data-mad4b-rate-form-bank]').forEach(bind);
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
 document.addEventListener('shared-presentation-rehydration-requested',init);
})();
