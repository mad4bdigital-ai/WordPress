// Native hierarchical select inventory and passive completion-event evidence.
// No selected values, labels, response HTML or filter identifiers are exported.
export function installHierarchyObserver(){
 if(window.__mad4bHierarchyObserver)return;
 let bus=null,initialized=false,complete=true,updates=0,completed=0,ambiguous=0,orphan=0,responseMatched=0,responseMismatch=0,responseUnknown=0,parentVerified=0,parentStale=0,parentUnknown=0,transportAttached=false;
 const pending=new Map();
 const latest=new Map(),owners=new WeakMap();
 let generation=0;
 // Bind only the public hierarchy request's exact native response reference.
 // Selected values stay in transient closure state, never in evidence packets.
 function nativeInstances(id){
  const found=new Set();
  for(const group of Object.values(window.JetSmartFilters?.filterGroups??{})){
   for(const level of Array.isArray(group?.filters)?group.filters:[]){
    const instance=level?.hierarchicalInstance;
    if(instance?.isHierarchy===true&&String(instance.filterId)===id)found.add(instance);
   }
  }
  return [...found];
 }
 function prefix(instance,length){
  const levels=instance.filters;
  if(!Array.isArray(levels)||length>levels.length||length>100)return null;
  const values=[];
  for(let i=0;i<length;i++){
   const level=levels[i];
   const value=level?.data,tax=level?.queryVar;
   if(level?.depth!==i||level.hierarchicalInstance!==instance||typeof value!=='string'||
      !value||value.length>256||typeof tax!=='string'||!tax||tax.length>128)return null;
   values.push([tax,value]);
  }
  return values;
 }
 function samePrefix(a,b){
  return Array.isArray(a)&&Array.isArray(b)&&a.length===b.length&&a.every((x,i)=>x[0]===b[i][0]&&x[1]===b[i][1]);
 }
 function sent(_event,xhr,settings){
  try{
   if(typeof settings?.data!=='string'||settings.data.length>1048576)return;
   const fields=new URLSearchParams(settings.data);
   if(fields.getAll('action').length!==1||fields.get('action')!=='jet_smart_filters_get_hierarchy_level'||
      fields.getAll('filter_id').length!==1)return;
   const id=fields.get('filter_id');
   if(!/^[1-9][0-9]{0,15}$/.test(id))return;
   if(!latest.has(id)&&latest.size>=250){complete=false;return;}
   const serial=++generation;
   latest.set(id,serial);
   const instances=nativeInstances(id);
   if(instances.length!==1||typeof xhr?.done!=='function')return;
   const instance=instances[0],levels=instance.filters;
   if(!Array.isArray(levels)||!levels.length||levels.length>100)return;
   const depth=fields.get('depth');
   if(fields.getAll('depth').length>1||depth!==null&&!/^[1-9][0-9]?$/.test(depth))return;
   const parents=new Map();
   for(const [name,value] of fields){
    if(!name.startsWith('values['))continue;
    const m=/^values\[([0-9]{1,2})\]\[(tax|value)\]$/.exec(name);
    if(!m)return;
    const index=Number(m[1]),pair=parents.get(index)??{};
    if(Object.hasOwn(pair,m[2]))return;
    pair[m[2]]=value;parents.set(index,pair);
   }
   const length=parents.size;
   if(depth!==null&&Number(depth)!==length)return;
   if(depth===null&&levels.slice(length).some(level=>typeof level.data==='string'&&level.data!==''))return;
   const snapshot=prefix(instance,length);
   if(!snapshot||!samePrefix(snapshot,Array.from({length},(_,i)=>[parents.get(i)?.tax,parents.get(i)?.value])))return;
   // ajaxSend occurs before the caller registers its native done callback.
   // Register a passive callback now; ajaxComplete would be too late.
   xhr.done((response,_status,transport)=>{
    if(transport!==xhr||!Number.isInteger(xhr.status)||xhr.status<200||xhr.status>=300||
       response?.success!==true||!response.data||typeof response.data!=='object')return;
    const old=owners.get(response.data);
    owners.set(response.data,old?{ambiguous:true}:{id,serial,instance,snapshot,depth});
   });
  }catch{complete=false;}
 }
 function parentBinding(instance,data){
  if(!transportAttached||!data||typeof data!=='object')return 'unknown';
  const owner=owners.get(data);
  if(!owner||owner.ambiguous||owner.instance!==instance)return 'unknown';
  if(latest.get(owner.id)!==owner.serial)return 'stale';
  const current=prefix(instance,owner.snapshot.length);
  if(!current)return 'unknown';
  if(!samePrefix(current,owner.snapshot))return 'stale';
  if(owner.depth===null&&instance.filters.slice(owner.snapshot.length).some(level=>typeof level.data==='string'&&level.data!==''))return 'unknown';
  return 'verified';
 }

 // Native get_levels() emits level_N templates, starting at the requested
 // depth. Compare only returned child levels, preserving native option order.
 // Parse in an inert template; never attach response markup to the document.
 function responseParity(instance,data){
  try{
   if(!data||typeof data!=='object'||Array.isArray(data)||instance.filters.length>100)return 'unknown';
   const keys=Object.keys(data);
   if(!keys.length||keys.length>100)return 'unknown';
   let checked=0,total=0,bytes=0;
   for(const key of keys){
    if(!/^level_(0|[1-9][0-9]*)$/.test(key))return 'unknown';
    const depth=Number(key.slice(6));
    if(!Number.isSafeInteger(depth)||depth>=instance.filters.length)return 'unknown';
    if(depth===0)continue; // native subscriber only replaces children
    const level=instance.filters[depth],html=data[key];
    if(level.depth!==depth||level.hierarchicalInstance!==instance||
       typeof html!=='string'||!html.length||(bytes+=html.length)>1000000)return 'unknown';
    const template=document.createElement('template');
    template.innerHTML=html;
    const selects=template.content.querySelectorAll('select');
    const nodes=level.$select?.toArray();
    if(selects.length!==1||!Array.isArray(nodes)||nodes.length!==1||
       !nodes[0].isConnected||nodes[0].tagName!=='SELECT')return 'unknown';
    const expected=Array.from(selects[0].querySelectorAll('option'));
    const actual=Array.from(nodes[0].querySelectorAll('option'));
    if((total+=expected.length+actual.length)>5000)return 'unknown';
    if(expected.some(n=>!n.hasAttribute('value'))||actual.some(n=>!n.hasAttribute('value')))return 'unknown';
    if(expected.length!==actual.length||expected.some((n,i)=>n.value!==actual[i].value))return 'mismatched';
    checked++;
   }
   return checked?'matched':'unknown';
  }catch{return 'unknown';}
 }
 function attach(){
  const native=window.JetSmartFilters?.events;
  if(!native||typeof native.subscribe!=='function'){complete=false;return;}
  bus=native;
  try{
   native.subscribe('hierarchyFilters/updateLevels',(instance,data)=>{
    if(updates>=10000){complete=false;return;}
    updates++;
    if(!instance||instance.isHierarchy!==true||!Array.isArray(instance.filters)||
       !instance.filters.length||!['string','number'].includes(typeof instance.filterId)){orphan++;return;}
    const id=String(instance.filterId),old=pending.get(id);
    if(old){old.count++;old.ambiguous=true;return;}
    if(pending.size>=250){complete=false;return;}
    pending.set(id,{instance,count:1,ambiguous:false,response:responseParity(instance,data),parent:parentBinding(instance,data)});
   },true);
   native.subscribe('hierarchyFilters/levelsUpdated',id=>{
    const row=pending.get(String(id));
    if(!row){if(orphan<10000)orphan++;else complete=false;return;}
    if(--row.count>0)return;
    pending.delete(String(id));
    if(row.ambiguous)ambiguous++;
    else{
     completed++;
     if(row.response==='matched')responseMatched++;
     else if(row.response==='mismatched')responseMismatch++;
     else responseUnknown++;
     if(row.parent==='verified')parentVerified++;
     else if(row.parent==='stale')parentStale++;
     else parentUnknown++;
    }
   },true);
   if(typeof window.jQuery==='function'){
    const target=window.jQuery(document);
    if(typeof target?.on==='function'){
     target.on('ajaxSend.mad4bHierarchy',sent);
     transportAttached=true;
    }
   }
  }catch{complete=false;}
 }
 document.addEventListener('jet-smart-filters/before-init',attach,{once:true});
 document.addEventListener('jet-smart-filters/inited',()=>{initialized=true;},{once:true});
 window.__mad4bHierarchyObserver=()=>({complete:complete&&(!window.JetSmartFilters?bus===null:
  bus!==null&&window.JetSmartFilters.events===bus&&initialized),updates,completed,ambiguous,orphan,pending:pending.size,response_matched:responseMatched,response_mismatched:responseMismatch,response_unresolved:responseUnknown,parent_binding:{attached:transportAttached,verified:parentVerified,stale:parentStale,unresolved:parentUnknown}});
}

export function collectHierarchyState(max=250){
 const result={contract:'mad4b.filter-hierarchy-observation.v1',complete:true,instances:0,ready:0,pending:0,mismatched:0,unresolved:0,
  events:typeof window.__mad4bHierarchyObserver==='function'?window.__mad4bHierarchyObserver():null};
 const native=window.JetSmartFilters;
 if(!native){if(document.querySelector('.jet-smart-filters-hierarchy'))result.complete=false;return result;}
 const registry=native.filterGroups;
 if(!registry||typeof registry!=='object'||Array.isArray(registry)){result.complete=false;return result;}
 const instances=new Map();
 for(const [key,group] of Object.entries(registry)){
  if(!Array.isArray(group?.filters)){result.complete=false;continue;}
  for(const filter of group.filters){
   if(!filter||filter.isAdditional===true||filter.isHierarchy!==true)continue;
   const instance=filter.hierarchicalInstance;
   if(!instance){result.complete=false;continue;}
   if(!instances.has(instance)){
    if(instances.size>=max){result.complete=false;continue;}
    instances.set(instance,new Set());
   }
   if(key!==filter.provider+'/'+filter.queryId)result.complete=false;
   instances.get(instance)?.add(filter);
  }
 }
 if(!instances.size&&document.querySelector('.jet-smart-filters-hierarchy'))result.complete=false;
 for(const [instance,registered] of instances){
  result.instances++;
  try{
   const levels=instance.filters;
   if(instance.isHierarchy!==true||!Array.isArray(levels)||!levels.length||levels.length>100||
      instance.lastFilter!==levels.at(-1)||levels.some((level,i)=>!registered.has(level)||level.depth!==i||level.hierarchicalInstance!==instance)){
    result.unresolved++;continue;
   }
   if(levels.some(level=>typeof level.$filter?.hasClass!=='function')){result.unresolved++;continue;}
   if(levels.some(level=>level.$filter.hasClass('jet-filters-loading'))){result.pending++;continue;}
   const selects=new Set();
   let mismatch=false,unknown=false;
   for(const level of levels){
    const nodes=level.$select?.toArray();
    if(!Array.isArray(nodes)||nodes.length!==1){unknown=true;break;}
    const select=nodes[0];
    if(!select?.isConnected||select.tagName!=='SELECT'||select.multiple||selects.has(select)){unknown=true;break;}
    selects.add(select);
    const stored=level.dataValue;
    if(typeof stored!=='string'&&stored!==false&&stored!==null&&stored!==undefined){unknown=true;break;}
    const actual=select.value;
    if(typeof actual!=='string'){unknown=true;break;}
    // Native reset can represent an empty selection as false or an empty string.
    if((stored||'')!==actual)mismatch=true;
   }
   if(unknown)result.unresolved++;
   else if(mismatch)result.mismatched++;
   else result.ready++;
  }catch{result.unresolved++;}
 }
 return result;
}
export function hierarchyStatus(row){
 if(!row.complete||row.pending||row.unresolved)return 'unknown';
 if(row.mismatched)return 'failed';
 if(!row.instances)return row.events&&(row.events.updates||row.events.orphan)?'unknown':'not_applicable';
 const e=row.events;
 if(!e?.complete||e.pending||e.ambiguous||e.orphan||e.updates!==e.completed)return 'unknown';
 return row.ready===row.instances?'passed':'unknown';
}


// Completion events alone do not prove that a particular parent request won.
export function hierarchyResponseStatus(row){
 const e=row.events;
 if(!row.complete||!e?.complete||row.pending||e.pending||e.ambiguous||e.orphan||e.updates!==e.completed)return 'unknown';
 if(!e.updates)return 'not_observed';
 if(e.response_mismatched)return 'failed';
 if(e.response_unresolved||e.response_matched!==e.completed)return 'unknown';
 return 'passed';
}


export function hierarchyParentStatus(row){
 const e=row.events,p=e?.parent_binding;
 if(!row.complete||!e?.complete||row.pending||e.pending||e.ambiguous||e.orphan||e.updates!==e.completed)return 'unknown';
 if(!e.updates)return 'not_observed';
 if(!p?.attached)return 'unknown';
 if(p.stale)return 'failed';
 return !p.unresolved&&p.verified===e.completed?'passed':'unknown';
}
