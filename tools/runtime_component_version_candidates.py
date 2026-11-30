"""Prepare exact Git source edits for candidate versions; no release grant or tag.
Original certified Control Plane/Adapter pair remains outside this lane.
"""
import hashlib,re
from generic_plugin_source_review import git_bytes,require
from runtime_release_set_review import prepare,is_asset_version_constant
def sha(b):return hashlib.sha256(b).hexdigest()
def candidate_edits(repo,baseline,commit,selected):
    review=prepare(repo,baseline,commit)
    require(isinstance(selected,(list,tuple)) and bool(selected) and len(set(selected))==len(selected),'COMPONENT_SELECTION_INVALID')
    rows={r['plugin']:r for r in review['components']}
    edits={}
    for name in sorted(selected):
        require(name in rows and name!='mad4b-site-control-plane','PROTECTED_OR_UNKNOWN_COMPONENT')
        row=rows[name]
        require(row['state']=='PATCH_OR_RC_INCREMENT_PROPOSED','VERSION_REVIEW_REQUIRED')
        old,new=row['source_version'],row['proposed_version']
        path=row['entry_path']
        require(isinstance(path,str) and re.fullmatch(re.escape('wp-content/plugins/'+name+'/')+r'[A-Za-z0-9_.-]+\.php',path),'CANDIDATE_SCOPE_INVALID')
        raw=git_bytes(repo,'show',commit+':'+path)
        body=raw.decode('utf-8')
        pattern=r'(?m)^(\s*\*?\s*Version:\s*)'+re.escape(old)+r'(?=[ \t]*\r?$)'
        after,n=re.subn(pattern,lambda m:m[1]+new,body)
        require(n==1,'PACKAGE_HEADER_VERSION_NOT_UNIQUE')
        # Only literal package-version declarations that agree with the old
        # header. Do not replace comments, contract IDs, arbitrary strings.
        pattern=r'''(\bconst\s+VERSION\s*=\s*['"]|\bdefine\s*\(\s*['"][A-Z0-9_]+_VERSION['"]\s*,\s*['"])'''+re.escape(old)+r'''(?=['"])'''
        n=0
        def replace_version(m):
            nonlocal n
            named=re.search(r"""\bdefine\s*\(\s*['"]([A-Z0-9_]+_VERSION)['"]""",m[1])
            if named and is_asset_version_constant(named[1]):return m[0]
            n+=1
            return m[1]+new
        after=re.sub(pattern,replace_version,after)
        require(n==len(row['entry_version_constants']),'PACKAGE_VERSION_DECLARATION_MISMATCH')
        edits[path]={'plugin':name,'from_version':old,'candidate_version':new,'preimage_sha256':sha(raw),
                     'postimage_sha256':sha(after.encode()),'content':after.encode()}
    return {'contract':'mad4b.runtime-component-version-candidate-edits.v1',
            'baseline_commit':baseline,'source_commit':commit,'baseline_certified':False,
            'review_digest':review['candidate_set_sha256'],'edits':edits,
            'release_registered':False,'release_certified':False,'installation_authorized':False}
