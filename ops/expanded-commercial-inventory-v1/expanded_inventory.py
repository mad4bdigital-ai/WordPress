#!/usr/bin/env python3
"""Nonauthorizing, additive commercial source inventory. Never writes release selection."""
import argparse,hashlib,json,os,pathlib,re,subprocess,sys,datetime,collections
P=pathlib.Path
ROOTS=('mad4b-pricing-registry','accommodation-booking-core','commerce-composition','booking-experience','commerce-event-bridge','commerce-operations-bridge','cpt-woo-integration','woocommerce-travel-bridge','mad4b-commerce','mad4b-commerce-suite','mad4b-age-occupancy-registry','mad4b-jetengine','mad4b-jetengine-hub-addon','mad4b-platform')
# Exact physical aliases already inspected by the original MU inventory.
ALIASES={'mad4b-platform':('legacy-mu-tree/assets','legacy-mu-tree/company-start-reconcile','legacy-mu-tree/header-market-preferences','legacy-mu-tree/brand-options-tags','legacy-mu-tree/mad4b-company-task-origin-assets','legacy-mu-tree/mad4b-unified-operation-authority','legacy-mu-tree/mad4b-admin-design-assets','legacy-mu-tree/mad4b-support-assets','legacy-mu-assets/company-patterns'),'mad4b-commerce':tuple('legacy-mu-tree/'+x for x in ('woo-lab-assets','hybrid-native-selection-assets','cart-variations-lab-assets','shared-product-core','listing-option-selection-assets'))}
SUFFIX={'.php','.js','.css','.json','.xml','.html','.svg','.py','.mjs','.cjs','.wasm'}
DEVDIRS={'tests','docs','tools','.github','node_modules','__pycache__'}
MAX_FILES=6000;MAX_BYTES=268435456
ENV={**os.environ,'GIT_NO_LAZY_FETCH':'1','GIT_OPTIONAL_LOCKS':'0','GIT_TERMINAL_PROMPT':'0'}
def sha(b):return hashlib.sha256(b).hexdigest()
def canonical(x):return (json.dumps(x,sort_keys=True,separators=(',',':'))+'\n').encode()
def git(repo,*args,data=None):return subprocess.check_output(['git','-C',str(repo),*args],input=data,env=ENV,timeout=35,stderr=subprocess.PIPE)
def classification(root,rel):
 p=pathlib.PurePosixPath(rel);parts=p.parts
 if p.is_absolute() or '..' in parts or '\\' in rel or not parts:raise ValueError('invalid path')
 if any(rel==a or rel.startswith(a+'/') for a in ALIASES.get(root,())) and p.suffix.lower() in {'.php','.js','.css','.json','.svg','.html','.py'} and not any(x.startswith('.') for x in parts):return 'original_mu_alias'
 if any(x.startswith('.') for x in parts):return 'hidden'
 if any(x in DEVDIRS for x in parts[:-1]):return 'development'
 if re.search(r'(^|[._-])(bak|backup|before|old|orig|staged)([._-]|$)',p.name,re.I):return 'backup_candidate'
 if p.suffix.lower() not in SUFFIX:return 'other_asset'
 return 'runtime_source'
def add(out,path,data,total):
 if path in out:raise ValueError('duplicate '+path)
 total+=len(data)
 if len(out)>=MAX_FILES or total>MAX_BYTES:raise ValueError('inventory budget exceeded')
 out[path]=sha(data);return total
def live(site):
 out={};excluded=collections.Counter();excluded_paths=[];present={};total=0
 for root in ROOTS:
  base=site/'wp-content/plugins'/root
  if base.is_symlink():raise ValueError('symlink root '+root)
  present[root]=base.is_dir()
  if not present[root]:continue
  for p in sorted(base.rglob('*')):
   rel=p.relative_to(base).as_posix();c=classification(root,rel)
   if p.is_symlink():
    if root=='mad4b-commerce' and rel=='legacy-mu-tree/currency-data' and p.resolve()==(site/'wp-content/mu-plugins/currency-data').absolute() and p.resolve().is_dir():
     excluded['runtime_currency_data_alias']+=1;excluded_paths.append({'path':root+'/'+rel,'reason':'runtime_currency_data_alias'});continue
    raise ValueError('unreviewed symlink '+root+'/'+rel)
   if not p.is_file():continue
   if c!='runtime_source':excluded[c]+=1;excluded_paths.append({'path':root+'/'+rel,'reason':c});continue
   st=p.stat();data=p.read_bytes();after=p.stat()
   if (st.st_size,st.st_mtime_ns,st.st_ino)!=(after.st_size,after.st_mtime_ns,after.st_ino) or len(data)!=st.st_size:raise ValueError('live file changed '+rel)
   total=add(out,'wp-content/plugins/'+root+'/'+rel,data,total)
 return out,dict(excluded),present,excluded_paths
def source(repo,commit):
 if not re.fullmatch('[a-f0-9]{40}',commit):raise ValueError('invalid commit')
 raw=git(repo,'ls-tree','-r','-l','-z',commit,'--',*['wp-content/plugins/'+r for r in ROOTS]);entries=[];excluded=collections.Counter();excluded_paths=[];listed_bytes=0;present=dict.fromkeys(ROOTS,False)
 for item in raw.split(b'\0'):
  if not item:continue
  meta,path=item.split(b'\t',1);mode,typ,oid,size=meta.decode().split();path=path.decode();root,rel=path[len('wp-content/plugins/'):].split('/',1);present[root]=True;c=classification(root,rel)
  if mode not in ('100644','100755') or typ!='blob':raise ValueError('nonregular git path '+path)
  if c!='runtime_source':excluded[c]+=1;excluded_paths.append({'path':path,'reason':c});continue
  if not size.isdigit():raise ValueError('unknown size '+path)
  listed_bytes+=int(size)
  if listed_bytes>MAX_BYTES:raise ValueError('byte budget exceeded before reading')
  entries.append((path,oid))
 if len(entries)>MAX_FILES:raise ValueError('file count exceeded')
 data=git(repo,'cat-file','--batch',data=('\n'.join(o for _,o in entries)+'\n').encode()) if entries else b'';pos=0;out={};total=0
 for path,oid in entries:
  end=data.index(b'\n',pos);h=data[pos:end].decode().split();
  if len(h)!=3 or h[:2]!=[oid,'blob']:raise ValueError('missing git blob '+path)
  n=int(h[2]);start=end+1;b=data[start:start+n];
  if len(b)!=n or data[start+n:start+n+1]!=b'\n' or hashlib.sha1(('blob '+str(n)+'\0').encode()+b).hexdigest()!=oid:raise ValueError('blob integrity '+path)
  total=add(out,path,b,total);pos=start+n+1
 if pos!=len(data):raise ValueError('unexpected git batch output')
 return out,dict(excluded),present,excluded_paths
def compare(a,b):
 rows=[];counts=dict.fromkeys(('exact','changed','source_only','live_only'),0);groups={r:dict.fromkeys(counts,0) for r in ROOTS}
 for p in sorted(a.keys()|b.keys()):
  x,y=a.get(p),b.get(p);state='exact' if x==y else 'live_only' if x is None else 'source_only' if y is None else 'changed';counts[state]+=1;groups[p.split('/')[2]][state]+=1
  if state!='exact':rows.append({'path':p,'difference':state,'source_sha256':x,'live_sha256':y,'action':'PRESERVE_TARGET_AND_REVIEW','automatically_reconciled':False})
 return {'counts':counts,'by_component':groups,'differences':rows,'difference_count':len(rows),'inventory_sha256':sha(canonical(b))}
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--repo',required=True,type=P);ap.add_argument('--commit',required=True);ap.add_argument('--baseline',required=True,type=P);ap.add_argument('--toursdev',required=True,type=P);ap.add_argument('--wayfa',required=True,type=P);ap.add_argument('--output',required=True,type=P);args=ap.parse_args();base=json.loads(args.baseline.read_text());assert base['source']['immutable_git_sha']==args.commit
 a,ex,roots,ep=source(args.repo,args.commit);report={'contract':'mad4b.expanded-commercial-inventory.v1','observed_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'source_commit':args.commit,'baseline_receipt_sha256':sha(args.baseline.read_bytes()),'source_inventory_sha256':sha(canonical(a)),'source_files':len(a),'source_roots':roots,'source_excluded':ex,'source_excluded_paths':ep,'scope_roots':ROOTS,'scope_semantics':'runtime source inventory, not release admission; vendor binaries, tools, tests and other assets excluded and counted','release_authorized':False,'authorization_gate_modified':False,'targets':{}}
 for name,root in [('toursdev',args.toursdev),('wayfa',args.wayfa)]:
  b,e,p,ep=live(root);assert (b,e,p,ep)==live(root),'live inventory changed between reads';r=compare(a,b);old=base['targets'][name]['reconciliation'];r.update({'live_files':len(b),'live_roots':p,'live_excluded':e,'live_excluded_paths':ep,'original_difference_count':old['reconciliation_delta_count'],'combined_difference_count':old['reconciliation_delta_count']+r['difference_count'],'original_plan_sha256':old['reconciliation_plan_sha256'],'original_differences':old['reconciliation_actions']});assert len(r['original_differences'])==r['original_difference_count'];report['targets'][name]=r
 with args.output.open('x') as f:json.dump(report,f,indent=2);f.write('\n')
 print(json.dumps({'source_commit':args.commit,'source_files':len(a),'targets':{k:{x:v[x] for x in ('counts','difference_count','original_difference_count','combined_difference_count')} for k,v in report['targets'].items()},'release_authorized':False}))
if __name__=='__main__':main()
