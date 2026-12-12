#!/usr/bin/env python3
"""Exact merged source tuple; isolated files, no site writes or live grants."""
import hashlib,importlib.util,pathlib,subprocess,sys,tempfile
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
print('PASS',len(checks),'exact source tuple cases; not live certification')
