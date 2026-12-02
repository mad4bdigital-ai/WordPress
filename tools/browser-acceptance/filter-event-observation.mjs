// Read-only subscription to the native JetSmartFilters event bus.
// Only aggregate lifecycle counters are exported; response arguments are ignored.
export function installFilterEventObserver(){
 if(window.__mad4bFilterEventObserver)return;
 const groups=new Map();
 let bus=null,initialized=false,complete=true,events=0,completed=0,withoutUpdate=0,ambiguous=0,orphan=0;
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
    groups.set(key,{group,pending:1,updated:false,ambiguous:false});
    return;
   }
   if(!row){orphan++;return;}
   if(row.group!==group)row.ambiguous=true;
   if(kind==='updated'){
    if(row.updated)row.ambiguous=true;
    row.updated=true;
    return;
   }
   if(--row.pending>0)return;
   groups.delete(key);
   if(row.ambiguous)ambiguous++;
   else if(row.updated)completed++;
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
   ambiguous,orphan,pending:groups.size};
 };
}

export function collectFilterEvents(){
 if(typeof window.__mad4bFilterEventObserver==='function')return window.__mad4bFilterEventObserver();
 return {contract:'mad4b.filter-event-observation.v1',available:!!window.JetSmartFilters,attached:false,
  initialized:false,complete:false,events:0,completed:0,without_update:0,ambiguous:0,orphan:0,pending:0};
}

export function filterEventStatus(row){
 if(!row.complete||row.pending||row.without_update||row.ambiguous||row.orphan)return 'unknown';
 if(!row.events)return 'not_observed';
 return row.available&&row.attached&&row.initialized&&row.completed>0&&row.events===3*row.completed?'passed':'unknown';
}
