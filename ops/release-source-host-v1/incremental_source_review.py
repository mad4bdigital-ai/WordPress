#!/usr/bin/env python3
"""Incremental, non-authorizing raw Git source review.

Reuse content-addressed hashes within an observation session. Never supply
cached hashes to original archive/signature admission. Git archive attributes
can change the shipped bytes; the optional full comparison detects divergence.
"""
from __future__ import annotations
import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import subprocess
import source_preflight as pre

def tree_index(repo, sha, policy):
    if not isinstance(sha,str) or not pre.SHA.fullmatch(sha):
        raise pre.Blocked('invalid_review_commit')
    pre.command(['git','-C',str(repo),'cat-file','-e',sha+'^{commit}'])
    raw=pre.command(['git','-C',str(repo),'ls-tree','-r','-l','-z',sha,*pre.git_inventory_roots()],timeout=25)
    entries={}; total=0
    for item in raw.split(b'\0'):
        if not item:continue
        header,sep,encoded=item.partition(b'\t')
        if not sep:raise pre.Blocked('invalid_review_tree')
        fields=header.split()
        if len(fields)!=4:raise pre.Blocked('invalid_review_tree')
        physical=encoded.decode('utf-8'); logical=pre.git_source_path(physical)
        if logical is None:continue
        mode,kind,oid,size=fields
        if mode not in (b'100644',b'100755') or kind!=b'blob' or not pre.SHA.fullmatch(oid.decode()) or not size.isdigit():
            raise pre.Blocked('invalid_review_blob:'+logical)
        size=int(size); total+=size
        if physical in entries or len(entries)>=policy['max_files'] or total>policy['max_bytes']:
            raise pre.Blocked('review_inventory_budget')
        entries[physical]=(logical,oid.decode(),size,mode.decode())
    if not any(v[0].startswith('plugin/') for v in entries.values()):
        raise pre.Blocked('review_missing_control_plane')
    return entries

def blob_hashes(repo, wanted):
    if not wanted:return {}
    ordered=sorted(wanted)
    request=''.join(oid+'\n' for oid,_ in ordered).encode()
    p=subprocess.run(['git','-C',str(repo),'cat-file','--batch'],input=request,
        stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=55,check=False)
    if p.returncode:raise pre.Blocked('review_blob_read_failed')
    if len(p.stdout)>sum(size for _,size in ordered)+128*len(ordered):
        raise pre.Blocked('review_blob_response_budget')
    pos=0; out={}
    for oid,size in ordered:
        end=p.stdout.find(b'\n',pos)
        if end<0 or p.stdout[pos:end]!=f'{oid} blob {size}'.encode():
            raise pre.Blocked('review_blob_header_mismatch')
        start=end+1; pos=start+size
        data=p.stdout[start:pos]
        if len(data)!=size or p.stdout[pos:pos+1]!=b'\n':
            raise pre.Blocked('review_blob_size_mismatch')
        pos+=1
        if hashlib.sha1(f'blob {size}\0'.encode()+data).hexdigest()!=oid:
            raise pre.Blocked('review_blob_identity_mismatch')
        out[(oid,size)]=pre.digest(data)
    if pos!=len(p.stdout):raise pre.Blocked('review_blob_trailing_data')
    return out

def component(path):
    parts=path.split('/')
    return '/'.join(parts[:2]) if len(parts)>2 else parts[0]

class ReviewSession:
    def __init__(self,repo,policy):
        self.repo=Path(repo); self.policy=policy
        self.entries={}; self.hashes={}; self.commit=None
    def observe(self,sha):
        entries=tree_index(self.repo,sha,self.policy)
        wanted={(v[1],v[2]) for v in entries.values()}
        missing=wanted-self.hashes.keys()
        hashes={k:self.hashes[k] for k in wanted if k in self.hashes}
        hashes.update(blob_hashes(self.repo,missing))
        files={}
        for logical,oid,size,_ in entries.values():
            value=hashes[(oid,size)]
            if logical in files and (not logical.startswith('mu/') or files[logical]!=value):
                raise pre.Blocked('review_alias_content_conflict:'+logical)
            files[logical]=value
        previous=self.entries
        delta={k for k in previous.keys()|entries.keys() if previous.get(k)!=entries.get(k)}
        affected=set()
        for k in delta:
            if k in previous:affected.add(previous[k][0])
            if k in entries:affected.add(entries[k][0])
        report={'contract':'mad4b.incremental-source-review.v1',
            'previous_commit':self.commit,'commit':sha,'physical_files':len(entries),
            'logical_files':len(files),'changed_physical_paths':len(delta),
            'affected_logical_paths':len(affected),'affected_components':dict(sorted(Counter(component(p) for p in affected).items())),
            'blobs_hashed':len(missing),'blobs_reused':len(wanted)-len(missing),
            'bytes_hashed':sum(size for _,size in missing),'raw_git_inventory_sha256':pre.inventory_digest(files),
            'observation_only':True,'authorizing':False,'full_preflight_required':True}
        self.entries,self.hashes,self.commit=entries,hashes,sha
        return files,report

def review(config,policy,base,ref,target='both',verify_full=False):
    repo=Path(config['repo']); ref=pre.branch_name(ref)
    resolve=lambda:pre.command(['git','-C',str(repo),'rev-parse','--verify','refs/heads/'+ref+'^{commit}']).decode()
    head=resolve(); session=ReviewSession(repo,policy)
    _,baseline=session.observe(base)
    files,result=session.observe(head)
    result['baseline_blobs_hashed']=baseline['blobs_hashed']
    result['baseline_bytes_hashed']=baseline['bytes_hashed']
    result['source_reference']=ref
    result['archive_equivalence']='NOT_VERIFIED'
    if verify_full:
        full,_=pre.archive_git(repo,head,policy)
        result['archive_equivalence']='MATCHED' if full==files else 'DIFFERENT_FULL_REVIEW_REQUIRED'
    targets={}
    for site in (['toursdev','wayfa'] if target=='both' else [target]):
        live=pre.inventory_live(Path(config[site]),policy)
        r=pre.reconcile(files,live,policy)
        targets[site]={k:r[k] for k in ('exact_matches','changed','source_only','live_only','protected_conflicts','reconciliation_delta_count','reconciliation_plan_sha256')}
        targets[site]['components']=dict(sorted(Counter(component(x['path']) for x in r['reconciliation_actions']).items()))
        targets[site]['observation_only']=True
    if resolve()!=head:raise pre.Blocked('local_branch_moved_during_incremental_review')
    result['targets']=targets
    return result

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--base',required=True)
    parser.add_argument('--ref',required=True)
    parser.add_argument('--target',choices=['both','toursdev','wayfa'],default='both')
    parser.add_argument('--verify-full',action='store_true')
    parser.add_argument('--host-config',default='/opt/mad4b-company-provisioning/config/release-source-host-config.json')
    args=parser.parse_args()
    try:
        config=pre.load_host_config(Path(args.host_config))
        policy=json.loads((pre.HERE/'policy.json').read_text())
        print(json.dumps(review(config,policy,args.base,args.ref,args.target,args.verify_full),ensure_ascii=False))
        return 0
    except (pre.Blocked,ValueError,OSError,subprocess.TimeoutExpired) as e:
        print(json.dumps({'status':'BLOCKED','reason':str(e),'authorizing':False,'full_preflight_required':True}))
        return 2
if __name__=='__main__':raise SystemExit(main())
