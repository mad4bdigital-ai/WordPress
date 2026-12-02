// Compare the native indexer's applied counts with its own rendered counters.
// The newest global index is not necessarily the applied index (never/other_changed).
// No labels, option values, index keys or individual counts leave the browser.
export function collectFilterIndexerState({maxFilters=250,maxItems=5000}={}){
 const result={contract:'mad4b.filter-indexer-observation.v1',complete:true,filters:0,items:0,matched:0,mismatched:0,unresolved:0,pending_filters:0,unresolved_filters:0};
 const native=window.JetSmartFilters;
 if(!native){
  if(document.querySelector('.jet-filter-indexed'))result.complete=false;
  return result;
 }
 const registry=native.filterGroups;
 if(!registry||typeof registry!=='object'||Array.isArray(registry)){result.complete=false;return result;}
 const seen=new Set();
 for(const [key,group] of Object.entries(registry)){
  if(!Array.isArray(group?.filters)){result.complete=false;continue;}
  for(const filter of group.filters){
   if(!filter||filter.isAdditional===true||seen.has(filter))continue;
   seen.add(filter);
   try{
    const indexer=filter.indexer;
    if(!indexer){
     if(filter.$container?.hasClass('jet-filter-indexed')){result.complete=false;}
     continue;
    }
    if(indexer.isCounter===false)continue;
    if(result.filters>=maxFilters){result.complete=false;return result;}
    result.filters++;
    if(group.isAjaxLoading===true){result.pending_filters++;continue;}
    if(group.isAjaxLoading!==false||indexer.filter!==filter||indexer.isCounter!==true||
       key!==filter.provider+'/'+filter.queryId||!indexer.currentIndexerData||
       typeof indexer.currentIndexerData!=='object'||Array.isArray(indexer.currentIndexerData)){
     result.unresolved_filters++;continue;
    }
    const data=indexer.currentIndexerData;
    const nodes=indexer.$items?.toArray();
    if(!Array.isArray(nodes)||!nodes.length){result.unresolved_filters++;continue;}
    const before=result.items;
    for(const node of nodes){
     if(!node?.value)continue; // native skips empty option values
     if(node.tagName==='OPTION'&&(node.getAttribute('loading-item')===''||node.getAttribute('value')===''))continue;
     if(result.items>=maxItems){result.complete=false;return result;}
     result.items++;
     try{
      const raw=Object.prototype.hasOwnProperty.call(data,node.value)?data[node.value]:0;
      const expected=typeof raw==='number'?raw:typeof raw==='string'&&/^(0|[1-9][0-9]*)$/.test(raw)?Number(raw):null;
      if(!node.isConnected||!Number.isSafeInteger(expected)||expected<0){result.unresolved++;continue;}
      let equal;
      if(node.tagName==='INPUT'){
       const row=node.closest(indexer.rowSelector);
       const counters=row?.querySelectorAll(indexer.counterSelector+' .value');
       if(!counters||counters.length!==1){result.unresolved++;continue;}
       equal=counters[0].textContent===String(expected);
      }else if(node.tagName==='OPTION'){
       const jq=window.jQuery;
       if(typeof jq!=='function'){result.unresolved++;continue;}
       const option=jq(node),label=option.data('label'),prefix=option.data('counter-prefix'),suffix=option.data('counter-suffix');
       if([label,prefix,suffix].some(v=>typeof v!=='string'&&typeof v!=='number')){result.unresolved++;continue;}
       equal=option.text()===String(label)+' '+String(prefix)+String(expected)+String(suffix);
      }else{result.unresolved++;continue;}
      if(equal)result.matched++;else result.mismatched++;
     }catch{result.unresolved++;}
    }
    if(result.items===before)result.unresolved_filters++;
   }catch{result.complete=false;}
  }
 }
 return result;
}
export function filterIndexerStatus(row){
 if(!row.complete||row.pending_filters||row.unresolved_filters||row.unresolved)return 'unknown';
 if(row.mismatched)return 'failed';
 if(row.items>0&&row.matched===row.items)return 'passed';
 return row.filters?'unknown':'not_applicable';
}

// Verify native indexer-owned rule markers, not effective CSS visibility.
// Selection and nonempty descendants are native exceptions to zero-count rules.
export function collectFilterIndexerRules({maxFilters=250,maxItems=5000}={}){
 const result={contract:'mad4b.filter-indexer-rules.v1',complete:true,filters:0,items:0,matched:0,mismatched:0,unresolved:0,pending_filters:0,unresolved_filters:0};
 const native=window.JetSmartFilters;
 if(!native){if(document.querySelector('.jet-filter-indexed'))result.complete=false;return result;}
 const registry=native.filterGroups;
 if(!registry||typeof registry!=='object'||Array.isArray(registry)){result.complete=false;return result;}
 const seen=new Set();
 for(const [key,group] of Object.entries(registry)){
  if(!Array.isArray(group?.filters)){result.complete=false;continue;}
  for(const filter of group.filters){
   if(!filter||filter.isAdditional===true||seen.has(filter))continue;
   seen.add(filter);
   try{
    const indexer=filter.indexer;
    if(!indexer){if(filter.$container?.hasClass('jet-filter-indexed'))result.complete=false;continue;}
    if(indexer.indexerRule==='show')continue;
    if(result.filters>=maxFilters){result.complete=false;return result;}
    result.filters++;
    if(group.isAjaxLoading===true){result.pending_filters++;continue;}
    const rule=indexer.indexerRule,data=indexer.currentIndexerData,jq=window.jQuery;
    if(group.isAjaxLoading!==false||indexer.filter!==filter||key!==filter.provider+'/'+filter.queryId||
       !['hide','disable'].includes(rule)||!data||typeof data!=='object'||Array.isArray(data)||
       typeof jq!=='function'||typeof indexer.isSelectedItem!=='function'||typeof indexer.hasNonEmptyNestedItems!=='function'){
     result.unresolved_filters++;continue;
    }
    const nodes=indexer.$items?.toArray();
    if(!Array.isArray(nodes)||!nodes.length){result.unresolved_filters++;continue;}
    const before=result.items;
    for(const node of nodes){
     if(!node?.value)continue;
     if(result.items>=maxItems){result.complete=false;return result;}
     result.items++;
     try{
      const raw=Object.prototype.hasOwnProperty.call(data,node.value)?data[node.value]:0;
      // Preserve native JS truthiness for canonical numeric strings as well
      // as numbers; an invalid provider count is not a verified zero.
      const numeric=typeof raw==='number'?raw:typeof raw==='string'&&/^(0|[1-9][0-9]*)$/.test(raw)?Number(raw):null;
      if(!node.isConnected||!Number.isSafeInteger(numeric)||numeric<0||!['INPUT','OPTION'].includes(node.tagName)){
       result.unresolved++;continue;
      }
      const $item=jq(node),selected=indexer.isSelectedItem($item);
      const $row=node.tagName==='INPUT'?$item.closest(indexer.rowSelector):$item;
      if(typeof selected!=='boolean'||$row.length!==1){result.unresolved++;continue;}
      const nested=indexer.hasNonEmptyNestedItems($row);
      if(typeof nested!=='boolean'){result.unresolved++;continue;}
      const expected=!raw&&!selected&&!nested;
      let equal=$row.hasClass('jet-filter-row-'+rule)===expected;
      if(node.tagName==='OPTION'){
       if(rule==='hide')equal=equal&&($item.parent('span.jet-filter-row-hide').length>0)===expected;
       else equal=equal&&node.hasAttribute('disabled')===expected;
      }
      if(equal)result.matched++;else result.mismatched++;
     }catch{result.unresolved++;}
    }
    if(result.items===before)result.unresolved_filters++;
   }catch{result.complete=false;}
  }
 }
 return result;
}
