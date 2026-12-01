from pathlib import Path
import json,subprocess,unittest

ROOT=Path(__file__).resolve().parents[4]
P=ROOT/'wp-content/plugins'
RECEIPT=ROOT/'ops/company-reconcile/runtime-owner-closure-v1/live-runtime-source-manifest.json'

class RuntimeOwnerSafetyTests(unittest.TestCase):
    def test_original313_authority_not_backfilled_from_source(self):
        x=json.loads(RECEIPT.read_text())
        self.assertEqual(x['status'],'SOURCE_OWNER_CLOSURE_VERIFIED_RELEASE_HOLD')
        self.assertFalse(x['operational_release_ready'])
        self.assertFalse(x['original313_signed_release_certified'])
        self.assertTrue(x['source_runtime_plugin_activation_not_performed'])
        self.assertFalse(x['live_site_files_mutated'])

    def test_shared_platform_retains_component_release_boundary(self):
        platform=P/'mad4b-platform'
        src=(platform/'mad4b-platform.php').read_text()
        profile=json.loads((platform/'mad4b-portability.json').read_text())
        self.assertEqual(profile['plugin'],'mad4b-platform')
        self.assertEqual(profile['scope'],'tenant-portable')
        self.assertEqual(profile['release_scope'],'explicit_catalogued_components_only')
        self.assertIs(profile['whole_plugin_portable'],False)
        self.assertIs(profile['tenant_installation_requires_original_authorized_site_write'],True)
        self.assertIs(profile['sensitive_central_authority_not_included'],True)
        self.assertIn('native-presentation-module-owner',profile['features'])
        self.assertIn('MU bootstrap',src)
        self.assertTrue((platform/'config/ordered-mu-map.php').is_file())
        self.assertIn('class-mad4b-native-presentation-loader.php',src)
        for case in ('independent','navigation','partial','late'):
            subprocess.run(['php',str(ROOT/'tests/mad4b-native-presentation-loader-hermetic.php'),case],check=True)

    def test_priced_tour_tags_have_duplicate_registration_guard(self):
        boot=(P/'mad4b-commerce/mad4b-commerce.php').read_text()
        self.assertIn('native-component-price-loader.php',boot)
        self.assertIn('MAD4B_Native_Component_Price_Loader_V1::class',boot)
        self.assertIn('362-mad4b-booking-pickup-fields.php',boot)
        self.assertIn('require_once $policy',boot)
        # Guard moved into the registered native loader. Exercise registration,
        # duplicate/partial owners, disabled/conflicting modes and missing dependencies.
        for case in ('presentation','commerce','disabled','conflict','missing','partial','late'):
            subprocess.run(['php',str(ROOT/'tests/mad4b-native-component-price-loader-hermetic.php'),case],check=True)

if __name__=='__main__':
    unittest.main()
