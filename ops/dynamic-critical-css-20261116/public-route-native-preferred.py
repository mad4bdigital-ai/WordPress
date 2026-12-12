#!/usr/bin/env python3
"""Classify fully measured but non-beneficial Critical CSS as native-preferred.

This is NOT a performance certification. It prevents repeated 5-viewport
Chromium runs when full native CSS is consistently the safer/faster route.
A partial capture, broken interaction or source drift is still a retry HOLD.
"""
import json,math,sys
WIDTHS={320,390,414,767,768}
def number(value):
    return type(value) in (int,float) and math.isfinite(value)

def is_native_preferred(result,lang):
    # Only an otherwise successful measurement with insufficient FCP gain
    # qualifies as negative evidence. Recompute the original browser gates.
    if not isinstance(result,dict) or result.get('tested')!=5:return False
    gates=result.get('gates')
    if not isinstance(gates,dict):return False
    gate=gates.get(lang)
    if not isinstance(gate,dict) or gate.get('decision')!='hold' or gate.get('reason'):return False
    widths=gate.get('widths')
    if not isinstance(widths,list) or len(widths)!=5 or any(type(w) is not int for w in widths) or set(widths)!=WIDTHS:return False
    cap=gate.get('adaptiveMaxWidth',767)
    if type(cap) is not int or cap not in (0,767):return False
    rows=result.get('results')
    if (not isinstance(rows,list) or len(rows)!=5 or any(not isinstance(r,dict) or type(r.get('width')) is not int for r in rows)
        or {r['width'] for r in rows}!=WIDTHS):return False
    lacking_gain=False
    for row in rows:
        if row.get('lang')!=lang or type(row.get('pass')) is not bool:return False
        b=row.get('baseline');v=row.get('variant')
        if not isinstance(b,dict) or not isinstance(v,dict):return False
        for x in (b,v):
            if x.get('error') or x.get('interactionError') or x.get('status')!=200:return False
            if any(not number(x.get(k)) or x[k]<=0 for k in ('fcp','lcp')):return False
            if not number(x.get('cls')) or x['cls']<0:return False
            if any(k not in x for k in ('h1','hero')):return False
            if any(x.get(k) is not None and type(x[k]) is not bool for k in ('popupOpened','calendarOpened','buttonVisible')):return False
            if x.get('buttonVisible') is True and type(x.get('popupOpened')) is not bool:return False
        if (v.get('rewritten') is not True or v.get('styleLoaded') is not True
            or v.get('cssMedia')!='all' or v.get('failedCss')!=[]
            or v.get('errors')!=[] or not number(v.get('overflow')) or v['overflow']>0):return False
        if (v['h1']!=b['h1'] or v['hero']!=b['hero']
            or (b.get('buttonVisible') and not v.get('buttonVisible'))
            or (b.get('popupOpened') and not v.get('popupOpened'))
            or (b.get('calendarOpened') and not v.get('calendarOpened'))):return False
        if v['cls']>0.10 or v['cls']>b['cls']+0.02:return False
        gain=b['fcp']-v['fcp'];reg=v['lcp']-b['lcp']
        if (not number(row.get('fcpGain')) or not number(row.get('lcpReg'))
            or not math.isclose(gain,row['fcpGain'],rel_tol=0,abs_tol=1e-6)
            or not math.isclose(reg,row['lcpReg'],rel_tol=0,abs_tol=1e-6)
            or reg>max(400,b['lcp']*0.10)):return False
        threshold=-250 if cap and row['width']>cap else 150
        expected_pass=gain>=threshold
        if row['pass'] is not expected_pass:return False
        lacking_gain=lacking_gain or not expected_pass
    return lacking_gain
if __name__=='__main__':
    if len(sys.argv)!=3:raise SystemExit(4)
    try:
        q=json.load(open(sys.argv[1]));print('NATIVE_PREFERRED',is_native_preferred(q,sys.argv[2]))
    except (OSError,ValueError,TypeError,KeyError):raise SystemExit(4)
