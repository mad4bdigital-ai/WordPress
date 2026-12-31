"""Exact source/live cache forward merge, isolated and non-authorizing."""
from pathlib import Path
import hashlib
import json
import re
import subprocess
import unittest
ROOT=Path(__file__).resolve().parents[1]
REL=Path('wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php')
UPSTREAM_RATE_SHA256='6ec32f43787cdaab1e2c7c1d3d668a3cbeb1b2ca473b0d037ffb1feff51dd233'
OLD='aad979f9979f061a046407f6a6263f33e970f9bcf2f0b6fd8347199a38f72ebf'
BASE='a05abada55acb87d112d60606b51cef8b82a4af9'

class CacheForwardParity(unittest.TestCase):
    def test_immutable_reviewed_live_source(self):
        # Preserve the original exact historical receipt; never replace its
        # blob with bytes from a later release.
        prior=subprocess.check_output(['git','cat-file','blob','fe14f4671536baa37989f0dc2dbb46f15ffbbe67'],cwd=ROOT)
        self.assertIn(b"const VERSION='1.0.16'",prior)
        successor_ref='2f679f017a8a56027b426b631cd1a6e0d06f13bf:'+str(REL)
        successor=subprocess.check_output(['git','show',successor_ref],cwd=ROOT)
        historical_blob=subprocess.check_output(['git','rev-parse',successor_ref],cwd=ROOT,text=True).strip()
        self.assertEqual(historical_blob,'8ca72c7cb961117abbb4aa514764120481212a16')
        self.assertIn(b"const VERSION='1.0.17'",successor)
        self.assertIn(b'wcmlc|mad4b_date_',successor)

    def test_candidate_source_review_and_forward_contract(self):
        # Separate source review for the expanded 1.0.21 candidate:
        # generation identity codec, owned transaction participant, bounded
        # namespace reads and presentation invalidation. This is not a live
        # provider certification; actual behavior fixtures remain mandatory.
        raw=(ROOT/REL).read_bytes()
        reviewed_ref='31050e9f10c4a6ecdcc2c9d554d8cac01a3d2ed3'
        actual_blob=subprocess.check_output(['git','hash-object',str(ROOT/REL)],cwd=ROOT,text=True).strip()
        # Keep the previously reviewed candidate immutable. Its successor is
        # separate exact source evidence, not a live/provider certification.
        historical_ref=reviewed_ref+':'+str(REL)
        historical=subprocess.check_output(['git','show',historical_ref],cwd=ROOT)
        self.assertEqual(subprocess.check_output(['git','rev-parse',historical_ref],cwd=ROOT,text=True).strip(),
                         '064334d9ccc4d2c401e17760004d79cad39a3e90')
        self.assertNotIn(b'private static function observe_option_intent_readback',historical)
        successor_ref='e4652d350323d16b00bb028a33a7cc2f7a2ef03e:'+str(REL)
        self.assertEqual(subprocess.check_output(['git','rev-parse',successor_ref],cwd=ROOT,text=True).strip(),
                         'fe1a24bfe4fbe2c2f563c2e400e708b53c935b4e')
        # 1.0.22 requires the active owner to observe absence after targeted
        # deletion. This is a source identity, separate from provider proof.
        # Historical 1.0.22 receipt stays immutable; current CAS readback
        # recovery is an independently reviewed exact source successor.
        self.assertEqual(subprocess.check_output(['git','rev-parse',
                         '3f24a05cfba:{}'.format(REL)],cwd=ROOT,text=True).strip(),
                         'c8486fdc870099ed5474725cbdabd5e63fc169e8')
        prior_blob='4b156da9e4e7521d5460c1935290618ce8e83dd1'
        prior=subprocess.check_output(['git','cat-file','blob',prior_blob],cwd=ROOT)
        self.assertIn(b"const VERSION='1.0.22'",prior)
        base_ref='ffdc2f2fe33b46901a97d7c145c675cac6f666e5:'+str(REL)
        base=subprocess.check_output(['git','show',base_ref],cwd=ROOT)
        self.assertEqual(subprocess.check_output(['git','rev-parse',base_ref],cwd=ROOT,text=True).strip(),
                         'fe25cd5929ab0a93cd3ff38607867de3060c7190')
        self.assertEqual(base,prior.replace(b"const VERSION='1.0.22';",b"const VERSION='1.0.23';",1))
        # Separate exact source review for 1.0.24 (PR 1164). Only the
        # page-dependency origin intent uses deferred real-web delivery.
        # The transaction, provider routing and schema fixtures qualify
        # source behavior, not successful delivery on a live LiteSpeed host.
        reviewed_ref='913cba68ebacc7014d19a5f520e40b0693027084:'+str(REL)
        reviewed_blob='4423af3d63419ccaafb1c6cce8e47b34de235fdb'
        self.assertEqual(subprocess.check_output(['git','rev-parse',reviewed_ref],cwd=ROOT,text=True).strip(),
                         reviewed_blob)
        reviewed=subprocess.check_output(['git','show',reviewed_ref],cwd=ROOT)
        self.assertIn(b"const VERSION='1.0.24'",reviewed)
        self.assertIn(b"if($reason!=='page_dependency_origin')self::deliver_ready_rows($created,12);",reviewed)
        self.assertIn(b"public static function deliver_page_dependency_web()",reviewed)
        self.assertIn(b"&&!defined('LITESPEED_DID_send_headers')",reviewed)
        # A release-number-only successor has identical executable behavior.
        # Keep the original immutable review; compare all other bytes exactly.
        old_version=re.search(rb"const VERSION='(\d+\.\d+\.\d+)';",reviewed)
        new_version=re.search(rb"const VERSION='(\d+\.\d+\.\d+)';",raw)
        self.assertIsNotNone(old_version)
        self.assertIsNotNone(new_version)
        self.assertEqual(reviewed.count(old_version.group(0)),1)
        self.assertEqual(raw.count(new_version.group(0)),1)
        self.assertGreaterEqual(tuple(map(int,new_version.group(1).split(b'.'))),
                                tuple(map(int,old_version.group(1).split(b'.'))))
        if actual_blob!=reviewed_blob:
            previous=subprocess.check_output(['git','show','6c5b368c4f962a63c8ab934d1ff44636cf5d4646:'+str(REL)],cwd=ROOT)
            self.assertEqual(subprocess.check_output(['git','rev-parse','6c5b368c4f962a63c8ab934d1ff44636cf5d4646:'+str(REL)],cwd=ROOT,text=True).strip(),'0ee6277f81acb4157c793e8c2ba8998866a395a3')
            previous_version=b"const VERSION='1.0.26';"
            self.assertEqual(previous.count(previous_version),1)
            self.assertEqual(previous,reviewed.replace(old_version.group(0),previous_version,1))
            # Separate exact reviewed source successor: complete home context
            # inventory and deduplicated presentation invalidation. This is
            # not live certification or permission to skip incomplete graphs.
            self.assertEqual(subprocess.check_output(['git','rev-parse','99072a7084c61387778a35ac687ce74f52caacf0:'+str(REL)],cwd=ROOT,text=True).strip(),'be01a4dcceefaba7a668deaf7c1202c415c87c7e')
            # Exact successor adds registered option changes to the existing
            # CSS queue owner without granting negative coverage.
            current_review_blob='383d106bf5eae0860960e6a1388e646f78b5b6c4'
            current_review_ref='fb045878ba4be9771f3f1ed3d12e68f5938205a1:'+str(REL)
            self.assertEqual(subprocess.check_output(['git','rev-parse',current_review_ref],cwd=ROOT,text=True).strip(),current_review_blob)
            current_review=subprocess.check_output(['git','show',current_review_ref],cwd=ROOT)
            self.assertEqual(current_review.count(previous_version),1)
            self.assertGreaterEqual(tuple(map(int,new_version.group(1).split(b'.'))),(1,0,26))
            if new_version.group(1) in (b'1.0.28',b'1.0.29'):
                # New functional candidate, not a version-only successor or
                # a claim of independent review/live release certification.
                # Preserve the entire prior runtime except the exact CAS addition.
                begin=b' /** Renderer-specific compare-and-swap.'
                end=b' /** Read authoritative pending rows'
                self.assertEqual(raw.count(begin),1)
                start=raw.index(begin); stop=raw.index(end,start)
                self.assertEqual(raw[:start]+raw[stop:],
                                 current_review.replace(previous_version,new_version.group(0),1))
                self.assertEqual(actual_blob,{b'1.0.28':'1c0a7c01eca3a6488bfb65f5589becf570d6fae6',
                                             b'1.0.29':'0aba5d49e13e32388d63ad293376f0e05ad79545'}[new_version.group(1)])
                result=subprocess.run(['php',str(ROOT/'tests/group-plugins/cache-lifecycle/test-ledger-transaction.php')],
                                      cwd=ROOT,capture_output=True,text=True,timeout=45)
                self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
            elif new_version.group(1) in (b'1.0.30',b'1.0.31',b'1.0.32',b'1.0.33',b'1.0.34',b'1.0.35'):
                # The Browser HTML provider is a separate module; the existing
                # cache runtime must remain byte-identical except its version.
                if new_version.group(1) in (b'1.0.31',b'1.0.32',b'1.0.33',b'1.0.34',b'1.0.35'):
                    for owner in ('native','legacy'):
                        for case in ('wcml','absent','partial'):
                            result=subprocess.run(['php',str(ROOT/'tests/cache-wcml-runtime-readiness-hermetic.php'),owner,case],cwd=ROOT,capture_output=True,text=True,timeout=45)
                            self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                    for mode in ('native','legacy'):
                        result=subprocess.run(['php',str(ROOT/'tests/cache-public-cookie-owner-hermetic.php'),mode],cwd=ROOT,capture_output=True,text=True,timeout=45)
                        self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                if new_version.group(1) in (b'1.0.32',b'1.0.33',b'1.0.34',b'1.0.35'):
                    for path in ('wp-content/mu-plugins/mad4b-render-query-governor.php','wp-content/plugins/mad4b-cache-lifecycle/includes/render-governor/mad4b-render-query-governor.php'):
                        for mode in ('normal','trusted','production','false','unflagged'):
                            result=subprocess.run(['php',str(ROOT/'tests/cache-market-key-isolation-hermetic.php'),str(ROOT/path),mode],cwd=ROOT,capture_output=True,text=True,timeout=45)
                            self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                prior_ref='ff112d31d34b89419e0a1b40b4c906682a3bd4bb:'+str(REL)
                self.assertEqual(subprocess.check_output(['git','rev-parse',prior_ref],cwd=ROOT,text=True).strip(),'0aba5d49e13e32388d63ad293376f0e05ad79545')
                prior_runtime=subprocess.check_output(['git','show',prior_ref],cwd=ROOT)
                self.assertEqual(raw,prior_runtime.replace(b"const VERSION='1.0.29';",new_version.group(0),1))
                if new_version.group(1) in (b'1.0.33',b'1.0.34',b'1.0.35'):
                    # The guest failure handler is additive in its own module.
                    # Retain the exact 1.0.29 CAS runtime baseline and all
                    # inherited owner fixtures; also exercise the new PHP contract.
                    result=subprocess.run(['php',str(ROOT/'tests/group-plugins/cache-lifecycle/release-contract.php')],cwd=ROOT,capture_output=True,text=True,timeout=45)
                    self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                    self.assertIn('GUEST_ERROR_HANDLING_CONTRACT: PASS 9',result.stdout)
                result=subprocess.run(['php',str(ROOT/'tests/cache-published-scope-owner-hermetic.php')],cwd=ROOT,capture_output=True,text=True,timeout=45)
                self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                for mode in ('fail','mismatch','success'):
                    result=subprocess.run(['php',str(ROOT/'tests/cache-pricing-inheritance-owner-hermetic.php'),mode],cwd=ROOT,capture_output=True,text=True,timeout=45)
                    self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                result=subprocess.run(['php',str(ROOT/'tests/native-listing-media-owner-hermetic.php')],cwd=ROOT,capture_output=True,text=True,timeout=45)
                self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                for mode in ('native','legacy','partial'):
                    result=subprocess.run(['php',str(ROOT/'tests/cache-render-governor-owner-hermetic.php'),mode],cwd=ROOT,capture_output=True,text=True,timeout=45)
                    self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                for mode in ('native','legacy'):
                    result=subprocess.run(['php',str(ROOT/'tests/cache-browser-policy-owner-hermetic.php'),mode],cwd=ROOT,capture_output=True,text=True,timeout=45)
                    self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
            elif new_version.group(1) in (b'1.0.36',b'1.0.37',b'1.0.38',b'1.0.40'):
                # Exact merged PR #1312 runtime is the 1.0.35 source baseline;
                # 1.0.36 may advance only the release marker. The merged source
                # remains non-authorizing and its renderer CAS behavior is
                # exercised by the disposable transaction fixture.
                merged_ref='2b52b24f899001053f16e9da2c743f2b7372cb2e:'+str(REL)
                merged=subprocess.check_output(['git','show',merged_ref],cwd=ROOT)
                self.assertEqual(subprocess.check_output(['git','rev-parse',merged_ref],cwd=ROOT,text=True).strip(),
                                 '7ace9e711c0bd984e34414e7043eb734f254f604')
                self.assertIn(b"const VERSION='1.0.35';",merged)
                if new_version.group(1)==b'1.0.36':
                    self.assertEqual(actual_blob,'970e5dcfad2e0458c6631a449ba9d2293da76367')
                else:
                    # 1.0.37 changes the verifier/control module, not the runtime.
                    result=subprocess.run(['php',str(ROOT/'tests/group-plugins/cache-lifecycle/test-cache-lifecycle-cron-budget.php'),str(ROOT/REL.parent/'control.php')],cwd=ROOT,capture_output=True,text=True,timeout=45)
                    self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
                self.assertEqual(merged.count(b"const VERSION='1.0.35';"),1)
                if new_version.group(1) in (b'1.0.38',b'1.0.40'):
                    cert=json.loads((ROOT/'docs/release-coverage/pr1353-cache-lifecycle-large-option-store-successor-20261231.json').read_text())
                    self.assertEqual(cert['contract'],'mad4b.cache-lifecycle-large-option-store-successor-review.v1')
                    self.assertEqual(cert['source_path'],str(REL))
                    self.assertEqual(cert['prior_source_blob_sha'],'7ace9e711c0bd984e34414e7043eb734f254f604')
                    self.assertEqual((cert['current_source_blob_sha'],cert['current_source_sha256'],cert['current_source_bytes']),
                                     (actual_blob,hashlib.sha256(raw).hexdigest(),len(raw)))
                    self.assertIs(cert['authorizing'],False)
                    self.assertIs(cert['production_authorized'],False)
                    self.assertIs(cert['live_evidence_required'],True)
                    self.assertIn(b'private static function ledger_table():string',raw)
                    self.assertIn(b'preg_match("/^[A-Za-z0-9_]+$/D",$store)',raw)
                    self.assertIn(b'payload_sha256',raw)
                else:
                    self.assertEqual(raw,merged.replace(b"const VERSION='1.0.35';",new_version.group(0),1))
                result=subprocess.run(['php',str(ROOT/'tests/group-plugins/cache-lifecycle/test-ledger-transaction.php')],
                                      cwd=ROOT,capture_output=True,text=True,timeout=45)
                self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
            else:
                self.assertEqual(raw,current_review.replace(previous_version,new_version.group(0),1))
            for fixture in ('page-dependency-home-impact-hermetic.php','page-dependency-presentation-metadata-hermetic.php'):
                result=subprocess.run(['php',str(ROOT/'tests'/fixture)],cwd=ROOT,capture_output=True,text=True,timeout=45)
                self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
        self.assertIn(b'private static function invalidate_object_key(',raw)
        # Observations stay private, bounded, revision-bound and non-authorizing.
        # The separate real WordPress/MariaDB/Memcached fixture exercised the
        # option-outbox phases in isolated execution receipt
        # 5a04573fb58948dab58094666f39e237; no live provider acceptance claimed.
        for method in (b'recover_supported_object_intents',b'observe_option_intent_readback'):
            self.assertEqual(raw.count(method+b'('),1)
            self.assertIn(b'private static function '+method+b'(',raw)
        for marker in (b'OBJECT_READBACK_PENDING',b'READBACK_DRIFT_OBSERVED',
                       b"'independent_provider_receipt_verified'=>false",
                       b"'delayed_fill_excluded'=>false",b"'release_qualified'=>false",
                       b"$deletion['connection']===$cid",
                       b'self::generation_row($key,false,\'options\')!==$expected'):
            self.assertIn(marker,raw)
        codec=REL.parent/'generation-identity.php'
        self.assertEqual(subprocess.check_output(['git','hash-object',str(ROOT/codec)],cwd=ROOT,text=True).strip(),
                         'fa9db13f88b0baacff69676e3c1b4c0f76c3b3dd')
        header=(ROOT/REL.parent.parent/'mad4b-cache-lifecycle.php').read_bytes()
        version=re.search(rb"const VERSION='(\d+\.\d+\.\d+)'",raw)
        self.assertIsNotNone(version)
        header_version=re.search(rb"Version:\s*(\d+\.\d+\.\d+)",header)
        self.assertIsNotNone(header_version)
        self.assertGreaterEqual(tuple(map(int,header_version.group(1).split(b'.'))),tuple(map(int,version.group(1).split(b'.'))))
        self.assertGreaterEqual(tuple(map(int,version.group(1).split(b'.'))),(1,0,17))
        for marker in (
            b"str_starts_with((string)($a['parent_object']??''),'posts::')",
            b"str_starts_with((string)($a['child_object']??''),'posts::')",
            b"str_starts_with((string)($a['child_object']??''),'cct::')",
            b'tour-rates',b'home_impact_preview',b'metadata_changes_public_html',b'wcmlc|mad4b_date_',
            b'advance_owned_generation',b'observe_lease_continuity',
            b'lease_termination_state',b'observe_presentation_document_change',
        ):
            self.assertIn(marker,raw)

    def test_prior_git_delta_retained_in_forward_candidate(self):
        new=(ROOT/REL).read_bytes()
        # Preserve original private-currency/date cookie discrimination.
        self.assertIn(b'wcmlc|mad4b_date_',new)
        self.assertIn(b'home_impact_preview',new)
        self.assertIn(b'metadata_changes_public_html',new)
        self.assertIn(b'membership_change',new)

    def test_networkless_disposable_php_behavior(self):
        args=['docker','run','--rm','--pull=never','--network','none',
          '--read-only','--cap-drop=ALL','--security-opt=no-new-privileges',
          '-v',str(ROOT)+':/work:ro','--entrypoint','php','php:8.5-cli',
          '/work/tests/cache-lifecycle-forward-source-v22.php']
        result=subprocess.run(args,capture_output=True,text=True,timeout=35)
        self.assertEqual(result.returncode,0,result.stderr)
        payload=json.loads(result.stdout)
        self.assertEqual(payload['state'],'PASS')
        self.assertEqual(payload['count'],15)
        self.assertFalse(payload['staging_modified'])
        self.assertFalse(payload['wordpress_database_modified'])

if __name__=='__main__': unittest.main()
