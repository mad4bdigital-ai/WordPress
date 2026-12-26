<?php
defined('ABSPATH') || exit;
if (!function_exists('mad4b_boot_native_migrated_mu_platform')) {
  function mad4b_boot_native_migrated_mu_platform(string $d): array {
    $l = [];
    foreach (['modules/infra/migrated-mu','modules/content/migrated-mu','modules/media/migrated-mu','modules/presentation/migrated-mu'] as $r) {
      $a = rtrim($d, '/') . '/' . $r;
      if (!is_dir($a)) continue;
      $fs = glob($a . '/*.php') ?: [];
      sort($fs, SORT_STRING);
      foreach ($fs as $f) {
        if (!is_file($f) || !is_readable($f)) continue;
        $b = basename($f);
        if (class_exists('MAD4B_Platform_Legacy_Owner_V1', false) && method_exists('MAD4B_Platform_Legacy_Owner_V1', 'loaded') && MAD4B_Platform_Legacy_Owner_V1::loaded($b)) continue;
        $k = realpath($f) ?: $f;
        if (isset($GLOBALS['mad4b_native_migrated_mu_paths'][$k])) continue;
        $src = @file_get_contents($f);
        if (is_string($src)) {
          if (preg_match_all('/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)\b/m', $src, $cm)) {
            $dup = false;
            foreach ($cm[1] as $cn) { if (class_exists($cn, false)) { $dup = true; break; } }
            if ($dup) { $GLOBALS['mad4b_native_migrated_mu_skipped'][] = $r . '/' . $b; continue; }
          }
          if (preg_match_all('/^\s*function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/m', $src, $fm)) {
            $dup = false;
            foreach ($fm[1] as $fnm) { if (function_exists($fnm)) { $dup = true; break; } }
            if ($dup) { $GLOBALS['mad4b_native_migrated_mu_skipped'][] = $r . '/' . $b; continue; }
          }
        }
        $GLOBALS['mad4b_native_migrated_mu_paths'][$k] = 'mad4b-platform';
        require_once $f;
        $l[] = $r . '/' . $b;
      }
    }
    $GLOBALS['mad4b_native_migrated_mu_registry']['mad4b-platform'] = $l;
    return $l;
  }
}
mad4b_boot_native_migrated_mu_platform(dirname(__DIR__));
