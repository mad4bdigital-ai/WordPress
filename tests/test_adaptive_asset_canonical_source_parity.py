"""Read-only canonical source ownership and tenant drift contract."""
from pathlib import Path
import hashlib
import json
import unittest
import re
import subprocess

ROOT=Path(__file__).resolve().parents[1]
META=ROOT/'ops/site-company-overlays/wayfatours/adaptive-runtime/source-parity-20261116.json'
SUCCESSOR=ROOT/'ops/site-company-overlays/wayfatours/adaptive-runtime/source-forward-port-20261116.json'
ADAPTIVE='wp-content/plugins/mad4b-adaptive-asset-intelligence/includes/class-mad4b-scp-adaptive-asset-intelligence.php'
QUEUE_TEST=ROOT/'ops/adaptive-queue-self-heal-20261116/tests/test-adaptive-queue-self-healing.php'

def git_blob_sha1(contents):
 return hashlib.sha1(b'blob '+str(len(contents)).encode()+b'\0'+contents).hexdigest()

class AdaptiveSourceOwnership(unittest.TestCase):
 def test_canonical_master_source_and_wayfa_drift_not_silently_promoted(self):
  m=json.loads(META.read_text())
  successor=json.loads(SUCCESSOR.read_text())
  self.assertEqual(successor['contract'],'mad4b.adaptive-source-forward-port-ci-candidate.v1')
  self.assertEqual(git_blob_sha1(META.read_bytes()),successor['historical_observation_git_blob_sha1'])
  self.assertEqual(successor['source_delta_commit'],'2ed4a8c557bc2e92d832af957a36c387c97e8753')
  self.assertFalse(successor['live_source_reverified_after_delta'])
  self.assertFalse(successor['target_company_release_authorized'])
  self.assertFalse(successor['auto_promote_to_wayfatours'])
  self.assertFalse(successor['production_authorized'])
  self.assertEqual(set(successor['candidate_files']),{ADAPTIVE})
  self.assertEqual(m['contract'],'mad4b.adaptive-asset-site-source-reconciliation-readonly.v1')
  self.assertTrue(m['source_files_match_live_master'])
  self.assertEqual(m['observed_target_drift_count'],2)
  self.assertFalse(m['target_company_runtime_replaced'])
  self.assertFalse(m['target_company_release_authorized'])
  self.assertFalse(m['company_override_accepted_without_review'])
  self.assertTrue(m['legacy_shim_kept'])
  reviews=json.loads((META.parent/'source-successor-review-20261202.json').read_text())
  self.assertEqual(reviews['contract'],'mad4b.adaptive-source-successor-review.v1')
  self.assertEqual(reviews['review_scope'],'ci_source_only')
  self.assertEqual(reviews['historical_source_commit'],successor['source_delta_commit'])
  for flag in ('live_source_reverified','production_authorized','target_company_release_authorized','auto_promote_to_wayfatours'):
   self.assertIs(reviews[flag],False)
  reviewed={r['path']:r for r in reviews['files']}
  self.assertEqual(len(reviewed),len(reviews['files']))
  theme='wp-content/plugins/mad4b-adaptive-asset-intelligence/includes/class-mad4b-scp-theme-builder-priority-plan.php'
  main='wp-content/plugins/mad4b-adaptive-asset-intelligence/mad4b-adaptive-asset-intelligence.php'
  self.assertEqual(set(reviewed),{theme,main})
  def blob(commit,path):
   return subprocess.check_output(['git','-C',str(ROOT),'show',f'{commit}:{path}'])
  for p,r in reviewed.items():
   previous=blob(reviews['historical_source_commit'],p)
   current=blob(r['source_commit'],p)
   self.assertEqual(hashlib.sha256(previous).hexdigest(),r['previous_sha256'])
   self.assertEqual(hashlib.sha256(current).hexdigest(),r['source_sha256'])
   self.assertTrue((ROOT/r['regression']).is_file())
   if p==main:
    self.assertEqual(previous.replace(b'Version: 0.2.0',b'Version: 0.2.1',1),current)
    pattern=rb'(?m)^( \* Version: )([0-9]+\.[0-9]+\.[0-9]+)$'
    installed=(ROOT/p).read_bytes()
    old_versions=re.findall(pattern,current)
    new_versions=re.findall(pattern,installed)
    self.assertEqual(len(old_versions),1)
    self.assertEqual(len(new_versions),1)
    self.assertGreaterEqual(tuple(map(int,new_versions[0][1].split(b'.'))),tuple(map(int,old_versions[0][1].split(b'.'))))
    # Explicitly bound successor: declarations are available to native public
    # graph consumers, while the original management context gate is unchanged.
    old=b"// Public page rendering is owned exclusively by MU335, not the management module.\n// Load authoring/notification hooks only in WordPress admin, CLI and REST contexts.\n"
    new=b"// Public readers reuse the canonical identity and stored dependency parser.\n// Loading these declarations does not register authoring hooks or run a scan.\nrequire_once __DIR__.'/includes/class-mad4b-scp-adaptive-asset-intelligence.php';\nrequire_once __DIR__.'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';\n// Keep authoring/notification hooks confined to admin, CLI, REST and cron.\n"
    old_requires=b"unset($mad4b_req,$mad4b_rest);\nrequire_once __DIR__.'/includes/class-mad4b-scp-adaptive-asset-intelligence.php';\nrequire_once __DIR__.'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';"
    self.assertEqual(current.count(old),1)
    self.assertEqual(current.count(old_requires),1)
    bridge_tail=b"if (is_readable(__DIR__ . '/includes/class-mad4b-adaptive-assets-bridge.php')) {\n    require_once __DIR__ . '/includes/class-mad4b-adaptive-assets-bridge.php';\n}\n"
    successor_main=current.replace(old,new,1).replace(old_requires,b"unset($mad4b_req,$mad4b_rest);",1)+bridge_tail
    self.assertEqual(re.sub(pattern,rb'\g<1>VERSION',installed),re.sub(pattern,rb'\g<1>VERSION',successor_main))
    fixture=ROOT/'wp-content/plugins/mad4b-adaptive-asset-intelligence/tests/public-graph-bootstrap.php'
    for mode in ('public','production','admin','cli','rest','cron','unsupported'):
     result=subprocess.run(['php',str(fixture),mode],cwd=ROOT,capture_output=True,text=True,timeout=45)
     self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
   else:
    self.assertEqual((ROOT/p).read_bytes(),current)
  theme_test=subprocess.run(['php',str(ROOT/reviewed[theme]['regression'])],cwd=ROOT,capture_output=True,text=True,timeout=45)
  self.assertEqual(theme_test.returncode,0,theme_test.stdout+'\n'+theme_test.stderr)
  self.assertIn('PASS: Theme Builder provider evidence (14 assertions)',theme_test.stdout)
  expanded=json.loads((META.parent/'source-successor-review-20261203.json').read_text())
  self.assertEqual(expanded['contract'],'mad4b.adaptive-source-expanded-review.v1')
  self.assertEqual(expanded['review_scope'],'ci_source_only')
  self.assertEqual(expanded['historical_source_commit'],successor['source_delta_commit'])
  for flag in ('live_source_reverified','production_authorized','target_company_release_authorized','auto_promote_to_wayfatours'):
   self.assertIs(expanded[flag],False)
  entries={r['path']:r for r in expanded['files']}
  self.assertEqual(len(entries),len(expanded['files']))
  discovery='wp-content/plugins/mad4b-adaptive-asset-intelligence/includes/class-mad4b-scp-adaptive-presentation-discovery.php'
  self.assertEqual(set(entries),{ADAPTIVE,discovery})
  subprocess.check_call(['git','-C',str(ROOT),'merge-base','--is-ancestor',expanded['reviewed_source_commit'],'HEAD'])
  for p,r in entries.items():
   historical=blob(expanded['historical_source_commit'],p)
   candidate=blob(expanded['reviewed_source_commit'],p)
   self.assertEqual(git_blob_sha1(historical),r['historical_blob_sha1'])
   self.assertEqual(git_blob_sha1(candidate),r['reviewed_blob_sha1'])
   if p==ADAPTIVE:
    # The checked-in source keeps the normalized blank line. The exact reviewed
    # successor has two harmless spaces on that one blank line; accept only
    # this precisely bounded whitespace delta, not generalized formatting drift.
    reviewed_delta=(
      b"add_action('shutdown',[__CLASS__,'flush_presentation_changes'],12);\n  \n  add_action('admin_post_mad4b_adaptive_presentation_scan'",
      b"add_action('shutdown',[__CLASS__,'flush_presentation_changes'],12);\n\n  add_action('admin_post_mad4b_adaptive_presentation_scan'")
    self.assertEqual(candidate.count(reviewed_delta[0]),1)
    # Exact reviewed successor plus the explicitly tested worker-state correction.
    normalized=candidate.replace(*reviewed_delta,1)
    heartbeat_delta=(
      b"  return self::manifest()?'vps_local_chromium':'not_configured';",
      b"  // A manifest is a historical artifact, not evidence of a running worker.\n  return 'not_configured';")
    self.assertEqual(normalized.count(heartbeat_delta[0]),1)
    normalized=normalized.replace(*heartbeat_delta,1)
    queue_deltas=[
      (b"return is_array($q)?array_slice(array_values($q),0,50):[];", b"return is_array($q)?array_values($q):[];"),
      (b"    update_option(self::QUEUE,array_slice(array_values($jobs),0,50),false);", b"    $jobs=array_values($jobs);\n    if(strlen(serialize($jobs))>180000)return ['ok'=>false,'error'=>'queue_payload_oversize'];\n    update_option(self::QUEUE,$jobs,false);"),
      (b"   $serialized=maybe_serialize(array_slice(array_values($jobs),0,50));", b"   // Preserve every queued revision; an oversize write must fail, not evict older work.\n   $serialized=maybe_serialize(array_values($jobs));"),
    ]
    for old,new in queue_deltas:
     self.assertEqual(normalized.count(old),1)
     normalized=normalized.replace(old,new,1)
    nav_delta=(
      b"  echo '<p>Company-scoped Staging/Production.",
      b"  if ( class_exists( 'MAD4B_SCP_Admin_Experience' ) ) { MAD4B_SCP_Admin_Experience::render_infra_nav( self::PAGE ); }\n  echo '<p>Company-scoped Staging/Production.")
    self.assertEqual(normalized.count(nav_delta[0]),1)
    normalized=normalized.replace(*nav_delta,1)
    self.assertEqual(normalized,(ROOT/p).read_bytes())
   elif p==discovery:
    pagination=json.loads((META.parent/'source-scan-pagination-review-20261203.json').read_text())
    self.assertEqual(pagination['contract'],'mad4b.adaptive-document-pagination-review.v1')
    self.assertEqual(pagination['path'],p)
    self.assertEqual(pagination['previous_blob_sha1'],git_blob_sha1(candidate))
    self.assertFalse(pagination['live_source_reverified'])
    self.assertFalse(pagination['production_authorized'])
    self.assertEqual(git_blob_sha1((ROOT/p).read_bytes()),pagination['candidate_blob_sha1'])
   else:
    self.assertEqual((ROOT/p).read_bytes(),candidate)
  for row in m['files']:
   path=ROOT/row['relative_path']
   self.assertTrue(path.is_file())
   actual=path.read_bytes()
   expected_baseline=row['canonical_source_sha256']
   if row['relative_path'] in successor['candidate_files']:
    candidate=successor['candidate_files'][row['relative_path']]
    actual=blob(successor['source_delta_commit'],row['relative_path'])
    self.assertEqual(candidate['observed_live_master_sha256_at_capture'],expected_baseline)
    self.assertEqual(hashlib.sha256(actual).hexdigest(),candidate['git_candidate_source_sha256'])
    self.assertEqual(git_blob_sha1(actual),candidate['git_candidate_blob_sha1'])
    self.assertFalse(candidate['production_authorized'])
    self.assertFalse(candidate['certified_for_target'])
   elif row['relative_path'] in reviewed:
    review=reviewed[row['relative_path']]
    self.assertEqual(review['previous_sha256'],expected_baseline)
    self.assertEqual(hashlib.sha256(blob(review['source_commit'],row['relative_path'])).hexdigest(),review['source_sha256'])
   elif row['relative_path'] in entries:
    self.assertEqual(hashlib.sha256(blob(expanded['historical_source_commit'],row['relative_path'])).hexdigest(),expected_baseline)
   else:
    self.assertEqual(hashlib.sha256(actual).hexdigest(),expected_baseline)
   self.assertEqual(row['tours_dev_observed_sha256'],row['canonical_source_sha256'])
   self.assertFalse(row['auto_promote_to_wayfatours'])
  self.assertEqual(sum(row['wayfatours_parity']=='exact' for row in m['files']),2)

 def test_expanded_discovery_behavior(self):
  directory=ROOT/'wp-content/plugins/mad4b-adaptive-asset-intelligence/tests'
  cases={
   'cache-exclusion-inventory.php':'PASS exclusion counts',
   'document-asset-dependencies.php':'PASS document widget dependencies',
   'listing-inventory.php':'PASS ordinary, explicit',
   'presentation-change-events.php':'PASS authored metadata',
   'presentation-scan-integration.php':'PASS complete scan',
   'transitive-asset-dependencies.php':'PASS native registry evidence',
  }
  for name,marker in cases.items():
   with self.subTest(fixture=name):
    result=subprocess.run(['php',str(directory/name)],cwd=ROOT,capture_output=True,text=True,timeout=45)
    self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
    self.assertIn(marker,result.stdout)
    if name=='presentation-scan-integration.php':
     self.assertIn('PASS document identity pagination and incomplete read preserve prior evidence',result.stdout)

 def test_adaptive_regression_retains_home_dependency_and_source_gates(self):
  src=(ROOT/'wp-content/plugins/mad4b-adaptive-asset-intelligence/includes/class-mad4b-scp-adaptive-asset-intelligence.php').read_text()
  for needle in ('epochBumpedThisRequest','home_impact_preview','page_on_front',
                 'elementor_library','queue_refresh','source_package_updated',
                 'site_uuid','brand_id',
                 "'queued'=>(bool)($saved['ok']??false)",
                 "START TRANSACTION", "FOR UPDATE", "ROLLBACK",
                 'source_revision_changed','due_worker_jobs'):
   self.assertIn(needle,src)
  for blocked in ('wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-adaptive-asset-intelligence.php',):
   bridge=(ROOT/blocked).read_text()
   self.assertIn('Backwards compatibility bridge',bridge)
   self.assertIn('require_once $real',bridge)
   self.assertNotIn('final class MAD4B_SCP_Adaptive_Asset_Intelligence',bridge)
  # Execute the first-party no-network queue/CAS regression, rather than
  # accepting a SHA-only successor record as proof of safe functionality.
  result=subprocess.run(['php',str(QUEUE_TEST),str(ROOT/ADAPTIVE)],
      cwd=ROOT,capture_output=True,text=True,timeout=45,check=False)
  self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
  self.assertIn('PASS 20/20 adaptive queue/source reconciliation assertions',result.stdout)

if __name__=='__main__':unittest.main()
