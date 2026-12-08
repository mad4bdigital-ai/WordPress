#!/usr/bin/env python3
"""Read-only HTTP GET smoke for Central translated pages, cart and tour."""
import argparse
import json
import urllib.error
import urllib.request

PATHS={'home_en':'/','home_es':'/es/','home_ar':'/ar/','cart':'/cart/','checkout':'/checkout/','tour':'/tours-and-activities/nile-cruise-luxor-to-aswan-5-days/'}
def run(base,timeout=20,commerce_mode="standard"):
    results={};failed=[]
    for label,path in PATHS.items():
        req=urllib.request.Request(base.rstrip('/')+path,headers={'User-Agent':'MAD4B-Migration-Smoke/1.0','Accept':'text/html'},method='GET')
        try:
            with urllib.request.urlopen(req,timeout=timeout) as response:
                content_type=response.headers.get('Content-Type','');body=response.read(100000)
                code=response.status;url=response.url
        except urllib.error.HTTPError as e:
            code=e.code;content_type=e.headers.get('Content-Type','');url=e.url;body=e.read(100000)
        except Exception as e:
            failed.append(label);results[label]={'error':str(e)};continue
        expected=404 if commerce_mode=='payment_only' and label in ('cart','checkout') else 200
        valid=code==expected and 'text/html' in content_type and len(body)>500
        results[label]={'status':code,'expected_status':expected,'content_type':content_type,'final_url':url,'body_bytes_sampled':len(body),'pass':valid}
        if not valid:failed.append(label)
    return {'schema':'mad4b-targeted-http-smoke-v1','results':results,'failed':failed,'pass':not failed,'commerce_mode':commerce_mode,'commerce_route_regression_unresolved':any(x in failed for x in ('cart','checkout'))}
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--base',default='https://tours.dev.mad4b.com');p.add_argument('--output',required=True);p.add_argument('--commerce-mode',choices=('standard','payment_only'),default='standard');a=p.parse_args()
    result=run(a.base,commerce_mode=a.commerce_mode);open(a.output,'w').write(json.dumps(result,indent=2)+'\n');print(json.dumps({'pass':result['pass'],'failed':result['failed'],'status':{k:v.get('status') for k,v in result['results'].items()}}));raise SystemExit(0 if result['pass'] else 1)
