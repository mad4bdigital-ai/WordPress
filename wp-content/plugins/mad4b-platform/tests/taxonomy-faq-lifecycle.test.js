'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../legacy-mu-tree/assets/mad4b-taxonomy-faq-runtime.js'),'utf8');
const origin='/tours-and-activities/', filtered=origin+'jsf/jet-engine:tours_query_archive/tax/tour-types:day-tours/';
const other=origin+'jsf/jet-engine:tours_query_archive/tax/tour-types:packages/';
const events=[],listeners={},requests=[];
function mount(initial,route){
 const attrs={'data-mad4b-faq-path':route};
 return {innerHTML:initial,hidden:false,attrs,getAttribute:k=>attrs[k]??null,setAttribute:(k,v)=>attrs[k]=String(v),removeAttribute:k=>delete attrs[k],querySelectorAll:q=>q==='.jet-listing-grid__item'?[{}]:[]};
}
let target=mount('ORIGIN',origin);
const location={pathname:origin};
const history={replaceState(a,b,url){location.pathname=url},pushState(a,b,url){location.pathname=url}};
const document={querySelector:()=>target,dispatchEvent:e=>events.push(e),addEventListener:(n,fn)=>listeners[n]=fn};
const window={MAD4B_TAXONOMY_FAQ:{endpoint:'/wp-json/mad4b/v1/taxonomy-faq'},location,addEventListener(){}};
const fetch=(url,opts)=>new Promise((resolve,reject)=>requests.push({url,opts,resolve,reject}));
vm.runInNewContext(src,{window,history,document,fetch,CustomEvent:function(type,options){this.type=type;this.detail=options.detail},setInterval:()=>1,clearInterval(){}});
const tick=()=>new Promise(resolve=>setImmediate(resolve));
const reply=(i,data)=>requests[i].resolve({ok:true,json:async()=>data});
const ready=(route,html)=>({status:'ready',path:route,count:1,html});
const go=route=>history.replaceState(null,'',route);
const retry=()=>listeners['dfsb/ajax-presentation-updated']({detail:{request_path:location.pathname}});
let n=0;
function ck(v,label){assert.ok(v,label);n++;console.log('PASS '+label)}
(async()=>{
 go(filtered);ck(requests.length===1&&target.hidden,'filter hides original before fetch');
 go(origin);ck(target.innerHTML==='ORIGIN'&&!target.hidden,'reset restores original synchronously');
 reply(0,ready(filtered,'STALE'));await tick();ck(target.innerHTML==='ORIGIN','superseded response ignored');
 go(filtered);reply(1,{status:'unavailable',path:filtered});await tick();
 ck(target.hidden&&!target.attrs['aria-busy'],'invalid response releases busy state');
 ck(events.some(e=>e.type==='mad4b/taxonomy-faq/error'),'invalid response reported');
 retry();ck(requests.length===3,'same route can retry after invalid response');
 reply(2,ready(filtered,'FRESH'));await tick();ck(target.innerHTML==='FRESH'&&!target.hidden,'retried result rendered');
 go(other);requests[3].reject(new Error('offline'));await tick();
 ck(target.hidden&&!target.attrs['aria-busy'],'transport failure releases busy state');
 retry();ck(requests.length===5,'same route retry after network failure');
 const detached=target;target=mount('NEW DOM',origin);
 reply(4,ready(other,'DETACHED'));await tick();
 ck(requests.length===6&&detached.innerHTML!=='DETACHED','replaced mount triggers fresh request');
 reply(5,ready(other,'CURRENT'));await tick();ck(target.innerHTML==='CURRENT'&&!target.hidden,'current mount receives response');
 go('/unrelated/');ck(target.hidden,'unsupported route hides stale FAQ');
 go(origin);ck(target.innerHTML==='ORIGIN'&&!target.hidden,'origin recovered after unsupported route');
 go('/unrelated/');go(origin);ck(!target.hidden&&target.innerHTML==='ORIGIN','return to same origin after unsupported route restores visibility');
 console.log('FAQ_LIFECYCLE: PASS '+n);
})().catch(e=>{console.error(e.stack);process.exitCode=1});

// Native template layout marker disables only the term skin. Home FAQ remains unchanged.
const css=fs.readFileSync(path.join(__dirname,'../legacy-mu-tree/assets/mad4b-faq-brand-kit.css'),'utf8');
const marker=':where(:not(.mad4b-term-faq-native-layout))';
assert.ok(css.includes('.mad4b-term-faq-section'+marker));
assert.ok(!/\.mad4b-term-faq-section(?!:where\()/.test(css),'every term skin selector must honor native template ownership');
assert.ok(css.includes('.mad4b-home-faq-section'));
assert.ok(!/\.elementor-\d+\b/.test(css),'FAQ skin must not depend on local document IDs');
console.log('FAQ_NATIVE_TEMPLATE_STYLE_TRANSITION: PASS');
