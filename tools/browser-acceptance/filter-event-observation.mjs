// Read-only subscription to the native JetSmartFilters event bus.
// Only aggregate lifecycle counters are exported; native response references are compared in memory.
export function installFilterEventObserver(){
 if(window.__mad4bFilterEventObserver)return;
 const groups=new Map();
 const transports=new WeakMap(),responseOwners=new WeakMap();
 let serial=0,transportAttached=false,generationVerified=0,generationStale=0,generationUnresolved=0;
 // The native AJAX module sends a provider routing key via jQuery. Inspect only
 // the action and provider, never filter values, settings or response content.
 function route(settings){
  try{
   const data=settings?.data;
   if(typeof data!=='string'||data.length>1048576)return null;
   const fields=new URLSearchParams(data);
   if(fields.getAll('action').length!==1||fields.getAll('provider').length!==1||
      fields.get('action')!=='jet_smart_filters')return null;
   const key=fields.get('provider');
   return typeof key==='string'&&key.length<=512?key:null;
  }catch{return null;}
 }
 // JetSmartFilters shallow-copies the response before emitting updated.
 // Nested native response object references survive that copy; string equality
 // or request timing alone cannot establish transport identity.
 function references(response){
  if(!response||typeof response!=='object')return [];
  return ['pagination','jetFiltersIndexedData','fragments','replace_fragments','dynamic_range']
   .map(k=>response[k]).filter(v=>v!==null&&typeof v==='object');
 }
 function sent(_event,xhr,settings){
  try{
   const key=route(settings),row=groups.get(key);
   if(!row||!xhr||typeof xhr!=='object')return;
   row.transportCount++;
   if(row.transportCount!==1||transports.has(xhr)){row.transport=null;return;}
   row.transport=xhr;
   transports.set(xhr,{key,serial:row.serial});
  }catch{complete=false;}
 }
 function finished(_event,xhr){
  try{
   const owner=transports.get(xhr);
   if(!owner||!Number.isInteger(xhr.status)||xhr.status<200||xhr.status>=300)return;
   owner.finished=true;
   for(const ref of references(xhr.responseJSON)){
    const existing=responseOwners.get(ref);
    responseOwners.set(ref,existing&&existing!==owner?{ambiguous:true}:owner);
   }
  }catch{complete=false;}
 }
 function generation(row,response){
  if(!transportAttached||row.transportCount!==1||!row.transport)return 'unknown';
  const owner=transports.get(row.transport);
  if(!owner||owner.serial!==row.serial)return 'unknown';
  const refs=references(response);
  const owners=refs.map(ref=>responseOwners.get(ref)).filter(Boolean);
  if(owners.some(o=>!o.ambiguous&&o.key===owner.key&&o.serial<owner.serial))return 'stale';
  return owner.finished&&refs.length>0&&owners.length===refs.length&&owners.every(o=>o===owner)?'verified':'unknown';
 }

 let bus=null,initialized=false,complete=true,events=0,completed=0,withoutUpdate=0,ambiguous=0,orphan=0,domChanged=0,domUnchanged=0,domUnresolved=0,appendVerified=0,replaceVerified=0,listingUnresolved=0,listingNotApplicable=0;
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
   const list=lists[0],children=Array.from(list.children);
   const positive=v=>typeof v==='string'&&/^[1-9][0-9]*$/.test(v)&&Number.isSafeInteger(Number(v))?Number(v):null;
   let listing=null;
   if(list.matches('.jet-listing-grid__items')){
    const query=positive(list.getAttribute('data-query-id'));
    const marker=positive(list.getAttribute('data-mad4b-query-result-id'));
    const page=positive(list.getAttribute('data-mad4b-listing-render-page'));
    const items=children.filter(n=>n.matches('.jet-listing-grid__item')&&!n.matches('.slick-cloned,.swiper-slide-duplicate')).map(n=>({
     node:n,query:positive(n.getAttribute('data-mad4b-listing-item-query')),
     page:positive(n.getAttribute('data-mad4b-listing-item-page')),
     kind:n.getAttribute('data-mad4b-listing-item-kind'),
     count:n.getAttribute('data-mad4b-listing-loop-count'),
     position:positive(n.getAttribute('data-mad4b-listing-result-position')),
     expected:positive(n.getAttribute('data-mad4b-listing-expected-object')),
     actual:positive(n.getAttribute('data-post-id')),
     match:n.getAttribute('data-mad4b-listing-source-match')
    }));
    listing={query,marker,page,items,empty:list.matches('.jet-listing-not-found'),count:list.getAttribute('data-mad4b-query-result-count')};
   }
   return {provider,list,children,listing};
  }catch{return null;}
 }
 function same(a,b){
  return a.provider===b.provider&&a.list===b.list&&a.children.length===b.children.length&&
   a.children.every((node,i)=>node===b.children[i]);
 }
 function overlaps(a,b){
  return a&&b&&(a.provider===b.provider||a.list===b.list||a.provider.contains(b.provider)||b.provider.contains(a.provider));
 }
 // Check each native render independently. The filter group queryId is a
 // routing key, not the numeric JetEngine Query Builder ID.
 function pageParity(items,query,page){
  if(!items.length||items.some(x=>x.query!==query||x.page!==page||!['result','static'].includes(x.kind)))return false;
  const results=items.filter(x=>x.kind==='result');
  return results.length>0&&items.every(x=>x.count===String(results.length))&&
   results.every((x,i)=>x.position===i+1&&x.expected!==null&&x.expected===x.actual&&x.match==='1');
 }
 function sameItem(x,y){
  return !!y&&x.node===y.node&&x.query===y.query&&x.page===y.page&&x.kind===y.kind&&x.count===y.count&&x.position===y.position&&x.expected===y.expected&&x.actual===y.actual&&x.match===y.match;
 }
 function binding(row,end){
  const a=row.before?.listing,b=end?.listing;
  if(row.shared||!row.before||!row.after||!end||!same(row.after,end))return 'unknown';
  if(!a&&!b)return 'not_applicable';
  if(!a||!b||!row.after.listing||row.after.listing.query!==b.query||row.after.listing.marker!==b.marker||row.after.listing.page!==b.page||row.after.listing.empty!==b.empty||row.after.listing.count!==b.count||row.after.listing.items.length!==b.items.length||!row.after.listing.items.every((x,i)=>sameItem(x,b.items[i]))||a.query===null||a.query!==a.marker||b.query!==a.query||b.marker!==a.query)return 'unknown';
  if(row.mode==='replace'){
   if(same(row.before,end)||b.items.some(x=>a.items.some(y=>y.node===x.node)))return 'unknown';
   if(b.empty&&b.count==='0'&&!b.items.length)return 'replace';
   return b.page!==null&&pageParity(b.items,b.query,b.page)?'replace':'unknown';
  }
  if(row.mode!=='append'||row.before.list!==end.list||b.items.length<=a.items.length||!a.items.length)return 'unknown';
  if(!a.items.every((x,i)=>sameItem(x,b.items[i])))return 'unknown';
  const previousPages=[...new Set(a.items.map(x=>x.page))].sort((x,y)=>x-y);
  if(a.items.some((x,i)=>i>0&&x.page<a.items[i-1].page)||previousPages.some(x=>x===null)||previousPages.some((x,i)=>i>0&&x!==previousPages[i-1]+1)||
   !previousPages.every(page=>pageParity(a.items.filter(x=>x.page===page),a.query,page)))return 'unknown';
  const added=b.items.slice(a.items.length),next=previousPages.at(-1)+1;
  return pageParity(added,b.query,next)?'append':'unknown';
 }
 function receive(kind,provider,queryId,options,response){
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
    const next={group,pending:1,updated:false,ambiguous:false,before,after:null,shared:false,serial:++serial,transportCount:0,transport:null,generation:"unknown"};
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
    row.generation=generation(row,response);
    row.after=region(group);
    row.mode=options&&typeof options==='object'?(options.append===true?'append':options.append===undefined||options.append===false?'replace':null):null;
    return;
   }
   if(--row.pending>0)return;
   groups.delete(key);
   if(row.ambiguous)ambiguous++;
   else if(row.updated){
    completed++;
    if(row.generation==='stale')generationStale++;
    else if(row.generation==='verified')generationVerified++;
    else generationUnresolved++;
    const end=region(group);
    if(row.shared||!row.before||!row.after||!end||!same(row.after,end))domUnresolved++;
    else if(same(row.before,row.after))domUnchanged++;
    else domChanged++;
    const verified=binding(row,end);
    if(verified==='append')appendVerified++;
    else if(verified==='replace')replaceVerified++;
    else if(verified==='not_applicable')listingNotApplicable++;
    else listingUnresolved++;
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
   native.subscribe('ajaxFilters/updated',(p,q,response,options)=>receive('updated',p,q,options,response),true);
   native.subscribe('ajaxFilters/end-loading',(p,q)=>receive('end',p,q),true);
   if(typeof window.jQuery==='function'){
    const target=window.jQuery(document);
    if(typeof target?.on==='function'){target.on('ajaxSend.mad4bPresentation',sent);target.on('ajaxComplete.mad4bPresentation',finished);transportAttached=true;}
   }
  }catch{complete=false;}
 }
 document.addEventListener('jet-smart-filters/before-init',attach,{once:true});
 document.addEventListener('jet-smart-filters/inited',()=>{initialized=true;if(!bus)complete=false;},{once:true});
 window.__mad4bFilterEventObserver=()=>{
  const available=!!window.JetSmartFilters;
  const attached=bus!==null&&window.JetSmartFilters?.events===bus;
  return {contract:'mad4b.filter-event-observation.v1',available,attached,initialized,
   complete:complete&&(available?attached&&initialized:bus===null),events,completed,without_update:withoutUpdate,
   ambiguous,orphan,pending:groups.size,dom_changed:domChanged,dom_unchanged:domUnchanged,dom_unresolved:domUnresolved,append_verified:appendVerified,replace_verified:replaceVerified,listing_unresolved:listingUnresolved,listing_not_applicable:listingNotApplicable,generation:{attached:transportAttached,verified:generationVerified,stale:generationStale,unresolved:generationUnresolved}};
 };
}

export function collectFilterEvents(){
 if(typeof window.__mad4bFilterEventObserver==='function')return window.__mad4bFilterEventObserver();
 return {contract:'mad4b.filter-event-observation.v1',available:!!window.JetSmartFilters,attached:false,
  initialized:false,complete:false,events:0,completed:0,without_update:0,ambiguous:0,orphan:0,pending:0,dom_changed:0,dom_unchanged:0,dom_unresolved:0,append_verified:0,replace_verified:0,listing_unresolved:0,listing_not_applicable:0,generation:{attached:false,verified:0,stale:0,unresolved:0}};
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


export function filterListingStatus(row){
 const status=filterEventStatus(row);
 if(status==='not_observed')return 'not_observed';
 if(status!=='passed'||row.listing_unresolved)return 'unknown';
 if(row.listing_not_applicable===row.completed)return 'not_applicable';
 return row.append_verified+row.replace_verified+row.listing_not_applicable===row.completed?'passed':'unknown';
}

export function filterGenerationStatus(row){
 const status=filterEventStatus(row),g=row.generation;
 if(status==='not_observed')return 'not_observed';
 if(status!=='passed'||!g||!g.attached)return 'unknown';
 if(g.stale)return 'failed';
 return !g.unresolved&&g.verified===row.completed?'passed':'unknown';
}
