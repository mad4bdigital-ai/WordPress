"""Canonical Git object observation only. Never grants release authority."""
import hashlib,json,os,re,stat,subprocess
from pathlib import Path,PurePosixPath
HOST_CONFIG=Path('/opt/mad4b-company-provisioning/config/release-source-host-config.json')
ROOT=Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/source-git/wordpress')
SHA=re.compile(r'[0-9a-f]{40}\Z')
class SourceReadError(ValueError):pass
def require(ok,code):
    if not ok:raise SourceReadError(code)
def git(repo,*args):
    # Do not inherit caller-supplied Git object store, working tree or config.
    env={k:v for k,v in os.environ.items() if not k.startswith('GIT_')}
    env.update(GIT_TERMINAL_PROMPT='0',GIT_NO_REPLACE_OBJECTS='1',GIT_OPTIONAL_LOCKS='0',GIT_NO_LAZY_FETCH='1')
    result=subprocess.run(['git','-C',str(repo),*args],capture_output=True,timeout=10,check=False,env=env)
    require(result.returncode==0,'canonical_git_read_failed')
    return result.stdout
def controlled(path,kind):
    st=path.lstat()
    require(not path.is_symlink() and st.st_uid==0 and not st.st_mode&0o022 and
            (stat.S_ISDIR(st.st_mode) if kind=='dir' else stat.S_ISREG(st.st_mode)),'untrusted_source_path')
def repository():
    controlled(HOST_CONFIG,'file')
    require(HOST_CONFIG.stat().st_size<=65536,'host_config_too_large')
    c=json.loads(HOST_CONFIG.read_text())
    require(c.get('contract')=='mad4b.release-source-host-config.v1','host_config_contract_invalid')
    require(c.get('repo')==str(ROOT) and ROOT.resolve(strict=True)==ROOT,'canonical_root_mismatch')
    controlled(ROOT,'dir');controlled(ROOT/'.git','dir')
    require(git(ROOT,'rev-parse','--show-toplevel').decode().strip()==str(ROOT),'canonical_root_mismatch')
    require(git(ROOT,'rev-parse','--path-format=absolute','--git-common-dir').decode().strip()==str(ROOT/'.git'),'canonical_common_dir_mismatch')
    return ROOT
def pinned_blob(repo,commit,path,ref=None):
    require(repo==ROOT and isinstance(commit,str) and SHA.fullmatch(commit),'invalid_source_commit')
    p=PurePosixPath(path)
    require(not p.is_absolute() and str(p)==path and '..' not in p.parts and bool(p.parts),'invalid_source_path')
    if ref is not None:
        require(isinstance(ref,str) and ref.startswith('refs/') and
                git(repo,'check-ref-format',ref)==b'','invalid_source_ref')
        require(git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()==commit,'local_git_candidate_ref_drift')
    require(git(repo,'cat-file','-t',commit).strip()==b'commit','invalid_source_commit')
    line=git(repo,'ls-tree','-z',commit,'--',path)
    require(line.startswith((b'100644 blob ',b'100755 blob ')) and line.endswith(b'\t'+path.encode()+b'\0') and line.count(b'\0')==1,'invalid_source_blob')
    size=int(git(repo,'cat-file','-s',commit+':'+path))
    require(0<=size<=4_000_000,'source_blob_too_large')
    data=git(repo,'cat-file','blob',commit+':'+path)
    require(len(data)==size,'source_blob_size_changed')
    if ref is not None:require(git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()==commit,'local_git_candidate_ref_drift')
    return data
def historical_plan_source(plan):
    """Prove original plan content and Git objects, NOT signature or authority."""
    require(isinstance(plan,dict) and plan.get('contract')=='mad4b.company-code-release.plan.v1','invalid_plan_contract')
    unsigned={k:v for k,v in plan.items() if k not in ('plan_sha256','changed_count')}
    digest=hashlib.sha256(json.dumps(unsigned,sort_keys=True,ensure_ascii=False,separators=(',',':')).encode()).hexdigest()
    require(digest==plan.get('plan_sha256'),'plan_digest_mismatch')
    repo=repository()
    rows=plan.get('files')
    require(isinstance(rows,list) and 1<=len(rows)<=24,'invalid_plan_files')
    for row in rows:
        data=pinned_blob(repo,plan['git_commit'],row['source'])
        require(hashlib.sha256(data).hexdigest()==row['source_sha256'],'plan_source_digest_mismatch')
    return {'plan_sha256':digest,'source_commit':plan['git_commit'],'files_verified':len(rows),'historical_git_root':plan.get('git_root'),'canonical_repository':str(repo),'source_objects_verified':True,'authorizing':False,'grant_verified':False,'release_certified':False}
