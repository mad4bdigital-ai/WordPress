import importlib.util
import pathlib
import unittest

FILE = pathlib.Path(__file__).resolve().parents[1] / 'bin' / 'central_staging_container.py'
SPEC = importlib.util.spec_from_file_location('resolver_under_test', FILE)
MOD = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(MOD)


def fixture(**overrides):
    base = {
        'Name': '/php-tenantabc123',
        'Config': {'Image': 'mad4b-wordpress-php:8.5-redis6.3-source'},
        'State': {'Running': True, 'Health': {'Status': 'healthy'}},
        'Mounts': [{
            'Type': 'bind', 'Source': MOD.SITE_ROOT, 'Destination': '/var/www/html',
            'RW': True
        }],
    }
    base.update(overrides)
    return base


class TestContainerDiscovery(unittest.TestCase):
    def test_one_verified_runtime(self):
        self.assertEqual(MOD.select_php([fixture()]), 'php-tenantabc123')

    def test_rejects_missing(self):
        with self.assertRaises(RuntimeError):
            MOD.select_php([])

    def test_rejects_duplicate(self):
        with self.assertRaises(RuntimeError):
            MOD.select_php([fixture(), fixture(Name='/php-other123')])

    def test_rejects_wrong_mount(self):
        with self.assertRaises(RuntimeError):
            MOD.select_php([fixture(Mounts=[{'Type':'bind','Source':'/wrong','Destination':'/var/www/html','RW':True}])])

    def test_rejects_bad_health(self):
        with self.assertRaises(RuntimeError):
            MOD.select_php([fixture(State={'Running':True,'Health':{'Status':'unhealthy'}})])

    def test_rejects_nginx(self):
        with self.assertRaises(RuntimeError):
            MOD.select_php([fixture(Name='/nginx-tenantabc123')])

    def test_rejects_read_only_mount(self):
        with self.assertRaises(RuntimeError):
            MOD.select_php([fixture(Mounts=[{'Type':'bind','Source':MOD.SITE_ROOT,'Destination':'/var/www/html','RW':False}])])


if __name__ == '__main__':
    unittest.main()
