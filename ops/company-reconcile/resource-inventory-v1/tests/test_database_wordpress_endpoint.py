import sys,unittest
from pathlib import Path
from unittest.mock import patch,Mock
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_wordpress_endpoint as e

class WordPressEndpointTests(unittest.TestCase):
    def setUp(self):
        self.target={'database_container_id':'a'*64}
        self.wp={'endpoint_sha256':'b'*64}
    def test_fixed_read_only_probe(self):
        with patch.object(e.subprocess,'run',return_value=Mock(returncode=0,stdout=b'b'*64+b'\n')) as run:
            r=e.verify_selected_endpoint(self.target,self.wp)
            self.assertTrue(r['native_schema_selection_verified'])
            self.assertFalse(r['authorizing'])
            args=run.call_args.args[0]
            self.assertEqual(args[2],'a'*64)
            self.assertEqual(args[-1],'b'*64)
            self.assertIn('information_schema.SCHEMATA',args[5])
            self.assertIn('--database="$name"',args[5])
            self.assertNotIn('MARIADB_DATABASE',args[5])
            self.assertIn('START TRANSACTION READ ONLY',args[5])
    def test_wrong_endpoint(self):
        with patch.object(e.subprocess,'run',return_value=Mock(returncode=0,stdout=b'c'*64+b'\n')):
            with self.assertRaisesRegex(ValueError,'NOT_VERIFIED'):
                e.verify_selected_endpoint(self.target,self.wp)
    def test_missing_or_ambiguous_endpoint_no_fallback(self):
        with patch.object(e.subprocess,'run',return_value=Mock(returncode=20,stdout=b'')):
            with self.assertRaisesRegex(ValueError,'NOT_VERIFIED'):
                e.verify_selected_endpoint(self.target,self.wp)
    def test_rejects_untrusted_arguments(self):
        for bad in ('a;echo',None,'a'*63):
            with patch.object(e.subprocess,'run') as run:
                with self.assertRaises(ValueError):
                    e.verify_selected_endpoint(self.target,{'endpoint_sha256':bad})
                run.assert_not_called()
