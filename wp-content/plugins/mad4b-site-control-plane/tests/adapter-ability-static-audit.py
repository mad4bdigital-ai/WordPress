#!/usr/bin/env python3
"""Non-authorizing inventory audit of literal add_ability calls across adapter sources.
Dynamic registrations are explicitly reported as unverified, not assumed complete.
"""
import json
import re
from pathlib import Path
root = Path(__file__).resolve().parents[1] / 'includes' / 'adapters'
rows=[]
for path in sorted(root.glob('*.php')):
    src=path.read_text(errors='replace')
    declared=set(re.findall(r"(?:['\"])([a-z][a-z0-9_-]*/[a-z0-9_-]+)(?:['\"])", src))
    literal=set(re.findall(r"\$this->add_ability\(\s*['\"]([a-z][a-z0-9_-]*/[a-z0-9_-]+)['\"]", src))
    if not literal: continue
    # Only report: ability_names may be generated via helper classes or runtime filters.
    inventory=src.split('public function ability_names()',1)
    if len(inventory)<2:
        rows.append({'file':path.name,'literal_registered':len(literal),'status':'NO_LOCAL_INVENTORY_METHOD'})
        continue
    block=inventory[1].split('public function ',1)[0]
    missing=sorted(n for n in literal if n not in block)
    rows.append({'file':path.name,'literal_registered':len(literal),'not_visible_in_local_inventory':missing,'status':'REVIEW_DYNAMIC_OR_MISSING' if missing else 'LITERAL_PARITY_CANDIDATE'})
print(json.dumps({'contract':'mad4b.adapter-ability-source-audit.v1','scope':'static advisory; not runtime registration proof','adapters':len(rows),'review_candidates':sum(x['status']!='LITERAL_PARITY_CANDIDATE' for x in rows),'results':rows},indent=2))
