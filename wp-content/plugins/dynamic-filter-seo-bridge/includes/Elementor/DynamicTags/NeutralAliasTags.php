<?php
namespace DynamicFilterSEOBridge\Elementor\DynamicTags;

// Brand-neutral canonical aliases (dfsb-*) for legacy etg-* tags.
// Legacy etg-* tags remain registered in DynamicTagRegistrar for zero-downtime compatibility.

class DfsbFilterTitleTag extends FilterValueTag { protected function etgDefinition(): array { return array('dfsb-filter-title', 'Filter Title', 'title', 'text'); } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterIntroTag extends FilterValueTag { protected function etgDefinition(): array { return array('dfsb-filter-intro', 'Filter Intro', 'intro', 'text'); } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterResultSummaryTag extends FilterValueTag { protected function etgDefinition(): array { return array('dfsb-filter-result-summary', 'Filter Result Summary', 'result_summary', 'text'); } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterKeywordTag extends FilterValueTag { protected function etgDefinition(): array { return array('dfsb-filter-keyword', 'Filter Keyword', 'keyword', 'text'); } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterArchiveUrlTag extends FilterValueTag { protected function etgDefinition(): array { return array('dfsb-filter-archive-url', 'Filter Archive URL', 'url:archive', 'url'); } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterCurrentUrlTag extends FilterValueTag { protected function etgDefinition(): array { return array('dfsb-filter-current-url', 'Filter Current URL', 'url:current', 'url'); } public function get_group() { return 'dfsb-filter-seo'; } }

class DfsbInventoryValueTag extends InventoryValueTag { public function get_name() { return 'dfsb-inventory-value'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbInventoryUrlTag extends InventoryUrlTag { public function get_name() { return 'dfsb-inventory-url'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbContentSlotTag extends ContentSlotTag { public function get_name() { return 'dfsb-dynamic-content-slot'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbContentSlotUrlTag extends ContentSlotUrlTag { public function get_name() { return 'dfsb-content-slot-url'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbTermFieldTag extends TermFieldTag { public function get_name() { return 'dfsb-filter-term-field'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbTermMetaTag extends TermMetaTag { public function get_name() { return 'dfsb-filter-term-meta'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbTermSectionTag extends TermSectionTag { public function get_name() { return 'dfsb-filter-term-section'; } public function get_group() { return 'dfsb-filter-seo'; } }

class DfsbFilterImageTag extends FilterImageTag { public function get_name() { return 'dfsb-filter-image'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterImageUrlTag extends FilterImageUrlTag { public function get_name() { return 'dfsb-filter-image-url'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterGalleryTag extends FilterGalleryTag { public function get_name() { return 'dfsb-filter-gallery'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbFilterSlideshowTag extends FilterSlideshowTag { public function get_name() { return 'dfsb-filter-slideshow'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbContentSlotImageTag extends ContentSlotImageTag { public function get_name() { return 'dfsb-content-slot-image'; } public function get_group() { return 'dfsb-filter-seo'; } }
class DfsbContentSlotGalleryTag extends ContentSlotGalleryTag { public function get_name() { return 'dfsb-content-slot-gallery'; } public function get_group() { return 'dfsb-filter-seo'; } }
