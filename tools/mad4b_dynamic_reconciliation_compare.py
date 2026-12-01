#!/usr/bin/env python3
"""Read-only, conservative cross-site semantic identity candidates; never match by numeric ID."""
import argparse,collections,json

def load(path):
    posts=collections.defaultdict(list);terms=collections.defaultdict(list);meta=collections.defaultdict(list);completed=0
    with open(path,encoding='utf-8') as f:
        for line in f:
            r=json.loads(line);d=r['data'];k=r['kind']
            if k=='post':posts[(d['post_type'],d['slug'])].append(d)
            elif k=='term':terms[(d['taxonomy'],d['slug'])].append(d)
            elif k=='meta':meta[(d['owner_type'],str(d['owner_id']),d['key'])].append((d['value_count'],d['value_hash']))
            elif k=='complete':completed+=1
    if completed!=1:raise ValueError('incomplete inventory')
    return posts,terms,meta

def compare(src,dst):
    sp,st,sm=src;dp,dt,dm=dst;counts=collections.Counter();examples=collections.defaultdict(list)
    source_meta_keys=collections.defaultdict(set);target_meta_keys=collections.defaultdict(set)
    for (owner,oid,key) in sm:source_meta_keys[(owner,oid)].add(key)
    for (owner,oid,key) in dm:target_meta_keys[(owner,oid)].add(key)
    for entity,left,right in [('post',sp,dp),('term',st,dt)]:
        for key,items in left.items():
            if not key[1]:counts[entity+'_empty_slug']+=len(items);continue
            matches=right.get(key,[])
            if len(items)!=1 or len(matches)>1:
                state='ambiguous'
            elif not matches:state='source_only'
            else:
                state='candidate_same_slug'
                # Slug alone cannot establish identity, particularly with translations and parent hierarchy.
                if str(items[0].get('parent',0))!='0' or str(matches[0].get('parent',0))!='0':state='needs_parent_identity'
                else:
                    owner='post_id' if entity=='post' else 'term_id'
                    source_keys=source_meta_keys[(entity,str(items[0][owner]))]
                    target_keys=target_meta_keys[(entity,str(matches[0][owner]))]
                    counts[entity+'_meta_key_source_only']+=len(source_keys-target_keys)
                    counts[entity+'_meta_key_target_only']+=len(target_keys-source_keys)
                    counts[entity+'_meta_value_different']+=sum(sm[(entity,str(items[0][owner]),k)]!=dm[(entity,str(matches[0][owner]),k)] for k in source_keys&target_keys)
            counts[entity+'_'+state]+=len(items)
            if len(examples[entity+'_'+state])<4:examples[entity+'_'+state].append({'type':key[0],'slug':key[1]})
    return {'contract':'mad4b.cross-site-identity-candidates.v1','mutation_performed':False,'identity_confirmed':False,'counts':dict(counts),'examples':dict(examples),'caution':'Slug-only matches are candidates, never safe write targets; parent paths, WPML language and translation groups must be checked.'}
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('source_inventory');p.add_argument('target_inventory');a=p.parse_args()
    print(json.dumps(compare(load(a.source_inventory),load(a.target_inventory)),indent=2,ensure_ascii=False))
