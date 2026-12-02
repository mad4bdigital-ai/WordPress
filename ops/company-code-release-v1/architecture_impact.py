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
    return {'contract':'mad4b.architecture.impact.v1','source_commit':graph['source_commit'],'cycles':sorted(g for g in groups if len(g)>1 or g[0] in forward[g[0]]),'impacted':sorted(impacted),'dependency_count':sum(map(len,forward.values())),'coverage_complete':False,'transfer_authorized':False}
