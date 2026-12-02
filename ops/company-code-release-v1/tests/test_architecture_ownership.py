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
