#!/usr/bin/env python3
"""Fail-closed selector-graph stability proof before costly Chromium QA.

This is not a certificate issuer. It admits full QA only if CSS URL, exact
source bytes, Elementor document graph, market/currency and object/locale
remain identical in four independently rendered viewport captures.
"""
import hashlib,importlib.util,json,re,sys
from pathlib import Path

spec=importlib.util.spec_from_file_location('capture_site_config',Path(__file__).resolve().parent/'renderer-site-config.py')
config=importlib.util.module_from_spec(spec);spec.loader.exec_module(config)
SITE_HOSTS={rec[0] for rec in config.load_config().values()}
REQUIRED={320,390,414,768}
MARKET_ERROR='PUBLIC_CAPTURE_REQUIRES_TRUSTED_SERVER_WCML_CURRENCY_AND_MARKET'
ERRORS={
  'market_context_unavailable','capture_error','unstable_css_source',
  'unstable_elementor_graph','unstable_market_currency','candidate_incomplete'
}
def read(path):
    p=Path(path)
    if p.is_symlink() or not p.is_file() or p.stat().st_size>2000000:
        raise ValueError('untrusted-public-capture-artifact')
    return json.loads(p.read_text())
def validate_plan(plan):
    if not isinstance(plan,dict):raise ValueError('invalid-viewport-plan')
    n=plan.get('native_mobile_breakpoint');c=plan.get('critical_cap_px');d=plan.get('breakpoint_digest')
    if (plan.get('contract')!='mad4b.mobile-critical-css.viewport-plan.v1'
        or type(n) is not int or type(c) is not int or not 480<=c<=n<=1100
        or not isinstance(d,str) or not re.fullmatch(r'[a-f0-9]{64}',d)):
        raise ValueError('invalid-viewport-plan')
    widths=sorted({320,390,414,c,c+1,n,n+1})
    expected={'contract':plan['contract'],'native_mobile_breakpoint':n,'critical_cap_px':c,
        'breakpoint_digest':d,'capture_widths':widths,'qa_widths':widths,
        'authorizing':False,'performance_certified':False}
    digest=hashlib.sha256(json.dumps(expected,separators=(',',':')).encode()).hexdigest()
    if (plan!={**expected,'digest':digest} or plan.get('authorizing') is not False
        or plan.get('performance_certified') is not False
        or any(type(w) is not int for key in ('capture_widths','qa_widths') for w in plan[key])):
        raise ValueError('viewport-plan-mismatch')
    return expected|{'digest':digest}

def examine(capture,candidates,route,expected_plan=None):
    planned=expected_plan is not None
    if planned:
        expected=validate_plan(expected_plan)
        if (validate_plan(capture.get('viewport_plan'))!=expected
            or validate_plan(candidates.get('viewport_plan'))!=expected
            or capture.get('widths')!=expected['capture_widths']):
            raise ValueError('viewport-artifact-mismatch')
        required=set(expected['capture_widths'])
    else:
        if 'viewport_plan' in capture or 'viewport_plan' in candidates:
            raise ValueError('explicit-viewport-plan-required')
        required=REQUIRED
    count=len(required)
    if (capture.get('contract')!='mad4b.mobile-critical.capture.v1'
        or candidates.get('contract')!='mad4b.mobile-critical.candidates.v1'
        or capture.get('host')!=candidates.get('host')
        or capture.get('host') not in SITE_HOSTS
        or not re.fullmatch(r'[a-z]{2}',route.get('language',''))
        or not isinstance(route.get('path'),str)
        or not isinstance(route.get('id'),int)):
        raise ValueError('cross-company-or-invalid-capture-identity')
    observations=capture.get('scenarios',[])
    if (not isinstance(observations,list)
        or len(observations)!=count or {x.get('width') for x in observations}!=required
        or any(x.get('lang')!=route['language'] or x.get('uri')!=route['path']
               for x in observations)):
        raise ValueError('wrong-route-or-incomplete-viewport-identity')
    failures=[x.get('error','') for x in observations if x.get('error')]
    if failures:
        reason='market_context_unavailable' if len(failures)==count and all(MARKET_ERROR in f for f in failures) else 'capture_error'
        return {'decision':'hold','reason':reason,'views':len(observations)}
    css_files={x.get('css_file') for x in observations}
    source_shas={x.get('source_sha') for x in observations}
    if (len(css_files)!=1 or len(source_shas)!=1
        or not all(re.fullmatch(r'[a-f0-9]{32}[.]css',x or '') for x in css_files)
        or not all(re.fullmatch(r'[a-f0-9]{64}',x or '') for x in source_shas)):
        return {'decision':'hold','reason':'unstable_css_source','views':count,
            'css_files':len(css_files),'source_shas':len(source_shas)}
    doc={x.get('dom_sha') for x in observations}
    if len(doc)!=1 or not re.fullmatch(r'[a-f0-9]{64}',next(iter(doc)) or ''):
        return {'decision':'hold','reason':'unstable_elementor_graph','views':count}
    context={(x.get('resolved_market'),x.get('resolved_currency')) for x in observations}
    if len(context)!=1:
        return {'decision':'hold','reason':'unstable_market_currency','views':count}
    market,currency=next(iter(context))
    if (not isinstance(currency,str) or not re.fullmatch(r'[A-Z]{3}',currency)
        or not isinstance(market,str) or not re.fullmatch(r'(?:[A-Z]{2}|static|base)',market)):
        return {'decision':'hold','reason':'market_context_unavailable','views':count}
    rows=candidates.get('candidates',[])
    if (not isinstance(rows,list) or len(rows)!=1):
        return {'decision':'hold','reason':'candidate_incomplete','views':count}
    item=rows[0]
    if (item.get('lang')!=route['language'] or item.get('route')!=route['path']
        or set(item.get('widths',[]))!=required or len(item['widths'])!=count
        or item.get('css_file')!=next(iter(css_files))
        or item.get('source_sha')!=next(iter(source_shas))
        or item.get('dom_sha')!=next(iter(doc))
        or item.get('resolved_market')!=market
        or item.get('resolved_currency')!=currency
        or item.get('page_id')!=route['id']):
        return {'decision':'hold','reason':'candidate_incomplete','views':count}
    if planned:
        return {'decision':'admit_experimental_qa','reason':'exact_planned_viewport_source_stable',
                'views':count,'css_sha':item['source_sha'],'viewport_plan_digest':expected['digest'],
                'performance_certified':False}
    return {'decision':'admit_qa','reason':'exact_four_viewport_source_stable',
            'views':count,'css_sha':item['source_sha']}
def main():
    if len(sys.argv) not in (4,5):raise ValueError('usage: capture-index candidates route [expected-viewport-plan]')
    result=examine(*(read(x) for x in sys.argv[1:]))
    print('PUBLIC_CCSS_CAPTURE_PREFLIGHT',json.dumps(result,sort_keys=True))
if __name__=='__main__':
    try:main()
    except (OSError,TypeError,ValueError,KeyError,IndexError,json.JSONDecodeError) as exc:
        print('HOLD_PUBLIC_CCSS_CAPTURE_PREFLIGHT',str(exc),file=sys.stderr);sys.exit(4)
