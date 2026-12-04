'use strict';
const crypto=require('node:crypto');
const same=(a,b)=>Array.isArray(a)&&a.length===b.length&&a.every((v,i)=>v===b[i]);
const hash=x=>crypto.createHash('sha256').update(JSON.stringify(x)).digest('hex');
function validate(plan){
 if(!plan||typeof plan!=='object'||Array.isArray(plan))throw Error('INVALID_VIEWPORT_PLAN');
 const {native_mobile_breakpoint:n,critical_cap_px:c,breakpoint_digest:d}=plan;
 if(plan.contract!=='mad4b.mobile-critical-css.viewport-plan.v1'||!Number.isInteger(n)||n<480||n>1100||!Number.isInteger(c)||c<480||c>n||typeof d!=='string'||!(/^[a-f0-9]{64}$/).test(d))throw Error('INVALID_VIEWPORT_PLAN');
 const widths=[...new Set([320,390,414,c,c+1,n,n+1])].sort((a,b)=>a-b);
 const expected={contract:plan.contract,native_mobile_breakpoint:n,critical_cap_px:c,breakpoint_digest:d,capture_widths:widths,qa_widths:widths,authorizing:false,performance_certified:false};
 if(!same(plan.capture_widths,widths)||!same(plan.qa_widths,widths)||plan.authorizing!==false||plan.performance_certified!==false||plan.digest!==hash(expected)||Object.keys(plan).length!==Object.keys(expected).length+1)throw Error('VIEWPORT_PLAN_MISMATCH');
 return {...expected,digest:plan.digest};
}
function read(raw){if(!raw)return null;if(typeof raw!=='string'||raw.length>8192)throw Error('INVALID_VIEWPORT_PLAN_SIZE');return validate(JSON.parse(raw));}
function selected(plan,phase,raw,legacy){
 if(!plan)return legacy;
 const widths=plan[phase+'_widths'];
 if(!widths)throw Error('INVALID_VIEWPORT_PHASE');
 if(raw!==undefined&&!same(raw.split(',').map(Number),widths))throw Error('VIEWPORT_OVERRIDE_MISMATCH');
 return widths;
}
function bind(plan,artifact){
 const embedded=artifact.viewport_plan;
 if(!plan&&!embedded)return;
 if(!plan||!embedded||validate(embedded).digest!==plan.digest)throw Error('VIEWPORT_ARTIFACT_MISMATCH');
}
function complete(plan,widths){if(!same(widths,plan.capture_widths))throw Error('INCOMPLETE_VIEWPORT_CAPTURE');}
module.exports={read,validate,selected,bind,complete};
