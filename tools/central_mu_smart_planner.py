#!/usr/bin/env python3
"""Evidence-driven MU migration planning: identify dependencies, owners and safe batches.
Read-only; output is NOT deployment authorization.
"""
import argparse
import hashlib
import json
import re
from collections import defaultdict
from pathlib import Path

HOOK = re.compile(r'\badd_(?:action|filter)\s*\(\s*[\'\"]([^\'\"]+)')
SYMBOL = re.compile(r'\b(?:final\s+)?class\s+([A-Za-z_][A-Za-z_0-9]*)|\bfunction\s+([A-Za-z_][A-Za-z_0-9]*)')
# Detect declarations at file scope only. Class methods, strings and comments
# are not global symbols and must not merge unrelated dependency groups.
PHP_LEX = re.compile(r"/\*.*?\*/|//[^\n]*|\#[^\n]*|'(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\"",re.S)
DECL = re.compile(r"\b(?:(?:final|abstract)\s+)?class\s+([A-Za-z_][A-Za-z_0-9]*)|\bfunction\s+&?\s*([A-Za-z_][A-Za-z_0-9]*)\s*\(")
def global_declarations(source):
    clean=PHP_LEX.sub(lambda m:'\n'*m.group().count('\n')+' '*(len(m.group())-m.group().count('\n')),source)
    depth=0;names=set();last=0
    for m in DECL.finditer(clean):
        for char in clean[last:m.start()]:
            if char=='{':depth+=1
            elif char=='}':depth=max(0,depth-1)
        if depth==0:names.add(m.group(1) or m.group(2))
        last=m.start()
    return sorted(names)

FILE_REF = re.compile(r'(?:require|include)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*[\'\"](/[^\'\"]+)')
COMMERCE_NAME = re.compile(r'(?:payment|checkout|order|booking|token|rate|price|pricing|supplier|commercial|currency|refund|cart)', re.I)
MIGRATOR_BLOCKED = ('__DIR__','__FILE__','WPMU_PLUGIN_DIR','require_once','include_once','register_rest_route','tours.dev.mad4b.com')
SENSITIVE = ('register_rest_route','permission_callback','current_user_can','wp_insert_post','wp_delete_post','$wpdb','update_option','delete_option','wp_schedule_event','wp_remote_post','wp_remote_get','file_put_contents','unlink(','rename(','setcookie(','header(')

def plan(root, max_batch=12):
    mu=root/'mu-plugins';plugins=root/'plugins';files=sorted(x for x in mu.glob('*.php') if x.is_file() and not x.is_symlink());native=defaultdict(list)
    for f in plugins.rglob('*.php'):
        if any(x in f.parts for x in ('vendor','tests','test','legacy-mu-tree','node_modules','backup')):continue
        if f.is_symlink() or f.stat().st_size>250000:continue
        native[hashlib.sha256(f.read_bytes()).hexdigest()].append(str(f.relative_to(plugins)))
    data=[];symbols=defaultdict(list)
    for f in files:
        raw=f.read_bytes();s=raw.decode('utf-8','replace');sha=hashlib.sha256(raw).hexdigest();hooks=sorted(set(HOOK.findall(s)));names=global_declarations(s)
        for n in names:symbols[n].append(f.name)
        deps=[str((mu/x.lstrip('/')).resolve()) for x in FILE_REF.findall(s)]
        reasons=[]
        if f.name=='003-mad4b-lifecycle-access.php':reasons.append('protected')
        if f.name.startswith(('00','01')):reasons.append('early_boot')
        if any(t in s for t in SENSITIVE):reasons.append('sensitive_side_effect')
        if '__DIR__' in s or 'WPMU_PLUGIN_DIR' in s or '__FILE__' in s:reasons.append('path_sensitive')
        if 'require' in s or 'include' in s:reasons.append('module_dependency')
        if 'tours.dev.mad4b.com' in s or 'get_site_url(' in s:reasons.append('host_binding')
        if not hooks:reasons.append('no_static_hooks')
        if len(raw)>3200:reasons.append('complex')
        data.append({'file':f.name,'sha256':sha,'bytes':len(raw),'hooks':hooks,'symbols':names,'dependencies':deps,'exact_native_matches':native.get(sha,[]),'risk_reasons':reasons})
    for x in data:
        overlaps=sorted(set(n for symbol in x['symbols'] for n in symbols[symbol] if n!=x['file']))
        if overlaps:x['risk_reasons'].append('symbol_collision');x['symbol_overlaps']=overlaps
        x['tier']='manual' if x['risk_reasons'] else 'candidate'
        x['native_owner_verified']=False
    # Batch-admission is deliberately separate from the conservative diagnostic tier.
    # Size alone is not a dependency; complex code still needs behavioral qualification.
    # A missing dependency edge is never interpreted as proof of independence.
    for x in data:
        source=(mu/x['file']).read_text(encoding='utf-8',errors='replace')
        blockers=[]
        if x['file']=='003-mad4b-lifecycle-access.php' or x['file'].startswith(('00','01')):blockers.append('protected_or_early_boot')
        if any(token in source for token in MIGRATOR_BLOCKED):blockers.append('migrator_unsupported_payload')
        if 'symbol_collision' in x['risk_reasons']:blockers.append('symbol_collision_unresolved')
        if 'sensitive_side_effect' in x['risk_reasons']:blockers.append('sensitive_side_effect')
        if 'module_dependency' in x['risk_reasons']:blockers.append('module_dependency_unverified')
        if 'host_binding' in x['risk_reasons']:blockers.append('host_binding_unverified')
        if 'no_static_hooks' in x['risk_reasons']:blockers.append('no_static_hooks')
        if 'complex' in x['risk_reasons']:blockers.append('behavioral_contract_required')
        if COMMERCE_NAME.search(x['file']):blockers.append('commerce_contract_required')
        # Separate structural migration blockers from evidence that must be
        # tested. Length is a review signal, never a dependency edge.
        structural={'protected_or_early_boot','migrator_unsupported_payload',
                    'symbol_collision_unresolved','module_dependency_unverified',
                    'host_binding_unverified','no_static_hooks'}
        x['structural_blockers']=[b for b in blockers if b in structural]
        x['qualification_requirements']=[b for b in blockers if b not in structural]
        x['migration_track']='blocked' if x['structural_blockers'] else (
            'contract_test' if x['qualification_requirements'] else 'batch_preflight')
        x['batch_blockers']=blockers
        x['batch_ready']=not blockers
    # Connected components: symbol collisions and direct MU-file includes.
    # This is a partial static graph, not complete runtime dependency discovery.
    by_name={x['file']:x for x in data}
    parent={name:name for name in by_name}
    def find(name):
        while parent[name]!=name:
            parent[name]=parent[parent[name]]
            name=parent[name]
        return name
    def union(a,b):
        a=find(a);b=find(b)
        if a!=b:parent[max(a,b)]=min(a,b)
    hook_owners=defaultdict(list)
    for x in data:
        for hook in x['hooks']:hook_owners[hook].append(x['file'])
    # Shared hooks are co-subscribers, not dependencies: never union solely on hook names.
    for x in data:
        x['shared_hook_subscribers']=sorted(set(n for hook in x['hooks'] for n in hook_owners[hook] if n!=x['file']))
        for other in x.get('symbol_overlaps',[]):union(x['file'],other)
        # Only direct MU-file includes create a concrete graph edge.
        # Do not union asset paths, external plugins, or shared hooks.
        for dep in x['dependencies']:
            target=Path(dep)
            if target.parent == mu.resolve() and target.name in by_name:
                union(x['file'],target.name)
                x.setdefault('direct_mu_dependencies',[]).append(target.name)
    components=defaultdict(list)
    for name in sorted(by_name):components[find(name)].append(name)
    groups=[]
    for members in components.values():
        risks=sorted(set(r for name in members for r in by_name[name]['risk_reasons']))
        groups.append({'members':members,'size':len(members),'risk_reasons':risks,'migration_eligible':not risks,'native_owner_verified':False,'apply_authorized':False})
    groups.sort(key=lambda g:(not g['migration_eligible'],-g['size'],g['members'][0]))
    candidates=[x for x in data if x['batch_ready']]
    batches=[{'batch':i//max_batch+1,'files':[x['file'] for x in candidates[i:i+max_batch]],'requires_owner_parity':True,'requires_http_parity':True,'apply_authorized':False} for i in range(0,len(candidates),max_batch)]
    # Qualification queues are planning work, not deployment authorization.
    # Keep behavioral-contract work visible instead of returning zero batches
    # whenever the conservative source-size heuristic flags every file.
    reviewable=[x for x in data if x['migration_track']=='contract_test']
    qualification_batches=[{'batch':i//max_batch+1,
                            'files':[x['file'] for x in reviewable[i:i+max_batch]],
                            'qualification_requirements':sorted(set(r for item in reviewable[i:i+max_batch] for r in item['qualification_requirements'])),
                            'apply_authorized':False}
                           for i in range(0,len(reviewable),max_batch)]
    track_counts={track:sum(x['migration_track']==track for x in data) for track in ('blocked','contract_test','batch_preflight')}
    return {'schema':'central-mu-smart-plan.v2','track_counts':track_counts,'total':len(data),'candidate_count':len(candidates),'manual_count':len(data)-len(candidates),'batches':batches,'qualification_batches':qualification_batches,'dependency_groups':groups,'group_count':len(groups),'dependency_graph_scope':'symbol_collisions_and_literal_dir_includes_only','files':data,'batch_admission':'conservative_preflight_only','execution_authorized':False}

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--wp-content',type=Path,required=True);p.add_argument('--output',type=Path,required=True);p.add_argument('--max-batch',type=int,default=12);a=p.parse_args()
    if not 1<=a.max_batch<=30:raise SystemExit('invalid batch size')
    d=plan(a.wp_content,a.max_batch);a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(d,indent=2)+'\n');print(json.dumps({k:v for k,v in d.items() if k not in ('files','dependency_groups')},ensure_ascii=False))
