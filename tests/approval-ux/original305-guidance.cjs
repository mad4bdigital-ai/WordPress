const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const file=path.join(__dirname,'../../wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-original305-incident-review.php');
const src=fs.readFileSync(file,'utf8').split("<<<'JS'\n")[1].split('\nJS;')[0].replace('__URL__','"/status"');
async function run(observation,accepted=false,fail=false){const elements={};let finish;const done=new Promise(r=>finish=r);const ctx={document:{hidden:false,getElementById(id){return elements[id]??=( {textContent:''} )}},fetch:async()=>({ok:!fail,status:403,json:async()=>({success:true,data:{observation,wordpress_original_signed_readiness_admitted:accepted}})}),window:{setInterval(){finish()}},Date,Number,String,Error};vm.runInNewContext(src,ctx);await done;await new Promise(r=>setImmediate(r));return Object.fromEntries(Object.entries(elements).map(([k,v])=>[k.replace('mad4b-o305-',''),v.textContent]));}
(async()=>{const base={fresh:true,legacy_hold_present:false,original_v8_registry_exact:true,wordpress_readback_available:true,signed_readiness_admitted:true,timer_enabled:true};let r;
r=await run({...base,legacy_hold_present:true,original_v8_registry_exact:false});assert.match(r.next,/Reconcile the original Registry/);assert.match(r.timer,/signing blocked by HOLD/);assert.match(r.responsibility,/cannot clear/);
r=await run({...base,legacy_hold_present:true});assert.match(r.next,/exact historical incident/);
r=await run({...base,legacy_hold_present:true,original_v8_registry_exact:false,current_incident_context:{current_registry_provenance_verified:true}});assert.match(r.provenance,/historical transition documented, not signed/);assert.match(r.next,/independent incident authority/);assert.match(r.responsibility,/cannot clear/);
r=await run({...base,fresh:false});assert.match(r.next,/fresh Host observation/);
r=await run({...base,original_v8_registry_exact:false});assert.match(r.next,/Verify the enrolled Registry/);
r=await run({...base,wordpress_readback_available:false});assert.match(r.next,/Restore independent/);
r=await run({...base,signed_readiness_admitted:false});assert.match(r.next,/Restore verified signed readiness/);
r=await run({...base,timer_enabled:false},true);assert.match(r.next,/timer configuration/);
r=await run(base,true);assert.match(r.next,/Signed readiness verified/);assert.match(r.responsibility,/not a release grant/);
r=await run(base,true,true);assert.match(r.next,/Current status unavailable/);assert.match(r.responsibility,/No approval/);
console.log('10/10 guidance scenarios PASS');})().catch(e=>{console.error(e);process.exitCode=1});
