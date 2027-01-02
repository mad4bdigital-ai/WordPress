from pathlib import Path
import hashlib,json,re,unittest,subprocess
ROOT=Path(__file__).resolve().parents[4]
BASE=ROOT/'wp-content/plugins'
RECEIPT=ROOT/'ops/company-reconcile/runtime-owner-closure-v1/live-runtime-source-manifest.json'
MAP=BASE/'mad4b-platform/config/ordered-mu-map.php'
COM=BASE/'mad4b-commerce'
PLATFORM=BASE/'mad4b-platform'
JET=BASE/'mad4b-jetengine'
# The 905-file receipt is an immutable Git HISTORICAL snapshot, captured by
# a byte-identical, GitHub-reachable original PR ancestor. The creator's
# local-only commit 719588a024a8 is not in this PR's ancestry, but all 905
# recorded blobs and the receipt itself match the selected ancestor. Never
# compare the receipt to mutable HEAD or repin its historical digests.
HISTORICAL_COMMIT='b7ce62047e1eb0eae76eeb8e7671c6fa93d6b2fa'
RECEIPT_REL='ops/company-reconcile/runtime-owner-closure-v1/live-runtime-source-manifest.json'


def historic_git_blob(path: str) -> bytes:
    return subprocess.check_output(['git','-C',str(ROOT),'show',f'{HISTORICAL_COMMIT}:{path}'])


def historic_tree() -> dict:
    raw=subprocess.check_output(['git','-C',str(ROOT),'ls-tree','-r','-z',HISTORICAL_COMMIT])
    out={}
    for chunk in raw.split(b'\x00'):
        if not chunk:continue
        metadata,path=chunk.split(b'\t',1)
        mode,kind,blob=metadata.split(b' ')
        out[path.decode()]=(mode.decode(),kind.decode(),blob.decode())
    return out


class CompanyRuntimeOwnerClosureTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.report=json.loads(RECEIPT.read_text())

    def test_complete_three_plugin_source_owner_baselines(self):
        self.assertEqual(self.report['source_file_counts'],{
            'mad4b-commerce':315,'mad4b-platform':496,'mad4b-jetengine':94})
        for name,entry,version in (
           ('mad4b-commerce','mad4b-commerce.php','0.1.2'),
           ('mad4b-platform','mad4b-platform.php','0.2.2'),
           ('mad4b-jetengine','mad4b-jetengine.php','1.0.0')):
            module=BASE/name/entry
            self.assertTrue(module.is_file())
            # Original signed receipt is anchored to an immutable ancestor.
            # A later source HEAD may legitimately declare a newer version;
            # do not pretend that mutable HEAD remains the historical release.
            original=historic_git_blob(f'wp-content/plugins/{name}/{entry}').decode()
            self.assertIn('Version: '+version,original)
            current=module.read_text()
            match=re.search(r'\bVersion:\s*(\d+)\.(\d+)\.(\d+)',current)
            self.assertIsNotNone(match,name)
            self.assertGreaterEqual(tuple(map(int,match.groups())),
                                    tuple(map(int,version.split('.'))),name)

    def test_source_fingerprint_receipts_match_without_hidden_overwrites(self):
        r=self.report
        self.assertEqual(len(r['files']),905)
        self.assertEqual(len(r['central_overrides_preserved']),1)
        # This assertion stops anyone silently repinning the signed historical
        # evidence JSON to legitimize a later source change.
        self.assertEqual(RECEIPT.read_bytes(),historic_git_blob(RECEIPT_REL))
        tree=historic_tree()
        pipe=subprocess.Popen(['git','-C',str(ROOT),'cat-file','--batch'],
                              stdin=subprocess.PIPE,stdout=subprocess.PIPE,
                              stderr=subprocess.DEVNULL)
        try:
            for file in r['files']:
                path=file['path']
                self.assertIn(path,tree)
                mode,kind,blob=tree[path]
                self.assertIn(mode,['100644','100755'],path)
                self.assertEqual(kind,'blob',path)
                pipe.stdin.write((blob+'\n').encode());pipe.stdin.flush()
                header=pipe.stdout.readline().decode().strip().split()
                self.assertEqual(header[:2],[blob,'blob'],path)
                self.assertEqual(len(header),3,path)
                payload=pipe.stdout.read(int(header[2]))
                self.assertEqual(pipe.stdout.read(1),b'\n',path)
                self.assertEqual(hashlib.sha256(payload).hexdigest(),
                                 file['candidate_sha256'],path)
        finally:
            pipe.stdin.close();pipe.stdout.close();pipe.terminate();pipe.wait(timeout=5)
        conflict=r['central_overrides_preserved'][0]
        self.assertEqual(conflict['file'],'modules/compat/tour-content-layout-control.php')
        self.assertEqual(conflict['central_sha256'],
                         hashlib.sha256(historic_git_blob(
                            'wp-content/plugins/mad4b-commerce/'+conflict['file']
                         )).hexdigest())
        self.assertGreater(len(r['excluded_backup_and_non_code_paths']),50)

    def test_all_original_map_paths_are_present(self):
        # Original 378-entry contract remains valid in its historical tree;
        # current HEAD has a separately verified 379-entry expansion.
        map_rel='wp-content/plugins/mad4b-platform/config/ordered-mu-map.php'
        source=historic_git_blob(map_rel).decode()
        entries=re.findall(r"\['[^']+','(mad4b-(?:platform|commerce)/[^']+\.php)'\]",source)
        self.assertEqual(len(entries),378)
        self.assertEqual(len(entries),len(set(entries)))
        tree=historic_tree()
        for entry in entries:
            path='wp-content/plugins/'+entry
            self.assertIn(path,tree)
            self.assertIn(tree[path][0],['100644','100755'],path)

    def test_commerce_deps_recursive_closure_and_pickup(self):
        # Only complete literal PHP filenames belong to the static include graph.
        # Prefixes followed by a variable are resolved by their runtime owner,
        # not mistaken for a file named after the containing directory.
        pat=re.compile(r"""(?:require_once|require|include_once|include)\s*\(?\s*__DIR__\s*\.\s*['"]/?([^'"]+\.php)['"]""")
        seen=set();queue=[COM/'mad4b-commerce.php']
        while queue:
            f=queue.pop().resolve()
            if f in seen:continue
            seen.add(f)
            self.assertTrue(f.is_file(),str(f))
            for dep in pat.findall(f.read_text()):
                nextfile=(f.parent/dep).resolve()
                self.assertTrue(nextfile.is_relative_to(COM.resolve()))
                queue.append(nextfile)
        # The original UI modules are now loaded by the capability contract
        # (23a5755fe5), not direct literal includes. Execute only its read-only
        # load-plan method, in independent PHP processes for every mode.
        # Resolve the exact declared relative paths within the same plugin.
        contract=COM/'modules/presentation/company-runtime-capability-contract-v1.php'
        self.assertIn(contract.resolve(),seen)
        probe=r'''
define('ABSPATH', __DIR__);
define('MAD4B_PRESENTATION_RUNTIME_ENABLED', $argv[2]==='presentation'||$argv[2]==='conflict');
define('MAD4B_COMMERCE_RUNTIME_ENABLED', $argv[2]==='commerce'||$argv[2]==='conflict');
require $argv[1];
echo json_encode(MAD4B_Company_Runtime_Capability_Contract_V1::presentation_ui_load_plan(), JSON_THROW_ON_ERROR);
'''
        plans={}
        for mode in ('presentation','commerce','disabled','conflict'):
            plans[mode]=json.loads(subprocess.check_output(
                ['php','-r',probe,str(contract),mode],cwd=ROOT,timeout=15))
        expected_currency={'file':'pricing-header-switcher.php','priority':15,
                           'symbols':['pricing_render_currency_header'],'shortcode':'pricing_header_switcher'}
        expected_price={'file':'local-tour-public-price-v1.php','priority':25,
                        'symbols':['shared_lab_tour_price_resolve','shared_lab_tour_price_resolve_uncached'],
                        'shortcode':'etg_dynamic_tour_price',
                        'symbols_independent_of_shortcode':True}
        self.assertEqual(plans['presentation'],[expected_currency,expected_price])
        self.assertEqual(plans['commerce'],[expected_currency,expected_price])
        self.assertEqual(plans['disabled'],[])
        self.assertEqual(plans['conflict'],[])
        contract_source=contract.read_text()
        self.assertIn("dirname(__DIR__) . '/commerce/' . $provider['file']",contract_source)
        self.assertIn('require_once $file',contract_source)
        for row in plans['presentation'] + plans['commerce']:
            self.assertEqual(Path(row['file']).name,row['file'])
            provider=(COM/'modules/commerce'/row['file']).resolve()
            self.assertTrue(provider.is_relative_to(COM.resolve()))
            queue.append(provider)
        while queue:
            f=queue.pop().resolve()
            if f in seen:continue
            seen.add(f)
            self.assertTrue(f.is_file(),str(f))
            for dep in pat.findall(f.read_text()):
                nextfile=(f.parent/dep).resolve()
                self.assertTrue(nextfile.is_relative_to(COM.resolve()))
                queue.append(nextfile)
        # Validate BOTH historical dependency graph and current additive
        # source. Reviewed additive native modules are present
        # after the immutable 23-node Commerce ancestor.
        historical_seen=set()
        historical_queue=['wp-content/plugins/mad4b-commerce/mad4b-commerce.php']
        while historical_queue:
            path=historical_queue.pop()
            if path in historical_seen:continue
            historical_seen.add(path)
            source=historic_git_blob(path).decode()
            for dep in pat.findall(source):
                child=(Path(path).parent/dep).as_posix()
                self.assertTrue(child.startswith('wp-content/plugins/mad4b-commerce/'),child)
                historical_queue.append(child)
        self.assertEqual(len(historical_seen),23)
        current_seen={f.relative_to(ROOT).as_posix() for f in seen}
        expected_additive={
            'wp-content/plugins/mad4b-commerce/modules/presentation/company-booking-v2-readonly-bootstrap-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-rate-runtime-owner-v1.php',
            # Native package term query resolver; independently exercised below.
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-package-context-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-rate-language-loader-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-extra-display-loader-v1.php',
            # Restore the original live Elementor tour controls; fixture and byte identity below.
            'wp-content/plugins/mad4b-commerce/modules/presentation/tour-widget-controls.php',
            # Native Cruise Property owner, independently qualified below.
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-cruise-property-loader-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-cruise-property-owner-v1.php',
            # Verified vessel schedule owner and guarded loader.
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-property-cruise-runs-loader-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-property-cruise-runs-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-cruise-commercial-dependencies-loader-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial-loader-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-package-levels-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-policy-registry-v2.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-pricing-native-selection-v2.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-hotel-nightly-cost-basis-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-pricing-lab-readiness-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/370-mad4b-pricing-workbench.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-cost-source-admission-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-global-profit-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cost-component-rules-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-entrance-tariff-catalog-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-guide-taxonomy-pricing-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-components-editor-context-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-product-cost-review-ledger-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-dynamic-cost-alerts-v1.php',
            'wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/rate-planner.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cost-source-registry-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-entrance-source-rates-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-generic-cost-composition-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-daily-cost-components-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-guide-service-composition-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-transport-start-price-roles-v1.php',
            # Original transport owner with dated itinerary coverage; native and legacy cases tested below.
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-transport-needs-v2.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/000-mad4b-pricing-page-context.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/005-mad4b-hotel-meal-base-policy.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/006-mad4b-accommodation-layered-pricing.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-geographic-route-registry-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-commercial-cost-preflight-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-company-self-supplier-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-cost-receipt-gate-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-stage-sourcing-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-supplier-admission-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-cruise-price-source-fallback-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-cruise-program-composer-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-nile-program-first-editor-v1.php',
            'wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/shared-tour-card-price-recovery-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/shared-tour-rate-template-class-compat-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/company-adaptive-pricing-bridge-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/company-adaptive-listing-policy-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-component-price-loader.php',
            # Native Tour Origin loader delegates to the original save callback.
            # The existing isolated fixture below checks owner selection and hook parity.
            'wp-content/plugins/mad4b-commerce/modules/presentation/native-tour-origin-loader.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/shared-selection-view-owner-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/compat/shared-product-core-loader.php',
            # Reviewed native Commerce owner; the original Platform bridge remains compatible.
            'wp-content/plugins/mad4b-commerce/modules/commerce/100-global-offers-lab.php',
            # Complete the native offer graph with original eligibility and badge providers.
            'wp-content/plugins/mad4b-commerce/modules/commerce/099-global-offer-product-eligibility.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/103-global-offer-product-badge.php',
            # Original seasonal offer providers, qualified by native loader regressions.
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-seasonal-offer-loader.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/102-global-offers-woocommerce-admin.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/105-global-offer-seasonal-master.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/106-seasonal-mad4b-context-bridge.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/109-seasonal-topbar-content.php',
            # Original dynamic seasonal shortcode provider; local term identity and native owner fixture.
            'wp-content/plugins/mad4b-commerce/modules/commerce/110-seasonal-dynamic-topbar.php',
            # Original targeting owner now reachable from the native seasonal loader.
            'wp-content/plugins/mad4b-commerce/modules/commerce/111-woo-offer-shared-targeting.php',
            # Native Pricing, Cruise, Property Intake & Itinerary Admin loader (commerce mode only).
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin-loader-v1.php',
            # Verified tour render context required by tour_only service channel visibility.
            'wp-content/plugins/mad4b-commerce/modules/commerce/096-verified-tour-render-context.php',
            # Unified tour cost & profit policy control plane (CLI, REST, WP Abilities, Admin UI).
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-pricing-control-v1.php',
            # Unified catalog & operations control plane (destination/service activation, visibility, JSF, ancestor closure).
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-catalog-operations-control-v1.php',
            # Tour card integrity save-time guard (WPML term inheritance & destination publish check).
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-card-integrity-guard-v1.php',
            # Booking fulfillment policy & unified inheritance resolver (split across platform/commerce/booking-experience).
            'wp-content/plugins/mad4b-commerce/modules/commerce/booking-fulfillment-policy-v1.php',
            # Pull-based Google Sheet cost sync modules (from PR #1323).
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-property-cost-sheet-sync-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-cost-sheet-sync-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-dynamic-cpt-sheet-sync-v1.php',
            # Tour cost composition, smart 3-zone guard, charm pricing (ON/OFF, matrix, dynamic rules), REST/CLI.
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-cost-composition-v1.php',
            # Neutral option dual-read/alias helper and tour pricing breakdown UI/API (PR #1326/#1327).
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-neutral-option-alias-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-tour-pricing-breakdown-v1.php',
            # Hierarchical external/internal pricing source mode resolver & REST/CLI.
            'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-pricing-source-mode-v1.php',
            # Unified cost ledger & pricing coverage audit (PR #1349).
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-unified-cost-ledger-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-pricing-coverage-audit-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-multi-stage-rate-cost-engine-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-component-rollup-mode-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cruise-rate-generator-ops-v1.php',
            'wp-content/plugins/mad4b-commerce/includes/class-mad4b-explicit-shim-registry.php',
            'wp-content/plugins/mad4b-commerce/includes/class-mad4b-native-migrated-mu-loader.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-automation-policy-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-completeness-gates-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cruise-rate-generator-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cruise-runs-resolver-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-entity-policy-registry-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-ff6-rate-context-bridge-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-gates-intelligence-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-gates-workspace-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-itinerary-order-orchestrator-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-notes-dynamic-sync-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-reactive-rate-cascade-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-role-gated-staff-notes-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-season-policy-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-self-discovery-enrichment-queue-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-tour-architecture-policy-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-tour-rate-field-scoping-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-unit-tier-pricing-bridge-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-web-enrichment-fetcher-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-unit-quickview-elementor-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-unit-qv-classes/tags.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-unit-qv-classes/widget.php',
            "wp-content/plugins/mad4b-commerce/modules/presentation/stay-preview-ability.php",
            "wp-content/plugins/mad4b-commerce/modules/presentation/vessel-preferences.php",
            "wp-content/plugins/mad4b-commerce/modules/presentation/stay-planner.php",
            "wp-content/plugins/mad4b-commerce/modules/presentation/unit-preference.php",
        }
        expected_additive.update({
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-extras-policy-profiles-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-composite-product-configurator-engine-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-composite-product-configurator-widget-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-stage-timeline-widget-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-itinerary-stage-promoter-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-package-ops-control-v1.php',
            'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-itinerary-stay-conditions.php',
        })
        self.assertEqual(current_seen-historical_seen,expected_additive)
        self.assertFalse(historical_seen-current_seen)
        self.assertEqual(len(seen),len(historical_seen)+len(expected_additive))
        bootstrap=(COM/'mad4b-commerce.php').read_text()
        historical_bootstrap=historic_git_blob(
            'wp-content/plugins/mad4b-commerce/mad4b-commerce.php').decode()
        # The immutable original bootstrap owned the native rate-tag fallback;
        # latest Presentation Runtime has a single separate source owner.
        self.assertIn('tour-component-structured-price-tags.php',historical_bootstrap)
        self.assertIn("function_exists('tour_component_structured_price_value')",
                      historical_bootstrap)
        self.assertIn('require_once $module',historical_bootstrap)
        self.assertIn('362-mad4b-booking-pickup-fields.php',bootstrap)
        self.assertIn('company-booking-v2-readonly-bootstrap-v1.php',bootstrap)
        self.assertIn('native-rate-runtime-owner-v1.php',bootstrap)
        self.assertIn("require_once __DIR__.'/modules/commerce/100-global-offers-lab.php';",bootstrap)
        self.assertIn("runtime_mode() !== 'commerce'",bootstrap)
        self.assertIn("class_exists('MAD4B_MU_File_Resolver_V1', false)",bootstrap)
        self.assertIn('::load_presentation_ui(15)',bootstrap)
        self.assertIn('::load_presentation_ui(25)',bootstrap)
        self.assertTrue((COM/'modules/commerce/362-mad4b-booking-pickup-fields.php').is_file())
        self.assertEqual(hashlib.sha256((COM/'modules/commerce/tour-component-structured-price-tags.php').read_bytes()).hexdigest(),
                         '4e4ef66c60846d8a58365e4b7abbcd08d7314bd1af084df357be17e2ddce78a7')

    def test_native_offer_shortcode_owner_closure(self):
        fixture=COM/'tests/native-offer-shortcode-closure-hermetic.php'
        for mode in ('native','existing','disabled','missing-badge','conflict','late'):
            with self.subTest(mode=mode):
                result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,
                                      capture_output=True,text=True,timeout=20)
                self.assertEqual(result.returncode,0,result.stdout+result.stderr)
                self.assertIn('PASS native offer shortcode closure: '+mode,result.stdout)

    def test_native_tour_widget_controls_owner(self):
        module=COM/'modules/presentation/tour-widget-controls.php'
        self.assertEqual(hashlib.sha256(module.read_bytes()).hexdigest(),
                         '0891a320e1abe672c59b29377b9cc47f16c763a7098210a08ee031a7072b5f84')
        fixture=COM/'tests/tour-widget-controls-hermetic.php'
        result=subprocess.run(['php',str(fixture)],capture_output=True,text=True)
        self.assertEqual(result.returncode,0,result.stdout+result.stderr)
        self.assertIn('PASS native_provider_delegation',result.stdout)
        self.assertIn('PASS date_control_once',result.stdout)
        self.assertIn('PASS travel_date_control_once',result.stdout)
        self.assertIn('PASS travel_date_marker_yes',result.stdout)
        self.assertIn('PASS travel_date_marker_absent',result.stdout)
        self.assertIn('PASS travel_date_unrelated_widget_untouched',result.stdout)
        self.assertIn('PASS rate_control_once',result.stdout)
        self.assertIn('PASS rate_control_advanced_tab',result.stdout)
        self.assertIn('PASS rate_marker_rate_listing',result.stdout)
        self.assertIn('PASS rate_marker_price_row',result.stdout)
        self.assertIn('PASS rate_marker_period_row',result.stdout)
        self.assertIn('PASS rate_marker_requires_explicit_raw_setting',result.stdout)
        self.assertIn('PASS rate_style_semantic_roles',result.stdout)
        self.assertIn('PASS rate_style_skips_admin',result.stdout)
        self.assertIn('PASS rate_style_skips_ajax',result.stdout)

    def test_native_package_commercial_loader(self):
        fixture=COM/'tests/native-package-commercial-loader-hermetic.php'
        for mode in ('native','existing'):
            with self.subTest(mode=mode):
                result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,capture_output=True,text=True,timeout=20)
                self.assertEqual(result.returncode,0,result.stdout+result.stderr)
                self.assertIn('PASS 16 assertions' if mode=='existing' else 'PASS 15 assertions',result.stdout)
                self.assertIn('missing transport evidence never proves commercial coverage',result.stdout)
                self.assertIn('old transport owner retained without fatal or zero-cost inference' if mode=='existing' else 'native original transport coverage available',result.stdout)

    def test_native_cruise_commercial_dependencies(self):
        fixture=COM/'tests/native-cruise-commercial-dependencies-hermetic.php'
        self.assertTrue(fixture.is_file())
        for mode in ('commerce','presentation','existing'):
            with self.subTest(mode=mode):
                result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,
                                      capture_output=True,text=True,timeout=20)
                self.assertEqual(result.returncode,0,result.stdout+result.stderr)
                self.assertIn('PASS 3 assertions' if mode=='existing' else 'PASS 22 assertions',result.stdout)

    def test_native_property_cruise_runs_behavior(self):
        fixture=COM/'tests/native-property-cruise-runs-hermetic.php'
        self.assertTrue(fixture.is_file())
        for mode in ('commerce','presentation','existing'):
            with self.subTest(mode=mode):
                result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,
                                      capture_output=True,text=True,timeout=20)
                self.assertEqual(result.returncode,0,result.stdout+result.stderr)
                self.assertIn('PASS existing' if mode=='existing' else 'PASS 15 assertions',result.stdout)

    def test_native_cruise_property_owner_behavior(self):
        fixture=COM/'tests/native-cruise-property-owner-hermetic.php'
        self.assertTrue(fixture.is_file())
        result=subprocess.run(['php',str(fixture)],cwd=ROOT,
                              capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stdout+result.stderr)
        self.assertIn('PASS 18 assertions',result.stdout)

    def test_native_extra_display_owner_behavior(self):
        fixture=ROOT/'tests/mad4b-native-extra-display-loader-hermetic.php'
        self.assertTrue(fixture.is_file())
        for mode in ('commerce','existing','router','partial_helper','partial_shortcode','presentation','disabled','conflict','late'):
            with self.subTest(mode=mode):
                result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,
                                      capture_output=True,text=True,timeout=20)
                self.assertEqual(result.returncode,0,result.stdout+result.stderr)
                self.assertIn('PASS '+mode,result.stdout)

    def test_native_rate_language_owner_behavior(self):
        fixture=ROOT/'tests/mad4b-native-rate-language-loader-hermetic.php'
        self.assertTrue(fixture.is_file())
        for mode in ('commerce','existing','router','presentation','disabled','conflict','late'):
            with self.subTest(mode=mode):
                result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,
                                      capture_output=True,text=True,timeout=20)
                self.assertEqual(result.returncode,0,result.stdout+result.stderr)
                self.assertIn('PASS '+mode,result.stdout)

    def test_native_package_context_owner_behavior(self):
        fixture=ROOT/'tests/mad4b-native-rate-package-context-hermetic.php'
        self.assertTrue(fixture.is_file())
        result=subprocess.run(['php',str(fixture)],cwd=ROOT,
                              capture_output=True,text=True,timeout=30)
        self.assertEqual(result.returncode,0,result.stdout+result.stderr)
        self.assertEqual(result.stdout.strip(),'PACKAGE_CONTEXT_PASS 30')

    def test_native_tour_origin_owner_behavior(self):
        # Preserve historical tree verification and independently exercise the
        # new additive owner in every supported selection/failure mode.
        fixture=ROOT/'tests/mad4b-tour-origin-sync-hermetic.php'
        self.assertTrue(fixture.is_file())
        for mode in ('native','legacy','disabled','inactive','conflict','partial',
                     'late','router','hook-only','commerce'):
            with self.subTest(mode=mode):
                result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,
                                      capture_output=True,text=True,timeout=15)
                self.assertEqual(result.returncode,0,result.stderr)
                self.assertIn('PASS '+mode+' ',result.stdout)

    def test_jetengine_original_discovery_and_central_workspace(self):
        modules=sorted(JET.glob('modules/*/module.php'))
        historical_modules=sorted(Path(p).parent.name for p in historic_tree()
            if re.fullmatch(r'wp-content/plugins/mad4b-jetengine/modules/[^/]+/module.php',p))
        self.assertEqual(historical_modules,['functional-modes','hub'])
        self.assertEqual([m.parent.name for m in modules],
                         ['field-edit','functional-modes','hub','metakey-alias-compat','term-image-css-bridge'])
        self.assertTrue((JET/'core/class-mad4b-jetengine-core.php').is_file())
        self.assertTrue((JET/'modules/functional-modes/class-pricing-workspace.php').is_file())
        self.assertIn("glob($root . '/*/module.php')",
                      (JET/'core/class-mad4b-jetengine-core.php').read_text())
        self.assertTrue((PLATFORM/'modules/operations/mad4b-central-homepage-sections.php').is_file())

    def test_recovered_jetengine_module_behavior(self):
        for name,expected in (
            ('term-image-css-bridge-hermetic.php','PASS native term background'),
            ('field-edit-hermetic.php','PASS term meta, resource planner reuse'),
            ('rate-season-language-context.php','PASS localized default-language calendar'),
        ):
            with self.subTest(fixture=name):
                fixture=JET/'tests'/name
                self.assertTrue(fixture.is_file())
                result=subprocess.run(['php',str(fixture)],cwd=ROOT,
                                      capture_output=True,text=True,timeout=15)
                self.assertEqual(result.returncode,0,result.stderr)
                self.assertIn(expected,result.stdout)

    def test_no_release_authority_inferred_from_git_source(self):
        r=self.report
        self.assertFalse(r['source_runtime_plugin_activation_not_performed'] is False)
        self.assertFalse(r['original313_signed_release_certified'])
        self.assertFalse(r['github_master_changed'])
        self.assertFalse(r['live_site_files_mutated'])
        self.assertFalse((COM/'legacy-mu-tree/currency-data').is_symlink())

if __name__=='__main__': unittest.main()
