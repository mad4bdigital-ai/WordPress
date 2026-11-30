#!/usr/bin/env python3
"""Compatibility projection of the original canonical local release verifier.
No signing, publishing, grants or deployment. Preserve old status restrictions.
"""
import json,sys
from pathlib import Path
ROOT=Path('/opt/mad4b-company-provisioning/local-git')
TOOLS=Path(__file__).resolve().parent

def project(source):
    import mad4b_local_release_router as router
    r=source['report']; c=source['receipt']; a=source['index']
    if a.get('owner_certified') or a.get('write_grants_authorized') or a.get('site_modified'):raise ValueError('UNEXPECTED_AUTHORIZATION_CLAIM')
    if r.get('staging_certified') or r.get('production_authorized') or r.get('publish_authorized'):raise ValueError('INVALID_RELEASE_STATUS')
    if r['archive_bytes']!=a['archive_bytes'] or r['archive_sha256']!=a['archive_sha256'] or c['archive_sha256']!=a['archive_sha256']:raise ValueError('PACKAGE_SHA256_MISMATCH')
    return {'contract':'mad4b.local-control-plane-release-status.v1','readback':'VERIFIED','local_git':str(source['repo']),'tag':a['immutable_local_tag'],'exact_commit_sha':source['commit'],'archive_sha256':a['archive_sha256'],'archive_bytes':a['archive_bytes'],'php83_file_checks':r['php83_syntax_gate']['files_checked'],'native_checks_passed':sum(x['state']=='PASS' for x in r['tests']['checks']),'git_remotes':len(router.git(router.CANONICAL_REPO,'remote').splitlines()),'github_fallback_enabled':False,'source_used':'LOCAL_GIT_ONLY','build_valid':True,'independent_release_certified':False,'site_deployment_performed':False,'next_gate':'independent_owner_signed_release_and_site_specific_write_authority'}

def main():
    sys.dont_write_bytecode=True
    sys.path.insert(0,str(TOOLS))
    import mad4b_local_release_router as router
    try:
        if router.DEFAULT_INDEX!=ROOT/'selected-unified-control-plane-candidate.json':raise ValueError('UNEXPECTED_INDEX_PATH')
        source=router.selected_source_status()
        result=router.artifact_review(source["source_commit_sha"])
        if router.selected_source_status()!=source:raise ValueError("SELECTED_SOURCE_CHANGED")
        result["selected_source"]=source
        print(json.dumps(result,sort_keys=True))
        return 0
    except (router.RouteBlocked,ValueError,KeyError,OSError) as exc:
        print('BLOCKED: '+str(exc),file=sys.stderr);return 1
if __name__=='__main__':sys.exit(main())
