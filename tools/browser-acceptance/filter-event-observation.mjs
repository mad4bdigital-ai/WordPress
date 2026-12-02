// Read-only subscription to the native JetSmartFilters event bus.
// Only aggregate lifecycle counters are exported; response arguments are ignored.
export function installFilterEventObserver(){
 if(window.__mad4bFilterEventObserver)return;
 const groups=new Map();
 let bus=null,initialized=false,complete=true,events=0,completed=0,withoutUpdate=0,ambiguous=0,orphan=0,domChanged=0,domUnchanged=0,domUnresolved=0;
 // Resolve the native list region, not the loading indicator or the entire page.
 // Keep node references only until the request ends. No markup or content is retained.
 function region(group){
  try{
   const providers=group.getProvider().toArray().filter(n=>n?.isConnected===true);
   const selector=group.providerSelectorData?.list;
   if(providers.length!==1||typeof selector!=='string'||!selector||selector.length>1024)return null;
   const provider=providers[0];
   const lists=provider.matches(selector)?[provider]:Array.from(provider.querySelectorAll(selector)).filter(n=>!n.parentElement?.closest(selector)||!provider.contains(n.parentElement.closest(selector)));
   if(lists.length!==1||!lists[0].isConnected||lists[0].children.length>1000)return null;
   return {provider,list:lists[0],children:Array.from(lists[0].children)};
  }catch{return null;}
 }
 function same(a,b){
  return a.provider===b.provider&&a.list===b.list&&a.children.length===b.children.length&&
   a.children.every((node,i)=>node===b.children[i]);
 }
 function overlaps(a,b){
  return a&&b&&(a.provider===b.provider||a.list===b.list||a.provider.contains(b.provider)||b.provider.contains(a.provider));
 }
 function receive(kind,provider,queryId){
  try{
   if(events>=10000){complete=false;return;}
   events++;
   if(typeof provider!=='string'||typeof queryId!=='string'){orphan++;return;}
   const key=provider+'/'+queryId;
   const group=window.JetSmartFilters?.filterGroups?.[key];
   if(!group||group.provider!==provider||group.queryId!==queryId){orphan++;return;}
   let row=groups.get(key);
   if(kind==='start'){
    if(row){row.pending++;row.ambiguous=true;return;}
    if(groups.size>=250){complete=false;return;}
    const before=region(group);
    const next={group,pending:1,updated:false,ambiguous:false,before,after:null,shared:false};
    for(const other of groups.values()){
     if(overlaps(before,other.before)){other.shared=true;next.shared=true;}
    }
    groups.set(key,next);
    return;
   }
   if(!row){orphan++;return;}
   if(row.group!==group)row.ambiguous=true;
   if(kind==='updated'){
    if(row.updated)row.ambiguous=true;
    row.updated=true;
    row.after=region(group);
    return;
   }
   if(--row.pending>0)return;
   groups.delete(key);
   if(row.ambiguous)ambiguous++;
   else if(row.updated){
    completed++;
    const end=region(group);
    if(row.shared||!row.before||!row.after||!end||!same(row.after,end))domUnresolved++;
    else if(same(row.before,row.after))domUnchanged++;
    else domChanged++;
   }
   else withoutUpdate++;
  }catch{complete=false;}
 }
 function attach(){
  const native=window.JetSmartFilters?.events;
  if(!native||typeof native.subscribe!=='function'){complete=false;return;}
  if(bus===native)return;
  if(bus){complete=false;return;}
  bus=native;
  try{
   native.subscribe('ajaxFilters/start-loading',(p,q)=>receive('start',p,q),true);
   native.subscribe('ajaxFilters/updated',(p,q)=>receive('updated',p,q),true);
   native.subscribe('ajaxFilters/end-loading',(p,q)=>receive('end',p,q),true);
  }catch{complete=false;}
 }
 document.addEventListener('jet-smart-filters/before-init',attach,{once:true});
 document.addEventListener('jet-smart-filters/inited',()=>{initialized=true;if(!bus)complete=false;},{once:true});
 window.__mad4bFilterEventObserver=()=>{
  const available=!!window.JetSmartFilters;
  const attached=bus!==null&&window.JetSmartFilters?.events===bus;
  return {contract:'mad4b.filter-event-observation.v1',available,attached,initialized,
   complete:complete&&(available?attached&&initialized:bus===null),events,completed,without_update:withoutUpdate,
   ambiguous,orphan,pending:groups.size,dom_changed:domChanged,dom_unchanged:domUnchanged,dom_unresolved:domUnresolved};
 };
}

export function collectFilterEvents(){
 if(typeof window.__mad4bFilterEventObserver==='function')return window.__mad4bFilterEventObserver();
 return {contract:'mad4b.filter-event-observation.v1',available:!!window.JetSmartFilters,attached:false,
  initialized:false,complete:false,events:0,completed:0,without_update:0,ambiguous:0,orphan:0,pending:0,dom_changed:0,dom_unchanged:0,dom_unresolved:0};
}

export function filterEventStatus(row){
 if(!row.complete||row.pending||row.without_update||row.ambiguous||row.orphan)return 'unknown';
 if(!row.events)return 'not_observed';
 return row.available&&row.attached&&row.initialized&&row.completed>0&&row.events===3*row.completed?'passed':'unknown';
}


// Structural replacement is independent of semantic result correctness.
// Identical node references can be a valid no-op or an unobserved content change.
export function filterDomStatus(row){
 if(filterEventStatus(row)==='not_observed')return 'not_observed';
 if(filterEventStatus(row)!=='passed'||row.dom_unresolved||row.dom_unchanged||
  row.dom_changed!==row.completed)return 'unknown';
 return 'passed';
}
