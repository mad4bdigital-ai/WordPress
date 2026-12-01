#!/usr/bin/env python3
"""Explain missing semantic identity without guessing parent IDs or forcing WPML language."""
import argparse,collections,json
from mad4b_dynamic_identity_paths import index,signatures

def diagnose(inventory):
    posts,terms=index(inventory);out={}
    for kind,nodes in [('post',posts),('term',terms)]:
        sig=signatures(nodes,kind);reasons=collections.Counter();by_type=collections.defaultdict(collections.Counter)
        for key,item in nodes.items():
            if sig[key] is not None:continue
            parent=str(item.get('parent') or 0)
            if not item.get('language'):reason='missing_wpml_language'
            elif not item.get('slug'):reason='empty_slug'
            elif parent=='0':reason='unresolved_root'
            else:
                parent_key=parent if kind=='post' else (item['taxonomy'],parent)
                parent_item=nodes.get(parent_key)
                if parent_item is None:reason='parent_absent_from_inventory'
                elif parent_item.get('language')!=item['language']:reason='parent_language_mismatch'
                elif (parent_item['post_type'] if kind=='post' else parent_item['taxonomy'])!=(item['post_type'] if kind=='post' else item['taxonomy']):reason='parent_type_mismatch'
                elif sig[parent_key] is None:reason='parent_identity_unresolved'
                else:reason='cycle_or_other'
            reasons[reason]+=1;by_type[item['post_type'] if kind=='post' else item['taxonomy']][reason]+=1
        out[kind]={'reasons':dict(reasons),'top_types':{k:dict(v) for k,v in sorted(by_type.items(),key=lambda kv:-sum(kv[1].values()))[:15]}}
    return {'contract':'mad4b.identity-gap-diagnostics.v1','mutation_performed':False,'results':out}
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('inventory');a=p.parse_args();print(json.dumps(diagnose(a.inventory),indent=2))
