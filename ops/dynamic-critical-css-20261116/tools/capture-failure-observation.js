'use strict';
// Redacted diagnostic categories, not a relaxation of capture admission.
// Never retain arbitrary URL, request payload, JS message, or stack.
const types=['document','stylesheet','script','image','font','media','xhr','fetch','other'];
const errorNames=['TypeError','ReferenceError','SyntaxError','RangeError','URIError','EvalError','Error'];
function bucket(type){return types.includes(type)?type:'other';}
function createObservation(){
 const blocked=new WeakSet(),counts=Object.fromEntries(types.map(t=>[t,0]));
 const errors=Object.fromEntries([...errorNames,'other'].map(t=>[t,0]));
 let cssBlocked=0,cssFailed=0,cssHttp=0,jsErrors=0;
 const isCSS=r=>r.resourceType()==='stylesheet'||/\.css(?:$|\?)/.test(r.url());
 return {
  blocked(r){blocked.add(r);counts[bucket(r.resourceType())]++;},
  failed(r){
   if(isCSS(r)){if(blocked.has(r))cssBlocked++;else cssFailed++;}
  },
  response(r){if(isCSS(r.request())&&r.status()>=400)cssHttp++;},
  pageError(e){jsErrors++;errors[errorNames.includes(e?.name)?e.name:'other']++;},
  summary(width,status){
   const codes=[];
   if(status!==200)codes.push('CAPTURE_DOCUMENT_HTTP_NOT_200');
   if(cssBlocked)codes.push('CAPTURE_CSS_POLICY_BLOCKED');
   if(cssFailed)codes.push('CAPTURE_CSS_TRANSPORT_FAILED');
   if(cssHttp)codes.push('CAPTURE_CSS_HTTP_FAILED');
   if(jsErrors)codes.push('CAPTURE_PAGE_JS_ERROR');
   return {contract:'mad4b.capture.failure-observation.v1',width,status,
    css_policy_blocked:cssBlocked,css_transport_failed:cssFailed,css_http_failed:cssHttp,
    page_js_errors:jsErrors,blocked_types:counts,error_names:errors,codes};
  }
 };
}
module.exports={createObservation};
