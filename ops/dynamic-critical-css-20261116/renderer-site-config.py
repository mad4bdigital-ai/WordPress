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

DEFAULT_POLICY={'browser_profile':'restricted_bridge','ordered_resources':'standard','service_visibility_required':False}
def validate_policy(value):
    if (not isinstance(value,dict) or set(value)-{'origin_bypass_header'}!=set(DEFAULT_POLICY)
        or value['browser_profile'] not in ('restricted_bridge','legacy_bridge','host_capture_readonly')
        or value['ordered_resources'] not in ('standard','extended')
        or type(value['service_visibility_required']) is not bool
        or ('origin_bypass_header' in value and (not isinstance(value['origin_bypass_header'],str)
            or not re.fullmatch(r'X-[A-Za-z0-9-]{1,100}',value['origin_bypass_header'])))):
        raise ValueError('invalid-renderer-site-policy')
    return dict(value)

def load_records(path=None):
    file=ROOT/'renderer-sites.json' if path is None else Path(path)
    if file.is_symlink() or not file.is_file() or file.stat().st_size>262144:
        raise ValueError('renderer-config-unavailable')
    doc=json.loads(file.read_text(),object_pairs_hook=unique_pairs)
    if not isinstance(doc,dict) or set(doc)!={'contract','sites'} or doc['contract']!='mad4b.renderer.site-config.v1' or not isinstance(doc['sites'],dict) or not doc['sites']:
        raise ValueError('invalid-renderer-config')
    out={};hosts=set();roots=set();runtimes=set()
    for site,row in doc['sites'].items():
        if not re.fullmatch(r'[a-z0-9][a-z0-9_-]{0,63}',site) or not isinstance(row,dict) or set(row)-{'policy'}!={'host','php_runtime','wp_content','environment'} or not all(isinstance(row[k],str) for k in ('host','php_runtime','wp_content','environment')):
            raise ValueError('invalid-renderer-site')
        host,php,root,env=(row[k] for k in ('host','php_runtime','wp_content','environment'))
        if not re.fullmatch(r'(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?[.])+[a-z][a-z0-9-]{0,62}',host) or not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_.-]{0,127}',php):
            raise ValueError('invalid-renderer-host-or-runtime')
        if not root.startswith('/') or root.startswith('//') or str(Path(root))!=root or '..' in Path(root).parts or Path(root).name!='wp-content' or env not in ('production','staging'):
            raise ValueError('invalid-renderer-root-or-environment')
        if host in hosts or root in roots or php in runtimes:
            raise ValueError('duplicate-renderer-site-identity')
        hosts.add(host);roots.add(root);runtimes.add(php)
        out[site]=((host,php,Path(root),env),validate_policy(row.get('policy',DEFAULT_POLICY)))
    return out

def load_config(path=None):
    return {k:record[0] for k,record in load_records(path).items()}

def load_policies(path=None):
    return {(record[0][0],record[0][3]):record[1] for record in load_records(path).values()}

PUBLIC_SCRIPTS=frozenset(('capture.js','verify.js','probe-public.js',
    'capture-ordered-critical.js','verify-native-ordered-critical.js','verify-ordered-css.js'))
ORDERED_SCRIPTS=frozenset(('capture-ordered-critical.js','verify-native-ordered-critical.js','verify-ordered-css.js'))

def browser_args(policies,host,env,script):
    policy=policies.get((host,env))
    if policy is None or script not in PUBLIC_SCRIPTS|{'assemble.js'}:
        raise ValueError('UNAPPROVED_BROWSER_SITE_ENVIRONMENT_OR_SCRIPT')
    profile=policy['browser_profile']
    network=[]
    if profile=='host_capture_readonly' and script in PUBLIC_SCRIPTS:
        network=['--network=host','--cap-drop=ALL']
        if script=='capture.js':network+=['--group-add=33']
    elif profile=='restricted_bridge':
        network=['--cap-drop=ALL']
    resources=(['--memory=1900m','--cpus=1','--shm-size=256m']
               if policy['ordered_resources']=='extended' and script in ORDERED_SCRIPTS
               else ['--memory=1024m','--cpus=1.3'])
    return network,resources
