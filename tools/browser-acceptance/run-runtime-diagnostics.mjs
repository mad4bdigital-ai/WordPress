#!/usr/bin/env node
import {readFile} from 'node:fs/promises';
import {qualifyDiagnosticOperations} from './diagnostic-operation-qualification.mjs';
import { chromium } from 'playwright-core';
import { runDiagnostics, consumeRechecks } from './runtime-diagnostics-runner.mjs';
const env=process.env;
try{
 const execute=env.MAD4B_DIAGNOSTIC_QUEUE==='1'?consumeRechecks:runDiagnostics;
 const grantFile=env.MAD4B_DIAGNOSTIC_READ_POST_GRANT_FILE;
 if(grantFile&&env.MAD4B_DIAGNOSTIC_QUEUE==='1')throw Error('diagnostic_post_grant_single_scan_only');
 const inventoryFile=env.MAD4B_DIAGNOSTIC_AJAX_INVENTORY_FILE,reviewFile=env.MAD4B_DIAGNOSTIC_OPERATION_REVIEW_FILE;
 const dispatchFile=env.MAD4B_DIAGNOSTIC_DISPATCH_OBSERVATIONS_FILE;
 if(dispatchFile&&!reviewFile)throw Error('diagnostic_dispatch_review_required');
 if(!!inventoryFile!==!!reviewFile||(grantFile&&reviewFile)||(reviewFile&&env.MAD4B_DIAGNOSTIC_QUEUE==='1'))throw Error('diagnostic_post_review_input_invalid');
 let readPostGrant=grantFile?JSON.parse(await readFile(grantFile,'utf8')):undefined;
 if(reviewFile){
  const inventory=JSON.parse(await readFile(inventoryFile,'utf8')),review=JSON.parse(await readFile(reviewFile,'utf8'));
  const dispatchObservations=dispatchFile?JSON.parse(await readFile(dispatchFile,'utf8')):[];
  const result=qualifyDiagnosticOperations({page:env.MAD4B_DIAGNOSTIC_TARGET,inventory,review,dispatchObservations});
  if(!result.complete)throw Error('diagnostic_post_review_not_matched');
  readPostGrant=result.grant;
 }
 const result=await execute({readPostGrant,chromium,sourceUrl:env.MAD4B_DIAGNOSTIC_SOURCE||undefined,targetUrl:env.MAD4B_DIAGNOSTIC_TARGET,provider:env.MAD4B_DIAGNOSTIC_PROVIDER||'auto',endpoint:env.MAD4B_DIAGNOSTIC_ENDPOINT||undefined,authorization:env.MAD4B_DIAGNOSTIC_AUTHORIZATION,probeInteractions:env.MAD4B_DIAGNOSTIC_INTERACTIONS==='1'});
 console.log(JSON.stringify(result));
}catch(e){console.error('runtime_diagnostics_failed: '+String(e.message).replace(/[^a-zA-Z0-9_:-]/g,'_').slice(0,100));process.exitCode=1;}
