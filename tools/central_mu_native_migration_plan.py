#!/usr/bin/env python3
"""Generate a deterministic, read-only risk-sliced MU migration plan."""
import argparse
import json
import re
from collections import Counter
from pathlib import Path
from audit_central_mu_inventory import bootstrap_filter_evidence

def plan(root: Path):
    rows=[]
    for f in sorted((root/'mu-plugins').glob('*.php')):
        if not f.is_file() or f.is_symlink(): continue
        s=f.read_text(errors='replace')
        signals=[]
        bootstrap = bootstrap_filter_evidence(s)
        if bootstrap['plugin_list_filters']: signals.append('plugin_bootstrap_filter')
        if f.name=='003-mad4b-lifecycle-access.php':signals.append('protected_early_lifecycle')
        if re.search(r'\b(?:wp_get_environment_type|WP_ENVIRONMENT_TYPE)\b|\bstaging\b|\bproduction\b',s,re.I):signals.append('environment_conditional')
        if 'tours.dev.mad4b.com' in s:signals.append('host_pinned')
        if re.search(r'\b(?:register_rest_route|permission_callback|current_user_can|wp_verify_nonce)\b',s):signals.append('security_or_rest')
        if re.search(r'\b(?:\$wpdb|update_option|delete_option|wp_insert_post|wp_delete_post)\b',s):signals.append('data_mutation')
        if re.search(r'\b(?:add_action|add_filter)\s*\(',s):signals.append('runtime_hooks')
        if f.name.startswith(('00','01')):signals.append('early_boot')
        if re.search(r'\b(?:require|include)(?:_once)?\b',s):signals.append('file_dependencies')
        risk='protected' if 'protected_early_lifecycle' in signals else ('critical' if set(signals)&{'security_or_rest','data_mutation','early_boot','host_pinned','plugin_bootstrap_filter'} else 'standard')
        rows.append({'file':f.name,'risk':risk,'signals':signals,'bootstrap_filter_evidence':bootstrap,'native_owner_confirmed':False,'retirement_authorized':False})
    return {'schema':'mad4b-central-mu-native-migration-plan.v1','total':len(rows),'risk_counts':dict(Counter(x['risk'] for x in rows)),
            'bootstrap_filter_candidates':[r['file'] for r in rows if 'plugin_bootstrap_filter' in r['signals']],
            'files':rows}

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--wp-content',type=Path,required=True);p.add_argument('--output',type=Path,required=True);p.add_argument('--expected-count',type=int,default=396);a=p.parse_args();d=plan(a.wp_content)
    if d['total']!=a.expected_count:raise SystemExit('MU_SCOPE_CHANGED')
    a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(d,indent=2)+'\n');print(json.dumps({k:v for k,v in d.items() if k!='files'}))
