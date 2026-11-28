#!/usr/bin/env python3
"""Ensure candidate CI is data-driven and no workflow step can promote deployment."""
import json
from pathlib import Path
root=Path(__file__).resolve().parents[4]
workflow=(root/'.github/workflows/mad4b-cross-plugin-candidate.yml').read_text()
selector=(root/'tools/mad4b-cross-plugin-candidates.py').read_text()
registry=json.loads((root/'wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json').read_text())
assert 'etg-dynamic-filter-seo-bridge' not in workflow
assert 'fromJSON(needs.discover-candidates.outputs.matrix)' in workflow
assert 'needs: discover-candidates' in workflow
assert workflow.count('uses: actions/checkout@v4')==2
assert workflow.count('ref: ${{ github.event.pull_request.head.sha || github.sha }}')==2
assert 'github.event.pull_request.number || github.ref' in workflow
assert 'cancel-in-progress: true' in workflow
assert 'git -C candidate -c protocol.version=2 fetch --no-tags --depth=1 origin' in workflow
assert 'git -C candidate rev-parse HEAD' in workflow
assert 'production' not in workflow.lower()
assert 'candidate_source_commit_sha' in selector
assert "- 'tools/dfsb-neutral/build_candidate.py'" in workflow
assert 'build_contract' in selector
assert registry['default_execution']=='deny_until_exact_artifact_certified'
assert all(r['package_certification']=='pending' and not r['artifact_sha256']
           for r in registry['sources'] if r['review_state']=='source_reviewed_artifact_pending')
print('CROSS_PLUGIN_GENERIC_WORKFLOW: PASS')

# Retirement is a reviewed registry state, not a hard-coded selector exception.
import subprocess,sys
manifest=root/'wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json'
cmd=[sys.executable,str(root/'tools/mad4b-cross-plugin-candidates.py'),'--manifest',str(manifest)]
legacy=next(r for r in registry['sources'] if r['id']=='etg-dynamic-filter-seo-bridge')
assert legacy['review_state']=='legacy_retirement_pending' and legacy['replacement_source_id']=='dynamic-filter-seo-bridge'
assert legacy['package_certification']=='pending' and not legacy['artifact_sha256']
rows=json.loads(subprocess.check_output(cmd,text=True))['include']
assert 'etg-dynamic-filter-seo-bridge' not in {r['source_id'] for r in rows}
assert 'dynamic-filter-seo-bridge' in {r['source_id'] for r in rows}
assert subprocess.run(cmd+['--source-id',legacy['id']],capture_output=True).returncode!=0
print('DFSB_LEGACY_CANDIDATE_RETIREMENT: PASS')

# Preserve historical verification, but never independently build/upload a retired source.
legacy_workflow=(root/'.github/workflows/etg-dfsb-ci.yml').read_text()
assert 'python3 tools/mad4b-cross-plugin-candidates.py --manifest ' in legacy_workflow
assert legacy_workflow.count("steps.legacy-candidate.outputs.eligible == 'true'")==2
assert legacy_workflow.index('Resolve legacy candidate eligibility')<legacy_workflow.index('Build deterministic installable package')
for check in ('php-contract:', 'browser-contract:', 'Verify exact bundled compatibility surfaces', 'Verify Alpha13 AJAX runtime-state governance'):
    assert check in legacy_workflow
print('DFSB_LEGACY_CI_CANDIDATE_RETIREMENT: PASS')
