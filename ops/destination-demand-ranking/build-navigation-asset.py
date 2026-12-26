#!/usr/bin/env python3
"""Verify or rebuild the immutable native-navigation asset and signed catalog.

This is a source build step, never called inside WordPress or visitor requests.
The original JavaScript remains authoritative; minification is intentionally
not invented here. The historical 2026-11-13 minifier manifest is not changed.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / 'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-navigation-lazy-listings.js'
DIR = ROOT / 'wp-content/mu-plugins/mad4b-navigation-lazy-listings'
NATIVE_DIR = ROOT / 'wp-content/plugins/mad4b-platform/assets/navigation-lazy-listings'
NATIVE_LOADER = ROOT / 'wp-content/plugins/mad4b-platform/modules/presentation/navigation-lazy-listings.php'
BOOT_MARKER = "if (defined('MAD4B_NAVIGATION_LAZY_BOOTSTRAPPED')"
LOADER = ROOT / 'wp-content/plugins/mad4b-platform/modules/presentation/navigation-lazy-listings.php'
CATALOG = ROOT / 'ops/company-code-release-v1/catalog/mad4b-release-components.json'
COMPONENT = 'mad4b-navigation-lazy-immutable-v1'
LOADER_PATH = 'wp-content/plugins/mad4b-platform/modules/presentation/navigation-lazy-listings.php'


def native_asset(write: bool = False) -> dict:
    """Generate the native package artifact without changing legacy release membership."""
    data = SOURCE.read_bytes()
    digest = hashlib.sha256(data).hexdigest()
    target = NATIVE_DIR / f'navigation.{digest[:12]}.js'
    if write:
        NATIVE_DIR.mkdir(parents=True, exist_ok=True)
        if target.is_symlink():
            raise ValueError('NATIVE_NAV_ASSET_SYMLINK')
        if not target.exists():
            target.write_bytes(data)
        elif target.read_bytes() != data:
            raise ValueError('NATIVE_NAV_CONTENT_ADDRESS_COLLISION')
    if not target.is_file() or target.is_symlink() or target.read_bytes() != data:
        raise ValueError('NATIVE_NAV_ASSET_ABSENT_OR_STALE')
    loader=NATIVE_LOADER.read_text()
    pattern=r"private const ASSET_SHA256 = '[a-f0-9]{64}';"
    pins=re.findall(pattern,loader)
    if len(pins)!=1:raise ValueError('NATIVE_NAV_LOADER_PIN_INVALID')
    desired="private const ASSET_SHA256 = '"+digest+"';"
    if pins[0]!=desired:
        if not write:raise ValueError('NATIVE_NAV_LOADER_SHA_MISMATCH')
        NATIVE_LOADER.write_text(loader.replace(pins[0],desired))
    return {'code_sha256':digest,'asset':target.relative_to(ROOT).as_posix()}


def validate(write: bool = False) -> dict:
    if write:
        raise ValueError('LEGACY_NAV_GENERATION_RETIRED_USE_NATIVE_WRITE')
    native = native_asset(write=False)
    # A compatibility release is independently pinned. A native source update
    # must not regenerate the old MU release or silently change its identity.
    freeze = json.loads((ROOT / 'ops/destination-demand-ranking/legacy-navigation-freeze.json').read_text())
    if (freeze.get('contract') != 'mad4b.navigation.legacy-compatibility-freeze.v1'
        or freeze.get('component') != COMPONENT
        or freeze.get('state') != 'frozen-compatibility-source'
        or any(freeze.get(k) is not False for k in ('automatic_regeneration','runtime_migration_verified','deployment_authorized'))):
        raise ValueError('LEGACY_NAV_FREEZE_INVALID')
    files = freeze['files']
    if len(files) != 2 or LOADER_PATH not in files:
        raise ValueError('LEGACY_NAV_FREEZE_SCOPE_INVALID')
    expected = next(p for p in files if p != LOADER_PATH)
    digest = files[expected]
    if not re.fullmatch(r'[a-f0-9]{64}', digest) or expected != 'wp-content/mu-plugins/mad4b-navigation-lazy-listings/navigation.' + digest[:12] + '.js':
        raise ValueError('LEGACY_NAV_FREEZE_ASSET_INVALID')
    paths = [LOADER_PATH, expected]
    for path in paths:
        target = ROOT / path
        if not target.is_file() or target.is_symlink() or hashlib.sha256(target.read_bytes()).hexdigest() != files[path]:
            raise ValueError('LEGACY_NAV_FROZEN_SOURCE_DRIFT:' + path)
    src = LOADER.read_text()
    pins = re.findall(r"private const ASSET_SHA256 = '([a-f0-9]{64})';", src)
    if pins != [native['code_sha256']] or 'self::ASSET_SHA256' not in src or 'hash_equals($digest' not in src:
        raise ValueError('IMMUTABLE_LOADER_HASH_GUARD_ABSENT')
    catalog = json.loads(CATALOG.read_text())
    items = [x for x in catalog['components'] if x.get('id') == COMPONENT]
    if len(items) != 1 or expected not in items[0]['files']:
        raise ValueError('NAV_LEGACY_RELEASE_MEMBERSHIP_DRIFT')
    native_items = [x for x in catalog['components'] if x.get('id') == 'mad4b-platform-native-presentation-support']
    native_paths = [NATIVE_LOADER.relative_to(ROOT).as_posix(), native['asset']]
    if len(native_items) != 1 or not set(native_paths).issubset(native_items[0]['files']):
        raise ValueError('NAV_NATIVE_RELEASE_MEMBERSHIP_DRIFT')
    minifier = ROOT / 'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-static-js'
    stale = json.loads((minifier / 'manifest.json').read_text())
    if 'mad4b-navigation-lazy-listings' in stale['assets']:
        raise ValueError('STALE_NAV_MINIFIER_SOURCE_BINDING')
    for other in minifier.glob('navigation-listings.*.min.js'):
        raise ValueError('STALE_NAV_MINIFIED_ASSET:' + other.name)
    return {'code_sha256': digest, 'asset': expected, 'component': COMPONENT, 'release_paths': paths, 'native': native, 'legacy_frozen': True}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true', help='read-only verification (default)')
    parser.add_argument('--write', action='store_true', help='retired legacy generator; use --native-write')
    parser.add_argument('--native-check', action='store_true', help='verify the native package artifact only')
    parser.add_argument('--native-write', action='store_true', help='generate the native package artifact only')
    args = parser.parse_args()
    if sum((args.check,args.write,args.native_check,args.native_write))>1:
        parser.error('choose one build or verification mode')
    result = native_asset(write=args.native_write) if args.native_check or args.native_write else validate(write=args.write)
    print(json.dumps(result, ensure_ascii=False))
