// Native listing count evidence. No item content, queries, filter values or object IDs.
export function collectListingResults(maxGrids=250){
 const grids=[...document.querySelectorAll('.jet-listing-grid__items')].filter(e=>!e.closest('.slick-cloned,.swiper-slide-duplicate'));
 const integer=(value,min=0)=>typeof value==='string'&&/^(0|[1-9][0-9]*)$/.test(value)&&Number.isSafeInteger(Number(value))&&Number(value)>=min?Number(value):null;
 const families=['post_type','post__in','post__not_in','post_parent','tax_query','meta_query','relation_query','service_eligibility'];
 function parseSemantic(selectorAttrs,deltaAttrs){
  const semantic={};
  if(selectorAttrs.some(x=>x!=null)){
   const [state,f,c,m]=selectorAttrs,checked=integer(c,1),mismatches=integer(m);
   const fs=typeof f==='string'?f.split(','):[];
   semantic.selector=['selectors_match','selector_mismatch'].includes(state)&&fs.length>0&&fs.length<=families.length&&
    fs.every(x=>families.includes(x))&&new Set(fs).size===fs.length&&checked!==null&&checked<=1000&&mismatches!==null&&mismatches<=checked&&
    (state==='selectors_match')===(mismatches===0)?{state,families:fs,checked,mismatches}:null;
  }
  if(deltaAttrs.some(x=>x!=null)){
   const [state,m,e]=deltaAttrs,missing=integer(m),extra=integer(e);
   semantic.delta=['exact_sequence','membership_differs','order_differs'].includes(state)&&missing!==null&&extra!==null&&
    missing<=1000&&extra<=1000&&(state==='membership_differs')===(missing+extra>0)?{state,missing,extra}:null;
  }
  return semantic;
 }
 const rows=[];
 for(const grid of grids.slice(0,maxGrids)){
  const queryId=integer(grid.getAttribute('data-query-id'),1);
  const markerId=integer(grid.getAttribute('data-mad4b-query-result-id'),1);
  const expected=integer(grid.getAttribute('data-mad4b-query-result-count'));
  // Unbound native WP queries are outside this custom-query contract.
  if(queryId===null&&markerId===null&&expected===null)continue;
  const children=[...grid.children].filter(e=>e.classList.contains('jet-listing-grid__item')&&!e.matches('.slick-cloned,.swiper-slide-duplicate'));
  let results=0,staticItems=0,unqualified=0,identityQualified=0,identityMismatch=0;
  let semanticBound=0,termBound=0;
  const loopCounts=new Set();
  const renderPage=integer(grid.getAttribute('data-mad4b-listing-render-page'),1);
  const nativePage=integer(grid.getAttribute('data-page'),1);
  const nativePages=integer(grid.getAttribute('data-pages'),1);
  const itemPages=new Set();
  let unmarkedPages=0;
  const batches=new Map();
  const fragments=new Map();
  let previousFragment=null,fragmentMarked=0,fragmentInvalid=0,fragmentOverflow=false;
  for(const item of children){
   const kind=item.getAttribute('data-mad4b-listing-item-kind');
   const count=integer(item.getAttribute('data-mad4b-listing-loop-count'));
   const token=item.getAttribute('data-mad4b-listing-fragment');
   const bounds=item.getAttribute('data-mad4b-listing-fragment-pages');
   let fragment=null;
   if(token!=null||bounds!=null){
    fragmentMarked++;
    const page=integer(item.getAttribute('data-mad4b-listing-item-page'),1);
    const query=integer(item.getAttribute('data-mad4b-listing-item-query'),1);
    const pages=integer(bounds,1);
    if(typeof token!=='string'||!/^[a-f0-9]{32}$/.test(token)||page===null||query===null||pages===null||
       page>1000000||pages>1000000||count===null||!['result','static'].includes(kind))fragmentInvalid++;
    else if(!fragments.has(token)&&fragments.size>=250)fragmentOverflow=true;
    else{
     if(!fragments.has(token))fragments.set(token,{ordinal:fragments.size+1,page,query,pages,runs:0,marker_conflicts:0,result_count:0,static_count:0,identity_qualified_count:0,identity_mismatch_count:0,counts:new Set(),semanticCount:0,semanticBound:0,semanticConflict:false,semanticSignature:null,semanticReceipt:null});
     fragment=fragments.get(token);
     if(previousFragment!==token)fragment.runs++;
     if(fragment.page!==page||fragment.query!==query||fragment.pages!==pages)fragment.marker_conflicts++;
     fragment.counts.add(count);
     if(kind==='result')fragment.result_count++;else fragment.static_count++;
     if(kind==='result'){
      const selector=['state','families','checked','mismatches'].map(k=>item.getAttribute('data-mad4b-fragment-selector-'+k));
      const delta=['state','missing','extra'].map(k=>item.getAttribute('data-mad4b-fragment-delta-'+k));
      const qc=item.getAttribute('data-mad4b-fragment-query-count');
      if(qc!==null||selector.some(v=>v!=null)||delta.some(v=>v!=null)){
       const signature=JSON.stringify([qc,...selector,...delta]);
       if(fragment.semanticCount&&signature!==fragment.semanticSignature)fragment.semanticConflict=true;
       fragment.semanticCount++;
       fragment.semanticSignature=signature;
       fragment.semanticReceipt={query_count:integer(qc),...parseSemantic(selector,delta)};
       if(item.getAttribute('data-mad4b-listing-semantic-bound')==='1'&&item.getAttribute('data-mad4b-listing-identity-kind')==='post')fragment.semanticBound++;
      }
     }
    }
   }
   previousFragment=fragment?token:null;
   if(count===null||!['result','static'].includes(kind)){unqualified++;continue;}
   loopCounts.add(count);
   const itemPage=integer(item.getAttribute('data-mad4b-listing-item-page'),1);
   let batch=null;
   if(itemPage===null)unmarkedPages++;
   else{
    itemPages.add(itemPage);
    if(!batches.has(itemPage))batches.set(itemPage,{page:itemPage,counts:new Set(),result_count:0,static_count:0,identity_qualified_count:0,identity_mismatch_count:0});
    batch=batches.get(itemPage);batch.counts.add(count);
    if(kind==='result')batch.result_count++;else batch.static_count++;
   }

   if(kind==='result'){
    results++;
    if(item.getAttribute('data-mad4b-listing-term-policy-bound')==='1'&&item.getAttribute('data-mad4b-listing-identity-kind')==='term')termBound++;
    if(item.getAttribute('data-mad4b-listing-semantic-bound')==='1'&&item.getAttribute('data-mad4b-listing-identity-kind')==='post')semanticBound++;
    const position=integer(item.getAttribute('data-mad4b-listing-result-position'),1);
    const kind=item.getAttribute('data-mad4b-listing-identity-kind');
    const expectedId=integer(item.getAttribute('data-mad4b-listing-expected-object'),1);
    const typed=typeof kind==='string'&&/^[a-z][a-z0-9_-]{0,63}$/.test(kind);
    const actualId=integer(item.getAttribute('data-post-id'),1);
    const sourceMatch=item.getAttribute('data-mad4b-listing-source-match');
    if(typed&&position!==null&&expectedId!==null&&actualId!==null&&['0','1'].includes(sourceMatch)){
     identityQualified++;
     if(position!==results||expectedId!==actualId||sourceMatch!=='1')identityMismatch++;
     if(fragment){
      fragment.identity_qualified_count++;
      if(position!==fragment.result_count||expectedId!==actualId||sourceMatch!=='1')fragment.identity_mismatch_count++;
     }
     if(batch){
      batch.identity_qualified_count++;
      if(position!==batch.result_count||expectedId!==actualId||sourceMatch!=='1')batch.identity_mismatch_count++;
     }
    }
   }else staticItems++;
  }
  const selectorAttrs=['state','families','checked','mismatches'].map(k=>grid.getAttribute('data-mad4b-query-selector-'+k));
  const deltaAttrs=['state','missing','extra'].map(k=>grid.getAttribute('data-mad4b-query-native-page-'+k));
  const semantic=parseSemantic(selectorAttrs,deltaAttrs);
  if(Object.keys(semantic).length)semantic.bound_items=semanticBound;
  const policies={};
  for(const [key,prefix,kind,bound] of [
   ['post_scope','wp-scope','service_post_type_scope',semanticBound],
   ['term_scope','term-scope','home_destination_include',termBound]
  ]){
   const attrs=['state','kind','allowed','returned','outside'].map(k=>grid.getAttribute('data-mad4b-query-'+prefix+'-'+k));
   if(attrs.every(x=>x===null))continue;
   const [state,k]=attrs,[allowed,returned,outside]=attrs.slice(2).map(x=>integer(x));
   policies[key]=['owner_scope_match','owner_scope_mismatch'].includes(state)&&k===kind&&
    allowed!==null&&allowed<=10000&&returned!==null&&returned<=1000&&outside!==null&&outside<=returned&&
    (state!=='owner_scope_match'||outside===0)?{state,kind,allowed,returned,outside,bound_items:bound}:null;
  }
  const policyAttrs=['state','kind','stages','input','output','removed'].map(k=>grid.getAttribute('data-mad4b-query-policy-'+k));
  if(policyAttrs.some(x=>x!==null)){
   const [state,kind]=policyAttrs;
   const kinds=typeof kind==='string'?kind.split(','):[];
   const [stages,input,output,removed]=policyAttrs.slice(2).map(x=>integer(x));
   const known=['service_channel_visibility','recommendation_audience_visibility'];
   policies.transformation=['owner_policy_match','owner_policy_mismatch'].includes(state)&&stages!==null&&stages>0&&
    stages===kinds.length&&kinds.every(k=>known.includes(k))&&new Set(kinds).size===kinds.length&&
    input!==null&&input<=1000&&output!==null&&output<=1000&&removed!==null&&removed<=2000&&
    (state!=='owner_policy_match'||input-output===removed)?{state,kinds,input,output,removed,bound_items:semanticBound}:null;
  }
  rows.push({ordinal:rows.length+1,query_id:queryId,marker_query_id:markerId,query_count:expected,
   loop_count:loopCounts.size===1?[...loopCounts][0]:null,conflicting_loop_counts:loopCounts.size>1,
   result_count:results,static_count:staticItems,unqualified_count:unqualified,
   identity_qualified_count:identityQualified,identity_mismatch_count:identityMismatch,
   page_context:{render_page:renderPage,native_page:nativePage,native_pages:nativePages,
    item_pages:[...itemPages].sort((a,b)=>a-b),unmarked_items:unmarkedPages,
    ...(batches.size<=250?{batches:[...batches.values()].sort((a,b)=>a.page-b.page).map(({counts,...b})=>({...b,loop_count:counts.size===1?[...counts][0]:null,conflicting_loop_counts:counts.size>1}))}:{})},
   ...(fragmentMarked?{fragment_context:{marked_items:fragmentMarked,invalid_items:fragmentInvalid,complete:!fragmentOverflow,
    groups:[...fragments.values()].map(({counts,semanticCount,semanticBound,semanticConflict,semanticSignature,semanticReceipt,...f})=>({...f,loop_count:counts.size===1?[...counts][0]:null,conflicting_loop_counts:counts.size>1,...(semanticCount?{semantic:{marked_items:semanticCount,bound_items:semanticBound,conflict:semanticConflict,query_count:semanticConflict?null:semanticReceipt.query_count,selector:semanticConflict?null:semanticReceipt.selector??null,delta:semanticConflict?null:semanticReceipt.delta??null}}:{})}))}}:{}),
   ...(Object.keys(semantic).length?{semantic}:{}),
   ...(Object.keys(policies).length?{policy_evidence:policies}:{}),
   empty_marker:grid.classList.contains('jet-listing-not-found'),
   pagination:{native_page:integer(grid.getAttribute('data-mad4b-native-page'),1),native_pages:integer(grid.getAttribute('data-mad4b-native-pages'),1),
    actual_page:integer(grid.getAttribute('data-page'),1),actual_pages:integer(grid.getAttribute('data-pages'),1)}});
 }
 return {contract:'mad4b.listing-result-observation.v1',complete:grids.length<=maxGrids,groups:rows};
}

// Older count-only packets remain readable. A page marker, when present,
 // is bound to a single native render; appended/mixed pages require their own evidence.
export function listingPageContext(row){
 const p=row.page_context;
 if(!p)return 'legacy';
 if(p.render_page===null&&p.native_page===null&&p.native_pages===null&&!p.item_pages.length)return 'legacy';
 if(p.render_page===null||p.unmarked_items>0||row.unqualified_count>0)return 'unresolved';
 if(p.native_page!==null&&p.native_page!==p.render_page)return 'unresolved';
 if(p.native_pages!==null&&p.render_page>p.native_pages)return 'unresolved';
 if(p.item_pages.length>1||p.item_pages.some(x=>x!==p.render_page))return 'multi_page';
 if(!row.empty_marker&&row.result_count>0&&p.item_pages.length!==1)return 'unresolved';
 return 'single_page';
}
export function compareListingResult(row,settled=true){
 if(!settled||row.query_id===null||row.marker_query_id!==row.query_id||row.query_count===null||
  row.unqualified_count>0||row.conflicting_loop_counts||!['legacy','single_page'].includes(listingPageContext(row)))return 'unknown';
 if(row.empty_marker){
  if(row.result_count||row.static_count)return 'failed';
  return row.query_count===0?'passed':'unknown';
 }
 // A native loop is allowed to change the original query count. Require its
 // own marker and compare the final direct item count, not the raw query count.
 if(row.loop_count===null)return 'unknown';
 return row.result_count===row.loop_count?'passed':'failed';
}


export function compareListingIdentity(row,settled=true){
 if(compareListingResult(row,settled)!=='passed')return 'unknown';
 if(row.identity_mismatch_count>0)return 'failed';
 return row.identity_qualified_count===row.result_count?'passed':'unknown';
}


// A container receipt alone cannot certify the later listing loop.
function semanticBound(row,settled){
 return listingPageContext(row)==='single_page'&&compareListingIdentity(row,settled)==='passed'&&
  row.query_count===row.result_count&&row.semantic?.bound_items===row.result_count;
}
export function compareListingSelectors(row,settled=true){
 if(!row.semantic||!Object.hasOwn(row.semantic,'selector'))return 'not_observed';
 const s=row.semantic.selector;
 if(!s||!semanticBound(row,settled)||s.checked!==row.result_count||!row.result_count)return 'unknown';
 return s.mismatches?'failed':'passed';
}
export function compareListingNativePage(row,settled=true){
 if(!row.semantic||!Object.hasOwn(row.semantic,'delta'))return 'not_observed';
 const d=row.semantic.delta;
 if(!d||!semanticBound(row,settled)||d.extra>row.result_count||
    row.result_count+d.missing-d.extra>1000)return 'unknown';
 // Differences can be authored filters; do not classify them as defects.
 return d.state==='exact_sequence'?'passed':'unknown';
}

// Scope evidence covers only a settled, nonempty, identity-bound page.
export function compareListingPolicy(row,key,settled=true){
 if(!row.policy_evidence||!Object.hasOwn(row.policy_evidence,key))return 'not_observed';
 const receipt=row.policy_evidence[key];
 if(!receipt||!settled||listingPageContext(row)!=='single_page'||compareListingIdentity(row,settled)!=='passed'||
  row.result_count===0||row.query_count!==row.result_count||receipt.bound_items!==row.result_count||
  (key==='transformation'?receipt.output:receipt.returned)!==row.result_count)return 'unknown';
 return ['owner_scope_mismatch','owner_policy_mismatch'].includes(receipt.state)?'failed':'passed';
}

// A lazy wrapper is a native pending state, not a result set with zero items.
// Only count the wrappers; never inspect their signed settings or request data.
export function collectLazyListingState(max=250){
 const pending=[...document.querySelectorAll('.jet-listing-grid--lazy-load[data-lazy-load],.jet-listing.jet-listing-grid-loading')]
  .filter(e=>!e.closest('.slick-cloned,.swiper-slide-duplicate'));
 return {pending:Math.min(pending.length,max),complete:pending.length<=max};
}

export function compareListingPagination(row,initial=true){
 if(!initial||row.query_id===null||row.marker_query_id!==row.query_id||row.query_count===null)return 'unknown';
 if(row.empty_marker)return row.query_count===0?'not_applicable':'unknown';
 const p=row.pagination;
 if(!p||![p.native_page,p.native_pages,p.actual_page,p.actual_pages].every(v=>Number.isSafeInteger(v)&&v>0)||p.native_page>p.native_pages)return 'unknown';
 return p.native_page===p.actual_page&&p.native_pages===p.actual_pages?'passed':'failed';
}

// Local fragment structure only. Filter generation and complete cumulative scope
// are deliberately not certified by DOM markers, even with contiguous pages.
export function compareListingFragments(row,settled=true){
 const f=row.fragment_context;
 if(!f)return 'not_observed';
 if(!settled||!f.complete||f.invalid_items||row.query_id===null||row.query_id!==row.marker_query_id)return 'unknown';
 let previous=row.page_context?.render_page??null;
 const seen=new Set();
 const base=previous;
 let uncertain=previous===null||row.unqualified_count>0||row.page_context?.unmarked_items>0;
 for(const g of f.groups){
  if(g.runs!==1||g.marker_conflicts||g.query!==row.query_id||g.page>g.pages||seen.has(g.page)||
     g.conflicting_loop_counts||g.result_count!==g.loop_count||g.identity_mismatch_count>0)return 'failed';
  if(previous!==null&&g.page<=previous)return 'failed';
  if(previous===null||g.page!==previous+1||g.identity_qualified_count!==g.result_count||!g.result_count)uncertain=true;
  if(row.pagination?.native_pages!==g.pages)uncertain=true;
  previous=g.page;seen.add(g.page);
 }
 const batches=row.page_context?.batches;
 if(!Array.isArray(batches)||!batches.some(b=>b.page===base)||batches.some(b=>b.page!==base&&!f.groups.some(g=>g.page===b.page&&g.result_count===b.result_count&&g.static_count===b.static_count))||f.groups.some(g=>!batches.some(b=>g.page===b.page&&g.result_count===b.result_count&&g.static_count===b.static_count)))uncertain=true;
 return uncertain||!f.groups.length?'unknown':'passed';
}

// Each direct fragment is a locally bound native page. No transport scope or
// cumulative database proof is implied by this diagnostic.
export function compareListingFragmentSemantics(row,settled=true){
 const f=row.fragment_context;
 if(!f)return 'not_observed';
 if(compareListingFragments(row,settled)!=='passed')return 'unknown';
 let uncertain=false,failed=false;
 for(const g of f.groups){
  const s=g.semantic;
  if(!s||s.conflict||s.marked_items!==g.result_count||s.bound_items!==g.result_count||s.query_count!==g.result_count){uncertain=true;continue;}
  if(!s.selector||s.selector.checked!==g.result_count)uncertain=true;
  else if(s.selector.mismatches)failed=true;
  if(!s.delta||s.delta.state!=='exact_sequence'||s.delta.missing||s.delta.extra)uncertain=true;
 }
 return failed?'failed':uncertain?'unknown':'passed';
}
