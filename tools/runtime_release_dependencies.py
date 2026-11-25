"""Observed dependency graph for original local component review, never admission."""
import re,json,subprocess
from generic_plugin_source_review import git_bytes, require, SourceReviewError
PREFIX='wp-content/plugins/'
# Only literal WP_PLUGIN_DIR requires/includes on a single PHP source line.
PATTERN=r'''^\s*(require(?:_once)?|include(?:_once)?)\s*\(?\s*WP_PLUGIN_DIR\s*\.\s*['"]/([a-z0-9][a-z0-9-]+)/([a-zA-Z0-9_./-]+\.php)['"]\s*\)?\s*;'''
def graph(repo,commit,rows):
    active={r['plugin'] for r in rows if r['source_tree'] and r['source_version']}
    edges=[]; unresolved=[]
    for r in rows:
        if r['plugin'] not in active:continue
        for dep in r['declared_dependencies']:
            edges.append({'consumer':r['plugin'],'provider':dep,'kind':'wordpress_requires_plugins','source':r.get('entry_path') or r['plugin']+'/'+r['plugin']+'.php','provider_discovered':dep in active})
            if dep.startswith('mad4b-') and dep not in active:unresolved.append({'consumer':r['plugin'],'provider':dep,'reason':'DECLARED_FIRST_PARTY_DEPENDENCY_UNAVAILABLE'})
    result=subprocess.run(['git','-C',str(repo),'grep','-n','-I','-e','WP_PLUGIN_DIR',commit,'--','wp-content/plugins/**/*.php'],capture_output=True,timeout=25)
    require(result.returncode in (0,1),'DEPENDENCY_SOURCE_SCAN_FAILED')
    for line in result.stdout.decode(errors='replace').splitlines():
        try:path,lineno,code=line[len(commit)+1:].split(':',2)
        except ValueError:continue
        if not path.startswith(PREFIX):continue
        rel=path[len(PREFIX):];consumer=rel.split('/')[0]
        if consumer not in active or any(p in ('tests','test','vendor','fixtures') for p in rel.split('/')):continue
        m=re.match(PATTERN,code)
        if not m or m[2]==consumer:continue
        provider=m[2];target=PREFIX+provider+'/'+m[3]
        require('..' not in m[3].split('/'),'UNSAFE_LITERAL_DEPENDENCY')
        exists=subprocess.run(['git','-C',str(repo),'cat-file','-e',commit+':'+target],capture_output=True,timeout=10).returncode==0
        edges.append({'consumer':consumer,'provider':provider,'kind':'literal_php_include','source':rel+':'+lineno,'target':target,'target_exists':exists,'provider_discovered':provider in active})
        if provider not in active or not exists:unresolved.append({'consumer':consumer,'provider':provider,'reason':'LITERAL_FIRST_PARTY_DEPENDENCY_UNAVAILABLE'})
    edges.sort(key=lambda x:(x['consumer'],x['provider'],x['source']))
    deps={n:set() for n in active}
    for e in edges:
        if e['provider'] in active:deps[e['consumer']].add(e['provider'])
    order=[];pending={k:set(v) for k,v in deps.items()}
    while pending:
        ready=sorted(k for k,v in pending.items() if not v)
        if not ready:break
        order.extend(ready)
        for k in ready:del pending[k]
        for v in pending.values():v.difference_update(ready)
    return {'contract':'mad4b.runtime-component-dependency-observation.v1','edges':edges,
       'unresolved':unresolved,'observed_dependency_order':order,
       'cycle_or_cycle_dependent_components':sorted(pending),
       'coverage':'WordPress Requires Plugins and direct literal WP_PLUGIN_DIR includes; dynamic providers, hooks and conditional runtime dependencies not certified',
       'complete_dependency_graph':False,'release_authorized':False}
