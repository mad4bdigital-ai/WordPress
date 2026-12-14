'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const asset=fs.readFileSync(path.join(root,'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-rate-widget-lifecycle-2.5.0-20261214.js'),'utf8');
const lab=fs.readFileSync(path.join(root,'packages/mad4b-shared-product-core/mu-plugins/shared-product-core/adapters/rate-actions-styles.php'),'utf8');
const start=asset.indexOf(' function positionRateActions(root)');
const end=asset.indexOf(' function mountHeaderActions(root)',start);
assert.ok(start>0&&end>start);
const lstart=lab.indexOf(' const arrange=()=>{');
const lend=lab.indexOf(' let queued=false;',lstart);
assert.ok(lstart>0&&lend>lstart);
function checkOwner(owner,source){
 let n=0;
 const run=(options={})=>{
  let moves=0,marked=0;
  const card={closest:()=>options.outside?null:{},querySelectorAll(s){
   if(s==='.tour-rate-period-row')return options.missing?[]:options.duplicate?[date,other]:options.nested?[foreign,date]:[date];
   if(s==='.tour-rate-native-actions')return options.actionDuplicate?[action,other]:[action];
   return [];
  }};
  const other={closest:()=>card};
  const foreign={closest:()=>other};
  const date={closest:()=>card,parentElement:{},contains:()=>!!options.contained,insertAdjacentElement(pos,node){
   assert.equal(pos,'afterend');assert.equal(node,action);moves++;action.previousElementSibling=date;
  }};
  const action={closest:()=>card,previousElementSibling:options.already?date:null,contains:()=>false,classList:{add(name){assert.equal(name,'rate-positioned-by-date');marked++;}}};
  const surface={querySelectorAll:()=>options.outside?[]:[card]};
  if(owner==='platform'){
   const fn=vm.runInNewContext(source+'\npositionRateActions',{rateRegionSelector:'#tour_rates,#tour_rates_accordion'});
   fn({querySelectorAll:()=>[card]});fn({querySelectorAll:()=>[card]});
  }else{
   const fn=vm.runInNewContext(source+'\narrange',{document:surface,syncState(){}});
   fn();fn();
  }
  return {moves,marked};
 };
 const cases=[
  ['semantic date row moves original once',{},1,2],
  ['already placed stays in place',{already:true},0,2],
  ['missing anchor leaves original unchanged',{missing:true},0,0],
  ['duplicate date is ambiguous',{duplicate:true},0,0],
  ['duplicate action is ambiguous',{actionDuplicate:true},0,0],
  ['nested card identity is excluded',{nested:true},1,2],
  ['outside provider stays unchanged',{outside:true},0,0],
  ['cyclic relocation denied',{contained:true},0,0],
 ];
 for(const [name,options,moves,marked] of cases){assert.deepEqual(run(options),{moves,marked},name);console.log('PASS '+owner+' '+name);n++;}
 return n;
}
const count=checkOwner('platform',asset.slice(start,end))+checkOwner('lab',lab.slice(lstart,lend));
assert.ok(!asset.includes('elementor-element-f4afb2e'));
console.log('RATE_SEMANTIC_LIFECYCLE_PASS '+count);
