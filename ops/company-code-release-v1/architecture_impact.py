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
