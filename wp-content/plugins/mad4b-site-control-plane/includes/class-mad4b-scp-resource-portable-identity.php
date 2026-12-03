<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-resource-registry.php';

/** Advisory portable identity evidence; never equates local numeric identifiers. */
final class MAD4B_SCP_Resource_Portable_Identity {
	public static function project( $family, array $row, $language = null ) {
		$slug = $row['slug'] ?? ''; $name = $row['name'] ?? ''; $subtype = $row['subtype'] ?? '';
		$basis = 'unresolved'; $parts = array();
		if ( in_array( $family, array('post_type','taxonomy','options_page','content_type','data_store','jetengine_setting','jetengine_module'), true ) && is_string($slug) && '' !== $slug ) {
			$basis = 'native_slug_candidate'; $parts = array($slug);
		} elseif ( in_array( $family, array('listing','component','smart_filter','elementor_template'), true ) && is_string($slug) && '' !== $slug && is_string($language) && '' !== $language ) {
			$basis = 'localized_post_slug_candidate'; $parts = array($slug,$language,$subtype);
		} elseif ( in_array( $family, array('query','relation','glossary','meta_box'), true ) && is_string($name) && '' !== trim($name) ) {
			$basis = 'label_only_candidate'; $parts = array($name,$subtype);
		}
		$key = $parts ? hash('sha256',serialize(array($family,$basis,$parts))) : null;
		return array('family'=>$family,'local_id'=>$row['id'],'basis'=>$basis,'identity_parts'=>$parts,'candidate_key'=>$key,'definition_sha256'=>$row['definition_sha256']??null,'portable_identity_verified'=>false);
	}
	public static function inventory( array $input ) {
		if ( ! current_user_can('manage_options') ) return new WP_Error('resource_access_denied','Administrator required.');
		$start=$input['offset']??0;$limit=$input['limit']??100;
		if(!is_int($start)||$start<0||!is_int($limit)||$limit<1||$limit>200||($start>0&&!isset($input['snapshot_sha256'])))return new WP_Error('portable_page_invalid','Exact snapshot required for pagination.');
		if(isset($input['snapshot_sha256'])&&(!is_string($input['snapshot_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$input['snapshot_sha256'])))return new WP_Error('portable_snapshot_stale','Refresh identity inventory.');
		$family = $input['family']??'';
		// Reuse exact native registry snapshot and its collision checks.
		$offset=0; $sha=null; $rows=array();
		do {
			$page=MAD4B_SCP_Resource_Registry::inventory(array('family'=>$family,'offset'=>$offset,'limit'=>200,'snapshot_sha256'=>$sha));
			if(is_wp_error($page)) return $page;
			$sha=$page['snapshot_sha256']; $offset=$page['next_offset'];
			foreach($page['items'] as $row) {
				$lang=null;
				if(in_array($family,array('listing','component','smart_filter','elementor_template'),true)) {
					$post=get_post((int)$row['id']);
					if(!$post) return new WP_Error('portable_snapshot_changed','Post no longer exists.');
					$lang=defined('ICL_SITEPRESS_VERSION') ? apply_filters('wpml_element_language_code',null,array('element_id'=>$post->ID,'element_type'=>'post_'.$post->post_type)) : 'not_localized';
				}
				$rows[]=self::project($family,$row,$lang);
			}
		} while(null!==$offset);
		$counts=array_count_values(array_filter(array_column($rows,'candidate_key'),'is_string'));
		foreach($rows as &$r) $r['state']=null===$r['candidate_key']?'unresolved':($counts[$r['candidate_key']]>1?'ambiguous':'unique_candidate');
		unset($r);
		$profile = class_exists('MAD4B_SCP_Site_Profile') ? array('site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),'profile_digest'=>MAD4B_SCP_Site_Profile::profile_digest(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment()) : null;
		$snapshot=hash('sha256',serialize(array($profile,$sha,$rows)));
		if(isset($input['snapshot_sha256'])&&$input['snapshot_sha256']!==$snapshot) return new WP_Error('portable_snapshot_stale','Refresh identity inventory.');
		$items=array_slice($rows,$start,$limit);
		return array('contract'=>'mad4b.resource-portable-identity.v1','profile'=>$profile,'family'=>$family,'total'=>count($rows),'states'=>array_count_values(array_column($rows,'state')),'basis_counts'=>array_count_values(array_column($rows,'basis')),'snapshot_sha256'=>$snapshot,'native_snapshot_sha256'=>$sha,'items'=>$items,'next_offset'=>$start+count($items)<count($rows)?$start+count($items):null,'authorizing'=>false,'cross_site_identity_verified'=>false);
	}
}
