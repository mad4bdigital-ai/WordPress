import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_company_policy as p
from compare import digest
class PolicyTests(unittest.TestCase):
    def setUp(self):
        self.c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,
                'source_site_uuid':'source','target_site_uuid':'target','target_origin':'https://target.test','target_environment':'production',
                'tables':[{'table':'items','state':'SOURCE_ONLY_PROVIDER_REVIEW'}]}
        self.s={'contract':'mad4b.database.component-observation.v1','site_uuid':'source','origin':'https://source.test',
                'environment':'staging','enrolled':True,'read_only':True,'authorizing':False,'mutation_performed':False,
                'plugins':{'one/main.php':{'active':True}}}
        self.t=dict(self.s,site_uuid='target',origin='https://target.test',environment='production')
        self.e={'ddl':{'contract':'mad4b.database.installed-ddl-source-review.v1','census_sha256':digest(self.c),
                'authorizing':False,'mutation_performed':False,'tables':[{'table':'items','source_components':['one'],'target_components':[]}]}}
        self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1','ownership_rules':{'shareable':['provider_definitions']},
                     'field_inheritance':dict.fromkeys(('company_text','company_option_activation','stored_value'),'preserve')}
    def result(self):return p.project(self.c,self.e,self.policy,self.s,self.t)['tables'][0]
    def test_active_candidate_only_review(self):
        r=self.result();self.assertEqual(r['decision'],'ACTIVE_COMPONENT_SCHEMA_REVIEW')
        self.assertFalse(r['migration_eligible']);self.assertFalse(r['owner_verified'])
    def test_inactive_candidate_no_automatic_creation(self):
        self.t['plugins']={'one/main.php':{'active':False}}
        self.assertEqual(self.result()['decision'],'NO_ACTIVE_DDL_CANDIDATE_OBSERVED')
    def test_missing_policy_denied(self):
        self.policy['field_inheritance']['stored_value']='replace'
        with self.assertRaises(ValueError):self.result()
    def test_wrong_target_denied(self):
        self.t['site_uuid']='wrong'
        with self.assertRaises(ValueError):self.result()
    def test_unknown_provider_stays_unresolved(self):
        self.e={}
        self.assertEqual(self.result()['decision'],'PROVIDER_APPLICABILITY_UNRESOLVED')

    def test_token_activation_does_not_change_ddl_decision(self):
        from database_ddl_source_review import table_token_review
        self.e={'installed_tokens':table_token_review(self.c,{'items':[{'component':'one'}]}, {})}
        r=self.result()
        self.assertEqual(r['decision'],'PROVIDER_APPLICABILITY_UNRESOLVED')
        self.assertEqual(r['installed_token_candidate_activation']['one']['target'],'ACTIVE_OBSERVED')
        self.assertFalse(r['migration_eligible'])
