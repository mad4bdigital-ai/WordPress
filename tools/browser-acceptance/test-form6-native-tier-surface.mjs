import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { createHash } from 'node:crypto';
import { fileURLToPath } from 'node:url';
const root=new URL('../../',import.meta.url);
const source=fs.readFileSync(new URL('packages/mad4b-shared-product-core/mu-plugins/shared-product-core/assets/presentation-fluent-quote-v1.js',root),'utf8');
const native=fs.readFileSync(new URL('wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/assets/presentation-fluent-quote-v1.js',root),'utf8');
// The source-only snapshot is historical. Verify its recorded bytes separately
// and run the same behavioral assertions on both independent owners.
const manifest=JSON.parse(fs.readFileSync(new URL('packages/mad4b-shared-product-core/release-manifest.json',root),'utf8'));
assert.equal(manifest.status,'source-only-candidate');
assert.equal(manifest.deploy_automatically,false);
const hash=value=>createHash('sha256').update(value).digest('hex');
const historical=manifest.version==='0.1.5'?manifest:JSON.parse(fs.readFileSync(new URL('packages/mad4b-shared-product-core/docs/snapshots/0.1.5/release-manifest.json',root),'utf8'));
assert.equal(historical.version,'0.1.5');
assert.equal(historical.status,'source-only-candidate');
assert.equal(historical.deploy_automatically,false);
assert.equal(hash(source),historical.integration_candidate.native_commerce_asset_sha256,'Frozen 0.1.5 historical asset identity');
const sourceManifest=fs.readFileSync(new URL('packages/mad4b-shared-product-core/source-files.sha256',root),'utf8');
assert.equal(hash(sourceManifest),manifest.source_manifest_sha256,'Current source manifest identity');
const row=sourceManifest.split('\n').filter(line=>line.endsWith('  shared-product-core/assets/presentation-fluent-quote-v1.js'));
assert.equal(row.length,1);
assert.equal(row[0].split('  ')[0],hash(source),'Current Form 6 asset identity');
function verifySurface(source,owner){
console.log('FORM6_OWNER='+owner);
// Exercise the actual source functions with isolated DOM and broker doubles.
const start=source.indexOf(' const tierNames=');
const end=source.indexOf(' document.addEventListener(\'click\',e=>{',start);
assert.ok(start>0&&end>start);
let rows=[],buttons=[],selected=11,accept=true,rendered=0,scheduled=0,events=0,dateReady=true;
const create=(rate,tier,opts={})=>({
 isConnected:true,disabled:false,dataset:{rateId:String(rate)},style:{},...opts,
 classList:{contains:x=>x==='tour-occupancy-'+tier,add(){},remove(){},toggle(){}},
 closest(x){return x.startsWith('[hidden]')?(opts.hidden?{}:null):{dataset:{postId:String(rate)}};},
 getBoundingClientRect:()=>({width:100,height:opts.zero?0:50}),
 getAttribute:k=>opts.ariaDisabled?'true':null,
 removeAttribute(){},setAttribute(){rendered++;}
});
const form=create(0,'');
const state={sourcePending:false,sourceNeedsApply:false,sourceContext:{source:'rate',eligible_rate_ids:[11,12]},occupancy:{value:'',dispatchEvent(){events++;}}};
const forms=new Set([form]),states=new Map([[form,state]]);
const cfg={tourId:5,rateChoices:[{id:11},{id:12}]};
const ctx={cfg,forms,states,language:'en',messages:{en:{single:'Single',double:'Double'}},
 asRateId:v=>/^\d+$/.test(String(v??''))&&Number(v)>0?Number(v):null,
 pricedTiers:rate=>rate===11?['single','double']:rate===12?['single']:[],
 getComputedStyle:node=>({visibility:'visible',display:'block',opacity:'1',...node.style}),
 document:{querySelectorAll:s=>s.includes('mad4b-rate-header-select')?buttons:rows,
 dispatchEvent:e=>{if(accept)selected=e.detail.rateId;}},
 broker:{getSnapshot:()=>({selectedRateId:selected})},CustomEvent:class {constructor(t,o){this.detail=o.detail}},
 Event:class {},appliedDateReadyForQuote:()=>dateReady,effectivePricingMode:()=>state.sourceContext.source==='rate'?'existing_rates':'unavailable',
 schedule:()=>scheduled++};
const api=vm.runInNewContext(source.slice(start,end)+'\n({tierRowVisible,eligibleNativeRate,nativeTierAvailable,nativeRateButtonsCover,chooseOriginalPriceTier})',ctx);
let n=0;function check(name,fn){fn();n++;console.log('PASS '+name);}
const single=create(11,'single'),double=create(11,'double'),other=create(12,'single');
rows=[single];
check('partial tier coverage retains fallback',()=>assert.equal(api.nativeTierAvailable(state,11),false));
rows.push(double,other);
check('all visible priced tiers cover the native surface',()=>assert.equal(api.nativeTierAvailable(state,11),true));
rows[1]=create(11,'double',{hidden:true});
check('hidden tier retains fallback',()=>assert.equal(api.nativeTierAvailable(state,11),false));
check('zero height tier is unavailable',()=>assert.equal(api.tierRowVisible(create(11,'double',{zero:true})),false));
rows[1]=double;
buttons=[create(11,'')];
check('partial Rate buttons retain selector',()=>assert.equal(api.nativeRateButtonsCover(state),false));
buttons.push(create(12,'',{ariaDisabled:true}));
check('disabled Rate button retains selector',()=>assert.equal(api.nativeRateButtonsCover(state),false));
buttons[1]=create(12,'');
check('all eligible Rate buttons cover selector',()=>assert.equal(api.nativeRateButtonsCover(state),true));
state.sourcePending=true;
check('pending source disables card choice',()=>{api.chooseOriginalPriceTier(single);assert.equal(events,0);});
state.sourcePending=false;dateReady=false;
check('unapplied date cannot choose a tier',()=>{api.chooseOriginalPriceTier(single);assert.equal(events,0);});
dateReady=true;accept=false;
check('broker rejection preserves choice',()=>{api.chooseOriginalPriceTier(other);assert.equal(events,0);assert.equal(state.occupancy.value,'');});
accept=true;
check('accepted explicit card choice only',()=>{api.chooseOriginalPriceTier(other);assert.equal(selected,12);assert.equal(state.occupancy.value,'single');assert.equal(events,1);assert.equal(scheduled,1);});
const second=create(0,'');forms.add(second);states.set(second,state);
check('ambiguous visible forms cannot be mutated',()=>{api.chooseOriginalPriceTier(double);assert.equal(events,1);});
forms.delete(second);
state.sourceContext.eligible_rate_ids=[12];
check('ineligible Rate cannot be selected',()=>{api.chooseOriginalPriceTier(single);assert.equal(events,1);});
console.log('FORM6_NATIVE_TIER_SURFACE_PASS='+n);
}
verifySurface(source,'frozen-local-lab');
verifySurface(native,'native-commerce');
