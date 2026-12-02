#!/usr/bin/env node
import {readFile} from 'node:fs/promises';
import { chromium } from 'playwright-core';
import { runDiagnostics, consumeRechecks } from './runtime-diagnostics-runner.mjs';
const env=process.env;
try{
 const execute=env.MAD4B_DIAGNOSTIC_QUEUE==='1'?consumeRechecks:runDiagnostics;
 const grantFile=env.MAD4B_DIAGNOSTIC_READ_POST_GRANT_FILE;
 if(grantFile&&env.MAD4B_DIAGNOSTIC_QUEUE==='1')throw Error('diagnostic_post_grant_single_scan_only');
 const readPostGrant=grantFile?JSON.parse(await readFile(grantFile,'utf8')):undefined;
 const result=await execute({readPostGrant,chromium,sourceUrl:env.MAD4B_DIAGNOSTIC_SOURCE||undefined,targetUrl:env.MAD4B_DIAGNOSTIC_TARGET,provider:env.MAD4B_DIAGNOSTIC_PROVIDER||'auto',endpoint:env.MAD4B_DIAGNOSTIC_ENDPOINT||undefined,authorization:env.MAD4B_DIAGNOSTIC_AUTHORIZATION,probeInteractions:env.MAD4B_DIAGNOSTIC_INTERACTIONS==='1'});
 console.log(JSON.stringify(result));
}catch(e){console.error('runtime_diagnostics_failed: '+String(e.message).replace(/[^a-zA-Z0-9_:-]/g,'_').slice(0,100));process.exitCode=1;}
