<?php
defined('ABSPATH') || exit;
return [
    'id' => 'term-image-css-bridge',
    'label' => 'Dynamic Term Image CSS Bridge',
    'version' => '1.0.1',
    'default_enabled' => true,
    'dependencies' => [],
    'boot' => static function (): void {
        require_once __DIR__ . '/class-term-image-css-bridge.php';
        MAD4B_JetEngine_Term_Image_CSS_Bridge_V1::boot();
    },
];
