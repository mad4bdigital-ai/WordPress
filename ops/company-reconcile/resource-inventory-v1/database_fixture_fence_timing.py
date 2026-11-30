"""Strict parser for optional monotonic evidence from the fixed synthetic lab."""
import math,re
from decimal import Decimal
from database_fence_session_review import EVENTS
from database_restore_scope_review import split_fixture
from database_independent_restore_review import parse

def split_timing(raw,capture_runtime_seconds):
    if (not isinstance(raw,bytes) or not 0<len(raw)<=65536
        or type(capture_runtime_seconds) not in (int,float)
        or not math.isfinite(capture_runtime_seconds) or capture_runtime_seconds<0):
        raise ValueError('FIXTURE_TIMING_INPUT_INVALID')
    clean=[];events=[];start=None;last=None
    for line in raw.decode('ascii').splitlines():
        if not line.startswith('FENCE '):
            clean.append(line);continue
        m=re.fullmatch(r'FENCE ([A-Z_]+) ([1-9][0-9]{0,11}) ([0-9]{1,12}\.[0-9]{2})',line)
        if not m or len(events)>=len(EVENTS) or m[1]!=EVENTS[len(events)]:
            raise ValueError('FIXTURE_TIMING_EVENT_INVALID')
        tick=Decimal(m[3])
        if start is None:start=tick
        if last is not None and tick<last:raise ValueError('FIXTURE_TIMING_CLOCK_CHANGED')
        last=tick
        events.append({'event':m[1],'connection_id':int(m[2]),
                       'elapsed_seconds':float(tick-start),'success':True})
    cleaned=('\n'.join(clean)+'\n').encode()
    cap,_=split_fixture(cleaned);session=parse(cap,True)['capture_session']
    if (len(events)!=len(EVENTS) or any(e['connection_id']!=session for e in events)
        or events[-1]['elapsed_seconds']>capture_runtime_seconds+0.02
        or events[-1]['elapsed_seconds']>20):
        raise ValueError('FIXTURE_TIMING_SESSION_OR_BUDGET_INVALID')
    return cleaned,events
