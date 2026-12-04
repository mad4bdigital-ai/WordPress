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
console.log('VIEWPORT_PLAN: PASS '+n);
