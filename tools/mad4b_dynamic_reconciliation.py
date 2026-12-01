#!/usr/bin/env python3
"""Schema-free inventory reconciliation. JSONL produced by WP-CLI exporter; read-only.
Compare by stable IDs only within the same site's snapshots; cross-site IDs require an explicit mapping.
"""
import argparse, collections, json

def analyze(records):
    kinds=collections.Counter(); post_types=set(); taxonomies=set(); meta_keys=collections.defaultdict(set)
    posts={}; terms={}; relations=[]; errors=[]; complete=0
    for record in records:
        kind=record['kind']; d=record['data']; kinds[kind]+=1
        if kind=='complete':complete+=1
        elif kind=='post_type':post_types.add(d['name'])
        elif kind=='taxonomy':taxonomies.add(d['name'])
        elif kind=='post':posts[str(d['post_id'])]=d;post_types.add(d['post_type'])
        elif kind=='term':terms[(d['taxonomy'],str(d['term_id']))]=d;taxonomies.add(d['taxonomy'])
        elif kind=='meta':meta_keys[d['owner_type']].add(d['key'])
        elif kind=='relation':relations.append(d)
        elif kind=='error':errors.append(d)
    findings=[]
    for (tax,tid),t in terms.items():
        parent=str(t.get('parent',0))
        if parent not in ('0','') and (tax,parent) not in terms:
            findings.append({'kind':'missing_term_parent','taxonomy':tax,'term_id':tid,'parent':parent})
    for pid,p in posts.items():
        parent=str(p.get('parent',0))
        if parent not in ('0','') and parent not in posts:
            findings.append({'kind':'missing_post_parent','post_type':p['post_type'],'post_id':pid,'parent':parent})
    for rel in relations:
        if str(rel['post_id']) not in posts or (rel['taxonomy'],str(rel['term_id'])) not in terms:
            findings.append({'kind':'unresolved_relation','relation':rel})
    return {'contract':'mad4b.dynamic-reconciliation.v1','mutation_performed':False,'inventory_complete':complete==1 and not errors,
            'completion_markers':complete,
            'inventory_counts':dict(kinds),'discovered_post_types':sorted(post_types),
            'discovered_taxonomies':sorted(taxonomies),'discovered_meta_keys':{k:sorted(v) for k,v in meta_keys.items()},
            'findings':findings if complete==1 and not errors else [],
            'provisional_findings':findings if complete!=1 or errors else [],'source_errors':errors,
            'limitations':['IDs are site-local; cross-site matching requires identity mapping',
                           'value_hash is a comparison fingerprint, not a semantic validation',
                           'missing inventory parents are candidates until verified against raw WordPress tables',
                           'plugin-specific metadata relationships require schema discovery']}

def read_jsonl(path):
    with open(path,encoding='utf-8') as f:
        for n,line in enumerate(f,1):
            if line.strip():
                try:yield json.loads(line)
                except json.JSONDecodeError as e:raise ValueError('invalid JSONL line %d: %s'%(n,e))
if __name__=='__main__':
    ap=argparse.ArgumentParser();ap.add_argument('inventory_jsonl');a=ap.parse_args()
    print(json.dumps(analyze(read_jsonl(a.inventory_jsonl)),ensure_ascii=False,indent=2))
