#!/usr/bin/env python3
"""Read-only, isolated source integrity and PHP/JS behavior contract."""
import hashlib
import base64
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
m = json.loads((HERE / 'manifest.json').read_text())
assert m['source_only'] is True and m['auto_deploy'] is False
assert m['production_mutated'] is False and m['upstream_evidence_pr'] == 895
assert len(m['files']) == 5
files = {}
for name, expected in m['files'].items():
    # The reviewed PR895 MU guard is historical evidence, not the current
    # runtime owner. Verify its exact archived bytes against the unchanged
    # manifest; test the live source transition separately below.
    if name == 'wp-content/mu-plugins/407-mad4b-elementor-sticky-lifecycle-guard.php':
        path = HERE / 'archive' / Path(name).name
    elif name == m['upstream_original_sticky_asset']['current_successor_path']:
        # The successor is now owned by the Platform package. Preserve its
        # original pin without allowing a second shared MU copy.
        retired = ROOT / name
        assert not retired.exists() and not retired.is_symlink(), 'retired sticky asset reintroduced'
        path = ROOT / name.replace('wp-content/mu-plugins/', 'wp-content/plugins/mad4b-platform/legacy-mu-tree/', 1)
    else:
        path = ROOT / name
    assert path.is_file() and not path.is_symlink(), name
    raw = path.read_bytes()
    assert hashlib.sha256(raw).hexdigest() == expected, name
    assert len(raw) < 30000, name
    text = raw.decode('utf-8')
    for bad in ('tours.dev.mad4b.com', 'wayfatours.com',
                '/opt/hostinger-migrations', '/opt/wayfa-rebuild',
                'shell_access', 'wp-config.php'):
        assert bad not in text, (name, bad)
    files[path.name] = text

# Preserve PR #895 immutable historical asset evidence while binding the
# current content-addressed source to the narrowly reviewed hidden-branch edit.
archive = m.get('upstream_original_sticky_asset') or {}
assert archive.get('upstream_pr') == m['upstream_evidence_pr']
assert archive.get('upstream_exact_head') == m['upstream_exact_head']
original_path = str(archive.get('original_path') or '')
archived_path = ROOT / str(archive.get('archive_path') or '')
successor_path = str(archive.get('current_successor_path') or '')
assert original_path and successor_path in m['files']
assert not (ROOT / original_path).exists(), 'old asset would create an ambiguous loader glob'
assert archived_path.is_file() and not archived_path.is_symlink(), 'immutable original missing'
original_data = archived_path.read_bytes()
assert hashlib.sha256(original_data).hexdigest() == archive.get('sha256')
assert archive.get('sha256') == 'c77a2b2fbdc39daac0c7a76b873433a192a500e5bd86638874f711e3fb071c61'
assert archive.get('current_successor_sha256') == m['files'][successor_path]
original_js = original_data.decode('utf-8')
successor_js = files[Path(successor_path).name]
start_marker = 'var addSpacer = function() {'
end_marker = 'var removeSpacer = function()'
assert original_js.count(start_marker) == successor_js.count(start_marker) == 1
assert original_js.count(end_marker) == successor_js.count(end_marker) == 1
def spacer_block(s):
    return s[s.index(start_marker):s.index(end_marker)]
old_spacer, new_spacer = spacer_block(original_js), spacer_block(successor_js)
assert '$element.clone()' in old_spacer and 'hiddenByBreakpoint' not in old_spacer
assert 'hiddenByBreakpoint' in new_spacer
assert '$element.clone( false, false ).empty()' in new_spacer
assert '$element.clone()' in new_spacer, 'visible sticky branch must remain full clone'
assert "containsFluentBooking" in new_spacer
assert "getBoundingClientRect().height" in new_spacer
assert "occupiedHeight" in new_spacer
assert "minHeight" in new_spacer and "boxSizing" in new_spacer
# Reconstruct the successor from the immutable upstream source. Each allowed
# change is a bounded, explicitly named function body. No vendor drift,
# document/execution policy edits, or unrelated JavaScript changes accepted.
def delimited(s, begin, end):
    assert s.count(begin) == 1 and end in s[s.index(begin):], (begin, end)
    a = s.index(begin)
    b = s.index(end, a)
    assert b > a
    return s[a:b]

old_scroll = delimited(
    original_js,
    '\t\tvar onWindowScroll = function() {',
    '\t\tvar onWindowResize = function() {'
)
new_scroll = delimited(
    successor_js,
    '\t\t// Coalesce repeated scroll events into one geometry read per paint.',
    '\t\tvar onWindowResize = function() {'
)
assert 'scrollAnimationFrame' in new_scroll
assert 'requestAnimationFrame' in new_scroll
assert 'checkPosition();' in new_scroll
old_resize_prefix = delimited(
    original_js,
    '\t\tvar onWindowResize = function() {',
    '\t\t\tif ( ! isSticky ) {'
)
new_resize_prefix = delimited(
    successor_js,
    '\t\tvar onWindowResize = function() {',
    '\t\t\tif ( ! isSticky ) {'
)
old_destroy_prefix = delimited(
    original_js,
    '\t\tthis.destroy = function() {',
    '\t\t\tif ( isSticky ) {'
)
new_destroy_prefix = delimited(
    successor_js,
    '\t\tthis.destroy = function() {',
    '\t\t\tif ( isSticky ) {'
)
for block in (new_resize_prefix, new_destroy_prefix):
    assert 'cancelAnimationFrame( scrollAnimationFrame )' in block
    assert 'scrollAnimationFrame = 0;' in block

reconstructed = original_js.replace(old_spacer, new_spacer, 1)
reconstructed = reconstructed.replace(old_scroll, new_scroll, 1)
reconstructed = reconstructed.replace(old_resize_prefix, new_resize_prefix, 1)
reconstructed = reconstructed.replace(old_destroy_prefix, new_destroy_prefix, 1)
assert reconstructed == successor_js, (
    'only the reviewed Form6 spacer and scroll-frame lifecycle may differ from PR895'
)

js_name = next(x for x in files if x.endswith('.js'))
assert re.search(r'[a-f0-9]{16}\.js$', js_name)
assert hashlib.sha256(files[js_name].encode()).hexdigest()[:16] in js_name
assert "hash_equals($verifiedVendor" in files['407-mad4b-elementor-sticky-lifecycle-guard.php']
assert "count($files) !== 1" in files['407-mad4b-elementor-sticky-lifecycle-guard.php']
assert "jet-engine-query-count" in files['410-mad4b-tour-rate-lazy-footprint.php']
assert "mad4b.n-menu.direct-link.v1" in files['411-mad4b-direct-menu-link-contract.php']
assert "link-only" in files['411-mad4b-direct-menu-link-contract.php']
assert "mad4b-archive-price-value" in files['428-mad4b-mobile-bottom-action-nav-visibility.php']
assert "max-width:1024px" in files['428-mad4b-mobile-bottom-action-nav-visibility.php']
assert '[aria-expanded="true"]' in files['428-mad4b-mobile-bottom-action-nav-visibility.php']

php = shutil.which('php')
container = os.environ.get('MOBILE_QA_PHP_CONTAINER')
node = shutil.which('node')
assert (php or container) and node, 'PHP interpreter/container and Node.js are required'

def check(args):
    subprocess.run(args, check=True, stdout=subprocess.DEVNULL)

def php_lint(raw):
    if php:
        subprocess.run([php,'-l'],input=raw,check=True,stdout=subprocess.DEVNULL)
    else:
        subprocess.run(['docker','exec','-i',container,'php','-l'],input=raw,
                       check=True,stdout=subprocess.DEVNULL)

for name in m['files']:
    if name.endswith('.php'):
        php_lint(files[Path(name).name].encode())
native_js=ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets'/js_name
check([node,'--check',str(native_js)])
check([node,str(ROOT/'tests/performance/test_elementor_sticky_scroll_frame_coalesce.js'),str(native_js)])
check([node,str(ROOT/'tests/performance/test_elementor_sticky_hidden_spacer.js')])

# Validate exactly the JavaScript emitted through the WordPress hooks.
with tempfile.TemporaryDirectory(prefix='mad4b-mobile-source-') as temp:
    for filename in ('410-mad4b-tour-rate-lazy-footprint.php',
                     '411-mad4b-direct-menu-link-contract.php'):
        src = files[filename]
        match = re.search(r'<script\s[^>]*>(.*?)</script>', src, re.S)
        assert match, filename
        temp_js = Path(temp)/(filename + '.js')
        temp_js.write_text(match.group(1))
        check([node,'--check',str(temp_js)])

# A WordPress-free fixture ensures public-only scripts/styles render, but
# no admin-side markup is added; isolated CLI, no site or DB access.
fixture = r'''
define('ABSPATH', '/');
$GLOBALS['hooks']=[];
function add_action($n,$cb,$p=10){$GLOBALS['hooks'][$n][]=$cb;}
function add_filter($n,$cb,$p=10,$a=1){}
function is_admin(){return ($GLOBALS['mobile_qa_admin']??false)===true;}
function wp_doing_ajax(){return false;}
function is_singular($type){return $type==='tours-and-activities';}
function is_preview(){return false;}
require $argv[1];
ob_start();
foreach(($GLOBALS['hooks']['wp_head']??[]) as $fn){$fn();}
echo ob_get_clean();
'''
for name, marker in (
    ('410-mad4b-tour-rate-lazy-footprint.php','mad4b-rate-lazy-footprint-v1'),
    ('411-mad4b-direct-menu-link-contract.php','mad4b-direct-menu-link-contract-v1'),
    ('428-mad4b-mobile-bottom-action-nav-visibility.php','mad4b-mobile-bottom-nav-policy-v1')):
    path=str(ROOT/'wp-content/mu-plugins'/name)
    if php:
        public_args=[php,'-r',fixture,path]
        admin_args=[php,'-r',"$GLOBALS['mobile_qa_admin']=true;"+fixture,path]
        pubenv=os.environ.copy()
        admenv=os.environ.copy()
    else:
        # Feed the exact source as base64 into an isolated PHP eval. No site
        # filesystem, WordPress bootstrap, database, or container file writes.
        code=base64.b64encode((ROOT/'wp-content/mu-plugins'/name).read_bytes()).decode()
        runfixture=fixture.replace('require $argv[1];',
                        'eval("?>" . base64_decode("'+code+'"));')
        public_args=['docker','exec','-i',container,'php','-r',runfixture]
        admin_args=['docker','exec','-i',container,'php','-r',"$GLOBALS['mobile_qa_admin']=true;"+runfixture]
        pubenv=os.environ.copy()
        admenv=os.environ.copy()
    public=subprocess.run(public_args,capture_output=True,text=True,check=True,env=pubenv)
    admin=subprocess.run(admin_args,capture_output=True,text=True,check=True,env=admenv)
    assert public.stdout.count(marker)>=1, name
    assert not admin.stdout, name
# Verify the standalone compatibility body against its exact original.
bridge_path=ROOT/'wp-content/plugins/mad4b-platform/modules/presentation/407-mad4b-elementor-sticky-lifecycle-guard.php'
bridge=bridge_path.read_text()
historical=files[bridge_path.name]
fallback_marker="if (!function_exists('mad4b_tour_sticky_guard_asset') && !function_exists('mad4b_tour_sticky_guard_register')) {"
assert bridge.count(fallback_marker)==1
assert bridge.split(fallback_marker,1)[1].rstrip().removesuffix('}').rstrip()==historical.split("defined('ABSPATH') || exit;",1)[1].rstrip()
php_lint(bridge_path.read_bytes())
# Exercise the active owner transition independently of historical source QA.
owner_fixture=ROOT/'wp-content/plugins/mad4b-platform/tests/sticky-lifecycle-owner-hermetic.php'
if php:
    for mode in ('native','legacy','mu-first','native-first','admin','archive'):
        check([php,str(owner_fixture),mode])
else:
    print('ACTIVE_STICKY_OWNER_FIXTURE_NOT_RUN: local PHP unavailable')
print('CANONICAL_MOBILE_SOURCE_PASS: 5 manifest-pinned source SHA (including archived guard and native successor), archived PR895 SHA, isolated sticky conditional, 4 PHP, 3 JS, 3 public/admin hook pairs')
