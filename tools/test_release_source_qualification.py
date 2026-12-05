import importlib.util
import io
import pathlib
import tempfile
import unittest
import zipfile
import sys
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from release_source_qualification import qualify_python_blobs

HERE = pathlib.Path(__file__).parent

def load(name):
    spec = importlib.util.spec_from_file_location(name, HERE / (name + '.py'))
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

ci = load('mad4b_publish_ci_staging_candidate')
offline = load('mad4b_publish_offline_staging_candidate')

class ReleaseSourceQualificationTests(unittest.TestCase):
    def test_ci_package_valid_python_source(self):
        with zipfile.ZipFile(io.BytesIO(), 'w') as archive:
            archive.writestr('pkg/source.py', 'value = 1\n')
            result = ci.qualify_archive_python_sources(archive)
        self.assertEqual(result['state'], 'PASS')
        self.assertEqual(result['file_count'], 1)
        self.assertFalse(result['execution_authorized'])

    def test_ci_package_invalid_python_source_blocks(self):
        with zipfile.ZipFile(io.BytesIO(), 'w') as archive:
            archive.writestr('pkg/source.py', 'def broken(:\n')
            with self.assertRaises(ValueError):
                ci.qualify_archive_python_sources(archive)

    def test_offline_package_valid_python_source(self):
        with tempfile.TemporaryDirectory() as directory:
            path = pathlib.Path(directory) / 'package.zip'
            with zipfile.ZipFile(path, 'w') as archive:
                archive.writestr('pkg/source.py', 'value = 1\n')
            result = offline.qualify_archive_python_sources(path)
        self.assertEqual(result['state'], 'PASS')
        self.assertEqual(result['file_count'], 1)

    def test_offline_package_invalid_python_source_blocks(self):
        with tempfile.TemporaryDirectory() as directory:
            path = pathlib.Path(directory) / 'package.zip'
            with zipfile.ZipFile(path, 'w') as archive:
                archive.writestr('pkg/source.py', 'def broken(:\n')
            with self.assertRaises(SystemExit):
                offline.qualify_archive_python_sources(path)


    def test_shared_qualifier_rejects_invalid_syntax(self):
        result = qualify_python_blobs([('broken.py', b'def broken(:\n')])
        self.assertEqual(result['state'], 'FAIL')
        self.assertEqual(result['reason'], 'SOURCE_SYNTAX_INVALID')

    def test_shared_qualifier_enforces_file_budget(self):
        result = qualify_python_blobs((('f%d.py' % i, b'x=1\n') for i in range(513)))
        self.assertEqual(result['state'], 'DEFERRED')
        self.assertEqual(result['reason'], 'SOURCE_FILE_BUDGET_EXCEEDED')

    def test_archive_path_traversal_is_rejected(self):
        with zipfile.ZipFile(io.BytesIO(), 'w') as archive:
            archive.writestr('../outside.py', 'value = 1\n')
            with self.assertRaises(ValueError):
                ci.qualify_archive_python_sources(archive)

if __name__ == '__main__':
    unittest.main()
