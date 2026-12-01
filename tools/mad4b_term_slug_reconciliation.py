#!/usr/bin/env python3
"""Read-only, taxonomy-agnostic slug drift and descendant-impact reconciliation plan.
Inputs are WordPress term inventories; never guesses term IDs or mutates sites.
"""
import argparse
import json
from collections import defaultdict

SPELLING = {'containent':'continent','contintent':'continent','continet':'continent',
            'governerate':'governorate','governrate':'governorate',
            'goverment':'government','contry':'country','countrey':'country'}

def scan(rows):
    by_id = {(str(t.get('taxonomy','')), str(t['term_id'])): t for t in rows}
    by_slug = defaultdict(list)
    children = defaultdict(list)
    for t in rows:
        tax = str(t.get('taxonomy',''))
        by_slug[(tax, str(t.get('slug','')).lower())].append(t)
        children[(tax, str(t.get('parent',0)))].append(t)

    def descendants(tax, term_id):
        seen = {str(term_id)}
        stack = [str(term_id)]
        result = []
        while stack:
            for child in children.get((tax, stack.pop()), []):
                cid = str(child['term_id'])
                if cid in seen:
                    continue
                seen.add(cid)
                result.append(child['term_id'])
                stack.append(cid)
        return result

    output = []
    for t in rows:
        slug = str(t.get('slug',''))
        new = '-'.join(SPELLING.get(x,x) for x in slug.split('-'))
        if new == slug:
            continue
        tax = str(t.get('taxonomy',''))
        collision = [x['term_id'] for x in by_slug[(tax,new.lower())] if str(x['term_id']) != str(t['term_id'])]
        parent = str(t.get('parent',0))
        parent_missing = parent not in ('0','') and (tax,parent) not in by_id
        affected = descendants(tax,t['term_id'])
        output.append({'taxonomy':tax,'term_id':t['term_id'],'parent':parent,
                       'old_slug':slug,'suggested_slug':new,'name':t.get('name'),
                       'collision_ids':collision,'parent_missing':parent_missing,
                       'descendant_count':len(affected),'descendant_ids':affected,
                       'status':'BLOCKED_COLLISION' if collision else 'BLOCKED_MISSING_PARENT' if parent_missing else 'REVIEW_REQUIRED',
                       'requires':['translation_group_verification','old_url_snapshot','descendant_url_snapshot',
                                   'internal_reference_scan','redirect_301_plan','sitemap_and_cache_validation']})
    return output

if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('inventory', help='JSON array from WP-CLI taxonomy inventory')
    args = ap.parse_args()
    with open(args.inventory, encoding='utf-8') as f:
        rows = json.load(f)
    if not isinstance(rows,list) or any(not isinstance(t,dict) or 'term_id' not in t or 'slug' not in t for t in rows):
        ap.error('expected an array of terms with term_id and slug')
    print(json.dumps({'contract':'mad4b.term-slug-reconciliation-plan.v2',
                      'mutation_performed':False,'total_terms':len(rows),'proposals':scan(rows)},
                     indent=2,ensure_ascii=False))
