<?php
/** Observe the current database connection without returning credentials or rows. */
global $wpdb;
$sql='SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256)';
$hash=$wpdb->get_var($sql);
if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||$wpdb->last_error!=='') WP_CLI::error('database endpoint observation unavailable');
echo wp_json_encode(['contract'=>'mad4b.database.wordpress-endpoint-observation.v1',
    'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),
    'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),
    'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
    'endpoint_sha256'=>$hash,'table_prefix'=>$wpdb->prefix,'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]);
