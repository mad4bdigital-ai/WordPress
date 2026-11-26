"""Parse isolated fixture throughput evidence, not production performance proof."""
import hashlib,re
from compare import digest

LINE=re.compile(r'FIXTURE rows=([0-9]+) logical_bytes=([0-9]+) compressed_bytes=([0-9]+) capture_cs=([0-9]+) fence_window_cs=([0-9]+) restore_cs=([0-9]+) artifact_sha256=([a-f0-9]{64}) restore_verified=true')
END='RESULT=ISOLATED_SYNTHETIC_THROUGHPUT_VERIFIED'

def review(raw):
    if not isinstance(raw,bytes) or not raw or len(raw)>65536:
        raise ValueError('BENCHMARK_LOG_INVALID')
    lines=raw.decode('ascii').splitlines()
    if not lines or lines[-1]!=END or len(lines)<3:
        raise ValueError('BENCHMARK_NOT_COMPLETED')
    rows=[];seen=set()
    for line in lines[:-1]:
        m=LINE.fullmatch(line)
        if not m:raise ValueError('BENCHMARK_ROW_INVALID')
        n,logical,compressed,capture,fence,restore=map(int,m.groups()[:6])
        if (min(n,logical,compressed,capture,fence,restore)<=0
            or fence<capture or n in seen):
            raise ValueError('BENCHMARK_MEASUREMENT_INVALID')
        seen.add(n)
        rows.append({'fixture_rows':n,'logical_bytes':logical,'compressed_bytes':compressed,
                     'capture_centiseconds':capture,'fence_window_centiseconds':fence,
                     'restore_centiseconds':restore,'artifact_sha256':m.group(7),
                     # Allow one clock tick of measurement uncertainty.
                     'capture_bytes_per_second_floor':logical*100//(capture+1),
                     'restore_bytes_per_second_floor':logical*100//(restore+1),
                     'coordination_centiseconds_upper_estimate':fence-capture+2})
    return {'contract':'mad4b.database.backup-benchmark-review.v1',
            'state':'ISOLATED_FIXTURE_MEASUREMENTS_OBSERVED',
            'log_sha256':hashlib.sha256(raw).hexdigest(),'fixtures':sorted(rows,key=lambda r:r['fixture_rows']),
            'fixture_count':len(rows),'min_observed_capture_rate':min(r['capture_bytes_per_second_floor'] for r in rows),
            'min_observed_restore_rate':min(r['restore_bytes_per_second_floor'] for r in rows),
            'max_observed_coordination_cs':max(r['coordination_centiseconds_upper_estimate'] for r in rows),
            'synthetic_only':True,'live_throughput_verified':False,'restore_provenance_signed':False,
            'hold_budget_qualified':False,'authorizing':False,'mutation_performed':False}

def scenario(benchmark,estimated_dump_bytes,estimated_restore_bytes,reserve_bytes,maximum_hold_seconds):
    """Produce an explicitly hypothetical projection for the existing capacity reviewer."""
    if (benchmark.get('contract')!='mad4b.database.backup-benchmark-review.v1'
        or benchmark.get('synthetic_only') is not True or benchmark.get('authorizing') is not False
        or benchmark.get('live_throughput_verified') is not False
        or any(type(v) is not int or v<0 for v in (estimated_dump_bytes,estimated_restore_bytes,reserve_bytes,maximum_hold_seconds))
        or not estimated_dump_bytes or not maximum_hold_seconds):
        raise ValueError('BENCHMARK_SCENARIO_INVALID')
    rate=benchmark.get('min_observed_capture_rate');overhead=benchmark.get('max_observed_coordination_cs')
    if type(rate) is not int or rate<=0 or type(overhead) is not int or overhead<0:
        raise ValueError('BENCHMARK_RATE_INVALID')
    return {'benchmark_sha256':digest(benchmark),'synthetic_projection_only':True,
            'scenario':{'estimated_dump_bytes':estimated_dump_bytes,
                        'estimated_restore_bytes':estimated_restore_bytes,
                        'capture_bytes_per_second':rate,
                        'coordination_seconds':(overhead+99)//100,
                        'reserve_bytes':reserve_bytes,'maximum_hold_seconds':maximum_hold_seconds},
            'live_budget_qualified':False,'authorizing':False}
