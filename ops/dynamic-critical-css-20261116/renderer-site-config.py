"""Shared reviewed site identity; no runtime discovery or self-admission."""
import json,re
from pathlib import Path
ROOT=Path(__file__).resolve().parent
def unique_pairs(pairs):
    out={}
    for key,value in pairs:
        if key in out:raise ValueError('duplicate-renderer-config-key')
        out[key]=value
    return out

def load_config(path=None):
    file=ROOT/'renderer-sites.json' if path is None else Path(path)
    if file.is_symlink() or not file.is_file() or file.stat().st_size>262144:
        raise ValueError('renderer-config-unavailable')
    doc=json.loads(file.read_text(),object_pairs_hook=unique_pairs)
    if not isinstance(doc,dict) or set(doc)!={'contract','sites'} or doc['contract']!='mad4b.renderer.site-config.v1' or not isinstance(doc['sites'],dict) or not doc['sites']:
        raise ValueError('invalid-renderer-config')
    out={};hosts=set();roots=set();runtimes=set()
    for site,row in doc['sites'].items():
        if not re.fullmatch(r'[a-z0-9][a-z0-9_-]{0,63}',site) or not isinstance(row,dict) or set(row)!={'host','php_runtime','wp_content','environment'} or not all(isinstance(x,str) for x in row.values()):
            raise ValueError('invalid-renderer-site')
        host,php,root,env=(row[k] for k in ('host','php_runtime','wp_content','environment'))
        if not re.fullmatch(r'(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?[.])+[a-z][a-z0-9-]{0,62}',host) or not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_.-]{0,127}',php):
            raise ValueError('invalid-renderer-host-or-runtime')
        if not root.startswith('/') or root.startswith('//') or str(Path(root))!=root or '..' in Path(root).parts or Path(root).name!='wp-content' or env not in ('production','staging'):
            raise ValueError('invalid-renderer-root-or-environment')
        if host in hosts or root in roots or php in runtimes:
            raise ValueError('duplicate-renderer-site-identity')
        hosts.add(host);roots.add(root);runtimes.add(php)
        out[site]=(host,php,Path(root),env)
    return out
