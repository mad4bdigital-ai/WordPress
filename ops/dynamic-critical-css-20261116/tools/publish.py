#!/usr/bin/env python3
"""Promote evidence-backed mobile CSS variants. No CSS generated at request time."""
import fcntl
import hashlib
import json
import os
import re
import pathlib
import stat
import sys
import tempfile
from datetime import datetime, timezone

ROOT = pathlib.Path(os.environ.get('MAD4B_WP_CONTENT', '/var/www/html/wp-content'))
OUT = pathlib.Path(os.environ.get('MAD4B_OUTPUT', '/out'))
EPOCH = int(os.environ.get('MAD4B_CSS_EPOCH', '-1'))
DRY_RUN = os.environ.get('MAD4B_DRY_RUN', '1') != '0'
# This is an independent last-moment production/staging publication gate,
# in addition to the runner's load check before Chromium QA. A run started
# earlier can encounter fresh CPU saturation just before commit. Never
# publish proof measured while the VPS is visibly resource-contended.
if not DRY_RUN:
    cores=os.cpu_count() or 1
    load=os.getloadavg()[0]
    if load>max(4.0,cores*1.75):
        raise SystemExit('HOLD_HIGH_VPS_LOAD_AT_PUBLISH:'+str(round(load,2)))
SHA = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
assert EPOCH >= 0, 'CSS epoch must be supplied by WordPress'
assert ROOT.is_dir() and OUT.is_dir()
candidates = json.loads((OUT/'candidates.json').read_text())
qa = json.loads((OUT/'verification.json').read_text())
# Experimental and desktop evidence is never eligible for this mobile publisher.
# Enforce the scope before subset selection, independently of Python asserts.
if (candidates.get('contract') != 'mad4b.mobile-critical.candidates.v1'
    or qa.get('contract') != 'mad4b.mobile-critical.qa.v1'
    or candidates.get('device', 'mobile') != 'mobile'
    or qa.get('device', 'mobile') != 'mobile'
    or 'viewport_plan' in candidates or 'viewport_plan' in qa
    or candidates.get('publish_eligible', True) is not True
    or qa.get('publish_eligible', True) is not True):
    raise SystemExit('CCSS_NONPUBLISHABLE_EVIDENCE_SCOPE')
# The adaptive v2 runtime allows independent locale admission. Never
# publish a failed language just because its neighbor passed: accept only
# candidate SHA records from a separate, complete, viewport-strict report.
# Leave the original captured manifest and full QA evidence untouched.
admitted_file = os.environ.get('MAD4B_CSS_ADMITTED_CANDIDATES', '')
if admitted_file:
    if admitted_file != 'admitted-candidates.json':
        raise SystemExit('ADMITTED_CANDIDATES_FILENAME_DENIED')
    admission = json.loads((OUT/'locale-admission.json').read_text())
    subset = json.loads((OUT/admitted_file).read_text())
    if (admission.get('contract') != 'mad4b.mobile-critical.locale-admission.v1'
        or admission.get('site') != 'source'
        or subset.get('contract') != candidates.get('contract')
        or subset.get('host') != candidates.get('host')
        or subset.get('errors')
        or not admission.get('accepted')
        or len(admission['accepted']) != len(subset.get('candidates', []))):
        raise SystemExit('ADMITTED_SUBSET_CONTRACT_DENIED')
    original = {x['lang']:x for x in candidates['candidates']}
    accepted = set(admission['accepted'])
    if (len(original) != len(candidates['candidates'])
        or accepted != {x['lang'] for x in subset['candidates']}
        or len(accepted) != len(subset['candidates'])
        or any(original.get(x['lang']) != x for x in subset['candidates'])
        or any(qa.get('gates',{}).get(lang,{}).get('decision') != 'passed_evidence'
               for lang in accepted)):
        raise SystemExit('ADMITTED_SUBSET_SOURCE_OR_QA_DENIED')
    candidates = subset
assert qa['contract'] == 'mad4b.mobile-critical.qa.v1'
assert candidates['contract'] == 'mad4b.mobile-critical.candidates.v1'
host = candidates['host']
assert re.fullmatch(r'[a-z0-9][a-z0-9.-]{3,180}',host), 'Invalid company host'
assert os.environ.get('MAD4B_TARGET_HOST','') == host, 'Host identity required'
storage = ROOT/'mad4b-critical-css-v1'
target = storage/'manifest.json'
def manifest_bytes():
    if storage.is_symlink() or target.is_symlink():
        raise SystemExit('MANIFEST_SYMLINK_DENIED')
    return target.read_bytes() if target.exists() else None


original_manifest = manifest_bytes()
old = json.loads(original_manifest) if original_manifest is not None else {}
assert old.get('site',host)==host, 'Cross-site manifest forbidden'


def sync_dir(directory):
    fd = os.open(directory, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def stage_file(directory, payload, mode, owner=None):
    fd, temporary = tempfile.mkstemp(prefix='.critical-css-', dir=directory)
    path = pathlib.Path(temporary)
    try:
        with os.fdopen(fd, 'wb') as stream:
            stream.write(payload)
            if owner is not None:
                os.fchown(stream.fileno(), owner.st_uid, owner.st_gid)
            os.fchmod(stream.fileno(), mode)
            stream.flush()
            os.fsync(stream.fileno())
        return path
    except BaseException:
        path.unlink(missing_ok=True)
        raise


def ensure_public_directory(directory):
    if directory.is_symlink():
        raise SystemExit('ASSET_DIRECTORY_SYMLINK_DENIED')
    try:
        directory.mkdir()
    except FileExistsError:
        if not directory.is_dir():
            raise
    else:
        # The worker runs with umask 077. Nginx must be able to traverse
        # the retention directory when the optimizer removes its copy.
        directory.chmod(0o755)
        sync_dir(directory.parent)


def immutable_asset(destination, payload):
    if destination.is_symlink() or (destination.exists() and not destination.is_file()):
        raise SystemExit('ASSET_PATH_DENIED:'+destination.name)
    if not destination.exists():
        temporary = stage_file(destination.parent, payload, 0o644)
        try:
            # Link without replacing an existing file, including a competing
            # publication or a file already serving older HTML.
            try:
                os.link(temporary, destination)
            except FileExistsError:
                pass
        finally:
            temporary.unlink()
    if (destination.is_symlink() or destination.read_bytes() != payload
            or not destination.stat().st_mode & stat.S_IROTH):
        raise SystemExit('ASSET_CONFLICT_OR_UNREADABLE:'+destination.name)
    sync_dir(destination.parent)


def commit_manifest(data, items):
    ensure_public_directory(storage)
    lock = os.open(storage/'.manifest-publish.lock',
                   os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW | os.O_NONBLOCK, 0o600)
    with os.fdopen(lock, 'rb') as stream:
        if not stat.S_ISREG(os.fstat(stream.fileno()).st_mode):
            raise SystemExit('MANIFEST_LOCK_NOT_REGULAR')
        fcntl.flock(stream, fcntl.LOCK_EX)
        if manifest_bytes() != original_manifest:
            raise SystemExit('CONCURRENT_MANIFEST_CHANGE')
        if os.environ.get('MAD4B_CSS_NATIVE_V1_COMPAT','0')!='1':verify_home_consumer_revision()

        litespeed = ROOT/'litespeed'
        if litespeed.is_symlink():
            raise SystemExit('LITESPEED_DIRECTORY_SYMLINK_DENIED')
        retention = litespeed/'.mad4b-asset-retention'
        ensure_public_directory(retention)
        ensure_public_directory(retention/'css')
        source_bundles = []
        for item in items:
            css_name = item['css_file']
            critical_name = item['critical_file']
            if not re.fullmatch(r'[a-f0-9]{32}[.]css', css_name) or not re.fullmatch(r'[a-f0-9]{64}[.]css', critical_name):
                raise SystemExit('ASSET_NAME_DENIED')
            source = litespeed/'css'/css_name
            critical = OUT/critical_name
            if source.parent.is_symlink() or source.is_symlink() or critical.is_symlink():
                raise SystemExit('ASSET_SYMLINK_DENIED')
            bundle, fragment = source.read_bytes(), critical.read_bytes()
            if hashlib.sha256(bundle).hexdigest() != item['source_sha'] or hashlib.sha256(fragment).hexdigest() != item['critical_sha']:
                raise SystemExit('ASSET_SOURCE_CHANGED_BEFORE_COMMIT')
            immutable_asset(retention/'css'/css_name, bundle)
            immutable_asset(storage/critical_name, fragment)
            source_bundles.append((source, item['source_sha']))

        owner = target.stat() if original_manifest is not None else None
        if owner is not None:
            (OUT/'manifest-before-promotion.json').write_bytes(original_manifest)
        temporary = stage_file(storage, data, stat.S_IMODE(owner.st_mode) if owner else 0o644, owner)
        try:
            if manifest_bytes() != original_manifest:
                raise SystemExit('CONCURRENT_MANIFEST_CHANGE')
            if any(source.is_symlink() or SHA(source) != digest for source, digest in source_bundles):
                raise SystemExit('SOURCE_CSS_CHANGED_BEFORE_COMMIT')
            if os.environ.get('MAD4B_CSS_NATIVE_V1_COMPAT','0')!='1':verify_home_consumer_revision()
            os.replace(temporary, target)
            sync_dir(storage)
            if manifest_bytes() != data:
                raise SystemExit('POST_PUBLISH_MANIFEST_CAS_FAILURE')
        finally:
            temporary.unlink(missing_ok=True)
# Native preservation path for installed legacy v1 consumers.
# Adaptive v1 evidence is separate from the v2 publication format.
def publish_installed_legacy_v1() -> None:
    def deny(reason):
        raise SystemExit('LEGACY_V1_PUBLISH_DENIED:'+reason)
    if not target.is_file() or target.is_symlink() or not storage.is_dir() or storage.is_symlink():
        deny('MANIFEST_OR_STORAGE_UNAVAILABLE')
    if old.get('version')!=1 or old.get('site')!=host or not isinstance(old.get('entries'),dict):
        deny('NOT_AN_ENROLLED_V1_MANIFEST')
    consumer = ROOT/'mu-plugins/415-mad4b-critical-css-orchestrator.php'
    expected = os.environ.get('MAD4B_CSS_LEGACY_CONSUMER_SHA256','')
    if not re.fullmatch(r'[a-f0-9]{64}',expected) or not consumer.is_file() or consumer.is_symlink():
        deny('EXACT_NATIVE_CONSUMER_REQUIRED')
    if SHA(consumer)!=expected:
        deny('NATIVE_CONSUMER_DRIFT')
    code=consumer.read_text()
    legacy = ("($decoded['version'] ?? null) !== 1" in code
              and 'media="print" fetchpriority="low"' in code)
    dual_version = (
        expected == '75e305345f46af0ec4dbed36f40def63626108de85f938238853b27674c11794'
        and all(marker in code for marker in (
            "!in_array($decoded['version']??null,[1,2],true)",
            "(int)($manifest['version']??0)===1",
            "$meta['css_fetch_priority']??'low'",
            "($meta['css_full_preload']??false)===true",
        ))
    )
    if not (legacy or dual_version):
        deny('CONSUMER_NOT_PROVEN_V1_LOW_NO_PRELOAD')
    adaptive=os.environ.get('MAD4B_CSS_LEGACY_ADAPTIVE','0')=='1'
    cap=0
    widths={320,390,414,768}
    if adaptive:
        if not dual_version or host!='wayfatours.com':
            deny('NATIVE_ADAPTIVE_V1_CONSUMER_REQUIRED')
        before=json.loads((OUT/'site.json').read_text())
        after=json.loads((OUT/'site-after.json').read_text())
        cap=before.get('native_breakpoint')
        if (before.get('contract')!='mad4b.critical-css.site-source.v1'
            or before.get('environment')!='production'
            or type(cap) is not int or not 480<=cap<=1100
            or not re.fullmatch(r'[a-f0-9]{64}',str(before.get('breakpoint_digest','')))
            or before.get('css_epoch')!=EPOCH
            or any(before.get(key)!=after.get(key) for key in (
                'native_breakpoint','breakpoint_digest','css_epoch','critical_css_dirty_generation'))
            or any(state.get('site_host')!=host or state.get('critical_css')!='on'
                   for state in (before,after))):
            deny('NATIVE_BREAKPOINT_SOURCE_DRIFT')
        widths.update({cap,cap+1})
        qual_file=OUT/'qualification.json'
        qualification=json.loads(qual_file.read_text())
        qualification_sha=SHA(qual_file)
        if (qualification.get('contract')!='mad4b.ccss.qualification.v1'
            or qualification.get('status')!='qualified'
            or qualification.get('host')!=host or qualification.get('device')!='mobile'
            or qualification.get('candidates_sha256')!=SHA(OUT/'candidates.json')
            or qa.get('qualification_sha256')!=qualification_sha):
            deny('ADAPTIVE_QA_QUALIFICATION_DRIFT')
    if (not isinstance(qa.get('tested'),int)
        or qa['tested'] < (len(widths) if adaptive else 8)
        or not isinstance(qa.get('results'),list)
        or any(not isinstance(row,dict) or row.get('pass') is not True
               for row in qa['results'])):
        deny('QA_UNCERTIFIED')
    rows=[]
    for item in candidates['candidates']:
        if not isinstance(item,dict):
            deny('INVALID_CANDIDATE')
        lang=item.get('lang')
        route=item.get('route')
        if not isinstance(lang,str) or not re.fullmatch(r'[a-z]{2}',lang):
            deny('INVALID_LOCALE')
        if not isinstance(route,str) or not re.fullmatch(r'/(?:[a-z]{2}/)?',route):
            deny('NOT_A_LANGUAGE_HOMEPAGE')
        if route!='/' and route!='/' + lang + '/':
            deny('ROUTE_LOCALE_MISMATCH')
        gate=qa.get('gates',{}).get(lang,{})
        if (not isinstance(gate,dict)
            or gate.get('decision')!='passed_evidence'
            or not widths.issubset(set(gate.get('widths',[])))
            or gate.get('cssPriority')!='low'
            or gate.get('fullCssPreload') is not False
            or (gate.get('adaptiveMaxWidth',0) or 0)!=cap
            or (adaptive and (set(gate['widths'])!=widths or len(gate['widths'])!=len(widths)
                              or gate.get('qualification_sha256')!=qualification_sha))
            or gate.get('hero900') is not False
            or gate.get('deferCity') is not False):
            deny('LEGACY_V1_QA_STRATEGY_MISMATCH:'+lang)
        observed=[x for x in qa['results'] if x.get('lang')==lang]
        if (len(observed) < len(widths)
            or not widths.issubset({x.get('width') for x in observed})
            or (adaptive and len(observed)!=len(widths))
            or any(x.get('pass') is not True for x in observed)):
            deny('LOCALE_EVIDENCE_INCOMPLETE:'+lang)
        original_css = ROOT/'litespeed/css'/item['css_file']
        critical_css = OUT/item['critical_file']
        if (original_css.is_symlink() or not original_css.is_file()
            or original_css.stat().st_size!=item['source_bytes']
            or SHA(original_css)!=item['source_sha']):
            deny('LIVE_CSS_SOURCE_DRIFT:'+lang)
        if (critical_css.is_symlink() or not critical_css.is_file()
            or critical_css.stat().st_size!=item['critical_bytes']
            or not 16000 <= critical_css.stat().st_size <= 1048576
            or SHA(critical_css)!=item['critical_sha']
            or b'</style' in critical_css.read_bytes().lower()):
            deny('CRITICAL_CSS_ASSET_DRIFT:'+lang)
        if item['source_sha'] in old['entries']:
            previous=old['entries'][item['source_sha']]
            if (not adaptive or previous.get('languages')!=[lang]
                or previous.get('devices')!=['mobile']
                or previous.get('source_css_bytes')!=item['source_bytes']
                or previous.get('css_critical_mobile_breakpoint') in (None,cap)):
                deny('EXISTING_V1_ENTRY_MUST_NOT_BE_OVERWRITTEN:'+lang)
        rows.append((lang,item,critical_css))
    if (not rows or len(rows)!=len({lang for lang,_,_ in rows})
        or len(rows)!=len({item['source_sha'] for _,item,_ in rows})):
        deny('LOCALE_OR_SOURCE_COLLISION')
    if adaptive and qa['tested']!=len(qa['results']):
        deny('ADAPTIVE_QA_COUNT_MISMATCH')
    manifest={**old,'entries':dict(old['entries'])}
    for lang,item,_ in rows:
        manifest['entries'][item['source_sha']]={
            'file':item['critical_file'],
            'critical_sha':item['critical_sha'],
            'source_css_bytes':item['source_bytes'],
            'critical_bytes':item['critical_bytes'],
            'gate_status':'pass',
            'languages':[lang],
            'devices':['mobile'],
            'coverage':'original-v1-renderer-exact-low-no-preload',
            'qa_evidence':'mad4b.mobile-critical.qa.v1',
            'qa_evidence_sha256':SHA(OUT/'verification.json'),
            'evidence_verified_utc':datetime.now(timezone.utc).isoformat(),
            'gate_viewports':sorted(widths),
            'original313_signed':False,
            **({
                'css_critical_mobile_breakpoint':cap,
                'css_fetch_priority':'low',
                'css_full_preload':False,
                'breakpoint_digest':before['breakpoint_digest'],
                'qualification_sha256':qualification_sha,
            } if adaptive else {}),
        }
    data=(json.dumps(manifest,indent=2)+'\n').encode()
    if len(data) > (65536 if dual_version else 32768):
        deny('V1_MANIFEST_EXCEEDS_CONSUMER_LIMIT')
    original_sha=hashlib.sha256(original_manifest).hexdigest()
    status={'contract':'mad4b.mobile-critical-promotion.v1','host':host,
            'format':'v1-native-consumer','epoch':EPOCH,'dry_run':DRY_RUN,
            'promoted':[{'language':lang,'route':item['route'],
                         'css_sha':item['source_sha'],'critical_sha':item['critical_sha']}
                        for lang,item,_ in rows],
            'holds':[],'manifest_entries':len(manifest['entries']),
            'native_consumer_sha256':expected,
            'manifest_before_sha256':original_sha,
            **({'critical_cap_px':cap,'qa_viewports':sorted(widths)} if adaptive else {}),
            'original313_grant_issued':False}
    if not DRY_RUN:
        commit_manifest(data, [item for _, item, _ in rows])
    (OUT/'promotion-readback.json').write_text(json.dumps(status,indent=2)+'\n')
    print(json.dumps(status,ensure_ascii=False))

if os.environ.get('MAD4B_CSS_NATIVE_V1_COMPAT','0') == '1':
    if admitted_file:
        raise SystemExit('LEGACY_V1_SUBSET_PUBLICATION_FORBIDDEN')
    publish_installed_legacy_v1()
    raise SystemExit(0)

# The published CSS manifest is a runtime data format, not an authorization
# to upgrade PHP. Refuse v2 until the actual installed consumer implements its
# route/locale/Elementor/CSS-epoch verifier. This checks compatibility only;
# independently signed Original313 remains necessary for any PHP code release.
consumer=ROOT/'mu-plugins/415-mad4b-critical-css-orchestrator.php'
if not consumer.is_file() or consumer.is_symlink():
    raise SystemExit('V2_RUNTIME_CONSUMER_MISSING')
# Independently bind the V2 publisher to the same merged Source identity.
# Source bytes alone do not confer authorization or substitute browser QA.
expected=os.environ.get('MAD4B_CSS_ADAPTIVE_CONSUMER_SHA256','')
source_home_releases={
    '75e305345f46af0ec4dbed36f40def63626108de85f938238853b27674c11794',
    '9e53aec2c3e4ae61c695401db944ef33b18b031dc5f5b8be928be923460edf0a',
}
if host!='tours.dev.mad4b.com' or expected not in source_home_releases or SHA(consumer)!=expected:
    raise SystemExit('V2_HOME_CONSUMER_SOURCE_DRIFT')
def verify_home_consumer_revision():
    if consumer.is_symlink() or not consumer.is_file() or SHA(consumer)!=expected:
        raise SystemExit('V2_HOME_CONSUMER_SOURCE_DRIFT')
    for path in (OUT/'site.json',OUT/'site-after.json'):
        if path.is_symlink() or not path.is_file():raise SystemExit('V2_HOME_CONSUMER_OBSERVATION_MISSING')
        snapshot=json.loads(path.read_text())
        if (snapshot.get('site_host')!=host or snapshot.get('environment')!='staging'
            or snapshot.get('css_epoch')!=EPOCH or snapshot.get('home_consumer_sha')!=expected):
            raise SystemExit('V2_HOME_CONSUMER_OBSERVATION_DRIFT')
verify_home_consumer_revision()
consumer_source=consumer.read_text()
if ("private static function verified_variant(" not in consumer_source
    or "mad4b.mobile-critical-css.v2" not in consumer_source
    or "elementor_doc_fingerprint" not in consumer_source):
    raise SystemExit('V2_RUNTIME_CONSUMER_NOT_ENROLLED')

# Optional graph-bound manifest migration. Reuse the canonical route
# certificate validator; never synthesize an observation from a candidate.
import importlib.util
before_path=OUT/'site.json';after_path=OUT/'site-after.json'
def home_graph_binding(item):
    def read_state(path):
        if not path.exists():return {}
        if path.is_symlink() or not path.is_file():raise ValueError('invalid-home-graph-source')
        return json.loads(path.read_text())
    before=read_state(before_path);after=read_state(after_path)
    lang=item['lang'];left=before.get('home_route_graph',{}).get(lang);right=after.get('home_route_graph',{}).get(lang)
    if left is None and right is None:return None
    if ('route_graph_matches' not in consumer_source
        or before.get('site_host')!=host or after.get('site_host')!=host
        or before.get('environment')!=after.get('environment')
        or before.get('css_epoch')!=EPOCH or after.get('css_epoch')!=EPOCH):
        raise ValueError('home-graph-runtime-or-source-drift')
    spec=importlib.util.spec_from_file_location('route_graph_contract',pathlib.Path(__file__).resolve().parent.parent/'public-route-certificate.py')
    mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
    return mod.route_graph_binding(dict(before,route_graph_before=left,route_graph_after=right),
                                   {'path':item['route'],'language':lang})

manifest = {'version':2, 'contract':'mad4b.mobile-critical-css.v2',
            'site':host, 'updated_utc':datetime.now(timezone.utc).isoformat(),
            'entries':{}}
# Keep only verified v2 entries for this same site and current CSS epoch.
if old.get('version') == 2 and old.get('contract') == manifest['contract']:
    for k,v in old.get('entries',{}).items():
        variants={vkey: row for vkey,row in (v.get('variants') or {}).items()
                  if row.get('gate_status')=='pass' and row.get('css_epoch')==EPOCH}
        if variants:manifest['entries'][k]={**v,'variants':variants}
promoted=[]
holds=[]
for item in candidates['candidates']:
    gate=qa.get('gates',{}).get(item['lang'],{})
    if gate.get('decision') != 'passed_evidence' or not {320,390,414,768}.issubset(set(gate.get('widths',[]))):
        holds.append({'language':item['lang'],'reason':'QA_'+gate.get('decision','missing')+'_or_incomplete_viewports'})
        continue
    # Adaptive QA is not a runtime release grant. The current certified
    # consumer has no media-breakpoint contract, so a seemingly passing
    # adaptive test must never become a regular all-width CSS manifest.
    # Remove this HOLD only after a separately reviewed native runtime
    # version and original admission prove that exact adaptive capability.
    adaptive=gate.get('adaptiveMaxWidth',0) or 0
    native_breakpoint=None
    if adaptive:
        # Existing 767px certificate remains fully backward-compatible.
        # If LCP fails near Elementor's mobile edge, a separately measured
        # 599px critical cap may be enrolled WITHOUT changing Elementor's
        # actual 767px responsive breakpoint, and only if the new first-party
        # native verifier and full seven-viewport proof are installed.
        expected=os.environ.get('MAD4B_CSS_ADAPTIVE_CONSUMER_SHA256','')
        widths=gate.get('widths',[])
        measured={r.get('width'):r for r in qa['results']
                  if r.get('lang')==item['lang']}
        required={320,390,414,767,768}
        if adaptive==599:
            state_path=OUT/'site.json'
            state=json.loads(state_path.read_text()) if state_path.is_file() else {}
            native_breakpoint=state.get('native_breakpoint')
            required={320,390,414,599,600,767,768}
            native_enrolled=(state.get('contract')=='mad4b.critical-css.site-source.v1'
                and state.get('site_host')==host
                and state.get('environment')=='staging'
                and state.get('css_epoch')==EPOCH
                and native_breakpoint==767
                and all(x in consumer_source for x in [
                    'adaptive_width_proven(',
                    'verifiedSubMobileCap',
                    'native_mobile_breakpoint()']))
        else:
            native_enrolled=(adaptive==767)
        if (not native_enrolled
            or not re.fullmatch(r'[a-f0-9]{64}',expected)
            or SHA(consumer)!=expected
            or not all(x in consumer_source for x in [
                'css_critical_mobile_breakpoint',
                'adaptive_mobile_breakpoint_px',
                'native_mobile_breakpoint()'
            ])
            or not isinstance(widths,list)
            or set(widths)!=required or len(widths)!=len(required)
            or set(measured)!=required or len(measured)!=len(required)
            or any(r.get('pass') is not True for r in measured.values())):
            holds.append({'language':item['lang'],
                          'reason':'ADAPTIVE_RUNTIME_OR_FULL_BREAKPOINT_PROOF_MISSING'})
            continue
    requires_hero = bool(gate.get('hero900',False))
    requires_city_deferred = bool(gate.get('deferCity',False))
    required_hero_path = os.environ.get('MAD4B_REQUIRED_HERO_PATH','') if requires_hero else ''
    if requires_hero:
        if not re.fullmatch(r'/wp-content/uploads/[a-zA-Z0-9/_~.%-]+[.]webp',required_hero_path):
            holds.append({'language':item['lang'],'reason':'HERO_POLICY_PATH_MISSING'})
            continue
        poster = ROOT/required_hero_path.removeprefix('/wp-content/')
        if not poster.is_file() or poster.is_symlink():
            holds.append({'language':item['lang'],'reason':'HERO_POSTER_ASSET_NOT_PRESENT'})
            continue
    if gate.get('fullCssPreload') is not True or gate.get('cssPriority') != 'high':
        holds.append({'language':item['lang'],'reason':'UNSUPPORTED_SOURCE_CSS_PRELOAD_STRATEGY'})
        continue
    cssfile = ROOT/'litespeed/css'/item['css_file']
    crit = OUT/item['critical_file']
    if cssfile.is_symlink() or not cssfile.is_file() or SHA(cssfile)!=item['source_sha']:
        holds.append({'language':item['lang'],'reason':'CSS_SOURCE_DRIFT'})
        continue
    if crit.is_symlink() or not crit.is_file() or SHA(crit)!=item['critical_sha'] or crit.stat().st_size>1048576:
        holds.append({'language':item['lang'],'reason':'CRITICAL_ASSET_DRIFT'})
        continue
    try: graph=home_graph_binding(item)
    except (ValueError,TypeError,AttributeError,KeyError,OSError):
        holds.append({'language':item['lang'],'reason':'HOME_ROUTE_GRAPH_CHANGED_OR_UNAVAILABLE'})
        continue
    reg = manifest['entries'].setdefault(item['source_sha'], {
        'bundle_file': item['css_file'],
        'source_css_bytes':item['source_bytes'], 'variants':{}
    })
    if reg['bundle_file'] != item['css_file']:
        holds.append({'language':item['lang'],'reason':'BUNDLE_CONFLICT'})
        continue
    key=item['route']+'|'+item['lang']+'|mobile'
    reg['variants'][key]={
        'file':item['critical_file'], 'critical_sha':item['critical_sha'],
        'critical_bytes':item['critical_bytes'],
        'route_path':item['route'], 'language':item['lang'], 'device':'mobile',
        'page_id':item['page_id'],
        'css_epoch':EPOCH,
        **({'route_graph_revision':graph} if graph is not None else {}),
        'elementor_doc_fingerprint':item['dom_sha'],
        'gate_status':'pass',
        'css_fetch_priority':gate.get('cssPriority','low') if gate.get('cssPriority','low') in ('low','auto','high') else 'low',
        'css_full_preload':bool(gate.get('fullCssPreload',False)),
        **({'css_critical_mobile_breakpoint':adaptive} if adaptive else {}),
        'evidence':{
            **({'adaptive_mobile_breakpoint_px':adaptive} if adaptive else {}),
            **({'native_mobile_breakpoint_px':native_breakpoint} if adaptive==599 else {}),
            'requires_mobile_hero_priority':requires_hero,
            'requires_city_preload_deferred':requires_city_deferred,
            'required_hero_path':required_hero_path,
            'decision':'passed_evidence',
            'tested_at':gate['testedAt'],
            'qa_sha256':SHA(OUT/'verification.json'),
            'viewports':gate['widths'],
            'min_fcp_gain_ms':gate['minimumFcpGainMs'],
            'max_lcp_regression_ms':gate['worstLcpRegMs'],
            'max_cls':gate['worstCls']
        }
    }
    promoted.append({'language':item['lang'],'route':item['route'],'css_sha':item['source_sha'],'critical_sha':item['critical_sha']})
status={'contract':'mad4b.mobile-critical-promotion.v1','host':host,'epoch':EPOCH,
        'dry_run':DRY_RUN,'promoted':promoted,'holds':holds,'manifest_entries':len(manifest['entries'])}
if not promoted:raise SystemExit('No certified CSS variant available')
newdata=(json.dumps(manifest,indent=2)+'\n').encode()
if len(newdata)>65536: raise SystemExit('Manifest too large')
if not DRY_RUN:
    by_language = {item['lang']: item for item in candidates['candidates']}
    commit_manifest(newdata, [by_language[item['language']] for item in promoted])
(OUT/'promotion-readback.json').write_text(json.dumps(status,indent=2)+'\n')
print(json.dumps(status,ensure_ascii=False))
