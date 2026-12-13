"use strict";
const policy=require('./performance-policy.json');
const ms=['active_min_fcp_gain_ms','inactive_max_fcp_regression_ms','max_lcp_regression_floor_ms'];
const ratios=['max_lcp_regression_fraction','max_cls','max_cls_increase'];
if(policy.contract!=='mad4b.renderer.performance-policy.v1'
    ||Object.keys(policy).length!==1+ms.length+ratios.length
    ||ms.some(k=>!Number.isFinite(policy[k])||policy[k]<0)
    ||ratios.some(k=>!Number.isFinite(policy[k])||policy[k]<0||policy[k]>1)){
    throw Error('INVALID_RENDERER_PERFORMANCE_POLICY');
}
Object.freeze(policy);
function fcpPass(width,cap,gain){
    return Number.isInteger(width)&&width>0&&Number.isInteger(cap)&&cap>=0
        &&Number.isFinite(gain)
        &&gain>=(cap>0&&width>cap?-policy.inactive_max_fcp_regression_ms:policy.active_min_fcp_gain_ms);
}
function lcpPass(baseline,regression){
    return Number.isFinite(baseline)&&baseline>=0&&Number.isFinite(regression)&&regression<=Math.max(policy.max_lcp_regression_floor_ms,baseline*policy.max_lcp_regression_fraction);
}
function clsPass(baseline,variant){
    return Number.isFinite(baseline)&&baseline>=0&&Number.isFinite(variant)&&variant>=0&&variant<=policy.max_cls&&variant<=baseline+policy.max_cls_increase;
}
module.exports={fcpPass,lcpPass,clsPass};
