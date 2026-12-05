"""Test desktop candidate scope and pre-QA qualification without starting Chromium or publishing."""
import hashlib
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
    (directory/CSS).write_text(source)
    source_sha=hashlib.sha256(source.encode()).hexdigest()
    (directory/'coverage.json').write_text(json.dumps([{'start':0,'end':len(source)}]))
    index={'contract':contract,'device':device,'host':HOST,'at':'test',
           'scenarios':[
               {'lang':'en','uri':'/','width':width,'css_file':CSS,'css_text_file':'source.css',
                'ranges_file':'coverage.json','page_id':1,'dom_sha':'d'*64,
                'source_sha':source_sha,'source_bytes':len(source)}
               for width in widths
           ]}
    if viewport_plan is not None:index['viewport_plan']=viewport_plan
    (directory/'capture-index.json').write_text(json.dumps(index))
    return subprocess.run(['node',str(TOOLS/'assemble.js')],text=True,capture_output=True,check=False,
                          env={**os.environ,'MAD4B_OUTPUT':str(directory)})


def qualify(directory, *args):
    return subprocess.run(['node',str(TOOLS/'candidate-qualification.js'),*args,str(directory),HOST,str(directory)],
                          text=True,capture_output=True,check=False)


def check_qualification(directory, device):
    receipt_file=directory/'qualification.json'
    receipt_file.unlink(missing_ok=True)
    manifest=(directory/'candidates.json').read_bytes()
    candidate=json.loads(manifest)['candidates'][0]
    verification=directory/'verification.json'

    def qa(extra=None):
        return subprocess.run(['node',str(TOOLS/'verify.js')],text=True,capture_output=True,check=False,
                              env={**os.environ,'MAD4B_OUTPUT':str(directory),'NODE_PATH':str(directory),
                                   'MAD4B_SOURCE_SITE':'https://'+HOST,'MAD4B_CSS_DEVICE':device,
                                   **(extra or {})})

    fake=directory/'playwright'
    fake.mkdir(exist_ok=True)
    (fake/'index.js').write_text("exports.chromium={launch:async()=>{throw Error('TEST_BROWSER_UNAVAILABLE')}};\n")
    before=qa()
    assert before.returncode!=0 and 'qualification.json' in before.stderr
    assert not verification.exists()

    result=qualify(directory)
    assert result.returncode==0,result.stderr
    qualified_bytes=receipt_file.read_bytes()
    record=json.loads(qualified_bytes)
    assert record['status']=='qualified' and record['device']==device
    assert record['candidates_sha256']==hashlib.sha256(manifest).hexdigest()
    check=qualify(directory,'--check')
    assert check.returncode==0,check.stderr
    assert check.stdout.split()==[device,hashlib.sha256(qualified_bytes).hexdigest(),'en']
    assert receipt_file.read_bytes()==qualified_bytes
    if device=='desktop':
        assert record['viewport_plan_sha256']==json.loads(manifest)['viewport_plan']['sha256']
    failed=qa()
    assert failed.returncode!=0 and 'TEST_BROWSER_UNAVAILABLE' in failed.stdout
    assert receipt_file.read_bytes()==qualified_bytes and not verification.exists()

    if device=='desktop':
        one_width={'MAD4B_QA_WIDTHS':str(candidate['widths'][0])}
        partial=qa(one_width)
        assert partial.returncode!=0 and 'DESKTOP_QA_WIDTH_MISMATCH' in partial.stderr
        in_place=qa({**one_width,'MAD4B_QA_DIAGNOSTIC':'1'})
        assert in_place.returncode!=0 and 'CCSS_DIAGNOSTIC_REQUIRES_SEPARATE_OUTPUT' in in_place.stderr
        trace_output=directory/'trace'
        trace_output.mkdir(exist_ok=True)
        diagnostic={**one_width,'MAD4B_QA_DIAGNOSTIC':'1',
                    'MAD4B_OUTPUT':str(trace_output),'MAD4B_QUALIFIED_DIR':str(directory)}
        focused=qa(diagnostic)
        assert focused.returncode!=0 and 'TEST_BROWSER_UNAVAILABLE' in focused.stdout
        unsupported=qa({**diagnostic,'MAD4B_QA_WIDTHS':'1'})
        assert unsupported.returncode!=0 and 'DESKTOP_QA_WIDTH_MISMATCH' in unsupported.stderr

    bundle=directory/CSS
    bundle_bytes=bundle.read_bytes()
    bundle.write_bytes(bundle_bytes+b' ')
    for args in ((),('--check',)):
        drift=qualify(directory,*args)
        assert drift.returncode!=0 and 'CCSS_NATIVE_SOURCE_DRIFT' in drift.stderr
    assert receipt_file.read_bytes()==qualified_bytes
    bundle.write_bytes(bundle_bytes)

    critical=directory/candidate['critical_file']
    critical_bytes=critical.read_bytes()
    critical.write_bytes(critical_bytes+b' ')
    tampered=qa()
    assert tampered.returncode!=0 and 'CCSS_CANDIDATE_ARTIFACT_DRIFT' in tampered.stderr
    critical.write_bytes(critical_bytes)
    (directory/'candidates.json').write_bytes(manifest+b' ')
    tampered=qa()
    assert tampered.returncode!=0 and 'CCSS_QUALIFICATION_DRIFT' in tampered.stderr
    (directory/'candidates.json').write_bytes(manifest)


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
    check_qualification(directory,'desktop')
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
    check_qualification(directory,'mobile')
    # Pre-device mobile inventories can be qualified from existing source.
    del data['device']
    del data['candidates'][0]['device']
    (directory/'candidates.json').write_text(json.dumps(data))
    check_qualification(directory,'mobile')

print('DESKTOP CSS: active Elementor edges, stable identity, changed Kit values, complete cohort, mobile parity, and qualification before QA verified')
