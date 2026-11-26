'use strict';
const fs=require('node:fs'), vm=require('node:vm'), path=require('node:path'), assert=require('node:assert/strict');
const root=path.join(__dirname,'../wp-content/plugins/mad4b-jetengine/modules/functional-modes');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');
const source=read('assets/functional-modes.js');
const section=source.slice(source.indexOf('const PRICING_FIELD_GROUPS='),source.indexOf('const aliases = new Map'));
const ctx=vm.createContext({isPricing:true});
vm.runInContext(section+';globalThis.classify=classify;globalThis.groups=PRICING_FIELD_GROUPS;',ctx);
function ck(label,fn){fn();console.log('PASS '+label);}
ck('each registered policy key has one owner',()=>{const all=Object.values(ctx.groups).flat();assert.equal(new Set(all).size,all.length);for(const [group,keys] of Object.entries(ctx.groups))for(const name of keys)assert.equal(ctx.classify({name}),group);});
ck('future unclassified field remains visible in Advanced',()=>assert.equal(ctx.classify({name:'future_native_price_policy'}),'advanced'));
ck('currency stays with native catalog and optional override',()=>assert.equal(ctx.classify({name:'default_currency'}),'advanced'));
ck('non-pricing pages preserve general classifier',()=>{const other=vm.createContext({isPricing:false});vm.runInContext(section+';globalThis.classify=classify;',other);assert.equal(other.classify({name:'hero_image'}),'design');assert.equal(other.classify({name:'new_payment_gateway'}),'operations');});
ck('native filtered controls have explicit CSS precedence',()=>assert.match(read('assets/functional-modes.css'),/mad4b-ws-filtered\[data-control-name\]\s*\{\s*display:none!important/));
ck('collapsed pricing repeaters skip background preview',()=>assert.match(read('assets/repeater-overview.js'),/if \(compactPricing && !sections\.some\(s => s\.disclosure\?\.open\)\) return/));
ck('optional Recipe module guarded before enqueue',()=>assert.match(read('class-field-modes.php'),/if \(class_exists\('MAD4B_JetEngine_Recipe_Registry_V1', false\)\) \{/));
ck('native Pricing Lab package inspector hook retained',()=>assert.ok(read('class-pricing-lab.php').includes("do_action('mad4b/pricing-lab/before-root')")));
ck('quote testing remains admin-scoped',()=>assert.match(read('class-pricing-lab.php'),/if\(current_user_can\('manage_options'\)\)\{\s*wp_enqueue_style\('mad4b-pricing-lab-quote-testing'/));
ck('workspace preserves property and pickup discovery',()=>{const s=read('class-pricing-workspace.php');assert.ok(s.includes('mad4b_property_rate_source_audit_v1'));assert.ok(s.includes("self::registered('mad4b-pickup-meeting-policy')"));});
ck('pricing UI uses common native access policy',()=>{for(const f of ['class-pricing-lab.php','class-pricing-workspace.php'])assert.ok(read(f).includes('MAD4B_JetEngine_Pricing_Controls_Access_V1::authorized()'));});
ck('server pricing context drives both UI consumers',()=>{
 for(const [file,variable] of [['functional-modes.js','isPricing'],['repeater-overview.js','compactPricing']]){
  const s=read('assets/'+file),m=s.match(new RegExp('const '+variable+'\\s*=\\s*([^;]+);'));
  assert.ok(m);for(const [cfg,expected] of [[{isPricingPage:true},true],[{isPricingPage:false,nativePricingSaveNonce:'old'},false],[{nativePricingSaveNonce:'legacy'},true],[{},false]]){
   assert.equal(vm.runInNewContext(m[1],{cfg}),expected);
  }
  assert.ok(!s.includes('etg-dynamic-pricing-controls'));
 }
 assert.ok(read('class-field-modes.php').includes("'isPricingPage'=>$isPricing"));
});
