import unittest
import plugin_install_observation_cadence as m
class Tests(unittest.TestCase):
    def test_only_exact_negative_observation(self):
        result=dict(state='INSTALLED_NEWER_PLAN_SUPERSEDED_UNCERTIFIED',
                    existing_plugin_certified_by_this_check=False,capability_signature_issued=False,
                    job_created=False,new_grants=0,original_313_certified=False,production_mutated=False)
        row=dict(contract='mad4b.plugin-install.negative-observation.v1',fingerprint=['fixture'],epoch=100,result=result)
        self.assertTrue(m.usable(row,['fixture'],100))
        self.assertTrue(m.usable(row,['fixture'],999))
        self.assertFalse(m.usable(row,['fixture'],1000))
        self.assertFalse(m.usable(row,['other'],100))
        self.assertFalse(m.usable(row,None,100))
        self.assertFalse(m.usable(row,['fixture'],99))
        for k in ('existing_plugin_certified_by_this_check','capability_signature_issued','job_created','original_313_certified','production_mutated'):
            self.assertFalse(m.usable(dict(row,result=dict(result,**{k:True})),['fixture'],100))
        self.assertFalse(m.usable(dict(row,result=dict(result,new_grants=1)),['fixture'],100))
if __name__=='__main__':unittest.main()
