#!/usr/bin/env python3
"""Verify bundled package-only rows against original signed release assets.
No site access, registry writes, provider behavioral certificate or install grant.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile
import zipfile
from tools.master_component_certification_intake import inspect_historical_distribution

CONFIG = 'wp-content/plugins/mad4b-site-control-plane/config/'
REPO = 'mad4bdigital-ai/WordPress'
TAG = 'mad4b-site-control-plane-update-channel'
URL = 'https://github.com/' + REPO + '/releases/download/' + TAG + '/'


def projection(inspection, package, source_row):
    if (inspection.get('state') != 'VERIFIED_PUBLISHED_ORIGINAL'
            or inspection.get('signature_verified') is not True
            or inspection.get('verified_subjects') != 3
            or inspection.get('deployment_authorized') is not False
            or inspection.get('provider_certificate_issued') is not False
            or inspection.get('authorizing') is not False):
        raise ValueError('exact signed package inspection required')
    slug, source, version, sha = (inspection[k] for k in ('provider_id','source_commit_sha','version','archive_sha256'))
    if (source_row.get('id') != slug or source_row.get('provider_id') != slug
            or source_row.get('plugin_file') != inspection['plugin_file']
            or source_row.get('candidate_source_commit_sha') != source
            or source_row.get('candidate_artifact_version') != version
            or source_row.get('candidate_archive_sha256') != sha):
        raise ValueError('source registry binding mismatch')
    if package.is_symlink() or not package.is_file() or hashlib.sha256(package.read_bytes()).hexdigest() != sha:
        raise ValueError('original package changed after verification')
    with zipfile.ZipFile(package) as z:
        files = {m.filename.removeprefix(slug+'/'): hashlib.sha256(z.read(m)).hexdigest() for m in z.infolist() if not m.is_dir()}
    identity = inspection['provider_identity']
    if (len(files) != inspection['archive_file_count'] or package.stat().st_size != inspection['archive_bytes']
            or hashlib.sha256(json.dumps(files,sort_keys=True,separators=(',',':')).encode()).hexdigest() != identity['file_manifest_sha256']):
        raise ValueError('exact package file manifest mismatch')
    return {'label':source_row['label'],'plugin_file':inspection['plugin_file'],'version':version,
            'archive':inspection['package_asset'],'archive_sha256':sha,'archive_bytes':inspection['archive_bytes'],
            'certification_authority':'first_party_master_release:'+source,'package_url':URL+inspection['package_asset'],
            'source_commit_sha':source,'evidence_asset':inspection['evidence_asset'],'signer_master_sha':inspection['signer_master_sha'],
            'contract_mode':'first_party_package_only','runtime_capability_certified':False,
            'production_authorized':False,'site_write_authorized':False,'critical_files':dict(sorted(files.items()))}


def verify(repo, master):
    repo=Path(repo).resolve()
    cfg=json.loads((repo/CONFIG/'certified-providers.json').read_text())
    sources=json.loads((repo/CONFIG/'cross-plugin-sources.json').read_text())
    rows=cfg.get('package_only_providers', {})
    if not isinstance(rows,dict) or set(rows)&set(cfg['providers']):
        raise ValueError('package-only catalog shadows runtime providers')
    result={}
    with tempfile.TemporaryDirectory(prefix='first-party-contract-check-') as tmp:
        root=Path(tmp)
        for slug,row in sorted(rows.items()):
            if not re.fullmatch(r'[a-z][a-z0-9-]*',slug) or not isinstance(row,dict):
                raise ValueError('invalid provider ID')
            candidates=[r for r in sources['sources'] if r.get('id')==slug]
            if len(candidates)!=1: raise ValueError('ambiguous candidate')
            pin=candidates[0]; source=pin['candidate_source_commit_sha']; sha=pin['candidate_archive_sha256']
            if not re.fullmatch(r'[a-f0-9]{40}',source) or not re.fullmatch(r'[a-f0-9]{64}',sha): raise ValueError('invalid source pin')
            package=f'mad4b-component-{slug}-{source}-{sha}.zip'; evidence=row.get('evidence_asset','')
            if row.get('archive')!=package or not re.fullmatch(re.escape('mad4b-component-history-'+slug+'-'+source+'-')+r'[a-f0-9]{64}[.]zip',evidence):
                raise ValueError('invalid canonical release asset')
            for name in (package,evidence):
                subprocess.run(['gh','release','download',TAG,'--repo',REPO,'--pattern',name,'--dir',str(root)],check=True,timeout=90)
            checked=inspect_historical_distribution(repo,root/evidence,root,master=master)
            expected=projection(checked,root/package,pin)
            if row != expected: raise ValueError('bundled provider package contract mismatch: '+slug)
            result[slug]={'archive_sha256':sha,'version':row['version'],'critical_files':len(row['critical_files']),'signature_verified':True}
    print(json.dumps({'contract':'mad4b.package-only-provider-catalog-verification.v1','components':result,'runtime_capability_certified':False,'site_write_authorized':False,'production_authorized':False},sort_keys=True))

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--repo',type=Path,default=Path.cwd());p.add_argument('--master',required=True);a=p.parse_args();verify(a.repo,a.master)
