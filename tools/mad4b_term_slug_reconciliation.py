#!/usr/bin/env python3
"""Discover spelling drift in taxonomy slugs from WP-CLI JSON. Read-only plan; fail closed.
No hardcoded taxonomy IDs, site roots, term IDs, or language identifiers.
"""
import argparse,json,re,sys
from collections import defaultdict
# Explicit linguistic corrections are suggestions, never automatically applied.
SPELLING={'containent':'continent','contintent':'continent','continet':'continent','governerate':'governorate','governrate':'governorate','goverment':'government','contry':'country','countrey':'country'}
def scan(rows):
    index=defaultdict(list)
    for t in rows:
        index[(str(t.get('taxonomy','')),str(t.get('parent',0)),str(t.get('slug','')).lower())].append(t)
    output=[]
    for t in rows:
        slug=str(t.get('slug',''));parts=slug.split('-');new='-'.join(SPELLING.get(x,x) for x in parts)
        if new==slug:continue
        tax=str(t.get('taxonomy',''));parent=str(t.get('parent',0));matches=index[(tax,parent,new.lower())]
        output.append({'taxonomy':tax,'term_id':t.get('term_id'),'parent':parent,'old_slug':slug,'suggested_slug':new,'name':t.get('name'),'collision_ids':[x.get('term_id') for x in matches], 'status':'BLOCKED_COLLISION' if matches else 'REVIEW_REQUIRED','requires':'WPML translation mapping, descendant URLs, internal references, 301 redirects, sitemap and cache validation'})
    return output
if __name__=='__main__':
    ap=argparse.ArgumentParser();ap.add_argument('inventory',help='JSON array from wp term list or multi-taxonomy inventory');a=ap.parse_args();rows=json.load(open(a.inventory));print(json.dumps({'contract':'mad4b.term-slug-reconciliation-plan.v1','mutation_performed':False,'total_terms':len(rows),'proposals':scan(rows)},indent=2,ensure_ascii=False))
