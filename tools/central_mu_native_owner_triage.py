#!/usr/bin/env python3
"""Classify deployed duplicate symbol candidates by source divergence and loader precedence."""
import argparse
import difflib
import json
from pathlib import Path


def triage(candidate_report, mu_dir, plugins_dir):
    rows=[]
    for item in candidate_report['rows']:
        if not item['native_declaration_candidates']:
            continue
        native_files=sorted({match['file'] for matches in item['native_declaration_candidates'].values() for match in matches})
        source=(mu_dir/item['file']).read_text(errors='replace').splitlines()
        candidates=[]
        for relative in native_files:
            target=plugins_dir/relative
            lines=target.read_text(errors='replace').splitlines()
            changes=list(difflib.unified_diff(source,lines,n=0))
            candidates.append({'path':relative,'diff_lines':len(changes),
                               'identical':source==lines,
                               'loader_guard_required':True})
        rows.append({'mu_file':item['file'],'native_candidates':candidates,
                     'action':'retain_mu_until_runtime_owner_and_behavior_parity',
                     'retirement_authorized':False})
    return {'schema':'central-mu-native-owner-triage.v1','candidates':len(rows),
            'retirement_authorized':0,'rows':rows}


def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('--candidates',type=Path,required=True)
    parser.add_argument('--mu',type=Path,required=True)
    parser.add_argument('--plugins',type=Path,required=True)
    parser.add_argument('--output',type=Path,required=True)
    args=parser.parse_args()
    report=triage(json.loads(args.candidates.read_text()),args.mu,args.plugins)
    args.output.write_text(json.dumps(report,indent=2)+'\n')
    print(json.dumps({'candidates':report['candidates'],'retirement_authorized':0,
                      'diff_lines':{r['mu_file']:sum(c['diff_lines'] for c in r['native_candidates']) for r in report['rows']}}))

if __name__=='__main__':main()
