#!/usr/bin/env python3
"""Advisory source audit, scoped per adapter class (not per PHP file).
Does not grant authorization or claim runtime registration completeness.
"""
import json
import re
import sys
from pathlib import Path
root = Path(__file__).resolve().parents[1] / 'includes' / 'adapters'
rows = []
class_start = re.compile(r'\b(?:(?:final|abstract)\s+)?class\s+(\w+)\s+extends\s+(\w+)\b')
literal_call = re.compile(r"\$this->add_ability\(\s*['\"]([a-z][a-z0-9_-]*/[a-z0-9_-]+)['\"]\s*,")
for path in sorted(root.glob('*.php')):
    src = path.read_text(errors='replace')
    matches = list(class_start.finditer(src))
    for i, match in enumerate(matches):
        if not match.group(1).endswith('_Adapter'): continue
        block = src[match.end():matches[i+1].start() if i+1 < len(matches) else len(src)]
        literal = set(literal_call.findall(block))
        if not literal: continue
        inventory_match = re.search(r'public\s+function\s+ability_names\s*\([^)]*\)\s*\{', block)
        if not inventory_match:
            rows.append({'file':path.name,'class':match.group(1),'parent':match.group(2),'literal_registered':len(literal),'status':'NO_LOCAL_INVENTORY_METHOD'})
            continue
        # Bound the inventory to the next method; dynamic helpers are advisory only.
        remainder = block[inventory_match.end():]
        inventory = re.split(r'\b(?:public|protected|private)\s+(?:static\s+)?function\s+', remainder, maxsplit=1)[0]
        missing = sorted(name for name in literal if not re.search(r"['\"]" + re.escape(name) + r"['\"]", inventory))
        rows.append({'file':path.name,'class':match.group(1),'parent':match.group(2),'literal_registered':len(literal),'not_visible_in_local_inventory':missing,'status':'REVIEW_DYNAMIC_OR_MISSING' if missing else 'LITERAL_PARITY_CANDIDATE'})
strict = '--strict' in sys.argv
print(json.dumps({'contract':'mad4b.adapter-ability-source-audit.v2','scope':'per-class static advisory, not runtime proof','adapters':len(rows),'review_candidates':sum(r['status']!='LITERAL_PARITY_CANDIDATE' for r in rows),'results':rows},indent=2))

if strict and any(row['status'] != 'LITERAL_PARITY_CANDIDATE' for row in rows):
    sys.exit('FAIL: literal ability declarations require inventory review')
