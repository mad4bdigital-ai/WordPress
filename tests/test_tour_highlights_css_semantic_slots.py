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
SEMANTIC_MARKER = '/* Semantic-only aliases; original Elementor ID fallback rules above remain unchanged. */'


class TourHighlightsSemanticSlotSelectors(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.css = CSS.read_text()
        cls.renderer = RENDERER.read_text()
        cls.migration = ROLE_MIGRATION.read_text()
        if SEMANTIC_MARKER not in cls.css:
            raise AssertionError('semantic-only successor block is missing')
        cls.semantic_css = cls.css.split(SEMANTIC_MARKER, 1)[1]

    def test_root_role_uses_the_renderer_produced_class_alias(self):
        self.assertIn(':is(.tour-journey-discovery)', self.semantic_css)
        self.assertIn("' tour-journey-discovery-editor '", self.renderer)
        self.assertIn("add_render_attribute('_wrapper','class','tour-journey-discovery')", self.renderer)
        self.assertNotIn('data-mad4b-highlights-slot', self.css)

    def test_child_roles_use_migration_produced_classes(self):
        roles = {
            'heading': ('9ff747a', 'tour-journey-heading-editor'),
            'content': ('975121c', 'tour-journey-content-editor'),
            'related': ('6190bab', 'tour-journey-related-editor'),
        }
        for role, (element_id, class_name) in roles.items():
            with self.subTest(role=role):
                self.assertIn(f':is(.{class_name})', self.semantic_css)
                self.assertIn(class_name, self.migration)
                self.assertNotIn(f'.elementor-element-{element_id}', self.semantic_css)

    def test_semantic_roles_cover_split_story_and_places_only_layouts(self):
        for selector in (
            '.tour-journey--split.tour-journey-enhanced> :is(.tour-journey-heading-editor)',
            '.tour-journey--split.tour-journey-enhanced> :is(.tour-journey-content-editor)',
            '.tour-journey--split.tour-journey-enhanced> :is(.tour-journey-related-editor)',
            '.tour-journey--story.tour-journey-enhanced> :is(.tour-journey-heading-editor)',
            '.tour-journey--story.tour-journey-enhanced> :is(.tour-journey-related-editor)',
            '.tour-journey--story.tour-journey-enhanced> :is(.tour-journey-content-editor)',
            '.tour-journey--places-only> :is(.tour-journey-heading-editor)',
            '.tour-journey--places-only> :is(.tour-journey-content-editor)',
            '.tour-journey--places-only> :is(.tour-journey-related-editor)',
        ):
            with self.subTest(selector=selector):
                self.assertIn(selector, self.semantic_css)

    def test_legacy_element_ids_are_replaced_by_semantic_classes(self):
        # Saved Elementor/JetEngine templates carry semantic mad4b-* classes;
        # CSS no longer depends on local Elementor element IDs.
        replacements = {
            'd90c3d1': '.mad4b-tour-highlights',
            '9ff747a': '.mad4b-journey-story',
            '975121c': '.mad4b-journey-summary',
            '6190bab': '.mad4b-journey-places',
        }
        for element_id, semantic_class in replacements.items():
            with self.subTest(element_id=element_id, semantic_class=semantic_class):
                self.assertNotIn(f'.elementor-element-{element_id}', self.css)
                self.assertIn(semantic_class, self.css)


    def test_split_related_editor_uses_static_position_without_sticky_overlap(self):
        self.assertIn('.jd-v2.tour-journey--split .tour-journey-related-editor', self.css)
        self.assertIn('position:static;align-self:start;', self.css)
        self.assertNotIn('position:sticky;top:96px;align-self:start;', self.css)

if __name__ == '__main__':
    unittest.main()
