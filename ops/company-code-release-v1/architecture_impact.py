"""Analyze explicit dependency edges; observations alone do not imply dependencies."""
from collections import defaultdict, deque


def analyze(graph, changed=()):
    ids={n['id'] for n in graph['nodes']}
    forward={n:set() for n in ids}; reverse={n:set() for n in ids}
    for e in graph['edges']:
        if e['relation']!='DEPENDS_ON': continue
        a,b=e['source'],e['target']
        if a not in ids or b not in ids: raise ValueError('DANGLING_DEPENDENCY')
        forward[a].add(b); reverse[b].add(a)
    # Iterative Kosaraju avoids recursion limits on large inventories.
    visited=set(); order=[]
    for root in sorted(ids):
        if root in visited: continue
        visited.add(root); stack=[(root,iter(sorted(forward[root])))]
        while stack:
            node, children=stack[-1]
            child=next(children,None)
            if child is None: order.append(node); stack.pop()
            elif child not in visited:
                visited.add(child); stack.append((child,iter(sorted(forward[child]))))
    visited=set(); groups=[]
    for root in reversed(order):
        if root in visited: continue
        group=[]; stack=[root]; visited.add(root)
        while stack:
            node=stack.pop(); group.append(node)
            for child in sorted(reverse[node]):
                if child not in visited: visited.add(child); stack.append(child)
        groups.append(sorted(group))
    changed=set(changed)
    if not changed <= ids: raise ValueError('UNKNOWN_CHANGED_NODE')
    impacted=set(changed); queue=deque(sorted(changed))
    while queue:
        for dependent in sorted(reverse[queue.popleft()]):
            if dependent not in impacted: impacted.add(dependent); queue.append(dependent)
    # Keep candidate propagation separate from declared dependency guarantees.
    candidate_reverse={n:set(reverse[n]) for n in ids}
    candidate_count=0
    for e in graph['edges']:
        if e['relation'] not in ('CALLS_CANDIDATE','LOADS_CANDIDATE'): continue
        if e.get('evidence',{}).get('source_role')=='TEST_CANDIDATE': continue
        a,b=e['source'],e['target']
        if a not in ids or b not in ids: raise ValueError('DANGLING_CANDIDATE_DEPENDENCY')
        if a!=b:
            candidate_reverse[b].add(a); candidate_count+=1
    candidate_impacted=set(changed); queue=deque(sorted(changed))
    while queue:
        for dependent in sorted(candidate_reverse[queue.popleft()]):
            if dependent not in candidate_impacted:
                candidate_impacted.add(dependent); queue.append(dependent)
    # Condensation graph: provider groups precede their dependent groups.
    group_index={member:i for i,g in enumerate(groups) for member in g}
    prerequisites={i:set() for i in range(len(groups))}
    dependents={i:set() for i in range(len(groups))}
    for a,targets in forward.items():
        for b in targets:
            u,v=group_index[a],group_index[b]
            if u!=v: prerequisites[u].add(v); dependents[v].add(u)
    import heapq
    ready=[(tuple(groups[i]),i) for i,p in prerequisites.items() if not p]
    heapq.heapify(ready); ordered=[]
    while ready:
        _,i=heapq.heappop(ready); ordered.append(groups[i])
        for d in dependents[i]:
            prerequisites[d].discard(i)
            if not prerequisites[d]: heapq.heappush(ready,(tuple(groups[d]),d))
    return {'candidate_impacted':sorted(candidate_impacted),'candidate_dependency_count':candidate_count,'declared_dependency_order':ordered,'contract':'mad4b.architecture.impact.v1' ,'source_commit':graph['source_commit'],'cycles':sorted(g for g in groups if len(g)>1 or g[0] in forward[g[0]]),'impacted':sorted(impacted),'dependency_count':sum(map(len,forward.values())),'coverage_complete':False,'transfer_authorized':False}


def review_callable_effects(graph, hooks, max_symbols=500, observed_targets=()):
    """Follow lexical callable candidates, not arbitrary PHP execution."""
    if not isinstance(max_symbols,int) or not 1<=max_symbols<=5000:
        raise ValueError('INVALID_CALLABLE_REVIEW_LIMIT')
    definitions=defaultdict(list);sites=defaultdict(list);subscribers=defaultdict(list);parents=defaultdict(list);traits=defaultdict(list);implementers=defaultdict(set);types=defaultdict(set)
    for edge in graph['edges']:
        if edge['relation']=='DEFINES_SYMBOL' and edge.get('evidence',{}).get('source_role')!='TEST_CANDIDATE' and edge['target'].startswith(('php_function:','php_method:')):
            definitions[edge['target'].split(':',1)[1]].append(edge['source'].removeprefix('source_file:'))
    for site in graph.get('callable_sites',[]):
        if site['call_kind']=='CLASS_TRAIT':
            traits[site['class']].append((site.get('literal'),site.get('simple',False)))
        if site['call_kind']=='CLASS_INTERFACE' and site.get('literal'):
            implementers[site['literal']].add(site['class'])
        if site['call_kind']=='OBJECT_TYPE' and site.get('literal'):
            types[(site['path'],site['caller'],site['variable'])].add(site['literal'])
        if site['call_kind']=='CLASS_PARENT':
            parents[site['class']].append(site.get('literal'))
        if site['call_kind']=='SUBSCRIPTION' and site.get('hook'):
            subscribers[site['hook']].append(site)
        if site.get('caller'):
            sites[(site['path'],site['caller'])].append(site)
    # Trusted, out-of-band runtime evidence is a candidate root, never an
    # authorization. Require exact source-blob and definition correspondence.
    if not isinstance(observed_targets,(tuple,list)) or len(observed_targets)>250:
        raise ValueError('INVALID_OBSERVED_CALLABLES')
    observed=defaultdict(list)
    for receipt in observed_targets:
        if not isinstance(receipt,dict) or receipt.get('contract')!='mad4b.native-selected-callable-observation.v1' or receipt.get('authorizing') is not False or receipt.get('read_only_certified') is not False:
            raise ValueError('INVALID_OBSERVED_CALLABLE')
        symbol=receipt.get('symbol');path=receipt.get('path');blob=receipt.get('blob');hook=receipt.get('hook')
        if not isinstance(symbol,str) or not isinstance(path,str) or not isinstance(blob,str) or not isinstance(hook,str) or hook not in hooks:
            raise ValueError('INVALID_OBSERVED_CALLABLE_SCOPE')
        matched=[e for e in graph['edges'] if e['relation']=='DEFINES_SYMBOL' and e['source']=='source_file:'+path and e['target'] in ('php_method:'+symbol,'php_function:'+symbol) and e.get('evidence',{}).get('blob')==blob and e.get('evidence',{}).get('source_role')!='TEST_CANDIDATE']
        if len(matched)!=1 or definitions.get(symbol)!=[path]:
            raise ValueError('OBSERVED_CALLABLE_SOURCE_MISMATCH')
        observed[hook].append((path,symbol))
    rows=[]
    for hook in sorted(set(hooks)):
        roots=subscribers[hook];queue=deque();visited=set();effects=[];gaps=[];truncated=False
        def gap(site,reason):
            nonlocal truncated
            if len(gaps)<5000:
                gaps.append({'path':site.get('path'),'line':site.get('line'),'caller':site.get('caller'),'target':site.get('literal'),'hook':site.get('hook'),'reason':reason})
            else:truncated=True
        def trait_targets(owner,method,seen):
            # Do not infer adaptation precedence or missing nested traits.
            if owner in seen or len(seen)>=100:return set(),True
            seen=seen|{owner};found=set();unknown=False
            for trait,simple in traits.get(owner,[]):
                if not trait or not simple:unknown=True;continue
                candidate=trait+'::'+method
                if definitions.get(candidate):found.add(candidate)
                else:
                    more,uncertain=trait_targets(trait,method,seen)
                    found.update(more);unknown=unknown or uncertain or trait not in parents
            return found,unknown
        def resolve(site):
            target=site.get('literal')
            if isinstance(target,str) and '::' in target:
                owner,method=target.rsplit('::',1)
                traversed=set()
                force_parent=site.get('dispatch')=='PARENT'
                while owner not in traversed and len(traversed)<100:
                    traversed.add(owner)
                    candidate=owner+'::'+method
                    if not force_parent and definitions.get(candidate):
                        target=candidate;break
                    if not force_parent:
                        options,uncertain=trait_targets(owner,method,set())
                        if uncertain or len(options)>1:
                            gap(site,'TRAIT_COMPOSITION_UNRESOLVED')
                            for candidate in sorted(options):
                                if len(definitions[candidate])==1:queue.append((definitions[candidate][0],candidate))
                            return
                        if options:
                            target=next(iter(options));break
                    force_parent=False
                    lineage=parents.get(owner,[])
                    if len(lineage)!=1 or not lineage[0]:
                        if site.get('dispatch')=='PARENT' or len(traversed)>1:
                            gap(site,'PARENT_CHAIN_UNRESOLVED');return
                        break
                    owner=lineage[0]
                else:
                    gap(site,'PARENT_CHAIN_CYCLE_OR_LIMIT');return
            matches=definitions.get(target,[])
            if len(matches)==1:queue.append((matches[0],target))
            else:gap(site,'UNRESOLVED_CALLABLE' if not matches else 'AMBIGUOUS_DEFINITION')
        for site in roots:resolve(site)
        queue.extend(observed[hook])
        if not roots:gap({},'REGISTRATION_CALLBACK_UNRESOLVED')
        while queue:
            key=queue.popleft()
            if key in visited:continue
            if len(visited)>=max_symbols:truncated=True;break
            visited.add(key)
            for site in sites[key]:
                kind=site['call_kind'];effect=site.get('effect')
                if kind=='OBJECT_TYPE':continue
                if effect:
                    if len(effects)<5000:effects.append({'path':site['path'],'line':site['line'],'caller':site['caller'],'target':site.get('literal'),'method':site.get('method'),'effect':effect})
                    else:truncated=True
                if kind=='EMISSION':
                    event=site.get('hook')
                    gap(site,'HOOK_RUNTIME_SUBSCRIBERS_UNVERIFIED' if event else 'DYNAMIC_HOOK')
                    for sub in subscribers.get(event,[]):resolve(sub)
                elif kind=='SUBSCRIPTION':gap(site,'RUNTIME_REGISTRATION_EFFECT')
                elif kind in ('FUNCTION','METHOD','INDIRECT'):resolve(site)
                elif site.get('receiver_variable') and site.get('method'):
                    owners=types[(site['path'],site['caller'],site['receiver_variable'])]
                    if owners:
                        # Preserve uncertainty: declared types and local new
                        # expressions do not establish the live receiver.
                        gap(site,'RECEIVER_TYPE_CANDIDATE_UNVERIFIED')
                        candidates=set(owners)
                        for owner in owners:
                            candidates.update(implementers.get(owner,()))
                        for owner in sorted(candidates)[:100]:
                            resolve({**site,'literal':owner+'::'+site['method']})
                        if len(candidates)>100:truncated=True
                    else:gap(site,site.get('reason') or 'DYNAMIC_CALL')
                else:gap(site,site.get('reason') or 'DYNAMIC_CALL')
        rows.append({'hook':hook,'roots':[{'path':r['path'],'line':r['line'],'callback':r.get('literal')} for r in roots],
            'observed_target_roots':[{'path':p,'symbol':sym} for p,sym in sorted(set(observed[hook]))],
            'visited':[{'path':p,'symbol':sym} for p,sym in sorted(visited)],'effects':effects,'gaps':gaps,'truncated':truncated,
            'granularity':'CALLABLE_LEXICAL_CANDIDATE','coverage_complete':False,'read_only_certified':False,'authorizing':False})
    return rows


def review_ajax_effects(graph, hooks, max_files=500, observed_targets=()):
    """Bounded source-file reachability review; never a callback effect proof."""
    if not isinstance(max_files,int) or isinstance(max_files,bool) or not 1<=max_files<=5000:
        raise ValueError('INVALID_EFFECT_REVIEW_LIMIT')
    if not isinstance(hooks,(list,tuple)) or not hooks or len(hooks)>100 or any(not isinstance(h,str) or not h.startswith('wp_ajax_') for h in hooks):
        raise ValueError('INVALID_AJAX_HOOK_SCOPE')
    edges=defaultdict(list); subscribers=defaultdict(set)
    for e in graph['edges']:
        if e.get('evidence',{}).get('source_role')=='TEST_CANDIDATE': continue
        edges[e['source']].append(e)
        if e['relation']=='SUBSCRIBES' and e['source'].startswith('source_file:'):
            subscribers[e['target']].add(e['source'])
    results=[]
    for hook in sorted(set(hooks)):
        roots=sorted({'source_file:'+r['path'] for r in graph.get('ajax_operation_candidates',[]) if r['hook']==hook})
        visited=set(); queue=deque(roots); effects=[]; unresolved_hooks=set(); truncated=False
        while queue:
            source=queue.popleft()
            if source in visited:continue
            if len(visited)>=max_files:
                truncated=True;break
            visited.add(source)
            for e in edges[source]:
                target=e['target'];relation=e['relation'];ev=e.get('evidence',{})
                if relation in ('CALLS_CANDIDATE','LOADS_CANDIDATE') and target.startswith('source_file:'):
                    if target not in visited:queue.append(target)
                elif relation=='EMITS' and target.startswith(('hook:','filter:')):
                    targets=subscribers[target]
                    # Other registrations may exist outside this graph.
                    unresolved_hooks.add(target)
                    for f in sorted(targets-visited):queue.append(f)
                elif relation in ('WRITES','UNREGISTERS','UNSUBSCRIBES') or (relation=='REGISTERS' and target.startswith(('cron_hook:','action_scheduler_hook:'))):
                    if len(effects)>=5000:
                        truncated=True;continue
                    effects.append({'source':source,'target':target,'relation':relation,'line':ev.get('line'),'operation':ev.get('operation')})
        results.append({'hook':hook,'root_files':roots,'observed_files':sorted(visited),
            'effects':effects,'unresolved_emissions':sorted(unresolved_hooks),'truncated':truncated,
            'state':'EFFECT_CANDIDATES_FOUND' if effects else ('NO_EFFECT_CANDIDATE_OBSERVED' if roots else 'REGISTRATION_NOT_OBSERVED'),
            'granularity':'SOURCE_FILE_CANDIDATE','coverage_complete':False,'read_only_certified':False,'authorizing':False})
    return {'contract':'mad4b.architecture.ajax-effect-review.v1','source_commit':graph['source_commit'],
        'operations':results,'callable_review':review_callable_effects(graph,hooks,max_files,observed_targets),'coverage_complete':False,'read_only_certified':False,'authorizing':False}
