(()=>{
'use strict';
let manual=false;
const choices=new Map();
document.addEventListener('reset',()=>{manual=false;choices.clear();picked=[]},true);
function cheapest(list,c,f){
 const result=window.SharedPresentationFluentQuoteV1?.shipPrices?.(c.rate);
 if(!result)return 0;
 const selectedTier=document.querySelector('[data-mad4b-rate-id="'+c.rate+'"][data-mad4b-rate-tier][aria-pressed="true"]')?.dataset.mad4bRateTier;
 const occ=selectedTier||result.occupancy||f.querySelector('.shared-pricing-basis-select')?.value;
 if(!['single','double','triple'].includes(occ))return 0;
 let lowest=Infinity, choice=0;
 for(const title of list.querySelectorAll('.mad4b-choice-title')){
  const id=Number(title.closest('[data-post-id]')?.dataset.postId);
  const price=result.prices.get(id)?.[occ];
  if(c.ids.includes(id)&&price>0&&price<lowest){lowest=price;choice=id}
 }
 return choice;
}
let rate=0, picked=[], lastRate=0, queued=false;
const form=()=>document.querySelector('form#fluentform_6');
const current=()=>Number(window.SharedPresentationSelectionV1?.getSnapshot?.()?.selectedRateId||form()?.elements.tour_rate_id?.value||0);
const config=el=>JSON.parse(el.dataset.vesselConfig);
function capacity(f,c){
 if(c.mode==='single')return 1;
 let mix={};
 try{mix=JSON.parse(f.elements.mad4b_room_mix_json?.value||'{}')}catch{}
 const adults=Number(f.elements.no_of_adults?.value), couples=Number(f.elements.no_of_couples?.value||0);
 if(mix.adults!==adults||mix.couples!==couples)return 1;
 return Math.max(1,Math.min(adults-couples,mix.single_rooms+mix.double_rooms+mix.triple_rooms||1));
}
function sync(){
 const f=form();if(!f)return;
 const selected=current();
 const lists=[...document.querySelectorAll('[data-vessel-config]')];
 if(selected!==lastRate&&selected!==rate){rate=0;picked=[];manual=false}
 lastRate=selected;
 const listForRate=lists.find(l=>config(l).rate===selected);
 if(selected&&listForRate&&!manual&&choices.has(selected)){
  const previous=choices.get(selected);
  picked=previous.filter(id=>config(listForRate).ids.includes(id));
  manual=!previous.length||!!picked.length;
  rate=selected;
 }
 if(selected&&listForRate&&!manual){
  const c=config(listForRate);
  let id=c.policy==='lowest'?cheapest(listForRate,c,f):0;
  if(c.policy==='priority'||c.policy==='stars'){
   id=c.ids.filter(i=>c.policy==='priority'||c.rank[i]>0).sort((a,b)=>c.rank[b]-c.rank[a])[0]||0;
  }
  rate=selected;
  picked=id?[id]:[];
 }
 if(rate&&!lists.some(l=>config(l).rate===rate)){rate=0;picked=[];manual=false}
 let info, names=[];
 for(const list of lists){
  const c=config(list), n=capacity(f,c);
  if(rate===c.rate){picked=picked.filter(id=>c.ids.includes(id)).slice(0,n); info=c}
  for(const title of list.querySelectorAll('.mad4b-choice-title')){
   const card=title.closest('[data-post-id]'), id=Number(card?.dataset.postId);
   if(!c.ids.includes(id))continue;
   let button=title.nextElementSibling;
   if(!button?.matches('button[data-vessel]')){
    button=document.createElement('button');button.type='button';button.dataset.vessel=id;
    button.style.cssText='align-self:flex-start;margin:8px 0 6px;padding:.5em 1.05em;border-radius:8px;border:1px solid var(--e-global-color-primary,#164a53);cursor:pointer;font-size:13.5px;font-weight:600;line-height:1.4;transition:background-color .15s ease,color .15s ease';
    title.after(button);
   }
   const active=rate===c.rate&&picked.includes(id);
   const copy=c.words?.[c.kinds?.[id]]||c.words?.stay;
   const label=active?((manual||c.policy!=='lowest')?(copy?.remove||'Selected · Remove'):(copy?.lowest||'Lowest price selected · Remove')):(copy?.choose||'Choose this accommodation');
   if(button.textContent!==label)button.textContent=label;
   if(button.getAttribute('aria-pressed')!==String(active)){
   button.style.backgroundColor=active?'var(--e-global-color-primary,#164a53)':'#fff';
   button.style.color=active?'#fff':'var(--e-global-color-primary,#164a53)';
   button.setAttribute('aria-pressed',String(active));
   }
   const accessible=label+' · '+title.textContent.trim();
   if(button.getAttribute('aria-label')!==accessible)button.setAttribute('aria-label',accessible);
   const disabled=!active&&rate===c.rate&&n>1&&picked.length>=n;
   if(button.disabled!==disabled)button.disabled=disabled;
   const item=card.matches('.booking-choice-item')?card:card.querySelector('.booking-choice-item')||title.closest('.booking-choice-item');
   if(item){
    item.setAttribute('aria-checked',String(active));item.classList.toggle('is-selected',active);
    item.setAttribute('aria-disabled',String(disabled));item.classList.remove('is-rate-inactive');
   }
   if(active)names.push(title.textContent.trim());
  }
 }
 let input=f.elements.mad4b_vessel_request;
 if(!input){input=document.createElement('input');input.type='hidden';input.name='mad4b_vessel_request';f.append(input)}
 const next=info&&picked.length?JSON.stringify({rate,tour:info.tour,ids:picked}):'';
 if(input.value!==next)input.value=next;
 let summary=f.querySelector('[data-vessel-summary]');
 if(!summary){summary=document.createElement('div');summary.dataset.vesselSummary='';summary.setAttribute('role','status');summary.style.cssText='margin:8px 0 12px;padding:10px 12px;font-size:13.5px;line-height:1.45;font-weight:500;color:var(--e-global-color-primary,#164a53);background:rgba(22,74,83,0.06);border-inline-start:3px solid var(--e-global-color-primary,#164a53);border-radius:8px';f.elements.no_of_adults?.closest('.ff-el-group')?.after(summary)}
 const types=new Set(picked.map(id=>info?.kinds?.[id]||'stay'));
 const words=info?.words?.[types.size===1?[...types][0]:'stay'];
 let message=input.value?(words?.summary||'Accommodation preferences')+' ('+picked.length+'/'+capacity(f,info)+') · '+[...new Set(names)].join(', ')+' · '+(words?.confirm||'Subject to confirmation'):'';
 if(picked.length>1&&message){
  let mix={};try{mix=JSON.parse(f.elements.mad4b_room_mix_json?.value||'{}')}catch{}
  const labels=[];let i=0;
  for(const t of ['single','double','triple'])for(let j=0;j<mix[t+'_rooms'];j++){
   const id=picked[i++%picked.length];
   const name=listForRate?.querySelector('button[data-vessel="'+id+'"]')?.previousElementSibling?.textContent;
   if(name)labels.push(t+' '+(j+1)+' · '+name.trim());
  }
  if(labels.length)message+=' · '+labels.join(' / ');
 }
 if(summary.textContent!==message)summary.textContent=message;
 if(summary.hidden!==!message)summary.hidden=!message;
}
function schedule(){if(!queued){queued=true;requestAnimationFrame(()=>{queued=false;sync()})}}
document.addEventListener('click',e=>{
 const b=e.target.closest('button[data-vessel]'), f=form();
 if(!b||!f)return;
 e.preventDefault();e.stopPropagation();
 const c=config(b.closest('[data-vessel-config]')),id=Number(b.dataset.vessel);
 if(!c.ids.includes(id))return;
 const snap=window.SharedPresentationSelectionV1?.getSnapshot?.();
 if(!snap||Number(snap.tourId)!==Number(c.tour))return;
 if(Number(snap.selectedRateId)!==c.rate){
  const header=document.querySelector('.mad4b-rate-header-select[data-rate-id="'+c.rate+'"]');
  if(header&&(header.disabled||header.getAttribute('aria-disabled')==='true'))return;
  document.dispatchEvent(new CustomEvent('rate-selection-request',{detail:{tourId:Number(c.tour),rateId:String(c.rate),remove:false}}));
  if(Number(window.SharedPresentationSelectionV1.getSnapshot().selectedRateId)!==c.rate)return;
 }
 manual=true;
 if(rate!==c.rate){picked=[];rate=c.rate}
 if(picked.includes(id))picked=picked.filter(i=>i!==id);
 else if(capacity(f,c)===1)picked=[id];
 else if(picked.length<capacity(f,c))picked.push(id);
 choices.set(rate,[...picked]);
 const existing=Number(window.SharedPresentationSelectionV1.getSnapshot().rates?.find(x=>Number(x.rateId)===rate)?.stages?.simple||0);
 const next=picked.includes(id)?id:picked[0]||0;
 if(existing!==next)document.dispatchEvent(new CustomEvent('booking-option-selection-change',{detail:{tourId:c.tour,contextId:String(rate),stageKey:'simple',optionId:String(next||existing),selected:!!next}}));
 sync();
},true);
document.addEventListener('mad4b-parent-unit',e=>{
 const d=e.detail,c=config(d.list);
 if(c.rate!==current()||c.tour!==d.tourId||!c.ids.includes(d.propertyId))return;
 manual=true;
 if(rate!==c.rate||capacity(form(),c)===1)picked=[];
 rate=c.rate;
 picked=[d.propertyId,...picked.filter(i=>i!==d.propertyId)].slice(0,capacity(form(),c));
 choices.set(rate,[...picked]);sync();
});
for(const event of ['input','change','mad4b-stay-prices-ready','shared-presentation-selection-changed','jet-filter-content-rendered','reset'])document.addEventListener(event,schedule,true);
document.addEventListener('submit',e=>{if(e.target===form())sync()},true);
new MutationObserver(rs=>{if(rs.some(r=>(r.type==='attributes'&&r.target?.name!=='mad4b_vessel_request')||[...r.addedNodes,...r.removedNodes].some(n=>n.nodeType===1 && (n.matches('[data-vessel-config],#fluentform_6,.mad4b-choice-title')||n.querySelector('[data-vessel-config],#fluentform_6,.mad4b-choice-title')))))schedule()}).observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['value','data-vessel-config']});
sync();
})();
