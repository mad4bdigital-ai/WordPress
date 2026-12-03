<?php
defined('ABSPATH') || exit;
return [
    'id' => 'term-image-css-bridge',
    'label' => 'Native Term Image Background',
    'version' => '1.0.2',
    'default_enabled' => true,
    'dependencies' => [],
    'boot' => static function (): void {
        if (class_exists('MAD4B_JetEngine_Term_Image_CSS_Bridge_V1', false)) return;
        require_once __DIR__ . '/class-term-image-css-bridge.php';
        MAD4B_JetEngine_Term_Image_CSS_Bridge_V1::boot();
    },
];
