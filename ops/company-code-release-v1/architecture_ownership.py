"""Resolve ownership dimensions without equating writes with implementation."""
from collections import defaultdict

RELATIONS={'REGISTERS':'registration','WRITES':'data_write','READS':'data_read','SUBSCRIBES':'subscription','EMITS':'emission','CONSUMES':'consumption','IMPLEMENTS':'implementation','CALLS':'call'}
DIMENSIONS={'code','data','shared_contract','compatibility_bridge'}

def resolve(graph, contracts):
    if contracts['source_commit'] != graph['source_commit']:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    placements=defaultdict(set); claims=defaultdict(set); observed=defaultdict(lambda:defaultdict(set))
    for e in graph['edges']:
        if e['relation']=='CONTAINS': placements[e['target']].add(e['source'])
        elif e['relation'] in RELATIONS and e.get('evidence',{}).get('source_role')!='TEST_CANDIDATE' and not e['target'].startswith('rest_route:'): observed[e['target']][RELATIONS[e['relation']]].add(e['source'])
    for claim in contracts['claims']:
        dimension=claim.get('dimension','data' if claim['resource'].startswith('option:') else 'code')
        if dimension not in DIMENSIONS: raise ValueError('INVALID_OWNERSHIP_DIMENSION')
        claims[(claim['resource'],dimension)].add(claim['owner_placement'])
    findings=[]
    for resource in sorted(set(r for r,d in claims)|set(observed)):
        roles=observed[resource]
        dimensions={d for r,d in claims if r==resource}
        if roles['registration'] or roles['implementation']: dimensions.add('code')
        if roles['data_write']: dimensions.add('data')
        if not dimensions: continue
        for dimension in sorted(dimensions):
            owners=claims[(resource,dimension)]
            files=(roles['registration']|roles['implementation']) if dimension=='code' else roles['data_write'] if dimension=='data' else set()
            actual=set().union(*(placements[f] for f in files)) if files else set()
            if not owners: state='UNRESOLVED_OWNERSHIP'
            elif len(owners)>1: state='DUPLICATE_OWNER'
            elif not files: state='IMPLEMENTATION_UNOBSERVED'
            elif any(len(placements[f])!=1 for f in files): state='UNRESOLVED_OWNERSHIP'
            elif actual-owners: state='DATA_WRITER_REVIEW_REQUIRED' if dimension=='data' else 'MISPLACED_COMPONENT_CANDIDATE'
            else: state='DECLARED_PLACEMENT_MATCH'
            findings.append({'resource':resource,'dimension':dimension,'classification':state,'declared_owners':sorted(owners),'observed_placements':sorted(actual),'source_files':sorted(files),'evidence_by_role':{r:sorted(fs) for r,fs in sorted(roles.items()) if fs},'consumer_placements':sorted({p for r in ('data_read','subscription','consumption','call') for f in roles[r] for p in placements[f]}),'requires_semantic_review':True})
    return {'contract':'mad4b.architecture.ownership-review.v2','source_commit':graph['source_commit'],'findings':findings,'ownership_certified':False,'transfer_authorized':False}
