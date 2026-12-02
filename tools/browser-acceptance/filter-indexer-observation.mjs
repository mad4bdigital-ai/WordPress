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
 const result={contract:'mad4b.filter-indexer-rules.v1',complete:true,filters:0,items:0,matched:0,mismatched:0,unresolved:0,pending_filters:0,unresolved_filters:0,effects:{matched:0,mismatched:0,external:0,unresolved:0}};
 // Inspect the local native CSS rule separately from inherited visibility.
 // Pointer suppression is not proof of keyboard or assistive-tech behavior.
 function effect(node,row,rule,expected){
  try{
   let target=row[0];
   if(!target?.isConnected)return 'unresolved';
   if(node.tagName==='OPTION'){
    if(rule==='disable'){
     const disabled=node.matches(':disabled');
     return expected?(disabled?'matched':'mismatched'):(disabled?'external':'matched');
    }
    if(expected){
     const wrapper=node.parentElement;
     if(!wrapper?.matches('span.jet-filter-row-hide'))return 'unresolved';
     return getComputedStyle(wrapper).display==='none'?'matched':'mismatched';
    }
    // Check the option CSS and its owning select, not popup geometry.
    if(getComputedStyle(node).display==='none')return 'external';
    target=node.closest('select');
    if(!target?.isConnected)return 'unresolved';
   }
   const local=getComputedStyle(target);
   if(expected&&rule==='hide')return local.display==='none'?'matched':'mismatched';
   if(expected&&rule==='disable'){
    if(local.pointerEvents!=='none')return 'mismatched';
    const controls=target.querySelectorAll('input,label,button,a,select,textarea,[tabindex]');
    if(controls.length>100)return 'unresolved';
    return Array.from(controls).some(el=>getComputedStyle(el).pointerEvents!=='none')?'mismatched':'matched';
   }
   let depth=0;
   for(let el=target;el;el=el.parentElement){
    if(++depth>128)return 'unresolved';
    const style=getComputedStyle(el);
    if(style.display==='none'||style.contentVisibility==='hidden'||Number(style.opacity)===0||
       (rule==='disable'&&style.pointerEvents==='none'))return 'external';
   }
   if(local.visibility==='hidden'||local.visibility==='collapse'||target.closest('[inert]'))return 'external';
   return target.getClientRects().length>0?'matched':'unresolved';
  }catch{return 'unresolved';}
 }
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
       result.unresolved++;result.effects.unresolved++;continue;
      }
      const $item=jq(node),selected=indexer.isSelectedItem($item);
      const $row=node.tagName==='INPUT'?$item.closest(indexer.rowSelector):$item;
      if(typeof selected!=='boolean'||$row.length!==1){result.unresolved++;result.effects.unresolved++;continue;}
      const nested=indexer.hasNonEmptyNestedItems($row);
      if(typeof nested!=='boolean'){result.unresolved++;result.effects.unresolved++;continue;}
      const expected=!raw&&!selected&&!nested;
      let equal=$row.hasClass('jet-filter-row-'+rule)===expected;
      if(node.tagName==='OPTION'){
       if(rule==='hide')equal=equal&&($item.parent('span.jet-filter-row-hide').length>0)===expected;
       else equal=equal&&node.hasAttribute('disabled')===expected;
      }
      if(equal){result.matched++;result.effects[effect(node,$row,rule,expected)]++;}
      else{result.mismatched++;result.effects.unresolved++;}
     }catch{result.unresolved++;result.effects.unresolved++;}
    }
    if(result.items===before)result.unresolved_filters++;
   }catch{result.complete=false;}
  }
 }
 return result;
}


export function filterIndexerEffectStatus(row){
 if(!row.effects||!row.complete||row.pending_filters||row.unresolved_filters)return 'unknown';
 if(row.effects.mismatched)return 'failed';
 if(row.effects.external||row.effects.unresolved)return 'unknown';
 if(row.items>0&&row.effects.matched===row.items)return 'passed';
 return row.filters?'unknown':'not_applicable';
}
