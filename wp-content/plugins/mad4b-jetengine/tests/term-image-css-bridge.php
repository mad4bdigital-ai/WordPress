<?php
defined('ABSPATH') || exit;
require_once WP_PLUGIN_DIR . '/mad4b-jetengine/modules/term-image-css-bridge/class-term-image-css-bridge.php';

$assert = static function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$tag = '[elementor-tag id="aa2a3d1" name="jet-term-image" settings="%7B%22taxonomy%22%3A%22destinations%22%2C%22meta_field%22%3A%22featured_image%22%7D"]';
$data = [[
    'id' => '72ce2a0',
    'elType' => 'container',
    'settings' => ['__dynamic__' => ['background_image' => $tag]],
    'elements' => [],
]];
$map = MAD4B_JetEngine_Term_Image_CSS_Bridge_V1::extract_term_image_elements($data, 'destinations');
$assert(['72ce2a0' => 'featured_image'] === $map, 'term-image tag extraction failed');
$assert([] === MAD4B_JetEngine_Term_Image_CSS_Bridge_V1::extract_term_image_elements($data, 'other-taxonomy'), 'taxonomy mismatch must not match');
$html = '<div class="elementor-element elementor-element-72ce2a0" data-id="72ce2a0" style="border-radius:8px;"></div>';
$patched = MAD4B_JetEngine_Term_Image_CSS_Bridge_V1::inject_inline_background($html, '72ce2a0', 'https://example.test/country.jpg');
$assert(false !== strpos($patched, 'data-mad4b-term-image-css="1"'), 'bridge marker missing');
$assert(false !== strpos($patched, 'background-image:url(&quot;https://example.test/country.jpg&quot;) !important;'), 'inline background image missing');
$assert(false !== strpos($patched, 'border-radius:8px;'), 'existing inline style was not preserved');
$unchanged = MAD4B_JetEngine_Term_Image_CSS_Bridge_V1::inject_inline_background('<div data-id="other"></div>', '72ce2a0', 'https://example.test/country.jpg');
$assert('<div data-id="other"></div>' === $unchanged, 'unmatched element must remain unchanged');
echo "PASS: term-image CSS bridge contract (6 assertions)" . PHP_EOL;
