#!/usr/bin/env python3
"""Conservative deterministic admission for native MU batch migration; read-only."""
import argparse
import hashlib
import json
import re
from pathlib import Path

BLOCKED = ('__DIR__','__FILE__','WPMU_PLUGIN_DIR','register_rest_route','current_user_can','$wpdb','update_option','delete_option','wp_insert_post','wp_delete_post','tours.dev.mad4b.com','wp_get_environment_type','wp_remote_','wp_schedule_','wp_enqueue_script','wp_enqueue_style','setcookie(','header(','exit(','die(','require','include')
PROTECTED = '003-mad4b-lifecycle-access.php'

def admission(root, maximum=20):
    mu=root/'mu-plugins'
    eligible=[]; rejected=[]
    for f in sorted(mu.glob('*.php')):
        if not f.is_file() or f.is_symlink():continue
        s=f.read_text(errors='replace'); reasons=[]
        if f.name==PROTECTED:reasons.append('protected')
        if f.name.startswith(('00','01')):reasons.append('early_boot')
        if len(s)>2600:reasons.append('complexity')
        if not re.search(r'\badd_(?:action|filter)\s*\(',s):reasons.append('no_hooks')
        for token in BLOCKED:
            if token in s:reasons.append('blocked:'+token)
        if reasons:rejected.append({'file':f.name,'reasons':reasons})
        else:eligible.append({'file':f.name,'sha256':hashlib.sha256(f.read_bytes()).hexdigest(),'bytes':len(s)})
    return {'schema':'mad4b-central-mu-batch-admission.v1','total':len(eligible)+len(rejected),'eligible_count':len(eligible),'admitted':eligible[:maximum],'deferred_eligible':len(eligible[maximum:]),'rejected_count':len(rejected),'rejected':rejected,'execution_permitted':False}

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--wp-content',type=Path,required=True);p.add_argument('--output',type=Path,required=True);p.add_argument('--max-batch',type=int,default=20);p.add_argument('--expected-count',type=int,default=391);a=p.parse_args()
    if not 1<=a.max_batch<=30:raise SystemExit('INVALID_BATCH_SIZE')
    d=admission(a.wp_content,a.max_batch)
    if d['total']!=a.expected_count:raise SystemExit('SCOPE_DRIFT')
    a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(d,indent=2)+'\n')
    print(json.dumps({k:v for k,v in d.items() if k not in ('rejected','admitted')}));print('ADMITTED',','.join(x['file'] for x in d['admitted']))
