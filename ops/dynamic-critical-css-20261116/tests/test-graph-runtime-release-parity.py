#!/usr/bin/env python3
"""Exact merged source tuple; isolated files, no site writes or live grants."""
import hashlib,importlib.util,pathlib,subprocess,sys,tempfile,json
D=pathlib.Path(sys.argv[1]).resolve();repo=D.parents[1]
spec=importlib.util.spec_from_file_location('runner',D/'run-public-route-site-owned.py');r=importlib.util.module_from_spec(spec);spec.loader.exec_module(r)
ref='f20489c1d51908ef6bd1abc9f834cd82e4579097';checks=[]
def check(label,ok):
 assert ok,label;checks.append(label);print('PASS',label)
def deny(label,fn):
 try:fn()
 except ValueError:check(label,True)
 else:raise AssertionError(label)
with tempfile.TemporaryDirectory() as td:
 wp=pathlib.Path(td)/'source';(wp/'mu-plugins').mkdir(parents=True)
 r.CONFIG={'source':('fixture.invalid','fixture',wp,'staging'),'wayfa':('foreign.invalid','fixture',wp,'production')}
 blobs={}
 for name,sha in r.GRAPH_SOURCE_RELEASE.items():
  blob=subprocess.check_output(['git','show',ref+':wp-content/mu-plugins/'+name],cwd=repo);assert hashlib.sha256(blob).hexdigest()==sha;blobs[name]=blob;(wp/'mu-plugins'/name).write_bytes(blob)
 from unittest.mock import patch
 role='legacy'
 def reflected(args,**kwargs):
  owners={}
  for name,symbols in r.renderer_owner.MODULES.items():
   f=wp/(r.renderer_owner.PREFIXES[role]+name)
   if f.is_file():
    for symbol in symbols:
     owners[symbol]={'path':str(f.relative_to(wp)),'sha256':hashlib.sha256(f.read_bytes()).hexdigest()}
  return json.dumps({'site':'https://fixture.invalid','origin':'https://fixture.invalid','environment':'staging','owners':owners})
 observer=patch.object(r.renderer_owner.subprocess,'check_output',side_effect=reflected);observer.start()
 runtime=r.GRAPH_SOURCE_RELEASE['422-mad4b-public-critical-css-runtime.php'];consumer=r.GRAPH_SOURCE_RELEASE['422-mad4b-public-critical-css-v2-consumer.php']
 check('all three exact merged source files match',r.graph_source_release_matches('source',wp))
 check('exact runtime source recognized',r.approved_native_runtime_sha('source',wp)==runtime)
 check('exact consumer source recognized',r.approved_v2_consumer_sha('source',wp,runtime)==consumer)
 for name,blob in blobs.items():
  path=wp/'mu-plugins'/name;path.write_bytes(blob+b'\n')
  deny('modified '+name+' rejects runtime',lambda:r.approved_native_runtime_sha('source',wp))
  deny('modified '+name+' rejects companion',lambda:r.approved_v2_consumer_sha('source',wp,runtime))
  path.write_bytes(blob)
 deny('foreign site cannot inherit candidate',lambda:r.approved_v2_consumer_sha('wayfa',wp,runtime))
 deny('unregistered root cannot inherit candidate',lambda:r.approved_native_runtime_sha('source',wp.parent))
 path=wp/'mu-plugins'/'422-mad4b-public-critical-css-v2-consumer.php';path.unlink();deny('missing companion rejects tuple',lambda:r.approved_native_runtime_sha('source',wp));copy=wp/'fixture.php';copy.write_bytes(blobs[path.name]);path.symlink_to(copy);deny('symbolic companion rejects tuple',lambda:r.approved_native_runtime_sha('source',wp))
 # Read exact native files from the merged Git source, not the working tree.
 observer.stop()
 native_ref='05584537a16294f594fa0f3c9465f038f6136c27'
 native=wp/r.renderer_owner.PREFIXES['native'];native.mkdir(parents=True)
 for name,digest in r.NATIVE_PLATFORM_RELEASE.items():
  b=subprocess.check_output(['git','show',native_ref+':wp-content/'+r.renderer_owner.PREFIXES['native']+name],cwd=repo)
  check('merged native source '+name,hashlib.sha256(b).hexdigest()==digest)
  (native/name).write_bytes(b)
 role='native';observer.start()
 runtime=r.NATIVE_PLATFORM_RELEASE[r.RUNTIME_NAME];consumer=r.NATIVE_PLATFORM_RELEASE[r.CONSUMER_NAME]
 check('loaded native worker runtime accepted',r.approved_native_runtime_sha('source',wp)==runtime)
 check('loaded native worker companion accepted',r.approved_v2_consumer_sha('source',wp,runtime)==consumer)
 deny('stale runtime argument rejected',lambda:r.approved_v2_consumer_sha('source',wp,'0'*64))
 for name in r.NATIVE_PLATFORM_RELEASE:
  f=native/name;b=f.read_bytes();f.write_bytes(b+b' ')
  deny('native tuple drift '+name,lambda:r.approved_native_runtime_sha('source',wp))
  f.write_bytes(b)
 deny('foreign native origin rejected',lambda:r.approved_native_runtime_sha('wayfa',wp))
 observer.stop()
print('PASS',len(checks),'exact source tuple cases; not live certification')
