"""Exact historical evidence and publisher root binding, isolated fixtures."""
import hashlib,importlib.util,subprocess,sys,tempfile
from pathlib import Path
D=Path(sys.argv[1]).resolve();repo=D.parents[1]
def load(name):
    spec=importlib.util.spec_from_file_location(name,D/(name+'.py'))
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
m=load('renderer-runtime-identity');v1=load('public-route-certificate');v2=load('public-ordered-critical-certificate-v2')
checks=[]
def check(label,ok):
    assert ok,label
    checks.append(label);print('PASS',label)
def deny(label,fn):
    try:fn()
    except ValueError:check(label,True)
    else:raise AssertionError(label)
with tempfile.TemporaryDirectory() as temp:
    wp=Path(temp)/'wp-content';mu=wp/'mu-plugins';mu.mkdir(parents=True)
    ref='de85fdf39169737d17be8d2473ab4f53350d1ba2'
    for name,digest in m.ORIGINAL_RELEASE.items():
        data=subprocess.check_output(['git','show',ref+':wp-content/mu-plugins/'+name],cwd=repo)
        check('historical Git identity '+name,hashlib.sha256(data).hexdigest()==digest)
        (mu/name).write_bytes(data)
    check('original pair independent of vanished worktree',m.verify_original_release(wp)==m.ORIGINAL_RELEASE['422-mad4b-public-critical-css-runtime.php'])
    for name in m.ORIGINAL_RELEASE:
        path=mu/name;original=path.read_bytes();path.write_bytes(original+b' ')
        deny('changed '+name+' rejected',lambda:m.verify_original_release(wp))
        path.unlink()
        deny('missing '+name+' rejected',lambda:m.verify_original_release(wp))
        other=wp/'other.php';other.write_bytes(original);path.symlink_to(other)
        deny('symbolic '+name+' rejected',lambda:m.verify_original_release(wp))
        path.unlink();path.write_bytes(original)
    check('unregistered temporary root is not publishable',not v1.publication_root_matches(wp,'tours.dev.mad4b.com') and not v2.publication_root_matches(wp,'tours.dev.mad4b.com'))
for root in v1.PUBLICATION_ROOTS:
    host=v1.SITE_ROOT_HOSTS[root]
    check('same-site publication scope retained '+host,v1.publication_root_matches(root,host) and v2.publication_root_matches(root,host))
    foreign=next(h for h in v1.ALLOWED_HOSTS if h!=host)
    check('foreign host denied on existing root '+host,not v1.publication_root_matches(root,foreign) and not v2.publication_root_matches(root,foreign))
print(f'PASS {len(checks)}/{len(checks)} immutable identity and publisher scope checks')
