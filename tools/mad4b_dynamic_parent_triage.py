#!/usr/bin/env python3
"""Classify verified missing parent references without mutating WordPress.
Classification is structural: no post-type allowlist or assumed repair.
"""
import argparse,collections,json

def triage(validation,inventory):
    post_meta=collections.defaultdict(set)
    for record in inventory:
        if record.get('kind')=='meta' and record['data'].get('owner_type')=='post':
            d=record['data'];post_meta[str(d['owner_id'])].add(d['key'])
    groups=collections.defaultdict(lambda:{'count':0,'examples':[],'parent_ids':set()})
    for row in validation['results']:
        f=row['finding']
        if f['kind']!='missing_post_parent' or row['status']!='NOT_FOUND_IN_DATABASE':continue
        pid=str(f['post_id']);keys=post_meta.get(pid,set())
        group=(f['post_type'], 'metadata_present' if keys else 'no_metadata')
        g=groups[group];g['count']+=1;g['parent_ids'].add(str(f['parent']))
        if len(g['examples'])<5:g['examples'].append({'post_id':pid,'parent':str(f['parent']),'meta_key_count':len(keys)})
    return {'contract':'mad4b.dynamic-parent-triage.v1','mutation_performed':False,
            'total_verified_missing':sum(g['count'] for g in groups.values()),
            'groups':[{'post_type':k[0],'metadata_state':k[1],'count':v['count'],
                       'distinct_missing_parent_ids':len(v['parent_ids']),'examples':v['examples'],
                       'action':'INVESTIGATE_ORIGINAL_RELATIONSHIP_NO_AUTOMATIC_REPARENT'} for k,v in sorted(groups.items())]}

def records(path):
    with open(path,encoding='utf-8') as f:
        for line in f:
            if line.strip():yield json.loads(line)
if __name__=='__main__':
    ap=argparse.ArgumentParser();ap.add_argument('validation');ap.add_argument('inventory');a=ap.parse_args()
    with open(a.validation,encoding='utf-8') as f:validation=json.load(f)
    print(json.dumps(triage(validation,records(a.inventory)),indent=2,ensure_ascii=False))
