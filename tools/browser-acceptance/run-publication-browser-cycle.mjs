// One bounded cycle using the existing native diagnostic runner and local WP-CLI.
// The host scheduler may invoke it; this file installs no service or schedule.
import {execFile} from 'node:child_process';
import {promisify} from 'node:util';
import {mkdtemp,writeFile,rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {pathToFileURL} from 'node:url';
import {runDiagnostics} from './runtime-diagnostics-runner.mjs';
import {validatePublicationOracle} from './publication-visibility.mjs';

export async function runPublicationCycle({plan,observe,submit}){
 const work=await plan();
 if(!work||work.state!=='ready')return {state:work?.state||'unavailable'};
 const oracle=validatePublicationOracle(work.oracle,work.oracle.url);
 if(!/^[a-f0-9]{32}$/.test(work.token||'')||
    JSON.stringify(work.viewports)!==JSON.stringify([{width:1280,height:900},{width:400,height:900}]))throw Error('publication_cycle_plan_invalid');
 const reports=[];
 for(const viewport of work.viewports){
  const report=await observe({oracle,viewport});
  if(report?.contract!=='dfsb.browser-publication-observation.v1'||
     report.url!==oracle.url||report.content_digest!==oracle.content_digest||
     report.signature!==oracle.signature||report.complete!==true||
     JSON.stringify(report.viewport)!==JSON.stringify(viewport))return {state:'incomplete'};
  reports.push(report);
 }
 return submit({token:work.token,reports});
}
const exec=promisify(execFile);
export async function runLocalPublicationCycle({env=process.env,signal,chromium:browserEngine}={}){
 signal?.throwIfAborted();
 const profile=env.MAD4B_DFSB_PROFILE||'';
 if(profile&&!/^[a-z0-9_-]{1,64}$/.test(profile))throw Error('publication_profile_invalid');
 const wp=env.MAD4B_DFSB_WP_CLI||'wp';
 const path=env.MAD4B_DFSB_WP_PATH;
 const args=[...(path?['--path='+path]:[]),...(env.MAD4B_DFSB_WP_ALLOW_ROOT==='1'?['--allow-root']:[])];
 const call=async extra=>JSON.parse((await exec(wp,[...args,'dfsb',...extra],{timeout:90000,maxBuffer:2*1024*1024,signal})).stdout);
 const chromium=browserEngine||(await import('playwright-core')).chromium;
 return runPublicationCycle({
  plan:()=>call(['publication-browser-plan',...(profile?[profile]:[])]),
  observe:async({oracle,viewport})=>{
   signal?.throwIfAborted();
   const packet=await runDiagnostics({chromium,targetUrl:oracle.url,viewport,publicationOracle:oracle,provider:'local',signal});
   return packet.target.publication_observation;
  },
  submit:async input=>{
   const dir=await mkdtemp(join(tmpdir(),'dfsb-browser-'));
   try{
    const file=join(dir,'result.json');await writeFile(file,JSON.stringify(input),{mode:0o600});
    return await call(['publication-browser-result','--file='+file]);
   }finally{await rm(dir,{recursive:true,force:true});}
  }
 });
}
async function main(){console.log(JSON.stringify(await runLocalPublicationCycle()));}
if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href)main().catch(e=>{console.error('publication_cycle_failed: '+String(e.message).replace(/[^a-zA-Z0-9_:-]/g,'_').slice(0,100));process.exitCode=1;});
