// Read-only subscription to the native JetSmartFilters event bus.
// Only aggregate lifecycle counters are exported; native response references are compared in memory.
export function installFilterEventObserver(){
 if(window.__mad4bFilterEventObserver)return;
 const groups=new Map(),coverage=new Map();
 const transports=new WeakMap(),responseOwners=new WeakMap();
 let serial=0,cancelled=0,transportAttached=false,generationVerified=0,generationStale=0,generationUnresolved=0;
 // The native AJAX module sends a provider routing key via jQuery. Inspect only
 // the action and provider. Compare request scope locally; never export values.
 function route(settings){
  try{
   const data=settings?.data;
   if(typeof data!=='string'||data.length>65536)return null;
   const fields=new URLSearchParams(data);
   if(fields.getAll('action').length!==1||fields.getAll('provider').length!==1||
      fields.get('action')!=='jet_smart_filters')return null;
   const key=fields.get('provider');
   if(typeof key!=='string'||key.length>512)return null;
   const paged=fields.getAll('paged');
   if(paged.length>1||paged.some(v=>!/^[1-9][0-9]{0,6}$/.test(v)))return null;
   // Only native pagination bookkeeping may vary between same-scope requests.
   // Preserve duplicate field order; unfamiliar fields remain part of scope.
   // The native pagination widget supplies an accumulating props[pages][]
   // list for UI history. Validate its shape before treating it as bookkeeping.
   const visited=fields.getAll('props[pages][]');
   if(visited.length>1000||visited.some(v=>!/^[1-9][0-9]{0,6}$/.test(v))||
      new Set(visited).size!==visited.length)return null;
   for(const k of ['paged','props[page]','props[found_posts]','props[max_num_pages]','props[pages][]'])fields.delete(k);
   return {key,page:paged.length?Number(paged[0]):1,scope:fields.toString()};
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
   const request=route(settings),key=request?.key,row=groups.get(key);
   if(!row||!xhr||typeof xhr!=='object')return;
   row.transportCount++;
   if(row.transportCount!==1||transports.has(xhr)){row.transport=null;return;}
   row.transport=xhr;
   transports.set(xhr,{key,serial:row.serial,page:request.page,scope:request.scope});
  }catch{complete=false;}
 }
 function finished(_event,xhr){
  try{
   const owner=transports.get(xhr);
   if(!owner)return;
   // Native supersession starts the new lifecycle before aborting the old
   // jqXHR. The vendor suppresses end-loading for that exact abort.
   if(xhr.status===0&&xhr.statusText==='abort'){
    const row=groups.get(owner.key),next=row?.replacement;
    if(next&&row.transport===xhr&&row.serial===owner.serial&&row.pending===2&&
       !row.updated&&!row.shared&&!next.shared&&row.transportCount===1&&!owner.finished){
     cancelled++;
     if(coverage.has(owner.key))invalidateCoverage(owner.key,row.group);
     groups.set(owner.key,next);
    }
    return;
   }
   if(!Number.isInteger(xhr.status)||xhr.status<200||xhr.status>=300)return;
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
 // Parse only the bounded public receipt; never retain predicate values.
 const semanticAttrs=['selector-state','selector-families','selector-checked','selector-mismatches','native-page-state','native-page-missing','native-page-extra'];
 const policyAttrs=['wp-scope','term-scope'].flatMap(prefix=>['state','kind','allowed','returned','outside'].map(k=>prefix+'-'+k))
  .concat(['state','kind','stages','input','output','removed'].map(k=>'policy-'+k));
 let policyObserved=false;
 function policyBatch(list,results){
  const integer=(v,max)=>typeof v==='string'&&/^(0|[1-9][0-9]*)$/.test(v)&&Number(v)<=max?Number(v):null;
  const out={};
  const bound=(kind,attribute)=>results.filter(n=>n.getAttribute('data-mad4b-listing-identity-kind')===kind&&n.getAttribute(attribute)==='1').length;
  for(const [key,prefix,kind,type,marker] of [
   ['post_scope','wp-scope','service_post_type_scope','post','data-mad4b-listing-semantic-bound'],
   ['term_scope','term-scope','home_destination_include','term','data-mad4b-listing-term-policy-bound']
  ]){
   const a=['state','kind','allowed','returned','outside'].map(k=>list.getAttribute('data-mad4b-query-'+prefix+'-'+k));
   if(a.every(x=>x===null))continue;
   const [state,k]=a,allowed=integer(a[2],10000),returned=integer(a[3],1000),outside=integer(a[4],1000);
   out[key]=['owner_scope_match','owner_scope_mismatch'].includes(state)&&k===kind&&allowed!==null&&returned!==null&&
    outside!==null&&outside<=returned&&(state!=='owner_scope_match'||outside===0)?{state,kind,allowed,returned,outside,bound_items:bound(type,marker)}:null;
  }
  const a=['state','kind','stages','input','output','removed'].map(k=>list.getAttribute('data-mad4b-query-policy-'+k));
  if(a.some(x=>x!==null)){
   const [state,k]=a,kinds=typeof k==='string'?k.split(','):[],stages=integer(a[2],2),input=integer(a[3],1000),output=integer(a[4],1000),removed=integer(a[5],2000);
   out.transformation=['owner_policy_match','owner_policy_mismatch'].includes(state)&&stages>0&&stages===kinds.length&&
    kinds.every(x=>['service_channel_visibility','recommendation_audience_visibility'].includes(x))&&new Set(kinds).size===kinds.length&&
    input!==null&&output!==null&&removed!==null&&(state!=='owner_policy_match'||input-output===removed)?
    {state,kinds,input,output,removed,bound_items:bound('post','data-mad4b-listing-semantic-bound')}:null;
  }
  return out;
 }
 function semanticSignature(list){return JSON.stringify([...semanticAttrs,...policyAttrs].map(k=>list.getAttribute('data-mad4b-query-'+k)));}
 function semanticBatch(list,items,page){
  const integer=v=>typeof v==='string'&&/^(0|[1-9][0-9]*)$/.test(v)&&Number(v)<=1000?Number(v):null;
  const [state,f,c,m,deltaState,dm,de]=JSON.parse(semanticSignature(list));
  const families=['post_type','post__in','post__not_in','post_parent','tax_query','meta_query','relation_query','service_eligibility'];
  const fs=typeof f==='string'?f.split(','):[],checked=integer(c),mismatches=integer(m);
  const missing=integer(dm),extra=integer(de);
  const results=items.filter(n=>n.getAttribute('data-mad4b-listing-item-kind')==='result');
  const selector=['selectors_match','selector_mismatch'].includes(state)&&fs.length>0&&fs.length<=families.length&&
   fs.every(x=>families.includes(x))&&new Set(fs).size===fs.length&&checked>0&&mismatches!==null&&mismatches<=checked&&
   (state==='selectors_match')===(mismatches===0)?{state,families:fs,checked,mismatches}:null;
  const delta=['exact_sequence','membership_differs','order_differs'].includes(deltaState)&&missing!==null&&extra!==null&&
   (deltaState==='membership_differs')===(missing+extra>0)?{state:deltaState,missing,extra}:null;
  const policy=policyBatch(list,results);
  return {page,...(Object.keys(policy).length?{policy_evidence:policy}:{}),result_count:results.length,query_count:integer(list.getAttribute('data-mad4b-query-result-count')),
   bound_items:results.filter(n=>n.getAttribute('data-mad4b-listing-semantic-bound')==='1'&&n.getAttribute('data-mad4b-listing-identity-kind')==='post').length,selector,delta};
 }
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
     node:n,token:n.getAttribute('data-mad4b-listing-filter-batch'),pages:positive(n.getAttribute('data-mad4b-listing-filter-pages')),query:positive(n.getAttribute('data-mad4b-listing-item-query')),
     page:positive(n.getAttribute('data-mad4b-listing-item-page')),
     kind:n.getAttribute('data-mad4b-listing-item-kind'),
     count:n.getAttribute('data-mad4b-listing-loop-count'),
     position:positive(n.getAttribute('data-mad4b-listing-result-position')),
     expected:positive(n.getAttribute('data-mad4b-listing-expected-object')),
     actual:positive(n.getAttribute('data-post-id')),
     match:n.getAttribute('data-mad4b-listing-source-match'),identityKind:n.getAttribute('data-mad4b-listing-identity-kind'),semanticBound:n.getAttribute('data-mad4b-listing-semantic-bound'),termPolicyBound:n.getAttribute('data-mad4b-listing-term-policy-bound')
    }));
    listing={query,marker,page,semanticSignature:semanticSignature(list),token:list.getAttribute('data-mad4b-listing-filter-batch'),pages:list.getAttribute('data-mad4b-listing-filter-pages')==='0'?0:positive(list.getAttribute('data-mad4b-listing-filter-pages')),items,empty:list.matches('.jet-listing-not-found'),count:list.getAttribute('data-mad4b-query-result-count')};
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
  return !!y&&x.node===y.node&&x.token===y.token&&x.pages===y.pages&&x.query===y.query&&x.page===y.page&&x.kind===y.kind&&x.count===y.count&&x.position===y.position&&x.expected===y.expected&&x.actual===y.actual&&x.match===y.match&&x.identityKind===y.identityKind&&x.semanticBound===y.semanticBound&&x.termPolicyBound===y.termPolicyBound;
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
 // The provider appends children of its returned list, discarding the
 // enclosing container. Match the actual native response receipt to DOM items.
 function responseReceipt(row,response){
  try{
   const owner=transports.get(row.transport);
   if(row.generation!=='verified'||!owner||typeof response?.content!=='string'||
      response.content!==row.transport.responseJSON?.content||response.content.length>2097152)return null;
   const template=document.createElement('template');
   template.innerHTML=response.content; // inert, never inserted into document
   const lists=[...template.content.querySelectorAll('.jet-listing-grid__items')].filter(n=>!n.parentElement?.closest('.jet-listing-grid__items'));
   if(lists.length!==1)return null;
   const list=lists[0],integer=k=>{
    const v=list.getAttribute(k);return typeof v==='string'&&/^[1-9][0-9]*$/.test(v)&&Number.isSafeInteger(Number(v))?Number(v):null;
   };
   const token=list.getAttribute('data-mad4b-listing-filter-batch'),page=integer('data-mad4b-listing-render-page'),
    pages=list.getAttribute('data-mad4b-listing-filter-pages')==='0'?0:integer('data-mad4b-listing-filter-pages'),query=integer('data-mad4b-query-result-id');
   if(!/^[a-f0-9]{32}$/.test(token??'')||page!==owner.page||pages===null||(pages!==0&&page>pages)||pages>1000000||query===null||
      ![page,String(page)].includes(response.pagination?.page)||![pages,String(pages)].includes(response.pagination?.max_num_pages)||
      list.children.length>1000)return null;
   const items=[...list.children].filter(n=>n.matches('.jet-listing-grid__item')&&!n.matches('.slick-cloned,.swiper-slide-duplicate'));
   if(items.some(n=>n.getAttribute('data-mad4b-listing-filter-batch')!==token||n.getAttribute('data-mad4b-listing-item-page')!==String(page)||
     n.getAttribute('data-mad4b-listing-filter-pages')!==String(pages)||n.getAttribute('data-mad4b-listing-item-query')!==String(query)))return null;
   if(!items.length){
    if(page!==1||pages!==0||!list.matches('.jet-listing-not-found')||
      list.getAttribute('data-mad4b-query-result-count')!=='0'||
      ![0,'0'].includes(response.pagination?.found_posts))return null;
    return {token,page,pages,query,scope:owner.scope,items:[],empty:true,semanticSignature:semanticSignature(list)};
   }
   if(pages===0||list.matches('.jet-listing-not-found'))return null;
   const fields=['data-mad4b-listing-item-kind','data-mad4b-listing-loop-count','data-mad4b-listing-result-position','data-mad4b-listing-expected-object','data-post-id','data-mad4b-listing-source-match','data-mad4b-listing-identity-kind','data-mad4b-listing-semantic-bound','data-mad4b-listing-term-policy-bound'];
   return {token,page,pages,query,scope:owner.scope,items:items.map(n=>fields.map(k=>n.getAttribute(k))),semantic:semanticBatch(list,items,page),semanticSignature:semanticSignature(list)};
  }catch{return null;}
 }
 function exactRegion(a,b){
  return a&&b&&same(a,b)&&a.listing&&b.listing&&a.listing.query===b.listing.query&&
   a.listing.marker===b.listing.marker&&a.listing.page===b.listing.page&&a.listing.token===b.listing.token&&
   a.listing.pages===b.listing.pages&&a.listing.semanticSignature===b.listing.semanticSignature&&a.listing.count===b.listing.count&&a.listing.empty===b.listing.empty&&
   a.listing.items.length===b.listing.items.length&&a.listing.items.every((x,i)=>sameItem(x,b.listing.items[i]));
 }
 function invalidateCoverage(key,group){
  if(!coverage.has(key)&&coverage.size>=250){complete=false;return;}
  coverage.set(key,{group,state:'unknown'});
 }
 function updateCoverage(key,row,end,verified){
  const previous=coverage.get(key),receipt=row.receipt,b=end?.listing;
  if(!row.before?.listing&&!b&&!previous)return;
  if(!previous&&coverage.size>=250){complete=false;return;}
  // A failed or unbound update invalidates earlier coverage instead of
  // preserving a stale PASS. Only a fresh verified page-one replace reseeds.
  const unknown=()=>invalidateCoverage(key,row.group);
  if(!receipt||!b||row.generation!=='verified'||!['replace','append'].includes(verified)||
     receipt.query!==b.query||!exactRegion(row.after,end)){unknown();return;}
  const added=verified==='replace'?b.items:b.items.slice(row.before.listing.items.length);
  const fields=['data-mad4b-listing-item-kind','data-mad4b-listing-loop-count','data-mad4b-listing-result-position','data-mad4b-listing-expected-object','data-post-id','data-mad4b-listing-source-match','data-mad4b-listing-identity-kind','data-mad4b-listing-semantic-bound','data-mad4b-listing-term-policy-bound'];
  if(added.length!==receipt.items.length||added.some((x,i)=>x.token!==receipt.token||x.pages!==receipt.pages||x.page!==receipt.page||
    fields.some((k,j)=>x.node.getAttribute(k)!==receipt.items[i][j]))){unknown();return;}
  if(receipt.semantic?.policy_evidence)policyObserved=true;
  if(verified==='replace'){
   if(receipt.page!==1||b.token!==receipt.token||b.pages!==receipt.pages||b.semanticSignature!==receipt.semanticSignature){unknown();return;}
   if(receipt.empty&&(!b.empty||b.count!=='0'||b.items.length||b.page!==1)){unknown();return;}
   coverage.set(key,{group:row.group,state:'tracked',scope:receipt.scope,query:receipt.query,pages:receipt.pages,last:receipt.empty?0:1,tokens:new Set([receipt.token]),semantic:receipt.empty?[]:[receipt.semantic],snapshot:end});
   return;
  }
  if(previous?.state!=='tracked'||previous.group!==row.group||previous.scope!==receipt.scope||previous.query!==receipt.query||
    previous.pages!==receipt.pages||receipt.page!==previous.last+1||previous.tokens.has(receipt.token)||!exactRegion(previous.snapshot,row.before)){
   unknown();return;
  }
  previous.last=receipt.page;previous.tokens.add(receipt.token);previous.snapshot=end;
  if(previous.semantic!==null){if(previous.semantic.length>=250)previous.semantic=null;else previous.semantic.push(receipt.semantic);}
 }
 function coverageSnapshot(){
  const rows=[];
  for(const [key,row] of coverage){
   const current=window.JetSmartFilters?.filterGroups?.[key];
   if(row.state!=='tracked'||row.group!==current||!exactRegion(row.snapshot,region(current)))rows.push({state:'unknown',pages:null,observed_pages:0});
   else rows.push({state:row.pages===0?'empty':row.last===row.pages?'covered':'partial',pages:row.pages,observed_pages:row.last});
  }
  return {groups:rows};
 }
 function semanticCoverageSnapshot(structure){
  return {policy_observed:policyObserved,groups:[...coverage.values()].map((row,i)=>({batches:structure.groups[i]?.state==='unknown'?null:row.semantic??null}))};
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
    if(!row&&groups.size>=250){complete=false;return;}
    const before=region(group);
    const next={group,pending:1,updated:false,ambiguous:false,before,after:null,shared:false,serial:++serial,transportCount:0,transport:null,generation:"unknown"};
    if(row){
     const recoverable=row.pending===1&&!row.updated&&!row.ambiguous&&!row.shared&&row.group===group&&
      row.transportCount===1&&row.transport&&transports.get(row.transport)?.finished!==true;
     row.pending++;row.ambiguous=true;
     if(recoverable)row.replacement=next;else delete row.replacement;
     return;
    }
    for(const other of groups.values()){
     if(overlaps(before,other.before)){other.shared=true;next.shared=true;if(other.replacement)other.replacement.shared=true;}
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
    row.receipt=responseReceipt(row,response);
    row.after=region(group);
    row.mode=options&&typeof options==='object'?(options.append===true?'append':options.append===undefined||options.append===false?'replace':null):null;
    return;
   }
   if(--row.pending>0)return;
   groups.delete(key);
   if(row.ambiguous){ambiguous++;if(coverage.has(key)||row.before?.listing)invalidateCoverage(key,group);}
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
    updateCoverage(key,row,end,verified);
    if(verified==='append')appendVerified++;
    else if(verified==='replace')replaceVerified++;
    else if(verified==='not_applicable')listingNotApplicable++;
    else listingUnresolved++;
   }
   else {withoutUpdate++;if(coverage.has(key)||row.before?.listing)invalidateCoverage(key,group);}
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
  const structure=coverageSnapshot();
  return {contract:'mad4b.filter-event-observation.v1',available,attached,initialized,
   complete:complete&&(available?attached&&initialized:bus===null),events,completed,cancelled,without_update:withoutUpdate,
   ambiguous,orphan,pending:groups.size,dom_changed:domChanged,dom_unchanged:domUnchanged,dom_unresolved:domUnresolved,append_verified:appendVerified,replace_verified:replaceVerified,listing_unresolved:listingUnresolved,listing_not_applicable:listingNotApplicable,generation:{attached:transportAttached,verified:generationVerified,stale:generationStale,unresolved:generationUnresolved},coverage:structure,semantic_coverage:semanticCoverageSnapshot(structure)};
 };
}

export function collectFilterEvents(){
 if(typeof window.__mad4bFilterEventObserver==='function')return window.__mad4bFilterEventObserver();
 return {contract:'mad4b.filter-event-observation.v1',available:!!window.JetSmartFilters,attached:false,
  initialized:false,complete:false,events:0,completed:0,cancelled:0,without_update:0,ambiguous:0,orphan:0,pending:0,dom_changed:0,dom_unchanged:0,dom_unresolved:0,append_verified:0,replace_verified:0,listing_unresolved:0,listing_not_applicable:0,generation:{attached:false,verified:0,stale:0,unresolved:0},coverage:{groups:[]}};
}

export function filterEventStatus(row){
 if(!row.complete||row.pending||row.without_update||row.ambiguous||row.orphan)return 'unknown';
 if(!row.events)return 'not_observed';
 return row.available&&row.attached&&row.initialized&&row.completed>0&&row.events===3*row.completed+(row.cancelled??0)?'passed':'unknown';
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

// Full observed page traversal, not business-result or database snapshot proof.
export function filterCoverageStatus(row){
 const event=filterEventStatus(row),groups=row.coverage?.groups;
 if(event==='not_observed')return 'not_observed';
 if(event!=='passed'||!Array.isArray(groups)||filterGenerationStatus(row)!=='passed')return 'unknown';
 if(!groups.length)return row.listing_not_applicable===row.completed?'not_applicable':'unknown';
 return groups.every(g=>g.state==='covered'||g.state==='empty')?'passed':'unknown';
}

// Covered transport pages are not necessarily semantically qualified pages.
export function filterSemanticCoverageStatus(row){
 const structural=filterCoverageStatus(row),groups=row.semantic_coverage?.groups,scopes=row.coverage?.groups;
 if(structural==='not_observed'||structural==='not_applicable')return structural;
 if(!Array.isArray(groups)||!Array.isArray(scopes)||groups.length!==scopes.length||filterGenerationStatus(row)!=='passed'||filterListingStatus(row)!=='passed')return 'unknown';
 let uncertain=structural!=='passed',nonempty=0,failed=false;
 for(let i=0;i<groups.length;i++){
  const scope=scopes[i],batches=groups[i].batches;
  if(scope.state==='empty'){if(!Array.isArray(batches)||batches.length)uncertain=true;continue;}
  nonempty++;
  if(!Array.isArray(batches)||batches.length!==scope.observed_pages||!batches.length){uncertain=true;continue;}
  let family=null;
  for(const [j,b] of batches.entries()){
   const s=b.selector,d=b.delta;
   if(b.page!==j+1||b.query_count!==b.result_count||b.result_count<1||b.bound_items!==b.result_count){uncertain=true;continue;}
   if(s&&s.checked===b.result_count){
    if(s.mismatches)failed=true;
    const key=[...s.families].sort().join(',');
    if(family!==null&&family!==key)uncertain=true;
    family=key;
   }else uncertain=true;
   if(!d||d.state!=='exact_sequence'||d.missing||d.extra)uncertain=true;
  }
 }
 return failed?'failed':uncertain?'unknown':nonempty?'passed':'not_applicable';
}

// Independently scoped policy verdict: no evidence is not a positive claim.
export function filterPolicyCoverageStatus(row){
 const structural=filterCoverageStatus(row),groups=row.semantic_coverage?.groups,scopes=row.coverage?.groups;
 if(!row.semantic_coverage?.policy_observed)return 'not_observed';
 if(structural==='not_observed'||structural==='not_applicable')return structural;
 if(!Array.isArray(groups)||!Array.isArray(scopes)||groups.length!==scopes.length||filterGenerationStatus(row)!=='passed'||filterListingStatus(row)!=='passed')return 'unknown';
 let uncertain=structural!=='passed',failed=false,nonempty=0;
 for(let i=0;i<groups.length;i++){
  const scope=scopes[i],batches=groups[i].batches;
  if(scope.state==='empty')continue;
  nonempty++;
  if(!Array.isArray(batches)||!batches.length||batches.length!==scope.observed_pages){uncertain=true;continue;}
  let signature=null;
  for(const [j,b] of batches.entries()){
   const policies=b.policy_evidence;
   if(b.page!==j+1||b.query_count!==b.result_count||b.result_count<1||!policies||!Object.keys(policies).length){uncertain=true;continue;}
   const kinds=Object.keys(policies).sort().map(k=>[k,policies[k]?.kinds??policies[k]?.kind??null]);
   const current=JSON.stringify(kinds);
   if(signature!==null&&signature!==current)uncertain=true;
   signature=current;
   for(const [key,p] of Object.entries(policies)){
    if(!p||p.bound_items!==b.result_count||(key==='transformation'?p.output:p.returned)!==b.result_count){uncertain=true;continue;}
    if(['owner_scope_mismatch','owner_policy_mismatch'].includes(p.state))failed=true;
    else if(!['owner_scope_match','owner_policy_match'].includes(p.state))uncertain=true;
   }
  }
 }
 return failed?'failed':uncertain?'unknown':nonempty?'passed':'not_applicable';
}
