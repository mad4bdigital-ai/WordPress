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
            # The frozen PR813/814 successor manifest remains immutable.
            # Only the exact newer Unicode-whitespace presenter receives an
            # additive second certificate, with independent source/QA proof.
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
        for release in (b'0.4.147', b'0.4.146'):
            actual=actual.replace(b'* Version: '+release+b'\n', b'* Version: 0.4.145\n', 1)
            actual=actual.replace(
                b"define( 'MAD4B_SCP_VERSION', '"+release+b"' );",
                b"define( 'MAD4B_SCP_VERSION', '0.4.145' );", 1
            )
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

    def peel_reviewed_firecrawl_bootstrap(self, actual):
        """Verify the exact newer Firecrawl insertion before historical PR814 checks.

        This is source ancestry only; never a release or site-owner approval.
        """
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
,actual,re.M)
        constant=re.findall(rb"^define\\( 'MAD4B_SCP_VERSION', '(0\\.4\\.[0-9]+)' \\);$",actual,re.M)
        self.assertEqual(len(header),1,'missing release header')
        self.assertEqual(header,constant,'release header and constant differ')
        release=header[0]
        if int(release.rsplit(b'.',1)[1])>=146:
            actual=actual.replace(b'* Version: '+release+b'\n', b'* Version: 0.4.145\n', 1)
            actual=actual.replace(b"define( 'MAD4B_SCP_VERSION', '"+release+b"' );", b"define( 'MAD4B_SCP_VERSION', '0.4.145' );", 1)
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

    def peel_reviewed_firecrawl_bootstrap(self, actual):
        """Verify the exact newer Firecrawl insertion before historical PR814 checks.

        This is source ancestry only; never a release or site-owner approval.
        """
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
