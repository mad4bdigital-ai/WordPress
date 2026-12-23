<?php
/**
 * Neutral option alias helper (zero-downtime transition from legacy brand-prefixed keys).
 * Reads neutral `dynamic-pricing-controls_*` keys first and falls back to legacy
 * `etg-dynamic-pricing-controls_*` without deleting or breaking live data.
 */
defined('ABSPATH') || exit;

final class MAD4B_Neutral_Option_Alias_V1 {
    public const NEUTRAL_PREFIX = 'dynamic-pricing-controls_';
    public const LEGACY_PREFIX = 'etg-dynamic-pricing-controls_';
    private const SENTINEL = '__mad4b_option_missing__';

    public static function neutral_key(string $suffix): string {
        $clean = ltrim($suffix, '_');
        return self::NEUTRAL_PREFIX . $clean;
    }

    public static function legacy_key(string $suffix): string {
        $clean = ltrim($suffix, '_');
        return self::LEGACY_PREFIX . $clean;
    }

    public static function get(string $suffix, $default = false) {
        $neutral = get_option(self::neutral_key($suffix), self::SENTINEL);
        if ($neutral !== self::SENTINEL) {
            return $neutral;
        }
        $legacy = get_option(self::legacy_key($suffix), self::SENTINEL);
        return $legacy !== self::SENTINEL ? $legacy : $default;
    }

    public static function set(string $suffix, $value, $autoload = false): bool {
        return update_option(self::neutral_key($suffix), $value, $autoload);
    }

    public static function backfill_from_legacy(string $suffix, bool $dry_run = true): array {
        $nk = self::neutral_key($suffix);
        $lk = self::legacy_key($suffix);
        $neutral = get_option($nk, self::SENTINEL);
        if ($neutral !== self::SENTINEL) {
            return ['status' => 'already_neutral', 'neutral_key' => $nk, 'legacy_key' => $lk];
        }
        $legacy = get_option($lk, self::SENTINEL);
        if ($legacy === self::SENTINEL) {
            return ['status' => 'legacy_missing', 'neutral_key' => $nk, 'legacy_key' => $lk];
        }
        if (!$dry_run) {
            update_option($nk, $legacy, false);
        }
        return ['status' => $dry_run ? 'would_backfill' : 'backfilled', 'neutral_key' => $nk, 'legacy_key' => $lk];
    }
}
