'use strict';
const assert = require('node:assert/strict');
const {fields} = require('./mad4b-source-preflight-ui.js');
const sha = 'a'.repeat(40);
const base = {contract:'mad4b.release-source-presentation.v1', authorizing:false, observation_only:true,
    source_type:'local_integration', source_reference:'fix/actual', current_head:sha, report_source_sha:sha,
    source_state:'CURRENT_SOURCE_REPORT',host_reconciliation:'NEEDS_RECONCILIATION',conflicts:22,
    signed_current_preflight:false,blockers:['signed_host_preflight_missing']};
const tests = [
    ['current report',()=>assert.equal(fields(base).conflicts,'22')],
    ['stale report suppressed',()=>assert.equal(fields({...base,report_source_sha:'b'.repeat(40)}).conflicts,'Awaiting current report')],
    ['stale qualification suppressed',()=>assert.equal(fields({...base,source_state:'SOURCE_PREFLIGHT_REFRESH_REQUIRED',signed_current_preflight:true}).signed_current_preflight,'NOT QUALIFIED')],
    ['missing report suppressed',()=>assert.equal(fields({...base,report_source_sha:'',conflicts:1}).conflicts,'Awaiting current report')],
    ['zero is a valid difference count',()=>assert.equal(fields({...base,conflicts:0}).conflicts,'0')],
    ['invalid count rejected',()=>assert.equal(fields({...base,conflicts:-1}).conflicts,'Awaiting current report')],
    ['invalid authority claim rejected',()=>assert.throws(()=>fields({...base,authorizing:true}))],
    ['invalid contract rejected',()=>assert.throws(()=>fields({...base,contract:'other'}))],
    ['source text retained',()=>assert.equal(fields(base).selection,'local_integration / fix/actual')]
];
for (const [name,test] of tests) { test(); console.log('PASS '+name); }
const {branchChoices} = require('./mad4b-source-preflight-ui.js');
const catalog = {state:'CURRENT_BRANCH_CATALOG',branches:[{reference:'fix/actual',head:sha}]};
assert.equal(branchChoices(catalog).length,1); console.log('PASS dynamic local choices');
assert.equal(branchChoices({...catalog,state:'AWAITING_BRANCH_DISCOVERY'}).length,0); console.log('PASS stale catalog suppressed');
assert.equal(branchChoices({...catalog,branches:[{reference:'fix/../unsafe',head:sha}]}).length,0); console.log('PASS unsafe branch suppressed');
assert.equal(branchChoices({...catalog,branches:[...catalog.branches,...catalog.branches]}).length,0); console.log('PASS duplicate rejected');

const components = {state:'CURRENT_COMPONENT_REVIEW',components:{mu:2,'plugin/includes':3},total:5};
assert.equal(fields({...base,component_review:components}).reconciliation_components,'mu: 2 | plugin/includes: 3'); console.log('PASS current component counts');
assert.equal(fields({...base,report_source_sha:'b'.repeat(40),component_review:components}).reconciliation_components,'Awaiting current component review'); console.log('PASS stale component counts suppressed');
assert.equal(fields({...base,component_review:{...components,total:4}}).reconciliation_components,'Awaiting current component review'); console.log('PASS invalid component sum suppressed');
assert.equal(fields({...base,incremental_review:{state:'CURRENT_COMPONENT_REVIEW',components:[],total:0}}).incremental_components,'No differences in this observation'); console.log('PASS zero Git changes distinct from site differences');
