#!/usr/bin/env python3
"""Two-provider hermetic matrix test; no registered production site is touched."""
import json
import pathlib
import subprocess
import sys
import tempfile
import hashlib
import zipfile

root=pathlib.Path(__file__).resolve().parents[4]
select=root/'tools/mad4b-cross-plugin-candidates.py'
build=root/'tools/mad4b-cross-plugin-package.py'
def run(args,valid=True):
    r=subprocess.run(args,capture_output=True,text=True)
    if valid and r.returncode:
        raise AssertionError(r.stderr)
    return r

with tempfile.TemporaryDirectory() as td:
    tmp=pathlib.Path(td)
    git=tmp/'repo'
    testcases=[('plugin-alpha','start.php','1.3.0'),('plugin-beta','beta.php','2.0.1-rc.2')]
    for slug,filename,version in testcases:
        path=git/'wp-content/plugins'/slug
        path.mkdir(parents=True)
        (path/filename).write_text('<?php\n/**\n * Plugin Name: Demo\n * Version: '+version+'\n */\n')
        (path/'index.php').write_text('<?php // test\n')
    run(['git','init','-q',str(git)])
    run(['git','-C',str(git),'config','user.email','fixture@example.invalid'])
    run(['git','-C',str(git),'config','user.name','CI'])
    run(['git','-C',str(git),'add','.'])
    run(['git','-C',str(git),'commit','-qm','fixture'])
    sha=run(['git','-C',str(git),'rev-parse','HEAD']).stdout.strip()
    sources=[]
    for slug,name,version in testcases:
        sources.append(dict(id=slug,repository='sample/repo',plugin_subdirectory='wp-content/plugins/'+slug,
            plugin_file=slug+'/'+name,provider_id=slug,review_state='source_reviewed_artifact_pending',
            candidate_source_commit_sha=sha,candidate_artifact_version=version,
            package_certification='pending',artifact_sha256='',production_promotion_attestation=''))
    manifest=tmp/'manifest.json'
    def save():manifest.write_text(json.dumps(dict(contract='mad4b.cross-plugin-sources.v1',sources=sources)))
    save()
    cmd=[sys.executable,str(select),'--manifest',str(manifest)]
    matrix=json.loads(run(cmd).stdout)['include']
    assert [x['source_id'] for x in matrix]==[x[0] for x in testcases]
    assert len(json.loads(run(cmd+['--source-id','plugin-beta']).stdout)['include'])==1
    assert run(cmd+['--source-id','unknown'],False).returncode != 0
    for slug,entry,version in testcases:
        args=[sys.executable,str(build),'--trusted-manifest',str(manifest),'--checkout',str(git),
              '--source-id',slug,'--sha',sha]
        dest1=tmp/(slug+'-a')
        dest2=tmp/(slug+'-b')
        run(args+['--out',str(dest1)])
        run(args+['--out',str(dest2)])
        arc1=next(dest1.glob('*.zip'))
        arc2=next(dest2.glob('*.zip'))
        actual=hashlib.sha256(arc1.read_bytes()).hexdigest()
        assert actual==hashlib.sha256(arc2.read_bytes()).hexdigest()
        receipt=json.loads(next(dest1.glob('*.json')).read_text())
        assert receipt['source_id']==slug and receipt['archive_sha256']==actual
        assert receipt['version']==version and receipt['outcome_authorizes_deployment'] is False
        # The independent certification preflight verifies the actual ZIP;
        # it never upgrades a candidate receipt to deployment authority.
        review_tool = root/'tools/mad4b-cross-plugin-certification-review.py'
        verification = tmp/(slug+'-verification.json')
        run([sys.executable,str(review_tool),'--manifest',str(manifest),
             '--source-id',slug,'--zip',str(arc1),
             '--receipt',str(next(dest1.glob('*.json'))),
             '--out',str(verification)])
        review=json.loads(verification.read_text())
        assert review['state']=='VERIFIED_CANDIDATE_NEEDS_INDEPENDENT_REVIEW'
        assert review['archive_sha256']==actual
        assert review['staging_apply_authorized'] is False
        assert review['production_promotion_authorized'] is False
        wrong=tmp/(slug+'-wrong-receipt.json')
        forged=dict(receipt,archive_sha256='0'*64)
        wrong.write_text(json.dumps(forged))
        assert run([sys.executable,str(review_tool),'--manifest',str(manifest),
                 '--source-id',slug,'--zip',str(arc1),
                 '--receipt',str(wrong),
                 '--out',str(tmp/(slug+'-wrong-review.json'))],False).returncode!=0
        with zipfile.ZipFile(arc1) as z:
            assert slug+'/'+entry in z.namelist()
    sources.append(dict(sources[0]))
    save()
    assert run(cmd,False).returncode!=0
    sources.pop()
    sources[0]['candidate_source_commit_sha']='0'*40
    save()
    bad=run([sys.executable,str(build),'--trusted-manifest',str(manifest),'--checkout',str(git),
             '--source-id','plugin-alpha','--sha',sha,'--out',str(tmp/'invalid')],False)
    assert bad.returncode != 0 and 'exact reviewed registry SHA' in bad.stderr
    sources[0]['candidate_source_commit_sha']=sha
    sources[0]['candidate_artifact_version']='9.9.9'
    save()
    assert run([sys.executable,str(build),'--trusted-manifest',str(manifest),'--checkout',str(git),
            '--source-id','plugin-alpha','--sha',sha,'--out',str(tmp/'version')],False).returncode!=0
    sources[0]['candidate_artifact_version']='1.3.0'
    save()
    (git/'wp-content/plugins/plugin-alpha/link.php').symlink_to('start.php')
    assert run([sys.executable,str(build),'--trusted-manifest',str(manifest),'--checkout',str(git),
            '--source-id','plugin-alpha','--sha',sha,'--out',str(tmp/'symlink')],False).returncode!=0
# Native builder: execute the original trusted renderer only, never a fetched script.
with tempfile.TemporaryDirectory() as td:
    tmp = pathlib.Path(td)
    git = tmp / 'repo'
    slug = 'dynamic-filter-seo-bridge'
    folder = git / 'wp-content/plugins' / slug
    folder.mkdir(parents=True)
    header = "<?php\n/**\n * Version: 1.2.3\n */\ndefine( 'DFSB_VERSION', '1.2.3' );\n"
    (folder / (slug + '.php')).write_text(header)
    (folder / 'index.php').write_text('<?php // inert fixture\n')
    untrusted = git / 'tools/dfsb-neutral/build_candidate.py'
    untrusted.parent.mkdir(parents=True)
    untrusted.write_text('raise AssertionError("fetched builder must never execute")\n')
    run(['git','init','-q',str(git)])
    run(['git','-C',str(git),'config','user.email','fixture@example.invalid'])
    run(['git','-C',str(git),'config','user.name','CI'])
    run(['git','-C',str(git),'add','.'])
    run(['git','-C',str(git),'commit','-qm','native fixture'])
    sha=run(['git','-C',str(git),'rev-parse','HEAD']).stdout.strip()
    tree=run(['git','-C',str(git),'rev-parse','HEAD^{tree}']).stdout.strip()
    import importlib.util
    spec=importlib.util.spec_from_file_location('trusted_native_renderer',root/'tools/dfsb-neutral/build_candidate.py')
    native=importlib.util.module_from_spec(spec);spec.loader.exec_module(native)
    expected,_=native.render_package({p.name:p.read_bytes() for p in folder.iterdir()},sha,tree,release_review=True)
    digest=hashlib.sha256(expected).hexdigest()
    row=dict(id=slug,repository='sample/repo',plugin_subdirectory='wp-content/plugins/'+slug,plugin_file=slug+'/'+slug+'.php',provider_id=slug,review_state='source_reviewed_artifact_pending',candidate_source_commit_sha=sha,candidate_artifact_version='1.2.3',build_contract='dfsb-release-review.v1',candidate_archive_sha256=digest,package_certification='pending',artifact_sha256='',production_promotion_attestation='')
    manifest=tmp/'sources.json'
    def save():manifest.write_text(json.dumps(dict(contract='mad4b.cross-plugin-sources.v1',sources=[row])))
    save()
    command=[sys.executable,str(build),'--trusted-manifest',str(manifest),'--checkout',str(git),'--source-id',slug,'--sha',sha]
    select_command=[sys.executable,str(select),'--manifest',str(manifest)]
    run(select_command)
    run(command+['--out',str(tmp/'built')])
    archive=next((tmp/'built').glob('*.zip')); receipt_path=next((tmp/'built').glob('*.json'))
    receipt=json.loads(receipt_path.read_text())
    assert archive.read_bytes()==expected
    assert receipt['source_file_count']==2 and receipt['archive_file_count']==4
    assert receipt['build_contract']==row['build_contract'] and receipt['source_tree_sha']==tree
    review=[sys.executable,str(root/'tools/mad4b-cross-plugin-certification-review.py'),'--manifest',str(manifest),'--source-id',slug,'--zip',str(archive),'--receipt',str(receipt_path),'--out',str(tmp/'review.json')]
    run(review)
    assert json.loads((tmp/'review.json').read_text())['staging_apply_authorized'] is False
    for key,bad in [('build_contract','arbitrary-external-command'),('candidate_archive_sha256','')]:
        old=row[key];row[key]=bad;save()
        assert run(select_command,False).returncode!=0
        assert run(command+['--out',str(tmp/'rejected')],False).returncode!=0
        row[key]=old;save()
    row['candidate_archive_sha256']='0'*64;save()
    assert run(command+['--out',str(tmp/'wrong-digest')],False).returncode!=0
    assert run(review,False).returncode!=0
    row['candidate_archive_sha256']=digest;save()
    for key,bad in [('build_contract','wordpress-source-zip.v1'),('source_tree_sha','0'*40),('source_file_count',4)]:
        receipt_path.write_text(json.dumps(dict(receipt,**{key:bad})))
        assert run(review,False).returncode!=0
    receipt_path.write_text(json.dumps(receipt))
    print('CROSS_PLUGIN_NATIVE_CONTRACT_AND_NEGATIVE_GATES: PASS')
print('CROSS_PLUGIN_MULTI_PROVIDER_MATRIX: PASS')

# Verify real source registration, not merely synthetic candidate fixtures.
manifest=root/'wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json'
registered=json.loads(manifest.read_text())
assert registered['default_execution']=='deny_until_exact_artifact_certified'
actual={x['id']:x for x in registered['sources']}
for slug in ('mad4b-platform','mad4b-commerce'):
    row=actual[slug]
    assert row['repository']=='mad4bdigital-ai/WordPress'
    assert row['plugin_subdirectory']=='wp-content/plugins/'+slug
    assert row['plugin_file']==slug+'/'+slug+'.php' and row['provider_id']==slug
    assert row['review_state']=='source_reviewed_artifact_pending'
    assert row['candidate_state']=='REVIEW_ONLY_SOURCE_PINNED'
    assert row['package_certification']=='pending' and row['build_contract']=='github-master-package.v1'
    assert all(not row[field] for field in ('source_commit_sha','artifact_sha256','artifact_version','production_promotion_attestation'))
    assert row['environments']==['staging','production']
    assert len(row['candidate_source_commit_sha'])==40
    assert (root/row['plugin_subdirectory']/(slug+'.php')).is_file()
    pins={
      "mad4b-commerce": {
        "version": "0.1.46",
        "source": "ce1dfd449f07bd264991d48a8d5cacdf3f438465",
        "archive": "5784b092b9245cdeaecb3d08f7642615e2afa6dcee2d2a958e781f1a8035f949",
        "manifest": "61ab5260adec3502c0bb7150a32b29da43a49be3304750f0b5627be4f06d10d1"
      },
      "mad4b-platform": {
        "version": "0.2.80",
        "source": "ce1dfd449f07bd264991d48a8d5cacdf3f438465",
        "archive": "c5abb961a39ae3299d8d7f530f5975d61a1b95f8a051632fa33c110e3b2e5469",
        "manifest": "fde6389c836f14b2b8d5fc99a839ce074f9ea862640e10f12c4955e6e2f326aa"
      }
    }
    pin=pins[slug]
    assert row['candidate_source_commit_sha']==pin['source']
    assert row['candidate_artifact_version']==pin['version']
    assert row['candidate_archive_sha256']==pin['archive']
    assert row['candidate_archive_manifest_sha256']==pin['manifest']
    matrix=json.loads(run([sys.executable,str(select),'--manifest',str(manifest)]).stdout)
    assert slug not in {r['source_id'] for r in matrix['include']}
    blocked=run([sys.executable,str(select),'--manifest',str(manifest),'--source-id',slug],False)
    assert blocked.returncode!=0 and 'rebuilding is prohibited' in blocked.stderr
print('MAD4B_NATIVE_COMPONENT_CANDIDATE_REGISTRATION: PASS')

# Exact official package intake is append-only and never grants installation.
row=actual['mad4b-cache-lifecycle']
# Reconstruct and hash the immutable previous Git blob without requiring its
# object to exist in a shallow CI checkout. Preserve every original byte.
raw=manifest.read_bytes()
# Reverse only the two exact, reviewed candidate pin successors before
# checking the immutable Cache Lifecycle append-only historical contract.
previous_registered=json.loads(raw)
for slug, old_version in (('mad4b-platform','0.2.62'),('mad4b-commerce','0.1.35')):
    current=actual[slug]
    old=dict(current)
    old['candidate_source_commit_sha']='ff112d31d34b89419e0a1b40b4c906682a3bd4bb'
    old['candidate_artifact_version']=old_version
    old['build_contract']='wordpress-source-zip.v1'
    old.pop('candidate_archive_sha256')
    old.pop('candidate_archive_manifest_sha256')
    def row_bytes(value):
        return '\n'.join('    '+line for line in json.dumps(value,indent=2).splitlines()).encode()
    assert raw.count(row_bytes(current))==1
    raw=raw.replace(row_bytes(current),row_bytes(old),1)
    previous_registered['sources'][next(i for i,x in enumerate(previous_registered['sources']) if x['id']==slug)]=old
# Restore the original Booking Experience review-only pin when verifying the immutable historical snapshot.
be_current=actual['booking-experience']
be_previous=dict(be_current)
be_previous['candidate_source_commit_sha']='c4634250e0570aa8f98ab0c7424d2df47e6525ef'
be_previous['candidate_archive_sha256']='0a819e3f284ae70b813a946b78ad4fac80f21f916804de1bc88b4ba321521ece'
be_previous['candidate_archive_manifest_sha256']='3252ed99a22236994a01593df691697157960b07f8363c547848c40353de4945'
assert raw.count(row_bytes(be_current))==1
raw=raw.replace(row_bytes(be_current),row_bytes(be_previous),1)
previous_registered['sources'][next(i for i,x in enumerate(previous_registered['sources']) if x['id']==be_current['id'])]=be_previous
# Restore the original Age Occupancy review-only pin when verifying the immutable historical snapshot.
age_current=actual['mad4b-age-occupancy-registry']
age_previous=dict(age_current)
age_previous['candidate_source_commit_sha']='c4634250e0570aa8f98ab0c7424d2df47e6525ef'
age_previous['candidate_artifact_version']='0.2.1'
age_previous['candidate_archive_sha256']='d9064aebe692489912c665053063c391a759498552f47e7394216789b9c378a2'
age_previous['candidate_archive_manifest_sha256']='d5cfa9d16673fad24c2b68c64a28644bcced96f49d8c10baffae4cf8cedddbb4'
age_previous.pop('build_contract')
assert raw.count(row_bytes(age_current))==1
raw=raw.replace(row_bytes(age_current),row_bytes(age_previous),1)
previous_registered['sources'][next(i for i,x in enumerate(previous_registered['sources']) if x['id']==age_current['id'])]=age_previous
cache_previous=dict(row)
cache_previous['candidate_source_commit_sha']='6a00eade48dcdae1699b3bf882f10ffbea141e8b'
cache_previous['candidate_artifact_version']='1.0.33'
cache_previous['candidate_archive_sha256']='9463f05328abe1d168f8be3aa2f499dd99e0fdde82307e040233deed887ade4d'
assert raw.count(row_bytes(row))==1
raw=raw.replace(row_bytes(row),row_bytes(cache_previous),1)
previous_registered['sources'][next(i for i,x in enumerate(previous_registered['sources']) if x['id']==row['id'])]=cache_previous
assert json.loads(raw)==previous_registered
assert hashlib.sha1(b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest()=='4db3fcc95e4dfce82fa3ba3a2877d50dd99aad58'
suffix=(',\n'+'\n'.join('    '+line for line in json.dumps(cache_previous,indent=2).splitlines())+'\n  ]\n}\n').encode()
assert raw.endswith(suffix)
prior_bytes=raw[:-len(suffix)]+b'\n  ]\n}\n'
prior_blob=hashlib.sha1(b'blob '+str(len(prior_bytes)).encode()+b'\0'+prior_bytes).hexdigest()
assert prior_blob=='005b94e1dfd3737fcff8ad938d8fee7ecd6a3423'
prior=json.loads(prior_bytes)
assert previous_registered==dict(prior,sources=prior['sources']+[cache_previous])
assert row['repository']=='mad4bdigital-ai/WordPress'
assert row['plugin_subdirectory']=='wp-content/plugins/mad4b-cache-lifecycle'
assert row['plugin_file']=='mad4b-cache-lifecycle/mad4b-cache-lifecycle.php'
assert row['provider_id']==row['id']
assert row['candidate_source_commit_sha']=='ce1dfd449f07bd264991d48a8d5cacdf3f438465'
assert row['candidate_artifact_version']=='1.0.37'
assert row['candidate_archive_sha256']=='1062958040b4849a95f5f4d9cc5859da5a2901d5ca6a3a9b30c6f6a3b3afb048'
assert row['build_contract']=='github-master-package.v1'
assert row['candidate_state']=='REVIEW_ONLY_SOURCE_PINNED'
assert row['review_state']=='source_reviewed_artifact_pending' and row['package_certification']=='pending'
assert all(not row[field] for field in ('source_commit_sha','artifact_sha256','artifact_version','production_promotion_attestation'))
assert row['environments']==['staging','production']
provider=json.loads((root/'wp-content/plugins/mad4b-site-control-plane/config/certified-providers.json').read_text())
assert row['provider_id'] not in provider['providers']
cache_package=provider['package_only_providers'][row['id']]
assert cache_package['source_commit_sha']==row['candidate_source_commit_sha']
assert cache_package['signer_master_sha']==row['candidate_source_commit_sha']
assert cache_package['version']==row['candidate_artifact_version']
assert cache_package['archive_sha256']==row['candidate_archive_sha256']
assert cache_package['plugin_file']==row['plugin_file']
assert cache_package['contract_mode']=='first_party_package_only'
assert all(cache_package[k] is False for k in ('production_authorized','site_write_authorized','runtime_capability_certified'))
matrix=json.loads(run([sys.executable,str(select),'--manifest',str(manifest)]).stdout)
assert row['id'] not in {r['source_id'] for r in matrix['include']}
blocked=run([sys.executable,str(select),'--manifest',str(manifest),'--source-id',row['id']],False)
assert blocked.returncode!=0 and 'rebuilding is prohibited' in blocked.stderr
print('OFFICIAL_MASTER_COMPONENT_PENDING_INTAKE: PASS')

# Official Age Occupancy candidate: original GitHub artifact, not a rebuilt ZIP.
age=actual['mad4b-age-occupancy-registry']
assert age['candidate_source_commit_sha']=='b06819e02b3a397111766e124960dc07623631cd'
assert age['candidate_artifact_version']=='0.2.3'
assert age['candidate_archive_sha256']=='39c869f8653280cb8aafcf04f13ef5cb5ebabc2ff38ca6cf4be81d7bcc488089'
assert age['candidate_archive_manifest_sha256']=='496603fd5b581e32017b2107bd05f2023afaf97dee607624c5d7fbf637a8e6c3'
assert age['build_contract']=='github-master-package.v1'
assert age['candidate_state']=='REVIEW_ONLY_SOURCE_PINNED'
assert age['review_state']=='source_reviewed_artifact_pending' and age['package_certification']=='pending'
assert all(not age[field] for field in ('source_commit_sha','artifact_sha256','artifact_version','production_promotion_attestation'))
assert age['environments']==['staging'] and age['provider_id'] not in provider['providers']
assert age['id'] not in {r['source_id'] for r in matrix['include']}
blocked=run([sys.executable,str(select),'--manifest',str(manifest),'--source-id',age['id']],False)
assert blocked.returncode!=0 and 'rebuilding is prohibited' in blocked.stderr
print('AGE_OCCUPANCY_OFFICIAL_MASTER_PENDING_INTAKE: PASS')
