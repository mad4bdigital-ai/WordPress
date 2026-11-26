import unittest,json
from lineage import Index,ordered_map,sha
class Lineage(unittest.TestCase):
    def setUp(self):
        self.raw=b'<?php function mad4b_test() {}'
        self.row={'path':'mu/example.php','difference':'live_only_preserve','target_sha256':sha(self.raw)}
        self.i=Index()
    def test_renamed_exact(self):
        self.i.add('new.php',self.raw)
        r=self.i.review(self.row,self.raw,{})
        self.assertEqual(r['state'],'EXACT_CONTENT_CANDIDATE')
        self.assertFalse(r['retirement_eligible'])
    def test_symbols_not_equivalence(self):
        self.i.add('new.php',b'<?php function mad4b_test() {return 1;}')
        r=self.i.review(self.row,self.raw,{})
        self.assertEqual(r['state'],'LEXICAL_SYMBOL_CANDIDATE')
        self.assertFalse(r['semantic_equivalence_verified'])
    def test_stale_preimage(self):
        with self.assertRaises(ValueError):self.i.review(self.row,b'changed',{})
    def test_map_integrity(self):
        rows=[['example.php','mad4b-platform/modules/compat/example.php']]
        doc={'contract':'mad4b.mu-ordered-map-integrity.v1','ordered_entries':rows,'expected_count':1,'ordered_entries_sha256':sha(json.dumps(rows,separators=(',',':')).encode()),'by_family':{'mad4b-platform':1}}
        p=b"<?php return [['example.php','mad4b-platform/modules/compat/example.php']];"
        mapping=ordered_map(doc,p);self.i.add(mapping[self.row['path']],self.raw)
        self.assertEqual(self.i.review(self.row,self.raw,mapping)['state'],'MAPPED_EXACT_BYTES')
        with self.assertRaises(ValueError):ordered_map(doc,b'<?php return [];')
    def test_map_changed(self):
        self.i.add('new.php',b'changed')
        self.assertEqual(self.i.review(self.row,self.raw,{'mu/example.php':'new.php'})['state'],'MAPPED_DIFFERENT_BYTES')

    def test_attach_exact_generation_and_scope(self):
        from lineage import attach
        w={'contract':'mad4b.source-reconciliation-fleet-worklist.v1','source_sha':'a'*40,'open_conflicts':2,
           'rows':[{'delta':self.row,'targets':['a','b'],'disposition':'OPEN'}]}
        o={'contract':'mad4b.shared-component-lineage-review.v1','source_commit':'a'*40,
           'receipt_sha256':'b'*64,'authorizing':False,'mutation_performed':False,'runtime_equivalence_verified':False,
           'rows':[self.i.review(self.row,self.raw,{})]}
        self.assertEqual(attach(w,o,'b'*64)['open_conflicts'],2)
        self.assertEqual(w['rows'][0]['disposition'],'OPEN')
        with self.assertRaises(ValueError):attach(w,o,'c'*64)
        o['rows']=[]
        with self.assertRaises(ValueError):attach(w,o,'b'*64)
