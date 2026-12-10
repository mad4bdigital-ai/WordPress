"""Source hermetic validation: navigation cache busting and release ownership.

Run with python3; no network, WordPress, or production changes.
"""
from pathlib import Path
import importlib.util
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[2]
BUILD=ROOT/'ops/destination-demand-ranking/build-navigation-asset.py'
COMPONENT=ROOT/'ops/company-code-release-v1/catalog/mad4b-release-components.json'
sys.path.insert(0,str(ROOT/'ops/company-code-release-v1'))
import company_code_release as release
from navigation_asset_acceptance import accepts_asset_url, classify_asset_url
sys.path.insert(0,str(ROOT/'tools'))
from verify_reconcile_package_parity import verify_exact_git_package


def qualify_platform_package():
    # Verify the complete versioned plugin against its exact Git commit
    # before inspecting or executing any extracted source. No deployment.
    slug='mad4b-platform'
    head=subprocess.check_output(['git','-C',str(ROOT),'rev-parse','HEAD'],text=True).strip()
    with tempfile.TemporaryDirectory(dir=ROOT,prefix='.nav-package-fixture-') as tmp:
        fixture=Path(tmp)
        archive=fixture/'platform.zip'
        with archive.open('wb') as output:
            subprocess.run(['git','-C',str(ROOT),'archive','--format=zip',
                            '--prefix='+slug+'/',head+':wp-content/plugins/'+slug],
                           stdout=output,check=True,timeout=60)
        evidence=verify_exact_git_package(ROOT,archive,slug,head)
        plugin_prefix=slug+'/'
        with zipfile.ZipFile(archive) as zipped:
            canonical=zipped.read(plugin_prefix+'legacy-mu-tree/assets/mad4b-navigation-lazy-listings.js')
            digest=hashlib.sha256(canonical).hexdigest()
            asset=plugin_prefix+'assets/navigation-lazy-listings/navigation.'+digest[:12]+'.js'
            assert zipped.read(asset)==canonical
            loader=zipped.read(plugin_prefix+'modules/presentation/navigation-lazy-listings.php')
            assert ("private const ASSET_SHA256 = '"+digest+"';").encode() in loader
            assert b"require_once __DIR__.'/modules/presentation/navigation-lazy-listings.php';" in zipped.read(plugin_prefix+slug+'.php')
            # All paths and payloads were verified against the exact Git tree.
            zipped.extractall(fixture/'wp-content/plugins')
        assert not (fixture/'wp-content/mu-plugins').exists()
        test=fixture/'tests/destination-demand-ranking/navigation-asset-owner-hermetic.php'
        test.parent.mkdir(parents=True)
        shutil.copyfile(Path(__file__).with_name(test.name),test)
        subprocess.run(['php',str(test),'native-only'],cwd=ROOT,check=True,timeout=60)
        print('NAV_PLATFORM_PACKAGE_PASS',head,evidence['verified_files'],
              'archive_sha256',hashlib.sha256(archive.read_bytes()).hexdigest())



def qualify_independent_generation(result):
    # Operate on a disposable source tree. An intentional native source
    # change must produce only native artifacts, not rewrite frozen MU files.
    with tempfile.TemporaryDirectory(prefix='nav-build-isolation-') as tmp:
        fixture=Path(tmp)
        paths=[BUILD.relative_to(ROOT).as_posix(),COMPONENT.relative_to(ROOT).as_posix(),
               'ops/destination-demand-ranking/legacy-navigation-freeze.json',
               'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-navigation-lazy-listings.js',
               'wp-content/plugins/mad4b-platform/modules/presentation/navigation-lazy-listings.php',
               'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-static-js/manifest.json',
               result['native']['asset'],*result['release_paths']]
        for rel in paths:
            dst=fixture/rel;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(ROOT/rel,dst)
        frozen={rel:(fixture/rel).read_bytes() for rel in [*result['release_paths'],COMPONENT.relative_to(ROOT).as_posix()]}
        source=fixture/paths[3]
        source.write_bytes(source.read_bytes()+b'\n// isolated native build regression\n')
        builder=fixture/paths[0]
        generated=json.loads(subprocess.check_output([sys.executable,str(builder),'--native-write'],text=True))
        assert generated['code_sha256']!=result['code_sha256']
        checked=json.loads(subprocess.check_output([sys.executable,str(builder),'--native-check'],text=True))
        assert checked==generated
        stale=subprocess.run([sys.executable,str(builder),'--check'],capture_output=True,text=True)
        assert stale.returncode!=0 and 'NAV_NATIVE_RELEASE_MEMBERSHIP_DRIFT' in stale.stderr
        assert all((fixture/rel).read_bytes()==data for rel,data in frozen.items())
        catalog_path=fixture/COMPONENT.relative_to(ROOT)
        catalog=json.loads(catalog_path.read_text())
        native=[x for x in catalog['components'] if x.get('id')=='mad4b-platform-native-presentation-support']
        assert len(native)==1
        native[0]['files'].append(generated['asset'])
        catalog_path.write_text(json.dumps(catalog))
        checked=json.loads(subprocess.check_output([sys.executable,str(builder),'--check'],text=True))
        assert checked['native']==generated and checked['code_sha256']==result['code_sha256']
        retired=subprocess.run([sys.executable,str(builder),'--write'],capture_output=True,text=True)
        assert retired.returncode!=0 and 'LEGACY_NAV_GENERATION_RETIRED_USE_NATIVE_WRITE' in retired.stderr
        assert all((fixture/rel).read_bytes()==frozen[rel] for rel in result['release_paths'])
        original=json.loads(frozen[COMPONENT.relative_to(ROOT).as_posix()])
        expected=[x for x in original['components'] if x.get('id')!='mad4b-platform-native-presentation-support']
        assert [x for x in catalog['components'] if x.get('id')!='mad4b-platform-native-presentation-support']==expected
        print('NAV_NATIVE_BUILD_INDEPENDENT_OF_FROZEN_MU_PASS')


def main():
    checked=subprocess.run([sys.executable,str(BUILD),'--check'],text=True,capture_output=True,check=True)
    result=json.loads(checked.stdout)
    native_checked=subprocess.run([sys.executable,str(BUILD),'--native-check'],text=True,capture_output=True,check=True)
    native=json.loads(native_checked.stdout)
    assert result['legacy_frozen'] is True
    assert native==result['native']
    assert native['asset'].startswith('wp-content/plugins/mad4b-platform/assets/navigation-lazy-listings/')
    assert hashlib.sha256((ROOT/native['asset']).read_bytes()).hexdigest()==native['code_sha256']
    assert hashlib.sha256((ROOT/result['asset']).read_bytes()).hexdigest()==result['code_sha256']
    filename=Path(native['asset']).name
    native_url='https://fixture.invalid/'+native['asset']
    legacy_filename=Path(result['asset']).name
    legacy_url='https://fixture.invalid/'+result['asset']
    assert classify_asset_url(native_url,filename)=='native'
    assert accepts_asset_url(native_url,filename)
    assert classify_asset_url(legacy_url,legacy_filename)=='legacy'
    assert not accepts_asset_url(legacy_url,legacy_filename)
    assert accepts_asset_url(legacy_url,legacy_filename,allow_legacy=True)
    if filename!=legacy_filename:
        assert not accepts_asset_url(legacy_url,filename,allow_legacy=True)
        assert not accepts_asset_url(native_url,legacy_filename)
    for invalid in (None,'',native_url+'?v=1',native_url+'#anchor',
                    native_url.replace(filename,'navigation.old.js'),
                    'https://fixture.invalid/assets/'+filename):
        assert not accepts_asset_url(invalid,filename,allow_legacy=True)


    manifest=json.loads(COMPONENT.read_text())
    entries=[x for x in manifest['components'] if x.get('id')==result['component']]
    assert len(entries)==1
    assert release.registered_component_files(entries[0])==result['release_paths']
    loader=(ROOT/result['release_paths'][0]).read_text()
    assert 'self::ASSET_SHA256' in loader
    assert "hash_equals($digest" in loader
    assert "?mad4b_asset_v" not in loader
    assert 'data-no-optimize' in loader
    assert 'jet-engine/listing/grid/lazy-load/options' in loader
    assert 'wp_enqueue_scripts' in loader
    assert not any((ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-static-js').glob('navigation-listings.*.min.js'))
    for mode in ('legacy','mu-first','native-first','native-only'):
        subprocess.run(['php',str(Path(__file__).with_name('navigation-asset-owner-hermetic.php')),mode],check=True)
    print('NAV_IMMUTABLE_RELEASE_PASS',result['asset'],'registered',len(entries),'cached_url_sha',result['code_sha256'][:12])
    qualify_independent_generation(result)
    qualify_platform_package()


if __name__=='__main__':main()
