import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const code = fs.readFileSync(new URL('../wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/assets/mad4b-transport-start-price-roles-v1.js', import.meta.url), 'utf8');
let n = 0;
const ck = (v,label) => {assert.ok(v,label); n++; console.log('PASS '+label);};
function boot(reply, revision=4, configRevision=4) {
  let click, calls = [];
  const select = {value:'both',disabled:false},button={disabled:false,addEventListener:(name,fn)=>{assert.equal(name,'click');click=fn;}},result={textContent:''};
  const panel={dataset:{revision:String(revision),postId:'11'},querySelector:(s)=>({'#mad4b-transport-price-role-select':select,'#mad4b-transport-price-role-save':button,'#mad4b-transport-price-role-result':result}[s])};
  const config={action:'mad4b_transport_start_price_role_v1',post_id:11,nonce:'fixture-nonce',ajax_url:'/wp-admin/admin-ajax.php',revision:configRevision};
  vm.runInNewContext(code,{document:{querySelector:()=>panel},window:{MAD4BTransportSourceRoleV1:config},URLSearchParams,fetch:async(url,opts)=>{calls.push([url,Object.fromEntries(opts.body),opts.credentials]);return reply();}});
  return {select,button,result,panel,config,calls,click};
}
let x=boot(()=>({ok:true,status:200,json:async()=>({success:true,data:{status:'saved',revision:5,mode:'both',checkout_authorized:false}})}));
ck(x.calls.length===0,'no automatic write on load');
await x.click();
ck(x.calls.length===1&&x.calls[0][1].revision==='4'&&x.calls[0][1].nonce==='fixture-nonce'&&x.calls[0][2]==='same-origin','explicit native nonce and revision submitted');
ck(x.panel.dataset.revision==='5'&&!x.button.disabled&&x.result.textContent.includes('No supplier cost or checkout approval'),'verified response updates only local editor revision');
x=boot(()=>({ok:false,status:422,json:async()=>({success:false,data:{code:'transport_price_role_stale_editor_reload'}})}));await x.click();ck(x.button.disabled&&x.select.disabled&&x.result.textContent.includes('Reload'),'stale editor requires reload');
x=boot(()=>{throw new Error('network');});await x.click();ck(x.button.disabled&&x.result.textContent.includes('unknown'),'uncertain outcome does not retry automatically');
x=boot(()=>({ok:true,status:200,json:async()=>({success:true,data:{status:'saved',revision:5,mode:'both',checkout_authorized:true}})}));await x.click();ck(x.button.disabled&&x.panel.dataset.revision==='4','unexpected authority claim or receipt not accepted');
x=boot(()=>{throw new Error('should not call');},4,5);ck(x.button.disabled&&x.calls.length===0,'mismatched initial context blocks submission');
x=boot(()=>({ok:true,status:200,json:async()=>({success:true,data:{status:'unchanged',revision:4,mode:'both',checkout_authorized:false}})}));await Promise.all([x.click(),x.click()]);ck(x.calls.length===1&&!x.button.disabled,'single in-flight request and idempotent readback');
console.log('PASS '+n+' assertions');
