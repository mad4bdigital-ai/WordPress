"""Resolve declared capability ownership separately from observed placement."""
from collections import defaultdict


def resolve(graph, contracts):
    if contracts['source_commit'] != graph['source_commit']:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    placements=defaultdict(set); claims=defaultdict(set); observed=defaultdict(set)
    for e in graph['edges']:
        if e['relation']=='CONTAINS': placements[e['target']].add(e['source'])
        elif e['relation'] in ('REGISTERS','WRITES'):
            observed[e['target']].add(e['source'])
    for claim in contracts['claims']:
        claims[claim['resource']].add(claim['owner_placement'])
    findings=[]
    for resource in sorted(set(claims)|set(observed)):
        owners=claims[resource]; files=observed[resource]
        actual=set().union(*(placements[f] for f in files)) if files else set()
        if not owners: state='UNRESOLVED_OWNERSHIP'
        elif len(owners)>1: state='DUPLICATE_OWNER'
        elif not files: state='IMPLEMENTATION_UNOBSERVED'
        elif any(len(placements[f])!=1 for f in files): state='UNRESOLVED_OWNERSHIP'
        elif actual-owners: state='MISPLACED_COMPONENT_CANDIDATE'
        else: state='DECLARED_PLACEMENT_MATCH'
        findings.append({'resource':resource,'classification':state,'declared_owners':sorted(owners),'observed_placements':sorted(actual),'source_files':sorted(files),'requires_semantic_review':True})
    return {'contract':'mad4b.architecture.ownership-review.v1','source_commit':graph['source_commit'],'findings':findings,'ownership_certified':False,'transfer_authorized':False}
