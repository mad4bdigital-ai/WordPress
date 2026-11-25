"""Prepare component artifact index from exact source candidate version edits.
Uses the original generic source builder; never registers an installable release.
"""
import hashlib,json,re
from generic_plugin_source_review import build_candidate,git_bytes,require
from runtime_release_set_review import header,digest
def build_set(repo,commit,edits):
    require(edits.get('contract')=='mad4b.runtime-component-version-candidate-edits.v1','VERSION_EDIT_RECORD_INVALID')
    require(git_bytes(repo,'rev-parse',commit+'^').decode().strip()==edits['source_commit'],'CANDIDATE_PARENT_MISMATCH')
    rows=[];archives={}
    expected=set(edits['edits'])
    changed=set(git_bytes(repo,'diff','--name-only',edits['source_commit'],commit,'--','wp-content/plugins').decode().splitlines())
    require(changed==expected,'CANDIDATE_PLUGIN_DIFF_MISMATCH')
    for path,e in sorted(edits['edits'].items()):
        name=e['plugin']
        require(isinstance(name,str) and re.fullmatch(r'[a-z0-9][a-z0-9-]{1,79}',name)
                and name!='mad4b-site-control-plane' and isinstance(path,str)
                and re.fullmatch(re.escape('wp-content/plugins/'+name+'/')+r'[A-Za-z0-9_.-]+\.php',path),'CANDIDATE_SCOPE_INVALID')
        before=header(repo,edits['source_commit'],name)
        require(before and before['entry']==path and before['version']==e['from_version'],'CANDIDATE_PREIMAGE_ENTRY_MISMATCH')
        for ref,field in [(edits['source_commit'],'preimage_sha256'),(commit,'postimage_sha256')]:
            require(hashlib.sha256(git_bytes(repo,'show',ref+':'+path)).hexdigest()==e[field],'VERSION_EDIT_DIGEST_MISMATCH')
        h=header(repo,commit,name)
        require(h and h['entry']==path and h['version']==e['candidate_version'] and all(c==h['version'] for c in h['entry_version_constants']),'CANDIDATE_VERSION_MISMATCH')
        rec,archive=build_candidate(repo,name,commit)
        require(rec['source_version']==h['version'] and rec['source_entry_path']==path and rec['archive_source_match'] is True,'BUILDER_READBACK_MISMATCH')
        rows.append(rec);archives[name]=archive
    identity={'source_commit':commit,'component_artifacts':rows,'version_review_digest':edits['review_digest']}
    return {'contract':'mad4b.runtime-component-candidate-set.v1',**identity,'candidate_set_sha256':digest(identity),
            'state':'BUILT_UNCERTIFIED','release_registered':False,'release_certified':False,
            'installation_authorized':False,'original_pair_certification_required':True},archives
