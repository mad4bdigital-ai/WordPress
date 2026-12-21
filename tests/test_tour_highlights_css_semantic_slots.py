"""Regression contract for Tour Highlights semantic CSS successor selectors.

This is source-level CI coverage only. It proves role-selector parity and the
existing migration/renderer producers; it does not certify saved live Elementor
settings or visual acceptance.
"""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[1]
CSS = ROOT / 'wp-content/plugins/mad4b-site-control-plane/assets/tour-highlights-v1.css'
RENDERER = ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-tour-highlights-v1.php'
ROLE_MIGRATION = ROOT / 'scripts/migrations/tour-journey-role-migration.php'


class TourHighlightsSemanticSlotSelectors(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.css = CSS.read_text()
        cls.renderer = RENDERER.read_text()
        cls.migration = ROLE_MIGRATION.read_text()

    def test_root_role_has_a_renderer_produced_class_alias(self):
        self.assertIn(
            ':is(.elementor-element-d90c3d1,.tour-journey-discovery,[data-mad4b-highlights-slot="root"])',
            self.css,
        )
        self.assertIn("' tour-journey-discovery-editor '", self.renderer)
        self.assertIn("add_render_attribute('_wrapper','class','tour-journey-discovery')", self.renderer)

    def test_child_roles_have_semantic_css_and_explicit_migration_producers(self):
        roles = {
            'heading': ('9ff747a', 'tour-journey-heading-editor', '"heading"'),
            'content': ('975121c', 'tour-journey-content-editor', '"content"'),
            'related': ('6190bab', 'tour-journey-related-editor', '"related"'),
        }
        for role, (element_id, class_name, slot) in roles.items():
            with self.subTest(role=role):
                self.assertIn(f'.elementor-element-{element_id},.{class_name},[data-mad4b-highlights-slot={slot}]', self.css)
                self.assertIn(class_name, self.migration)

    def test_semantic_roles_cover_split_story_and_places_only_layouts(self):
        for selector in (
            '.tour-journey--split.tour-journey-enhanced > :is(.elementor-element-9ff747a,.tour-journey-heading-editor',
            '.tour-journey--split.tour-journey-enhanced > :is(.elementor-element-975121c,.tour-journey-content-editor',
            '.tour-journey--split.tour-journey-enhanced > :is(.elementor-element-6190bab,.tour-journey-related-editor',
            '.tour-journey--story.tour-journey-enhanced > :is(.elementor-element-9ff747a,.tour-journey-heading-editor',
            '.tour-journey--story.tour-journey-enhanced > :is(.elementor-element-6190bab,.tour-journey-related-editor',
            '.tour-journey--story.tour-journey-enhanced > :is(.elementor-element-975121c,.tour-journey-content-editor',
            '.tour-journey--places-only > :is(.elementor-element-9ff747a,.tour-journey-heading-editor',
            '.tour-journey--places-only > :is(.elementor-element-975121c,.tour-journey-content-editor',
            '.tour-journey--places-only > :is(.elementor-element-6190bab,.tour-journey-related-editor',
        ):
            with self.subTest(selector=selector):
                self.assertIn(selector, self.css)

    def test_legacy_id_fallback_is_retained_until_saved_template_migration_is_verified(self):
        # The source-only branch has no readback of persisted Elementor settings;
        # removing these fallbacks now could silently drop existing presentation.
        for element_id in ('d90c3d1', '9ff747a', '975121c', '6190bab'):
            with self.subTest(element_id=element_id):
                self.assertIn(f'.elementor-element-{element_id}', self.css)


if __name__ == '__main__':
    unittest.main()
