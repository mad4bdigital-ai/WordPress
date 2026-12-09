import unittest,tempfile,pathlib,subprocess
from runtime_release_set_review import prepare,next_version,version_decision,SourceReviewError
class ReleaseReview(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup);self.repo=pathlib.Path(self.tmp.name)
  self.git('init','-q');self.git('config','user.name','Fixture');self.git('config','user.email','fixture@example.invalid')
 def git(self,*args):return subprocess.check_output(['git','-C',str(self.repo),*args],stderr=subprocess.PIPE).decode().strip()
 def plugin(self,name,v,constant='',dep='',body=''):
  p=self.repo/'wp-content/plugins'/name;p.mkdir(parents=True,exist_ok=True)
  (p/(name+'.php')).write_text('<?php\n/**\n * Plugin Name: '+name+'\n * Version: '+v+'\n'+(' * Requires Plugins: '+dep+'\n' if dep else '')+' */\n'+constant+'\n'+body)
 def commit(self):self.git('add','.');self.git('commit','-qm','fixture');return self.git('rev-parse','HEAD')
 def test_increment_and_reuse(self):
  self.plugin('mad4b-one','1.2.3');self.plugin('mad4b-two','0.4.0-rc.129');self.plugin('mad4b-three','2.0.1')
  a=self.commit();self.plugin('mad4b-one','1.2.3',body='// change');self.plugin('mad4b-two','0.4.0-rc.129',body='// change')
  b=self.commit();x=prepare(self.repo,a,b);r={v['plugin']:v for v in x['components']}
  self.assertEqual(r['mad4b-one']['proposed_version'],'1.2.4');self.assertEqual(r['mad4b-two']['proposed_version'],'0.4.130');self.assertEqual(r['mad4b-three']['state'],'UNCHANGED_REUSE_VERSION')
  self.assertFalse(x['release_certified']);self.assertEqual(x,prepare(self.repo,a,b))
 def test_constants_and_contract(self):
  self.plugin('mad4b-a','0.1.3',"class A {const VERSION='0.1.1';}")
  self.plugin('mad4b-b','0.1.0',"class B {const VERSION='age-occupancy.v1';}")
  self.plugin('mad4b-c','0.4.0-rc.129',"define('MAD4B_SCP_VERSION','0.4.0-rc.128');")
  a=self.commit();r={v['plugin']:v for v in prepare(self.repo,a,a)['components']}
  self.assertEqual(r['mad4b-a']['state'],'VERSION_CONSTANT_MISMATCH');self.assertEqual(r['mad4b-b']['state'],'UNCHANGED_REUSE_VERSION');self.assertEqual(r['mad4b-c']['state'],'VERSION_CONSTANT_MISMATCH')
 def test_independent_asset_revision(self):
  self.plugin('fixture-assets','0.4.0-alpha.13',"define('FIXTURE_VERSION','0.4.0-alpha.13'); define('FIXTURE_ASSET_VERSION','0.4.0-alpha.13-build4');")
  a=self.commit();r=prepare(self.repo,a,a)['components'][0]
  self.assertEqual(r['state'],'UNCHANGED_REUSE_VERSION')
  self.assertEqual(r['entry_version_constants'],['0.4.0-alpha.13'])
  self.assertEqual(r['asset_version_constants'],{'FIXTURE_ASSET_VERSION':'0.4.0-alpha.13-build4'})
  self.plugin('fixture-assets','0.4.0-alpha.13',"define('FIXTURE_VERSION','0.4.0-alpha.12'); define('FIXTURE_ASSET_VERSION','0.4.0-alpha.13-build4');")
  b=self.commit();self.assertEqual(prepare(self.repo,a,b)['components'][0]['state'],'VERSION_CONSTANT_MISMATCH')
 def test_new_and_incomplete(self):
  self.plugin('mad4b-a','1.0.0');a=self.commit()
  self.plugin('mad4b-b','1.0.0',dep='mad4b-a');p=self.repo/'wp-content/plugins/mad4b-incomplete';p.mkdir();(p/'partial.php').write_text('<?php')
  b=self.commit();r={v['plugin']:v for v in prepare(self.repo,a,b)['components']}
  self.assertEqual(r['mad4b-b']['state'],'NEW_COMPONENT_BASELINE_REQUIRED');self.assertEqual(r['mad4b-b']['declared_dependencies'],['mad4b-a']);self.assertEqual(r['mad4b-incomplete']['state'],'ENTRY_OR_VERSION_REVIEW_REQUIRED')
 def test_explicit_and_removal(self):
  self.plugin('mad4b-a','1.0.0');self.plugin('mad4b-b','1.0.0');a=self.commit()
  self.plugin('mad4b-a','1.1.0');self.git('rm','-r','wp-content/plugins/mad4b-b');b=self.commit()
  r={v['plugin']:v for v in prepare(self.repo,a,b)['components']}
  self.assertEqual(r['mad4b-a']['state'],'EXPLICIT_VERSION_CHANGE_REVIEW_REQUIRED');self.assertEqual(r['mad4b-b']['state'],'REMOVAL_REVIEW_REQUIRED')
 def test_ancestry(self):
  self.plugin('mad4b-a','1.0.0');a=self.commit();self.plugin('mad4b-a','1.0.0',body='// edit');b=self.commit()
  with self.assertRaisesRegex(SourceReviewError,'BASELINE_NOT_ANCESTOR'):prepare(self.repo,b,a)
 def test_observed_dependencies(self):
  self.plugin('mad4b-a','1.0.0');self.plugin('mad4b-b','1.0.0',dep='mad4b-a')
  p=self.repo/'wp-content/plugins/mad4b-b/includes';p.mkdir()
  (p/'module.php').write_text("<?php\nrequire_once WP_PLUGIN_DIR . '/mad4b-a/mad4b-a.php';\n")
  a=self.commit();g=prepare(self.repo,a,a)['dependency_observation']
  self.assertEqual(len(g['edges']),2);self.assertEqual(g['observed_dependency_order'],['mad4b-a','mad4b-b']);self.assertFalse(g['complete_dependency_graph'])
 def test_missing_provider(self):
  self.plugin('mad4b-a','1.0.0',dep='mad4b-missing')
  a=self.commit();g=prepare(self.repo,a,a)['dependency_observation']
  self.assertEqual(g['unresolved'][0]['reason'],'DECLARED_FIRST_PARTY_DEPENDENCY_UNAVAILABLE')
 def test_mu_class_dependencies_are_discovered_from_exact_commit(self):
  self.plugin('mad4b-a','1.0.0',body='class MAD4B_Example { }')
  mu=self.repo/'wp-content/mu-plugins';mu.mkdir()
  (mu/'consumer.php').write_text("<?php\nif (class_exists('MAD4B_Example')) MAD4B_Example::run();\nif (class_exists('MAD4B_Missing')) MAD4B_Missing::run();\n")
  a=self.commit();g=prepare(self.repo,a,a)['dependency_observation']['mu_class_observation']
  rows={r['symbol']:r for r in g['references']}
  self.assertEqual(rows['MAD4B_Example']['declaration_paths'],['wp-content/plugins/mad4b-a/mad4b-a.php'])
  self.assertEqual([r['symbol'] for r in g['unresolved']],['MAD4B_Missing'])
  self.assertFalse(g['release_authorized'])
  self.plugin('mad4b-a','1.0.0')
  b=self.commit();g=prepare(self.repo,a,b)['dependency_observation']['mu_class_observation']
  self.assertEqual({r['symbol'] for r in g['unresolved']},{'MAD4B_Example','MAD4B_Missing'})
 def test_cross_plugin_class_dependencies_are_observed_without_inferred_authority(self):
  self.plugin('mad4b-core','1.0.0',body='class MAD4B_Existing { }')
  self.plugin('mad4b-addon','1.0.0',dep='mad4b-core',body="class MAD4B_Internal {}\nMAD4B_Internal::run();\nif (class_exists('MAD4B_Existing')) MAD4B_Existing::run();\nif (class_exists('MAD4B_Absent')) MAD4B_Absent::run();")
  includes=self.repo/'wp-content/plugins/mad4b-addon/includes';includes.mkdir()
  (includes/'second.php').write_text('<?php MAD4B_Absent::run();')
  a=self.commit();g=prepare(self.repo,a,a)['dependency_observation']
  self.assertEqual(len(g['edges']),1)
  r=g['plugin_class_observation']
  rows={v['symbol']:v for v in r['references'] if v['consumer']=='mad4b-addon'}
  self.assertEqual(set(rows),{'MAD4B_Existing','MAD4B_Absent'})
  self.assertEqual(rows['MAD4B_Existing']['declaration_paths'],['wp-content/plugins/mad4b-core/mad4b-core.php'])
  self.assertEqual(len(rows['MAD4B_Absent']['source_paths']),2)
  self.assertEqual([v['symbol'] for v in r['unresolved']],['MAD4B_Absent'])
  self.assertFalse(r['release_authorized'])
  self.assertFalse(r['complete_dependency_graph'])
  self.plugin('mad4b-core','1.0.0',body='class MAD4B_Existing {}\nclass MAD4B_Absent {}')
  b=self.commit();self.assertFalse(prepare(self.repo,a,b)['dependency_observation']['plugin_class_observation']['unresolved'])
 def test_cycle(self):
  self.plugin('mad4b-a','1.0.0',dep='mad4b-b');self.plugin('mad4b-b','1.0.0',dep='mad4b-a')
  a=self.commit();g=prepare(self.repo,a,a)['dependency_observation']
  self.assertEqual(g['cycle_or_cycle_dependent_components'],['mad4b-a','mad4b-b'])
 def test_nonprefix_and_nonstandard_entry(self):
  self.plugin('seo-filter-bridge','1.0.0');self.plugin('commerce-composition','1.0.0')
  p=self.repo/'wp-content/plugins/commerce-composition';(p/'commerce-composition.php').rename(p/'composition.php')
  a=self.commit();r={v['plugin']:v for v in prepare(self.repo,a,a)['components']}
  self.assertEqual(r['seo-filter-bridge']['source_version'],'1.0.0')
  self.assertEqual(r['commerce-composition']['entry_path'],'wp-content/plugins/commerce-composition/composition.php')
  self.assertFalse(r['seo-filter-bridge']['ownership_verified'])
 def test_incremental_source_impact_not_a_deployment_plan(self):
  self.plugin('mad4b-core','1.0.0',body='class MAD4B_Fixture {}')
  self.plugin('mad4b-addon','1.0.0',dep='mad4b-core')
  self.plugin('mad4b-consumer','1.0.0',dep='mad4b-addon')
  self.plugin('mad4b-optional','1.0.0',body='MAD4B_Fixture::read();')
  self.plugin('mad4b-independent','1.0.0')
  a=self.commit()
  self.plugin('mad4b-core','1.0.0',body='class MAD4B_Fixture { /* changed */ }')
  b=self.commit();r=prepare(self.repo,a,b);i=r['incremental_review']
  self.assertEqual(i['changed_source_components'],['mad4b-core'])
  self.assertEqual(i['unchanged_dependency_review_components'],['mad4b-addon','mad4b-consumer','mad4b-optional'])
  self.assertEqual(i['unchanged_outside_observed_impact'],['mad4b-independent'])
  self.assertFalse(i['live_compatibility_verified'])
  self.assertTrue(i['existing_release_admission_required'])
  self.assertFalse(i['release_authorized'])
  self.assertFalse(r['installation_authorized'])
  self.assertEqual(prepare(self.repo,b,b)['incremental_review']['changed_source_components'],[])
 def test_incremental_cycles_terminate_and_remain_visible(self):
  self.plugin('mad4b-a','1.0.0',dep='mad4b-b')
  self.plugin('mad4b-b','1.0.0',dep='mad4b-a')
  a=self.commit();self.plugin('mad4b-a','1.0.0',dep='mad4b-b',body='// delta')
  b=self.commit();i=prepare(self.repo,a,b)['incremental_review']
  self.assertEqual(i['changed_source_components'],['mad4b-a'])
  self.assertEqual(i['unchanged_dependency_review_components'],['mad4b-b'])
  self.assertEqual(i['observed_dependency_issue_components'],['mad4b-a','mad4b-b'])
 def test_original_review_reuse_for_numeric_successor(self):
  import json
  self.plugin('mad4b-a','1.0.0',"define('MAD4B_A_VERSION', '1.0.0');")
  readme=self.repo/'wp-content/plugins/mad4b-a/README.md'
  readme.write_text('Original documentation.\n')
  prior=self.commit()
  registry=self.repo/'wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json'
  registry.parent.mkdir(parents=True)
  row={'id':'mad4b-a','repository':'mad4bdigital-ai/WordPress',
       'plugin_subdirectory':'wp-content/plugins/mad4b-a','plugin_file':'mad4b-a/mad4b-a.php',
       'review_state':'source_reviewed_artifact_pending','candidate_state':'REVIEW_ONLY_SOURCE_PINNED',
       'candidate_source_commit_sha':prior,'candidate_artifact_version':'1.0.0'}
  registry.write_text(json.dumps({'contract':'mad4b.cross-plugin-sources.v1','sources':[row]}))
  base=self.commit()
  self.plugin('mad4b-a','1.0.1',"define('MAD4B_A_VERSION', '1.0.1');")
  head=self.commit()
  report=prepare(self.repo,base,head)
  selected=next(r for r in report['components'] if r['plugin']=='mad4b-a')
  self.assertEqual(selected['state'],'VERSION_CHANGE_SOURCE_REVIEW_REUSED')
  evidence=selected['source_review_reuse']
  self.assertEqual(evidence['prior_source_commit'],prior)
  self.assertEqual(evidence['source_commit'],head)
  self.assertFalse(evidence['authorizing'])
  self.assertTrue(evidence['current_regression_tests_required'])
  self.assertTrue(evidence['current_artifact_verification_required'])
  self.assertTrue(evidence['release_admission_required'])
  self.assertEqual(report['incremental_review']['historical_source_review_reused_components'],['mad4b-a'])
  self.assertFalse(report['release_certified'])
  readme.write_text('Updated human documentation.\n')
  docs=self.commit()
  d=next(r for r in prepare(self.repo,base,docs)['components'] if r['plugin']=='mad4b-a')
  self.assertTrue(d['source_review_reuse']['documentation_review_required'])
  self.assertEqual(d['source_review_reuse']['change_classification'],'VERSION_AND_DOCUMENTATION_ONLY')
  self.assertFalse(d['source_review_reuse']['authorizing'])
  self.plugin('mad4b-a','1.0.2',"define('MAD4B_A_VERSION', '1.0.2');",body='// actual source change')
  changed=self.commit()
  selected=next(r for r in prepare(self.repo,base,changed)['components'] if r['plugin']=='mad4b-a')
  self.assertNotIn('source_review_reuse',selected)
  self.assertEqual(selected['state'],'EXPLICIT_VERSION_CHANGE_REVIEW_REQUIRED')
  # A new candidate-only ledger in HEAD cannot create its own inherited review.
  self.assertNotIn('source_review_reuse',next(r for r in prepare(self.repo,prior,head)['components'] if r['plugin']=='mad4b-a'))

 def test_historical_review_reuses_guarded_and_class_versions(self):
  import json
  variants={'accommodation-booking-core':"if (!defined('ABK_CORE_VERSION')) define('ABK_CORE_VERSION', '1.0.0');",
            'commerce-operations-bridge':"class Bridge {\n public const VERSION = '1.0.0';\n}"}
  for slug,constant in variants.items():self.plugin(slug,'1.0.0',constant)
  prior=self.commit()
  registry=self.repo/'wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json'
  registry.parent.mkdir(parents=True)
  rows=[{'id':slug,'repository':'mad4bdigital-ai/WordPress','plugin_subdirectory':'wp-content/plugins/'+slug,
         'plugin_file':slug+'/'+slug+'.php','review_state':'source_reviewed_artifact_pending',
         'candidate_state':'REVIEW_ONLY_SOURCE_PINNED','candidate_source_commit_sha':prior,
         'candidate_artifact_version':'1.0.0'} for slug in variants]
  registry.write_text(json.dumps({'contract':'mad4b.cross-plugin-sources.v1','sources':rows}))
  base=self.commit()
  for slug,constant in variants.items():self.plugin(slug,'1.0.1',constant.replace('1.0.0','1.0.1'))
  head=self.commit()
  report=prepare(self.repo,base,head)
  self.assertEqual(report['incremental_review']['historical_source_review_reused_components'],sorted(variants))
  self.assertFalse(report['release_certified'])
  self.plugin('accommodation-booking-core','1.0.2',variants['accommodation-booking-core'].replace('1.0.0','1.0.2'),body="define('DEPENDENCY_VERSION','1.0.2');")
  bad=self.commit()
  self.assertNotIn('accommodation-booking-core',prepare(self.repo,base,bad)['incremental_review']['historical_source_review_reused_components'])

 def test_scheme(self):
  self.assertIsNone(next_version('0.1.0-dev'));self.assertEqual(next_version('1.0.0'),'1.0.1')
  self.assertEqual(next_version('0.4.0-rc.129'),'0.4.130')
  self.assertEqual(next_version('0.4.130'),'0.4.131')
  self.assertIsNone(next_version('0.4.7-rc.129'))
  self.assertIsNone(next_version('0.4.0-alpha.1-rc.129'))
if __name__=='__main__':unittest.main(verbosity=2)
