"""Advisory native query comparison. Preserves runtime controls and consumer context."""
import hashlib
import json

def fingerprint(value):
    return hashlib.sha256(json.dumps(value,sort_keys=True,ensure_ascii=True,separators=(',',':')).encode()).hexdigest()

def differences(a,b,path=()):
    if type(a) is not type(b):
        return [list(path)]
    if isinstance(a,dict):
        return [p for k in sorted(a.keys()|b.keys()) for p in
                (differences(a[k],b[k],path+(k,)) if k in a and k in b else [list(path+(k,))])]
    if isinstance(a,list):
        if len(a)!=len(b):return [list(path)]
        return [p for i,(x,y) in enumerate(zip(a,b)) for p in differences(x,y,path+(i,))]
    return [] if a==b else [list(path)]

def review(old, candidates, consumers, *, missing_dependency_keys=()):
    if old.get('family')!='query' or not isinstance(old.get('args'),dict):
        raise ValueError('typed historic query required')
    args=old['args']; t=args.get('query_type')
    if not isinstance(t,str) or not isinstance(args.get(t),(dict,list)):
        raise ValueError('native query configuration required')
    if len({str(x['id']) for x in candidates})!=len(candidates):
        raise ValueError('duplicate candidate ID')
    scopes=sorted({str(x['post_type']) for x in consumers if x.get('post_type')})
    context_unknown=any(not x.get('post_type') for x in consumers) or not consumers
    result=[]
    for c in candidates:
        if c.get('family')!='query' or not isinstance(c.get('args'),dict):
            raise ValueError('typed current query required')
        b=c['args']; ct=b.get('query_type')
        if not isinstance(ct,str) or not isinstance(b.get(ct),(dict,list)):
            raise ValueError('native candidate configuration required')
        same_type=t==ct
        same_controls=same_type and args[t]==b.get(ct)
        same_dynamic=same_type and args.get('__dynamic_'+t)==b.get('__dynamic_'+ct)
        diff=differences(args,b)
        # Only preview title is known presentation metadata here. Cache, API, IDs,
        # unknown settings and macro expressions remain visible and unqualified.
        non_preview=[p for p in diff if p!=['preview_page_title']]
        blockers=[]
        if not same_type:blockers.append('output_type_migration_review')
        if not same_controls or not same_dynamic:blockers.append('query_behavior_difference')
        if non_preview:blockers.append('non_preview_configuration_difference')
        if missing_dependency_keys:blockers.append('historical_dependency_migration_required')
        if context_unknown or len(scopes)!=1:blockers.append('consumer_scope_unresolved')
        if c.get('expected_consumer_post_type') and (context_unknown or scopes!=[c['expected_consumer_post_type']]):
            blockers.append('consumer_context_mismatch')
        result.append(dict(id=str(c['id']),same_query_type=same_type,controls_equal=same_controls,
                           dynamic_equal=same_dynamic,difference_paths=diff,non_preview_difference_paths=non_preview,
                           blockers=blockers,configuration_sha256=fingerprint(b),
                           behavioral_equivalence_verified=False,write_qualified=False))
    return dict(contract='mad4b.query-migration-review.v1',historical_id=str(old['id']),
                historical_configuration_sha256=fingerprint(args),consumer_post_types=scopes,
                consumer_count=len(consumers),missing_dependency_keys=list(missing_dependency_keys),
                candidates=result,authorizing=False)
