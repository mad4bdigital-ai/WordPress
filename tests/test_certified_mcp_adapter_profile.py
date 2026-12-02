"""CI-only exact MCP Adapter profile resolver; never downloads or enrolls."""
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
SCRIPT = ROOT / 'tools/resolve-certified-mcp-adapter-profile.py'
CONFIG = ROOT / 'wp-content/plugins/mad4b-site-control-plane/config'
spec = importlib.util.spec_from_file_location('mad4b_ci_mcp_profile', SCRIPT)
resolver = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = resolver
spec.loader.exec_module(resolver)

class CertifiedMCPAdapterCI(unittest.TestCase):
    def test_all_certified_versions_resolve_by_matrix_label_without_fixed_list(self):
        catalog = json.loads((CONFIG / 'certified-provider-profiles.json').read_text())
        profiles = catalog['providers']['mcp_adapter']
        self.assertTrue(profiles)
        for version, profile in profiles.items():
            with self.subTest(version=version):
                result = resolver.resolve(CONFIG, 'target-' + version)
                self.assertEqual(result['TARGET_VERSION'], version)
                self.assertEqual(result['TARGET_SHA'], profile['archive_sha256'])
                self.assertEqual(result['TARGET_AUTOLOAD_SHA'],
                                 profile['critical_files']['vendor/autoload_packages.php'])
                self.assertEqual(result['TARGET_BYTES'], str(profile['archive_bytes']))
                self.assertEqual(result['TARGET_URL'], profile['package_url'])

    def test_target_version_not_read_from_retired_runtime_policy_field(self):
        policy = json.loads((CONFIG / 'runtime-release-policy.json').read_text())
        self.assertNotIn('target_adapter_version', policy)
        workflow = (ROOT / '.github/workflows/mad4b-local-oauth-standalone.yml').read_text()
        self.assertNotIn("policy['target_adapter_version']", workflow)
        self.assertIn('tools/resolve-certified-mcp-adapter-profile.py', workflow)
        self.assertIn('[[ "$ADAPTER_PROFILE" == target-* ]]', workflow)

    def test_ci_only_candidate_uses_latest_certified_catalog_not_policy_target(self):
        catalog = json.loads((CONFIG / 'certified-provider-profiles.json').read_text())
        versions = list(catalog['providers']['mcp_adapter'])
        latest = max(versions, key=lambda x: tuple(map(int, x.split('.'))))
        candidate = resolver.resolve_ci_candidate(CONFIG)
        self.assertEqual(candidate['TARGET_VERSION'], latest)
        self.assertEqual(candidate, resolver.resolve(CONFIG, 'target-' + latest))

    def test_ci_candidate_does_not_fallback_when_newest_digest_invalid(self):
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            config = json.loads((CONFIG / 'certified-provider-profiles.json').read_text())
            policy = json.loads((CONFIG / 'runtime-release-policy.json').read_text())
            newest = max(config['providers']['mcp_adapter'],
                         key=lambda x: tuple(map(int, x.split('.'))))
            config['providers']['mcp_adapter'][newest]['archive_sha256'] = 'bad'
            (folder / 'certified-provider-profiles.json').write_text(json.dumps(config))
            (folder / 'runtime-release-policy.json').write_text(json.dumps(policy))
            with self.assertRaises(resolver.ProfileDenied):
                resolver.resolve_ci_candidate(folder)

    def test_release_workflows_do_not_restore_obsolete_policy_version(self):
        for name in ('mad4b-control-plane-package.yml', 'mad4b-runtime-release-set.yml'):
            with self.subTest(workflow=name):
                source = (ROOT / '.github/workflows' / name).read_text()
                self.assertNotIn("policy['target_adapter_version']", source)
                self.assertNotIn("policy.get('target_adapter_version')", source)
                self.assertIn('--profile auto-ci', source)
                self.assertIn('tools/resolve-certified-mcp-adapter-profile.py', source)

    def test_unrecognized_or_unpinned_profile_fails_closed(self):
        for label in ('', '0.7.0', 'bundled-0.6.1', 'target-none',
                      'target-999.1.0', 'target-0.7.0;evil', 'target-../../tmp'):
            with self.subTest(label=label), self.assertRaises(resolver.ProfileDenied):
                resolver.resolve(CONFIG, label)

    def test_modified_certification_policy_digest_or_archive_denied(self):
        with tempfile.TemporaryDirectory() as tmp:
            target = Path(tmp)
            base_policy = json.loads((CONFIG / 'runtime-release-policy.json').read_text())
            base_profiles = json.loads((CONFIG / 'certified-provider-profiles.json').read_text())
            for label, mutate in (
                ('policy', lambda p, c: p.update({'adapter_release_target_source':'unreviewed'})),
                ('archive', lambda p, c: c['providers']['mcp_adapter']['0.7.0'].update({'archive_sha256':'bad'})),
                ('autoload', lambda p, c: c['providers']['mcp_adapter']['0.7.0']['critical_files'].pop('vendor/autoload_packages.php')),
                ('bytes', lambda p, c: c['providers']['mcp_adapter']['0.7.0'].update({'archive_bytes':False})),
                ('url', lambda p, c: c['providers']['mcp_adapter']['0.7.0'].update({'package_url':'http://untrusted.invalid/archive.zip'})),
            ):
                with self.subTest(case=label):
                    policy = json.loads(json.dumps(base_policy))
                    catalog = json.loads(json.dumps(base_profiles))
                    mutate(policy, catalog)
                    (target / 'runtime-release-policy.json').write_text(json.dumps(policy))
                    (target / 'certified-provider-profiles.json').write_text(json.dumps(catalog))
                    with self.assertRaises(resolver.ProfileDenied):
                        resolver.resolve(target, 'target-0.7.0')

    def test_release_source_urls_are_version_bound_and_exact(self):
        with tempfile.TemporaryDirectory() as tmp:
            target = Path(tmp)
            policy = json.loads((CONFIG / 'runtime-release-policy.json').read_text())
            catalog = json.loads((CONFIG / 'certified-provider-profiles.json').read_text())
            (target / 'runtime-release-policy.json').write_text(json.dumps(policy))
            version = '0.7.1'
            profile = catalog['providers']['mcp_adapter'][version]
            accepted = (
                f'https://github.com/WordPress/mcp-adapter/releases/download/v{version}/mcp-adapter.zip',
                f'https://downloads.wordpress.org/plugin/mcp-adapter.{version}.zip',
            )
            rejected = (
                'https://untrusted.invalid/mcp-adapter.zip',
                'https://github.com/WordPress/mcp-adapter/releases/download/v0.7.0/mcp-adapter.zip',
                'https://downloads.wordpress.org/plugin/mcp-adapter.0.7.0.zip',
                accepted[0] + '?mirror=1',
                accepted[1] + '#fragment',
                accepted[1].replace('https://', 'https://user@'),
                accepted[1].replace('wordpress.org/', 'wordpress.org:443/'),
            )
            for url in accepted + rejected:
                with self.subTest(url=url):
                    profile['package_url'] = url
                    (target / 'certified-provider-profiles.json').write_text(json.dumps(catalog))
                    if url in accepted:
                        self.assertEqual(resolver.resolve(target, 'target-' + version)['TARGET_URL'], url)
                    else:
                        with self.assertRaises(resolver.ProfileDenied):
                            resolver.resolve(target, 'target-' + version)

    def test_shell_output_is_exactly_quoted_assignments_without_execution(self):
        result = subprocess.run([sys.executable, str(SCRIPT), '--profile', 'target-0.7.0'],
                                capture_output=True, text=True, check=True)
        names = [line.split('=', 1)[0] for line in result.stdout.splitlines()]
        self.assertEqual(names, list(resolver.resolve(CONFIG, 'target-0.7.0')))
        self.assertEqual(result.stderr, '')

if __name__ == '__main__':
    unittest.main()
