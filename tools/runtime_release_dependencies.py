"""Observed dependency graph for original local component review, never admission."""
import re,json,subprocess
from generic_plugin_source_review import git_bytes, require, SourceReviewError
PREFIX='wp-content/plugins/'
# Only literal WP_PLUGIN_DIR requires/includes on a single PHP source line.
PATTERN=r'''^\s*(require(?:_once)?|include(?:_once)?)\s*\(?\s*WP_PLUGIN_DIR\s*\.\s*['"]/([a-z0-9][a-z0-9-]+)/([a-zA-Z0-9_./-]+\.php)['"]\s*\)?\s*;'''
def class_observations(repo,commit,active_plugins=()):
    """Observe MU and cross-plugin class references from one immutable Git tree."""
    def scan(pattern,scopes):
        result=subprocess.run(['git','-C',str(repo),'grep','-n','-I','-E',pattern,commit,'--',*scopes],
                              capture_output=True,timeout=45)
        require(result.returncode in (0,1),'MU_CLASS_SOURCE_SCAN_FAILED')
        for line in result.stdout.decode(errors='replace').splitlines():
            if not line.startswith(commit+':'):continue
            try:path,number,code=line[len(commit)+1:].split(':',2)
            except ValueError:continue
            if any(x in ('tests','test','vendor','fixtures','node_modules') for x in path.split('/')):continue
            yield path,number,code
    mu=[':(glob)wp-content/mu-plugins/*.php',':(glob)wp-content/mu-plugins/**/*.php']
    plugins=[':(glob)wp-content/plugins/**/*.php']
    # Release overlays are executable PHP sources installed outside the checked-in
    # wp-content tree. Count their declarations, but never infer deployment.
    overlays=[':(glob)ops/**/overlays/**/*.php']
    declarations={}
    declaration=r'\b(?:class|interface|trait|enum)\s+(MAD4B_[A-Za-z0-9_]+)\b'
    for path,number,code in scan('(class|interface|trait|enum)[[:space:]]+MAD4B_',mu+plugins+overlays):
        for symbol in re.findall(declaration,code,re.I):
            declarations.setdefault(symbol.lower(),set()).add(path)
    refs={};plugin_refs={}
    active_plugins=set(active_plugins)
    for path,number,code in scan(r'MAD4B_[A-Za-z0-9_]+[[:space:]]*::|class_exists[[:space:]]*\(',mu+plugins if active_plugins else mu):
        names=re.findall(r'\b(MAD4B_[A-Za-z0-9_]+)\s*::',code)
        names+=re.findall(r"""class_exists\s*\(\s*['"](MAD4B_[A-Za-z0-9_]+)['"]""",code)
        for name in names:
            if path.startswith(PREFIX):
                plugin=path[len(PREFIX):].split('/')[0]
                if plugin not in active_plugins:continue
                providers=declarations.get(name.lower(),set())
                # Internal implementation references are not inter-component edges.
                if any(p.startswith(PREFIX+plugin+'/') for p in providers):continue
                key=(plugin,name.lower())
                row=plugin_refs.setdefault(key,{'consumer':plugin,'symbol':name,'source_paths':set()})
                row['source_paths'].add(path)
                continue
            key=(path,name.lower())
            row=refs.setdefault(key,{'consumer':path,'symbol':name,'lines':set()})
            row['lines'].add(int(number))
    observed=[]
    for (path,key),row in sorted(refs.items()):
        providers=sorted(declarations.get(key,set()))
        observed.append({**row,'lines':sorted(row['lines']),'declaration_paths':providers,
                         'state':'DECLARATION_OBSERVED' if providers else 'DECLARATION_NOT_OBSERVED',
                         'overlay_only':bool(providers) and all('/overlays/' in p for p in providers)})
    mu_result={'contract':'mad4b.mu-static-class-dependency-observation.v1',
            'references':observed,
            'unresolved':[r for r in observed if not r['declaration_paths']],
            'coverage':'Lexical MU static references and literal class_exists; declarations may be conditional or inactive; external providers may exist.',
            'complete_dependency_graph':False,'release_authorized':False,
               'overlay_declarations_are_installed':False}
    plugin_rows=[]
    for (plugin,key),row in sorted(plugin_refs.items()):
        providers=sorted(declarations.get(key,set()))
        plugin_rows.append({**row,'source_paths':sorted(row['source_paths']),
                            'declaration_paths':providers,
                            'state':'DECLARATION_OBSERVED' if providers else 'DECLARATION_NOT_OBSERVED',
                            'overlay_only':bool(providers) and all('/overlays/' in p for p in providers)})
    plugin_result={'contract':'mad4b.plugin-cross-component-class-observation.v1',
                   'references':plugin_rows,
                   'unresolved':[r for r in plugin_rows if not r['declaration_paths']],
                   'coverage':'Static MAD4B class references from discovered plugin trees, grouped by consumer and symbol. Declarations do not prove registration, callability or authority.',
                   'complete_dependency_graph':False,'release_authorized':False}
    return mu_result,plugin_result

def mu_class_observation(repo,commit):
    return class_observations(repo,commit)[0]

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
    mu_observed,plugin_observed=class_observations(repo,commit,active)
    return {'contract':'mad4b.runtime-component-dependency-observation.v1','edges':edges,
       'unresolved':unresolved,'observed_dependency_order':order,
       'cycle_or_cycle_dependent_components':sorted(pending),
       'mu_class_observation':mu_observed,
       'plugin_class_observation':plugin_observed,
       'coverage':'WordPress Requires Plugins and direct literal WP_PLUGIN_DIR includes; dynamic providers, hooks and conditional runtime dependencies not certified',
       'complete_dependency_graph':False,'release_authorized':False}
