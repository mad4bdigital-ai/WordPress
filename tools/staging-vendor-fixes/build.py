#!/usr/bin/env python3
"""Build review-only vendor repair candidates; never install or execute WordPress."""
import argparse
import hashlib
import json
import re
from pathlib import Path, PurePosixPath
import stat
import zipfile


CATALOG_PATH = Path(__file__).resolve().parents[2] / 'wp-content/plugins/mad4b-site-control-plane/config/managed-compatibility-solutions.json'

def sha(data):
    return hashlib.sha256(data).hexdigest()


def apply_pinned_recipes(entries, patches):
    # Validate all original entries before the first replacement in a shared file.
    for patch in patches:
        if sha(entries[patch['entry']]) != patch['input_entry_sha256']:
            raise ValueError('input source drift: ' + patch['entry'])
    for patch in patches:
        old, new = patch['old'].encode(), patch['new'].encode()
        if entries[patch['entry']].count(old) != 1:
            raise ValueError('patch anchor is not unique')
        entries[patch['entry']] = entries[patch['entry']].replace(old, new)
    return entries


def solution_catalog(recipes):
    """Stable MAD4B solution identities; vendor pins are applicability evidence only."""
    catalog = recipes.get('solutions')
    if not isinstance(catalog, dict) or not catalog:
        raise ValueError('managed solution catalog missing')
    used = set()
    for patch in recipes['patches']:
        sid = patch.get('solution_id')
        row = catalog.get(sid)
        if not isinstance(row, dict) or row.get('provider') != patch['plugin']:
            raise ValueError('unbound repair solution')
        used.add(sid)
    for sid, row in catalog.items():
        if (not re.fullmatch(r'[a-z0-9]+[.][a-z0-9-]+', sid)
                or row.get('owner') != 'mad4b' or type(row.get('revision')) is not int
                or row['revision'] < 1 or not row.get('behavior_contract')
                or row.get('preferred_delivery') not in ('wordpress_hook','managed_patch')
                or sid not in used):
            raise ValueError('invalid managed solution identity')
    return catalog


def implementation_profiles(source, recipes, plugin):
    """Derive exact known implementations from the original pinned bytes.

    Files shared by several solutions are classified by the subset of complete
    solution transformations, never by assuming every repair in a file applies.
    """
    path = Path(source) / (plugin + '.zip')
    raw = path.read_bytes()
    if sha(raw) != recipes['archives'][plugin]:
        raise ValueError('input archive drift: ' + plugin)
    grouped = {}
    for patch in recipes['patches']:
        if patch['plugin'] == plugin:
            grouped.setdefault(patch['entry'], []).append(patch)
    profiles = {}
    with zipfile.ZipFile(path) as archive:
        for entry, patches in sorted(grouped.items()):
            if archive.namelist().count(entry) != 1:
                raise ValueError('ambiguous archive entry')
            raw = archive.read(entry)
            ids = sorted({p['solution_id'] for p in patches})
            if len(ids) > 5:
                raise ValueError('shared solution variant budget exceeded')
            variants = {}
            for mask in range(1 << len(ids)):
                active = [sid for i, sid in enumerate(ids) if mask & (1 << i)]
                repaired = apply_pinned_recipes({entry:raw}, [p for p in patches if p['solution_id'] in active])
                digest = sha(repaired[entry])
                if digest in variants and variants[digest] != active:
                    raise ValueError('ambiguous solution implementation digest')
                variants[digest] = active
            relative = entry.removeprefix(plugin + '/')
            profiles[relative] = dict(sorted(variants.items()))
    return profiles


def verify_implementation_profiles(source, recipes, plugin):
    expected = implementation_profiles(source, recipes, plugin)
    if recipes.get('implementation_profiles', {}).get(plugin) != expected:
        raise ValueError('managed implementation profile drift: ' + plugin)
    return expected


def solution_review(recipes, plugin, rows):
    catalog = solution_catalog(recipes)
    result = []
    for sid, spec in sorted(catalog.items()):
        if spec['provider'] != plugin:
            continue
        paths = {p['entry'].removeprefix(plugin+'/') for p in recipes['patches'] if p['solution_id'] == sid}
        evidence = [r for r in rows if r['entry'] in paths]
        states = {r['state'] for r in evidence}
        if spec['preferred_delivery'] == 'wordpress_hook':
            state = 'qualify_central_hook_before_vendor_fallback'
        elif len(evidence) != len(paths) or states & {'observation_missing_or_invalid','different_source_review_required'}:
            state = 'verify_solution_behavior_on_changed_source'
        elif evidence and all(sid in (r.get('applied_solution_ids') or []) for r in evidence):
            state = 'managed_implementation_observed'
        else:
            state = 'existing_solution_applicable_candidate'
        result.append({'solution_id': sid, 'revision': spec['revision'], 'owner': spec['owner'],
                       'behavior_contract': spec['behavior_contract'], 'preferred_delivery': spec['preferred_delivery'],
                       'state': state, 'implementation_file_evidence': sorted(paths),
                       'solution_identity_depends_on_vendor_version': False,
                       'native_upstream_resolution_verified': False,
                       'retirement_allowed': False, 'runtime_acceptance_verified': False,
                       'execution_authorized': False})
    return result


def review_installed_files(source, recipes, plugin, observation):
    """Compare observed exact file digests, without assuming version parity or installing."""
    if recipes.get('contract') != 'mad4b.staging-vendor-repair-recipes.v1' or plugin not in recipes['archives']:
        raise ValueError('unknown pinned provider recipe')
    profiles = verify_implementation_profiles(source, recipes, plugin)
    path = Path(source) / (plugin + '.zip')
    raw = path.read_bytes()
    if sha(raw) != recipes['archives'][plugin]:
        raise ValueError('input archive drift: ' + plugin)
    patches = [p for p in recipes['patches'] if p['plugin'] == plugin]
    with zipfile.ZipFile(path) as archive:
        entries = {p['entry']: archive.read(p['entry']) for p in patches}
        if any(archive.namelist().count(name) != 1 for name in entries):
            raise ValueError('ambiguous archive entry')
    repaired = apply_pinned_recipes(dict(entries), patches)
    if not isinstance(observation, dict) or observation.get('plugin') != plugin:
        raise ValueError('installed observation provider mismatch')
    version = observation.get('version')
    digests = observation.get('files')
    if not isinstance(version, str) or not re.fullmatch(r'[A-Za-z0-9.+_-]{1,80}', version) or not isinstance(digests, dict):
        raise ValueError('invalid installed observation')
    rows = []
    for entry, original in sorted(entries.items()):
        relative = entry.removeprefix(plugin + '/')
        observed = digests.get(relative)
        before, after = sha(original), sha(repaired[entry])
        if not isinstance(observed, str) or not re.fullmatch(r'[a-f0-9]{64}', observed):
            state = 'observation_missing_or_invalid'
        elif observed == after:
            state = 'already_matches_central_repair'
        elif observed == before:
            state = 'exact_recipe_input_match'
        elif observed in profiles[relative]:
            state = 'known_partial_solution_variant'
        else:
            state = 'different_source_review_required'
        rows.append({'entry': relative, 'state': state,
                     'applied_solution_ids': profiles[relative].get(observed) if isinstance(observed,str) else None,
                     'observed_sha256': observed if isinstance(observed, str) and re.fullmatch(r'[a-f0-9]{64}', observed) else None,
                     'pinned_input_sha256': before, 'expected_repair_sha256': after,
                     'requires_version_specific_runtime_acceptance': state != 'already_matches_central_repair',
                     'execution_authorized': False})
    return {'contract': 'mad4b.vendor-installed-repair-review.v1', 'plugin': plugin,
            'observed_version': version, 'source_archive_sha256': sha(raw),
            'rows': rows, 'already_matches_count': sum(r['state']=='already_matches_central_repair' for r in rows),
            'exact_input_match_count': sum(r['state']=='exact_recipe_input_match' for r in rows),
            'unresolved_count': sum(r['state'] in ('observation_missing_or_invalid','different_source_review_required') for r in rows),
            'solutions': solution_review(recipes, plugin, rows),
            'observations_independently_verified': False, 'full_package_parity_verified': False,
            'read_only': True, 'authorizing': False, 'mutation_performed': False}


def selective_candidate(source, target_archive, output, recipes, plugin, requested):
    """Build a review-only overlay and rollback from an exact observed archive.

    Existing solutions are preserved, unknown bytes fail closed. No live paths,
    target credentials, release grants or plugin installation are accepted.
    """
    catalog=solution_catalog(recipes)
    requested=set(requested)
    if not requested or any(sid not in catalog or catalog[sid]['provider']!=plugin
                            or catalog[sid]['preferred_delivery']!='managed_patch' for sid in requested):
        raise ValueError('only declared managed patch solutions may be selected')
    profiles=verify_implementation_profiles(source,recipes,plugin)
    patches=[p for p in recipes['patches'] if p['plugin']==plugin]
    archive_path=Path(target_archive)
    if archive_path.stat().st_size>512*1024*1024:
        raise ValueError('target archive budget exceeded')
    snapshot=archive_path.read_bytes()
    import io
    with zipfile.ZipFile(io.BytesIO(snapshot)) as z:
        infos=z.infolist();names=[i.filename for i in infos]
        if len(names)!=len(set(names)) or len(names)>25000 or sum(i.file_size for i in infos)>512*1024*1024:
            raise ValueError('target archive invalid or oversized')
        for item in infos:
            path=PurePosixPath(item.filename)
            if path.is_absolute() or '..' in path.parts or '\\' in item.filename or stat.S_ISLNK(item.external_attr>>16):
                raise ValueError('unsafe target archive entry')
        headers=[n for n in names if n in (plugin+'.php',plugin+'/'+plugin+'.php')]
        if len(headers)!=1:raise ValueError('exact target provider header required')
        header=z.getinfo(headers[0])
        if header.file_size>4194304 or (header.external_attr>>16)&0o170000 not in (0,0o100000):
            raise ValueError('invalid provider header')
        versions=re.findall(rb'^\s*\*?\s*Version:\s*([^\s]+)',z.read(header)[:8192],re.M|re.I)
        if len(versions)!=1 or not re.fullmatch(rb'[A-Za-z0-9.+_-]{1,80}',versions[0]):
            raise ValueError('exact target version required')
        changes=[];payload={};rollback={}
        source_snapshot=(Path(source)/(plugin+'.zip')).read_bytes()
        if sha(source_snapshot)!=recipes['archives'][plugin]:
            raise ValueError('input archive drift: '+plugin)
        with zipfile.ZipFile(io.BytesIO(source_snapshot)) as original:
            for entry in sorted({p['entry'] for p in patches if p['solution_id'] in requested}):
                relative=entry.removeprefix(plugin+'/')
                matches=[n for n in names if n in (relative,plugin+'/'+relative)]
                if len(matches)!=1:raise ValueError('target file missing or ambiguous: '+relative)
                info=z.getinfo(matches[0])
                if info.file_size>4194304 or (info.external_attr>>16)&0o170000 not in (0,0o100000):
                    raise ValueError('target not bounded regular file')
                before=z.read(info);digest=sha(before)
                variants=profiles[relative]
                if digest not in variants:raise ValueError('unreviewed target implementation: '+relative)
                present=set(variants[digest])
                local=[p for p in patches if p['entry']==entry]
                desired=present|{p['solution_id'] for p in local if p['solution_id'] in requested}
                rebuilt=apply_pinned_recipes({entry:original.read(entry)},[p for p in local if p['solution_id'] in desired])[entry]
                if variants.get(sha(rebuilt))!=sorted(desired):raise ValueError('output implementation mismatch')
                if before==rebuilt:continue
                payload[relative]=rebuilt;rollback[relative]=before
                changes.append({'path':relative,'before_sha256':digest,'after_sha256':sha(rebuilt),
                                'preserved_solution_ids':sorted(present),'added_solution_ids':sorted(desired-present)})
    # Only reviewed relative paths from the central catalog enter these bundles.
    output=Path(output)
    if output.exists():raise ValueError('selective output must be a new directory')
    output.mkdir(parents=True)
    def emit(name,files):
        path=output/name
        with zipfile.ZipFile(path,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
            for rel,data in sorted(files.items()):
                info=zipfile.ZipInfo(plugin+'/'+rel,date_time=(2026,10,19,0,0,0))
                info.compress_type=zipfile.ZIP_DEFLATED;info.external_attr=0o100644<<16
                z.writestr(info,data)
        return sha(path.read_bytes())
    manifest={'contract':'mad4b.managed-solution-selective-candidate.v1','provider':plugin,
              'observed_archive_sha256':sha(snapshot),'observed_version':versions[0].decode('ascii'),
              'requested_solution_ids':sorted(requested),'files':changes,'changed_count':len(changes),
              'overlay_sha256':emit('overlay.zip',payload),'rollback_sha256':emit('rollback.zip',rollback),
              'catalog_sha256':sha(CATALOG_PATH.read_bytes()),'site_identity_verified':False,
              'runtime_acceptance_verified':False,'execution_authorized':False,'installed':False}
    (output/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
    return manifest


def build(source, output, recipes, *, native_solution_ids=()):
    if recipes.get('contract') != 'mad4b.staging-vendor-repair-recipes.v1':
        raise ValueError('unknown repair recipe contract')
    catalog = solution_catalog(recipes)
    selected = set(native_solution_ids)
    for sid in selected:
        if sid not in catalog or catalog[sid]['preferred_delivery'] != 'wordpress_hook':
            raise ValueError('native delivery not declared: ' + sid)
    output = Path(output)
    if output.exists() and any(output.iterdir()):
        raise ValueError('output directory must be empty')
    pending = []
    for plugin, archive_pin in sorted(recipes['archives'].items()):
        verify_implementation_profiles(source, recipes, plugin)
        path = Path(source) / (plugin + '.zip')
        if sha(path.read_bytes()) != archive_pin:
            raise ValueError('input archive drift: ' + plugin)
        with zipfile.ZipFile(path) as archive:
            infos = archive.infolist()
            if len(infos) > 25000 or sum(i.file_size for i in infos) > 512 * 1024 * 1024:
                raise ValueError('archive budget exceeded')
            names = [i.filename for i in infos]
            if len(set(names)) != len(names):
                raise ValueError('duplicate archive entry')
            for item in infos:
                name = PurePosixPath(item.filename)
                if name.is_absolute() or '..' in name.parts or '\\' in item.filename:
                    raise ValueError('unsafe archive path')
                if stat.S_ISLNK(item.external_attr >> 16):
                    raise ValueError('symlink in archive')
            entries = {i.filename: archive.read(i) for i in infos if not i.is_dir()}
        patches = [p for p in recipes['patches'] if p['plugin'] == plugin and p['solution_id'] not in selected]
        entries = apply_pinned_recipes(entries, patches)
        # Both rootless vendor bundles and ordinary WP bundles are present in the repo.
        prefix = '' if plugin + '/' + plugin + '.php' in entries else plugin + '/'
        if not prefix and plugin + '/' + plugin + '.php' not in entries:
            raise ValueError('plugin header absent')
        if prefix and plugin + '.php' not in entries:
            raise ValueError('plugin header absent')
        header_name = plugin + '/' + plugin + '.php' if not prefix else plugin + '.php'
        versions = re.findall(rb'^\s*\*?\s*Version:\s*([^\s]+)', entries[header_name][:8192], re.M | re.I)
        if len(versions) != 1 or not re.fullmatch(rb'[A-Za-z0-9.+_-]{1,80}', versions[0]):
            raise ValueError('exact plugin version unavailable: ' + plugin)
        pending.append((plugin, entries, prefix, patches, archive_pin, versions[0].decode('ascii')))
    output.mkdir(parents=True, exist_ok=True)
    manifest = {'contract': 'mad4b.staging-vendor-repair-candidates.v1',
                'installed': False, 'production_promotion_granted': False, 'plugins': []}
    if selected:
        manifest['native_solution_dependencies'] = [
            {'solution_id': sid, 'revision': catalog[sid]['revision'], 'provider': catalog[sid]['provider'],
             'hook': catalog[sid]['native_hook'], 'callback': catalog[sid]['native_callback'],
             'target_runtime_acceptance_required': True, 'installed': False}
            for sid in sorted(selected)]
    for plugin, entries, prefix, patches, archive_pin, version in pending:
        target = output / (plugin + '-mad4b-runtime-fix.zip')
        with zipfile.ZipFile(target, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
            for name, data in sorted(entries.items()):
                info = zipfile.ZipInfo(prefix + name, date_time=(2026, 10, 19, 0, 0, 0))
                info.compress_type = zipfile.ZIP_DEFLATED
                info.external_attr = 0o100644 << 16
                archive.writestr(info, data)
        manifest['plugins'].append({'plugin': plugin, 'input_archive_sha256': archive_pin,
            'plugin_file': plugin + '/' + plugin + '.php', 'input_plugin_version': version,
            'installed_version_verified': False, 'installed_source_digest_match_required': True,
            'candidate_archive_sha256': sha(target.read_bytes()), 'archive': target.name,
            'modified_entries': [{'path': prefix + name,
                'before_sha256': next(p['input_entry_sha256'] for p in patches if p['entry'] == name),
                'after_sha256': sha(entries[name])} for name in sorted({p['entry'] for p in patches})]})
    (output / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
    return manifest


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', required=True)
    parser.add_argument('--output')
    parser.add_argument('--selective-archive', help='Reviewed target snapshot archive, never a live directory')
    parser.add_argument('--select-solution', action='append', default=[])
    parser.add_argument('--implementation-profiles', action='store_true', help='Emit derived implementation profiles for review')
    parser.add_argument('--review-installed', help='Read-only JSON observation file')
    parser.add_argument('--plugin', help='Exact recipe provider for installed review')
    parser.add_argument('--native-solution', action='append', default=[], help='Review-only package build selecting a centrally delivered hook; requires target acceptance')
    args = parser.parse_args()
    config = json.loads(CATALOG_PATH.read_text())
    if args.selective_archive or args.select_solution:
        if not args.selective_archive or not args.select_solution or not args.plugin or not args.output or args.review_installed or args.implementation_profiles or args.native_solution:
            parser.error('selective build requires archive, solution, plugin and output only')
        print(json.dumps(selective_candidate(args.source,args.selective_archive,args.output,config,args.plugin,args.select_solution),indent=2))
    elif args.implementation_profiles:
        if args.output or args.review_installed or args.plugin or args.native_solution:
            parser.error('implementation profile generation takes only --source')
        print(json.dumps({plugin:implementation_profiles(args.source,config,plugin) for plugin in sorted(config['archives'])},indent=2))
    elif args.review_installed:
        if not args.plugin or args.output or args.native_solution:
            parser.error('installed review requires --plugin and no --output')
        print(json.dumps(review_installed_files(args.source, config, args.plugin, json.loads(Path(args.review_installed).read_text())), indent=2))
    else:
        if not args.output or args.plugin:
            parser.error('build requires --output')
        print(json.dumps(build(args.source, args.output, config, native_solution_ids=args.native_solution), indent=2))
