"""Non-authorizing PR813 source integrity and historical PR808 preservation."""
from pathlib import Path
import hashlib
import json
import unittest
import subprocess
import xml.etree.ElementTree as ET
from tour_highlights_bootstrap_overlay import (
    MAIN,BASE_SHA256,CANDIDATE_SHA256,ANCHOR,INSERT,
    SourceOverlayDenied,original_bootstrap_bytes,current_source_verified,
)

ROOT=Path(__file__).resolve().parents[1]
REVIEW=ROOT/'docs/release-coverage/pr814-pr813-tour-highlights-reconciled-20261113.json'
PLUGIN=ROOT/'wp-content/plugins/mad4b-site-control-plane'

class TourHighlightsReviewedSource(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.review=json.loads(REVIEW.read_text())
        cls.successors=json.loads((ROOT/'docs/release-coverage/pr814-journey-source-successors-20261115.json').read_text())

    def git_source(self, source_commit, path):
        result=subprocess.run(['git','show',source_commit+':'+path],
                              cwd=ROOT,capture_output=True,check=True)
        return result.stdout

    def current_successor_proof(self, path, actual):
        review=self.successors
        self.assertEqual(review['contract'],'mad4b.journey-source-successors-exact-ci-review.v1')
        self.assertEqual(review['historical_source_review'],REVIEW.relative_to(ROOT).as_posix())
        for key,value in (('authorizing',False),('production_authorized',False),
                          ('original313_signed_receipts_issued',False),
                          ('live_evidence_required',True)):
            self.assertIs(review[key],value)
        matches=[x for x in review['exact_current_files'] if x['path']==path]
        self.assertEqual(len(matches),1,path)
        row=matches[0]
        self.assertEqual(row['review_status'],'reviewed_for_ci_only')
        blob=hashlib.sha1(b'blob '+str(len(actual)).encode('ascii')+b'\0'+actual).hexdigest()
        observed_sha=hashlib.sha256(actual).hexdigest()
        expected=(row['bytes'],row['sha256'],row['git_blob_sha'])
        if blob!=row['git_blob_sha']:
            if path.endswith('/assets/tour-highlights-v1.css'):
                previous_path=ROOT/'docs/release-coverage/pr814-tour-highlights-css-inline-wrap-successor-20261218.json'
                previous=json.loads(previous_path.read_text())
                historical=(ROOT/'docs/release-coverage/'
                    'pr814-journey-source-successors-20261115.json').read_bytes()
                self.assertEqual(previous['contract'],
                    'mad4b.journey-css-inline-wrap-successor-exact-source-review.v1')
                self.assertEqual(previous['source_path'],path)
                self.assertEqual(previous['historical_source_blob_sha'],row['git_blob_sha'])
                self.assertEqual(previous['historical_manifest_sha256'],
                    hashlib.sha256(historical).hexdigest())
                self.assertEqual(previous['successor_source_commit'],
                    '084778ec1dd6248ead88969280fbd1eb08218921')
                previous_source=self.git_source(previous['successor_source_commit'],path)
                previous_blob=hashlib.sha1(b'blob '+str(len(previous_source)).encode('ascii')+b'\0'+previous_source).hexdigest()
                self.assertEqual(previous['current_source_blob_sha'],previous_blob)
                self.assertEqual(previous['current_source_sha256'],hashlib.sha256(previous_source).hexdigest())
                self.assertEqual(previous['current_source_bytes'],len(previous_source))
                successor_path=ROOT/'docs/release-coverage/pr814-tour-highlights-css-semantic-slots-successor-20261221.json'
                historical_proof=json.loads(successor_path.read_text())
                self.assertEqual(hashlib.sha256(successor_path.read_bytes()).hexdigest(),
                    'fc464c56394f38a2256a69475cab3c8657de54e2f6ff31925f2115427b64ca52')
                self.assertEqual(historical_proof['contract'],
                    'mad4b.journey-css-semantic-slots-successor-exact-source-review.v1')
                self.assertEqual(historical_proof['source_path'],path)
                self.assertEqual(historical_proof['historical_source_blob_sha'],previous_blob)
                self.assertEqual(historical_proof['historical_source_review'],previous_path.relative_to(ROOT).as_posix())
                self.assertEqual(historical_proof['historical_source_review_sha256'],
                    hashlib.sha256(previous_path.read_bytes()).hexdigest())
                self.assertEqual(historical_proof['successor_source_commit'],
                    '0db95950a8c6521f820c83a39ef4947d471a51e2')
                historical_source=self.git_source(historical_proof['successor_source_commit'],path)
                historical_blob=hashlib.sha1(b'blob '+str(len(historical_source)).encode('ascii')+b'\0'+historical_source).hexdigest()
                self.assertEqual((historical_proof['current_source_blob_sha'],historical_proof['current_source_sha256'],
                                  historical_proof['current_source_bytes']),
                                 (historical_blob,hashlib.sha256(historical_source).hexdigest(),len(historical_source)))
                for key,value in (('authorizing',False),('production_authorized',False),
                                  ('original313_signed_receipts_issued',False),
                                  ('live_evidence_required',True),
                                  ('no_editorial_source_mutation',True)):
                    self.assertIs(historical_proof[key],value)
                self.assertIn('tests/test_tour_highlights_css_semantic_slots.py',historical_proof['regression_tests'])
                coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
                historical_matches=[x for x in coverage['reviewed_changes']
                                    if x['path']==path and x['source_blob_sha']==historical_blob]
                self.assertEqual(len(historical_matches),1,path)
                self.assertEqual(historical_matches[0]['prior_source_blob_sha'],previous_blob)
                self.assertEqual(historical_matches[0]['status'],'reviewed_for_ci_only')
                self.assertIs(historical_matches[0]['production_authorized'],False)
                self.assertTrue(historical_matches[0]['live_evidence_required'])
                self.assertIn('tests/test_tour_highlights_css_semantic_slots.py',
                              historical_matches[0]['regression_tests'])

                new_successor_path=ROOT/'docs/release-coverage/pr1311-tour-highlights-css-portability-successor-20261221.json'
                new_proof=json.loads(new_successor_path.read_text())
                self.assertEqual(new_proof['contract'],
                    'mad4b.journey-css-portability-successor-exact-source-review.v1')
                self.assertEqual(new_proof['source_path'],path)
                self.assertEqual(new_proof['historical_source_blob_sha'],historical_blob)
                self.assertEqual(new_proof['historical_source_review'],successor_path.relative_to(ROOT).as_posix())
                self.assertEqual(new_proof['historical_source_review_sha256'],
                    hashlib.sha256(successor_path.read_bytes()).hexdigest())
                self.assertEqual(new_proof['successor_source_commit'],
                    '64c9722ed1927b0853c3e5518762248c49220f9b')
                prior_css_bytes=self.git_source(new_proof['successor_source_commit'],path)
                if actual != prior_css_bytes:
                    supp_css_path=ROOT/'docs/release-coverage/pr1353-tour-highlights-css-static-related-editor-successor-20261231.json'
                    supp_css=json.loads(supp_css_path.read_text())
                    self.assertEqual(supp_css['contract'],'mad4b.journey-css-static-related-editor-successor-exact-source-review.v1')
                    self.assertEqual(supp_css['source_path'],path)
                    self.assertEqual(supp_css['prior_source_blob_sha'],new_proof['current_source_blob_sha'])
                    self.assertEqual(supp_css['prior_source_review_sha256'],hashlib.sha256(new_successor_path.read_bytes()).hexdigest())
                    self.assertIs(supp_css['authorizing'],False)
                    self.assertIs(supp_css['production_authorized'],False)
                    self.assertIs(supp_css['live_evidence_required'],True)
                    old_rule=b'  position:sticky;top:96px;align-self:start;\n'
                    new_rule=b'  position:static;align-self:start;\n'
                    self.assertEqual(prior_css_bytes.count(old_rule),1)
                    static_related_bytes=prior_css_bytes.replace(old_rule,new_rule,1)
                    if actual == static_related_bytes:
                        self.assertEqual((supp_css['current_source_blob_sha'],supp_css['current_source_sha256'],
                                          supp_css['current_source_bytes']),(blob,observed_sha,len(actual)))
                    else:
                        sem_css_path=ROOT/'docs/release-coverage/pr1354-tour-highlights-css-semantic-classes-successor-20261231.json'
                        sem_css=json.loads(sem_css_path.read_text())
                        self.assertEqual(sem_css['contract'],'mad4b.journey-css-semantic-classes-successor-exact-source-review.v1')
                        self.assertEqual(sem_css['source_path'],path)
                        self.assertEqual(sem_css['prior_source_blob_sha'],supp_css['current_source_blob_sha'])
                        self.assertEqual(sem_css['prior_source_review_sha256'],hashlib.sha256(supp_css_path.read_bytes()).hexdigest())
                        self.assertIs(sem_css['authorizing'],False)
                        self.assertIs(sem_css['production_authorized'],False)
                        self.assertIs(sem_css['live_evidence_required'],True)
                        semantic_bytes=static_related_bytes
                        for old_sel,new_sel in (
                            (b'.elementor-element-d90c3d1',b'.mad4b-tour-highlights'),
                            (b'.elementor-element-975121c',b'.mad4b-journey-summary'),
                            (b'.elementor-element-6190bab',b'.mad4b-journey-places'),
                            (b'.elementor-element-9ff747a',b'.mad4b-journey-story'),
                        ):
                            semantic_bytes=semantic_bytes.replace(old_sel,new_sel)
                        self.assertEqual(actual,semantic_bytes)
                    matches=[x for x in coverage['reviewed_changes']
                             if x['path']==path and x['source_blob_sha']==blob]
                    self.assertEqual(len(matches),1,path)
                    self.assertEqual(matches[0]['status'],'reviewed_for_ci_only')
                    self.assertIs(matches[0]['production_authorized'],False)
                    self.assertTrue(matches[0]['live_evidence_required'])
                    return
                self.assertEqual(actual,prior_css_bytes)
                self.assertEqual((new_proof['current_source_blob_sha'],new_proof['current_source_sha256'],
                                  new_proof['current_source_bytes']),(blob,observed_sha,len(actual)))
                for key,value in (('authorizing',False),('production_authorized',False),
                                  ('original313_signed_receipts_issued',False),
                                  ('live_evidence_required',True),
                                  ('no_editorial_source_mutation',True)):
                    self.assertIs(new_proof[key],value)
                self.assertIn('tests/test_tour_highlights_css_semantic_slots.py',new_proof['regression_tests'])
                matches=[x for x in coverage['reviewed_changes']
                         if x['path']==path and x['source_blob_sha']==blob]
                self.assertEqual(len(matches),1,path)
                self.assertEqual(matches[0]['prior_source_blob_sha'],historical_blob)
                self.assertEqual(matches[0]['status'],'reviewed_for_ci_only')
                self.assertIs(matches[0]['production_authorized'],False)
                self.assertTrue(matches[0]['live_evidence_required'])
                self.assertIn('tests/test_tour_highlights_css_semantic_slots.py',matches[0]['regression_tests'])
                return
            # The frozen PR813/814 successor manifest remains immutable.
            # Only the exact newer Unicode-whitespace presenter receives an
            # additive second certificate, with independent source/QA proof.
            if path.endswith('/class-mad4b-scp-tour-highlights-v1.php'):
                supp_php=json.loads((ROOT/'docs/release-coverage/'
                    'pr1353-tour-highlights-related-group-helper-successor-20261231.json').read_text())
                self.assertEqual(supp_php['contract'],'mad4b.journey-related-group-helper-successor-exact-source-review.v1')
                self.assertEqual(supp_php['source_path'],path)
                self.assertEqual((supp_php['current_source_blob_sha'],supp_php['current_source_sha256'],
                                  supp_php['current_source_bytes']),(blob,observed_sha,len(actual)))
                self.assertIs(supp_php['authorizing'],False)
                self.assertIs(supp_php['production_authorized'],False)
                self.assertIs(supp_php['live_evidence_required'],True)
                helper=b'    public static function is_inside_related_group():bool {\n        return !empty(self::$relatedGroupStack) && (bool)end(self::$relatedGroupStack);\n    }\n\n'
                self.assertEqual(actual.count(helper),1)
                coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
                matches=[x for x in coverage['reviewed_changes']
                         if x['path']==path and x['source_blob_sha']==blob]
                self.assertEqual(len(matches),1,path)
                self.assertEqual(matches[0]['status'],'reviewed_for_ci_only')
                self.assertIs(matches[0]['production_authorized'],False)
                self.assertTrue(matches[0]['live_evidence_required'])
                return
            if path.endswith('/assets/tour-journey-split-v3.css'):
                base_css=self.git_source('e13c2d4211b43ce7fa256323ffde20d24ab0f8b6',path)
                portable_css=base_css.replace(b'var(--e-global-color-3a5c55e,',b'var(--m4-surface-soft,').replace(b'var(--e-global-color-62e8100,',b'var(--m4-surface-cold,').replace(b'var(--e-global-color-80789f7,',b'var(--m4-surface-warm,')
                self.assertEqual(actual,portable_css)
                self.assertEqual(
                    (blob,observed_sha),
                    ('c768a276cbe35aa75278b909486d3c4c75ba4f5c',
                     '2d24774b818f53e80a87ddf2943b29038b40179410427790db8743c52e11c3b5')
                )
                coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
                matches=[x for x in coverage['reviewed_changes']
                         if x['path']==path and x['source_blob_sha']==blob]
                self.assertEqual(len(matches),1,path)
                self.assertEqual(matches[0]['status'],'reviewed_for_ci_only')
                self.assertIs(matches[0]['production_authorized'],False)
                self.assertTrue(matches[0]['live_evidence_required'])
                return
            self.assertTrue(path.endswith(
                '/class-mad4b-scp-tour-highlights-presentation-v1.php'))
            proof=json.loads((ROOT/'docs/release-coverage/'
                'pr814-tour-highlights-visible-text-successor-20261115.json').read_text())
            historical=(ROOT/'docs/release-coverage/'
                'pr814-journey-source-successors-20261115.json').read_bytes()
            self.assertEqual(proof['contract'],
                'mad4b.journey-visible-text-successor-exact-source-review.v1')
            self.assertEqual(proof['source_path'],path)
            self.assertEqual(proof['historical_source_blob_sha'],row['git_blob_sha'])
            self.assertEqual(proof['historical_manifest_sha256'],
                hashlib.sha256(historical).hexdigest())
            self.assertEqual(proof['successor_source_commit'],
                '424b0c9c1377eb62dad8ccdb04e5ed85fd82dd59')
            self.assertEqual(actual,self.git_source(proof['successor_source_commit'],path))
            for key,value in (('authorizing',False),('production_authorized',False),
                              ('original313_signed_receipts_issued',False),
                              ('live_evidence_required',True),
                              ('no_editorial_source_mutation',True)):
                self.assertIs(proof[key],value)
            self.assertIn('scripts/qa/tour-highlights-visible-text-contract.php',
                proof['regression_tests'])
            self.assertEqual(
                [(x['site'],x['approved_tour_card_count'],x['blank_cards'])
                 for x in proof['live_readback']['sites']],
                [('tours.dev.mad4b.com',17,0),('wayfatours.com',17,0)])
            expected=(proof['current_bytes'],proof['current_sha256'],
                      proof['current_blob_sha'])
        self.assertEqual((len(actual),observed_sha,blob),expected)
        self.assertIn('tests/test_journey_successor_no_regression.py',row['regression_tests'])
        # New executable PHP source must additionally have the independent
        # exact-blob review, not only the non-authorizing manifest.
        if path.endswith('.php'):
            coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
            matches=[x for x in coverage['reviewed_changes']
                     if x['path']==path and x['source_blob_sha']==blob]
            self.assertEqual(len(matches),1,path)
            self.assertEqual(matches[0]['status'],'reviewed_for_ci_only')
            self.assertIs(matches[0]['production_authorized'],False)
            self.assertTrue(matches[0]['live_evidence_required'])

    def peel_reviewed_neutral_dfsb_successor(self, actual):
        """Reverse only the exact-source-reviewed neutral adapter bootstrap.

        This source-ancestry proof is not a runtime compatibility certificate.
        The historical ETG bootstrap and immutable earlier reviews stay intact.
        """
        # Normalize only the paired numeric release declarations. All executable
        # bootstrap bytes remain subject to the exact historical blob proof.
        import sys
        sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version, version_spans, version_tuple
        parsed = version_spans(actual)
        if parsed and version_tuple(parsed[0]) > (0, 4, 145):
            normalized = replace_version(actual, b'0.4.145')
            self.assertIsNotNone(normalized)
            actual = normalized
        canonical=(
            b"require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-dfsb-adapter.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-dfsb-write-adapter.php';\n"
        )
        if canonical not in actual:
            return actual
        self.assertEqual(actual.count(canonical),1,'neutral DFSB bootstrap must be unique')
        coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
        blob=hashlib.sha1(b'blob '+str(len(actual)).encode('ascii')+b'\0'+actual).hexdigest()
        records=[r for r in coverage['reviewed_changes']
                 if r['path']==MAIN and r['source_blob_sha']==blob]
        self.assertEqual(len(records),1,'Neutral DFSB successor lacks exact-source CI review')
        record=records[0]
        self.assertEqual(record['status'],'reviewed_for_ci_only')
        self.assertIs(record['production_authorized'],False)
        self.assertIs(record['live_evidence_required'],True)
        self.assertIn('tests/dfsb-read-adapter-original-hermetic.php',record['regression_tests'])
        historical=(
            b"require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-etg-dfsb-adapter.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-etg-dfsb-write-adapter.php';\n"
        )
        return actual.replace(canonical,historical,1)

    def peel_reviewed_destination_route_successor(self, actual):
        """Peel only the reviewed route bootstrap and numeric release bump.

        The prior Firecrawl, public-kernel and PR813/814 certificates remain
        immutable. Any unreviewed bootstrap mutation must fail closed.
        """
        # Exact additive successor: make the shared native breakpoint owner
        # available before the optional public-document kernel can early-return,
        # and retire the old shared DFSB bootstrap in favor of the ETG adapter.
        browser_owner=(
            b'// Shared read-only viewport planner is required by public CSS consumers\n'
            b'// even when the lightweight public document kernel owns the request.\n'
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-browser-context-coverage.php';\n\n"
        )
        legacy_dfsb=b"require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-dfsb-adapter.php';\n"
        if browser_owner in actual or legacy_dfsb not in actual:
            self.assertEqual(actual.count(browser_owner),1,'shared breakpoint owner bootstrap must be exact')
            self.assertEqual(actual.count(legacy_dfsb),0,'retired DFSB adapter must not be bootstrapped')
            coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
            blob=hashlib.sha1(b'blob '+str(len(actual)).encode('ascii')+b'\0'+actual).hexdigest()
            records=[x for x in coverage['reviewed_changes'] if x['path']==MAIN and x['source_blob_sha']==blob]
            self.assertEqual(len(records),1,'Bootstrap breakpoint/DFSB successor lacks exact-source CI review')
            self.assertEqual(records[0]['status'],'reviewed_for_ci_only')
            self.assertIs(records[0]['production_authorized'],False)
            self.assertTrue(records[0]['live_evidence_required'])
            self.assertIn('wp-content/plugins/mad4b-site-control-plane/tests/public-document-kernel-source-contract.py',records[0]['regression_tests'])
            actual=actual.replace(browser_owner,b'',1)
            etg=b"require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-etg-dfsb-adapter.php';\n"
            self.assertEqual(actual.count(etg),1)
            actual=actual.replace(etg,etg+legacy_dfsb,1)
        route=(
            b'// Register destination archive routing before foreign REST zero-touch fastpaths.\n'
            b"require_once __DIR__ . '/includes/mad4b-destination-taxonomy-query-fix.php';\n"
        )
        if route not in actual and b'0.4.131' not in actual:
            return actual
        self.assertEqual(actual.count(route),1)
        # Numeric releases can advance without changing the historical route.
        # Reverse only the two matched version declarations; the existing exact
        # reviewed blob and immutable predecessor checks still cover every byte.
        import re
        header=re.findall(rb'^ \* Version: (0\.4\.[0-9]+)$',actual,re.M)
        constant=re.findall(rb"^define\( 'MAD4B_SCP_VERSION', '(0\.4\.[0-9]+)' \);$",actual,re.M)
        self.assertEqual(len(header),1)
        self.assertEqual(header,constant)
        version=header[0]
        self.assertGreaterEqual(int(version.rsplit(b'.',1)[1]),131)
        self.assertEqual(actual.count(version),2)
        actual=actual.replace(b' * Version: '+version,b' * Version: 0.4.131',1)
        actual=actual.replace(b"define( 'MAD4B_SCP_VERSION', '"+version+b"' );",b"define( 'MAD4B_SCP_VERSION', '0.4.131' );",1)
        self.assertEqual(actual.count(b'0.4.131'),2)
        coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
        blob=hashlib.sha1(b'blob '+str(len(actual)).encode('ascii')+b'\0'+actual).hexdigest()
        matches=[r for r in coverage['reviewed_changes']
                 if r['path']==MAIN and r['source_blob_sha']==blob]
        self.assertEqual(len(matches),1,'Destination route bootstrap lacks exact-source CI review')
        self.assertIs(matches[0]['production_authorized'],False)
        self.assertIn('tests/test_are_destination_taxonomy_query_fix.php',matches[0]['regression_tests'])
        prior=actual.replace(route,b'',1).replace(b'0.4.131',b'0.4.130')
        predecessor_blob=hashlib.sha1(b'blob '+str(len(prior)).encode('ascii')+b'\0'+prior).hexdigest()
        self.assertEqual(predecessor_blob,'b7c70815808536de5a9b063c2e6d0889788c42d1')
        return prior

    def peel_reviewed_environment_admission_successor(self, actual):
        """Reverse only the byte-certified environment admission change.

        Historical Firecrawl/PR813/814 certificates are not repinned; their
        original source bytes must still be reconstructed exactly.
        """
        additions = (
            (
                b"            || 0 === strpos( $mad4b_scp_early_rest_path, '/mad4b-content-readiness/v1/' )",
                b"            || ( 'staging' === wp_get_environment_type() && 0 === strpos( $mad4b_scp_early_rest_path, '/mad4b-content-readiness/v1/' ) )",
            ),
            (
                b"// Readiness routes are registered across environments; each endpoint retains\n// its existing capability checks and external-delivery policy.\n{",
                b"// Readiness Pre-Activation is staged as an additive capability only.\nif ( 'staging' === wp_get_environment_type() ) {",
            ),
            (
                b"if ( class_exists('MAD4B_Company_Portfolio_Manager_V1', false)\n    && MAD4B_Company_Portfolio_Manager_V1::staging() ) {\n\t// Company Management verifies enrolled identity and host-ledger authority.",
                b"if ( 'staging' === wp_get_environment_type() ) {\n\t// Company Communication is loaded by the Company Management Add-on.\n",
            ),
            (
                b"if ( class_exists('MAD4B_SCP_Readiness_Integrations', false) ) {",
                b"if ( 'staging' === wp_get_environment_type() ) {",
            ),
        )
        for current, historic in additions:
            self.assertEqual(actual.count(current), 1, 'Environment admission delta not exact')
            actual = actual.replace(current, historic, 1)
        self.assertEqual(
            actual, self.git_source('f81263d3a4f2931d75316e7cdec4576b54da3d26', MAIN),
            'Environment admission reconstruction differs from reviewed predecessor',
        )
        return actual

    def peel_reviewed_tenant_native_ownership_bridge(self, actual):
        """Peel only the CI-reviewed 0.4.214 tenant native ownership bridge."""
        perf_planner = (
            b"if ( file_exists( __DIR__ . '/includes/class-mad4b-scp-perf-parity-audit.php' ) ) { require_once __DIR__ . '/includes/class-mad4b-scp-perf-parity-audit.php'; }\n"
            b"if ( file_exists( __DIR__ . '/includes/class-mad4b-scp-site-optimization-planner.php' ) ) { require_once __DIR__ . '/includes/class-mad4b-scp-site-optimization-planner.php'; }\n"
        )
        if perf_planner in actual:
            self.assertEqual(actual.count(perf_planner), 1, 'Perf parity/planner bootstrap count invalid')
            import sys
            sys.path.insert(0, str(ROOT / 'tools'))
            from reviewed_version_equivalence import replace_version, version_only_forward
            norm_pp = replace_version(actual, b'0.4.216')
            self.assertIsNotNone(norm_pp, 'Perf parity/planner bootstrap version invalid')
            if actual != norm_pp:
                self.assertTrue(version_only_forward(norm_pp, actual))
            pp_blob = hashlib.sha1(b'blob ' + str(len(norm_pp)).encode('ascii') + b'\0' + norm_pp).hexdigest()
            coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
            pp_records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == pp_blob]
            self.assertEqual(len(pp_records), 1, 'Perf parity/planner bootstrap lacks exact-source CI review')
            self.assertEqual(pp_records[0]['status'], 'reviewed_for_ci_only')
            self.assertIs(pp_records[0]['production_authorized'], False)
            actual = actual.replace(perf_planner, b'', 1)
        bridge = (
            b"\n/* MAD4B_TENANT_NATIVE_OWNERSHIP_BRIDGE */\n"
            b"foreach (['mad4b-commerce', 'mad4b-platform'] as $mad4b_owner_slug) {\n"
            b"    $mad4b_owner_dir = dirname(__DIR__) . '/' . $mad4b_owner_slug;\n"
            b"    foreach (['class-mad4b-native-migrated-mu-loader.php', 'class-mad4b-explicit-shim-registry.php'] as $mad4b_inc) {\n"
            b"        $mad4b_inc_path = $mad4b_owner_dir . '/includes/' . $mad4b_inc;\n"
            b"        if (is_file($mad4b_inc_path) && is_readable($mad4b_inc_path)) {\n"
            b"            require_once $mad4b_inc_path;\n"
            b"        }\n"
            b"    }\n"
            b"}\n"
            b"unset($mad4b_owner_slug, $mad4b_owner_dir, $mad4b_inc, $mad4b_inc_path);\n"
        )
        if bridge not in actual:
            return actual
        self.assertEqual(actual.count(bridge), 1, 'Tenant native ownership bridge count invalid')
        import sys
        sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version
        normalized = replace_version(actual, b'0.4.214')
        self.assertIsNotNone(normalized, 'Tenant native ownership bridge version invalid')
        blob = hashlib.sha1(b'blob ' + str(len(normalized)).encode('ascii') + b'\0' + normalized).hexdigest()
        coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
        records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == blob]
        self.assertEqual(len(records), 1, 'Tenant native ownership bridge lacks exact-source CI review')
        self.assertEqual(records[0]['status'], 'reviewed_for_ci_only')
        self.assertIs(records[0]['production_authorized'], False)
        return actual.replace(bridge, b'', 1)

    def peel_entity_label_and_dynamic_enrichment_successor(self, actual):
        """Reverse only the reviewed additive entity-label enricher and Dynamic Enrichment wiring."""
        enricher = (
            b"// Additive, bounded ID->Title/Name enricher for MAD4B REST/MCP responses.\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-entity-label-enricher-v1.php';\n"
        )
        dyn_footer = (
            b"\nrequire_once __DIR__ . '/includes/class-mad4b-scp-dynamic-enrichment-rules.php';\n"
            b"MAD4B_SCP_Dynamic_Enrichment_Rules::register();\n"
            b"\nrequire_once __DIR__ . '/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php';\n"
            b"MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::register();\n"
        )
        if enricher not in actual and dyn_footer not in actual:
            return actual
        self.assertEqual(actual.count(enricher), 1, 'Entity label enricher require count invalid')
        self.assertEqual(actual.count(dyn_footer), 1, 'Dynamic enrichment registration count invalid')
        import sys
        sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version, version_only_forward
        normalized = replace_version(actual, b'0.4.214')
        self.assertIsNotNone(normalized, 'Entity label / Dynamic enrichment version invalid')
        blob = hashlib.sha1(b'blob ' + str(len(normalized)).encode('ascii') + b'\0' + normalized).hexdigest()
        self.assertEqual(blob, '1e8f3c139d8be9635c3dda81de90757c3de96794', 'Unexpected entity-label / dynamic-enrichment bootstrap bytes')
        if actual != normalized:
            self.assertTrue(version_only_forward(normalized, actual))
        coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
        records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == blob]
        self.assertEqual(len(records), 1, 'Entity label / Dynamic enrichment lacks exact-source CI review')
        self.assertEqual(records[0]['status'], 'reviewed_for_ci_only')
        self.assertIs(records[0]['production_authorized'], False)
        self.assertIs(records[0]['live_evidence_required'], True)
        actual = actual.replace(enricher, b'', 1)
        actual = actual.replace(dyn_footer, b'', 1)
        return actual

    def peel_site_promotion_controller_successor(self, actual):
        """Reverse only the independently reviewed 0.4.214 site-promotion wiring delta."""
        import sys
        sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version, version_spans, version_tuple, version_only_forward
        parsed = version_spans(actual)
        if not parsed or version_tuple(parsed[0]) < (0, 4, 214):
            return actual
        normalized = replace_version(actual, b'0.4.214')
        blob = hashlib.sha1(b'blob ' + str(len(normalized)).encode('ascii') + b'\0' + normalized).hexdigest()
        self.assertEqual(blob, '848bc665b6d1c15711f0468e41c8fda26a57b32a', 'Unexpected site promotion bootstrap bytes')
        if actual != normalized:
            self.assertTrue(version_only_forward(normalized, actual))
        coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
        records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == blob]
        self.assertEqual(len(records), 1)
        self.assertEqual(records[0]['status'], 'reviewed_for_ci_only')
        self.assertIs(records[0]['production_authorized'], False)
        self.assertIs(records[0]['live_evidence_required'], True)
        self.assertIn(
            'wp-content/plugins/mad4b-site-control-plane/tests/pr1347-readiness-regression-contract.py',
            records[0]['regression_tests'],
        )
        req_anchor = b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-production-readiness-evaluator.php';\n"
        req_insertion = (
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-controller.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-activation-policy-audit.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-provenance.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-registry.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-snapshot.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-rewrite.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-smoke.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-admin.php';\n"
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ability-categories.php';\n"
        )
        boot_anchor = b"MAD4B_SCP_Production_Readiness_Evaluator::boot();\n"
        boot_insertion = (
            b"MAD4B_SCP_Site_Promotion_Controller::boot();\n"
            b"MAD4B_SCP_Activation_Policy_Audit::init();\n"
            b"MAD4B_SCP_Site_Promotion_Registry::boot();\n"
            b"MAD4B_SCP_Ability_Categories::boot();\n"
            b"MAD4B_SCP_Site_Promotion_Admin::boot();\n"
        )
        self.assertEqual(actual.count(req_anchor + req_insertion), 1, 'Site promotion require_once block not exact')
        self.assertEqual(actual.count(boot_anchor + boot_insertion), 1, 'Site promotion boot block not exact')
        peeled = actual.replace(req_anchor + req_insertion, req_anchor, 1)
        peeled = peeled.replace(boot_anchor + boot_insertion, boot_anchor, 1)
        return peeled

    def peel_pr1359_perf_and_route_bootstrap(self, actual):
        """Reverse only the exact CI-reviewed PR #1359 SCP 0.4.262 delta."""
        early_rest = (
            b"\t\t\t|| '/mad4b-scp/v1' === $mad4b_scp_early_rest_path\n"
            b"\t\t\t|| 0 === strpos( $mad4b_scp_early_rest_path, '/mad4b-scp/v1/' )\n"
        )
        cli_anchor = (
            b"if ( ! defined( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON' )\n"
            b"    && ( ! defined( 'WP_CLI' ) || ! WP_CLI )\n"
        )
        cli_restored = (
            b"if ( ! defined( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON' )\n"
            b"    && PHP_SAPI !== 'cli'\n"
            b"    && ( ! defined( 'WP_CLI' ) || ! WP_CLI )\n"
        )
        perf_edge = (
            b"if ( file_exists( __DIR__ . '/includes/class-mad4b-scp-perf-edge-diagnostics.php' ) ) { "
            b"require_once __DIR__ . '/includes/class-mad4b-scp-perf-edge-diagnostics.php'; }\n"
        )
        orchestrator = (
            b"require_once __DIR__ . '/includes/class-mad4b-scp-tour-stay-orchestrator.php';\n"
        )
        if not any(b in actual for b in (early_rest, perf_edge, orchestrator)):
            return actual
        raw_blob = hashlib.sha1(b'blob ' + str(len(actual)).encode('ascii') + b'\0' + actual).hexdigest()
        coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
        records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == raw_blob]
        if not records:
            import sys
            sys.path.insert(0, str(ROOT / 'tools'))
            from reviewed_version_equivalence import replace_version, version_only_forward
            norm = replace_version(actual, b'0.4.262')
            self.assertIsNotNone(norm, 'PR #1359 perf/route bootstrap version invalid')
            self.assertTrue(version_only_forward(norm, actual), 'PR #1359 perf/route bootstrap mutated beyond version')
            norm_blob = hashlib.sha1(b'blob ' + str(len(norm)).encode('ascii') + b'\0' + norm).hexdigest()
            records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == norm_blob]
        self.assertEqual(len(records), 1, 'PR #1359 perf/route bootstrap lacks exact-source CI review')
        self.assertEqual(records[0]['status'], 'reviewed_for_ci_only')
        self.assertIs(records[0]['production_authorized'], False)
        for marker, label in (
            (early_rest, 'early /mad4b-scp/v1 REST guard'),
            (cli_anchor, 'early zero-touch CLI anchor'),
            (perf_edge, 'perf-edge diagnostics require'),
            (orchestrator, 'tour-stay orchestrator require'),
        ):
            self.assertEqual(actual.count(marker), 1, f'PR #1359 {label} count invalid')
        actual = actual.replace(early_rest, b'', 1)
        actual = actual.replace(cli_anchor, cli_restored, 1)
        actual = actual.replace(perf_edge, b'', 1)
        actual = actual.replace(orchestrator, b'', 1)
        return actual

    def peel_stay_preview_diagnostics_bootstrap(self, actual):
        actual = self.peel_pr1359_perf_and_route_bootstrap(actual)
        import sys as _sys
        _sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version as _rv, version_only_forward as _vof
        _norm_head = _rv(actual, b'0.4.251')
        cur_sha = hashlib.sha256(_norm_head).hexdigest() if _norm_head is not None else ''
        cur_blob_head = hashlib.sha1(b'blob ' + str(len(_norm_head)).encode('ascii') + b'\0' + _norm_head).hexdigest() if _norm_head is not None else ''
        if (cur_blob_head == 'c6fc41d044fd69bde5957d37871942e601dca421'
                and cur_sha == 'a4113c7afa539c031a450d7a7df57919d7071027695e8e8ccdca0691711d08ed'
                and (_norm_head == actual or _vof(_norm_head, actual))):
            cov = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
            recs = [r for r in cov['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == cur_blob_head]
            self.assertEqual(len(recs), 1, 'PR #1358 bootstrap lacks exact-source CI review')
            self.assertEqual(recs[0]['status'], 'reviewed_for_ci_only')
            self.assertIs(recs[0]['production_authorized'], False)
            self.assertIs(recs[0]['live_evidence_required'], True)
            actual = self.git_source('e13c2d4211b43ce7fa256323ffde20d24ab0f8b6', MAIN)
        block = (
            b"\n// Report the denial reason and rating provenance only to the protected preview.\n"
            b"add_filter('mad4b_stay_preview_diagnostics',static function(array $report,int $rate):array{\n"
            b"    if(!current_user_can('commerce_manage_pricing'))return $report;\n"
            b"    $report['rate_guarded']=(bool)get_post_meta($rate,'_mad4b_booking_guard',true);\n"
            b"    foreach($report['stages'] as $key=>$stage){\n"
            b"        foreach($stage['eligible'] as $id){\n"
            b"            $rating=get_post_meta($id,'_mad4b_web_rating_source_v1',true);\n"
            b"            if(is_string($rating))$rating=json_decode($rating,true);\n"
            b"            $report['stages'][$key]['properties'][$id]=[\n"
            b"                'guarded'=>(bool)get_post_meta($id,'_mad4b_booking_guard',true),\n"
            b"                'verified_stars'=>(int)($rating['stars']??0)\n"
            b"            ];\n"
            b"        }\n"
            b"    }\n"
            b"    return $report;\n"
            b"},10,2);\n"
        )
        if block in actual:
            self.assertEqual(actual.count(block), 1, 'Stay preview diagnostics filter count invalid')
            import sys
            sys.path.insert(0, str(ROOT / 'tools'))
            from reviewed_version_equivalence import replace_version, version_only_forward
            norm_cur = replace_version(actual, b'0.4.250')
            self.assertIsNotNone(norm_cur, 'Stay preview diagnostics filter version invalid')
            if actual != norm_cur:
                self.assertTrue(version_only_forward(norm_cur, actual))
            cur_blob = hashlib.sha1(b'blob ' + str(len(norm_cur)).encode('ascii') + b'\0' + norm_cur).hexdigest()
            coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
            records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == cur_blob]
            self.assertEqual(len(records), 1, 'Stay preview diagnostics filter lacks exact-source CI review')
            self.assertEqual(records[0]['status'], 'reviewed_for_ci_only')
            self.assertIs(records[0]['production_authorized'], False)
            actual = actual.replace(block, b'', 1)
        return actual

    def peel_unit_media_parity_and_admin_bar_bootstrap(self, actual):
        block = (
            b"\nrequire_once __DIR__ . '/includes/class-mad4b-scp-unit-media-parity-audit.php';\n"
            b"MAD4B_SCP_Unit_Media_Parity_Audit::register();\n"
            b"\nrequire_once __DIR__ . '/includes/class-mad4b-scp-admin-bar-page-context.php';\n"
            b"MAD4B_SCP_Admin_Bar_Page_Context::register();\n"
        )
        if block in actual:
            self.assertEqual(actual.count(block), 1, 'Unit parity/admin bar bootstrap count invalid')
            raw_blob = hashlib.sha1(b'blob ' + str(len(actual)).encode('ascii') + b'\0' + actual).hexdigest()
            coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
            records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == raw_blob]
            if not records:
                import sys
                sys.path.insert(0, str(ROOT / 'tools'))
                from reviewed_version_equivalence import replace_version, version_only_forward
                norm = replace_version(actual, b'0.4.248')
                self.assertIsNotNone(norm, 'Unit parity/admin bar bootstrap version invalid')
                self.assertTrue(version_only_forward(norm, actual), 'Unit parity/admin bar bootstrap mutated beyond version')
                norm_blob = hashlib.sha1(b'blob ' + str(len(norm)).encode('ascii') + b'\0' + norm).hexdigest()
                records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == norm_blob]
            self.assertEqual(len(records), 1, 'Unit parity/admin bar bootstrap lacks exact-source CI review')
            self.assertEqual(records[0]['status'], 'reviewed_for_ci_only')
            self.assertIs(records[0]['production_authorized'], False)
            actual = actual.replace(block, b'', 1)
        return actual

    def peel_agentic_alerts_bootstrap(self, actual):
        actual = self.peel_stay_preview_diagnostics_bootstrap(actual)
        actual = self.peel_unit_media_parity_and_admin_bar_bootstrap(actual)
        agentic_alerts = (
            b"\nrequire_once __DIR__ . '/includes/class-mad4b-scp-agentic-discovery-alerts.php';\n"
            b"MAD4B_SCP_Agentic_Discovery_Alerts::register();\n"
        )
        if agentic_alerts in actual:
            self.assertEqual(actual.count(agentic_alerts), 1, 'Agentic discovery alerts bootstrap count invalid')
            import sys
            sys.path.insert(0, str(ROOT / 'tools'))
            from reviewed_version_equivalence import replace_version, version_only_forward
            norm_ag = replace_version(actual, b'0.4.216')
            self.assertIsNotNone(norm_ag, 'Agentic discovery alerts bootstrap version invalid')
            if actual != norm_ag:
                self.assertTrue(version_only_forward(norm_ag, actual))
            ag_blob = hashlib.sha1(b'blob ' + str(len(norm_ag)).encode('ascii') + b'\0' + norm_ag).hexdigest()
            coverage = json.loads((ROOT / 'governance/production-readiness/capability-coverage.json').read_text())
            ag_records = [r for r in coverage['reviewed_changes'] if r['path'] == MAIN and r['source_blob_sha'] == ag_blob]
            self.assertEqual(len(ag_records), 1, 'Agentic discovery alerts bootstrap lacks exact-source CI review')
            self.assertEqual(ag_records[0]['status'], 'reviewed_for_ci_only')
            self.assertIs(ag_records[0]['production_authorized'], False)
            actual = actual.replace(agentic_alerts, b'', 1)
        return actual

    def peel_native_phase_diagnostics_successor(self, actual):
        actual = self.peel_agentic_alerts_bootstrap(actual)
        """Reconstruct only the independently reviewed 0.4.184 bootstrap delta."""
        actual = self.peel_reviewed_tenant_native_ownership_bridge(actual)
        import sys
        sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version, version_spans, version_tuple, version_only_forward
        parsed=version_spans(actual)
        if not parsed or version_tuple(parsed[0]) < (0,4,184):
            return actual
        actual = self.peel_entity_label_and_dynamic_enrichment_successor(actual)
        actual = self.peel_site_promotion_controller_successor(actual)
        successor=self.git_source('b0c3bc3a3a72eb5292f4613ac3ed6a82ebe65bd5', MAIN)
        predecessor=self.git_source('1cd06274f45512ed9f7872a7e59596016f59e3f9', MAIN)
        normalized=replace_version(actual,b'0.4.184')
        self.assertEqual(normalized,successor,'Unexpected native diagnostics bootstrap bytes')
        if actual!=successor:
            self.assertTrue(version_only_forward(successor,actual))
        blob=hashlib.sha1(b'blob '+str(len(successor)).encode('ascii')+b'\0'+successor).hexdigest()
        self.assertEqual(blob,'ff0e0886cfca0880a4be74058b414fb6ac265a00')
        coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
        records=[r for r in coverage['reviewed_changes'] if r['path']==MAIN and r['source_blob_sha']==blob]
        self.assertEqual(len(records),1)
        self.assertEqual(records[0]['status'],'reviewed_for_ci_only')
        self.assertIs(records[0]['production_authorized'],False)
        self.assertIs(records[0]['live_evidence_required'],True)
        self.assertIn('tests/native_runtime_diagnostics_contract.py',records[0]['regression_tests'])
        anchor=b"define( 'MAD4B_SCP_DIR', plugin_dir_path( __FILE__ ) );\n"
        insertion=(
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-phase-diagnostics.php';\n"
            b"MAD4B_SCP_Runtime_Phase_Diagnostics::boot();\n"
        )
        self.assertEqual(predecessor.count(anchor),1)
        self.assertEqual(successor.count(anchor+insertion),1)
        self.assertEqual(replace_version(predecessor.replace(anchor,anchor+insertion,1),b'0.4.184'),successor)
        return predecessor

    def peel_platform_route_ownership_migration(self, actual):
        actual = self.peel_agentic_alerts_bootstrap(actual)
        """Prove the exact ownership-only delta against the immutable fork base."""
        actual=self.peel_native_phase_diagnostics_successor(actual)
        route=(
            b'// Register destination archive routing before foreign REST zero-touch fastpaths.\n'
            b"require_once __DIR__ . '/includes/mad4b-destination-taxonomy-query-fix.php';\n"
        )
        marker=b"if ( ! defined( 'ABSPATH' ) ) { exit; }\n"
        # Earlier historical inputs already lack this hook. Only peel the
        # current release family, with an exact predecessor comparison.
        if route in actual:
            return actual
        import sys
        sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version, version_spans, version_tuple, version_only_forward
        parsed=version_spans(actual)
        if not parsed or version_tuple(parsed[0]) < (0,4,151):
            return actual
        # WCML 0.4.176 is an executable successor, never version-only.
        # Reconstruct the exact predecessor only after matching every byte
        # of the independently regression-tested successor.
        if version_tuple(parsed[0]) >= (0,4,176):
            successor=subprocess.check_output(['git','cat-file','blob',
                'e6707078b8e90ae222eb9526e062d2864029b056'],cwd=ROOT)
            predecessor=subprocess.check_output(['git','cat-file','blob',
                '515c5ec3594d300dee8fde8195b269e4d4f81fa3'],cwd=ROOT)
            self.assertEqual(replace_version(actual,b'0.4.176'),successor,
                             'Unexpected WCML bootstrap successor bytes')
            # Preserve all historical source certificates; the only new
            # executable delta is the exact eight-line WCML consumer.
            anchor=b"\tMAD4B_SCP_MCP_Request_Scope::bootstrap();\n\tunset(\n"
            self.assertEqual(predecessor.count(anchor),1)
            insertion=(
                b"\t// Native WCML preference continuity without booting management surfaces.\n"
                b"\tif ( 'foreign_admin_ajax' === $mad4b_scp_early_zero_touch_reason\n"
                b"\t\t&& 'wcml_switch_currency' === $mad4b_scp_early_action ) {\n"
                b"\t\trequire_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-profiles.php';\n"
                b"\t\trequire_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-context.php';\n"
                b"\t\trequire_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-preferences.php';\n"
                b"\t\tadd_action( 'wcml_switch_currency', array( 'MAD4B_SCP_Market_Preferences', 'native_wcml_manual' ), 10, 1 );\n"
                b"\t}\n"
            )
            self.assertEqual(replace_version(predecessor.replace(anchor,
                b"\tMAD4B_SCP_MCP_Request_Scope::bootstrap();\n"+insertion+b"\tunset(\n",1),
                b'0.4.176'),successor)
            actual=predecessor
            parsed=version_spans(actual)
        if parsed[0]!=b'0.4.151':
            normalized=replace_version(actual,b'0.4.151')
            self.assertIsNotNone(normalized)
            self.assertTrue(version_only_forward(normalized,actual))
            actual=normalized
        # The normalization is not admission: the exact migration predecessor
        # comparison below still proves every non-version byte.
        platform=ROOT/'wp-content/plugins/mad4b-platform/mad4b-platform.php'
        owner=ROOT/'wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php'
        legacy=ROOT/'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-destination-taxonomy-query-fix.php'
        self.assertIn(b'modules/presentation/mu-batch/mad4b-localized-destination-route.php',platform.read_bytes())
        self.assertIn(b'function mad4b_destination_taxonomy_query_fix(',owner.read_bytes())
        self.assertNotIn(b'function mad4b_destination_taxonomy_query_fix(',legacy.read_bytes())
        self.assertNotIn(b'add_filter(',legacy.read_bytes())
        self.assertEqual(actual.count(marker),1)
        self.assertEqual(actual.count(b'0.4.151'),2)
        prior=actual.replace(marker,marker+route,1).replace(b'0.4.151',b'0.4.150')
        self.assertEqual(prior,self.git_source('a38bff3d8c778fc6160d70a86896d0347bd6b9ad',MAIN),
                         'Unreviewed bytes outside the Platform route ownership migration')
        return prior

    def peel_reviewed_firecrawl_bootstrap(self, actual):
        """Verify the exact newer Firecrawl insertion before historical PR814 checks.

        This is source ancestry only; never a release or site-owner approval.
        """
        actual=self.peel_platform_route_ownership_migration(actual)
        actual=self.peel_reviewed_neutral_dfsb_successor(actual)
        actual=self.peel_reviewed_destination_route_successor(actual)
        insertion=(
            b"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-firecrawl-enrollment-client.php';\n"
            b"add_action('plugins_loaded', ['MAD4B_SCP_Firecrawl_Enrollment_Client','boot'], 5);\n"
        )
        if insertion not in actual:
            return actual
        self.assertEqual(actual.count(insertion),1)
        coverage=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
        blob=hashlib.sha1(b'blob '+str(len(actual)).encode()+b'\0'+actual).hexdigest()
        records=[r for r in coverage['reviewed_changes'] if r['path']==MAIN
                 and r['source_blob_sha']==blob]
        self.assertEqual(len(records),1,'Firecrawl bootstrap lacks exact-source CI review')
        self.assertIs(records[0]['production_authorized'],False)
        self.assertIn('wp-content/plugins/mad4b-site-control-plane/tests/firecrawl-enrollment-client.php',
                      records[0]['regression_tests'])
        historical=actual.replace(insertion,b'',1)
        historical=self.peel_reviewed_environment_admission_successor(historical)
        self.assertEqual(historical,self.git_source(
            'f81263d3a4f2931d75316e7cdec4576b54da3d26',MAIN),
            'Firecrawl bootstrap differs from the exact reviewed predecessor')
        return historical

    def remove_exact_reviewed_public_kernel_successor(self, actual):
        """Peel only the byte-certified, already-live public kernel source hook.

        The frozen PR813/PR814 certificate remains immutable. The new block
        is independently approved for CI parity only, never release authority.
        """
        actual=self.peel_reviewed_firecrawl_bootstrap(actual)
        path=ROOT/'docs/release-coverage/rc129-live-public-document-kernel-additive-bootstrap-20261124.json'
        proof=json.loads(path.read_text())
        self.assertEqual(proof['contract'],
                         'mad4b.rc129.live-public-document-kernel-additive-bootstrap-source.v1')
        self.assertEqual(proof['source_path'],MAIN)
        for field,value in (('previous_historical_certificate_unchanged',True),
                            ('new_write_capability',False),('production_authorized',False),
                            ('original_host_receipt_issued',False),('live_evidence_required',True)):
            self.assertIs(proof[field],value)
        # Historical rc129 certificate is immutable. Later reviewed bootstrap
        # successors must match an exact Git source before the original proof
        # is exercised on its historical bytes.
        if (len(actual),hashlib.sha256(actual).hexdigest()) != (
                proof['current_exact_source_bytes'],proof['current_exact_source_sha256']):
            successor_commit='736d2e098e3f0b9a1a28160c5b3bad60ea2dd8a4'
            successor=self.git_source(successor_commit,MAIN)
            self.assertEqual(actual,successor,
                'current bootstrap differs from exact reviewed successor')
            actual=self.git_source('405132eddaa873e68bbdc0128eaedc60027d0f00',MAIN)
        self.assertEqual((len(actual),hashlib.sha256(actual).hexdigest()),
                         (proof['current_exact_source_bytes'],proof['current_exact_source_sha256']))
        previous=proof['anchor_before'].encode()
        after=proof['anchor_after'].encode()
        self.assertEqual(actual.count(previous),1)
        self.assertEqual(actual.count(after),1)
        begin=actual.index(previous)+len(previous)
        finish=actual.index(after,begin)
        block=actual[begin:finish]
        self.assertEqual((len(block),hashlib.sha256(block).hexdigest()),
                         (proof['added_block_bytes'],proof['added_block_sha256']))
        self.assertEqual(block.count(b'MAD4B_SCP_Public_Document_Kernel::try_boot()'),1)
        old=actual[:begin]+actual[finish:]
        self.assertEqual((len(old),hashlib.sha256(old).hexdigest()),
                         (proof['previous_exact_source_bytes'],proof['previous_exact_source_sha256']))
        return old

    def reviewed_historical_main(self, actual):
        # PR813 added three small *independent* early privacy/reconciliation
        # hooks after the PR808 Tour Highlights overlay. Remove only these
        # exact SHA-bound additions before checking the historical certificate.
        meta=json.loads((ROOT/'docs/release-coverage/pr814-pr813-destination-preview-additive-20261114.json').read_text())['original_plugin_entry']
        self.assertEqual(meta['path'],MAIN)
        actual=self.remove_exact_reviewed_public_kernel_successor(actual)
        self.assertEqual((len(actual),hashlib.sha256(actual).hexdigest()),
                         (meta['current_bytes'],meta['current_sha256']))
        lines=actual.splitlines(True)
        for add in reversed(meta['additions']):
            pos=add['start_line']
            section=b''.join(lines[pos:pos+add['line_count']])
            self.assertEqual(hashlib.sha256(section).hexdigest(),add['sha256'])
            del lines[pos:pos+add['line_count']]
        historic=b''.join(lines)
        self.assertEqual((len(historic),hashlib.sha256(historic).hexdigest()),
                         (meta['historical_bytes'],meta['historical_sha256']))
        return historic

    def test_bootstrap_successor_ancestry_is_exact_without_release_admission(self):
        # Diagnostic provenance only. Do NOT substitute this for the separate
        # reviewed source/production-readiness requirement or historical tests.
        base = '405132eddaa873e68bbdc0128eaedc60027d0f00'
        successor = '736d2e098e3f0b9a1a28160c5b3bad60ea2dd8a4'
        commits = (
            '267f60940f6ebb3168a73938486c8a8050fc5784',
            '43cebdb4ecd57b4c7fc46883afa90dfd57e36218',
            'b13a221da52848f2bf938471ba8481be5ed77176',
            '052573fbd13a9deafb537c6b00eba3722fd1d52b',
            '84a5af038a9dbc96a7c3803c451123c95aebe89e',
            '05e9f4aabdc80a4485d1f5f7450f869c5524abac',
            '814d60e59233f60177e180f69678dca8ae34d952',
            successor,
        )
        prior = self.git_source(base, MAIN)
        self.assertEqual(hashlib.sha256(prior).hexdigest(),
                         'ff793c17e6271e230af30d3ca36efaf3e77160d322a90711dc36d026d0e541a4')
        # The historical public-kernel proof is still checked unchanged.
        self.remove_exact_reviewed_public_kernel_successor(prior)
        for commit in commits:
            subprocess.run(['git','merge-base','--is-ancestor',commit,successor],
                           cwd=ROOT,check=True)
            self.assertEqual(self.git_source(commit+'^',MAIN),prior,
                             'Unaccounted bootstrap predecessor '+commit)
            after=self.git_source(commit,MAIN)
            self.assertNotEqual(prior,after)
            prior=after
        blob=hashlib.sha1(b'blob '+str(len(prior)).encode('ascii')+b'\0'+prior).hexdigest()
        self.assertEqual(blob,'28395025ebca1cbf121aba60ac716023c06b786b')
        self.assertEqual(self.peel_reviewed_firecrawl_bootstrap((ROOT/MAIN).read_bytes()),prior)
        # No source admission is asserted here; the original exact-reviewed
        # current-source tests and release gates remain independently enforced.

    def test_native_phase_diagnostics_successor_rejects_any_other_delta(self):
        source=(ROOT/MAIN).read_bytes()
        prior=self.peel_native_phase_diagnostics_successor(source)
        self.assertEqual(prior,self.git_source('1cd06274f45512ed9f7872a7e59596016f59e3f9',MAIN))
        for changed in (source+b'\n',
                        source.replace(b'MAD4B_SCP_Runtime_Phase_Diagnostics::boot();',b'MAD4B_SCP_Runtime_Phase_Diagnostics::other();',1),
                        source.replace(b"MAD4B_SCP_Runtime_Phase_Diagnostics::boot();\n",b'',1)):
            self.assertNotEqual(changed,source)
            with self.assertRaises(AssertionError):
                self.peel_native_phase_diagnostics_successor(changed)

    def test_route_owner_proof_accepts_only_exact_forward_release_metadata(self):
        import sys
        sys.path.insert(0, str(ROOT / 'tools'))
        from reviewed_version_equivalence import replace_version
        source=(ROOT/MAIN).read_bytes()
        restored=self.peel_platform_route_ownership_migration(source)
        later=replace_version(source,b'0.4.9999')
        self.assertIsNotNone(later)
        self.assertEqual(self.peel_platform_route_ownership_migration(later),restored)
        for changed in (later+b'\n',
                        later.replace(b'foreign_admin_ajax',b'unguarded_ajax',1)):
            with self.assertRaises(AssertionError):
                self.peel_platform_route_ownership_migration(changed)

    def test_new_kernel_addition_is_exact_and_fails_on_mutation(self):
        source=(ROOT/MAIN).read_bytes()
        restored=self.remove_exact_reviewed_public_kernel_successor(source)
        self.assertEqual(hashlib.sha256(restored).hexdigest(),
                         '87007b03164b4de741920384431f22950870f9ff395654cbf28816ac1a5b6ef3')
        for changed in (source+b'\n',
                        source.replace(b'Public_Document_Kernel::try_boot()',
                                       b'Public_Document_Kernel::allow_all()',1),
                        source.replace(b'foreign_admin_ajax',b'unguarded_ajax',1)):
            with self.assertRaises(AssertionError):
                self.remove_exact_reviewed_public_kernel_successor(changed)

    def test_exact_old_bootstrap_reconstructed_with_only_three_new_lines(self):
        candidate=self.reviewed_historical_main((ROOT/MAIN).read_bytes())
        original=original_bootstrap_bytes(candidate)
        self.assertEqual(hashlib.sha256(original).hexdigest(),BASE_SHA256)
        self.assertEqual(hashlib.sha256(candidate).hexdigest(),CANDIDATE_SHA256)
        self.assertEqual(self.review['reviewed_bootstrap_sha256'],CANDIDATE_SHA256)
        self.assertEqual(candidate.count(ANCHOR+INSERT),1)
        self.assertEqual(len(INSERT.splitlines()),3)
        for altered in (candidate+b'\n',
                        candidate.replace(b'JetEngine AJAX',b'Unverified AJAX'),
                        original,
                        candidate.replace(INSERT,b'')):
            with self.assertRaises(SourceOverlayDenied):
                original_bootstrap_bytes(altered)

    def test_all_reviewed_source_files_retain_historical_and_exact_successor_proofs(self):
        self.assertEqual(self.review['contract'],'mad4b.pr814.tour-highlights-native-source-reconcile.v1')
        self.assertTrue(self.review['source_only'])
        for flag in ('installed_verified','migration_performed',
                     'editorial_source_facts_approved_by_default',
                     'original313_signed_receipts_issued','production_release_approved'):
            self.assertFalse(self.review[flag])
        rows=self.review['reviewed_files']
        self.assertEqual(len(rows),15)
        self.assertEqual(len({r['path'] for r in rows}),15)
        self.assertEqual(len(self.review['reviewed_files_prior_to_split_v3']),12)
        self.assertFalse(self.review['split_v3_browser_acceptance_run_during_this_merge'])
        self.assertFalse(self.review['split_v3_live_installation_verified_during_this_merge'])
        self.assertTrue(self.review['split_v3_source_only'])
        successor_paths={x['path'] for x in self.successors['exact_current_files']}
        self.assertEqual(len(successor_paths),8)
        historical_commit=self.successors['historical_base_commit']
        historical_split=self.successors['historical_split_commit']
        historical_successor=self.successors['historical_successor_commit']
        self.assertEqual(historical_commit,'fc0d6c49d43c6818f3da3e6de465d36e4a55050c')
        self.assertEqual(historical_split,self.review['pr813_split_v3_head'])
        self.assertEqual(historical_successor,'c2214ebb92bf9f007b9b2c82bff67c8dfdb5fa5f')
        for row in rows:
            path=row['path']
            with self.subTest(file=path):
                source=ROOT/path
                self.assertTrue(source.is_file() and not source.is_symlink())
                actual=source.read_bytes()
                if path==MAIN:
                    historical=self.reviewed_historical_main(actual)
                    self.assertEqual((len(historical),hashlib.sha256(historical).hexdigest()),
                                     (row['bytes'],row['sha256']))
                    continue
                if path not in successor_paths:
                    # Unchanged documents still match the original immutable
                    # source hash; no lookup against a later commit is needed.
                    self.assertEqual((len(actual),hashlib.sha256(actual).hexdigest()),
                                     (row['bytes'],row['sha256']))
                    continue
                # Preserve both frozen historical source manifests and their
                # source identities. Neither is repinned to the merged HEAD.
                if path.endswith('/class-mad4b-scp-tour-highlights-v1.php'):
                    old=self.git_source(historical_successor,path)
                    self.verify_hook_readiness_successor(row,old)
                elif path.endswith('/class-mad4b-scp-tour-highlights-presentation-v1.php'):
                    old=self.git_source(historical_successor,path)
                    self.verify_destination_preview_addition(row,old)
                else:
                    anchor=(historical_commit if path=='docs/tour-highlights-native-v1.md'
                            else historical_split)
                    old=self.git_source(anchor,path)
                    self.assertEqual((len(old),hashlib.sha256(old).hexdigest()),
                                     (row['bytes'],row['sha256']))
                if path in successor_paths:
                    self.current_successor_proof(path,actual)
                else:
                    self.assertEqual((len(actual),hashlib.sha256(actual).hexdigest()),
                                     (row['bytes'],row['sha256']))

    def verify_destination_preview_addition(self,row,actual):
        review=json.loads((ROOT/'docs/release-coverage/pr814-pr813-destination-preview-additive-20261114.json').read_text())
        item=review['presentation']
        self.assertEqual(item['path'],row['path'])
        self.assertEqual((item['historical_bytes'],item['historical_sha256']),
                         (row['bytes'],row['sha256']))
        self.assertEqual((len(actual),hashlib.sha256(actual).hexdigest()),
                         (item['current_bytes'],item['current_sha256']))
        lines=actual.splitlines(True)
        start=item['insertion_line']
        insertion=b''.join(lines[start:start+item['insertion_line_count']])
        self.assertEqual(hashlib.sha256(insertion).hexdigest(),item['insertion_sha256'])
        original=b''.join(lines[:start]+lines[start+item['insertion_line_count']:])
        self.assertEqual((len(original),hashlib.sha256(original).hexdigest()),
                         (row['bytes'],row['sha256']))
        self.assertFalse(review['production_release_approved'])

    def verify_hook_readiness_successor(self,row,actual):
        review=json.loads((ROOT/'docs/release-coverage/pr814-tour-highlights-hook-readiness-successor-20261114.json').read_text())
        self.assertEqual(review['contract'],'mad4b.pr814.tour-highlights-append-only-review.v1')
        self.assertEqual(review['historical_review'],'docs/release-coverage/pr814-pr813-tour-highlights-reconciled-20261113.json')
        self.assertEqual(review['path'],row['path'])
        self.assertEqual((review['historical_bytes'],review['historical_sha256']),
                         (row['bytes'],row['sha256']))
        self.assertEqual((len(actual),hashlib.sha256(actual).hexdigest()),
                         (review['current_bytes'],review['current_sha256']))
        self.assertTrue(review['source_only'])
        self.assertFalse(review['production_release_approved'])
        self.assertFalse(review['original313_signed_receipts_issued'])
        guard=(b'        // WordPress always supplies both hook APIs in a real site request.\n'
               b'        // During the native Plugins screen zero-touch bootstrap and hermetic\n'
               b'        // inspection they may deliberately be absent. Loading the lightweight\n'
               b'        // Tour class must not force WP/Elementor runtime initialization.\n'
               b"        if (!function_exists('add_filter') || !function_exists('add_action')) return;\n")
        self.assertEqual(actual.count(guard),1)
        historic=actual.replace(guard,b'',1)
        self.assertEqual((len(historic),hashlib.sha256(historic).hexdigest()),
                         (row['bytes'],row['sha256']))
        self.assertEqual(set(review['regression_tests']),{
            'wp-content/plugins/mad4b-site-control-plane/tests/native-plugin-management-menu-runtime.php',
            'tests/native-tour-highlights/acceptance.php',
        })

    def test_native_jetengine_approvals_do_not_mint_published_facts(self):
        source=(PLUGIN/'includes/class-mad4b-scp-tour-highlights-v1.php').read_text()
        presentation=(PLUGIN/'includes/class-mad4b-scp-tour-highlights-presentation-v1.php').read_text()
        for token in ('tour_highlights_mode','tour_highlights_review_status',
                      'tour_highlights_items','tour_highlight_status',
                      'tour_highlights_content','needs_review',
                      'MAD4B_Company_Term_Eligibility_V1::decide('):
            self.assertIn(token,source)
        self.assertIn('jet-engine/listings/allowed-callbacks',source)
        self.assertIn('elementor/frontend/container/should_render',source)
        self.assertIn('tour-journey--places-only',source)
        self.assertIn('wp_add_inline_style',presentation)
        self.assertIn('tour-journey-ui.js',presentation)
        self.assertNotIn('str_contains(',source,'PHP 7.4 declared compatibility must be preserved')
        self.assertNotIn('wp_remote_post(',source)
        self.assertNotIn('wp_insert_post(',source)

    def test_latest_role_migration_is_single_cas_engine_and_qa_is_dynamic(self):
        # The updated PR813 source contained two byte-identical migration
        # entrypoints. Keep only one, with exact Site/Action and CAS gates.
        canonical=ROOT/'scripts/migrations/tour-journey-role-migration.php'
        legacy=ROOT/'scripts/migrations/tour-journey-discovery-roles.php'
        self.assertTrue(canonical.is_file())
        self.assertFalse(legacy.exists(),'Duplicate Elementor role migration returned')
        code=canonical.read_text()
        for required in ("TOUR_JOURNEY_SITE", "TOUR_JOURNEY_ACTION",
                         "'preflight','apply','verify'", "meta_value=%s",
                         "ELEMENTOR_CAS_FAILED", "ELEMENTOR_READBACK_FAILED"):
            self.assertIn(required,code)
        qa=(ROOT/'scripts/qa/tour-journey-acceptance.php').read_text()
        self.assertIn('TOUR_JOURNEY_EXPECT_GROUPS',qa)
        self.assertIn('ctype_digit',qa)
        self.assertIn("get_option('home')",qa)
        self.assertIn('listing_groups',qa)
        self.assertIn('($expectedGroups!==null && $groups!==$expectedGroups)',qa)
        self.assertNotIn('str_contains(',qa,'QA must run with declared PHP 7.4 minimum')
        self.assertNotIn('$groups!==5',qa,'Group count must come from site QA, not a hardcoded fleet rule')

    def test_wpml_grid_localization_is_source_scoped_and_does_not_write(self):
        code=(PLUGIN/'includes/class-mad4b-scp-tour-highlights-v1.php').read_text()
        for required in ('enter_native_group','leave_native_group',
                         'localize_native_grid',
                         'elementor/frontend/widget/before_render',
                         'wpml_current_language',"'wpml_object_id'",
                         'tour-place-group', 'get_post_status($localized)',
                         'get_post_type($localized)'):
            self.assertIn(required,code)
        self.assertNotIn('str_contains(',code)
        self.assertIn("$widget->set_settings('lisitng_id'",code)
        # The localization path modifies only in-memory Elementor settings.
        section=code.split('public static function localize_native_grid(',1)[1].split(
            'private static function source_valid(',1)[0]
        for mutation in ('update_post_meta(', 'wp_update_post(', 'wp_insert_post(',
                         '$wpdb->query(', 'delete_post_meta('):
            self.assertNotIn(mutation,section)

    def test_site_specific_wpml_migrations_are_not_runtime_providers(self):
        script=ROOT/'scripts/migrations/tour-journey-wpml-fr-de-20261113.php'
        content=script.read_text()
        self.assertIn("$site!=='https://tours.dev.mad4b.com'",content)
        self.assertIn("'TOUR_DEST_ACTION'",content)
        self.assertIn("'preflight','apply','verify'",content)
        self.assertIn('DOCUMENT_CAS_CONFLICT',content)
        self.assertIn('LOCAL_LISTING_READBACK_FAILED',content)
        self.assertNotIn('str_contains(',content)
        second=(ROOT/'scripts/migrations/tour-journey-wpml-independent-20261113.php').read_text()
        self.assertIn("get_option('home')!=='https://tours.dev.mad4b.com'",second)
        self.assertIn("'TOUR_DEST_ACTION'",second)
        self.assertIn("'preflight','apply','verify'",second)
        self.assertIn('update_post_meta(',second)
        self.assertFalse(self.review['latest_wpml_migrations_executed'])
        self.assertFalse(self.review['latest_playwright_visual_acceptance_performed'])
        browser=(ROOT/'scripts/qa/tour-journey-browser.py').read_text()
        self.assertIn('https://',browser)
        self.assertIn('playwright.sync_api',browser)

    def test_split_v3_uses_existing_native_jetengine_card_hierarchy(self):
        split_js=(PLUGIN/'assets/tour-journey-split-v3.js').read_text()
        split_css=(PLUGIN/'assets/tour-journey-split-v3.css').read_text()
        presentation=(PLUGIN/'includes/class-mad4b-scp-tour-highlights-presentation-v1.php').read_text()
        engine=(PLUGIN/'includes/class-mad4b-scp-tour-highlights-v1.php').read_text()
        browser=(ROOT/'scripts/qa/tour-journey-split-browser.py').read_text()
        for token in ("'country'", "'state_governorate'", "'place_attraction'",
                      'section.dataset.tourDestinations', 'new Map(terms.map(',
                      "widget.querySelectorAll('.tour-place-group')",
                      "group.querySelectorAll('.jet-listing-grid__item')",
                      'const byId=new Map(',
                      "document.documentElement.lang", "section.dataset.jdSplitReady"):
            self.assertIn(token,split_js)
        for lang in ('en:', 'ar:', 'fr:', 'de:', 'es:', 'it:'):
            self.assertIn(lang,split_js)
        self.assertIn('tour-journey-split-v3.css',presentation)
        self.assertIn('tour-journey-split-v3.js',presentation)
        self.assertIn("wp_enqueue_script('tour-journey-split-v3',$assets.'tour-journey-split-v3.js'",presentation)
        self.assertIn("['tour-journey-ui'],(string)filemtime($splitJs),true",presentation)
        self.assertNotIn("wp_add_inline_script('tour-journey-ui'",presentation)
        self.assertIn('data-tour-destinations',engine)
        self.assertIn("'parent'=>(int)$term->parent",engine)
        self.assertIn("'kind'=>(string)$place['kind']",engine)
        self.assertIn('.jd-split-v3__panel',split_css)
        self.assertIn('pageOverflow',browser)
        self.assertIn('nativeTemplateCount',browser)
        # The Split display may rearrange existing JetEngine cards, but it
        # must not invent or render a second destination Listing or back-end.
        self.assertNotIn('cloneNode(',split_js)
        self.assertNotIn('wp_remote_post(',engine)
        self.assertNotIn('wp_insert_post(',engine)
        self.assertTrue(self.review['split_v3_existing_native_jetengine_cards_only'])
        self.assertTrue(self.review['split_v3_unverified_related_placements_are_not_asserted_visits'])

    def test_wpml_translation_is_independent_per_locale(self):
        tree=ET.parse(PLUGIN/'wpml-config.xml')
        fields={el.text:el.attrib['action'] for el in tree.findall('.//custom-field')}
        self.assertEqual(fields,{
            'tour_highlights_content':'translate',
            'tour_highlights_intro':'translate',
            'tour_highlights_items':'copy-once',
            'tour_highlights_mode':'copy-once',
            'tour_highlights_display_pattern':'copy-once',
        })
        self.assertNotIn('tour_highlights_review_status',fields)
        self.assertTrue(all(k.startswith('tour_') for k in fields))

if __name__=='__main__':unittest.main()
