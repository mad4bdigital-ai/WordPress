'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const afs = fs.readFileSync(path.join(__dirname, '../assets/js/ajax-filter-state.js'), 'utf8');
const start = afs.indexOf('    function parseJsfVersion(');
const end = afs.indexOf('    function emitRuntimeContractBlocked(', start);
assert.ok(start > 0 && end > start, 'jsfRuntimeContract slice found');

function evalContract(cfg, jsf) {
    const ctx = { cfg, window: { JetSmartFilters: jsf } };
    vm.createContext(ctx);
    vm.runInContext(afs.slice(start, end), ctx);
    const r = ctx.jsfRuntimeContract(); return { ready: r.ready, version: r.version, reasons: Array.from(r.reasons) };
}

const validJsf = { events: { subscribe() {} }, filterGroups: { 'jet-engine/tours': { currentQuery: {} } } };
const baseCfg = { supportedJsfVersions: ['3.8.3.1', '3.8.5.1'], minJsfVersion: '3.8.3.1', maxJsfMajor: 3 };

assert.equal(evalContract({ ...baseCfg, jsfVersion: '3.9.1' }, validJsf).ready, true, '3.9.1 accepted dynamically');
assert.equal(evalContract({ ...baseCfg, jsfVersion: '3.10.2' }, validJsf).ready, true, '3.10.2 accepted dynamically');
assert.equal(evalContract({ ...baseCfg, jsfVersion: '3.8.3.1' }, validJsf).ready, true, '3.8.3.1 floor accepted');
assert.deepEqual(evalContract({ ...baseCfg, jsfVersion: '3.7.9' }, validJsf).reasons, ['jsf_version_unsupported'], 'below floor rejected');
assert.deepEqual(evalContract({ ...baseCfg, jsfVersion: '4.0.0' }, validJsf).reasons, ['jsf_version_unsupported'], 'next major rejected');
assert.deepEqual(evalContract({ ...baseCfg, jsfVersion: 'unknown' }, validJsf).reasons, ['jsf_version_unverified'], 'unknown rejected');
assert.deepEqual(evalContract({ ...baseCfg, jsfVersion: '3.9.1' }, { events: {}, filterGroups: {} }).reasons, ['jsf_events_contract_unavailable'], 'missing runtime contract still fails closed');

// Also verify jsf-native-rebind.js accepts 3.9.1 with minJsfVersion
const rebind = fs.readFileSync(path.join(__dirname, '../assets/js/jsf-native-rebind.js'), 'utf8');
const rStart = rebind.indexOf('    function isVersionCompatible(');
const rEnd = rebind.indexOf('    function runtime(', rStart);
const rCtx = {};
vm.createContext(rCtx);
vm.runInContext(rebind.slice(rStart, rEnd), rCtx);
assert.equal(rCtx.isVersionCompatible({ ...baseCfg, jsfVersion: '3.9.1' }), true, 'rebind accepts 3.9.1');
assert.equal(rCtx.isVersionCompatible({ ...baseCfg, jsfVersion: '4.0.0' }), false, 'rebind rejects 4.0.0');
assert.equal(rCtx.isVersionCompatible({ ...baseCfg, jsfVersion: 'unsupported' }), false, 'rebind rejects non-semver');

console.log('PASS: jsf-dynamic-version-compat');
