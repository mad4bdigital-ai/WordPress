"""Group historical evidence by typed reference; compare definitions, not votes.
Read-only advisory output. Source identity and provenance must be established separately.
"""
import argparse
import hashlib
import json
import re

def canonical(row):
    keys=('table','id','status','slug','labels_sha256','args_sha256','fields_sha256','post_type')
    return tuple(row.get(k) for k in keys)

def review(observations, references):
    origins=set()
    for source in observations:
        origin=source['origin']
        if origin in origins:
            raise ValueError('duplicate source scope')
        origins.add(origin)
        if source['report'].get('contract')!='mad4b.historical-reference-observation.v1' or source['report'].get('authorizing') is not False:
            raise ValueError('invalid historical report')
    rows=[]
    for ref in references:
        family=ref['family']; value=str(ref['reference'])
        if family not in ('query','relation','post_type','taxonomy','listing'):
            raise ValueError('unsupported family')
        variants={}; other=[]; absent=[]
        for source in observations:
            matches=[]
            for r in source['report']['observations']:
                if family=='taxonomy':
                    if r['table']=='jet_taxonomies' and r.get('slug')==value:matches.append(r)
                elif family=='post_type':
                    if r['table']=='jet_post_types' and r.get('slug')==value:matches.append(r)
                elif family=='listing':
                    if r['table']=='posts' and r.get('id')==value:matches.append(r)
                elif r['table']=='jet_post_types' and r.get('id')==value:
                    matches.append(r)
            if not matches:
                absent.append(source['origin']);continue
            for r in matches:
                typed=(r['status']==family if family in ('query','relation') else
                       r['status']=='publish' if family=='post_type' else
                       r.get('post_type')=='jet-engine' if family=='listing' else True)
                if not typed:
                    other.append({'origin':source['origin'],'status':r['status'],'post_type':r.get('post_type')})
                    continue
                key=canonical(r)
                variants.setdefault(key,[]).append(source['origin'])
        state=('historical_definition_conflict' if len(variants)>1 else
               'historical_type_conflict' if variants and other else
               'historical_definition_candidate' if variants else
               'historical_wrong_type_only' if other else 'historical_evidence_absent')
        rows.append(dict(family=family,reference=value,state=state,
                         variants=[dict(fingerprint=hashlib.sha256(json.dumps(k,ensure_ascii=True).encode()).hexdigest(),origins=v) for k,v in variants.items()],
                         other_type_observations=other,absent_origins=absent,
                         identity_verified=False,write_qualified=False))
    return dict(contract='mad4b.historical-reference-consensus.v1',references=rows,authorizing=False)

if __name__=='__main__':
    p=argparse.ArgumentParser()
    p.add_argument('input',help='JSON containing scoped observations and references')
    a=p.parse_args()
    with open(a.input) as f:data=json.load(f)
    print(json.dumps(review(data['observations'],data['references']),ensure_ascii=True))
