<?php
defined('ABSPATH') || exit;

return [
    'id' => 'metakey-alias-compat',
    'label' => 'Meta Key Alias & Compat',
    'version' => '1.0.0',
    'default_enabled' => true,
    'dependencies' => [],
    'boot' => static function (): void {
        require_once __DIR__ . '/class-metakey-alias-compat.php';
        MAD4B_JetEngine_Metakey_Alias_Compat_V1::boot();
    },
];
