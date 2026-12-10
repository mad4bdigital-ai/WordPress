#!/usr/bin/env node
import {readFile} from 'node:fs/promises';
import {qualifyDiagnosticOperations} from './diagnostic-operation-qualification.mjs';
import { chromium } from 'playwright-core';
import { runDiagnostics, consumeRechecks } from './runtime-diagnostics-runner.mjs';
import {watchRepairQueue} from './runtime-diagnostics-worker.mjs';
const env=process.env;
try{
 const watch=env.MAD4B_DIAGNOSTIC_WATCH==='1';
 if(watch&&env.MAD4B_DIAGNOSTIC_QUEUE!=='1')throw Error('repair_worker_queue_required');
 const execute=watch?watchRepairQueue:env.MAD4B_DIAGNOSTIC_QUEUE==='1'?consumeRechecks:runDiagnostics;
 const oracleFile=env.MAD4B_DFSB_PUBLICATION_ORACLE_FILE;
 if(oracleFile&&(watch||env.MAD4B_DIAGNOSTIC_QUEUE==='1'||env.MAD4B_DIAGNOSTIC_ENDPOINT))throw Error('publication_diagnostic_local_report_only');
 const publicationOracle=oracleFile?JSON.parse(await readFile(oracleFile,'utf8')):undefined;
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
 const controller=new AbortController();
 const stop=()=>controller.abort();
 if(watch){process.once('SIGINT',stop);process.once('SIGTERM',stop);}
 let result;
 try{result=await execute({...(watch?{signal:controller.signal,report:row=>console.log(JSON.stringify(row))}:{}),readPostGrant,publicationOracle,chromium,sourceUrl:env.MAD4B_DIAGNOSTIC_SOURCE||undefined,targetUrl:env.MAD4B_DIAGNOSTIC_TARGET,provider:env.MAD4B_DIAGNOSTIC_PROVIDER||'auto',endpoint:env.MAD4B_DIAGNOSTIC_ENDPOINT||undefined,authorization:env.MAD4B_DIAGNOSTIC_AUTHORIZATION,probeInteractions:env.MAD4B_DIAGNOSTIC_INTERACTIONS==='1'});
 }finally{if(watch){process.removeListener('SIGINT',stop);process.removeListener('SIGTERM',stop);}}
 console.log(JSON.stringify(result));
}catch(e){console.error('runtime_diagnostics_failed: '+String(e.message).replace(/[^a-zA-Z0-9_:-]/g,'_').slice(0,100));process.exitCode=1;}
