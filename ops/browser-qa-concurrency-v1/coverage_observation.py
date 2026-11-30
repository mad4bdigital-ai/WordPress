"""Historical report review, not live certificate validation."""
import collections, datetime, hashlib, json, os, re, stat
from pathlib import Path
from scheduling_review import certificate_timing_review

ROOT=Path('/opt/mad4b-company-provisioning/reports/native-lazy-coverage-discovery-20261116')
FIELDS=('locale','query_id','listing_id','widget_id','market')

def review_pair(discovery,coverage,now):
    if discovery.get('contract')!='mad4b.native-lazy.auto-discovery.v1' or coverage.get('contract')!='mad4b.native-lazy.auto-coverage-queue.v1' or coverage.get('has_written_certificates') is not False:
        raise ValueError('COVERAGE_CONTRACT')
    host=discovery.get('site_host')
    if not isinstance(host,str) or not re.fullmatch(r'[a-z0-9][a-z0-9.-]{0,252}',host) or host!=coverage.get('site_host'):
        raise ValueError('SITE_MISMATCH')
    candidates=discovery.get('candidates');matrix=coverage.get('matrix')
    if not isinstance(candidates,list) or not isinstance(matrix,list) or len(candidates)>256 or len(candidates)!=len(matrix) or len(matrix)!=coverage.get('discovered_count') or len(candidates)!=discovery.get('discovered_count'):
        raise ValueError('COVERAGE_COUNT')
    def keys(rows,generation):
        return collections.Counter(tuple(row[k] for k in FIELDS)+(row[generation],) for row in rows)
    if keys(candidates,'query_generation')!=keys(matrix,'source_revision'):
        raise ValueError('CANDIDATE_BINDING')
    if coverage.get('observed_market')!=discovery.get('observed_wcml_market'):
        raise ValueError('MARKET_MISMATCH')
    statuses=dict(collections.Counter(row['status'] for row in matrix))
    if statuses!=coverage.get('statuses'):raise ValueError('STATUS_COUNT')
    prepared=datetime.datetime.fromisoformat(coverage['prepared_at_utc'])
    if prepared.tzinfo is None or not 0<=prepared.timestamp()<=now:raise ValueError('REPORT_TIME')
    # New timing fields must correspond to the native discovery observation,
    # not merely to a matching historical widget/query identity.
    def timing_key(row,generation,f):
        return tuple(row[k] for k in FIELDS)+(row[generation],row['document_id'])+tuple(f[k] for k in ('oldest_audited_at','earliest_expiry_at','observed_at'))
    native=collections.Counter()
    for row in candidates:
        f=row.get('certificate_freshness')
        if row.get('runtime_admitted') is True and isinstance(f,dict) and f.get('state')=='runtime_validated_timing_observed' and f.get('authorizing') is False:
            native[timing_key(row,'query_generation',f)]+=1
    for row in matrix:
        f=row.get('certificate_timing')
        if isinstance(f,dict) and f.get('state')=='historical_validator_timing_observed':
            key=timing_key(row,'source_revision',f)
            if native[key]<=0:raise ValueError('CERTIFICATE_TIMING_BINDING')
            native[key]-=1
    timing=certificate_timing_review(coverage,now)
    return {'contract':'mad4b.browser-qa-historical-coverage-review.v1',
            'state':'HISTORICAL_PAIR_REVIEWED','site_host':host,
            'prepared_at':int(prepared.timestamp()),'age_seconds':now-int(prepared.timestamp()),
            'candidate_count':len(matrix),'statuses':statuses,
            'timing_row_count':len(timing['rows']),'certificate_review':timing,
            'current_source_generation_verified':False,'current_certificate_validity_verified':False,
            'authorizing':False,'execution_performed':False}

def safe_read(path,limit):
    if any(x.is_symlink() for x in (path,*path.parents)):raise ValueError('REPORT_LINK')
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW)
    with os.fdopen(fd,'rb') as f:
        a=os.fstat(f.fileno())
        if not stat.S_ISREG(a.st_mode) or a.st_uid!=0 or a.st_gid!=0 or a.st_mode&0o022 or a.st_size>limit:raise ValueError('REPORT_FILE_SCOPE')
        raw=f.read(limit+1);b=os.fstat(f.fileno())
        if len(raw)!=a.st_size or (a.st_ino,a.st_mtime_ns,a.st_size)!=(b.st_ino,b.st_mtime_ns,b.st_size):raise ValueError('REPORT_DRIFT')
        return raw

def observe(now):
    try:
        pointer=safe_read(ROOT/'latest',64)
        stamp=pointer.decode('ascii').strip()
        if not re.fullmatch(r'[0-9]{8}T[0-9]{6}Z',stamp):raise ValueError('REPORT_POINTER')
        directory=ROOT/stamp
        d=safe_read(directory/'discovery.json',2097152)
        c=safe_read(directory/'coverage.json',2097152)
        if safe_read(ROOT/'latest',64)!=pointer:raise ValueError('REPORT_POINTER_DRIFT')
        result=review_pair(json.loads(d),json.loads(c),now)
        result.update(report_generation=stamp,discovery_sha256=hashlib.sha256(d).hexdigest(),
                      coverage_sha256=hashlib.sha256(c).hexdigest())
        return result
    except (OSError,ValueError,KeyError,TypeError,AttributeError):
        return {'contract':'mad4b.browser-qa-historical-coverage-review.v1',
                'state':'HISTORICAL_PAIR_UNOBSERVED','current_source_generation_verified':False,
                'current_certificate_validity_verified':False,'authorizing':False,'execution_performed':False}
