import unittest
from database_option_storage import validate,review,CONTRACT

class Storage(unittest.TestCase):
    def setUp(self):
        self.s={'contract':CONTRACT,'site_uuid':'source','origin':'https://source.test','environment':'staging',
                'enrolled':True,'state':'REGISTERED_PAGES_OBSERVED','read_only':True,'authorizing':False,
                'mutation_performed':False,'values_read':False,'unresolved_pages':0,
                'pages':{'page':{'storage_type':'separate','option_prefix':True,'group_present':None,
                'group_key_ambiguous':None,'excluded_field_count':0,'fields':{'field':{'present':True,'ambiguous_key':False}}}}}
        import copy
        self.t=copy.deepcopy(self.s);self.t.update(site_uuid='target',origin='https://target.test',environment='production')
        self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1','field_inheritance':dict.fromkeys(('stored_value','company_option_activation','company_text'),'preserve')}
    def test_presence_difference_not_copy(self):
        self.t['pages']['page']['fields']['field']['present']=False
        r=review(validate(self.s,self.s),validate(self.t,self.t),self.policy)
        f=r['pages'][0]['fields'][0]
        self.assertEqual(f['state'],'PRESENCE_DIFFERS')
        self.assertFalse(f['value_copy_authorized'])
        self.assertFalse(r['values_compared'])
    def test_ambiguous(self):
        self.t['pages']['page']['fields']['field']['ambiguous_key']=True
        self.assertEqual(review(self.s,self.t,self.policy)['pages'][0]['fields'][0]['state'],'AMBIGUOUS_KEY_REVIEW')
    def test_value_rejected(self):
        self.t['pages']['page']['fields']['field']['value']='fixture'
        with self.assertRaises(ValueError):validate(self.t,self.t)
    def test_preservation_required(self):
        self.policy['field_inheritance']['stored_value']='replace'
        with self.assertRaises(ValueError):review(self.s,self.t,self.policy)
    def test_layout_difference(self):
        self.t['pages']['page']['option_prefix']=False
        self.assertEqual(review(self.s,self.t,self.policy)['pages'][0]['state'],'STORAGE_LAYOUT_DIFFERS')
