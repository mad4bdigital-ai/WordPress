// Native listing count evidence. No item content, queries, filter values or object IDs.
export function collectListingResults(maxGrids=250){
 const grids=[...document.querySelectorAll('.jet-listing-grid__items')].filter(e=>!e.closest('.slick-cloned,.swiper-slide-duplicate'));
 const integer=(value,min=0)=>typeof value==='string'&&/^(0|[1-9][0-9]*)$/.test(value)&&Number.isSafeInteger(Number(value))&&Number(value)>=min?Number(value):null;
 const rows=[];
 for(const grid of grids.slice(0,maxGrids)){
  const queryId=integer(grid.getAttribute('data-query-id'),1);
  const markerId=integer(grid.getAttribute('data-mad4b-query-result-id'),1);
  const expected=integer(grid.getAttribute('data-mad4b-query-result-count'));
  // Unbound native WP queries are outside this custom-query contract.
  if(queryId===null&&markerId===null&&expected===null)continue;
  const children=[...grid.children].filter(e=>e.classList.contains('jet-listing-grid__item')&&!e.matches('.slick-cloned,.swiper-slide-duplicate'));
  let results=0,staticItems=0,unqualified=0,identityQualified=0,identityMismatch=0;
  const loopCounts=new Set();
  const renderPage=integer(grid.getAttribute('data-mad4b-listing-render-page'),1);
  const nativePage=integer(grid.getAttribute('data-page'),1);
  const nativePages=integer(grid.getAttribute('data-pages'),1);
  const itemPages=new Set();
  let unmarkedPages=0;
  const batches=new Map();
  for(const item of children){
   const kind=item.getAttribute('data-mad4b-listing-item-kind');
   const count=integer(item.getAttribute('data-mad4b-listing-loop-count'));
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
    const position=integer(item.getAttribute('data-mad4b-listing-result-position'),1);
    const kind=item.getAttribute('data-mad4b-listing-identity-kind');
    const expectedId=integer(item.getAttribute('data-mad4b-listing-expected-object'),1);
    const typed=typeof kind==='string'&&/^[a-z][a-z0-9_-]{0,63}$/.test(kind);
    const actualId=integer(item.getAttribute('data-post-id'),1);
    const sourceMatch=item.getAttribute('data-mad4b-listing-source-match');
    if(typed&&position!==null&&expectedId!==null&&actualId!==null&&['0','1'].includes(sourceMatch)){
     identityQualified++;
     if(position!==results||expectedId!==actualId||sourceMatch!=='1')identityMismatch++;
     if(batch){
      batch.identity_qualified_count++;
      if(position!==batch.result_count||expectedId!==actualId||sourceMatch!=='1')batch.identity_mismatch_count++;
     }
    }
   }else staticItems++;
  }
  rows.push({ordinal:rows.length+1,query_id:queryId,marker_query_id:markerId,query_count:expected,
   loop_count:loopCounts.size===1?[...loopCounts][0]:null,conflicting_loop_counts:loopCounts.size>1,
   result_count:results,static_count:staticItems,unqualified_count:unqualified,
   identity_qualified_count:identityQualified,identity_mismatch_count:identityMismatch,
   page_context:{render_page:renderPage,native_page:nativePage,native_pages:nativePages,
    item_pages:[...itemPages].sort((a,b)=>a-b),unmarked_items:unmarkedPages,
    ...(batches.size<=250?{batches:[...batches.values()].sort((a,b)=>a.page-b.page).map(({counts,...b})=>({...b,loop_count:counts.size===1?[...counts][0]:null,conflicting_loop_counts:counts.size>1}))}:{})},
   empty_marker:grid.classList.contains('jet-listing-not-found')});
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
