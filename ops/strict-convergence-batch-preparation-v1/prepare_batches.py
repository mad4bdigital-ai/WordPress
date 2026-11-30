#!/usr/bin/env python3
"""Prepare immutable, private review bundles. No runtime execution or release authority."""
import argparse,collections,hashlib,io,json,os,pathlib,re,subprocess,tarfile,tempfile,sys
P=pathlib.Path
sys.path.insert(0,'/opt/mad4b-company-provisioning/bin/strict-source-convergence-v1')
from convergence import plan,canonical,sha
REF='refs/heads/fix/local-source-mcp-prepare-reconcile-20261124'
REPO=P('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/source-git/wordpress')
ENV={**os.environ,'GIT_NO_LAZY_FETCH':'1','GIT_OPTIONAL_LOCKS':'0','GIT_TERMINAL_PROMPT':'0'}
MAX_BYTES=128*1024*1024;MAX_FILES=10000

def check(ok,msg):
 if not ok:raise ValueError(msg)
def git(*args):return subprocess.check_output(['git','-C',str(REPO),*args],env=ENV,stderr=subprocess.PIPE,timeout=45)
def verify_inputs(inv,base,raw,policy,supplied):
 p=plan(inv,base,raw,policy);check(p==supplied,'plan differs from original receipts');return p

def work_groups(p):
 out=collections.defaultdict(list)
 for row in p['worklist']:
  if row['scope']=='expanded' and row['action']=='PLAN_CANONICAL_PACKAGE_INSTALL':
   check(re.fullmatch(r'[a-z0-9][a-z0-9-]{0,79}',row['component']),'invalid component')
   check(row['path'].startswith('wp-content/plugins/'+row['component']+'/'),'component mismatch')
   check(row['source_sha256'] and all(s['live_sha256'] is None and s['difference']=='source_only' for s in row['sites'].values()),'not missing source-only')
   out[row['component']].append(row)
 return dict(out)

def read_bundle(data,component,rows):
 check(len(data)<=MAX_BYTES,'archive size limit');prefix='wp-content/plugins/'+component+'/';files={};total=0
 with tarfile.open(fileobj=io.BytesIO(data),mode='r:') as t:
  for m in t:
   n=m.name;parts=n.split('/');check(not n.startswith('/') and '\\' not in n and all(k not in ('','.','..') for k in parts),'unsafe archive member')
   if m.isdir():
    check(n in ('wp-content','wp-content/plugins',prefix.rstrip('/')) or n.startswith(prefix),'unexpected directory');continue
   check(m.isfile() and n.startswith(prefix) and n not in files,'nonregular or duplicate archive member');check(len(files)<MAX_FILES and m.size>=0 and total+m.size<=MAX_BYTES,'archive limit');b=t.extractfile(m).read();check(len(b)==m.size,'truncated blob');total+=len(b);files[n]={'sha256':sha(b),'bytes':len(b),'mode':m.mode & 0o777}
 check(files,'empty bundle');check(all(files.get(r['path'],{}).get('sha256')==r['source_sha256'] for r in rows),'missing path or digest mismatch');return files

def build(p,out):
 c=p['source_commit'];check(git('rev-parse',REF).decode().strip()==c,'stale branch pin');groups=work_groups(p);out.mkdir(mode=0o700,exist_ok=False);batches=[]
 for component,rows in sorted(groups.items()):
  root='wp-content/plugins/'+component;listing=git('ls-tree','-r','-l','-z',c,'--',root);entries=listing.split(b'\0');size=0;count=0
  for entry in entries:
   if not entry:continue
   meta,name=entry.split(b'\t',1);mode,typ,oid,n=meta.split();check(mode in (b'100644',b'100755') and typ==b'blob' and n.isdigit(),'nonregular tree entry');size+=int(n);count+=1;check(size<=MAX_BYTES and count<=MAX_FILES,'tree budget')
  data=git('archive','--format=tar',c,root);files=read_bundle(data,component,rows);check(len(files)==count,'archive does not contain complete tracked tree');path=out/(component+'.tar');
  with path.open('xb') as f:f.write(data);f.flush();os.fsync(f.fileno())
  check(sha(path.read_bytes())==sha(data),'archive readback mismatch');allrows=[r for r in p['worklist'] if r['scope']=='expanded' and r['component']==component];other=[r for r in allrows if r['action']!='PLAN_CANONICAL_PACKAGE_INSTALL'];batches.append({'component':component,'source_commit':c,'archive':path.name,'archive_sha256':sha(data),'tracked_files':len(files),'file_manifest':files,'missing_paths':len(rows),'site_missing_instances':sum(len(r['sites']) for r in rows),'missing_worklist':rows,'other_open_paths':len(other),'other_worklist':other,'state':'PREPARED_FOR_REVIEW_ONLY','deploy_ready':False,'release_authorized':False})
 check(git('rev-parse',REF).decode().strip()==c,'branch moved while preparing');result={'contract':'mad4b.strict-convergence-batch-preparation.v1','source_commit':c,'plan_sha256':sha(canonical(p)),'batches':batches,'prepared_paths':sum(b['missing_paths'] for b in batches),'prepared_site_instances':sum(b['site_missing_instances'] for b in batches),'open_site_differences':p['open_site_differences'],'mutation_performed_on_sites':False,'release_authorized':False,'selection_changed':False,'deploy_ready':False};
 with (out/'receipt.json').open('x') as f:json.dump(result,f,indent=2);f.write('\n')
 return result

def main():
 a=argparse.ArgumentParser();a.add_argument('--inventory',type=P,required=True);a.add_argument('--baseline',type=P,required=True);a.add_argument('--plan',type=P,required=True);a.add_argument('--output',type=P,required=True);x=a.parse_args();raw=x.baseline.read_bytes();policy=json.loads(P('/opt/mad4b-company-provisioning/bin/strict-source-convergence-v1/policy.json').read_bytes());p=verify_inputs(json.loads(x.inventory.read_bytes()),json.loads(raw),raw,policy,json.loads(x.plan.read_bytes()));os.umask(0o077);r=build(p,x.output);print(json.dumps({k:r[k] for k in ('source_commit','prepared_paths','prepared_site_instances','open_site_differences','release_authorized','deploy_ready')}));print('batch_receipt='+str(x.output/'receipt.json'))
if __name__=='__main__':main()
