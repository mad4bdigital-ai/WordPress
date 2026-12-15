"""Read-only cross-run latency comparison for any origin/endpoint inventory.

GitHub history is drawn only from completed successful default-branch push
runs of the same workflow. No PR results train the baseline. Missing history
is explicit and is never evidence of an absolute performance pass.
"""
import argparse
import io
import json
import math
from pathlib import Path
import re
from statistics import median
import subprocess
import time
import zipfile

SHA = re.compile(r'^[a-f0-9]{40}$')
CONTRACT = 'mad4b.external-mcp-hotpath-diagnostic.v1'


def valid_duration(value):
    return type(value) in (int, float) and math.isfinite(value) and value >= 0


def usable(row):
    return (isinstance(row, dict) and row.get('curl_exit') == 0
            and row.get('hcdn_challenge') is False
            and isinstance(row.get('url'), str) and bool(row['url'])
            and type(row.get('http_status')) is int
            and valid_duration(row.get('total_seconds')))


def compare(current, history):
    """Compare like-for-like endpoint, origin, HTTP status and capture mode."""
    mode = current.get('capture_mode', 'raw_http')
    rows = current.get('targets', {})
    if not isinstance(rows, dict):
        raise ValueError('invalid current target inventory')
    result = {}
    unique = {}
    for old in history:
        if (not isinstance(old, dict) or old.get('contract') != CONTRACT
                or old.get('read_only') is not True
                or old.get('mutation_performed') is not False
                or old.get('authority_granted') is not False
                or old.get('acceptance_authorized') is not False
                or old.get('validation_failures') != []
                or old.get('origin') != current.get('origin')
                or old.get('capture_mode', 'raw_http') != mode
                or not SHA.fullmatch(str(old.get('source_sha', '')))
                or old['source_sha'] == current.get('source_sha')):
            continue
        if isinstance(old.get('targets'), dict):
            unique.setdefault(old['source_sha'], old)
    for name, row in rows.items():
        if not usable(row):
            result[name] = {'state': 'current_sample_unusable', 'sample_count': 0}
            continue
        values = []
        for old in unique.values():
            sample = (old.get('targets') or {}).get(name)
            if (usable(sample) and sample['url'] == row['url']
                    and sample['http_status'] == row['http_status']):
                values.append(float(sample['total_seconds']))
        if len(values) < 3 or median(values) <= 0:
            result[name] = {'state': 'historical_baseline_unavailable', 'sample_count': len(values)}
            continue
        center = median(values)
        mad = median(abs(x-center) for x in values)
        p95 = sorted(values)[math.ceil(.95*len(values))-1]
        # Relative policy coefficients; no universal duration threshold.
        threshold = max(2*center, p95+3*mad)
        result[name] = {'state': 'regression' if row['total_seconds'] > threshold else 'within_observed_baseline',
                        'sample_count': len(values), 'median_seconds': center,
                        'p95_seconds': p95, 'mad_seconds': mad, 'adaptive_threshold_seconds': threshold,
                        'observed_seconds': row['total_seconds']}
    regressions = sorted(name for name, row in result.items() if row['state']=='regression')
    return {'policy': 'origin_endpoint_history_relative_v1', 'endpoints': result,
            'regressions': regressions, 'history_sources': sorted(unique),
            'general_rest_regression': all(name in regressions for name in ('rest-core-types','rest-wpml')),
            'absolute_latency_sla_assessed': False, 'authorizing': False}


def collect(repo, workflow, current_source, branch='master', *, api=None):
    """Use only GitHub API metadata and original artifacts; never execute them."""
    if not re.fullmatch(r'[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+', repo):
        raise ValueError('invalid repository')
    if not re.fullmatch(r'[A-Za-z0-9_.-]+\.yml', workflow) or not SHA.fullmatch(current_source):
        raise ValueError('invalid workflow or source')
    deadline = time.monotonic() + 90
    def default_api(path):
        remaining = deadline - time.monotonic()
        if remaining <= 0:
            raise TimeoutError('history collection budget exhausted')
        return subprocess.check_output(['gh','api',path], timeout=min(remaining, 15), stderr=subprocess.DEVNULL)
    api = api or default_api
    observations = []
    try:
        runs = json.loads(api(f'repos/{repo}/actions/workflows/{workflow}/runs?branch={branch}&event=push&status=success&per_page=10'))['workflow_runs']
    except (OSError, subprocess.SubprocessError, ValueError, KeyError, TypeError):
        return {'state':'history_unavailable','observations':[]}
    for run in runs:
        if time.monotonic() >= deadline:
            break
        if not isinstance(run, dict):
            continue
        sha = run.get('head_sha','')
        if (run.get('event')!='push' or run.get('head_branch')!=branch
                or run.get('status')!='completed' or run.get('conclusion')!='success'
                or (run.get('head_repository') or {}).get('full_name')!=repo
                or not SHA.fullmatch(str(sha)) or sha==current_source
                or type(run.get('id')) is not int):
            continue
        try:
            artifacts = json.loads(api(f"repos/{repo}/actions/runs/{run['id']}/artifacts?per_page=100"))['artifacts']
            matching = [a for a in artifacts if a.get('name')=='mad4b-wpml-external-http-'+sha and a.get('expired') is False]
            if len(matching)!=1:
                continue
            artifact = matching[0]
            if type(artifact.get('id')) is not int or not 0 < artifact.get('size_in_bytes',0) <= 16*1024*1024:
                continue
            raw = api(f"repos/{repo}/actions/artifacts/{artifact['id']}/zip")
            import hashlib
            if artifact.get('digest') != 'sha256:'+hashlib.sha256(raw).hexdigest() or len(raw)>16*1024*1024:
                continue
            with zipfile.ZipFile(io.BytesIO(raw)) as z:
                entries = [x for x in z.infolist() if x.filename=='mcp-hotpath/diagnostic.json']
                if len(entries)!=1 or entries[0].file_size>2*1024*1024:
                    continue
                evidence = json.loads(z.read(entries[0]))
            if isinstance(evidence, dict) and evidence.get('source_sha')==sha:
                observations.append(evidence)
        except (OSError, subprocess.SubprocessError, ValueError, KeyError, TypeError, zipfile.BadZipFile):
            continue
    return {'state':'history_observed' if observations else 'history_unavailable','observations':observations}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo',required=True)
    p.add_argument('--workflow',required=True)
    p.add_argument('--source',required=True)
    p.add_argument('--out',type=Path,required=True)
    a=p.parse_args()
    result=collect(a.repo,a.workflow,a.source)
    a.out.write_text(json.dumps(result,sort_keys=True))
    print('HISTORICAL_OBSERVATIONS:',len(result['observations']),result['state'])


if __name__=='__main__':
    main()
