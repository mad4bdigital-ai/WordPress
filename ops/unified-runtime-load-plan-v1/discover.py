#!/usr/bin/env python3
"""Inspect original literal registries; never execute PHP or grant admission."""
import hashlib,json,re,subprocess,sys
def read(ref,path):return subprocess.check_output(['git','show',ref+':'+path])
def check(ok,msg):
 if not ok:raise ValueError(msg)
def sha(b):return hashlib.sha256(b).hexdigest()
def literal_list(body):
 parts=re.findall(r"'([a-zA-Z0-9._-]+\.php)'",body)
 check(re.sub(r"'[a-zA-Z0-9._-]+\.php'|[\s,]",'',body)=='','unsupported portable registry syntax')
 check(len(parts)==len(set(parts)),'duplicate portable entry');return parts
def experience(body):
 parts=re.findall(r"'([a-z0-9-]+)'\s*=>\s*'([a-zA-Z0-9._/-]+\.php)'",body)
 check(re.sub(r"'[a-z0-9-]+'\s*=>\s*'[a-zA-Z0-9._/-]+\.php'|[\s,]",'',body)=='','unsupported experience registry syntax')
 check(len(parts)==len(dict(parts)),'duplicate experience feature');return parts
def build(ref):
 base='wp-content/plugins/';platform=base+'mad4b-platform/'
 manifest=json.loads(read(ref,platform+'config/ordered-mu-map-contract.json'))
 rows=manifest['ordered_entries'];check(len(rows)==manifest['expected_count']==len(dict(rows)),'map coverage')
 check(sha(json.dumps(rows,separators=(',',':')).encode())==manifest['ordered_entries_sha256'],'map digest')
 map_src=read(ref,platform+'config/ordered-mu-map.php').decode()
 check([list(x) for x in re.findall(r"\['([^']+\.php)','([^']+\.php)'\]",map_src)]==rows,'PHP map mismatch')
 owners={}
 for i,(name,path) in enumerate(rows):
  check(path.rsplit('/',1)[-1]==name,'map name mismatch')
  owners.setdefault(name,[]).append({'owner':'ordered_map','ordinal':i+1,'path':base+path,'sha256':sha(read(ref,base+path))})
 for group in ('presentation','visitor'):
  root=base+'mad4b-experience/src/'+group+'/'
  raw=read(ref,root+'bootstrap.php').decode()
  match=re.search(r'const MODULES\s*=\s*\[([^\]]*)\]',raw)
  check(match is not None,'experience registry missing')
  for feature,path in experience(match[1]):
   name=path.rsplit('/',1)[-1];full=root+'modules/'+path
   owners.setdefault(name,[]).append({'owner':'experience_'+group,'feature':feature,'path':full,'sha256':sha(read(ref,full))})
 raw=read(ref,'ops/unified-runtime-loader-v1/reference/portable-tenant-loader.php')
 match=re.search(r'foreach\s*\(\s*\[([^\]]*)\]\s+as\s+\$module\)',raw.decode())
 check(match is not None,'portable load registry missing')
 names=literal_list(match[1])
 data=[]
 for i,name in enumerate(names):
  found=owners.get(name,[])
  check(len(found)==1,'missing or ambiguous portable owner '+name)
  data.append({'portable_ordinal':i+1,'module':name,**found[0],'migration_state':'SOURCE_OWNER_DISCOVERED_NOT_ADMITTED'})
 return {'contract':'mad4b.runtime-owner-discovery.v1','source_commit':ref,'map_digest':manifest['ordered_entries_sha256'],'map_count':len(rows),'experience_count':sum(o['owner'].startswith('experience_') for v in owners.values() for o in v),'portable_count':len(data),'portable_original_sha256':sha(raw),'portable':data,'multiple_owner_names':[n for n,v in owners.items() if len(v)>1],'activation_authorized':False,'release_authorized':False}
if __name__=='__main__':print(json.dumps(build(sys.argv[1]),indent=2))
