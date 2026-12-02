// Passive snapshot of the native JetSmartFilters registry. No filter values,
// selectors, request payloads or provider identifiers leave the browser.
export function collectFilterProviderState(maxGroups=250){
 const result={contract:'mad4b.filter-provider-observation.v1',available:false,complete:true,
  groups:0,ready:0,pending:0,missing:0,ambiguous:0,unresolved:0};
 const native=window.JetSmartFilters;
 if(!native){
  if(document.querySelector('[jsf-filter]'))result.complete=false;
  return result;
 }
 result.available=true;
 const registry=native.filterGroups;
 if(!registry||typeof registry!=='object'||Array.isArray(registry)){result.complete=false;return result;}
 const groups=Object.entries(registry);
 result.complete=groups.length<=maxGroups;
 for(const [key,group] of groups.slice(0,maxGroups)){
  result.groups++;
  try{
   if(!group||typeof group.provider!=='string'||typeof group.queryId!=='string'||
      key!==group.provider+'/'+group.queryId||!Array.isArray(group.filters)||
      typeof group.isAjaxLoading!=='boolean'||typeof group.getProvider!=='function'){
    result.unresolved++;continue;
   }
   if(group.isAjaxLoading){result.pending++;continue;}
   // Use the native provider resolver, not a guessed selector or Query Builder ID.
   const nodes=group.getProvider();
   if(!nodes||typeof nodes.toArray!=='function'){result.unresolved++;continue;}
   const attached=nodes.toArray().filter(node=>node?.isConnected===true);
   if(attached.length===0){result.missing++;continue;}
   if(attached.length!==1){result.ambiguous++;continue;}
   if(!group.filters.length){result.unresolved++;continue;}
   result.ready++;
  }catch{result.unresolved++;}
 }
 return result;
}

export function filterProviderStatus(row){
 if(!row.complete||row.pending||row.missing||row.ambiguous||row.unresolved)return 'unknown';
 return row.available&&row.groups>0&&row.ready===row.groups?'passed':'not_applicable';
}
