"""Test desktop candidate scope without starting Chromium or publishing."""
import json
import os
from pathlib import Path
import subprocess
import tempfile

TOOLS=Path(__file__).resolve().parents[1]/'tools'
CSS='a'*32+'.css'
HOST='wayfatours.com'
PROFILE={'contract':'mad4b.elementor-active-breakpoints.v1','site_host':HOST,'kit_id':60050,
         'breakpoints':[
             {'name':'tablet','value':991,'direction':'max'},
             {'name':'laptop','value':1366,'direction':'max'},
             {'name':'widescreen','value':2400,'direction':'min'},
         ]}
WIDTHS=[991,992,1366,1367,2399,2400]


def plan(profile,host=HOST):
    return subprocess.run(['node',str(TOOLS/'desktop-breakpoint-plan.js'),host],
                          input=json.dumps(profile),text=True,capture_output=True,check=False)


def assemble(directory, device, contract, widths, viewport_plan=None):
    source=''.join(f'.rule{i}{{color:#abcd}}\n' for i in range(1100))
    (directory/'source.css').write_text(source)
    (directory/'coverage.json').write_text(json.dumps([{'start':0,'end':len(source)}]))
    index={'contract':contract,'device':device,'host':HOST,'at':'test',
           'scenarios':[
               {'lang':'en','uri':'/','width':width,'css_file':CSS,'css_text_file':'source.css',
                'ranges_file':'coverage.json','page_id':1,'dom_sha':'doc',
                'source_sha':'source','source_bytes':len(source)}
               for width in widths
           ]}
    if viewport_plan is not None:index['viewport_plan']=viewport_plan
    (directory/'capture-index.json').write_text(json.dumps(index))
    return subprocess.run(['node',str(TOOLS/'assemble.js')],text=True,capture_output=True,check=False,
                          env={**os.environ,'MAD4B_OUTPUT':str(directory)})


with tempfile.TemporaryDirectory() as work:
    directory=Path(work)
    desktop='mad4b.desktop-critical.capture.v1'
    result=plan(PROFILE)
    assert result.returncode==0,result.stderr
    snapshot=json.loads(result.stdout)
    assert snapshot['widths']==WIDTHS
    reordered=dict(PROFILE,breakpoints=list(reversed(PROFILE['breakpoints'])))
    assert json.loads(plan(reordered).stdout)['sha256']==snapshot['sha256']
    assert plan(PROFILE,host='different.example').returncode!=0
    assert plan(dict(PROFILE,breakpoints=[])).returncode!=0
    assert plan(dict(PROFILE,breakpoints=PROFILE['breakpoints']*2)).returncode!=0
    profile_file=directory/'elementor-breakpoints.json'
    profile_file.write_text(json.dumps(snapshot))
    result=assemble(directory,'desktop',desktop,WIDTHS,snapshot)
    assert result.returncode==0,result.stderr
    data=json.loads((directory/'candidates.json').read_text())
    assert data['contract']=='mad4b.desktop-critical.candidates.v1'
    assert data['device']=='desktop' and data['publish_eligible'] is False
    assert data['candidates'][0]['device']=='desktop'
    assert data['candidates'][0]['widths']==WIDTHS
    assert data['viewport_plan']==snapshot
    assert assemble(directory,'desktop',desktop,WIDTHS[:-1],snapshot).returncode==2
    assert assemble(directory,'mobile',desktop,WIDTHS,snapshot).returncode!=0

    new_profile=dict(PROFILE,breakpoints=[
        dict(row,value=1007) if row['name']=='tablet' else row for row in PROFILE['breakpoints']
    ])
    updated=json.loads(plan(new_profile).stdout)
    assert updated['widths']==[1007,1008,1366,1367,2399,2400]
    assert updated['sha256']!=snapshot['sha256']
    before=directory/'before.json'
    before.write_text(json.dumps(snapshot))
    profile_file.write_text(json.dumps(updated))
    stale=assemble(directory,'desktop',desktop,WIDTHS,snapshot)
    assert stale.returncode!=0 and 'ELEMENTOR_BREAKPOINT_PLAN_DRIFT' in stale.stderr
    readback=subprocess.run(['node',str(TOOLS/'desktop-breakpoint-plan.js'),HOST,str(before),str(profile_file)],
                            text=True,capture_output=True,check=False)
    assert readback.returncode!=0 and 'ELEMENTOR_BREAKPOINT_PLAN_DRIFT' in readback.stderr
    assert assemble(directory,'desktop',desktop,updated['widths'],updated).returncode==0
    result=assemble(directory,'mobile','mad4b.mobile-critical.capture.v1',[320,390,414,768])
    assert result.returncode==0,result.stderr
    data=json.loads((directory/'candidates.json').read_text())
    assert data['contract']=='mad4b.mobile-critical.candidates.v1'
    assert data['candidates'][0]['device']=='mobile'
    assert 'publish_eligible' not in data

print('DESKTOP CSS: active Elementor edges, stable identity, changed Kit values, complete cohort, and mobile parity verified')
