#!/usr/bin/env python3
"""Source-only, exact-version portable MAD4B Experience bundle.
Never modifies tenant WordPress. Output is NOT 305/312/313 authority.
"""
import hashlib,io,json,os,pathlib,re,stat,subprocess,zipfile
from datetime import datetime,timezone
from central_staging_container import resolve_container

SRC=pathlib.Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy/wp-content/plugins/mad4b-experience')
DEST=pathlib.Path('/opt/mad4b-company-provisioning/artifacts/wayfatours-experience-source-20261104')
WP_SRC=['docker','exec','-u','33:33',resolve_container(),'/usr/local/bin/wp','--path=/var/www/html','--skip-themes']
WP_DST=['docker','exec','-u','33:33','php-guxhp9y6vgh7oouuw8plxrlr','/usr/local/bin/wp','--path=/var/www/html','--skip-themes']
UUID='a3a7cc36-db7e-4a14-8456-b41857def05c'
def call(cmd):
    result=subprocess.run(cmd,capture_output=True,text=True,timeout=45,check=False)
    return result.returncode,result.stdout.strip()
def digest(b):return hashlib.sha256(b).hexdigest()
def main():
    global DEST
    if os.geteuid()!=0 or SRC.is_symlink() or not SRC.is_dir():raise RuntimeError('TRUSTED_SOURCE_REQUIRED')
    profile=json.loads((SRC/'mad4b-portability.json').read_text())
    if not(profile.get('contract')=='mad4b.plugin-portability-profile.v1'
       and profile.get('plugin')=='mad4b-experience'
       and profile.get('scope')=='tenant-portable'
       and profile.get('tenant_installation_requires_original_authorized_site_write') is True
       and profile.get('sensitive_central_authority_not_included') is True
       and profile.get('financial_or_customer_data_automatic_write') is False):
        raise RuntimeError('PORTABLE_SOURCE_PROFILE_INVALID')
    src_rc,src_status=call(WP_SRC+['plugin','get','mad4b-experience','--field=status'])
    dst_rc,dst_status=call(WP_DST+['plugin','get','mad4b-experience','--field=status'])
    ver_rc,version=call(WP_SRC+['plugin','get','mad4b-experience','--field=version'])
    if src_rc!=0 or src_status!='active' or dst_rc==0 or ver_rc!=0 or not re.fullmatch(r'[0-9]+(?:[.][0-9]+){2,3}',version):
        raise RuntimeError('SOURCE_ACTIVE_OR_TARGET_ABSENCE_PRECONDITION_DRIFT')
    main_file=(SRC/'mad4b-experience.php').read_text()
    header=re.search(r'^\s*\* Version:\s*([^\s]+)',main_file,re.M)
    const=re.search(r"const VERSION='([^']+)'",main_file)
    if not header or header.group(1)!=version or not const or const.group(1)!=version:
        raise RuntimeError('LIVE_SOURCE_VERSION_IDENTITY_DRIFT')
    DEST=DEST/('v'+version)
    parts={}
    for p in sorted(SRC.rglob('*')):
        if p.is_symlink():raise RuntimeError('SOURCE_SYMLINK_NOT_ALLOWED')
        if not p.is_file():continue
        rel=p.relative_to(SRC)
        if rel.parts[0]=='tests':continue
        if any(x.startswith('.') or x=='__pycache__' for x in rel.parts):raise RuntimeError('HIDDEN_PLUGIN_FILE_UNEXPECTED')
        if p.suffix not in ('.php','.css','.js','.json'):raise RuntimeError('UNREVIEWED_FILE_TYPE:'+str(rel))
        st=p.stat()
        if st.st_mode & stat.S_IWOTH or st.st_size>2_000_000:raise RuntimeError('UNSAFE_SOURCE_FILE')
        parts[str(rel)]=p.read_bytes()
    if not len(parts)>=25 or 'mad4b-experience.php' not in parts:raise RuntimeError('PLUGIN_COMPONENTS_INCOMPLETE')
    if not parts['mad4b-experience.php'].startswith(b'<?php'):raise RuntimeError('INVALID_WP_PLUGIN_BOOTSTRAP')
    digests={rel:digest(data) for rel,data in sorted(parts.items())}
    tree_sha=digest(json.dumps(digests,sort_keys=True,separators=(',',':')).encode())
    # Identical semantic versions can receive source edits during development.
    # Never mutate an existing archive; each exact tree has a separate immutable path.
    DEST=DEST/('tree-'+tree_sha)
    if DEST.parent.is_symlink():raise RuntimeError('ARTIFACT_PARENT_SYMLINK_DENIED')
    for rel,raw in parts.items():
        if (SRC/rel).read_bytes()!=raw:raise RuntimeError('SOURCE_CHANGED_DURING_SNAPSHOT')
    DEST.mkdir(parents=True,exist_ok=True,mode=0o700)
    if DEST.is_symlink() or DEST.stat().st_uid!=0:raise RuntimeError('DESTINATION_NOT_ROOT')
    archive=DEST/('mad4b-experience-'+version+'-source-only.zip')
    manifest=DEST/'source-only-manifest.json'
    if archive.exists() or manifest.exists():
        if (not archive.is_file() or archive.is_symlink()
            or not manifest.is_file() or manifest.is_symlink()):
            raise RuntimeError('IMMUTABLE_ARTIFACT_SET_INCOMPLETE')
        old=json.loads(manifest.read_text())
        if not (
            old.get('contract')=='mad4b.company-portable-plugin-source-preparation.v1'
            and old.get('state')=='SOURCE_PACKAGE_VERIFIED_NOT_AUTHORIZED_FOR_TENANT_WRITE'
            and old.get('site_uuid')==UUID
            and old.get('plugin')=='mad4b-experience'
            and old.get('version')==version
            and old.get('source_tree_sha256')==tree_sha
            and old.get('files_sha256')==digests
            and old.get('archive_sha256')==digest(archive.read_bytes())
            and old.get('tenant_modified') is False
        ):raise RuntimeError('IMMUTABLE_SOURCE_ARTIFACT_OR_DIGEST_DRIFT')
        with zipfile.ZipFile(archive) as z:
            if set(z.namelist())!={'mad4b-experience/'+k for k in parts}:
                raise RuntimeError('IMMUTABLE_ARCHIVE_FILES_DRIFT')
            for rel,raw in parts.items():
                if z.read('mad4b-experience/'+rel)!=raw:
                    raise RuntimeError('IMMUTABLE_ARCHIVE_FILE_BYTES_DRIFT')
        print(json.dumps({'state':'IMMUTABLE_SOURCE_ARTIFACT_REVERIFIED',
                          'archive_sha256':old['archive_sha256'],
                          'file_count':old['file_count'],
                          'tenant_modified':False,'original_305_312_313_required':True}))
        return
    tmp=DEST/'.experience-build.zip'
    with zipfile.ZipFile(tmp,'w',zipfile.ZIP_DEFLATED,compresslevel=8) as z:
        for rel,raw in sorted(parts.items()):
            info=zipfile.ZipInfo('mad4b-experience/'+rel,date_time=(2026,11,4,0,0,0))
            info.compress_type=zipfile.ZIP_DEFLATED
            info.external_attr=(0o644 & 0xffff)<<16
            z.writestr(info,raw)
    with zipfile.ZipFile(tmp) as z:
        if len(z.namelist())!=len(parts):raise RuntimeError('ARCHIVE_FILES_MISMATCH')
        for rel,raw in parts.items():
            if z.read('mad4b-experience/'+rel)!=raw:raise RuntimeError('ARCHIVE_SOURCE_BYTES_MISMATCH')
    os.chmod(tmp,0o600)
    os.replace(tmp,archive)
    record={
        'contract':'mad4b.company-portable-plugin-source-preparation.v1',
        'state':'SOURCE_PACKAGE_VERIFIED_NOT_AUTHORIZED_FOR_TENANT_WRITE',
        'source':'https://tours.dev.mad4b.com',
        'company':'wayfatours','environment':'production',
        'canonical_origin':'https://wayfatours.com','site_uuid':UUID,
        'plugin':'mad4b-experience','version':version,
        'source_tree_sha256':tree_sha,
        'source_active':True,'target_plugin_absent':True,
        'archive_sha256':digest(archive.read_bytes()),
        'files_sha256':digests,
        'file_count':len(parts),'tests_excluded':True,
        'new_grants_issued':False,'job_305_submitted':False,
        'job_312_admitted':False,'receipt_313_issued':False,
        'tenant_modified':False,
        'original_305_312_313_required':True,
        'observed_utc':datetime.now(timezone.utc).isoformat()
    }
    manifest=DEST/'source-only-manifest.json'; temp=DEST/'.manifest.tmp'
    temp.write_text(json.dumps(record,indent=2,sort_keys=True)+'\n')
    os.chmod(temp,0o600);os.replace(temp,manifest)
    print(json.dumps({k:v for k,v in record.items() if k not in ('files_sha256',)}))
if __name__=='__main__':main()
