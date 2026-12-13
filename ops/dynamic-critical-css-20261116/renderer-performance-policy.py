"""Shared independent Renderer performance evidence rules."""
import math

MS = ('active_min_fcp_gain_ms','inactive_max_fcp_regression_ms','max_lcp_regression_floor_ms')
RATIOS = ('max_lcp_regression_fraction','max_cls','max_cls_increase')

def number(value):
    return type(value) in (int,float) and math.isfinite(value)

def validate(policy):
    if (not isinstance(policy,dict) or set(policy)!={'contract',*MS,*RATIOS}
        or policy.get('contract')!='mad4b.renderer.performance-policy.v1'
        or any(not number(policy[k]) or policy[k]<0 for k in MS+RATIOS)
        or any(policy[k]>1 for k in RATIOS)):
        raise ValueError('invalid-renderer-performance-policy')
    return policy

def passes(policy,width,cap,gain,baseline_lcp,regression,baseline_cls,cls):
    return (type(width) is int and width>0 and type(cap) is int and cap>=0
        and all(number(v) for v in (gain,baseline_lcp,regression,baseline_cls,cls))
        and min(baseline_lcp,baseline_cls,cls)>=0
        and gain>=(-policy['inactive_max_fcp_regression_ms'] if cap>0 and width>cap else policy['active_min_fcp_gain_ms'])
        and regression<=max(policy['max_lcp_regression_floor_ms'],baseline_lcp*policy['max_lcp_regression_fraction'])
        and cls<=policy['max_cls'] and cls<=baseline_cls+policy['max_cls_increase'])

def evaluate(policy,width,cap,source,variant,gain,regression):
    if not isinstance(source,dict) or not isinstance(variant,dict):
        raise ValueError('invalid-QA-performance-metrics')
    values=[row.get(key) for row in (source,variant) for key in ('fcp','lcp','cls')]
    if (not all(number(v) for v in values+[gain,regression])
        or min(source['fcp'],source['lcp'],variant['fcp'],variant['lcp'])<=0
        or min(source['cls'],variant['cls'])<0):
        raise ValueError('invalid-QA-performance-metrics')
    actual_gain=source['fcp']-variant['fcp']
    actual_regression=variant['lcp']-source['lcp']
    if gain!=actual_gain or regression!=actual_regression:
        raise ValueError('QA-performance-delta-mismatch')
    return passes(policy,width,cap,actual_gain,source['lcp'],actual_regression,source['cls'],variant['cls'])
