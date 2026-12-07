#!/usr/bin/env python3
"""Keep Elementor's background lazy guards even when coverage omits them."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

root = Path(sys.argv[1]).resolve()
used = '.covered{color:#111;}' * 1100
fonts = '@font-face{font-family:Inter;src:url("/assets/inter.woff2")}'
selector = '.e-con.e-parent:nth-of-type(n+4):not(.e-lazyloaded):not(.e-no-lazyload)'
guard = f'{selector},{selector} *{{background-image:none!important}}'
media = '@media screen and (max-height:1024px){' + guard.replace('n+4','n+3') + '}'
nested = '@supports(display:grid){@media(max-height:640px){' + guard.replace('n+4','n+2') + '}}'
eager = selector + '{background-image:url("/assets/eager.webp")}'
unowned = '.unrelated:not(.e-lazyloaded):not(.e-no-lazyload){background-image:none!important}'
mixed = selector + ',.unrelated{background-image:none!important}'
normal_priority = selector + '{background-image:none}'
source = '\n'.join((used, fonts, guard, media, nested, eager, unowned, mixed, normal_priority))

with tempfile.TemporaryDirectory() as directory:
    target = Path(directory)
    (target / 'source.css').write_text(source)
    (target / 'ranges.json').write_text(json.dumps([{'start': 0, 'end': len(used)}]))
    (target / 'capture-index.json').write_text(json.dumps({
        'contract': 'mad4b.mobile-critical.capture.v1',
        'host': 'example.test',
        'widths': [390],
        'scenarios': [{
            'lang': 'en', 'uri': '/', 'width': 390, 'page_id': 1,
            'css_file': 'a' * 32 + '.css', 'css_text_file': 'source.css',
            'ranges_file': 'ranges.json', 'dom_sha': 'a' * 64,
            'source_sha': 'b' * 64, 'source_bytes': len(source.encode()),
        }],
    }))
    env = dict(os.environ, MAD4B_OUTPUT=directory)
    env.pop('MAD4B_VIEWPORT_PLAN', None)
    subprocess.run(['node', str(root / 'tools/assemble.js')], env=env, check=True, capture_output=True)
    inventory = json.loads((target / 'candidates.json').read_bytes())
    assert inventory['errors'] == []
    output = (target / inventory['candidates'][0]['critical_file']).read_text()
    for rule in (fonts, guard, media, nested):
        assert output.count(rule) == 1, rule
    assert output.index(guard) < output.index(media) < output.index(nested)
    for rule in (eager, unowned, mixed, normal_priority):
        assert rule not in output, rule

print('PASS native Elementor guards, nested media, font rules and selector exclusions')
