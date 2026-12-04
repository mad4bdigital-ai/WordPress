'use strict';
const assert=require('node:assert/strict'),crypto=require('node:crypto');
const VP=require('../tools/viewport-plan');
function make(n,c=n){
 const widths=[...new Set([320,390,414,c,c+1,n,n+1])].sort((a,b)=>a-b);
 const plan={contract:'mad4b.mobile-critical-css.viewport-plan.v1',native_mobile_breakpoint:n,critical_cap_px:c,breakpoint_digest:'a'.repeat(64),capture_widths:widths,qa_widths:widths,authorizing:false,performance_certified:false};
 return {...plan,digest:crypto.createHash('sha256').update(JSON.stringify(plan)).digest('hex')};
}
let n=0;function ck(name,fn){fn();n++;console.log('PASS '+name);}
const p=make(680,599),q=make(810);
ck('legacy width selection unchanged',()=>assert.deepEqual(VP.selected(null,'capture',undefined,[320,390,414,768]),[320,390,414,768]));
ck('custom cap exact dual boundaries',()=>assert.deepEqual(VP.read(JSON.stringify(p)).qa_widths,[320,390,414,599,600,680,681]));
ck('custom larger native width supported',()=>assert.deepEqual(VP.selected(q,'qa',undefined,[]),[320,390,414,810,811]));
ck('duplicate edge de-duplicated',()=>assert.deepEqual(VP.validate(make(680,679)).qa_widths,[320,390,414,679,680,681]));
ck('partial capture rejected',()=>assert.throws(()=>VP.complete(p,[320,390,414,599,600,680]),/INCOMPLETE/));
ck('duplicate capture rejected',()=>assert.throws(()=>VP.complete(p,[320,390,414,599,600,680,680]),/INCOMPLETE/));
ck('exact capture accepted',()=>VP.complete(p,p.capture_widths));
ck('plan drift rejected',()=>assert.throws(()=>VP.bind(p,{viewport_plan:q}),/MISMATCH/));
ck('legacy consumer cannot silently consume planned artifact',()=>assert.throws(()=>VP.bind(null,{viewport_plan:p}),/MISMATCH/));
ck('missing artifact plan rejected',()=>assert.throws(()=>VP.bind(p,{}),/MISMATCH/));
ck('exact plan binding accepted',()=>VP.bind(p,{viewport_plan:p}));
ck('manual width override rejected',()=>assert.throws(()=>VP.selected(p,'qa','320,390,414',[]),/OVERRIDE/));
ck('exact manual width selection accepted',()=>assert.deepEqual(VP.selected(p,'qa',p.qa_widths.join(','),[]),p.qa_widths));
ck('mutated digest rejected',()=>assert.throws(()=>VP.validate({...p,digest:'b'.repeat(64)}),/MISMATCH/));
ck('plan cannot authorize performance',()=>assert.throws(()=>VP.validate({...p,performance_certified:true}),/MISMATCH/));
ck('wider cap rejected',()=>assert.throws(()=>VP.validate(make(680,810)),/INVALID/));
const css=Buffer.from('.fixture{color:red}');
const cssSha=crypto.createHash('sha256').update(css).digest('hex');
const ids='12,99';const domSha=crypto.createHash('sha256').update(ids).digest('hex');
const candidate={css_file:'a'.repeat(32)+'.css',dom_sha:domSha,critical_sha:cssSha,critical_bytes:css.length,critical_file:cssSha+'.css'};
const html='<html><head><link rel="stylesheet" href="https://example.test/wp-content/litespeed/css/'+candidate.css_file+'?v=1"></head><body><div class="elementor-99"><span class="elementor-12"></span></div></body></html>';
ck('frozen HTML binds exact CSS/Elementor/critical identity',()=>assert.deepEqual(VP.sourceIdentity(html,candidate,css),{css_file:candidate.css_file,dom_sha:domSha,critical_sha:cssSha}));
ck('frozen HTML rejects CSS bundle drift',()=>assert.throws(()=>VP.sourceIdentity(html.replace(candidate.css_file,'b'.repeat(32)+'.css'),candidate,css),/CSS_SOURCE_DRIFT/));
ck('frozen HTML rejects Elementor document drift',()=>assert.throws(()=>VP.sourceIdentity(html.replace('elementor-99','elementor-100'),candidate,css),/DOM_SOURCE_DRIFT/));
ck('frozen HTML rejects critical asset drift',()=>assert.throws(()=>VP.sourceIdentity(html,candidate,Buffer.from('other')),/CRITICAL_SOURCE_DRIFT/));
ck('frozen HTML rejects duplicate CSS bundles',()=>assert.throws(()=>VP.sourceIdentity(html.replace('</head>','<link rel="stylesheet" href="/wp-content/litespeed/css/'+ 'c'.repeat(32)+'.css"></head>'),candidate,css),/CSS_SOURCE_DRIFT/));
console.log('VIEWPORT_PLAN: PASS '+(n+5));
