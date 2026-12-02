import importlib.util
import pathlib
import unittest
spec=importlib.util.spec_from_file_location('ownership',pathlib.Path(__file__).resolve().parents[1]/'architecture_ownership.py')
m=importlib.util.module_from_spec(spec); spec.loader.exec_module(m)
class OwnershipTest(unittest.TestCase):
    def test_explicit_claims_not_inferred_from_names(self):
        graph={'source_commit':'a'*40,'edges':[{'source':'placement:central','target':'file:a','relation':'CONTAINS'},{'source':'file:a','target':'option:company','relation':'WRITES'},{'source':'file:a','target':'option:unknown','relation':'WRITES'}]}
        claims={'source_commit':'a'*40,'claims':[{'resource':'option:company','owner_placement':'placement:company'}]}
        result=m.resolve(graph,claims)
        self.assertEqual([f['classification'] for f in result['findings']],['DATA_WRITER_REVIEW_REQUIRED','UNRESOLVED_OWNERSHIP'])
        self.assertFalse(result['transfer_authorized'])
        claims['claims'].append({'resource':'option:company','owner_placement':'placement:central'})
        self.assertEqual(m.resolve(graph,claims)['findings'][0]['classification'],'DUPLICATE_OWNER')
        claims['source_commit']='b'*40
        with self.assertRaises(ValueError): m.resolve(graph,claims)

    def test_code_data_and_consumer_are_independent(self):
        graph={'source_commit':'a'*40,'edges':[{'source':'placement:central','target':'file:a','relation':'CONTAINS'},{'source':'placement:company','target':'file:b','relation':'CONTAINS'},{'source':'file:a','target':'resource:x','relation':'REGISTERS'},{'source':'file:b','target':'resource:x','relation':'WRITES'},{'source':'file:b','target':'resource:x','relation':'READS'}]}
        claims={'source_commit':'a'*40,'claims':[{'resource':'resource:x','dimension':'code','owner_placement':'placement:central'},{'resource':'resource:x','dimension':'data','owner_placement':'placement:company'}]}
        findings=m.resolve(graph,claims)['findings']
        self.assertEqual([f['dimension'] for f in findings],['code','data'])
        self.assertEqual([f['classification'] for f in findings],['DECLARED_PLACEMENT_MATCH']*2)
        self.assertEqual(findings[0]['consumer_placements'],['placement:company'])

    def test_registry_discovers_consumers_and_excludes_test_providers(self):
        graph={'source_commit':'a'*40,'edges':[
            {'source':'placement:provider','target':'file:p','relation':'CONTAINS'},
            {'source':'placement:consumer','target':'file:c','relation':'CONTAINS'},
            {'source':'placement:test','target':'file:t','relation':'CONTAINS'},
            {'source':'release_component:one','target':'file:p','relation':'DECLARES_RELEASE_MEMBERSHIP'},
            {'source':'file:p','target':'hook:x','relation':'REGISTERS'},
            {'source':'file:c','target':'hook:x','relation':'CONSUMES'},
            {'source':'file:t','target':'hook:x','relation':'REGISTERS','evidence':{'source_role':'TEST_CANDIDATE'}},
            {'source':'file:c','target':'option:read_only','relation':'READS'}]}
        result=m.resolve(graph,{'source_commit':'a'*40,'claims':[]})
        entries={r['capability_identity']:r for r in result['registry']['entries']}
        self.assertEqual(entries['hook:x']['runtime_provider_candidates'],['placement:provider'])
        self.assertEqual(entries['hook:x']['consumer_scope_candidates'],['placement:consumer'])
        self.assertEqual(entries['hook:x']['package_membership_candidates'],['release_component:one'])
        self.assertEqual(len(entries['hook:x']['evidence_provenance']),3)
        self.assertEqual(entries['option:read_only']['consumer_scope_candidates'],['placement:consumer'])
        self.assertEqual(entries['hook:x']['declared_owners'],{})
        self.assertFalse(entries['hook:x']['transfer_authorized'])
