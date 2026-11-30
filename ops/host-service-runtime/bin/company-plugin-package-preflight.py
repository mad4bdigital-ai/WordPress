#!/usr/bin/env python3
"""Read-only portable ZIP admission evidence. Never installs plugins or creates 305/313."""
import hashlib,json,os,pathlib,re,subprocess,sys,time,zipfile
from central_staging_container import resolve_container
ARTIFACTS=pathlib.Path('/opt/mad4b-company-provisioning/artifacts/wayfatours-experience-source-20261104')
SOURCE=pathlib.Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy/wp-content/plugins/mad4b-experience')
WORKER_PLAN=pathlib.Path('/opt/mad4b-company-transport/native-313-independent/plugin-install-v1/plugin-install-plan.json')
WP=['docker','exec','-u','33:33',resolve_container(),'/usr/local/bin/wp','--path=/var/www/html','--skip-themes']
CODE='''$p=MAD4B_Company_Plugin_Live_Reconcile::ensure_current("wayfatours","a3a7cc36-db7e-4a14-8456-b41857def05c");if(is_wp_error($p))WP_CLI::error($p->get_error_code());echo wp_json_encode(["plan_hash"=>$p["plan_hash"],"site_uuid"=>$p["site_uuid"],"origin"=>$p["canonical_origin"],"portable_plugins"=>$p["portable_plugins"]]);'''
def sha(b):return hashlib.sha256(b).hexdigest()
def main():
    proc=subprocess.run(WP+['eval',CODE],capture_output=True,text=True,timeout=55)
    if proc.returncode:raise RuntimeError('CENTRAL_PLAN_READBACK_UNAVAILABLE')
    plan=json.loads(proc.stdout.strip().splitlines()[-1])
    if plan.get('site_uuid')!='a3a7cc36-db7e-4a14-8456-b41857def05c' or plan.get('origin')!='https://wayfatours.com':
        raise RuntimeError('SITE_SCOPE_MISMATCH')
    rows=plan.get('portable_plugins')
    if not isinstance(rows,list) or not rows or len(rows)>100:
        raise RuntimeError('SOURCE_PORTABLE_SCOPE_UNEXPECTED')
    selected=[r for r in rows if isinstance(r,dict) and r.get('slug')=='mad4b-experience']
    if len(selected)!=1:
        raise RuntimeError('EXACT_EXPERIENCE_SOURCE_MISSING_OR_DUPLICATED')
    bootstrap=(SOURCE/'mad4b-experience.php').read_text()
    match=re.search(r'(?m)^\s*\*\s*Version:\s*([0-9]+(?:\.[0-9]+){2,3})\s*$',bootstrap)
    if not match or ("const VERSION='"+match.group(1)+"'") not in bootstrap:
        raise RuntimeError('LIVE_PLUGIN_VERSION_NOT_VERIFIED')
    version=match.group(1)
    root=ARTIFACTS/('v'+version)
    latest=sorted(root.glob('tree-*/source-only-manifest.json'),key=lambda p:p.stat().st_mtime)
    if not latest:raise RuntimeError('SOURCE_PACKAGE_MISSING')
    manifest_path=latest[-1]; manifest=json.loads(manifest_path.read_text())
    if manifest.get('version')!=version:raise RuntimeError('PACKAGE_VERSION_MISMATCH')
    archive=manifest_path.parent/('mad4b-experience-'+version+'-source-only.zip')
    if archive.is_symlink() or not archive.is_file() or archive.stat().st_size>64*1024*1024:
        raise RuntimeError('PACKAGE_UNTRUSTED')
    data=archive.read_bytes()
    if sha(data)!=manifest.get('archive_sha256'):raise RuntimeError('ZIP_SHA256_MISMATCH')
    files=manifest.get('files_sha256')
    if not isinstance(files,dict) or len(files)!=manifest.get('file_count') or len(files)>1500:
        raise RuntimeError('MANIFEST_FILE_LIST_INVALID')
    if not re.fullmatch('[a-f0-9]{64}',manifest.get('source_tree_sha256','')):
        raise RuntimeError('TREE_DIGEST_INVALID')
    blob=json.dumps(files,sort_keys=True,separators=(',',':')).encode()
    if sha(blob)!=manifest['source_tree_sha256']:
        raise RuntimeError('TREE_DIGEST_MISMATCH')
    with zipfile.ZipFile(archive) as z:
        names=z.namelist()
        if len(names)!=len(files) or len(names)!=len(set(names)):raise RuntimeError('ZIP_ENTRIES_NOT_EXACT')
        for entry in z.infolist():
            name=entry.filename
            if name.startswith('/') or not name.startswith('mad4b-experience/') or '\\' in name or '..' in pathlib.PurePosixPath(name).parts or entry.is_dir():
                raise RuntimeError('ZIP_ENTRY_PATH_UNSAFE')
            sub=name[len('mad4b-experience/'):]
            if sub not in files or entry.file_size>12*1024*1024 or entry.compress_size>12*1024*1024:
                raise RuntimeError('ZIP_ENTRY_NOT_MANIFESTED')
            if (entry.external_attr>>16)&0o170000 not in (0,0o100000):
                raise RuntimeError('ZIP_NON_REGULAR_FILE')
            if sha(z.read(entry))!=files[sub]:raise RuntimeError('ZIP_ENTRY_DIGEST_MISMATCH')
    source=SOURCE
    for name,digest in files.items():
        p=source/name
        if p.is_symlink() or not p.is_file() or sha(p.read_bytes())!=digest:
            raise RuntimeError('SOURCE_HAS_CHANGED_REBUILD_REQUIRED')
    if manifest.get('site_uuid')!=plan['site_uuid'] or manifest.get('canonical_origin')!=plan['origin']:
        raise RuntimeError('PACKAGE_TARGET_SCOPE_MISMATCH')
    if selected[0]['profile_sha256']!=files['mad4b-portability.json']:
        raise RuntimeError('PROFILE_SHA_MISMATCH')
    # Advisory source-package readiness and native worker pin are separate.
    # A stale pin must NEVER be represented as an authorized install request.
    pin_match=False
    try:
        st=WORKER_PLAN.lstat()
        if (not WORKER_PLAN.is_symlink() and WORKER_PLAN.is_file()
                and st.st_uid==0 and not st.st_mode & 0o022 and st.st_size<8192):
            pinned=json.loads(WORKER_PLAN.read_text())
            pin_match=(pinned.get('archive_sha256')==manifest['archive_sha256']
                and pinned.get('site_uuid')==plan['site_uuid']
                and pinned.get('canonical_origin')==plan['origin'])
    except (OSError,ValueError,TypeError):
        pass
    output={'contract':'mad4b.company-plugin-package-preflight.v1','state':'SOURCE_ARCHIVE_AND_LIVE_TREE_VERIFIED',
      'company':'wayfatours','environment':'production','site_uuid':plan['site_uuid'],
      'plan_hash':plan['plan_hash'],'tree_sha256':manifest['source_tree_sha256'],
      'archive_sha256':manifest['archive_sha256'],'archive_files':len(files),
      'native_worker_plan_matches_current_source':pin_match,
      'native_worker_alignment_state':'ALIGNED' if pin_match else 'PIN_STALE_OR_MISSING',
      'target_install_authorized':False,'original_305_submitted':False,
      'original_313_issued':False,'production_mutated':False,'observed_epoch':int(time.time())}
    print(json.dumps(output,sort_keys=True))
if __name__=='__main__':
    try:main()
    except Exception as exc:
        print(json.dumps({'state':'PACKAGE_PREFLIGHT_HOLD','reason':str(exc),'production_mutated':False}))
        sys.exit(2)
