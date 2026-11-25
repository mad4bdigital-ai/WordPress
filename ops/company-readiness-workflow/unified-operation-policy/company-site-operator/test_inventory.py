import importlib.util
from pathlib import Path
from unittest import TestCase, main
from unittest.mock import patch
from types import SimpleNamespace

spec=importlib.util.spec_from_file_location('site_operator',Path(__file__).with_name('company-site-operator-v1.py'))
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class InventoryTests(TestCase):
    def test_all_candidates_not_truncated(self):
        names=['php-'+str(i).zfill(16) for i in range(70)]
        with patch.object(m.subprocess,'run',return_value=SimpleNamespace(returncode=0,stdout='\n'.join(names+['nginx','php-invalid',names[0]]))):
            self.assertEqual(m.source_containers(),sorted(names))
    def test_inventory_failure_is_blocked(self):
        with patch.object(m.subprocess,'run',return_value=SimpleNamespace(returncode=1,stdout='')):
            with self.assertRaisesRegex(m.Blocked,'docker_container_inventory_failed'):
                m.source_containers()
    def test_target_after_30_is_found(self):
        names=['php-'+str(i).zfill(16) for i in range(70)]
        row={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production'}
        def probe(n):
            result={'contract':'mad4b.company-site.binding-readback.v1',**row,
                'effective_process_user':m.RUN_PHP_USER}
            for k in ('configured','origin_match','environment_match','deployment_binding_match','native_host_secret_available','authority_ready'):
                result[k]=True
            if n!=names[-1]:result['site_uuid']='other'
            return result
        with patch.object(m,'source_containers',return_value=names),patch.object(m,'origin_proof',side_effect=probe):
            self.assertEqual(m.exact_container(row)[0],names[-1])
    def test_duplicate_beyond_30_remains_ambiguous(self):
        names=['php-'+str(i).zfill(16) for i in range(70)]
        row={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production'}
        def probe(n):
            result={'contract':'mad4b.company-site.binding-readback.v1',**row}
            if n not in (names[0],names[-1]):result['site_uuid']='other'
            return result
        with patch.object(m,'source_containers',return_value=names),patch.object(m,'origin_proof',side_effect=probe):
            with self.assertRaisesRegex(m.Blocked,'local_wpcli_target_ambiguous'):
                m.exact_container(row)
if __name__=='__main__':main()
