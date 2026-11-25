#!/usr/bin/env python3
"""Non-authorizing release review; never changes runtime or approval state."""
import argparse, hashlib, json, re, zipfile
from pathlib import Path, PurePosixPath

def digest(data): return hashlib.sha256(data).hexdigest()

def inventory(rows):
    result={}
    for r in rows:
        name=r['path']; p=PurePosixPath(name); h=r['sha256']; size=r['bytes']
        if p.is_absolute() or '..' in p.parts or name!=str(p) or name in result or not re.fullmatch('[a-f0-9]{64}',h) or type(size)!=int or size<0: raise ValueError('invalid_manifest_entry')
        result[name]=(h,size)
    return result

def load_bundle(folder):
    report=json.loads((folder/'STANDALONE-BUILD-REPORT.json').read_text())
    manifest=json.loads((folder/'MAD4B-BUILD-PROVENANCE.json').read_text())
    if report['source_commit_sha']!=manifest['source_commit_sha'] or report['package_manifest_digest']!=manifest['package_manifest_digest'] or report['build_fingerprint']!=manifest['build_fingerprint']: raise ValueError('bundle_identity_mismatch')
    name=report['zip_filename']
    if not re.fullmatch(r'mad4b-site-control-plane-[a-f0-9]{40}\.zip',name): raise ValueError('invalid_archive_name')
    archive=folder/name
    if archive.stat().st_size!=report['archive_bytes'] or digest(archive.read_bytes())!=report['archive_sha256']: raise ValueError('archive_integrity_failed')
    files=inventory(manifest['package_files']); prefix='mad4b-site-control-plane/'
    with zipfile.ZipFile(archive) as z:
        names=[i.filename for i in z.infolist() if not i.is_dir()]
        expected={prefix+p for p in files}|{prefix+'MAD4B-BUILD-PROVENANCE.json'}
        if len(names)!=len(set(names)) or set(names)!=expected: raise ValueError('archive_inventory_mismatch')
        if json.loads(z.read(prefix+'MAD4B-BUILD-PROVENANCE.json'))!=manifest: raise ValueError('embedded_manifest_mismatch')
        for p,(h,n) in files.items():
            b=z.read(prefix+p)
            if len(b)!=n or digest(b)!=h: raise ValueError('archive_file_integrity_failed')
    return report,manifest,files

def impact(old,new):
    added=sorted(new.keys()-old.keys()); removed=sorted(old.keys()-new.keys()); modified=sorted(p for p in old.keys()&new.keys() if old[p]!=new[p]); changed=added+removed+modified
    return {'added':added,'removed':removed,'modified':modified,'changed_count':len(changed),'classification':'same_packaged_content' if not changed else 'content_changed_requires_impact_review','review_scope':'compare prior test evidence only' if not changed else 'review changed files and dependent capabilities; retain required certification'}

def review(previous,current):
    pr,pm,pi=load_bundle(previous); cr,cm,ci=load_bundle(current); result=impact(pi,ci)
    return {'contract':'mad4b.release-impact-review.v1','baseline_kind':'local_candidate_not_deployed_release','previous_source':pr['source_commit_sha'],'current_source':cr['source_commit_sha'],'archive_integrity_verified':True,'adapter_unchanged':pm['mcp_adapter_sha256']==cm['mcp_adapter_sha256'],'manifest_digest_equal':pm['package_manifest_digest']==cm['package_manifest_digest'],'previous_local_tests_passed':pr['tests']['local_tests_passed'],'current_local_tests_passed':cr['tests']['local_tests_passed'],'impact':result,'release_certificate_required':True,'operation_authorization_required':True,'authorizing':False,'mutation_performed':False,'next_action':'review exact current candidate through original independent authority'}

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('previous',type=Path);p.add_argument('current',type=Path);a=p.parse_args();print(json.dumps(review(a.previous,a.current),indent=2))
