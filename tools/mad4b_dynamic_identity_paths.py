#!/usr/bin/env python3
"""Build conservative path+language identity candidates from completed inventory snapshots."""
import argparse,collections,json

def index(path):
    posts={};terms={};complete=0;errors=0
    with open(path,encoding='utf-8') as stream:
        for line in stream:
            row=json.loads(line);kind=row['kind'];d=row['data']
            if kind=='post':posts[str(d['post_id'])]=d
            elif kind=='term':terms[(d['taxonomy'],str(d['term_id']))]=d
            elif kind=='complete':complete+=1
            elif kind=='error':errors+=1
    if complete!=1 or errors:raise ValueError('incomplete or errored inventory')
    return posts,terms

def signatures(nodes,entity):
    cache={};visiting=set()
    def resolve(key):
        if key in cache:return cache[key]
        if key in visiting:return None
        item=nodes.get(key)
        if item is None:return None
        visiting.add(key)
        parent=str(item.get('parent') or 0)
        if entity=='post':
            scope=item['post_type'];parent_key=parent
        else:
            scope=item['taxonomy'];parent_key=(scope,parent)
        language=item.get('language')
        if not language:result=None
        elif not item.get('slug'):result=None
        elif parent=='0':result=(scope,language,((scope,item['slug']),))
        else:
            base=resolve(parent_key)
            # WordPress attachments may legitimately point to a parent of another post type.
            # Every path segment includes its type, preventing cross-type slug collisions.
            result=(scope,language,base[2]+((scope,item['slug']),)) if base and base[1]==language else None
        visiting.remove(key);cache[key]=result;return result
    for key in nodes:resolve(key)
    return cache

def compare(source,target):
    sp,st=source;dp,dt=target;counts=collections.Counter();examples=collections.defaultdict(list)
    for kind,src,dst in [('post',sp,dp),('term',st,dt)]:
        a=signatures(src,kind);b=signatures(dst,kind)
        reverse=collections.defaultdict(list)
        for key,signature in b.items():
            if signature is not None:reverse[signature].append(key)
        src_duplicates=collections.Counter(s for s in a.values() if s is not None)
        for key,signature in a.items():
            if signature is None:state='unresolved_path_or_language'
            elif src_duplicates[signature]>1 or len(reverse[signature])>1:state='ambiguous'
            elif not reverse[signature]:state='no_exact_path_match'
            else:state='candidate_exact_path_language'
            counts[kind+'_'+state]+=1
            if len(examples[kind+'_'+state])<3:examples[kind+'_'+state].append({'source_id':key,'signature':signature,'target_id':reverse[signature][0] if signature and state=='candidate_exact_path_language' else None})
    return {'contract':'mad4b.cross-site-path-language-candidates.v1','mutation_performed':False,'identity_confirmed':False,'counts':dict(counts),'examples':dict(examples),'note':'Exact path+language is a candidate, not proof of equivalence or permission to write.'}
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('source');p.add_argument('destination');a=p.parse_args()
    print(json.dumps(compare(index(a.source),index(a.destination)),ensure_ascii=False,indent=2))
