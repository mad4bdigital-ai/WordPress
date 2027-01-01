(()=>{
'use strict';
const cfg=window.Mad4bStayPlanner;
const types={single:1,double:2,triple:3};
const parse=s=>{try{return JSON.parse(s)||{}}catch{return {}}};
let key='',signature='',controller,cat,pending;
const saved=new Map();
const node=(type,text)=>{const n=document.createElement(type);if(text)n.textContent=text;return n};
function sync(){
 const f=document.querySelector('#fluentform_6');
 if(!f||!f.elements.no_of_adults)return;
 const value=k=>f.elements[k]?.value;
 const rate=Number(window.SharedPresentationSelectionV1?.getSnapshot?.()?.selectedRateId||value('tour_rate_id'));
 const currency=new URLSearchParams(location.search).get('wcmlc')||document.querySelector('.pricing-currency-select')?.value||window.SharedPresentationFluentConfigV1?.displayCurrency||document.cookie.match(/(?:^|;\s*)wcml_client_currency=([A-Z]{3})/)?.[1]||window.SharedPresentationFluentConfigV1?.currency||'USD';
 let panel=f.querySelector('[data-stay-planner]');
 if(!panel){
  panel=node('div');panel.dataset.stayPlanner='';panel.style.cssText='font-size:14px;min-width:0;margin:8px 0';
  f.elements.no_of_adults.closest('.ff-el-group')?.after(panel);signature='';
 }
 let field=f.elements.mad4b_stay_request;
 if(!field){field=node('input');field.type='hidden';field.name='mad4b_stay_request';f.append(field)}
 const next=rate?rate+'-'+currency:'';
 if(next!==key){
  controller?.abort();cat=null;key=next;signature='';panel.replaceChildren();field.value='';
  if(rate){
   controller=new AbortController();
   fetch(cfg.url+rate+'?currency='+encodeURIComponent(currency),{signal:controller.signal})
    .then(r=>r.ok?r.json():null).then(data=>{
     if(key===next&&data?.tour===Number(cfg.tour)&&data.rate===rate&&data.currency===currency){cat=data;sync()}
    }).catch(()=>{if(key===next)key=''});
  }
 }
 const mix=parse(value('mad4b_room_mix_json'));
 const a=Number(value('no_of_adults'));
 const rooms=Object.keys(types).filter(t=>mix[t+'_rooms']>0);
 const ready=a>0&&mix.adults===a&&mix.couples===Number(value('no_of_couples')||0)&&rooms.reduce((n,t)=>n+types[t]*mix[t+'_rooms'],0)===a;
 const native=parse(value('shared_tour_selection_v2')).stay_stages;
 if(!cat||!ready||native?.length){
  signature='';field.value='';if(panel.childNodes.length)panel.replaceChildren();return;
 }
 const stamp=JSON.stringify([key,mix,value('datetime'),value('no_of_children'),value('no_of_infants')]);
 if(signature===stamp)return;
 signature=stamp;panel.replaceChildren();
 const box=node('details');box.open=true;
 const title=node('summary','Accommodation by night');box.append(title);
 box.append(node('small','Preferences only. Estimates cover adults for all nights shown per room. Availability and child arrangements need confirmation. No extra charge is added here.'));
 const result=node('p');
 const money=n=>n.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})+' '+currency;
 const controls=[];
 function update(){
  let sum=0,complete=true,any=false;
  const request={tour:cat.tour,rate,currency,rooms:{}};
  for(const {el,k,t,prices} of controls){
   const id=Number(el.value);
   ((request.rooms[k]??={})[t]??=[]).push(id);
   if(id)any=true;
   if(prices[id])sum+=prices[id];else complete=false;
  }
  field.value=any?JSON.stringify(request):'';
  result.textContent=complete?'Estimated adult accommodation · '+money(sum):'Accommodation total on request';
 }
 for(const [k,s] of Object.entries(cat.stages)){
  const group=node('fieldset');group.style.cssText='min-width:0;padding:6px 0;border:0';
  group.append(node('legend',s.label+' · Day '+(s.offset+1)+' · '+s.nights+(s.nights===1?' night':' nights')));
  for(const t of rooms){
   const prices={};
   let best=0;
   for(const option of s.items){
    const price=option.prices[t];
    if(price>0)prices[option.id]=Math.round(price*types[t]*s.nights*100)/100;
    if(cat.policy==='lowest'&&prices[option.id]&&(!best||prices[option.id]<prices[best]))best=option.id;
   }
   if(cat.policy==='stars')best=[...s.items].filter(x=>x.stars>0).sort((x,y)=>y.stars-x.stars)[0]?.id||0;
   if(cat.policy==='priority')best=s.items[0]?.id||0;
   for(let i=0;i<mix[t+'_rooms'];i++){
    const label=node('label',t+' '+(s.kind==='hotel'?'room':'cabin')+' '+(i+1));
    label.style.cssText='display:block;width:100%;margin:4px 0';
    const el=node('select');el.style.cssText='width:100%;max-width:100%;min-height:42px;font-size:14px';
    el.add(new Option(s.items.length?'No preference':'On request','0'));
    for(const o of s.items)el.add(new Option(o.name+' · '+(prices[o.id]?money(prices[o.id]):'On request'),o.id));
    const id=[rate,k,t,i].join('/');
    const manual=saved.get(id);
    el.value=String(manual===0||s.items.some(x=>x.id===manual)?manual:best);
    el.onchange=()=>{saved.set(id,Number(el.value));update()};
    controls.push({el,k,t,prices});label.append(el);group.append(label);
   }
  }
  box.append(group);
 }
 box.append(result);panel.append(box);update();
}
function schedule(){if(!pending)pending=requestAnimationFrame(()=>{pending=null;sync()})}
for(const e of ['input','change','shared-presentation-selection-changed','mad4b-stay-prices-ready','jet-filter-content-rendered'])document.addEventListener(e,schedule,true);
document.addEventListener('reset',()=>{saved.clear();signature='';schedule()},true);
document.addEventListener('submit',e=>{if(e.target.id==='fluentform_6')sync()},true);
new MutationObserver(schedule).observe(document.body,{attributes:true,subtree:true,attributeFilter:['value']});
sync();
})();
