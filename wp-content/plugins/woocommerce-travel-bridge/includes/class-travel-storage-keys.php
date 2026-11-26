<?php
defined('ABSPATH') || exit;
/** Neutral logical roles. Existing physical keys remain the single storage authority. */
final class Travel_Storage_Keys {
    public const PRODUCT_SOURCE_ID='_etg_source_post_id';
    public const PRODUCT_SOURCE_TYPE='_etg_source_post_type';
    public const PERIOD_MODE='_etg_period_mode';
    public const SEASON_YEAR='_etg_season_year';
    public const PERIOD_GENERATED_AT='_etg_season_period_generated_at';
    public const PERIOD_ERROR='_etg_season_period_error';
}
