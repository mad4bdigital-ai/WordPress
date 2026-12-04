"""Test desktop candidate scope without starting Chromium or publishing."""
import json
import os
from pathlib import Path
import subprocess
import tempfile

TOOLS=Path(__file__).resolve().parents[1]/'tools'
CSS='a'*32+'.css'


def assemble(directory, device, contract, widths):
    source=''.join(f'.rule{i}{{color:#abcd}}\\n' for i in range(1100))
    (directory/'source.css').write_text(source)
    (directory/'coverage.json').write_text(json.dumps([{'start':0,'end':len(source)}]))
    index={'contract':contract,'device':device,'host':'wayfatours.com','at':'test',
           'scenarios':[
               {'lang':'en','uri':'/','width':width,'css_file':CSS,'css_text_file':'source.css',
                'ranges_file':'coverage.json','page_id':1,'dom_sha':'doc',
                'source_sha':'source','source_bytes':len(source)}
               for width in widths
           ]}
    (directory/'capture-index.json').write_text(json.dumps(index))
    return subprocess.run(['node',str(TOOLS/'assemble.js')],text=True,capture_output=True,check=False,
                          env={**os.environ,'MAD4B_OUTPUT':str(directory)})


with tempfile.TemporaryDirectory() as work:
    directory=Path(work)
    desktop='mad4b.desktop-critical.capture.v1'
    result=assemble(directory,'desktop',desktop,[1024,1280,1440])
    assert result.returncode==0,result.stderr
    data=json.loads((directory/'candidates.json').read_text())
    assert data['contract']=='mad4b.desktop-critical.candidates.v1'
    assert data['device']=='desktop' and data['publish_eligible'] is False
    assert data['candidates'][0]['device']=='desktop'
    assert data['candidates'][0]['widths']==[1024,1280,1440]
    assert assemble(directory,'desktop',desktop,[1024,1440]).returncode==2
    assert assemble(directory,'mobile',desktop,[1024,1280,1440]).returncode!=0
    result=assemble(directory,'mobile','mad4b.mobile-critical.capture.v1',[320,390,414,768])
    assert result.returncode==0,result.stderr
    data=json.loads((directory/'candidates.json').read_text())
    assert data['contract']=='mad4b.mobile-critical.candidates.v1'
    assert data['candidates'][0]['device']=='mobile'
    assert 'publish_eligible' not in data

print('DESKTOP CSS: separate candidate identity, complete cohort, device mismatch refusal, and mobile parity verified')
