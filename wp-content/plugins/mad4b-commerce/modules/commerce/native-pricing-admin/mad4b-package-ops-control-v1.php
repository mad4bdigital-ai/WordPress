<?php
/**
 * MAD4B Package Ops Control v1
 * Unified WP-CLI, REST, and MCP management for dynamic package_rules (with manual fallback),
 * tour-rate property alternatives sync, and occupancy policy.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Package_Ops_Control_V1', false)) {
final class MAD4B_Package_Ops_Control_V1 {
 public const VERSION = '1.0.0';
 public const OPTIONAL_SERVICES_OPT = 'mad4b_optional_services_policy_v1';
 public const REST_NS = 'mad4b-pricing/v1';
 public const DIM_OPTION = 'mad4b_dynamic_dimension_markup_v1';
 public const DIM_BAK = 'mad4b_dynamic_dimension_markup_v1_bak_20261227';
 public const FORMULA_OPT = 'mad4b_pricing_formula_config_v1';

 public static function boot(): void {
  add_action('rest_api_init', [self::class, 'register_rest_routes']);
  add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
  add_filter('mad4b_pricing_ops_mcp_tools', [self::class, 'mcp_tools_manifest']);
  add_action('admin_menu', [self::class, 'register_admin_page'], 99);
  add_filter('update_post_metadata', [self::class, 'guard_related_properties_meta'], 10, 4);
  add_action('package_levels_edit_form_fields', [self::class, 'render_package_level_markup_fields'], 20);
  add_action('edited_package_levels', [self::class, 'save_package_level_markup_fields'], 20);
  add_shortcode('mad4b_accommodation_stages', [self::class, 'shortcode_accommodation_stages']);
  add_action('jet-engine/modules/dynamic-visibility/conditions/register', [self::class, 'register_jedv_conditions'], 25);
  if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
   WP_CLI::add_command('mad4b-ops', [self::class, 'cli']);
  }
 }

 public static function register_abilities(): void {
  if (!function_exists('wp_register_ability')) return;
  wp_register_ability('mad4b/package-ops-status', [
   'label' => 'MAD4B Package Ops Status',
   'description' => 'Read-only package ops status with dry_run preview semantics.',
   'permission_callback' => static fn(): bool => current_user_can('manage_options'),
   'execute_callback' => static function($input = []): array {
    $args = is_array($input) ? $input : [];
    $out = self::status();
    $out['dry_run'] = array_key_exists('dry_run', $args) ? (bool) $args['dry_run'] : true;
    return $out;
   },
  ]);
 }
 public static function register_rest_routes(): void {
  $a = static fn(): bool => current_user_can('manage_options');
  register_rest_route(self::REST_NS, '/ops/status', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::status(),200)]);
  register_rest_route(self::REST_NS, '/ops/package-rules', [
   ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::get_package_rules(),200)],
   ['methods'=>'POST','permission_callback'=>$a,'callback'=>[self::class,'rest_save_package_rules']],
  ]);
  register_rest_route(self::REST_NS, '/ops/package-rules/resolve', ['methods'=>'POST','permission_callback'=>$a,'callback'=>[self::class,'rest_resolve_package_markup']]);
  register_rest_route(self::REST_NS, '/ops/rate-properties/sync', ['methods'=>'POST','permission_callback'=>$a,'callback'=>[self::class,'rest_sync_rate_properties']]);
  register_rest_route(self::REST_NS, '/ops/alerts', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::alerts(),200)]);
  register_rest_route(self::REST_NS, '/ops/hotel-alternatives', ['methods'=>'GET','permission_callback'=>'__return_true','callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::hotel_alternatives_public((int)$q->get_param('tour_id'),(int)$q->get_param('rate_id'),max(1,(int)$q->get_param('adults')),strtoupper((string)$q->get_param('currency'))?:'USD'),200)]);
  register_rest_route(self::REST_NS, '/ops/charm-pricing', [
   ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::get_charm_pricing((int)$q->get_param('tour_id')),200)],
   ['methods'=>'POST','permission_callback'=>$a,'callback'=>[self::class,'rest_save_charm_pricing']],
  ]);
  register_rest_route(self::REST_NS, '/ops/formulas', [['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::get_formulas(),200)],['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::save_formulas((array)$q->get_json_params()),200)]]);
  register_rest_route(self::REST_NS, '/ops/property/resolve-cost', ['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::resolve_property_cost_smart((int)$q->get_param('property_id'),(string)($q->get_param('occupancy')?:'double'),(string)($q->get_param('season_key')?:'')),200)]);
  register_rest_route(self::REST_NS, '/ops/tour-rate/pricing-mode', ['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::preview_or_apply_rate_auto_components((int)$q->get_param('rate_id'),(string)($q->get_param('mode')?:''),filter_var($q->get_param('apply'),FILTER_VALIDATE_BOOLEAN)),200)]);
  register_rest_route(self::REST_NS, '/ops/itinerary-overnight/status', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::itinerary_overnight_status(),200)]);
  register_rest_route(self::REST_NS, '/ops/itinerary-overnight/backfill', ['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::itinerary_overnight_backfill(!filter_var($q->get_param('apply'),FILTER_VALIDATE_BOOLEAN)),200)]);
  register_rest_route(self::REST_NS, '/ops/transport-tier-policy', [
   ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::get_transport_tier_policy(),200)],
   ['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::save_transport_tier_policy((array)$q->get_json_params()),200)],
  ]);
  register_rest_route(self::REST_NS, '/ops/transport-options', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::rest_transport_options($q),200)]);
  register_rest_route(self::REST_NS, '/ops/property-unit-markup', [['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::get_property_unit_markup_rules(),200)],['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::save_property_unit_markup_rules((array)$q->get_json_params()),200)]]);
  register_rest_route(self::REST_NS, '/ops/property-unit-markup/resolve', ['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::resolve_property_and_unit_markup((int)$q->get_param('property_id'),(string)($q->get_param('unit_kind')?:''),(int)$q->get_param('unit_post_id'),(float)($q->get_param('base_markup')?:1.2)),200)]);
  register_rest_route(self::REST_NS, '/ops/media-specs-audit', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::media_specs_audit((int)$q->get_param('tour_id')),200)]);
  register_rest_route(self::REST_NS, '/ops/parity-check', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::parity_check(),200)]);
  register_rest_route(self::REST_NS, '/ops/optional-services-policy', [['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::get_optional_services_policy(),200)],['methods'=>'POST','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::save_optional_services_policy((array)$q->get_json_params()),200)]]);
  register_rest_route(self::REST_NS, '/ops/tour-context-services', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::resolve_tour_context_services((int)$q->get_param('tour_id'),(int)$q->get_param('pkg_term_id')),200)]);
  register_rest_route(self::REST_NS, '/ops/operational-services-audit', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::operational_services_audit(),200)]);
  register_rest_route(self::REST_NS, '/ops/wpml-parity', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::wpml_parity_audit(),200)]);
  register_rest_route(self::REST_NS, '/ops/web-search-queue', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::get_web_search_trigger_queue_summary(),200)]);
  register_rest_route(self::REST_NS, '/ops/media-integrity', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(self::audit_media_integrity(),200)]);
  register_rest_route(self::REST_NS, '/ops/mcp-tools', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn()=>new WP_REST_Response(['version'=>self::VERSION,'namespace'=>self::REST_NS,'tools'=>apply_filters('mad4b_pricing_ops_mcp_tools',[])],200)]);
 }

 public static function mcp_tools_manifest(array $t = []): array {
  $ns = '/wp-json/' . self::REST_NS;
  return array_merge($t, [
   ['name'=>'mad4b_ops_status','description'=>'Status of package_rules, manual fallback, occupancy policy.','method'=>'GET','endpoint'=>"$ns/ops/status",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_get_package_rules','description'=>'List canonical package_levels and dynamic package_rules.','method'=>'GET','endpoint'=>"$ns/ops/package-rules",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_save_package_rules','description'=>'Upsert package_rules with WPML sync and manual fallback.','method'=>'POST','endpoint'=>"$ns/ops/package-rules",'inputSchema'=>['type'=>'object','required'=>['rules'],'properties'=>['rules'=>['type'=>'array']]]],
   ['name'=>'mad4b_ops_resolve_package_markup','description'=>'Resolve package_level markup with manual fallback.','method'=>'POST','endpoint'=>"$ns/ops/package-rules/resolve",'inputSchema'=>['type'=>'object','required'=>['tour_id'],'properties'=>['tour_id'=>['type'=>'integer'],'rate_id'=>['type'=>'integer'],'base_amount'=>['type'=>'number']]]],
   ['name'=>'mad4b_ops_sync_rate_properties','description'=>'Preview or apply eligible rate property alternatives.','method'=>'POST','endpoint'=>"$ns/ops/rate-properties/sync",'inputSchema'=>['type'=>'object','required'=>['tour_id'],'properties'=>['tour_id'=>['type'=>'integer'],'apply'=>['type'=>'boolean']]]],
   ['name'=>'mad4b_ops_alerts','description'=>'Read control-plane alerts for package_rules fallback, rate properties missing cost, and out-of-sync alternatives.','method'=>'GET','endpoint'=>"$ns/ops/alerts",'inputSchema'=>['type'=>'object','properties'=>['tour_id'=>['type'=>'integer']]]],
   ['name'=>'mad4b_ops_charm_pricing','description'=>'Read global/custom/per-tour charm pricing policy with automatic rate inheritance and live parity check.','method'=>'GET','endpoint'=>"$ns/ops/charm-pricing",'inputSchema'=>['type'=>'object','properties'=>['tour_id'=>['type'=>'integer']]]],
   ['name'=>'mad4b_ops_save_charm_pricing','description'=>'Update global charm pricing settings, custom rules, or per-tour override (inherit|off|mode).','method'=>'POST','endpoint'=>"$ns/ops/charm-pricing",'inputSchema'=>['type'=>'object','properties'=>['enabled'=>['type'=>'boolean'],'mode'=>['type'=>'string'],'egp_step'=>['type'=>'integer'],'respect_min_floor'=>['type'=>'boolean'],'custom_rules'=>['type'=>'array'],'tour_id'=>['type'=>'integer'],'tour_override'=>['type'=>'string']]]],
   ['name'=>'mad4b_ops_get_formulas','description'=>'Read DB-backed pricing formulas.','method'=>'GET','endpoint'=>"$ns/ops/formulas",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_save_formulas','description'=>'Save DB-backed pricing formulas.','method'=>'POST','endpoint'=>"$ns/ops/formulas",'inputSchema'=>['type'=>'object','properties'=>['hotel_delta_tax_mode'=>['type'=>'string'],'hotel_delta_nights_mode'=>['type'=>'string'],'hotel_delta_markup_source'=>['type'=>'string'],'tour_rate_pricing_mode'=>['type'=>'string']]]],
   ['name'=>'mad4b_ops_resolve_property_cost','description'=>'Resolve property cost (units->seasonal->native base).','method'=>'POST','endpoint'=>"$ns/ops/property/resolve-cost",'inputSchema'=>['type'=>'object','required'=>['property_id'],'properties'=>['property_id'=>['type'=>'integer'],'occupancy'=>['type'=>'string']]]],
   ['name'=>'mad4b_ops_rate_pricing_mode','description'=>'Inspect/override manual vs auto_components tour-rate mode.','method'=>'POST','endpoint'=>"$ns/ops/tour-rate/pricing-mode",'inputSchema'=>['type'=>'object','required'=>['rate_id'],'properties'=>['rate_id'=>['type'=>'integer'],'mode'=>['type'=>'string'],'apply'=>['type'=>'boolean']]]],
   ['name'=>'mad4b_ops_itinerary_overnight_status','description'=>'Coverage report of native itinerary_item mad4b_overnight_kind across published tours.','method'=>'GET','endpoint'=>"$ns/ops/itinerary-overnight/status",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_itinerary_overnight_backfill','description'=>'Smart WPML-first + title-based backfill of mad4b_overnight_kind/destination (dry_run by default).','method'=>'POST','endpoint'=>"$ns/ops/itinerary-overnight/backfill",'inputSchema'=>['type'=>'object','properties'=>['apply'=>['type'=>'boolean']]]],
   ['name'=>'mad4b_ops_get_transport_tier_policy','description'=>'Read package_level -> transportation-types qualification policy (Silver=Talgo/VIP, Gold=Sleeping/Flight, Platinum=Flight/Sleeping, Diamond=Flight only).','method'=>'GET','endpoint'=>"$ns/ops/transport-tier-policy",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_save_transport_tier_policy','description'=>'Save DB-backed transport tier qualification policy.','method'=>'POST','endpoint'=>"$ns/ops/transport-tier-policy",'inputSchema'=>['type'=>'object','required'=>['tiers'],'properties'=>['tiers'=>['type'=>'object']]]],
   ['name'=>'mad4b_ops_list_transport_options','description'=>'Resolve qualified transportations for a package tier, stage key, and itinerary lodging kind.','method'=>'GET','endpoint'=>"$ns/ops/transport-options",'inputSchema'=>['type'=>'object','properties'=>['pkg_term_id'=>['type'=>'integer'],'stage_key'=>['type'=>'string'],'lodging_kind'=>['type'=>'string'],'stage_idx'=>['type'=>'integer']]]],
   ['name'=>'mad4b_ops_get_property_unit_markup','description'=>'Read property_type_rules and unit_type_rules.','method'=>'GET','endpoint'=>"$ns/ops/property-unit-markup",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_save_property_unit_markup','description'=>'Save property_type_rules and unit_type_rules.','method'=>'POST','endpoint'=>"$ns/ops/property-unit-markup",'inputSchema'=>['type'=>'object','properties'=>['property_type_rules'=>['type'=>'array'],'unit_type_rules'=>['type'=>'array']]]],
   ['name'=>'mad4b_ops_resolve_property_unit_markup','description'=>'Resolve property/unit markup factor.','method'=>'POST','endpoint'=>"$ns/ops/property-unit-markup/resolve",'inputSchema'=>['type'=>'object','required'=>['property_id'],'properties'=>['property_id'=>['type'=>'integer'],'unit_kind'=>['type'=>'string'],'unit_post_id'=>['type'=>'integer']]]],
   ['name'=>'mad4b_ops_media_specs_audit','description'=>'Audit gallery/unit_gellery/specs/amenities coverage for tour stage properties.','method'=>'GET','endpoint'=>"$ns/ops/media-specs-audit",'inputSchema'=>['type'=>'object','properties'=>['tour_id'=>['type'=>'integer']]]],
   ['name'=>'mad4b_ops_parity_check','description'=>'Live parity matrix across REST, MCP, WP-CLI, and Admin UI.','method'=>'GET','endpoint'=>"$ns/ops/parity-check",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_hotel_alternatives','description'=>'List qualified hotel alternatives and stage options for a tour rate.','method'=>'GET','endpoint'=>"$ns/ops/hotel-alternatives",'inputSchema'=>['type'=>'object','required'=>['tour_id','rate_id'],'properties'=>['tour_id'=>['type'=>'integer'],'rate_id'=>['type'=>'integer'],'adults'=>['type'=>'integer'],'currency'=>['type'=>'string']]]],
   ['name'=>'mad4b_ops_get_optional_services_policy','description'=>'Read global optional services policy.','method'=>'GET','endpoint'=>"$ns/ops/optional-services-policy",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_save_optional_services_policy','description'=>'Save global optional services and per-tier inclusion policy.','method'=>'POST','endpoint'=>"$ns/ops/optional-services-policy",'inputSchema'=>['type'=>'object','properties'=>['entry_visa'=>['type'=>'object'],'operational_services'=>['type'=>'object'],'road_transfers'=>['type'=>'object'],'tier_inclusions'=>['type'=>'object']]]],
   ['name'=>'mad4b_ops_list_tour_context_services','description'=>'Resolve itinerary-qualified road transfers and optional checkbox services.','method'=>'GET','endpoint'=>"$ns/ops/tour-context-services",'inputSchema'=>['type'=>'object','required'=>['tour_id'],'properties'=>['tour_id'=>['type'=>'integer']]]],
   ['name'=>'mad4b_ops_wpml_parity','description'=>'Thin aggregator for WPML Copy(1) field hygiene, per-language parity alerts, native plugin handshakes (wp-abilities/v1, wpml/v1, elementor-mcp, jet-engine/v2, wc/v3), and jobs-family bindings.','method'=>'GET','endpoint'=>"$ns/ops/wpml-parity",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_operational_services_audit','description'=>'Audit operational-services CPT pricing, tier rules, JetEngine listing readiness, travel-visa CPT count, and optional_services_policy DB persistence.','method'=>'GET','endpoint'=>"$ns/ops/operational-services-audit",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
   ['name'=>'mad4b_ops_occupancy_policy','description'=>'Read or save multi-stage occupancy/hotel-delta policy.','method'=>'GET','endpoint'=>"$ns/multi-stage-rate-cost/occupancy-policy",'inputSchema'=>['type'=>'object','properties'=>new stdClass()]],
  ]);
 }

 public static function status(): array {
  $dim = get_option(self::DIM_OPTION, []);
  $pr = is_array($dim['package_rules'] ?? null) ? $dim['package_rules'] : [];
  $en = array_values(array_filter($pr, static fn($r): bool => is_array($r) && !empty($r['enabled'])));
  $occ = class_exists('MAD4B_Multi_Stage_Rate_Cost_Engine_V1', false) ? MAD4B_Multi_Stage_Rate_Cost_Engine_V1::occupancy_policy() : null;
  return [
   'version'=>self::VERSION,'dimension_option'=>self::DIM_OPTION,
   'dimension_enabled'=>!empty($dim['enabled']) && !empty($dim['commercial_active']),
   'sequence'=>is_array($dim['sequence'] ?? null) ? $dim['sequence'] : [],
   'type_rules_count'=>is_array($dim['type_rules'] ?? null) ? count($dim['type_rules']) : 0,
   'package_rules_count'=>count($pr),'package_rules_enabled_count'=>count($en),
   'manual_fallback_active'=>count($en)===0,'occupancy_policy'=>$occ,
   'charm_pricing'=>self::get_charm_pricing(0)['global']??null,
   'formulas'=>self::get_formulas(),
   'mcp_tools_count'=>count(apply_filters('mad4b_pricing_ops_mcp_tools',[])),
  ];
 }

 public static function canonical_package_terms(): array {
  $out = [];
  if (!taxonomy_exists('package_levels')) return $out;
  $terms = get_terms(['taxonomy'=>'package_levels','hide_empty'=>false]);
  if (is_wp_error($terms) || !is_array($terms)) return $out;
  foreach ($terms as $t) {
   $lang = (string)apply_filters('wpml_element_language_code', null, ['element_id'=>$t->term_id,'element_type'=>'package_levels']);
   if ($lang !== '' && $lang !== 'en') continue;
   $out[] = ['term_id'=>(int)$t->term_id,'slug'=>(string)$t->slug,'name'=>(string)$t->name,'order'=>(int)get_term_meta($t->term_id,'package_order',true),'language'=>$lang?:'en'];
  }
  usort($out, static fn($a,$b): int => $a['order'] <=> $b['order'] ?: $a['term_id'] <=> $b['term_id']);
  return $out;
 }

 public static function get_package_rules(): array {
  $dim = get_option(self::DIM_OPTION, []);
  $rules = is_array($dim['package_rules'] ?? null) ? $dim['package_rules'] : [];
  return ['option'=>self::DIM_OPTION,'key'=>'package_rules','manual_fallback_supported'=>true,'canonical_terms'=>self::canonical_package_terms(),'rules'=>$rules,'rules_count'=>count($rules),'enabled_count'=>count(array_filter($rules, static fn($r): bool => is_array($r) && !empty($r['enabled'])))];
 }

 public static function save_package_rules(array $in): array|WP_Error {
  $dim = get_option(self::DIM_OPTION, []);
  if (!is_array($dim)) $dim = [];
  if (get_option(self::DIM_BAK, false) === false) update_option(self::DIM_BAK, $dim, false);
  $map = [];
  foreach ((array)($dim['package_rules'] ?? []) as $r) if (is_array($r) && !empty($r['term_id'])) $map[(int)$r['term_id']] = $r;
  foreach ($in as $r) {
   if (!is_array($r)) continue;
   $tid = (int)($r['term_id'] ?? 0); $pct = $r['increase_percent'] ?? null;
   if ($tid < 1 || !is_numeric($pct)) return new WP_Error('invalid_package_rule','term_id and numeric increase_percent required',['status'=>422]);
   $term = get_term($tid,'package_levels');
   if (!$term || is_wp_error($term)) return new WP_Error('unknown_package_term',"Unknown package_levels term_id: $tid",['status'=>422]);
   $pv = max(0.0, min(300.0, (float)$pct));
   $ord = (int)get_term_meta($tid,'package_order',true);
   $map[$tid] = [
    'term_id'=>$tid,
    'language'=>(string)apply_filters('wpml_element_language_code',null,['element_id'=>$tid,'element_type'=>'package_levels'])?:'en',
    'label'=>(!empty($r['label']) && is_string($r['label'])) ? sanitize_text_field($r['label']) : (string)$term->name,
    'increase_percent'=>round($pv,4),'factor_percent'=>round(100.0+$pv,4),
    'priority'=>isset($r['priority']) ? (int)$r['priority'] : ($ord>0 ? $ord*100 : 100),
    'enabled'=>isset($r['enabled']) ? (bool)$r['enabled'] : ($pv>0.0),
    'fallback_mode'=>'manual_rate_price',
   ];
  }
  $dim['package_rules'] = array_values($map);
  if (!is_array($dim['sequence'] ?? null)) $dim['sequence'] = ['tour_type','package_level'];
  elseif (!in_array('package_level',$dim['sequence'],true)) $dim['sequence'][] = 'package_level';
  $dim['updated_at'] = gmdate('c');
  update_option(self::DIM_OPTION, $dim, false);
  return self::get_package_rules();
 }

 public static function render_package_level_markup_fields(WP_Term $term): void {
  $en = get_term_meta($term->term_id, '_mad4b_package_markup_enabled', true) === '1';
  $pct = get_term_meta($term->term_id, '_mad4b_package_markup_percent', true);
  wp_nonce_field('mad4b_pkg_markup_' . $term->term_id, 'mad4b_pkg_markup_nonce');
  echo '<tr class="form-field"><th scope="row"><label for="mad4b_pkg_markup_enabled">Optional Tier Markup Override</label></th><td>';
  echo '<label><input type="checkbox" id="mad4b_pkg_markup_enabled" name="mad4b_pkg_markup_enabled" value="1"' . checked($en, true, false) . ' /> Enable custom markup override for this package level</label>';
  echo '<p class="description">Optional. When disabled, pricing still differs naturally via properties and transportations assigned to this package level.</p></td></tr>';
  echo '<tr class="form-field"><th scope="row"><label for="mad4b_pkg_markup_percent">Tier Markup Percent (%)</label></th><td>';
  echo '<input type="number" step="0.01" min="0" max="300" id="mad4b_pkg_markup_percent" name="mad4b_pkg_markup_percent" value="' . esc_attr((string)$pct) . '" style="width:120px" /> %';
  echo '<p class="description">Overrides Dynamic Pricing Control Workspace rule for this term when enabled above.</p></td></tr>';
 }

 public static function save_package_level_markup_fields(int $term_id): void {
  if (!isset($_POST['mad4b_pkg_markup_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_pkg_markup_nonce'])), 'mad4b_pkg_markup_' . $term_id)) return;
  if (!current_user_can('manage_categories')) return;
  $en = !empty($_POST['mad4b_pkg_markup_enabled']) ? '1' : '0';
  $pct = isset($_POST['mad4b_pkg_markup_percent']) && $_POST['mad4b_pkg_markup_percent'] !== '' ? max(0.0, min(300.0, (float)$_POST['mad4b_pkg_markup_percent'])) : '';
  update_term_meta($term_id, '_mad4b_package_markup_enabled', $en);
  update_term_meta($term_id, '_mad4b_package_markup_percent', $pct === '' ? '' : round($pct, 4));
 }

 public static function resolve_package_markup(int $tour_id, int $rate_id = 0, float $base = 0.0): array {
  $dim = get_option(self::DIM_OPTION, []);
  $pkg = $rate_id > 0 ? (int)get_post_meta($rate_id,'related_package_term_id',true) : 0;
  if ($rate_id > 0 && $base <= 0.0) $base = (float)get_post_meta($rate_id,'double_price',true);
  $tids = $pkg > 0 ? [$pkg] : (taxonomy_exists('package_levels') ? wp_get_post_terms($tour_id,'package_levels',['fields'=>'ids']) : []);
  $tids = (!is_wp_error($tids) && is_array($tids)) ? array_map('intval', $tids) : [];
  $out = ['tour_id'=>$tour_id,'rate_id'=>$rate_id,'package_term_id'=>$pkg,'base_amount'=>round($base,2),'adjusted_amount'=>round($base,2),'increase_percent'=>0.0,'factor_percent'=>100.0,'source'=>'component_qualified','reason'=>'no_term_markup_override_using_component_tier'];
  foreach ($tids as $tid) {
   if (get_term_meta($tid, '_mad4b_package_markup_enabled', true) === '1') {
    $mp = get_term_meta($tid, '_mad4b_package_markup_percent', true);
    if (is_numeric($mp)) {
     $pc = max(0.0, min(300.0, (float)$mp));
     $out['source']='native_term_meta'; $out['reason']='matched_term_meta_override';
     $out['matched_term_id']=$tid; $out['increase_percent']=round($pc,4); $out['factor_percent']=round(100.0+$pc,4);
     if ($base > 0.0) $out['adjusted_amount']=round($base*(1.0+($pc/100.0)),2);
     return $out;
    }
   }
  }
  if (!is_array($dim) || empty($dim['enabled']) || empty($dim['commercial_active'])) { $out['reason'] = 'dynamic_policy_disabled_using_component_tier'; return $out; }
  $rules = is_array($dim['package_rules'] ?? null) ? $dim['package_rules'] : [];
  if (!$rules) { $out['reason'] = 'package_rules_optional_using_component_tier'; return $out; }
  if (!$tids) { $out['reason'] = 'no_package_level_term'; return $out; }
  $best = null;
  foreach ($rules as $r) {
   if (!is_array($r) || empty($r['enabled']) || !in_array((int)($r['term_id']??0),$tids,true)) continue;
   $pr = (int)($r['priority']??0); $pc = (float)($r['increase_percent']??0);
   if ($best===null || $pr>(int)($best['priority']??0) || ($pr===(int)($best['priority']??0) && $pc>(float)($best['increase_percent']??0))) $best = $r;
  }
  if ($best === null) { $out['reason'] = 'no_matching_enabled_package_rule_using_component_tier'; return $out; }
  $pc = max(0.0,(float)($best['increase_percent']??0));
  $out['source']='dynamic_package_rule'; $out['reason']='matched_enabled_rule'; $out['matched_rule']=$best;
  $out['increase_percent']=round($pc,4); $out['factor_percent']=round(100.0+$pc,4);
  if ($base > 0.0) $out['adjusted_amount'] = round($base*(1.0+($pc/100.0)),2);
  return $out;
 }

 public static function plan_or_sync_rate_properties(int $tour_id, bool $apply = false): array|WP_Error {
  if ($tour_id < 1 || get_post_type($tour_id) !== 'tours-and-activities') return new WP_Error('invalid_tour_id','Invalid tour ID',['status'=>422]);
  $plan = get_post_meta($tour_id,'_mad4b_package_accommodation_source_plan_v1',true);
  $cands = [];
  foreach ((array)($plan['stages'] ?? []) as $st) {
   foreach ((array)($st['hotel_alternatives_or_by_tier'] ?? []) as $tid => $pids) {
    foreach ((array)$pids as $pid) { $p=(int)$pid; if ($p>0 && get_post_type($p)==='properties' && get_post_status($p)==='publish') $cands[(string)$tid][$p]=$p; }
   }
  }
  $rates = get_posts(['post_type'=>'tour-rates','post_status'=>'publish','numberposts'=>-1,'meta_key'=>'related_tour_id','meta_value'=>(string)$tour_id,'fields'=>'ids']);
  $rep = [];
  foreach ($rates as $rid) {
   $pkg = (string)get_post_meta($rid,'related_package_term_id',true);
   $raw = get_post_meta($rid,'related_properties_id',true);
   $arr = is_array($raw) ? $raw : (is_string($raw)&&$raw!=='' ? (array)(maybe_unserialize($raw)?:explode(',',$raw)) : []);
   $bef = array_values(array_unique(array_filter(array_map('intval',$arr), static fn($i):bool=>$i>0)));
   $cnd = isset($cands[$pkg]) ? array_values($cands[$pkg]) : [];
   $aft = array_values(array_unique(array_merge($bef,$cnd)));
   $chg = ($aft !== $bef);
   if ($apply && $chg) {
    if (get_post_meta($rid,'_mad4b_related_properties_id_bak_20261227',true)==='') update_post_meta($rid,'_mad4b_related_properties_id_bak_20261227',$raw);
    update_post_meta($rid,'related_properties_id',array_map('strval',$aft));
    update_post_meta($rid,'has_properties','1'); clean_post_cache($rid);
   }
   $sc = class_exists('MAD4B_Package_Rate_Component_Contract_V1',false) ? MAD4B_Package_Rate_Component_Contract_V1::ratePropertyScope((int)$rid) : null;
   $rep[] = ['rate_id'=>(int)$rid,'package_term_id'=>$pkg,'before_ids'=>$bef,'candidate_ids'=>$cnd,'after_ids'=>$aft,'changed'=>$chg,'applied'=>$apply&&$chg,'scope_status'=>$sc['status']??null,'verified_geo'=>$sc['verified_geo']??null];
  }
  if ($apply) clean_post_cache($tour_id);
  return ['tour_id'=>$tour_id,'apply'=>$apply,'rates_checked'=>count($rep),'rates'=>$rep];
 }


 public static function normalize_bool_flag($val): ?bool {
  if ($val === null) return null;
  $s = strtolower(trim((string)$val));
  if ($s === '') return null;
  if (in_array($s, ['1','true','yes','on'], true)) return true;
  if (in_array($s, ['0','false','no','off'], true)) return false;
  return null;
 }


 public static function component_price_cost_profile(int $post_id, string $pt): array {
  $cost_map = [
   'properties' => ['property_double_cost','property_single_cost','property_triple_cost','property_start_cost'],
   'units' => ['unit_double_cost'],
   'transportations' => ['trans_cost_amount','trans_cost_base'],
  ];
  $price_map = [
   'properties' => ['prop_start_price','property_price','start_price'],
   'units' => ['unit_start_price','unit_price'],
   'transportations' => ['trans_start_price','trans_price'],
  ];
  $cost_hits = [];
  foreach ((array)($cost_map[$pt] ?? []) as $ck) {
   $v = get_post_meta($post_id, $ck, true);
   if ($v !== '' && is_numeric($v) && (float)$v > 0) $cost_hits[] = $ck;
  }
  $price_hits = [];
  foreach ((array)($price_map[$pt] ?? []) as $pk) {
   $v = get_post_meta($post_id, $pk, true);
   if ($v !== '' && is_numeric($v) && (float)$v > 0) $price_hits[] = $pk;
  }
  if ($pt === 'transportations') {
   $rid = (int)get_post_meta($post_id, '_mad4b_transport_rate_id', true);
   if ($rid > 0) {
    $bv = get_post_meta($rid, 'base_amount', true);
    if ($bv !== '' && is_numeric($bv) && (float)$bv > 0) $cost_hits[] = '_mad4b_transport_rate_id.base_amount';
   }
  }
  $price_source_class = '';
  if ($pt === 'properties') {
   $ref = get_post_meta($post_id, '_mad4b_resort_public_offer_reference_v1', true);
   if (is_array($ref) && (($ref['role'] ?? '') === 'retail_web_offer_reference_only') && is_numeric($ref['amount_usd'] ?? null) && (float)$ref['amount_usd'] > 0) {
    $price_source_class = 'retail_web_offer_reference_only';
    if (!in_array('_mad4b_resort_public_offer_reference_v1.amount_usd', $price_hits, true)) {
     $price_hits[] = '_mad4b_resort_public_offer_reference_v1.amount_usd';
    }
   }
  }
  if ($price_source_class === '') {
   $ds = (string)get_post_meta($post_id, '_mad4b_direct_price_source_v1', true);
   if ($ds !== '') $price_source_class = $ds;
  }
  $hc = !empty($cost_hits);
  $hp = !empty($price_hits);
  $mode = ($hc && $hp) ? 'direct_cost_and_price' : ($hc ? 'direct_cost_only' : ($hp ? 'direct_price_only' : 'price_on_request'));
  return ['has_direct_cost'=>$hc,'has_direct_price'=>$hp,'has_any_amount'=>($hc||$hp),'pricing_presence_mode'=>$mode,'price_source_class'=>$price_source_class,'cost_fields_present'=>$cost_hits,'price_fields_present'=>$price_hits];
 }

 public static function sync_public_web_offer_direct_price(int $post_id, bool $apply = false): array {
  $ref = get_post_meta($post_id, '_mad4b_resort_public_offer_reference_v1', true);
  if (!is_array($ref) || (($ref['role'] ?? '') !== 'retail_web_offer_reference_only')) {
   return ['post_id'=>$post_id,'status'=>'skipped_no_retail_web_offer'];
  }
  $amt = $ref['amount_usd'] ?? null;
  if (!is_numeric($amt) || (float)$amt <= 0) {
   return ['post_id'=>$post_id,'status'=>'skipped_invalid_amount'];
  }
  $amt_f = (float)$amt;
  $existing_price = get_post_meta($post_id, 'prop_start_price', true);
  $existing_cost = get_post_meta($post_id, 'property_double_cost', true);
  $changed = false;
  if ($apply && ($existing_price === '' || $existing_price === false || $existing_price === null)) {
   update_post_meta($post_id, 'prop_start_price', $amt_f);
   update_post_meta($post_id, '_mad4b_direct_price_source_v1', 'retail_web_offer_reference_only');
   $changed = true;
  } elseif ($apply && (string)get_post_meta($post_id, '_mad4b_direct_price_source_v1', true) === '') {
   update_post_meta($post_id, '_mad4b_direct_price_source_v1', 'retail_web_offer_reference_only');
  }
  return [
   'post_id'=>$post_id,
   'amount_usd'=>$amt_f,
   'role'=>'retail_web_offer_reference_only',
   'target_field'=>'prop_start_price',
   'cost_untouched'=>($existing_cost === '' || $existing_cost === false || $existing_cost === null),
   'changed'=>$changed,
  ];
 }

 public static function evaluate_direct_price_occupancy_gate(int $post_id, string $target_basis = 'per_person'): array {
  $pf = self::component_price_cost_profile($post_id, 'properties');
  $ref = get_post_meta($post_id, '_mad4b_resort_public_offer_reference_v1', true);
  $policy = get_option('mad4b_optional_services_policy_v1', []);
  $gate_cfg = is_array($policy['activation_gate'] ?? null) ? $policy['activation_gate'] : [];
  $enforce = array_key_exists('block_auto_split_retail_room_price_to_per_person', $gate_cfg)
   ? (bool)$gate_cfg['block_auto_split_retail_room_price_to_per_person']
   : true;
  $src_class = (string)($pf['price_source_class'] ?? '');
  $unverified_sources = is_array($gate_cfg['unverified_direct_price_sources'] ?? null)
   ? array_map('strval', $gate_cfg['unverified_direct_price_sources'])
   : ['retail_web_offer_reference_only','ota_displayed_snapshot','ota_historical','ota_dated','operator_undated','direct_price_unverified','unknown'];
  $observed_cls = is_array($ref) ? (string)($ref['observed_rate_class'] ?? '') : '';
  $ref_role = is_array($ref) ? (string)($ref['role'] ?? '') : '';
  $is_unverified_src = in_array($src_class, $unverified_sources, true)
   || in_array($ref_role, $unverified_sources, true)
   || in_array($observed_cls, $unverified_sources, true)
   || (!empty($pf['has_direct_price']) && empty($pf['has_direct_cost']) && $src_class === '');
  $is_retail = $is_unverified_src;
  $taxes = is_array($ref) ? (string)($ref['taxes'] ?? '') : '';
  $occ = is_array($ref) ? (string)($ref['guest_occupancy'] ?? '') : '';
  $sup_ok = is_array($ref) ? (bool)($ref['supplier_agreement_approved'] ?? false) : false;
  $taxes_verified = (bool)get_post_meta($post_id, '_mad4b_direct_price_taxes_verified_v1', true);
  $occ_verified = (bool)get_post_meta($post_id, '_mad4b_direct_price_occupancy_verified_v1', true);

  $blockers = [];
  if ($is_retail && !$sup_ok) {
   $blockers[] = 'supplier_cost_agreement_pending';
   if ($taxes === '' || stripos($taxes, 'EXCLUDE') !== false) {
    if (!$taxes_verified) $blockers[] = 'taxes_and_fees_unverified';
   }
   if ($occ === '' || $occ === 'unknown_unless_ota_two_adult_sample') {
    if (!$occ_verified) $blockers[] = 'guest_occupancy_unconfirmed';
   }
  }
  $emit_notice = !empty($gate_cfg['emit_non_blocking_review_notice_on_auto_split']);
  $review_notices = [];
  $allow_split = true;
  $non_blocking_notice = false;
  if ($target_basis === 'per_person' && $is_retail && !$sup_ok && (!$taxes_verified || !$occ_verified)) {
   if ($enforce) {
    $allow_split = false;
    array_unshift($blockers, 'retail_room_price_no_auto_split_per_person');
   } else {
    $allow_split = true;
    $non_blocking_notice = true;
    if ($emit_notice || !array_key_exists('emit_non_blocking_review_notice_on_auto_split', $gate_cfg)) {
     $review_notices = array_values(array_unique(array_merge(['auto_split_allowed_review_recommended'], $blockers)));
     $blockers = [];
    }
   }
  }
  return [
   'post_id' => $post_id,
   'target_basis' => $target_basis,
   'price_source_class' => $src_class,
   'is_retail_web_offer' => $is_retail,
   'enforce_gate' => $enforce,
   'allow_auto_split_to_per_person' => $allow_split,
   'publish_allowed' => $allow_split,
   'non_blocking_review_notice' => $non_blocking_notice,
   'notice_severity' => $non_blocking_notice ? (string)($gate_cfg['auto_split_notice_severity'] ?? 'non_blocking_review') : 'none',
   'review_notices' => $review_notices,
   'allow_display_as_direct_reference' => !empty($pf['has_direct_price']),
   'taxes_verified' => $taxes_verified,
   'occupancy_verified' => $occ_verified,
   'supplier_agreement_approved' => $sup_ok,
   'blockers' => array_values(array_unique($blockers)),
  ];
 }

 public static function simulate_room_to_per_person_factor(int $property_type_term_id = 0, float $room_start_price = 0.0, bool $persist_term_meta = false): array {
  global $wpdb;
  $ids = array_map('intval', (array)$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='properties' AND post_status='publish'"));
  $by_type = [];
  $global_sd = [];
  $global_td = [];
  foreach ($ids as $id) {
   $s = get_post_meta($id, 'property_single_cost', true);
   $d = get_post_meta($id, 'property_double_cost', true);
   $t = get_post_meta($id, 'property_triple_cost', true);
   $sf = (is_numeric($s) && (float)$s > 0) ? (float)$s : 0.0;
   $df = (is_numeric($d) && (float)$d > 0) ? (float)$d : 0.0;
   $tf = (is_numeric($t) && (float)$t > 0) ? (float)$t : 0.0;
   if ($df <= 0 && $sf <= 0 && $tf <= 0) continue;
   $terms = wp_get_post_terms($id, 'property-types');
   if (is_wp_error($terms) || empty($terms)) continue;
   foreach ($terms as $tm) {
    $tid = (int)$tm->term_id;
    if (!isset($by_type[$tid])) {
     $by_type[$tid] = ['term_id'=>$tid,'slug'=>(string)$tm->slug,'name'=>(string)$tm->name,'sd'=>[],'td'=>[]];
    }
    if ($sf > 0 && $df > 0) { $r = round($sf / $df, 4); $by_type[$tid]['sd'][] = $r; $global_sd[] = $r; }
    if ($tf > 0 && $df > 0) { $r = round($tf / $df, 4); $by_type[$tid]['td'][] = $r; $global_td[] = $r; }
   }
  }
  $med = static function(array $a): ?float {
   if (!$a) return null;
   sort($a); $n = count($a); $m = intdiv($n, 2);
   return round(($n % 2 === 0) ? (($a[$m - 1] + $a[$m]) / 2) : $a[$m], 4);
  };
  $g_sd = $med($global_sd) ?? 1.7;
  $g_td = $med($global_td) ?? 1.0;
  $now = gmdate('c');
  $summary = [];
  foreach ($by_type as $tid => $row) {
   $sd = $med($row['sd']) ?? $g_sd;
   $td = $med($row['td']) ?? $g_td;
   $cnt = max(count($row['sd']), count($row['td']));
   if ($persist_term_meta && $tid > 0) {
    update_term_meta($tid, 'mad4b_room_to_pp_double_factor', 0.5);
    update_term_meta($tid, 'mad4b_occ_single_vs_double_ratio', $sd);
    update_term_meta($tid, 'mad4b_occ_triple_vs_double_ratio', $td);
    update_term_meta($tid, 'mad4b_occ_simulation_sample_count', $cnt);
    update_term_meta($tid, 'mad4b_occ_simulation_updated_at', $now);
   }
   $summary[$tid] = [
    'term_id' => $tid,
    'name' => $row['name'],
    'slug' => $row['slug'],
    'sample_count' => $cnt,
    'room_to_pp_double_factor' => 0.5,
    'single_vs_double_ratio' => $sd,
    'triple_vs_double_ratio' => $td,
   ];
  }
  $chosen = ($property_type_term_id > 0 && isset($summary[$property_type_term_id]))
   ? $summary[$property_type_term_id]
   : ['term_id'=>0,'name'=>'global_fallback','room_to_pp_double_factor'=>0.5,'single_vs_double_ratio'=>$g_sd,'triple_vs_double_ratio'=>$g_td,'sample_count'=>count($global_sd)];
  $sim = null;
  if ($room_start_price > 0) {
   $pp_double = round($room_start_price * (float)$chosen['room_to_pp_double_factor'], 2);
   $sim = [
    'simulation_only' => true,
    'input_room_start_price' => $room_start_price,
    'basis_used' => $chosen['name'],
    'estimated_per_person_double' => $pp_double,
    'estimated_per_person_single' => round($pp_double * (float)$chosen['single_vs_double_ratio'], 2),
    'estimated_per_person_triple' => round($pp_double * (float)$chosen['triple_vs_double_ratio'], 2),
   ];
  }
  return ['persisted'=>$persist_term_meta,'updated_at'=>$now,'global_defaults'=>['room_to_pp_double_factor'=>0.5,'single_vs_double_ratio'=>$g_sd,'triple_vs_double_ratio'=>$g_td],'by_property_type'=>array_values($summary),'simulation'=>$sim];
 }

 public static function simulate_per_person_to_room_factor(int $property_type_term_id = 0, float $pp_price = 0.0, string $input_occupancy = 'double', bool $persist_term_meta = false): array {
  $fwd = self::simulate_room_to_per_person_factor($property_type_term_id, 0.0, $persist_term_meta);
  $occ = in_array($input_occupancy, ['single','double','triple'], true) ? $input_occupancy : 'double';
  $now = gmdate('c');
  $by_type = [];
  $chosen = null;
  foreach ((array)($fwd['by_property_type'] ?? []) as $row) {
   $tid = (int)($row['term_id'] ?? 0);
   $sd = max(0.0001, (float)($row['single_vs_double_ratio'] ?? 1.7));
   $td = max(0.0001, (float)($row['triple_vs_double_ratio'] ?? 1.0));
   $inv_room = round(1.0 / max(0.0001, (float)($row['room_to_pp_double_factor'] ?? 0.5)), 4);
   $ds = round(1.0 / $sd, 4);
   $dt = round(1.0 / $td, 4);
   if ($persist_term_meta && $tid > 0) {
    update_term_meta($tid, 'mad4b_pp_double_to_room_factor', $inv_room);
    update_term_meta($tid, 'mad4b_occ_double_vs_single_ratio', $ds);
    update_term_meta($tid, 'mad4b_occ_double_vs_triple_ratio', $dt);
   }
   $item = [
    'term_id' => $tid,
    'name' => $row['name'] ?? '',
    'slug' => $row['slug'] ?? '',
    'sample_count' => (int)($row['sample_count'] ?? 0),
    'pp_double_to_room_factor' => $inv_room,
    'single_vs_double_ratio' => $sd,
    'triple_vs_double_ratio' => $td,
    'double_vs_single_ratio' => $ds,
    'double_vs_triple_ratio' => $dt,
   ];
   $by_type[] = $item;
   if ($property_type_term_id > 0 && $tid === $property_type_term_id) $chosen = $item;
  }
  $gd = (array)($fwd['global_defaults'] ?? []);
  if (!$chosen) {
   $gsd = max(0.0001, (float)($gd['single_vs_double_ratio'] ?? 1.7));
   $gtd = max(0.0001, (float)($gd['triple_vs_double_ratio'] ?? 1.0));
   $chosen = [
    'term_id' => 0,
    'name' => 'global_fallback',
    'pp_double_to_room_factor' => 2.0,
    'single_vs_double_ratio' => $gsd,
    'triple_vs_double_ratio' => $gtd,
    'double_vs_single_ratio' => round(1.0 / $gsd, 4),
    'double_vs_triple_ratio' => round(1.0 / $gtd, 4),
   ];
  }
  $sim = null;
  if ($pp_price > 0) {
   if ($occ === 'single') {
    $pp_double = $pp_price / $chosen['single_vs_double_ratio'];
   } elseif ($occ === 'triple') {
    $pp_double = $pp_price / $chosen['triple_vs_double_ratio'];
   } else {
    $pp_double = $pp_price;
   }
   $pp_double_r = round($pp_double, 2);
   $pp_single_r = round($pp_double * $chosen['single_vs_double_ratio'], 2);
   $pp_triple_r = round($pp_double * $chosen['triple_vs_double_ratio'], 2);
   $sim = [
    'simulation_only' => true,
    'direction' => 'per_person_to_room',
    'input_occupancy' => $occ,
    'input_pp_price' => $pp_price,
    'basis_used' => $chosen['name'],
    'estimated_room_double_2pax' => round($pp_double * $chosen['pp_double_to_room_factor'], 2),
    'estimated_room_single_1pax' => $pp_single_r,
    'estimated_room_triple_3pax' => round($pp_triple_r * 3.0, 2),
    'normalized_pp_double' => $pp_double_r,
    'normalized_pp_single' => $pp_single_r,
    'normalized_pp_triple' => $pp_triple_r,
   ];
  }
  return ['persisted'=>$persist_term_meta,'updated_at'=>$now,'by_property_type'=>$by_type,'simulation'=>$sim];
 }

 public static function discover_and_enrich_units(bool $apply = false, int $max_units = 250): array {
  global $wpdb;
  $t = $wpdb->prefix . 'jet_rel_default';
  $rel_map = [];
  foreach ((array)$wpdb->get_results("SELECT parent_object_id, child_object_id FROM {$t} WHERE rel_id=223", ARRAY_A) as $r) {
   $rel_map[(int)$r['child_object_id']] = (int)$r['parent_object_id'];
  }
  $rows = (array)$wpdb->get_results($wpdb->prepare(
   "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE post_type='units' AND post_status IN ('publish','draft') ORDER BY ID ASC LIMIT %d",
   max(1, min(1000, $max_units))
  ), ARRAY_A);

  $items = [];
  $enriched_thumb = 0;
  $enriched_gallery = 0;
  $enriched_kind = 0;
  $orphan_units = [];

  foreach ($rows as $row) {
   $uid = (int)$row['ID'];
   $title = (string)$row['post_title'];
   $pid = $rel_map[$uid] ?? 0;
   if ($pid <= 0) $orphan_units[] = $uid;

   $p_qual = $pid > 0 && in_array(get_post_meta($pid, 'prop_use_in_tour_rate_generation', true), ['1', 1, true], true);
   $priority = $p_qual ? 'P0_qualified_parent' : ($pid > 0 ? 'P1_linked_parent' : 'P2_orphan_no_parent');

   $th = (int)get_post_meta($uid, '_thumbnail_id', true);
   $gal = get_post_meta($uid, 'unit_gellery', true);
   $det = trim((string)get_post_meta($uid, 'unit_details', true));
   $uk = trim((string)get_post_meta($uid, 'unit_kind', true));
   $rt = trim((string)get_post_meta($uid, 'room_type', true));
   $mo = get_post_meta($uid, 'unit_max_occupancy', true);
   $has_amen = has_term('', 'amenities', $uid);

   $media_actions = [];
   if ($pid > 0 && ($th <= 0 || empty($gal))) {
    $p_thumb = (int)get_post_meta($pid, '_thumbnail_id', true);
    $p_gal_raw = get_post_meta($pid, 'property_gallery', true);
    $p_gal_ids = [];
    if (is_array($p_gal_raw)) {
     foreach ($p_gal_raw as $g) {
      if (is_numeric($g) && (int)$g > 0) $p_gal_ids[] = (int)$g;
      elseif (is_array($g) && !empty($g['id'])) $p_gal_ids[] = (int)$g['id'];
     }
    } elseif (is_string($p_gal_raw) && $p_gal_raw !== '') {
     foreach (explode(',', $p_gal_raw) as $part) {
      $part = trim($part);
      if (is_numeric($part) && (int)$part > 0) $p_gal_ids[] = (int)$part;
     }
    }
    $fallback_thumb = $p_thumb > 0 ? $p_thumb : ($p_gal_ids[0] ?? 0);
    if ($th <= 0 && $fallback_thumb > 0) {
     if ($apply) {
      update_post_meta($uid, '_thumbnail_id', $fallback_thumb);
      update_post_meta($uid, '_mad4b_unit_media_source_v1', 'parent_property_fallback');
     }
     $th = $fallback_thumb;
     $enriched_thumb++;
     $media_actions[] = 'thumb_from_parent';
    }
    if (empty($gal) && !empty($p_gal_ids)) {
     if ($apply) {
      update_post_meta($uid, 'unit_gellery', implode(',', array_slice($p_gal_ids, 0, 8)));
      update_post_meta($uid, '_mad4b_unit_media_source_v1', 'parent_property_fallback');
     }
     $gal = $p_gal_ids;
     $enriched_gallery++;
     $media_actions[] = 'gallery_from_parent';
    }
   }

   if ($uk === '') {
    $low = strtolower($title);
    $inferred = '';
    if (strpos($low, 'suite') !== false) $inferred = 'suite';
    elseif (strpos($low, 'villa') !== false) $inferred = 'villa';
    elseif (strpos($low, 'cabin') !== false) $inferred = 'cabin';
    elseif (strpos($low, 'family') !== false) $inferred = 'family_room';
    elseif (strpos($low, 'room') !== false) $inferred = 'room';
    if ($inferred !== '') {
     if ($apply) {
      update_post_meta($uid, 'unit_kind', $inferred);
      update_post_meta($uid, '_mad4b_unit_kind_source_v1', 'title_inference');
     }
     $uk = $inferred;
     $enriched_kind++;
     $media_actions[] = 'kind_inferred:' . $inferred;
    }
   }

   $missing = [];
   if ($pid <= 0) $missing[] = 'parent_rel_223';
   if ($th <= 0) $missing[] = 'thumbnail';
   if (empty($gal)) $missing[] = 'gallery';
   if ($det === '') $missing[] = 'details';
   if ($uk === '') $missing[] = 'unit_kind';
   if ($rt === '') $missing[] = 'room_type';
   if ($mo === '' || !is_numeric($mo) || (float)$mo <= 0) $missing[] = 'max_occupancy';
   if (!$has_amen) $missing[] = 'amenities';

   $score = (int)round(((8 - count($missing)) / 8) * 100);
   $items[] = [
    'unit_id' => $uid,
    'parent_id' => $pid,
    'status' => $row['post_status'],
    'priority' => $priority,
    'readiness_score' => $score,
    'missing' => $missing,
    'actions' => $media_actions,
   ];
  }

  usort($items, static fn($a, $b) => strcmp($a['priority'], $b['priority']) ?: ($a['readiness_score'] <=> $b['readiness_score']));
  $p0_missing_media = count(array_filter($items, static fn($i) => $i['priority'] === 'P0_qualified_parent' && (in_array('thumbnail', $i['missing'], true) || in_array('gallery', $i['missing'], true))));
  $out = [
   'updated_at' => gmdate('c'),
   'applied' => $apply,
   'total_units' => count($items),
   'orphan_units' => $orphan_units,
   'enriched_thumb_from_parent' => $enriched_thumb,
   'enriched_gallery_from_parent' => $enriched_gallery,
   'enriched_unit_kind_inferred' => $enriched_kind,
   'p0_still_missing_media_count' => $p0_missing_media,
   'top_p0_backlog' => array_slice(array_values(array_filter($items, static fn($i) => $i['priority'] === 'P0_qualified_parent' && !empty($i['missing']))), 0, 12),
  ];
  if ($apply) {
   update_option('mad4b_unit_enrichment_queue_v1', $out, false);
  }
  return $out;
 }

 public static function discover_and_enrich_content_queue(array $post_types = [], bool $apply = false, int $max_per_type = 800): array {
  global $wpdb;
  if (empty($post_types)) {
   $post_types = ['tours-and-activities','properties','units','transportations','tour-rates','property-rates','transport-rates'];
  }
  $cj_map = get_option('mad4b_wpml_content_job_map_v1', []);
  if (!is_array($cj_map)) $cj_map = [];
  $cj_post_ids = [];
  foreach ($cj_map as $k => $v) {
   if (is_numeric($k) && (int)$k > 0) $cj_post_ids[(int)$k] = true;
   if (is_array($v)) {
    foreach (['post_id','source_post_id','target_post_id','object_id'] as $fld) {
     if (!empty($v[$fld]) && is_numeric($v[$fld])) $cj_post_ids[(int)$v[$fld]] = true;
    }
   }
  }
  $abs = function_exists('wp_get_abilities') ? array_keys((array)wp_get_abilities()) : [];
  $has_ab = static fn(string $n): bool => in_array($n, $abs, true);

  $units_res = in_array('units', $post_types, true) ? self::discover_and_enrich_units($apply, min(1000, $max_per_type)) : null;

  $visual_pts = ['tours-and-activities','properties','units','transportations'];
  $dest_pts = ['tours-and-activities','properties','transportations'];
  $gal_meta_map = ['properties'=>'property_gallery','units'=>'unit_gellery','tours-and-activities'=>'tour_gallery','transportations'=>'trans_gallery'];

  $per_type = [];
  foreach ($post_types as $pt) {
   $rows = (array)$wpdb->get_results($wpdb->prepare(
    "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type=%s AND post_status IN ('publish','draft') ORDER BY ID ASC LIMIT %d",
    $pt, max(1, min(2000, $max_per_type))
   ), ARRAY_A);
   $pol = get_option('mad4b_optional_services_policy_v1', []);
   $gate = is_array($pol['activation_gate'] ?? null) ? $pol['activation_gate'] : [];
   $suppress_outside = !empty($gate['suppress_alerts_outside_active_destinations']);
   $pub_meta_map = ['tours-and-activities'=>'tour_public_status','properties'=>'prop_puplic','units'=>'unit_is_public','transportations'=>'trans_is_puplic'];
   $pub_k = $pub_meta_map[$pt] ?? '';

   $pub = 0; $drf = 0; $suppressed = 0; $actionable = 0;
   $miss_th = 0; $miss_gal = 0; $miss_dest = 0; $cj_bound = 0; $p0_gap = [];
   $is_vis = in_array($pt, $visual_pts, true);
   $is_dest = in_array($pt, $dest_pts, true);
   $gk = $gal_meta_map[$pt] ?? '';
   foreach ($rows as $r) {
    $id = (int)$r['ID'];
    $is_pub = ($r['post_status'] === 'publish');
    if ($is_pub) $pub++; else $drf++;
    $has_cj = isset($cj_post_ids[$id]) || (string)get_post_meta($id, '_mad4b_content_job_id', true) !== '';
    if ($has_cj) $cj_bound++;

    // Noise-suppression gate to fight false positives:
    // 1. Draft posts are excluded from live missing-media/gallery alerts.
    // 2. Explicitly hidden posts (is_public === false / 0) are excluded.
    // 3. Posts outside active public destinations (when enabled) are suppressed.
    $is_hidden = ($pub_k !== '') && (self::normalize_bool_flag(get_post_meta($id, $pub_k, true)) === false);
    $dest_ok = !$is_dest || has_term('', 'destinations', $id);
    if (!$is_pub || $is_hidden || ($suppress_outside && $is_dest && !$dest_ok)) {
     $suppressed++;
     continue;
    }
    $actionable++;
    $th_ok = !$is_vis || (int)get_post_meta($id, '_thumbnail_id', true) > 0;
    if (!$th_ok) $miss_th++;
    $gal_ok = ($gk === '') || !empty(get_post_meta($id, $gk, true));
    if (!$gal_ok) $miss_gal++;
    if (!$dest_ok) $miss_dest++;
    if ($pt === 'properties' && (!$th_ok || !$gal_ok) && in_array(get_post_meta($id, 'prop_use_in_tour_rate_generation', true), ['1', 1, true], true)) {
     $p0_gap[] = $id;
    }
   }
   $per_type[$pt] = [
    'publish' => $pub,
    'draft' => $drf,
    'total' => $pub + $drf,
    'actionable' => $actionable,
    'suppressed_noise' => $suppressed,
    'actionable_missing_thumbnail' => $is_vis ? $miss_th : null,
    'actionable_missing_gallery' => $gk !== '' ? $miss_gal : null,
    'actionable_missing_destinations' => $is_dest ? $miss_dest : null,
    'content_job_bound' => $cj_bound,
    'qualified_missing_media_ids' => $pt === 'properties' ? array_slice($p0_gap, 0, 20) : [],
   ];
  }

  $out = [
   'updated_at' => gmdate('c'),
   'applied' => $apply,
   'content_job_handshake' => [
    'wpml_contentjob_binding' => $has_ab('mad4b/wpml-contentjob-binding'),
    'localization_jobs' => $has_ab('mad4b/localization-jobs'),
    'wpml_review_dashboard' => $has_ab('mad4b/wpml-review-dashboard'),
    'wpml_taxonomy_parity_audit' => $has_ab('mad4b/wpml-taxonomy-parity-audit'),
    'content_job_map_entries' => count($cj_map),
    'content_job_map_linked_post_ids' => count($cj_post_ids),
    'structural_cwa_enabled' => (bool)get_option('mad4b_contentjob_structural_cwa_enabled', false),
   ],
   'units_enrichment' => $units_res ? [
    'enriched_thumb_from_parent' => $units_res['enriched_thumb_from_parent'] ?? 0,
    'enriched_gallery_from_parent' => $units_res['enriched_gallery_from_parent'] ?? 0,
    'enriched_unit_kind_inferred' => $units_res['enriched_unit_kind_inferred'] ?? 0,
    'orphan_units' => $units_res['orphan_units'] ?? [],
    'p0_still_missing_media_count' => $units_res['p0_still_missing_media_count'] ?? 0,
   ] : null,
   'per_post_type' => $per_type,
  ];
  if ($apply) {
   update_option('mad4b_content_enrichment_queue_v1', $out, false);
  }
  return $out;
 }

 public static function evaluate_sequential_content_pipeline_gate(int $post_id, string $pt): array {
  $pol = get_option('mad4b_optional_services_policy_v1', []);
  $gate = is_array($pol['activation_gate'] ?? null) ? $pol['activation_gate'] : [];
  $enforce_avail = !empty($gate['enforce_availability_status']);
  $unset_pub_ok = array_key_exists('is_public_unset_treat_as_allowed', $gate) ? (bool)$gate['is_public_unset_treat_as_allowed'] : true;
  $suppress_dest = !empty($gate['suppress_alerts_outside_active_destinations']);

  $avail_keys = [
   'units' => 'unit_available',
   'transportations' => 'trans_available',
   'properties' => 'prop_available',
   'tours-and-activities' => 'tour_available',
  ];
  $pub_keys = [
   'units' => 'unit_is_public',
   'transportations' => 'trans_is_puplic',
   'properties' => 'prop_puplic',
   'tours-and-activities' => 'tour_public_status',
  ];
  $dest_pts = ['tours-and-activities','properties','transportations'];
  $is_pub_post = (get_post_status($post_id) === 'publish');

  // Stage 1: is_available -> grants green light for ContentJob
  $ak = $avail_keys[$pt] ?? '';
  $avail_val = $ak !== '' ? self::normalize_bool_flag(get_post_meta($post_id, $ak, true)) : true;
  $stage1_ok = ($avail_val === true) || ($avail_val === null && !$enforce_avail);
  if (!$is_pub_post) $stage1_ok = false;

  // Stage 2: is_public -> grants public frontend visibility
  $pk = $pub_keys[$pt] ?? '';
  $pub_val = $pk !== '' ? self::normalize_bool_flag(get_post_meta($post_id, $pk, true)) : true;
  $stage2_ok = $stage1_ok && (($pub_val === true) || ($pub_val === null && $unset_pub_ok));

  // Stage 3: active destination (parent-level CPTs only)
  $needs_dest = in_array($pt, $dest_pts, true);
  $has_dest = !$needs_dest || has_term('', 'destinations', $post_id);
  $stage3_ok = $stage2_ok && (!$suppress_dest || $has_dest);

  // Stage 4: display media readiness (only actionable once stages 1-3 pass)
  $has_thumb = (int)get_post_meta($post_id, '_thumbnail_id', true) > 0;
  $gal_map = ['properties'=>'property_gallery','units'=>'unit_gellery','tours-and-activities'=>'tour_gallery','transportations'=>'trans_gallery'];
  $gk = $gal_map[$pt] ?? '';
  $has_gal = ($gk === '') || !empty(get_post_meta($post_id, $gk, true));
  $stage4_ok = $stage3_ok && $has_thumb && $has_gal;

  $blocked_stage = '';
  if (!$is_pub_post) $blocked_stage = 'post_status_not_publish';
  elseif (!$stage1_ok) $blocked_stage = 'is_available';
  elseif (!$stage2_ok) $blocked_stage = 'is_public';
  elseif (!$stage3_ok) $blocked_stage = 'active_destination';
  elseif (!$stage4_ok) $blocked_stage = 'display_media_ready';

  return [
   'post_id' => $post_id,
   'post_type' => $pt,
   'content_job_green_light' => $stage1_ok,
   'public_display_allowed' => $stage2_ok,
   'destination_eligible' => $stage3_ok,
   'display_media_ready' => $stage4_ok,
   'blocked_stage' => $blocked_stage,
   'stages' => [
    '1_is_available' => $stage1_ok,
    '2_is_public' => $stage2_ok,
    '3_active_destination' => $stage3_ok,
    '4_display_media_ready' => $stage4_ok,
   ],
  ];
 }

 public static function sequential_pipeline_summary(array $post_types = []): array {
  global $wpdb;
  if (empty($post_types)) {
   $post_types = ['tours-and-activities','properties','units','transportations'];
  }
  $out = [];
  foreach ($post_types as $pt) {
   $ids = array_map('intval', (array)$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status IN ('publish','draft')", $pt)));
   $c = ['total'=>count($ids),'stage1_cj_green'=>0,'stage2_public_ok'=>0,'stage3_dest_ok'=>0,'stage4_media_ok'=>0,'blocked'=>[]];
   foreach ($ids as $id) {
    $g = self::evaluate_sequential_content_pipeline_gate($id, $pt);
    if ($g['content_job_green_light']) $c['stage1_cj_green']++;
    if ($g['public_display_allowed']) $c['stage2_public_ok']++;
    if ($g['destination_eligible']) $c['stage3_dest_ok']++;
    if ($g['display_media_ready']) $c['stage4_media_ok']++;
    if ($g['blocked_stage'] !== '') {
     $bs = $g['blocked_stage'];
     $c['blocked'][$bs] = ($c['blocked'][$bs] ?? 0) + 1;
    }
   }
   $out[$pt] = $c;
  }
  return $out;
 }

 public static function enqueue_web_search_verification_task(string $entity_type, int $post_id, string $reason, array $candidates = [], string $suggested_query = '', string $priority = 'P1'): array {
  $queue = get_option('mad4b_web_search_trigger_queue_v1', []);
  if (!is_array($queue)) $queue = [];
  $key = sanitize_key($entity_type) . ':' . $post_id . ':' . sanitize_key($reason);
  $title = get_the_title($post_id);
  $task = [
   'task_key' => $key,
   'entity_type' => $entity_type,
   'post_id' => $post_id,
   'title' => $title,
   'reason' => $reason,
   'priority' => $priority,
   'status' => 'pending_web_search',
   'suggested_query' => $suggested_query !== '' ? $suggested_query : trim($title . ' official Egypt hotel room'),
   'candidates' => array_values($candidates),
   'updated_at' => gmdate('c'),
  ];
  if (!isset($queue[$key])) {
   $task['created_at'] = $task['updated_at'];
   $queue[$key] = $task;
  } else {
   $task['created_at'] = $queue[$key]['created_at'] ?? $task['updated_at'];
   $queue[$key] = $task;
  }
  update_option('mad4b_web_search_trigger_queue_v1', $queue, false);
  return $task;
 }

 public static function get_web_search_trigger_queue_summary(): array {
  $q = get_option('mad4b_web_search_trigger_queue_v1', []);
  if (!is_array($q)) $q = [];
  $by_priority = [];
  $by_reason = [];
  $by_entity = [];
  foreach ($q as $t) {
   if (!is_array($t)) continue;
   $pr = (string)($t['priority'] ?? 'P2');
   $rs = (string)($t['reason'] ?? 'unknown');
   $et = (string)($t['entity_type'] ?? 'unknown');
   $by_priority[$pr] = ($by_priority[$pr] ?? 0) + 1;
   $by_reason[$rs] = ($by_reason[$rs] ?? 0) + 1;
   $by_entity[$et] = ($by_entity[$et] ?? 0) + 1;
  }
  ksort($by_priority);
  return [
   'total' => count($q),
   'by_priority' => $by_priority,
   'by_reason' => $by_reason,
   'by_entity_type' => $by_entity,
   'p0_tasks' => array_values(array_filter($q, static fn($t) => is_array($t) && ($t['priority'] ?? '') === 'P0')),
  ];
 }

 public static function scan_and_trigger_web_search_tasks(bool $apply = true, array $scopes = []): array {
  global $wpdb;
  if (empty($scopes)) {
   $scopes = ['orphan_units','qualified_property_media','retail_price_verification','brand_alias_review','unpriced_qualified_properties','actionable_media_batch'];
  }
  $has = static fn(string $s): bool => in_array($s, $scopes, true);
  $t = $wpdb->prefix . 'jet_rel_default';
  $triggered = [];

  if ($has('orphan_units')) {
   $linked = array_fill_keys(array_map('intval', (array)$wpdb->get_col("SELECT DISTINCT child_object_id FROM {$t} WHERE rel_id=223")), true);
   $units = (array)$wpdb->get_results("SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type='units' AND post_status IN ('publish','draft')", ARRAY_A);
   foreach ($units as $u) {
    $uid = (int)$u['ID'];
    if (isset($linked[$uid])) continue;
    $qstr = trim((string)$u['post_title']);
    $cands = (stripos($qstr, 'sheraton') !== false || strpos($qstr, 'شيراتون') !== false)
     ? array_map('intval', (array)$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='properties' AND post_status='publish' AND (post_title LIKE '%Sheraton%' OR post_title LIKE '%شيراتون%')"))
     : [];
    $triggered[] = $apply
     ? self::enqueue_web_search_verification_task('units', $uid, 'ambiguous_parent_property_relation', $cands, $qstr . ' Egypt hotel official site', 'P0')
     : ['entity_type'=>'units','post_id'=>$uid,'reason'=>'ambiguous_parent_property_relation','priority'=>'P0','candidates'=>$cands];
   }
  }

  $q_props = array_map('intval', (array)$wpdb->get_col("SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='prop_use_in_tour_rate_generation' AND pm.meta_value='1' WHERE p.post_type='properties' AND p.post_status='publish'"));
  if ($has('qualified_property_media')) {
   foreach ($q_props as $pid) {
    $th = (int)get_post_meta($pid, '_thumbnail_id', true);
    $src_tag = (string)get_post_meta($pid, '_mad4b_thumbnail_source_v1', true);
    if ($th <= 0) {
     $q = trim(get_the_title($pid) . ' Egypt official hotel photos');
     $triggered[] = $apply
      ? self::enqueue_web_search_verification_task('properties', $pid, 'missing_official_property_media', [], $q, 'P1')
      : ['entity_type'=>'properties','post_id'=>$pid,'reason'=>'missing_official_property_media','priority'=>'P1'];
    } elseif ($src_tag === 'property_gallery_first') {
     $q = trim(get_the_title($pid) . ' Egypt official hotel exterior room photo');
     $triggered[] = $apply
      ? self::enqueue_web_search_verification_task('properties', $pid, 'replace_shared_placeholder_thumbnail', [], $q, 'P1')
      : ['entity_type'=>'properties','post_id'=>$pid,'reason'=>'replace_shared_placeholder_thumbnail','priority'=>'P1'];
    }
   }
  }

  if ($has('retail_price_verification')) {
   $ref_ids = array_map('intval', (array)$wpdb->get_col("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_mad4b_resort_public_offer_reference_v1'"));
   foreach ($ref_ids as $pid) {
    $g = self::evaluate_direct_price_occupancy_gate($pid, 'per_person');
    if (empty($g['allow_auto_split_to_per_person'])) {
     $q = trim(get_the_title($pid) . ' official room rate 2 adults taxes included Egypt');
     $triggered[] = $apply
      ? self::enqueue_web_search_verification_task('properties', $pid, 'verify_taxes_and_occupancy_from_source', [], $q, 'P1')
      : ['entity_type'=>'properties','post_id'=>$pid,'reason'=>'verify_taxes_and_occupancy_from_source','priority'=>'P1'];
    }
   }
  }

  if ($has('brand_alias_review')) {
   $b_ids = array_map('intval', (array)$wpdb->get_col("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_mad4b_property_brand_identity_review_v1'"));
   foreach ($b_ids as $pid) {
    $bv = get_post_meta($pid, '_mad4b_property_brand_identity_review_v1', true);
    $ok = is_array($bv) && !empty($bv['supplier_contract_readiness']['signed_contract_verified']);
    if (!$ok) {
     $q = trim(get_the_title($pid) . ' rebrand official website contact Egypt');
     $triggered[] = $apply
      ? self::enqueue_web_search_verification_task('properties', $pid, 'confirm_rebrand_and_official_source', [], $q, 'P2')
      : ['entity_type'=>'properties','post_id'=>$pid,'reason'=>'confirm_rebrand_and_official_source','priority'=>'P2'];
    }
   }
  }

  if ($has('unpriced_qualified_properties')) {
   foreach ($q_props as $pid) {
    $pf = self::component_price_cost_profile($pid, 'properties');
    if (($pf['pricing_presence_mode'] ?? '') === 'price_on_request') {
     $q = trim(get_the_title($pid) . ' Egypt hotel official nightly rate');
     $triggered[] = $apply
      ? self::enqueue_web_search_verification_task('properties', $pid, 'source_official_public_reference_price', [], $q, 'P2')
      : ['entity_type'=>'properties','post_id'=>$pid,'reason'=>'source_official_public_reference_price','priority'=>'P2'];
    }
   }
  }

  if ($has('actionable_media_batch')) {
   $tr_ids = array_map('intval', (array)$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='transportations' AND post_status='publish' ORDER BY ID DESC LIMIT 40"));
   $tr_cnt = 0;
   foreach ($tr_ids as $id) {
    if ($tr_cnt >= 10) break;
    $sg = self::evaluate_sequential_content_pipeline_gate($id, 'transportations');
    if ($sg['destination_eligible'] && !$sg['display_media_ready'] && (int)get_post_meta($id, '_thumbnail_id', true) <= 0) {
     $q = trim(get_the_title($id) . ' Egypt private transfer vehicle photo');
     $triggered[] = $apply
      ? self::enqueue_web_search_verification_task('transportations', $id, 'missing_official_transport_media', [], $q, 'P2')
      : ['entity_type'=>'transportations','post_id'=>$id,'reason'=>'missing_official_transport_media','priority'=>'P2'];
     $tr_cnt++;
    }
   }
   $to_ids = array_map('intval', (array)$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='tours-and-activities' AND post_status='publish' ORDER BY ID DESC LIMIT 40"));
   $to_cnt = 0;
   foreach ($to_ids as $id) {
    if ($to_cnt >= 10) break;
    $sg = self::evaluate_sequential_content_pipeline_gate($id, 'tours-and-activities');
    if ($sg['destination_eligible'] && !$sg['display_media_ready'] && empty(get_post_meta($id, 'tour_gallery', true))) {
     $q = trim(get_the_title($id) . ' Egypt tour gallery photos');
     $triggered[] = $apply
      ? self::enqueue_web_search_verification_task('tours-and-activities', $id, 'missing_official_tour_gallery', [], $q, 'P2')
      : ['entity_type'=>'tours-and-activities','post_id'=>$id,'reason'=>'missing_official_tour_gallery','priority'=>'P2'];
     $to_cnt++;
    }
   }
  }

  return [
   'updated_at' => gmdate('c'),
   'applied' => $apply,
   'scopes' => $scopes,
   'triggered_count' => count($triggered),
   'queue_summary' => self::get_web_search_trigger_queue_summary(),
  ];
 }

 public static function media_placement_profiles(): array {
  return [
   'hero_header'    => ['min_width'=>1200,'min_height'=>600,'target_aspect_ratio'=>1.6,'ratio_tolerance'=>0.45,'orientation'=>'landscape'],
   'card_thumbnail' => ['min_width'=>600, 'min_height'=>400,'target_aspect_ratio'=>1.5,'ratio_tolerance'=>0.55,'orientation'=>'landscape'],
   'gallery_item'   => ['min_width'=>800, 'min_height'=>500,'target_aspect_ratio'=>1.5,'ratio_tolerance'=>0.60,'orientation'=>'any'],
   'unit_card'      => ['min_width'=>600, 'min_height'=>400,'target_aspect_ratio'=>1.5,'ratio_tolerance'=>0.55,'orientation'=>'landscape'],
  ];
 }

 public static function evaluate_media_integrity_gate(int $attachment_id, int $post_id = 0, string $placement = 'card_thumbnail'): array {
  global $wpdb;
  $profiles = self::media_placement_profiles();
  $prof = $profiles[$placement] ?? $profiles['card_thumbnail'];
  $meta = wp_get_attachment_metadata($attachment_id);
  $w = is_array($meta) ? (int)($meta['width'] ?? 0) : 0;
  $h = is_array($meta) ? (int)($meta['height'] ?? 0) : 0;
  $mime = (string)get_post_mime_type($attachment_id);
  $actual_ratio = ($w > 0 && $h > 0) ? round($w / $h, 3) : null;

  // Reuse MAD4B_Tour_Layout_Control_V1 frame_aspect_ratio when set on the post
  $frame_override = $post_id > 0 ? get_post_meta($post_id, 'frame_aspect_ratio', true) : '';
  $target_ratio = (is_numeric($frame_override) && (float)$frame_override >= 0.25 && (float)$frame_override <= 5.0)
   ? (float)$frame_override
   : (float)$prof['target_aspect_ratio'];

  $icl_tbl = $wpdb->prefix . 'icl_translations';
  $has_icl = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $icl_tbl)) === $icl_tbl);
  if ($has_icl) {
   $shared_count = (int)$wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(DISTINCT COALESCE(NULLIF(it.trid,0), p.ID)) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='_thumbnail_id' AND pm.meta_value=%d LEFT JOIN {$icl_tbl} it ON it.element_id=p.ID AND it.element_type=CONCAT('post_', p.post_type) WHERE p.post_type IN ('tours-and-activities','properties','units','transportations') AND p.post_status IN ('publish','draft')",
    $attachment_id
   ));
  } else {
   $shared_count = (int)$wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='_thumbnail_id' AND pm.meta_value=%d WHERE p.post_type IN ('tours-and-activities','properties','units','transportations') AND p.post_status IN ('publish','draft')",
    $attachment_id
   ));
  }

  $blockers = [];
  $score = 100;
  if ($shared_count > 1) { $blockers[] = 'duplicate_attachment_across_posts'; $score -= 35; }
  if ($w <= 0 || $h <= 0) { $blockers[] = 'missing_attachment_dimensions'; $score -= 40; }
  else {
   if ($w < $prof['min_width'] || $h < $prof['min_height']) { $blockers[] = 'low_resolution_for_placement'; $score -= 25; }
   if ($prof['orientation'] === 'landscape' && $w < $h) { $blockers[] = 'wrong_orientation_for_placement'; $score -= 20; }
   if ($actual_ratio !== null && abs($actual_ratio - $target_ratio) > (float)$prof['ratio_tolerance']) {
    $blockers[] = 'aspect_ratio_crop_risk'; $score -= 15;
   }
  }
  $score = max(0, $score);
  return [
   'attachment_id' => $attachment_id,
   'post_id' => $post_id,
   'placement' => $placement,
   'mime_type' => $mime,
   'dimensions' => ['width'=>$w,'height'=>$h],
   'actual_ratio' => $actual_ratio,
   'target_ratio' => $target_ratio,
   'shared_post_count' => $shared_count,
   'quality_score' => $score,
   'passed' => empty($blockers),
   'blockers' => $blockers,
  ];
 }

 public static function audit_media_integrity(array $post_types = []): array {
  global $wpdb;
  if (empty($post_types)) {
   $post_types = ['tours-and-activities','properties','units','transportations'];
  }
  $ph = implode(',', array_fill(0, count($post_types), '%s'));
  $rows = (array)$wpdb->get_results($wpdb->prepare(
   "SELECT p.ID, p.post_type, CAST(pm.meta_value AS UNSIGNED) AS aid FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='_thumbnail_id' WHERE p.post_type IN ($ph) AND p.post_status IN ('publish','draft') AND CAST(pm.meta_value AS UNSIGNED) > 0",
   ...$post_types
  ), ARRAY_A);

  $by_aid = [];
  $low_res = 0; $crop_risk = 0; $missing_dim = 0; $passed = 0;
  $eval_cache = [];
  foreach ($rows as $r) {
   $aid = (int)$r['aid'];
   $pid = (int)$r['ID'];
   $pt = (string)$r['post_type'];
   $by_aid[$aid][] = $pid;
   $pl = ($pt === 'tours-and-activities') ? 'hero_header' : (($pt === 'units') ? 'unit_card' : 'card_thumbnail');
   $ck = $aid . ':' . $pl;
   if (!isset($eval_cache[$ck])) {
    $eval_cache[$ck] = self::evaluate_media_integrity_gate($aid, $pid, $pl);
   }
   $ev = $eval_cache[$ck];
   if ($ev['passed']) $passed++;
   if (in_array('low_resolution_for_placement', $ev['blockers'], true)) $low_res++;
   if (in_array('aspect_ratio_crop_risk', $ev['blockers'], true)) $crop_risk++;
   if (in_array('missing_attachment_dimensions', $ev['blockers'], true)) $missing_dim++;
  }

  $icl_tbl = $wpdb->prefix . 'icl_translations';
  $has_icl = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $icl_tbl)) === $icl_tbl);
  $trid_map = [];
  if ($has_icl) {
   foreach ((array)$wpdb->get_results("SELECT element_id, trid FROM {$icl_tbl} WHERE element_type IN ('post_tours-and-activities','post_properties','post_units','post_transportations')", ARRAY_A) as $tr) {
    if (!empty($tr['trid'])) $trid_map[(int)$tr['element_id']] = 'trid:' . (int)$tr['trid'];
   }
  }
  $dups = [];
  $wpml_trid_excluded = 0;
  foreach ($by_aid as $aid => $pids) {
   $uniq = array_values(array_unique($pids));
   if (count($uniq) <= 1) continue;
   $logical = [];
   foreach ($uniq as $uid) {
    $logical[$trid_map[$uid] ?? ('post:' . $uid)] = true;
   }
   if (count($logical) <= 1) { $wpml_trid_excluded++; continue; }
   $dups[] = ['attachment_id'=>$aid,'title'=>get_the_title($aid),'shared_logical_entities'=>count($logical),'shared_raw_posts'=>count($uniq),'sample_post_ids'=>array_slice($uniq, 0, 8)];
  }
  usort($dups, static fn($a, $b) => $b['shared_logical_entities'] <=> $a['shared_logical_entities']);

  $out = [
   'updated_at' => gmdate('c'),
   'scanned_thumbnails' => count($rows),
   'unique_attachments' => count($by_aid),
   'duplicate_attachment_groups' => count($dups),
   'wpml_same_trid_excluded_groups' => $wpml_trid_excluded,
   'top_duplicates' => array_slice($dups, 0, 10),
   'passed_all_gates' => $passed,
   'low_resolution_count' => $low_res,
   'aspect_ratio_crop_risk_count' => $crop_risk,
   'missing_dimensions_count' => $missing_dim,
  ];
  update_option('mad4b_media_integrity_audit_v1', $out, false);
  return $out;
 }

 public static function component_has_direct_price(int $post_id, string $pt): bool {
  $pf = self::component_price_cost_profile($post_id, $pt);
  return !empty($pf['has_any_amount']);
 }


 public static function resolve_native_slot_inventory(int $post_id, string $pt): array {
  $slots = null; $source = ''; $policy = '';
  if ($pt === 'units') {
   $raw = get_post_meta($post_id, 'unit_inventory_quantity', true);
   if ($raw !== '' && is_numeric($raw)) { $slots = max(0, (int)$raw); $source = 'unit_inventory_quantity'; }
  } elseif ($pt === 'tour-rates') {
   $tot = get_post_meta($post_id, 'has_allotment_inevntory', true);
   $sold = get_post_meta($post_id, 'sold_allotment', true);
   if ($tot !== '' && is_numeric($tot)) { $slots = max(0, (int)$tot - (is_numeric($sold) ? (int)$sold : 0)); $source = 'has_allotment_inevntory-sold_allotment'; }
  } elseif ($pt === 'transport-rates') {
   $raw = get_post_meta($post_id, 'allotment_inevntory', true);
   if ($raw !== '' && is_numeric($raw)) { $slots = max(0, (int)$raw); $source = 'allotment_inevntory'; }
  } elseif ($pt === 'property-rates') {
   $policy = (string)get_post_meta($post_id, 'prop_inventory_policy', true);
  }
  if ($slots === null) {
   foreach (['_mad4b_slot_inventory_available','slot_inventory_available'] as $sk) {
    $sr = get_post_meta($post_id, $sk, true);
    if ($sr !== '' && is_numeric($sr)) { $slots = max(0, (int)$sr); $source = $sk; break; }
   }
  }
  if ($policy === '') $policy = ($slots !== null) ? 'allotment' : 'on_request';
  return ['available_slots'=>$slots,'source_field'=>$source,'inventory_policy'=>$policy];
 }

 public static function evaluate_component_activation(int $post_id, array $opts = []): array {
  $pt = (string)get_post_type($post_id);
  $pol = self::get_optional_services_policy();
  $ag = array_replace((array)(self::default_optional_services_policy()['activation_gate'] ?? []), (array)($pol['activation_gate'] ?? []), $opts);
  $reasons = [];
  $is_pub = null; $pub_key = '';
  if ($pt === 'properties') { $pub_key = 'prop_puplic'; $is_pub = self::normalize_bool_flag(get_post_meta($post_id, 'prop_puplic', true)); }
  elseif ($pt === 'transportations') { $pub_key = 'trans_is_puplic'; $is_pub = self::normalize_bool_flag(get_post_meta($post_id, 'trans_is_puplic', true)); }
  elseif ($pt === 'units') { $pub_key = 'unit_is_public'; $is_pub = self::normalize_bool_flag(get_post_meta($post_id, 'unit_is_public', true)); }
  if (!empty($ag['enforce_is_public'])) {
   if ($is_pub === false) $reasons[] = 'is_public_false';
   elseif ($is_pub === null && empty($ag['is_public_unset_treat_as_allowed'])) $reasons[] = 'is_public_unset';
  }
  $avail = null; $stop_sale = self::normalize_bool_flag(get_post_meta($post_id, 'stop_sale', true));
  $qa_block = self::normalize_bool_flag(get_post_meta($post_id, '_qa_disallow_public_checkout', true));
  if ($pt === 'units') $avail = self::normalize_bool_flag(get_post_meta($post_id, 'unit_available', true));
  elseif ($pt === 'transportations') $avail = self::normalize_bool_flag(get_post_meta($post_id, 'trans_available_status', true));
  elseif (in_array($pt, ['tour-rates','property-rates','transport-rates'], true)) $avail = self::normalize_bool_flag(get_post_meta($post_id, 'avilabile_status', true));
  if (!empty($ag['enforce_availability_status'])) {
   if ($avail === false) $reasons[] = 'availability_false';
   if ($stop_sale === true) $reasons[] = 'stop_sale_active';
   if ($qa_block === true) $reasons[] = 'qa_disallow_public_checkout';
  }
  if ($pt === 'properties' && !empty($ag['require_package_levels_for_properties'])) {
   $lv = wp_get_post_terms($post_id, 'package_levels', ['fields'=>'ids']);
   if (is_wp_error($lv) || empty($lv)) $reasons[] = 'missing_package_levels';
  }
  $inv = self::resolve_native_slot_inventory($post_id, $pt);
  $slot_val = $inv['available_slots'];
  $ibm = (string)($ag['inventory_booking_mode'] ?? 'simple_on_request');
  if (!in_array($ibm, ['simple_on_request','advanced_live_inventory'], true)) $ibm = 'simple_on_request';
  $adv_inv = ($ibm === 'advanced_live_inventory' || !empty($ag['enforce_slot_inventory']));
  if ($adv_inv && ($slot_val === null || $slot_val < 1)) {
   $reasons[] = 'slot_inventory_unavailable';
  }
  $allow_pia = $adv_inv ? ($slot_val !== null && $slot_val >= 1) : (!array_key_exists('allow_pay_in_advance_without_inventory',$ag) || !empty($ag['allow_pay_in_advance_without_inventory']));
  $allow_confirm = $adv_inv ? ($slot_val !== null && $slot_val >= 1) : !empty($ag['allow_auto_confirm_without_inventory']);
  $dest_ids = wp_get_post_terms($post_id, 'destinations', ['fields'=>'ids']);
  if (is_wp_error($dest_ids)) $dest_ids = [];
  $active_dest = false; $tour_linked_dest = false;
  if (!empty($dest_ids)) {
   foreach ($dest_ids as $did) {
    if (self::is_destination_active_public((int)$did)) $active_dest = true;
   }
  }
  if (!in_array($pt, ['units','tour-rates','property-rates','transport-rates'], true) && !empty($ag['require_active_public_destination']) && !$active_dest) {
   $reasons[] = 'missing_active_public_destination';
  }
  if (!in_array($pt, ['units','tour-rates','property-rates','transport-rates'], true) && !empty($ag['require_tour_linked_destination'])) {
   if (!empty($dest_ids)) {
    global $wpdb;
    $in_d = implode(',', array_map('intval', $dest_ids));
    $cnt_t = (int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id AND tt.taxonomy='destinations' WHERE p.post_type='tours-and-activities' AND p.post_status='publish' AND tt.term_id IN ($in_d)");
    $tour_linked_dest = ($cnt_t > 0);
   }
   if (!$tour_linked_dest) $reasons[] = 'missing_tour_linked_destination';
  }
  $pf = in_array($pt, ['properties','units','transportations'], true) ? self::component_price_cost_profile($post_id, $pt) : null;
  $has_cost = $pf ? !empty($pf['has_direct_cost']) : null;
  $has_price = $pf ? !empty($pf['has_direct_price']) : null;
  $has_any = $pf ? !empty($pf['has_any_amount']) : null;
  $display_price_mode = $pf ? (string)$pf['pricing_presence_mode'] : 'unknown';
  $eff_pub = $is_pub; $blockers = [];
  $def_false = !empty($ag['default_false_when_unpriced']);
  if ($has_any === false && $is_pub === null && $def_false) {
   $eff_pub = false;
   $reasons[] = 'default_false_no_price';
  }
  if ($has_any === true && $is_pub === false) $blockers[] = 'priced_but_is_public_false';
  if ($has_any === true && $is_pub === null) $blockers[] = 'priced_but_is_public_unset';
  return ['post_id'=>$post_id,'post_type'=>$pt,'eligible'=>empty($reasons),'reasons'=>$reasons,'blockers'=>$blockers,'has_direct_cost'=>$has_cost,'has_direct_price'=>$has_price,'pricing_presence_mode'=>$display_price_mode,'display_price_mode'=>$display_price_mode,'is_public_field'=>$pub_key,'is_public'=>$is_pub,'effective_is_public'=>$eff_pub,'available'=>$avail,'stop_sale'=>$stop_sale,'qa_disallow_public_checkout'=>$qa_block,'slot_inventory'=>$slot_val,'slot_inventory_source'=>$inv['source_field'],'inventory_policy'=>$inv['inventory_policy'],'inventory_booking_mode'=>$ibm,'allow_pay_in_advance'=>$allow_pia,'allow_booking_confirmation'=>$allow_confirm,'destination_count'=>count($dest_ids),'has_active_public_destination'=>$active_dest];
 }


 public static function is_destination_active_public(int $term_id): bool {
  if ($term_id < 1) return false;
  $dp = self::normalize_bool_flag(get_term_meta($term_id, 'destination_public_status', true));
  $ip = self::normalize_bool_flag(get_term_meta($term_id, 'is_public', true));
  if ($ip === false || $dp === false) return false;
  return ($dp === true || $ip === true);
 }


 public static function compute_price_gate_summary(): array {
  global $wpdb;
  $spec = ['properties'=>'prop_puplic','units'=>'unit_is_public','transportations'=>'trans_is_puplic'];
  $out = [];
  foreach ($spec as $pt => $pk) {
   $ids = array_map('intval', (array)$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'", $pt)));
   $c = ['priced_pub_true'=>0,'priced_pub_false'=>0,'priced_pub_unset'=>0,'unpriced_default_false'=>0,'unpriced_pub_true'=>0,'direct_cost_only'=>0,'direct_price_only'=>0,'direct_cost_and_price'=>0];
   foreach ($ids as $id) {
    $pf = self::component_price_cost_profile($id, $pt);
    $hp = !empty($pf['has_any_amount']);
    if ($pf['pricing_presence_mode'] === 'direct_cost_only') $c['direct_cost_only']++;
    elseif ($pf['pricing_presence_mode'] === 'direct_price_only') $c['direct_price_only']++;
    elseif ($pf['pricing_presence_mode'] === 'direct_cost_and_price') $c['direct_cost_and_price']++;
    $pub = self::normalize_bool_flag(get_post_meta($id, $pk, true));
    if ($hp) {
     if ($pub === true) $c['priced_pub_true']++;
     elseif ($pub === false) $c['priced_pub_false']++;
     else $c['priced_pub_unset']++;
    } else {
     if ($pub === true) $c['unpriced_pub_true']++;
     else $c['unpriced_default_false']++;
    }
   }
   $out[$pt] = $c;
  }
  return $out;
 }


 public static function native_plugin_handshakes(): array {
  $abs = function_exists('wp_get_abilities') ? array_keys((array)wp_get_abilities()) : [];
  $has_ab = static fn(string $n): bool => in_array($n, $abs, true);
  $ns = function_exists('rest_get_server') ? (array)rest_get_server()->get_namespaces() : [];
  $has_ns = static fn(string $n): bool => in_array($n, $ns, true);
  return [
   'abilities_total' => count($abs),
   'wpml' => [
    'rest_wpml_v1' => $has_ns('wpml/v1'),
    'wpml_status' => $has_ab('wpml/status'),
    'taxonomy_parity_audit' => $has_ab('mad4b/wpml-taxonomy-parity-audit'),
    'review_dashboard' => $has_ab('mad4b/wpml-review-dashboard'),
    'contentjob_binding' => $has_ab('mad4b/wpml-contentjob-binding'),
   ],
   'localization_jobs' => [
    'jobs' => $has_ab('mad4b/localization-jobs'),
    'claim' => $has_ab('mad4b/localization-claim'),
    'ack' => $has_ab('mad4b/localization-ack'),
   ],
   'templates' => [
    'elementor_mcp' => $has_ns('elementor-mcp-composer/v1.0.19'),
    'elementor_integrity_audit' => $has_ab('mad4b/elementor-template-integrity-audit'),
    'elementor_integrity_reconcile' => $has_ab('mad4b/elementor-template-integrity-reconcile'),
    'jet_engine_v2' => $has_ns('jet-engine/v2'),
   ],
   'commerce_notifications' => [
    'wc_v3' => $has_ns('wc/v3'),
    'wp_abilities_v1' => $has_ns('wp-abilities/v1'),
    'notifications_v1' => $has_ns('mad4b-notifications/v1'),
    'runtime_gates_handshake' => $has_ab('mad4b/runtime-gates-handshake'),
    'external_handshake_status' => $has_ab('mad4b/external-handshake-attestation-status'),
   ],
  ];
 }

 public static function wpml_parity_audit(): array {
  global $wpdb;
  $copy_keys = ['prop_puplic','trans_is_puplic','unit_is_public','prop_use_in_tour_rate_generation','trans_use_in_tour_rate_generation','trans_available_status','unit_available','avilabile_status','stop_sale','_qa_disallow_public_checkout','_mad4b_slot_inventory_available','trans_cost_currency','trans_cost_basis','trans_cost_sync_status','trans_profit_override_mode','trans_service_kind','_mad4b_transport_rate_id','property_double_cost','property_single_cost','property_triple_cost','property_start_cost','unit_start_price','base_amount','currency','trans_cost_base','trans_start_price','trans_price','prop_start_price','property_price','unit_double_cost','unit_price','cost','is_public','_mad4b_canonical_key','_mad4b_direct_cost_source_v1','_mad4b_direct_price_source_v1','related_properties_id','package_levels','prices_list','tours_package_1_prices','package_1_prices','package_2_prices','package_3_prices'];
  $s = get_option('icl_sitepress_settings', []);
  $cft = (array)($s['translation-management']['custom_fields_translation'] ?? []);
  $drift = [];
  foreach ($copy_keys as $k) {
   $v = $cft[$k] ?? null;
   if ($v !== 1 && $v !== '1') $drift[$k] = $v ?? 'unset';
  }
  $t_icl = $wpdb->prefix . 'icl_translations';
  $cpts = ['properties','units','transportations','tours-and-activities','tour-rates','property-rates','transport-rates','jet-engine','elementor_library'];
  $parity = [];
  foreach ($cpts as $pt) {
   $rows = $wpdb->get_results($wpdb->prepare("SELECT COALESCE(t.language_code,'none') as lang, COUNT(*) as cnt FROM {$wpdb->posts} p LEFT JOIN {$t_icl} t ON t.element_id=p.ID AND t.element_type=%s WHERE p.post_type=%s AND p.post_status='publish' GROUP BY lang", 'post_'.$pt, $pt), ARRAY_A);
   $m = [];
   foreach ((array)$rows as $r) $m[$r['lang']] = (int)$r['cnt'];
   $parity[$pt] = $m;
  }
  return [
   'mode' => 'thin_aggregator_with_native_handshakes',
   'copy_keys_checked' => count($copy_keys),
   'copy_keys_drift_count' => count($drift),
   'copy_keys_drift' => $drift,
   'parity' => $parity,
   'native_handshakes' => self::native_plugin_handshakes(),
   'jobs_family_routes' => [
    'tour_rates_gap' => 'mad4b/localization-jobs',
    'content_job_binding' => 'mad4b/wpml-contentjob-binding',
    'taxonomy_parity' => 'mad4b/wpml-taxonomy-parity-audit',
    'elementor_templates' => 'mad4b/elementor-template-integrity-reconcile',
    'notifications' => 'mad4b-notifications/v1',
   ],
  ];
 }

 public static function activation_gate_audit(): array {
  global $wpdb;
  $p_pub = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='properties' AND post_status='publish'");
  $p_unset = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='prop_puplic' WHERE p.post_type='properties' AND p.post_status='publish' AND (pm.meta_value IS NULL OR pm.meta_value='')");
  $p_lv = (int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id AND tt.taxonomy='package_levels' WHERE p.post_type='properties' AND p.post_status='publish'");
  $p_q1 = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='prop_use_in_tour_rate_generation' WHERE p.post_type='properties' AND p.post_status='publish' AND pm.meta_value='1'");
  $t_pub = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='transportations' AND post_status='publish'");
  $t_unset = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='trans_is_puplic' WHERE p.post_type='transportations' AND p.post_status='publish' AND (pm.meta_value IS NULL OR pm.meta_value='')");
  $t_unavail = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='trans_available_status' WHERE p.post_type='transportations' AND p.post_status='publish' AND pm.meta_value='0'");
  $u_pub = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='units' AND post_status='publish'");
  $u_unset = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='unit_is_public' WHERE p.post_type='units' AND p.post_status='publish' AND (pm.meta_value IS NULL OR pm.meta_value='')");
  $tr_unpriced = $wpdb->get_col("SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='base_amount' WHERE p.post_type='transport-rates' AND p.post_status='publish' AND (pm.meta_value IS NULL OR pm.meta_value='' OR CAST(pm.meta_value AS DECIMAL(12,2)) <= 0)");
  $tr_unpriced_ids = array_values(array_map('intval', (array)$tr_unpriced));
  $dest_total = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy='destinations'");
  $active_dests = array_map('intval', (array)$wpdb->get_col("SELECT DISTINCT tt.term_id FROM {$wpdb->term_taxonomy} tt LEFT JOIN {$wpdb->termmeta} dp ON dp.term_id=tt.term_id AND dp.meta_key='destination_public_status' LEFT JOIN {$wpdb->termmeta} ip ON ip.term_id=tt.term_id AND ip.meta_key='is_public' WHERE tt.taxonomy='destinations' AND (dp.meta_value='1' OR ((dp.meta_value IS NULL OR dp.meta_value='') AND ip.meta_value='1')) AND (ip.meta_value IS NULL OR ip.meta_value='' OR ip.meta_value='1')"));
  $tour_dests = array_map('intval', (array)$wpdb->get_col("SELECT DISTINCT tt.term_id FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id AND tt.taxonomy='destinations' WHERE p.post_type='tours-and-activities' AND p.post_status='publish'"));
  $ta_dests = array_values(array_intersect($active_dests, $tour_dests));
  $in_ta = empty($ta_dests) ? '0' : implode(',', $ta_dests);
  $p_unset_act = (int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id AND tt.taxonomy='destinations' LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='prop_puplic' WHERE p.post_type='properties' AND p.post_status='publish' AND tt.term_id IN ($in_ta) AND (pm.meta_value IS NULL OR pm.meta_value='')");
  $t_unset_act = (int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id AND tt.taxonomy='destinations' LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='trans_is_puplic' WHERE p.post_type='transportations' AND p.post_status='publish' AND tt.term_id IN ($in_ta) AND (pm.meta_value IS NULL OR pm.meta_value='')");
  $tr_stop = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='stop_sale' WHERE p.post_type='tour-rates' AND p.post_status='publish' AND pm.meta_value='1'");
  $pr_qa = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='_qa_disallow_public_checkout' WHERE p.post_type='property-rates' AND p.post_status='publish' AND pm.meta_value='1'");
  $pol = self::get_optional_services_policy();
  return [
   'policy' => (array)($pol['activation_gate'] ?? []),
   'destinations' => ['total'=>$dest_total,'active_public'=>count($active_dests),'tour_linked'=>count($tour_dests),'active_and_tour_linked'=>count($ta_dests)],
   'properties' => ['publish'=>$p_pub,'is_public_unset'=>$p_unset,'is_public_unset_actionable'=>$p_unset_act,'is_public_unset_suppressed_noise'=>max(0,$p_unset-$p_unset_act),'with_package_levels'=>$p_lv,'qualified_q1'=>$p_q1],
   'transportations' => ['publish'=>$t_pub,'is_public_unset'=>$t_unset,'is_public_unset_actionable'=>$t_unset_act,'is_public_unset_suppressed_noise'=>max(0,$t_unset-$t_unset_act),'unavailable_0'=>$t_unavail],
   'units' => ['publish'=>$u_pub,'is_public_field_exists'=>true,'is_public_unset'=>$u_unset],
   'rates' => ['tour_rates_stop_sale_1'=>$tr_stop,'property_rates_qa_blocked_1'=>$pr_qa,'transport_rates_unpriced_count'=>count($tr_unpriced_ids),'transport_rates_unpriced_ids'=>$tr_unpriced_ids],
   'price_gate' => self::compute_price_gate_summary(),
  ];
 }

 public static function alerts(int $tour_id = 0): array {
  $alerts = [];
  $st = self::status();
  if (is_array($st['charm_pricing']??null) && empty($st['charm_pricing']['enabled'])) {
   $alerts[] = ['code'=>'charm_pricing_disabled','severity'=>'info','message'=>'Global charm pricing is disabled; all sources display exact rounded integers.'];
  }
  $tours = $tour_id > 0 ? [$tour_id] : array_map('intval', (array)get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish','numberposts'=>20,'meta_key'=>'_mad4b_package_accommodation_source_plan_v1','fields'=>'ids']));
  foreach ($tours as $tid) {
   $sync = self::plan_or_sync_rate_properties((int)$tid, false);
   if (is_wp_error($sync)) continue;
   foreach ((array)($sync['rates'] ?? []) as $row) {
    if (!empty($row['changed'])) {
     $alerts[] = ['code'=>'rate_properties_out_of_sync','severity'=>'warning','tour_id'=>(int)$tid,'rate_id'=>(int)$row['rate_id'],'missing_ids'=>array_values(array_diff($row['after_ids'],$row['before_ids']))];
    }
    foreach ((array)($row['before_ids'] ?? []) as $pid) {
     $sc = get_post_meta((int)$pid,'property_double_cost',true);
     $ss = get_post_meta((int)$pid,'property_start_cost',true);
     $pt=wp_get_object_terms((int)$pid,'property-types',['fields'=>'slugs']);
     if(!is_wp_error($pt)&&array_intersect(array_map('strtolower',(array)$pt),['cruise','nile-cruise','dahabiya','boat','vessel'])){
      $alerts[]=['code'=>'stage_category_mismatch','priority'=>'high','severity'=>'warning','blocks_display'=>false,'tour_id'=>(int)$tid,'rate_id'=>(int)$row['rate_id'],'property_id'=>(int)$pid,'title'=>get_the_title((int)$pid)];
     }
     $rc=self::resolve_property_cost_smart((int)$pid,'double');
     if(empty($rc['available'])){
      $alerts[]=['code'=>'displayed_item_missing_cost','priority'=>'high','severity'=>'warning','blocks_display'=>false,'tour_id'=>(int)$tid,'rate_id'=>(int)$row['rate_id'],'property_id'=>(int)$pid,'title'=>get_the_title((int)$pid)];
     }
    }
   }
  }
  $pum = self::get_property_unit_markup_rules();
  if (($pum['property_type_count'] ?? 0) < 1) {
   $alerts[] = ['code'=>'property_type_rules_empty','severity'=>'warning','message'=>'No property_type_rules configured in mad4b_dynamic_dimension_markup_v1.'];
  }
  if (($pum['unit_type_count'] ?? 0) < 1) {
   $alerts[] = ['code'=>'unit_type_rules_empty','severity'=>'warning','message'=>'No unit_type_rules configured in mad4b_dynamic_dimension_markup_v1.'];
  }
  $tp = self::get_transport_tier_policy();
  foreach (['silver-package','gold-package','platinum-package','diamond-package'] as $tslug) {
   if (empty($tp['tiers'][$tslug]['allowed_types'])) {
    $alerts[] = ['code'=>'transport_tier_policy_incomplete','severity'=>'warning','tier'=>$tslug,'message'=>'Missing allowed_types for tier ' . $tslug];
   }
  }
  if ($tour_id > 0) {
   $msa = self::media_specs_audit($tour_id);
   foreach ((array)($msa['items'] ?? []) as $mi) {
    if (($mi['gallery_count'] ?? 0) < 1) {
     $alerts[] = ['code'=>'content_job_missing_property_gallery','alert_type'=>'content_job','priority'=>'high','severity'=>'warning','action_required'=>'fetch_and_attach_media','post_type'=>'properties','tour_id'=>$tour_id,'property_id'=>(int)$mi['property_id'],'title'=>$mi['title']];
    }
    if (($mi['specs_count'] ?? 0) < 1) {
     $alerts[] = ['code'=>'content_job_missing_unit_specs','alert_type'=>'content_job','priority'=>'high','severity'=>'warning','action_required'=>'populate_unit_specs','post_type'=>'properties','tour_id'=>$tour_id,'property_id'=>(int)$mi['property_id'],'title'=>$mi['title']];
    }
   }
   foreach ((array)($msa['transport_items'] ?? []) as $ti) {
    if (($ti['gallery_count'] ?? 0) < 1) {
     $alerts[] = ['code'=>'content_job_missing_transport_gallery','alert_type'=>'content_job','priority'=>'high','severity'=>'warning','action_required'=>'fetch_and_attach_media','post_type'=>'transportations','tour_id'=>$tour_id,'transport_id'=>(int)$ti['transport_id'],'title'=>$ti['title']];
    }
   }
  }
  $aga = self::activation_gate_audit();
  $agp = (array)($aga['policy'] ?? []);
  $sup_on = !array_key_exists('suppress_alerts_outside_active_destinations',$agp) || !empty($agp['suppress_alerts_outside_active_destinations']);
  $p_u_cnt = $sup_on ? (int)($aga['properties']['is_public_unset_actionable'] ?? 0) : (int)($aga['properties']['is_public_unset'] ?? 0);
  $t_u_cnt = $sup_on ? (int)($aga['transportations']['is_public_unset_actionable'] ?? 0) : (int)($aga['transportations']['is_public_unset'] ?? 0);
  $u_u_cnt = (int)($aga['units']['is_public_unset'] ?? 0);
  $p_sup = (int)($aga['properties']['is_public_unset_suppressed_noise'] ?? 0);
  if ($p_u_cnt > 0 || $t_u_cnt > 0 || $u_u_cnt > 0) {
   $alerts[] = ['code'=>'activation_gate_is_public_unset','severity'=>'warning','properties_unset'=>$p_u_cnt,'properties_suppressed_noise'=>$p_sup,'transportations_unset'=>$t_u_cnt,'units_unset'=>$u_u_cnt,'filtered_by_active_tour_destinations'=>$sup_on,'message'=>'Actionable unset is_public (inside active tour-linked destinations): properties='.$p_u_cnt.' (suppressed noise: '.$p_sup.'), transportations='.$t_u_cnt.', units='.$u_u_cnt.'.'];
  }
  if (($aga['rates']['transport_rates_unpriced_count'] ?? 0) > 0) {
   $alerts[] = ['code'=>'transport_rate_unpriced_pending_review','severity'=>'warning','count'=>(int)$aga['rates']['transport_rates_unpriced_count'],'rate_ids'=>(array)($aga['rates']['transport_rates_unpriced_ids'] ?? []),'message'=>'Published transport-rates with base_amount<=0 pending contract price/currency assignment: #'.implode(', #', (array)($aga['rates']['transport_rates_unpriced_ids'] ?? [])).'.'];
  }
  $alerts[] = ['code'=>'activation_gate_package_levels_coverage','severity'=>'info','qualified_q1'=>(int)$aga['properties']['qualified_q1'],'with_package_levels'=>(int)$aga['properties']['with_package_levels'],'properties_publish'=>(int)$aga['properties']['publish'],'message'=>'Properties qualified (q=1): '.(int)$aga['properties']['qualified_q1'].' / '.(int)$aga['properties']['publish'].' (package_levels assigned: '.(int)$aga['properties']['with_package_levels'].').'];
  if (($aga['rates']['tour_rates_stop_sale_1'] ?? 0) > 0 || ($aga['rates']['property_rates_qa_blocked_1'] ?? 0) > 0 || ($aga['transportations']['unavailable_0'] ?? 0) > 0) {
   $alerts[] = ['code'=>'activation_gate_availability_blocked','severity'=>'warning','tour_rates_stop_sale'=>(int)$aga['rates']['tour_rates_stop_sale_1'],'property_rates_qa_blocked'=>(int)$aga['rates']['property_rates_qa_blocked_1'],'transport_unavailable'=>(int)$aga['transportations']['unavailable_0'],'enforce_enabled'=>!empty($agp['enforce_availability_status']),'message'=>'Blocked/stop-sale records detected (tour-rates stop_sale: '.(int)$aga['rates']['tour_rates_stop_sale_1'].', property-rates QA block: '.(int)$aga['rates']['property_rates_qa_blocked_1'].', transport unavailable: '.(int)$aga['transportations']['unavailable_0'].').'];
  }
  $pg = (array)($aga['price_gate'] ?? []);
  $pf_cnt = (int)($pg['properties']['priced_pub_false']??0) + (int)($pg['units']['priced_pub_false']??0) + (int)($pg['transportations']['priced_pub_false']??0);
  $pu_cnt = (int)($pg['properties']['priced_pub_unset']??0) + (int)($pg['units']['priced_pub_unset']??0) + (int)($pg['transportations']['priced_pub_unset']??0);
  $ud_cnt = (int)($pg['properties']['unpriced_default_false']??0) + (int)($pg['units']['unpriced_default_false']??0) + (int)($pg['transportations']['unpriced_default_false']??0);
  if ($pf_cnt > 0 || $pu_cnt > 0) {
   $alerts[] = ['code'=>'activation_gate_priced_but_blocked','severity'=>'warning','priced_is_public_false'=>$pf_cnt,'priced_is_public_unset'=>$pu_cnt,'breakdown'=>$pg,'message'=>'Price available but blocked/pending activation: priced+false='.$pf_cnt.' (blocker), priced+unset='.$pu_cnt.' (ready to review).'];
  }
  $df_on = !empty($agp['default_false_when_unpriced']);
  $alerts[] = ['code'=>'activation_gate_unpriced_price_mode','severity'=>'info','default_false_when_unpriced'=>$df_on,'unpriced_count_total'=>$ud_cnt,'display_mode'=>($df_on?'blocked_default_false':'price_on_request'),'message'=>($df_on ? 'Unpriced components defaulted to is_public=false: ' : 'Unpriced components allowed as Price on request / on confirmation: ').'properties='.(int)($pg['properties']['unpriced_default_false']??0).', units='.(int)($pg['units']['unpriced_default_false']??0).', transportations='.(int)($pg['transportations']['unpriced_default_false']??0).'.'];
  $wpa = self::wpml_parity_audit();
  if (($wpa['copy_keys_drift_count'] ?? 0) > 0) {
   $alerts[] = ['code'=>'wpml_custom_fields_copy_drift','severity'=>'warning','job_family'=>'wpml_config','target_ability'=>'wpml/status','count'=>(int)$wpa['copy_keys_drift_count'],'drift'=>(array)$wpa['copy_keys_drift'],'message'=>'WPML non-translatable fields not set to Copy (1): '.(int)$wpa['copy_keys_drift_count'].'.'];
  }
  $trp = (array)($wpa['parity']['tour-rates'] ?? []);
  $en_tr = (int)($trp['en'] ?? 0);
  if ($en_tr > 0) {
   $gaps = [];
   foreach (['ar','fr','de','es','it'] as $lc) { $cnt = (int)($trp[$lc] ?? 0); if ($cnt < $en_tr) $gaps[$lc] = $cnt.'/'.$en_tr; }
   if (!empty($gaps)) $alerts[] = ['code'=>'wpml_tour_rates_parity_gap','severity'=>'warning','job_family'=>'localization_jobs','target_ability'=>'mad4b/localization-jobs','binding_ability'=>'mad4b/wpml-contentjob-binding','en_count'=>$en_tr,'gaps'=>$gaps,'message'=>'WPML tour-rates parity gap vs EN ('.$en_tr.'): '.json_encode($gaps)];
  }
  $je = (array)($wpa['parity']['jet-engine'] ?? []);
  $el = (array)($wpa['parity']['elementor_library'] ?? []);
  if (((int)($je['ar']??0) < (int)($je['en']??0)) || ((int)($el['ar']??0) < (int)($el['en']??0))) {
   $alerts[] = ['code'=>'wpml_templates_parity_gap','severity'=>'info','job_family'=>'template_integrity','target_ability'=>'mad4b/elementor-template-integrity-reconcile','jet_engine'=>$je,'elementor_library'=>$el,'message'=>'WPML template parity gap: jet-engine EN='.(int)($je['en']??0).' vs AR='.(int)($je['ar']??0).', elementor_library EN='.(int)($el['en']??0).' vs AR='.(int)($el['ar']??0).'.'];
  }
  if (empty($agp['enforce_slot_inventory'])) {
   $alerts[] = ['code'=>'activation_gate_slot_inventory_disabled','severity'=>'info','message'=>'enforce_slot_inventory is disabled; per-company room/cabin slot checks are ready to enable.'];
  }
  return ['version'=>self::VERSION,'alerts_count'=>count($alerts),'alerts'=>$alerts];
 }

 public static function get_charm_pricing(int $tour_id = 0): array {
  $ok = class_exists('MAD4B_Tour_Cost_Composition_V1', false);
  if (!$ok) return ['available'=>false,'global'=>null];
  $cfg = MAD4B_Tour_Cost_Composition_V1::get_settings();
  $global = [
   'enabled'=>!empty($cfg['charm_pricing_enabled']),
   'mode'=>(string)($cfg['charm_pricing_mode']??'tier_aware'),
   'egp_step'=>(int)($cfg['charm_egp_step']??50),
   'respect_min_floor'=>!empty($cfg['charm_respect_min_floor']),
   'custom_rules'=>is_array($cfg['charm_custom_rules']??null)?$cfg['charm_custom_rules']:[],
   'applies_to_all_sources'=>true,
   'inheritance_chain'=>['global','custom_rules','tour_override','rate_inherits_tour'],
  ];
  $out = ['available'=>true,'global'=>$global,'available_modes'=>array_keys(MAD4B_Tour_Cost_Composition_V1::charm_modes())];
  if ($tour_id > 0 && get_post_type($tour_id) === 'tours-and-activities') {
   $ovr = sanitize_key((string)get_post_meta($tour_id, MAD4B_Tour_Cost_Composition_V1::META_CHARM_OVR, true));
   $eff = MAD4B_Tour_Cost_Composition_V1::effective_charm_mode($tour_id);
   $out['tour'] = ['tour_id'=>$tour_id,'tour_override'=>$ovr?:'inherit','effective_mode'=>$eff];
   if (function_exists('shared_lab_tour_price_resolve_uncached')) {
    $h = shared_lab_tour_price_resolve_uncached($tour_id);
    $out['tour']['header'] = ['source'=>$h['source']??null,'rate_id'=>$h['best']['rate_id']??null,'currency'=>$h['currency']??null,'final'=>$h['best']['final']??null,'charm_mode'=>$h['best']['charm_pricing']['mode']??null];
   }
   $rates = get_posts(['post_type'=>'tour-rates','post_status'=>'publish','numberposts'=>-1,'meta_key'=>'related_tour_id','meta_value'=>(string)$tour_id,'fields'=>'ids']);
   $rows = [];
   foreach ($rates as $rid) {
    if ((string)get_post_meta($rid,'stop_sale',true)==='1') continue;
    $dbl = (float)get_post_meta($rid,'double_price',true);
    if ($dbl <= 0) continue;
    $cur = strtoupper((string)get_post_meta($rid,'base_currency',true)) ?: 'USD';
    $egp_raw = function_exists('pricing_currency_convert') ? pricing_currency_convert($dbl, $cur, 'EGP') : null;
    $rows[] = [
     'rate_id'=>(int)$rid,'currency'=>$cur,'double_raw'=>$dbl,
     'double_charmed'=>function_exists('pricing_apply_charm_if_enabled')?pricing_apply_charm_if_enabled($dbl,$cur,(int)$rid):$dbl,
     'double_egp_raw'=>$egp_raw,
     'double_egp_charmed'=>($egp_raw!==null&&function_exists('pricing_apply_charm_if_enabled'))?pricing_apply_charm_if_enabled($egp_raw,'EGP',(int)$rid):$egp_raw,
     'inherits_from_tour_id'=>(int)$tour_id,
    ];
   }
   $out['tour']['active_rates'] = $rows;
  }
  return $out;
 }

 public static function save_charm_pricing(array $in): array|WP_Error {
  if (!class_exists('MAD4B_Tour_Cost_Composition_V1', false)) return new WP_Error('missing_composition','MAD4B_Tour_Cost_Composition_V1 missing',['status'=>500]);
  $tid = (int)($in['tour_id']??0);
  if ($tid > 0 && array_key_exists('tour_override', $in)) {
   if (get_post_type($tid)!=='tours-and-activities') return new WP_Error('invalid_tour_id','Invalid tour ID',['status'=>422]);
   $ovr = sanitize_key((string)$in['tour_override']);
   $allowed = array_merge(['inherit','off'], array_keys(MAD4B_Tour_Cost_Composition_V1::charm_modes()));
   if (!in_array($ovr, $allowed, true)) return new WP_Error('invalid_tour_override','Invalid tour_override',['status'=>422]);
   update_post_meta($tid, MAD4B_Tour_Cost_Composition_V1::META_CHARM_OVR, $ovr);
   clean_post_cache($tid);
  }
  $opt_key = 'mad4b_tour_cost_composition_v1';
  $cfg = get_option($opt_key, []);
  if (!is_array($cfg)) $cfg = [];
  $changed = false;
  if (array_key_exists('enabled', $in)) { $cfg['charm_pricing_enabled'] = (bool)$in['enabled']; $changed = true; }
  if (array_key_exists('mode', $in)) {
   $m = sanitize_key((string)$in['mode']);
   if (!array_key_exists($m, MAD4B_Tour_Cost_Composition_V1::charm_modes())) return new WP_Error('invalid_mode','Invalid charm mode',['status'=>422]);
   $cfg['charm_pricing_mode'] = $m; $changed = true;
  }
  if (array_key_exists('egp_step', $in)) { $cfg['charm_egp_step'] = max(10, (int)$in['egp_step']); $changed = true; }
  if (array_key_exists('respect_min_floor', $in)) { $cfg['charm_respect_min_floor'] = (bool)$in['respect_min_floor']; $changed = true; }
  if (array_key_exists('custom_rules', $in) && is_array($in['custom_rules'])) { $cfg['charm_custom_rules'] = $in['custom_rules']; $changed = true; }
  if ($changed) update_option($opt_key, $cfg, false);
  return self::get_charm_pricing($tid);
 }

 public static function rest_save_charm_pricing(WP_REST_Request $q): WP_REST_Response {
  $res = self::save_charm_pricing((array)$q->get_json_params());
  return is_wp_error($res) ? new WP_REST_Response(['error'=>$res->get_error_message(),'code'=>$res->get_error_code()],422) : new WP_REST_Response($res,200);
 }

 public static function get_property_unit_markup_rules(): array {
  $d = get_option(self::DIM_OPTION, []); if (!is_array($d)) $d = [];
  $pr = is_array($d['property_type_rules'] ?? null) ? array_values($d['property_type_rules']) : [];
  $ur = is_array($d['unit_type_rules'] ?? null) ? array_values($d['unit_type_rules']) : [];
  return ['option'=>self::DIM_OPTION,'sequence'=>$d['sequence']??['tour_type','property_type','unit_type','package_level'],'property_type_rules'=>$pr,'unit_type_rules'=>$ur,'property_type_count'=>count($pr),'unit_type_count'=>count($ur)];
 }
 public static function save_property_unit_markup_rules(array $in): array {
  $d = get_option(self::DIM_OPTION, []); if (!is_array($d)) $d = [];
  if (isset($in['property_type_rules']) && is_array($in['property_type_rules'])) {
   $c = [];
   foreach ($in['property_type_rules'] as $r) {
    if (!is_array($r)) continue;
    $tid = (int)($r['term_id'] ?? 0); $sl = sanitize_key((string)($r['slug'] ?? ''));
    if ($tid <= 0 && $sl === '') continue;
    $pct = max(0.0, min(300.0, (float)($r['increase_percent'] ?? 20.0)));
    $c[] = ['term_id'=>$tid,'slug'=>$sl,'label'=>sanitize_text_field((string)($r['label']??$sl)),'increase_percent'=>round($pct,4),'factor_percent'=>round(100+$pct,4),'priority'=>(int)($r['priority']??200),'enabled'=>!empty($r['enabled'])];
   }
   $d['property_type_rules'] = $c;
  }
  if (isset($in['unit_type_rules']) && is_array($in['unit_type_rules'])) {
   $u = [];
   foreach ($in['unit_type_rules'] as $r) {
    if (!is_array($r)) continue;
    $uk = sanitize_key((string)($r['unit_kind'] ?? $r['slug'] ?? ''));
    if ($uk === '') continue;
    $pct = max(-50.0, min(300.0, (float)($r['increase_percent'] ?? 0.0)));
    $mode = (($r['mode'] ?? 'additive_on_property') === 'override') ? 'override' : 'additive_on_property';
    $u[] = ['unit_kind'=>$uk,'label'=>sanitize_text_field((string)($r['label']??ucfirst($uk))),'mode'=>$mode,'increase_percent'=>round($pct,4),'factor_percent'=>round(100+$pct,4),'priority'=>(int)($r['priority']??100),'enabled'=>!empty($r['enabled'])];
   }
   $d['unit_type_rules'] = $u;
  }
  $d['sequence'] = ['tour_type','property_type','unit_type','package_level'];
  $d['updated_at'] = gmdate('c');
  update_option(self::DIM_OPTION, $d, false);
  return self::get_property_unit_markup_rules();
 }
 public static function infer_unit_kind_label(string $label, string $explicit = '', int $unit_post_id = 0): string {
  $ek = sanitize_key($explicit);
  if ($ek !== '' && in_array($ek, ['room','suite','cabin','villa','apartment','other'], true)) return $ek;
  if ($unit_post_id > 0) {
   $mk = sanitize_key((string)get_post_meta($unit_post_id, 'unit_kind', true));
   if ($mk !== '') return $mk;
   $ut = wp_get_object_terms($unit_post_id, 'unit-type', ['fields'=>'slugs']);
   if (!is_wp_error($ut) && !empty($ut)) return sanitize_key((string)$ut[0]);
  }
  $l = strtolower($label);
  if (strpos($l, 'suite') !== false) return 'suite';
  if (strpos($l, 'cabin') !== false) return 'cabin';
  if (preg_match('/room|single|double|triple|twin|king/', $l)) return 'room';
  return 'other';
 }
 public static function resolve_property_and_unit_markup(int $property_id, string $unit_kind = '', int $unit_post_id = 0, float $base_markup = 1.2): array {
  $d = get_option(self::DIM_OPTION, []); if (!is_array($d)) $d = [];
  $pts = $property_id > 0 ? wp_get_object_terms($property_id, 'property-types') : [];
  if (is_wp_error($pts)) $pts = [];
  $pids = []; $psls = [];
  foreach ($pts as $t) { $pids[(int)$t->term_id] = true; $psls[strtolower((string)$t->slug)] = true; }
  $bp = null;
  foreach ((array)($d['property_type_rules'] ?? []) as $pr) {
   if (!is_array($pr) || empty($pr['enabled'])) continue;
   $tid = (int)($pr['term_id'] ?? 0); $sl = strtolower((string)($pr['slug'] ?? ''));
   if (!(($tid > 0 && isset($pids[$tid])) || ($sl !== '' && isset($psls[$sl])))) continue;
   if ($bp === null || (int)($pr['priority']??0) > (int)($bp['priority']??0) || ((int)($pr['priority']??0) === (int)($bp['priority']??0) && (float)($pr['factor_percent']??100) > (float)($bp['factor_percent']??100))) $bp = $pr;
  }
  $f = $bp !== null ? max(0.0, ((float)($bp['factor_percent'] ?? 120.0)) / 100.0) : $base_markup;
  $src = $bp !== null ? ('property_type:' . ($bp['slug'] ?? $bp['term_id'])) : 'tour_type_baseline';
  $uk = self::infer_unit_kind_label('', $unit_kind, $unit_post_id);
  $bu = null;
  if ($unit_kind !== '' || $unit_post_id > 0) {
   foreach ((array)($d['unit_type_rules'] ?? []) as $ur) {
    if (is_array($ur) && !empty($ur['enabled']) && strtolower((string)($ur['unit_kind'] ?? '')) === $uk) { $bu = $ur; break; }
   }
  }
  if ($bu !== null) {
   $up = (float)($bu['increase_percent'] ?? 0.0);
   if (($bu['mode'] ?? 'additive_on_property') === 'override') { $f = max(0.0, (100.0+$up)/100.0); $src = 'unit_type_override:' . $uk; }
   elseif (abs($up) > 0.0001) { $f = round($f * (1.0 + $up/100.0), 6); $src .= '+unit_type:' . $uk; }
  }
  return ['property_id'=>$property_id,'unit_kind'=>$uk,'factor'=>round($f,6),'increase_percent'=>round(($f-1)*100,2),'source'=>$src,'property_rule'=>$bp,'unit_rule'=>$bu];
 }
 public static function parse_media_id_list($raw): array {
  if (is_array($raw)) {
   $arr = $raw;
  } elseif (is_string($raw) && trim($raw) !== '') {
   $u = maybe_unserialize($raw);
   $arr = is_array($u) ? $u : explode(',', $raw);
  } elseif (is_numeric($raw) && (int)$raw > 0) {
   $arr = [(int)$raw];
  } else {
   return [];
  }
  return array_values(array_unique(array_filter(array_map('intval', $arr), static fn($i): bool => $i > 0)));
 }

 public static function get_reusable_unit_property_card_data(int $property_id): array {
  global $wpdb;
  $gal_ids = [];
  $thumb = (int)get_post_thumbnail_id($property_id);
  if ($thumb > 0) $gal_ids[] = $thumb;
  foreach (['property_gallery','property_image_vertical','property_grid_image_1_middle_upper','property_grid_image_2','property_grid_image_3_middle_bottom'] as $gk) {
   foreach (self::parse_media_id_list(get_post_meta($property_id, $gk, true)) as $mid) $gal_ids[] = $mid;
  }
  $specs = [];
  $amenities = [];
  $featured = false;
  $unit_ids = $wpdb->get_col($wpdb->prepare(
   "SELECT child_object_id FROM {$wpdb->prefix}jet_rel_default WHERE rel_id=223 AND parent_object_id=%d ORDER BY _ID ASC LIMIT 8",
   $property_id
  ));
  foreach ((array)$unit_ids as $uid) {
   $uid = (int)$uid;
   if ($uid <= 0) continue;
   $ut = (int)get_post_thumbnail_id($uid);
   if ($ut > 0) $gal_ids[] = $ut;
   foreach (self::parse_media_id_list(get_post_meta($uid, 'unit_gellery', true)) as $mid) $gal_ids[] = $mid;
   if (empty($specs)) {
    $sq = trim((string)get_post_meta($uid, 'footage_sqft', true));
    $bd = trim((string)get_post_meta($uid, 'no_beds', true));
    $ba = trim((string)get_post_meta($uid, 'no_bathrooms', true));
    $ad = trim((string)get_post_meta($uid, 'no_adults', true));
    $ch = trim((string)get_post_meta($uid, 'no_children', true));
    $rt = trim((string)get_post_meta($uid, 'room_type', true));
    if ($sq !== '' && $sq !== '0') $specs[] = $sq . ' sq ft';
    if ($bd !== '' && $bd !== '0') $specs[] = $bd . ' Beds';
    if ($ba !== '' && $ba !== '0') $specs[] = $ba . ' Baths';
    if ($ad !== '' && $ad !== '0') $specs[] = $ad . ' Adults';
    if ($ch !== '' && $ch !== '0') $specs[] = $ch . ' Children';
    if ($rt !== '') $specs[] = ucwords(str_replace(['_','-'], ' ', $rt));
   }
   if (get_post_meta($uid, 'unit_featured', true) === 'true') $featured = true;
   if (empty($amenities)) {
    $am = wp_get_object_terms($uid, 'amenities', ['fields' => 'names']);
    if (!is_wp_error($am) && !empty($am)) $amenities = array_slice(array_values($am), 0, 5);
   }
  }
  $gal_ids = array_slice(array_values(array_unique($gal_ids)), 0, 4);
  $gal_urls = [];
  foreach ($gal_ids as $mid) {
   $url = wp_get_attachment_image_url($mid, 'medium');
   if ($url) $gal_urls[] = $url;
  }
  return ['gallery_urls'=>$gal_urls,'specs'=>$specs,'amenities'=>$amenities,'featured'=>$featured,'unit_count'=>count((array)$unit_ids)];
 }

 public static function get_reusable_transport_card_data(int $transport_id): array {
  $urls = []; $seen = [];
  $add_url = static function (string $u) use (&$urls, &$seen): void {
   $u = trim($u);
   if ($u === '' || !preg_match('#^https?://#i', $u)) return;
   if (isset($seen[$u])) return;
   $seen[$u] = true;
   $urls[] = $u;
  };
  $add_id = static function (int $aid) use ($add_url): void {
   if ($aid <= 0) return;
   $u = wp_get_attachment_image_url($aid, 'medium') ?: wp_get_attachment_url($aid);
   if (is_string($u)) $add_url($u);
  };
  $th = (int)get_post_thumbnail_id($transport_id);
  if ($th > 0) $add_id($th);
  foreach (['trans_grid_gallery','referenced_media_ids','copied_media_ids'] as $mk) {
   $raw = get_post_meta($transport_id, $mk, true);
   foreach (self::parse_media_id_list($raw) as $aid) {
    $add_id((int)$aid);
   }
  }
  foreach (['trans_grid_image_1_middle_upper','trans_image_vertical'] as $mk) {
   $raw = get_post_meta($transport_id, $mk, true);
   if (is_numeric($raw)) $add_id((int)$raw);
   elseif (is_string($raw) && $raw !== '') $add_url($raw);
  }
  $specs = [];
  $dep = trim((string)get_post_meta($transport_id, 'trans_departure_time', true));
  $arr = trim((string)get_post_meta($transport_id, 'trans_arrival_time', true));
  $dur = trim((string)get_post_meta($transport_id, 'trans_route_estimated_duration', true));
  $op  = trim((string)get_post_meta($transport_id, 'trans_train_operator', true));
  if ($dep !== '' || $arr !== '') $specs[] = trim($dep . ($arr !== '' ? ' → ' . $arr : ''));
  if ($dur !== '') $specs[] = $dur . ' hrs';
  if ($op !== '') $specs[] = $op;
  return [
   'transport_id' => $transport_id,
   'gallery_urls' => array_slice($urls, 0, 4),
   'featured_url' => $urls[0] ?? '',
   'specs' => $specs,
  ];
 }

 public static function media_specs_audit(int $tour_id = 0): array {
  $pids = []; $tids = [];
  $tours = $tour_id > 0 ? [$tour_id] : array_map('intval', (array)get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish','numberposts'=>5,'meta_key'=>'_mad4b_package_accommodation_source_plan_v1','fields'=>'ids']));
  foreach ($tours as $tid) {
   $rates = get_posts(['post_type'=>'tour-rates','post_status'=>'publish','posts_per_page'=>20,'fields'=>'ids','meta_query'=>[['key'=>'related_tour_id','value'=>$tid,'compare'=>'=']]]);
   foreach ((array)$rates as $rid) {
    foreach (['related_properties_id','_mad4b_cruise_stage_property_ids_v1'] as $mk) {
     $raw = get_post_meta((int)$rid, $mk, true);
     $arr = is_array($raw) ? $raw : (is_string($raw) && $raw !== '' ? (array)(maybe_unserialize($raw) ?: explode(',', $raw)) : []);
     foreach ($arr as $pid) { $p = (int)$pid; if ($p > 0) $pids[$p] = true; }
    }
    $alt = self::hotel_alternatives_public((int)$tid, (int)$rid);
    foreach ((array)($alt['items'] ?? []) as $it) {
     $p = (int)($it['property_id'] ?? $it['id'] ?? 0); if ($p > 0) $pids[$p] = true;
    }
    foreach ((array)($alt['stages'] ?? []) as $st) {
     foreach ((array)($st['properties'] ?? $st['options'] ?? []) as $op) {
      $p = (int)($op['property_id'] ?? $op['id'] ?? 0); if ($p > 0) $pids[$p] = true;
     }
    }
    $rendered = self::shortcode_accommodation_stages(['tour_id'=>(int)$tid,'rate_id'=>(int)$rid]);
    if (is_string($rendered) && preg_match_all('/data-property-id="(\d+)"/', $rendered, $rm)) {
     foreach ($rm[1] as $rp) { $p = (int)$rp; if ($p > 0) $pids[$p] = true; }
    }
    if (is_string($rendered) && preg_match_all('/data-transport-id="(\d+)"/', $rendered, $tm)) {
     foreach ($tm[1] as $rt) { $t = (int)$rt; if ($t > 0) $tids[$t] = true; }
    }
   }
  }
  $items = []; $with_gal = 0; $with_specs = 0; $with_amen = 0;
  $miss_gal = []; $miss_specs = []; $miss_amen = [];
  foreach (array_keys($pids) as $pid) {
   if (get_post_type($pid) !== 'properties') continue;
   $d = self::get_reusable_unit_property_card_data($pid);
   $gc = count($d['gallery_urls']); $sc = count($d['specs']); $ac = count($d['amenities']);
   if ($gc > 0) $with_gal++; else $miss_gal[] = $pid;
   if ($sc > 0) $with_specs++; else $miss_specs[] = $pid;
   if ($ac > 0) $with_amen++; else $miss_amen[] = $pid;
   $items[] = ['property_id'=>$pid,'title'=>get_the_title($pid),'gallery_count'=>$gc,'specs_count'=>$sc,'amenities_count'=>$ac,'unit_count'=>$d['unit_count']];
  }
  $tr_items = []; $tr_with_gal = 0; $tr_miss_gal = [];
  foreach (array_keys($tids) as $trid) {
   if (get_post_type($trid) !== 'transportations') continue;
   $td = self::get_reusable_transport_card_data((int)$trid);
   $tgc = count($td['gallery_urls']);
   if ($tgc > 0) $tr_with_gal++; else $tr_miss_gal[] = (int)$trid;
   $tr_items[] = ['transport_id'=>(int)$trid,'title'=>get_the_title($trid),'gallery_count'=>$tgc,'specs_count'=>count($td['specs'])];
  }
  return ['tour_id'=>$tour_id,'tours_audited'=>count($tours),'properties_audited'=>count($items),'with_gallery'=>$with_gal,'with_specs'=>$with_specs,'with_amenities'=>$with_amen,'missing_gallery_ids'=>$miss_gal,'missing_specs_ids'=>$miss_specs,'missing_amenities_ids'=>$miss_amen,'transports_audited'=>count($tr_items),'transports_with_gallery'=>$tr_with_gal,'missing_transport_gallery_ids'=>$tr_miss_gal,'items'=>$items,'transport_items'=>$tr_items];
 }

 public static function default_optional_services_policy(): array {
  return [
   'version' => '1.0.0',
   'entry_visa' => [
    'enabled' => true,
    'label' => 'Egypt Entry Visa Assistance (Optional)',
    'unit_price_usd' => 25.0,
    'charge_basis' => 'per_person',
    'default_checked' => false,
    'eligible_tour_types' => ['packages','combined-tours','nile-cruises','luxury-nile-cruises','deluxe-nile-cruises','standard-nile-cruises','ultra-deluxe-nile-cruises','dahabiya-nile-cruise','lake-nasser-cruises','felucca-nile-cruise'],
   ],
   'operational_services' => [
    'enabled' => true,
    'default_checked' => false,
    'auto_qualify_from_itinerary' => true,
    'service_map' => ['arrival_airport'=>78076,'departure_airport'=>78078,'train_station'=>78080,'cruise_embark'=>78081,'hotel_checkin'=>78082],
   ],
   'road_transfers' => ['enabled' => true, 'auto_qualify_from_itinerary' => true, 'enable_governorate_fallback' => true, 'governorate_fallback_max_results' => 3, 'schedule_availability_mode' => 'generalized', 'enforce_schedule_availability' => false, 'schedule_empty_treat_as_select_all' => true],
   'activation_gate' => ['enforce_is_public' => false, 'is_public_unset_treat_as_allowed' => true, 'enforce_availability_status' => false, 'enforce_slot_inventory' => false, 'require_package_levels_for_properties' => true, 'require_active_public_destination' => true, 'require_tour_linked_destination' => false, 'suppress_alerts_outside_active_destinations' => true, 'default_false_when_unpriced' => false, 'inventory_booking_mode' => 'simple_on_request', 'allow_pay_in_advance_without_inventory' => true, 'allow_auto_confirm_without_inventory' => false],
   'tier_inclusions' => [
    'silver'   => ['op_arrival_airport'=>'optional','op_train_station'=>'optional','op_cruise_embark'=>'optional','op_departure_airport'=>'optional','entry_visa'=>'optional'],
    'gold'     => ['op_arrival_airport'=>'included','op_train_station'=>'optional','op_cruise_embark'=>'optional','op_departure_airport'=>'included','entry_visa'=>'optional'],
    'platinum' => ['op_arrival_airport'=>'included','op_train_station'=>'included','op_cruise_embark'=>'included','op_departure_airport'=>'included','entry_visa'=>'optional'],
    'diamond'  => ['op_arrival_airport'=>'included','op_train_station'=>'included','op_cruise_embark'=>'included','op_departure_airport'=>'included','entry_visa'=>'included'],
   ],
  ];
 }

 public static function get_optional_services_policy(): array {
  $def = self::default_optional_services_policy();
  $saved = get_option(self::OPTIONAL_SERVICES_OPT, []);
  return (!is_array($saved) || empty($saved)) ? $def : array_replace_recursive($def, $saved);
 }

 public static function save_optional_services_policy(array $in): array {
  $cur = self::get_optional_services_policy();
  if (isset($in['entry_visa']) && is_array($in['entry_visa'])) {
   $cur['entry_visa'] = array_replace($cur['entry_visa'], array_intersect_key($in['entry_visa'], $cur['entry_visa']));
   $cur['entry_visa']['enabled'] = !empty($cur['entry_visa']['enabled']);
   $cur['entry_visa']['default_checked'] = !empty($cur['entry_visa']['default_checked']);
   $cur['entry_visa']['unit_price_usd'] = max(0.0, (float)($cur['entry_visa']['unit_price_usd'] ?? 25.0));
  }
  if (isset($in['operational_services']) && is_array($in['operational_services'])) {
   $cur['operational_services'] = array_replace($cur['operational_services'], array_intersect_key($in['operational_services'], $cur['operational_services']));
   $cur['operational_services']['enabled'] = !empty($cur['operational_services']['enabled']);
   $cur['operational_services']['default_checked'] = !empty($cur['operational_services']['default_checked']);
  }
  if (isset($in['road_transfers']) && is_array($in['road_transfers'])) {
   $cur['road_transfers'] = array_replace($cur['road_transfers'], array_intersect_key($in['road_transfers'], $cur['road_transfers']));
   $cur['road_transfers']['enabled'] = !empty($cur['road_transfers']['enabled']);
  }
  if (isset($in['activation_gate']) && is_array($in['activation_gate'])) {
   $cur['activation_gate'] = array_replace((array)($cur['activation_gate'] ?? []), array_intersect_key($in['activation_gate'], (array)(self::default_optional_services_policy()['activation_gate'] ?? [])));
   $ibm = sanitize_key((string)($in['activation_gate']['inventory_booking_mode'] ?? ($cur['activation_gate']['inventory_booking_mode'] ?? 'simple_on_request')));
   $cur['activation_gate']['inventory_booking_mode'] = in_array($ibm, ['simple_on_request','advanced_live_inventory'], true) ? $ibm : 'simple_on_request';
   foreach (['enforce_is_public','is_public_unset_treat_as_allowed','enforce_availability_status','enforce_slot_inventory','require_package_levels_for_properties','require_active_public_destination','require_tour_linked_destination','suppress_alerts_outside_active_destinations','default_false_when_unpriced','allow_pay_in_advance_without_inventory','allow_auto_confirm_without_inventory'] as $gk) {
    $cur['activation_gate'][$gk] = !empty($cur['activation_gate'][$gk]);
   }
  }
  if (isset($in['tier_inclusions']) && is_array($in['tier_inclusions'])) { $cur['tier_inclusions'] = array_replace_recursive($cur['tier_inclusions'] ?? [], $in['tier_inclusions']); }
  update_option(self::OPTIONAL_SERVICES_OPT, $cur, false);
  return $cur;
 }

 public static function resolve_governorate_term_for_city(string $city_kw) {
  $kw = strtolower(trim($city_kw));
  if ($kw === '') return null;
  $slug_try = sanitize_title($kw);
  $term = get_term_by('slug', $slug_try, 'destinations');
  if (!$term || is_wp_error($term)) {
   $term = get_term_by('slug', $slug_try . '-gov', 'destinations');
  }
  if (!$term || is_wp_error($term)) {
   $term = get_term_by('name', $city_kw, 'destinations');
  }
  if (!$term || is_wp_error($term)) {
   $all = get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'name__like'=>$city_kw]);
   if (is_array($all) && !empty($all)) $term = $all[0];
  }
  if (!$term || is_wp_error($term)) return null;
  // Climb up to the governorate level (direct child of country root e.g. egypt #665)
  $seen_ids = [];
  $cur = $term;
  for ($i = 0; $i < 6; $i++) {
   $pid = (int)($cur->parent ?? 0);
   if ($pid <= 0 || isset($seen_ids[$pid])) break;
   $parent = get_term($pid, 'destinations');
   if (!$parent || is_wp_error($parent)) break;
   if (strtolower((string)$parent->slug) === 'egypt' || (int)$parent->term_id === 665) break;
   $seen_ids[$pid] = true;
   $cur = $parent;
  }
  return $cur;
 }

 public static function find_road_transfers_by_city(string $type_slug, string $city_kw, ?bool $gov_fallback = null): array {
  $pol = self::get_optional_services_policy();
  $rt_pol = is_array($pol['road_transfers'] ?? null) ? $pol['road_transfers'] : [];
  $use_gov = ($gov_fallback !== null) ? $gov_fallback : !empty($rt_pol['enable_governorate_fallback']);
  $gov_max = max(1, (int)($rt_pol['governorate_fallback_max_results'] ?? 3));
  $posts = get_posts(['post_type'=>'transportations','post_status'=>'publish','numberposts'=>200,'suppress_filters'=>true,'tax_query'=>[['taxonomy'=>'transportation-types','field'=>'slug','terms'=>[$type_slug]]]]);
  $en_posts = [];
  foreach ((array)$posts as $p) {
   $lang = apply_filters('wpml_post_language_details', null, $p->ID)['language_code'] ?? 'en';
   if ($lang !== 'en' && $lang !== '') continue;
   $en_posts[] = $p;
  }
  $out = []; $seen = [];
  $city_slug = sanitize_title($city_kw);
  $dest_term_id = 0;
  if ($city_slug !== '' && !in_array($city_slug, ['egypt', 'africa'], true)) {
   $dt = get_term_by('slug', $city_slug, 'destinations');
   if ($dt && !is_wp_error($dt)) {
    $dtype = strtolower((string)get_term_meta($dt->term_id, 'destination_type', true));
    if (!in_array($dtype, ['continent', 'country'], true)) $dest_term_id = (int)$dt->term_id;
   }
  }
  // Step 1a: destination-taxonomy match (mirrors hotel/extras policy, excluding broad continent/country)
  if ($dest_term_id > 0) {
   foreach ($en_posts as $p) {
    if (!has_term($dest_term_id, 'destinations', $p->ID)) continue;
    if (isset($seen[$p->ID])) continue;
    $seen[$p->ID] = true;
    $title = html_entity_decode((string)$p->post_title, ENT_QUOTES, 'UTF-8');
    $shape = (string)get_post_meta($p->ID, '_mad4b_pdf_route_shape_v1', true);
    $out[] = ['transport_id'=>(int)$p->ID,'title'=>$title,'type'=>$type_slug,'match_level'=>'destination_term','destination_term_id'=>$dest_term_id,'route_shape'=>$shape];
   }
   if (!empty($out)) return array_slice($out, 0, 5);
  }
  // Step 1b: exact city-level title / origin slug fallback
  foreach ($en_posts as $p) {
   $title = html_entity_decode((string)$p->post_title, ENT_QUOTES, 'UTF-8');
   $orig = strtolower((string)get_post_meta($p->ID, '_mad4b_pdf_route_origin_slug_v1', true));
   if ($city_kw !== '' && stripos($title, $city_kw) === false && strpos($orig, strtolower($city_kw)) === false) continue;
   if (isset($seen[$p->ID])) continue;
   $seen[$p->ID] = true;
   $shape = (string)get_post_meta($p->ID, '_mad4b_pdf_route_shape_v1', true);
   $out[] = ['transport_id'=>(int)$p->ID,'title'=>$title,'type'=>$type_slug,'match_level'=>'city','route_shape'=>$shape];
  }
  if (!empty($out)) return array_slice($out, 0, 5);
  // Step 2: optional governorate-level fallback controlled by dynamic policy
  if (!$use_gov || $city_kw === '') return [];
  $gov = self::resolve_governorate_term_for_city($city_kw);
  if (!$gov || is_wp_error($gov)) return [];
  $gov_id = (int)$gov->term_id;
  $gov_slug = strtolower((string)$gov->slug);
  $gov_name = strtolower(trim(preg_replace('/-gov$/', '', $gov_slug)));
  foreach ($en_posts as $p) {
   if (isset($seen[$p->ID])) continue;
   $title = html_entity_decode((string)$p->post_title, ENT_QUOTES, 'UTF-8');
   $orig = strtolower((string)get_post_meta($p->ID, '_mad4b_pdf_route_origin_slug_v1', true));
   $orig_tid = (int)get_post_meta($p->ID, '_mad4b_pdf_route_origin_term_id_v1', true);
   $hit = ($orig_tid > 0 && $orig_tid === $gov_id)
    || ($orig !== '' && ($orig === $gov_slug || ($gov_name !== '' && strpos($orig, $gov_name) !== false)))
    || has_term($gov_id, 'destinations', $p->ID)
    || ($gov_name !== '' && stripos($title, $gov_name) !== false);
   if (!$hit) continue;
   $seen[$p->ID] = true;
   $out[] = [
    'transport_id' => (int)$p->ID,
    'title' => $title,
    'type' => $type_slug,
    'match_level' => 'governorate_fallback',
    'governorate_slug' => $gov_slug,
    'governorate_term_id' => $gov_id,
   ];
  }
  return array_slice($out, 0, $gov_max);
 }

 public static function operational_services_audit(): array {
  $opt_raw = get_option(self::OPTIONAL_SERVICES_OPT, null);
  $pol_persisted = is_array($opt_raw) && !empty($opt_raw);
  $pol = self::get_optional_services_policy();
  $smap = (array)($pol['operational_services']['service_map'] ?? []);
  $mapped_ids = array_values(array_unique(array_filter(array_map('intval', $smap))));
  $posts = get_posts(['post_type'=>'operational-services','post_status'=>'publish','numberposts'=>100,'suppress_filters'=>false]);
  $items = []; $priced = 0; $unpriced = 0; $included_only = 0; $missing_tier_rules = 0;
  foreach ((array)$posts as $pid_obj) {
   $id = (int)$pid_obj->ID;
   $cs = (string)get_post_meta($id, '_mad4b_os_cost_state', true) ?: 'unpriced';
   if ($cs === 'priced') $priced++; elseif ($cs === 'included_only') $included_only++; else $unpriced++;
   $tiers = [];
   foreach (['silver','gold','platinum','diamond'] as $t) { $tiers[$t] = (string)get_post_meta($id, '_mad4b_os_tier_'.$t, true); }
   $is_mapped = in_array($id, $mapped_ids, true);
   if ($is_mapped && count(array_filter($tiers)) < 4) $missing_tier_rules++;
   $items[] = [
    'id'=>$id, 'title'=>html_entity_decode((string)$pid_obj->post_title, ENT_QUOTES, 'UTF-8'),
    'mapped'=>$is_mapped, 'cost_state'=>$cs,
    'unit_price'=>(float)get_post_meta($id, '_mad4b_os_unit_price_usd', true),
    'currency'=>(string)(get_post_meta($id, '_mad4b_os_currency', true) ?: 'USD'),
    'charge_basis'=>(string)(get_post_meta($id, '_mad4b_os_charge_basis', true) ?: get_post_meta($id, '_mad4b_os_service_unit', true)),
    'category'=>(string)get_post_meta($id, '_mad4b_os_category', true),
    'auto_signal'=>(string)get_post_meta($id, '_mad4b_os_auto_signal', true),
    'tier_overrides'=>$tiers,
   ];
  }
  $je_posts = get_posts(['post_type'=>'jet-engine','post_status'=>'publish','numberposts'=>50]);
  $listing_ids = [];
  foreach ((array)$je_posts as $jp) {
   $ld = get_post_meta($jp->ID, '_listing_data', true);
   if (is_array($ld) && ($ld['post_type'] ?? '') === 'operational-services') $listing_ids[] = (int)$jp->ID;
  }
  $visa_posts = get_posts(['post_type'=>'travel-visa','post_status'=>'publish','numberposts'=>20,'fields'=>'ids']);
  $visa_cnt = count((array)$visa_posts);
  $pkg_terms = get_terms(['taxonomy'=>'package_levels','hide_empty'=>false]);
  $tm_configured = 0;
  foreach ((array)$pkg_terms as $ptm) {
   $tr = get_term_meta((int)$ptm->term_id, 'mad4b_package_service_rules_v1', true);
   if (is_array($tr) && !empty($tr)) $tm_configured++;
  }
  $legacy_leftovers = 0;
  foreach ($items as $it_chk) {
   foreach (['silver','gold','platinum','diamond'] as $ts_chk) {
    if (metadata_exists('post', (int)$it_chk['id'], '_mad4b_os_tier_'.$ts_chk)) $legacy_leftovers++;
   }
  }
  $alerts = [];
  if (!$pol_persisted) $alerts[] = ['severity'=>'high','kind'=>'content_job','code'=>'optional_services_policy_unpersisted','message'=>'mad4b_optional_services_policy_v1 is not explicitly saved in wp_options.'];
  if (empty($listing_ids)) $alerts[] = ['severity'=>'high','kind'=>'content_job','code'=>'operational_services_listing_missing','message'=>'No published JetEngine Listing targets operational-services CPT.'];
  foreach ($items as $it) {
   if ($it['mapped'] && $it['cost_state'] === 'unpriced' && $it['unit_price'] <= 0) {
    $alerts[] = ['severity'=>'medium','kind'=>'content_job','code'=>'operational_service_unpriced','post_id'=>$it['id'],'message'=>'Mapped operational-services post #' . $it['id'] . ' (' . $it['title'] . ') is unpriced.'];
   }
  }
  if ($visa_cnt < 1) $alerts[] = ['severity'=>'info','kind'=>'content_job','code'=>'travel_visa_cpt_empty','message'=>'No published travel-visa CPT posts; Entry Visa uses global policy fallback.'];
  return [
   'policy_option'=>self::OPTIONAL_SERVICES_OPT,
   'policy_persisted'=>$pol_persisted,
   'total_published'=>count($items),
   'priced_count'=>$priced,
   'unpriced_count'=>$unpriced,
   'included_only_count'=>$included_only,
   'missing_tier_rules_mapped'=>$missing_tier_rules,
   'jet_engine_listing_ready'=>!empty($listing_ids),
   'jet_engine_listing_ids'=>$listing_ids,
   'street_transport_count'=>(int)(($t=get_term_by('slug','street-transport','transportation-types')) && !is_wp_error($t) ? $t->count : 0),
   'road_transfer_governorate_fallback_enabled'=>!empty($pol['road_transfers']['enable_governorate_fallback']),
   'road_transfer_governorate_fallback_max_results'=>max(1,(int)($pol['road_transfers']['governorate_fallback_max_results']??3)),
   'road_transfer_schedule_mode'=>(string)($pol['road_transfers']['schedule_availability_mode']??'generalized'),
   'road_transfer_enforce_schedule_availability'=>!empty($pol['road_transfers']['enforce_schedule_availability']),
   'road_transfer_schedule_empty_treat_as_select_all'=>array_key_exists('schedule_empty_treat_as_select_all',$pol['road_transfers']??[])?!empty($pol['road_transfers']['schedule_empty_treat_as_select_all']):true,
   'transportations_with_vehicle_types'=>(int)$GLOBALS['wpdb']->get_var("SELECT COUNT(DISTINCT tr.object_id) FROM {$GLOBALS['wpdb']->term_relationships} tr JOIN {$GLOBALS['wpdb']->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=tr.object_id WHERE p.post_type='transportations' AND p.post_status='publish' AND tt.taxonomy='transport-vehicle-types'"),
   'transportations_with_schedule_days'=>(int)$GLOBALS['wpdb']->get_var("SELECT COUNT(DISTINCT tr.object_id) FROM {$GLOBALS['wpdb']->term_relationships} tr JOIN {$GLOBALS['wpdb']->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=tr.object_id WHERE p.post_type='transportations' AND p.post_status='publish' AND tt.taxonomy='schudle-days-of-weak'"),
   'transportations_with_day_times'=>(int)$GLOBALS['wpdb']->get_var("SELECT COUNT(DISTINCT tr.object_id) FROM {$GLOBALS['wpdb']->term_relationships} tr JOIN {$GLOBALS['wpdb']->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=tr.object_id WHERE p.post_type='transportations' AND p.post_status='publish' AND tt.taxonomy='day-times'"),
   'transportations_total_published'=>(int)$GLOBALS['wpdb']->get_var("SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_type='transportations' AND post_status='publish'"),
   'transportations_qualified_for_tour_rates'=>(int)$GLOBALS['wpdb']->get_var("SELECT COUNT(DISTINCT pm.post_id) FROM {$GLOBALS['wpdb']->postmeta} pm JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=pm.post_id WHERE p.post_type='transportations' AND p.post_status='publish' AND pm.meta_key='trans_use_in_tour_rate_generation' AND pm.meta_value='1'"),
   'transportations_linked_vehicle_lines'=>(int)$GLOBALS['wpdb']->get_var("SELECT COUNT(DISTINCT pm.post_id) FROM {$GLOBALS['wpdb']->postmeta} pm JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=pm.post_id WHERE p.post_type='transportations' AND p.post_status='publish' AND pm.meta_key='_mad4b_shared_vehicle_line_id' AND pm.meta_value!=''"),
   'transportations_linked_transport_rates'=>(int)$GLOBALS['wpdb']->get_var("SELECT COUNT(DISTINCT pm.post_id) FROM {$GLOBALS['wpdb']->postmeta} pm JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=pm.post_id WHERE p.post_type='transportations' AND p.post_status='publish' AND pm.meta_key='_mad4b_transport_rate_id' AND pm.meta_value!=''"),
   'travel_visa_published_count'=>$visa_cnt,
   'travel_visa_post_ids'=>array_map('intval', (array)$visa_posts),
   'package_levels_term_meta_ready'=>($tm_configured > 0),
   'package_levels_configured_count'=>$tm_configured,
   'legacy_post_tier_meta_leftovers'=>$legacy_leftovers,
   'alerts'=>$alerts,
   'items'=>$items,
  ];
 }

 public static function resolve_tour_context_services(int $tour_id, int $pkg_term_id = 0): array {
  $pol = self::get_optional_services_policy();
  $im = get_post_meta($tour_id, 'itinerary_item', true);
  $days = is_array($im) ? array_values($im) : [];
  $has_arr=false;$has_dep=false;$has_tr=false;$has_cr=false;$has_ht=false;$cities=[];
  foreach ($days as $idx => $row) {
   $t = strtolower((string)($row['title'] ?? $row['day_title'] ?? ''));
   $k = strtolower((string)($row['mad4b_overnight_kind'] ?? ''));
   $d = strtolower((string)($row['mad4b_overnight_destination'] ?? ''));
   if ($idx===0 || strpos($t,'arrival')!==false) $has_arr=true;
   if ($idx===count($days)-1 || strpos($t,'departure')!==false) $has_dep=true;
   if ($k==='sleeper_train' || strpos($t,'train')!==false) $has_tr=true;
   if ($k==='cruise' || strpos($t,'cruise')!==false || strpos($t,'embark')!==false) $has_cr=true;
   if ($k==='hotel') $has_ht=true;
   foreach (['cairo','aswan','luxor','hurghada','sharm','alexandria'] as $c) {
    if (strpos($t,$c)!==false || strpos($d,$c)!==false) $cities[$c]=true;
   }
  }
  // Package-independent optional travel mode toggles on tours-and-activities (Extra-options style).
  $opt_transport_modes = [];
  $mode_defs = [
   'vehicles' => ['flag'=>'tour_vehicles_transport_status','field'=>'vehicles_transport_services','label'=>'Optional Vehicles / Road Transport','allocation'=>'per_group_or_capacity'],
   'train'    => ['flag'=>'tour_train_transport_status','field'=>'train_transport_services','label'=>'Optional Train Transport','allocation'=>'per_traveler'],
   'air'      => ['flag'=>'tour_air_transport_status','field'=>'air_transport_services','label'=>'Optional Domestic Flight','allocation'=>'per_traveler'],
  ];
  foreach ($mode_defs as $mkey => $mcfg) {
   $enabled = in_array(strtolower(trim((string)get_post_meta($tour_id, $mcfg['flag'], true))), ['1','yes','true','on'], true);
   $raw_ids = get_post_meta($tour_id, $mcfg['field'], true);
   $ids_arr = is_array($raw_ids) ? $raw_ids : (is_string($raw_ids) && $raw_ids !== '' ? (array)(maybe_unserialize($raw_ids) ?: explode(',', $raw_ids)) : []);
   $m_items = [];
   if ($enabled) {
    if ($mkey === 'train') $has_tr = true;
    foreach (array_values(array_unique(array_filter(array_map('intval', $ids_arr)))) as $mid) {
     if (get_post_type($mid) !== 'transportations' || get_post_status($mid) !== 'publish') continue;
     $m_items[] = [
      'transport_id' => $mid,
      'title' => html_entity_decode(get_the_title($mid), ENT_QUOTES, 'UTF-8'),
      'mode' => $mkey,
      'source' => 'explicit_tour_meta',
      'package_bound' => false,
      'selection_behavior' => 'extra_option',
      'allocation' => $mcfg['allocation'],
     ];
    }
    if (empty($m_items) && !empty($cities)) {
     $mode_tax_map = ['vehicles'=>'private-road-transfer','train'=>'train','air'=>'domestic-flight'];
     $mtax = $mode_tax_map[$mkey] ?? 'street-transport';
     $auto_seen = [];
     foreach (array_keys($cities) as $ck) {
      foreach (self::find_road_transfers_by_city($mtax, ucfirst($ck), false) as $cand) {
       $cid = (int)($cand['transport_id'] ?? 0);
       if ($cid <= 0 || isset($auto_seen[$cid])) continue;
       $auto_seen[$cid] = true;
       $m_items[] = [
        'transport_id' => $cid,
        'title' => (string)($cand['title'] ?? ''),
        'mode' => $mkey,
        'source' => 'auto_qualified_destination_match',
        'match_level' => (string)($cand['match_level'] ?? 'destination_term'),
        'package_bound' => false,
        'selection_behavior' => 'extra_option',
        'allocation' => $mcfg['allocation'],
       ];
      }
     }
    }
   }
   if ($enabled && !empty($m_items)) {
    $opt_transport_modes[$mkey] = [
     'mode' => $mkey,
     'flag_key' => $mcfg['flag'],
     'field_key' => $mcfg['field'],
     'label' => $mcfg['label'],
     'package_bound' => false,
     'selection_behavior' => 'extra_option',
     'allocation' => $mcfg['allocation'],
     'options' => $m_items,
    ];
   }
  }
  $stay_word = ($has_cr && !$has_ht) ? 'Cruise' : 'Hotel';
  $first_city_key = !empty($cities) ? (string)array_key_first($cities) : 'cairo';
  $last_city_key = !empty($cities) ? (string)array_key_last($cities) : $first_city_key;
  $road = [];
  if (!empty($pol['road_transfers']['enabled']) && !empty($pol['road_transfers']['auto_qualify_from_itinerary'])) {
   if ($has_arr) {
    $ac = ucfirst($first_city_key);
    $raw_a = self::find_road_transfers_by_city('airport-transfer', $ac) ?: self::find_road_transfers_by_city('private-road-transfer', $ac) ?: self::find_road_transfers_by_city('street-transport', $ac);
    $dir_a = array_values(array_filter($raw_a, static function($o){ $id=(int)($o['transport_id']??0); $sh=(string)($o['route_shape']??get_post_meta($id,'_mad4b_pdf_route_shape_v1',true)); return $sh==='facility_to_hotel' || stripos((string)($o['title']??''),'airport to hotel')!==false; }));
    $gen_a = array_values(array_map(static function($o){ $o['direction_matched']=false; $o['direction_mode']='generic_bidirectional'; return $o; }, array_filter($raw_a, static function($o){ $id=(int)($o['transport_id']??0); $sh=(string)($o['route_shape']??get_post_meta($id,'_mad4b_pdf_route_shape_v1',true)); return $sh==='facility_unspecified'; })));
    $opts = $dir_a ?: ($gen_a ?: [['transport_id'=>0,'title'=>"Private Airport → {$stay_word} Transfer ({$ac})",'type'=>'street-transport','direction_matched'=>false]]);
    $road[] = ['stage_key'=>'road-arrival-airport','label'=>"Arrival Transfer: Airport → {$stay_word} ({$ac})",'badge'=>'Road Transfer','options'=>$opts];
   }
   if ($has_tr && isset($cities['aswan'])) {
    $opts = array_merge(self::find_road_transfers_by_city('railway-station-transfer','aswan'), self::find_road_transfers_by_city('airport-transfer','aswan'));
    if ($opts) $road[] = ['stage_key'=>'road-aswan-transfer','label'=>'Aswan: Station / Airport → Cruise or Hotel','badge'=>'Road Transfer','options'=>array_slice($opts,0,3)];
   }
   if ($has_tr && isset($cities['luxor'])) {
    $opts = array_merge(self::find_road_transfers_by_city('railway-station-transfer','luxor'), self::find_road_transfers_by_city('airport-transfer','luxor'));
    if ($opts) $road[] = ['stage_key'=>'road-luxor-transfer','label'=>'Luxor: Cruise / Hotel → Station or Airport','badge'=>'Road Transfer','options'=>array_slice($opts,0,3)];
   }
   if ($has_dep) {
    $dc = ucfirst($last_city_key);
    $raw_d = self::find_road_transfers_by_city('airport-transfer', $dc) ?: self::find_road_transfers_by_city('private-road-transfer', $dc) ?: self::find_road_transfers_by_city('street-transport', $dc);
    $dir_d = array_values(array_filter($raw_d, static function($o){ $id=(int)($o['transport_id']??0); $sh=(string)($o['route_shape']??get_post_meta($id,'_mad4b_pdf_route_shape_v1',true)); return $sh==='hotel_to_facility' || stripos((string)($o['title']??''),'hotel to airport')!==false; }));
    $gen_d = array_values(array_map(static function($o){ $o['direction_matched']=false; $o['direction_mode']='generic_bidirectional'; return $o; }, array_filter($raw_d, static function($o){ $id=(int)($o['transport_id']??0); $sh=(string)($o['route_shape']??get_post_meta($id,'_mad4b_pdf_route_shape_v1',true)); return $sh==='facility_unspecified'; })));
    $opts = $dir_d ?: ($gen_d ?: [['transport_id'=>0,'title'=>"Private {$stay_word} → Airport Transfer ({$dc})",'type'=>'street-transport','direction_matched'=>false]]);
    $road[] = ['stage_key'=>'road-departure-airport','label'=>"Departure Transfer: {$stay_word} → Airport ({$dc})",'badge'=>'Road Transfer','options'=>$opts];
   }
  }
  $opt_svcs = [];
  if (!empty($pol['operational_services']['enabled'])) {
   $smap = (array)($pol['operational_services']['service_map'] ?? []);
   foreach ([['c'=>$has_arr,'k'=>'arrival_airport','f'=>'Airport Meet & Assist'],['c'=>$has_tr,'k'=>'train_station','f'=>'Train Station Assistance'],['c'=>$has_cr,'k'=>'cruise_embark','f'=>'Cruise Embarkation / Disembarkation Support'],['c'=>$has_dep,'k'=>'departure_airport','f'=>'Airport Departure Assistance']] as $tr) {
    if (!$tr['c']) continue;
    $sid=(int)($smap[$tr['k']]??0);$stitle=($sid>0&&get_post_status($sid)==='publish')?html_entity_decode(get_the_title($sid),ENT_QUOTES,'UTF-8'):$tr['f'];$mb=($sid>0)?(string)get_post_meta($sid,'_mad4b_os_charge_basis',true):'';if($mb===''&&$sid>0)$mb=(string)get_post_meta($sid,'_mad4b_os_service_unit',true);$bs=$mb!==''?$mb:'per_group';$mp=($sid>0)?(float)get_post_meta($sid,'_mad4b_os_unit_price_usd',true):0.0;$mc=($sid>0)?(string)get_post_meta($sid,'_mad4b_os_category',true):'';$mu=($sid>0)?strtoupper((string)get_post_meta($sid,'_mad4b_os_currency',true)):'USD';if($mu==='')$mu='USD';$md=($sid>0)?get_post_meta($sid,'_mad4b_os_default_checked',true):'';$dc=($md!=='')?!empty($md):!empty($pol['operational_services']['default_checked']);$dim=get_option(self::DIM_OPTION,[]);$osr=is_array($dim)?($dim['operational_services_rules']??[]):[];$mkp=(!empty($osr['enabled'])&&is_numeric($osr['increase_percent']??null))?max(0.0,(float)$osr['increase_percent']):0.0;$sell=($mp>0)?round($mp*(1+$mkp/100.0),2):0.0;$sx=['per_person'=>'/pp','per_group'=>'/group','per_day'=>'/day','per_hour'=>'/hr','per_service'=>'/svc'][$bs]??'';$pl=($mp>0)?number_format($sell,2).' '.$mu.($sx?' '.$sx:'').' · Cost + '.rtrim(rtrim(number_format($mkp,2,'.',''),'0'),'.').'% markup':'On confirmation';$opt_svcs[]=['key'=>'op_'.$tr['k'],'post_id'=>$sid,'category'=>($mc!==''?$mc:'representative'),'label'=>$stitle,'charge_basis'=>$bs,'cost_usd'=>$mp,'markup_percent'=>$mkp,'price_usd'=>$sell,'currency'=>$mu,'price_label'=>$pl,'cost_state'=>($sid>0?(string)get_post_meta($sid,'_mad4b_os_cost_state',true):'unpriced'),'default_checked'=>$dc];
   }
  }
  if (!empty($pol['entry_visa']['enabled'])) {
   $ts = wp_get_object_terms($tour_id,'tour-types',['fields'=>'slugs']);
   $ts = is_array($ts) ? array_map('strtolower',$ts) : [];
   $elig = array_map('strtolower',(array)($pol['entry_visa']['eligible_tour_types'] ?? []));
   if (empty($elig) || empty($ts) || !empty(array_intersect($ts,$elig))) {
    $vp = (float)($pol['entry_visa']['unit_price_usd'] ?? 25.0);
    $v_pid = 0; $v_lbl = (string)($pol['entry_visa']['label']??'Egypt Entry Visa Assistance (Optional)'); $v_basis = (string)($pol['entry_visa']['charge_basis']??'per_person'); $v_cur = 'USD';
    $v_posts = get_posts(['post_type'=>'travel-visa','post_status'=>'publish','numberposts'=>1,'tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[665]]]]);
    if (!empty($v_posts)) {
     $v_pid = (int)$v_posts[0]->ID;
     $v_lbl = html_entity_decode((string)$v_posts[0]->post_title, ENT_QUOTES, 'UTF-8');
     $mvp = get_post_meta($v_pid, '_mad4b_visa_unit_price_usd', true);
     if ($mvp !== '') $vp = (float)$mvp;
     $mvb = (string)get_post_meta($v_pid, '_mad4b_visa_charge_basis', true);
     if ($mvb !== '') $v_basis = $mvb;
     $mvc = strtoupper((string)get_post_meta($v_pid, '_mad4b_visa_currency', true));
     if ($mvc !== '') $v_cur = $mvc;
    }
    $opt_svcs[] = ['key'=>'entry_visa','post_id'=>$v_pid,'category'=>'visa','label'=>$v_lbl,'charge_basis'=>$v_basis,'cost_usd'=>$vp,'markup_percent'=>0.0,'price_usd'=>$vp,'currency'=>$v_cur,'price_label'=>($vp>0?number_format($vp,2).' '.$v_cur.' /pp · Indicative':'On confirmation'),'default_checked'=>!empty($pol['entry_visa']['default_checked'])];
   }
  }
  $tier_slug = 'silver';
  if ($pkg_term_id > 0) {
   $pt = get_term($pkg_term_id, 'package_levels');
   if ($pt && !is_wp_error($pt)) {
    $sl = strtolower(str_replace('-package', '', (string)$pt->slug));
    if (in_array($sl, ['silver','gold','platinum','diamond'], true)) $tier_slug = $sl;
   }
  }
  $inc_raw = get_post_meta($tour_id, 'includes', true);
  $inc_txt = strtolower(is_array($inc_raw) ? wp_json_encode($inc_raw) : (string)$inc_raw);
  $exc_raw = get_post_meta($tour_id, 'excludes', true);
  $exc_txt = strtolower(is_array($exc_raw) ? wp_json_encode($exc_raw) : (string)$exc_raw);
  $res_cfg = is_array($pol['inclusion_resolution'] ?? null) ? $pol['inclusion_resolution'] : [];
  $tour_mode_override = strtolower(trim((string)get_post_meta($tour_id, '_mad4b_inclusion_policy_mode_v1', true)));
  $policy_mode = in_array($tour_mode_override, ['tour_context_first', 'package_profile_weighted'], true)
   ? $tour_mode_override
   : (in_array(($res_cfg['mode'] ?? ''), ['tour_context_first', 'package_profile_weighted'], true) ? (string)$res_cfg['mode'] : 'tour_context_first');
  $default_weights = ($policy_mode === 'package_profile_weighted')
   ? ['profile' => 0.65, 'itinerary' => 0.25, 'meta' => 0.10]
   : ['profile' => 0.25, 'itinerary' => 0.65, 'meta' => 0.10];
  $cfg_weights = is_array($res_cfg['weights'] ?? null) ? $res_cfg['weights'] : [];
  $tour_weights = get_post_meta($tour_id, '_mad4b_inclusion_weights_v1', true);
  $tour_weights = is_array($tour_weights) ? $tour_weights : [];
  $raw_w = [
   'profile'   => isset($tour_weights['profile']) ? max(0.0, (float)$tour_weights['profile']) : (isset($cfg_weights['profile']) ? max(0.0, (float)$cfg_weights['profile']) : $default_weights['profile']),
   'itinerary' => isset($tour_weights['itinerary']) ? max(0.0, (float)$tour_weights['itinerary']) : (isset($cfg_weights['itinerary']) ? max(0.0, (float)$cfg_weights['itinerary']) : $default_weights['itinerary']),
   'meta'      => isset($tour_weights['meta']) ? max(0.0, (float)$tour_weights['meta']) : (isset($cfg_weights['meta']) ? max(0.0, (float)$cfg_weights['meta']) : $default_weights['meta']),
  ];
  $w_sum = $raw_w['profile'] + $raw_w['itinerary'] + $raw_w['meta'];
  if ($w_sum <= 0.0) { $raw_w = $default_weights; $w_sum = 1.0; }
  $weights_used = [
   'profile'   => round($raw_w['profile'] / $w_sum, 4),
   'itinerary' => round($raw_w['itinerary'] / $w_sum, 4),
   'meta'      => round($raw_w['meta'] / $w_sum, 4),
  ];
  $hard_override_excludes = array_key_exists('hard_override_excludes', $res_cfg)
   ? !empty($res_cfg['hard_override_excludes'])
   : ($policy_mode === 'tour_context_first');
  $tier_map = (array)($pol['tier_inclusions'][$tier_slug] ?? []);
  $pkg_term_rules = ($pkg_term_id > 0) ? get_term_meta($pkg_term_id, 'mad4b_package_service_rules_v1', true) : [];
  $pkg_term_rules = is_array($pkg_term_rules) ? $pkg_term_rules : [];
  $service_patterns = [
   'entry_visa'           => '/\bvisa\b|entry visa/',
   'op_arrival_airport'   => '/meet\s*(&|and)\s*(?:assist|greet)|airport representative|arrival\s+(?:meet|assist|greet)/',
   'op_departure_airport' => '/departure\s+(?:meet|assist|greet)|airport\s+departure|meet\s*(&|and)\s*(?:assist|greet)/',
   'op_train_station'     => '/train\s+station\s+(?:meet|assist)|railway\s+station\s+assist/',
   'op_cruise_embark'     => '/embarkation|disembarkation|cruise\s+(?:check[- ]?in|assist)/',
  ];
  $final_svcs = [];
  foreach ($opt_svcs as $sv) {
   $sk = (string)$sv['key'];
   $profile_mode = (string)($tier_map[$sk] ?? 'optional');
   $profile_src = 'package_tier:' . $tier_slug;
   if (isset($pkg_term_rules[$sk]) && in_array($pkg_term_rules[$sk], ['optional', 'included', 'hidden'], true)) {
    $profile_mode = (string)$pkg_term_rules[$sk];
    $profile_src = 'package_level_term_meta:' . $pkg_term_id . ':' . $tier_slug;
   }
   $pat = $service_patterns[$sk] ?? '';
   $is_inc_hit = ($pat !== '' && $inc_txt !== '' && preg_match($pat, $inc_txt));
   $is_exc_hit = ($pat !== '' && $exc_txt !== '' && preg_match($pat, $exc_txt));
   $itin_mode = $is_exc_hit ? 'hidden' : ($is_inc_hit ? 'included' : 'optional');
   $meta_mode = !empty($sv['default_checked']) ? 'included' : 'optional';
   $scores = ['included' => 0.0, 'optional' => 0.0, 'hidden' => 0.0];
   if (isset($scores[$profile_mode])) $scores[$profile_mode] += $weights_used['profile'];
   if (isset($scores[$itin_mode]))    $scores[$itin_mode]    += $weights_used['itinerary'];
   if (isset($scores[$meta_mode]))    $scores[$meta_mode]    += $weights_used['meta'];
   $scores = [
    'included' => round($scores['included'], 4),
    'optional' => round($scores['optional'], 4),
    'hidden'   => round($scores['hidden'], 4),
   ];
   $resolved_by = 'profile';
   if ($policy_mode === 'package_profile_weighted') {
    if ($hard_override_excludes && $is_exc_hit) {
     $mode = 'hidden';
     $source = 'itinerary_excludes';
     $resolved_by = 'hard_override_exclude';
    } else {
     $best_mode = $profile_mode;
     $best_score = $scores[$profile_mode] ?? -1.0;
     foreach (['included', 'optional', 'hidden'] as $cand) {
      if ($scores[$cand] > $best_score + 0.0001) {
       $best_score = $scores[$cand];
       $best_mode = $cand;
      }
     }
     $mode = $best_mode;
     $source = 'weighted_resolution:package_profile_weighted:' . $profile_src;
     $resolved_by = ($mode === $profile_mode) ? 'profile' : (($mode === $itin_mode) ? 'itinerary' : 'weighted');
    }
   } else {
    $mode = $profile_mode;
    $source = $profile_src;
    if ($is_exc_hit) {
     $mode = 'hidden';
     $source = 'itinerary_excludes';
     $resolved_by = 'hard_override_exclude';
    } elseif ($is_inc_hit) {
     $mode = 'included';
     $source = 'itinerary_includes';
     $resolved_by = 'itinerary';
    }
   }
   if ($mode === 'hidden') continue;
   $sv['inclusion_mode'] = $mode;
   $sv['inclusion_source'] = $source;
   $sv['policy_mode'] = $policy_mode;
   $sv['weights_used'] = $weights_used;
   $sv['score_breakdown'] = $scores;
   $sv['resolved_by'] = $resolved_by;
   if ($mode === 'included') {
    $sv['default_checked'] = true;
    $sv['locked'] = true;
    $sv['price_usd'] = 0.0;
    $sv['price_label'] = 'Included in ' . ucfirst($tier_slug);
   } else {
    $sv['locked'] = false;
   }
   $final_svcs[] = $sv;
  }
  // Dedup/precedence guard: mark optional_transport_modes items that already exist in resolved road_transfer_stages
  $pkg_bound_tids = [];
  foreach ($road as $rs) {
   foreach ((array)($rs['options'] ?? []) as $ro) {
    $rtid = (int)($ro['transport_id'] ?? 0);
    if ($rtid > 0) $pkg_bound_tids[$rtid] = true;
   }
  }
  $overlapping_opt_ids = [];
  $free_opt_count = 0;
  foreach ($opt_transport_modes as $mk => &$mdata) {
   foreach ($mdata['options'] as &$mo) {
    $moid = (int)($mo['transport_id'] ?? 0);
    if ($moid > 0 && isset($pkg_bound_tids[$moid])) {
     $mo['overlaps_package_transfer'] = true;
     $mo['effective_mode'] = 'included_in_package';
     $mo['selection_behavior'] = 'locked_by_package';
     $overlapping_opt_ids[$moid] = $moid;
    } else {
     $mo['overlaps_package_transfer'] = false;
     $mo['effective_mode'] = 'optional_extra';
     $mo['selection_behavior'] = 'extra_option';
     $free_opt_count++;
    }
   }
   unset($mo);
  }
  unset($mdata);
  $dedup_summary = [
   'package_bound_ids' => array_keys($pkg_bound_tids),
   'overlapping_optional_ids' => array_values($overlapping_opt_ids),
   'free_optional_count' => $free_opt_count,
  ];
  return ['tour_id'=>$tour_id,'pkg_term_id'=>$pkg_term_id,'tier'=>$tier_slug,'inclusion_policy_mode'=>$policy_mode,'inclusion_weights'=>$weights_used,'hard_override_excludes'=>$hard_override_excludes,'itinerary_days'=>count($days),'signals'=>['arrival'=>$has_arr,'departure'=>$has_dep,'train'=>$has_tr,'cruise'=>$has_cr,'hotel'=>$has_ht,'cities'=>array_keys($cities)],'road_transfer_stages'=>$road,'optional_transport_modes'=>$opt_transport_modes,'transport_dedup_summary'=>$dedup_summary,'optional_services'=>$final_svcs];
 }

 public static function parity_check(): array {
  $matrix = [
   ['domain'=>'status',               'rest'=>'/ops/status',                 'mcp'=>'mad4b_ops_status',                   'wpcli'=>'wp mad4b-ops status',                 'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'alerts',               'rest'=>'/ops/alerts',                 'mcp'=>'mad4b_ops_alerts',                   'wpcli'=>'wp mad4b-ops alerts',                 'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'formulas',             'rest'=>'/ops/formulas',               'mcp'=>'mad4b_ops_get_formulas',             'wpcli'=>'wp mad4b-ops formulas',               'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'package_rules',        'rest'=>'/ops/package-rules',          'mcp'=>'mad4b_ops_get_package_rules',        'wpcli'=>'wp mad4b-ops package-rules list',     'admin_ui'=>'package_levels edit'],
   ['domain'=>'property_unit_markup', 'rest'=>'/ops/property-unit-markup',   'mcp'=>'mad4b_ops_get_property_unit_markup', 'wpcli'=>'wp mad4b-ops property-unit-markup',   'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'transport_policy',     'rest'=>'/ops/transport-tier-policy',  'mcp'=>'mad4b_ops_get_transport_tier_policy','wpcli'=>'wp mad4b-ops transport-policy',       'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'itinerary_overnight',  'rest'=>'/ops/itinerary-overnight/status','mcp'=>'mad4b_ops_itinerary_overnight_status','wpcli'=>'wp mad4b-ops itinerary-overnight status','admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'hotel_alternatives',   'rest'=>'/ops/hotel-alternatives',     'mcp'=>'mad4b_ops_hotel_alternatives',       'wpcli'=>'wp mad4b-ops hotel-alternatives',     'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'media_specs_audit',    'rest'=>'/ops/media-specs-audit',      'mcp'=>'mad4b_ops_media_specs_audit',        'wpcli'=>'wp mad4b-ops media-specs-audit',      'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'optional_services_policy','rest'=>'/ops/optional-services-policy','mcp'=>'mad4b_ops_get_optional_services_policy','wpcli'=>'wp mad4b-ops optional-services-policy','admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'tour_context_services', 'rest'=>'/ops/tour-context-services',   'mcp'=>'mad4b_ops_list_tour_context_services', 'wpcli'=>'wp mad4b-ops tour-context-services',   'admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'operational_services_audit','rest'=>'/ops/operational-services-audit','mcp'=>'mad4b_ops_operational_services_audit','wpcli'=>'wp mad4b-ops operational-services-audit','admin_ui'=>'mad4b-pricing-formulas'],
   ['domain'=>'parity_check',         'rest'=>'/ops/parity-check',           'mcp'=>'mad4b_ops_parity_check',             'wpcli'=>'wp mad4b-ops parity-check',           'admin_ui'=>'mad4b-pricing-formulas'],
  ];
  $routes = function_exists('rest_get_server') ? rest_get_server()->get_routes() : [];
  $mcp = apply_filters('mad4b_pricing_ops_mcp_tools', []);
  $mcp_names = [];
  foreach ((array)$mcp as $t) { if (!empty($t['name'])) $mcp_names[$t['name']] = true; }
  $cli_src = '';
  if (method_exists(self::class, 'cli')) {
   $rf = new ReflectionMethod(self::class, 'cli');
   $fl = @file($rf->getFileName());
   if (is_array($fl)) { $cli_src = implode('', array_slice($fl, $rf->getStartLine() - 1, $rf->getEndLine() - $rf->getStartLine() + 1)); }
  }
  $has_admin_page = method_exists(self::class, 'render_admin_page');
  $has_pkg_tax = function_exists('taxonomy_exists') ? taxonomy_exists('package_levels') : false;
  $full = 0;
  foreach ($matrix as &$row) {
   $rk = '/' . self::REST_NS . $row['rest'];
   $row['rest_ok'] = isset($routes[$rk]);
   $row['mcp_ok'] = isset($mcp_names[$row['mcp']]);
   $parts = preg_split('/\s+/', trim($row['wpcli']));
   $sub = $parts[2] ?? '';
   $row['wpcli_ok'] = ($cli_src !== '' && $sub !== '' && strpos($cli_src, "\$s==='{$sub}'") !== false);
   $row['admin_ui_ok'] = ($row['admin_ui'] === 'package_levels edit') ? $has_pkg_tax : $has_admin_page;
   if ($row['rest_ok'] && $row['mcp_ok'] && $row['wpcli_ok'] && $row['admin_ui_ok']) $full++;
  }
  unset($row);
  return ['domains_total'=>count($matrix),'domains_full_parity'=>$full,'mcp_tools_total'=>count($mcp),'matrix'=>$matrix];
 }

 public static function hotel_alternatives_public(int $tour_id, int $rate_id, int $adults = 2, string $currency = 'USD'): array {
  $cur = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD';
  if ($rate_id < 1 || get_post_type($rate_id) !== 'tour-rates') return ['status'=>'invalid_rate','items'=>[]];
  $raw = get_post_meta($rate_id, 'related_properties_id', true);
  $arr = is_array($raw) ? $raw : (is_string($raw) && $raw !== '' ? (array)(maybe_unserialize($raw) ?: explode(',', $raw)) : []);
  $ids = array_values(array_unique(array_filter(array_map('intval', $arr), static fn($i):bool => $i > 0)));
  $owner = (int)get_post_meta($rate_id,'related_tour_id',true);
  $dynamic = function_exists('MAD4B\\CruisePreferences\\dynamic_source') && \MAD4B\CruisePreferences\dynamic_source($owner)
      && (string)get_post_meta($rate_id,'has_multiple_accommodation_stages',true)!=='1';
  if ($dynamic) {
   if ($owner !== $tour_id) return ['status'=>'invalid_rate','items'=>[]];
   $eligible = \MAD4B\CruisePreferences\candidates($owner,$rate_id,$ids);
   // Keep the existing comparison baseline only while it is eligible.
   $ids = array_values(array_unique(array_merge(array_intersect($ids,$eligible),$eligible)));
  }
  if (!$ids) return ['status'=>'ok','currency'=>$cur,'fx_usd_to_target'=>1.0,'items'=>[]];
  $convert = static function($from) use ($cur) {
   if ($from === $cur) return 1.0;
   $value = function_exists('pricing_public_fx_rate') ? (float)pricing_public_fx_rate($from,$cur) : 0.0;
   return is_finite($value) && $value > 0 ? $value : 0.0;
  };
  $fx = $convert('USD');
  $base_id = $ids[0];
  $base_fx = $convert(strtoupper((string)get_post_meta($base_id,'property_cost_currency',true)) ?: 'USD');
  $base_dbl = (float)get_post_meta($base_id, 'property_double_cost', true);
  $min_converted = null;
  foreach ($ids as $cand_id) {
   if (get_post_type($cand_id) !== 'properties' || get_post_status($cand_id) !== 'publish') continue;
   $cd = (float)get_post_meta($cand_id, 'property_double_cost', true);
   $cfx = $convert(strtoupper((string)get_post_meta($cand_id,'property_cost_currency',true)) ?: 'USD');
   if ($cd > 0 && $cfx > 0) {
    $val = $cd * $cfx;
    if ($min_converted === null || $val < $min_converted) {
     $min_converted = $val;
     $base_id = $cand_id;
     $base_dbl = $cd;
     $base_fx = $cfx;
    }
   }
  }
  $markup = 1.2; // fallback matches 20% dynamic dimension baseline when engine unavailable
  $nights = 1;
  $plan = $tour_id > 0 ? get_post_meta($tour_id, '_mad4b_package_accommodation_source_plan_v1', true) : [];
  $rate_stay_stages = [];
  if (!is_array($plan) || empty($plan['stages'])) {
   $rs_raw = get_post_meta($rate_id, '_booking_experience_stay_stages_v1', true);
   if (is_string($rs_raw) && $rs_raw !== '') {
    $rs_dec = json_decode($rs_raw, true);
    $rate_stay_stages = is_array($rs_dec) ? $rs_dec : (is_array(maybe_unserialize($rs_raw)) ? maybe_unserialize($rs_raw) : []);
   } elseif (is_array($rs_raw)) {
    $rate_stay_stages = $rs_raw;
   }
  }
  if (is_array($plan) && !empty($plan['stages'][0]['nights'])) {
   $nights = max(1, (int)$plan['stages'][0]['nights']);
  } elseif (!empty($rate_stay_stages[0]['nights'])) {
   $nights = max(1, (int)$rate_stay_stages[0]['nights']);
  }
  $items = [];
  foreach ($ids as $idx => $pid) {
   if (get_post_type($pid) !== 'properties' || get_post_status($pid) !== 'publish') continue;
   $ptypes = wp_get_object_terms($pid, 'property-types', ['fields'=>'slugs']);
   $pt_arr = is_wp_error($ptypes) ? [] : array_map('strtolower', (array)$ptypes);
   $is_cruise = (bool)array_intersect($pt_arr, ['cruise','nile-cruise','dahabiya','boat','vessel']);
   $stars = wp_get_object_terms($pid, 'stars', ['fields'=>'names']);
   $star_label = (!is_wp_error($stars) && !empty($stars)) ? (string)$stars[0] : '';
   $s_cost = (float)get_post_meta($pid, 'property_single_cost', true);
   $d_cost = (float)get_post_meta($pid, 'property_double_cost', true);
   $t_cost = (float)get_post_meta($pid, 'property_triple_cost', true);
   $has_cost = ($s_cost > 0 || $d_cost > 0 || $t_cost > 0);
   $pcur = strtoupper((string)get_post_meta($pid, 'property_cost_currency', true)) ?: 'USD';
   $pfx = $convert($pcur);
   $pm_info = self::resolve_property_and_unit_markup($pid, $is_cruise ? 'cabin' : 'room', 0, $markup);
   $p_markup = (float)$pm_info['factor'];
   $units = [];
   foreach (['single'=>[$s_cost,'Single'],'double'=>[$d_cost,'Double'],'triple'=>[$t_cost,'Triple']] as $uk => [$uc, $ul]) {
    if ($uc <= 0 || !$pfx) continue;
    $amt = round($uc * $p_markup * $pfx, 2);
    $units[] = ['occupancy'=>$uk,'label'=>$ul.' '.($is_cruise?'Cabin':'Room'),'unit_kind'=>($is_cruise?'cabin':'room'),'markup_pct'=>$pm_info['increase_percent'],'markup_source'=>$pm_info['source'],'amount'=>$amt,'currency'=>$cur];
   }
   $meals = [];
   $seasonal = get_post_meta($pid, 'property_seasonal_costs', true);
   if (is_array($seasonal)) {
    foreach ($seasonal as $sr) {
     $bt = trim((string)($sr['board_type'] ?? ''));
     if ($bt !== '') $meals[$bt] = ucwords(str_replace(['-','_'], ' ', $bt));
    }
   }
   $delta = null;
   if ($pid === $base_id && $base_dbl > 0) {
    $delta = 0.0;
   } elseif ($has_cost && $base_dbl > 0 && $d_cost > 0 && $pfx && $base_fx) {
    $delta = round(($d_cost * $pfx - $base_dbl * $base_fx) * $markup * $nights * $adults, 2);
   }
   $items[] = [
    'property_id'=>$pid,
    'name'=>get_the_title($pid),
    'is_base'=>($pid === $base_id),
    'category'=>$is_cruise?'cruise':'hotel',
    'unit_group_label'=>$is_cruise?'Cabins':'Rooms',
    'unit_group_label_ar'=>$is_cruise?'الكبائن':'الغرف',
    'stars'=>$star_label,
    'cost_available'=>$has_cost,
    'delta_selling'=>$delta,
    'is_lowest'=>($delta !== null && abs($delta) < 0.005),
    'delta_basis'=>'lowest_double_estimate',
    'delta_scope'=>'group_total_estimate',
    'delta_nights'=>$nights,
    'delta_adults'=>$adults,
    'checkout_ready'=>false,
    'currency'=>$cur,
    'units'=>$units,
    'meals'=>array_values($meals),
   ];
  }
    $stages_out = [];
  $cruise_raw = get_post_meta($rate_id, '_mad4b_cruise_stage_property_ids_v1', true);
  $cruise_arr = is_array($cruise_raw) ? $cruise_raw : (is_string($cruise_raw) && $cruise_raw !== '' ? (array)(maybe_unserialize($cruise_raw) ?: explode(',', $cruise_raw)) : []);
  $cruise_ids = array_values(array_unique(array_filter(array_map('intval', $cruise_arr), static fn($i):bool => $i > 0)));
  if ($dynamic) $cruise_ids = $ids;
  $pkg_tid = (string)get_post_meta($rate_id, 'related_package_term_id', true);
  if (is_array($plan) && !empty($plan['stages'])) {
   foreach ($plan['stages'] as $st) {
    $kind = (string)($st['lodging_kind'] ?? 'hotel');
    $dest = ucwords(str_replace(['-','_'], ' ', (string)($st['destination_key'] ?? '')));
    $snights = max(1, (int)($st['nights'] ?? 1));
    $board = strtoupper((string)($st['board'] ?? ''));
    $s_props = [];
    if ($kind === 'cruise') {
     foreach ($cruise_ids as $cpid) {
      if (get_post_type($cpid) !== 'properties' || get_post_status($cpid) !== 'publish') continue;
      $cstars = wp_get_object_terms($cpid, 'stars', ['fields'=>'names']);
      $cstar = (!is_wp_error($cstars) && !empty($cstars)) ? (string)$cstars[0] : '';
      $cs = (float)get_post_meta($cpid, 'property_single_cost', true);
      $cd = (float)get_post_meta($cpid, 'property_double_cost', true);
      $ct = (float)get_post_meta($cpid, 'property_triple_cost', true);
      $s_props[] = [
       'property_id' => $cpid,
       'name' => get_the_title($cpid),
       'category' => 'cruise',
       'unit_group_label' => 'Cabins',
       'stars' => $cstar,
       'cost_available' => ($cs > 0 || $cd > 0 || $ct > 0),
       'delta_selling' => null,
      ];
     }
    } elseif ($kind === 'hotel') {
     $tier_ids = (!empty($st['hotel_alternatives_or_by_tier'][$pkg_tid]) && is_array($st['hotel_alternatives_or_by_tier'][$pkg_tid]))
      ? array_map('intval', $st['hotel_alternatives_or_by_tier'][$pkg_tid])
      : $ids;
     foreach ($tier_ids as $hpid) {
      if (get_post_type($hpid) !== 'properties' || get_post_status($hpid) !== 'publish') continue;
      $s_props[] = ['property_id' => $hpid, 'name' => get_the_title($hpid), 'category' => 'hotel'];
     }
    }
    $stages_out[] = [
     'stage_key' => (string)($st['stage_key'] ?? ''),
     'lodging_kind' => $kind,
     'destination' => $dest,
     'nights' => $snights,
     'board' => $board,
     'properties' => $s_props,
    ];
   }
  }
  if (empty($stages_out) && !empty($rate_stay_stages)) {
   foreach ($rate_stay_stages as $rst) {
    if (!is_array($rst)) continue;
    $rkey = (string)($rst['key'] ?? 'stage');
    $rlbl = (string)($rst['label'] ?? '');
    $is_cruise_st = (bool)preg_match('/cruise|dahab|boat|vessel/i', $rkey . ' ' . $rlbl);
    $rkind = $is_cruise_st ? 'cruise' : 'hotel';
    $rnights = max(1, (int)($rst['nights'] ?? $nights));
    $rboard = '';
    if (preg_match('/\(([A-Z]{2,3})\)/i', $rlbl, $bm)) {
     $rboard = strtoupper($bm[1]);
    }
    $rdest = $is_cruise_st ? 'Nile Cruise' : trim((string)preg_replace('/\s*[·•-].*$/u', '', $rlbl));
    $rprops = array_values(array_unique(array_filter(array_map('intval', (array)($rst['properties'] ?? [])))));
    if (empty($rprops)) {
     $rprops = $is_cruise_st ? ($cruise_ids ?: $ids) : $ids;
    }
    $s_props = [];
    foreach ($rprops as $rpid) {
     if (get_post_type($rpid) !== 'properties' || get_post_status($rpid) !== 'publish') continue;
     $rstars = wp_get_object_terms($rpid, 'stars', ['fields'=>'names']);
     $rstar = (!is_wp_error($rstars) && !empty($rstars)) ? (string)$rstars[0] : '';
     $rcs = (float)get_post_meta($rpid, 'property_single_cost', true);
     $rcd = (float)get_post_meta($rpid, 'property_double_cost', true);
     $rct = (float)get_post_meta($rpid, 'property_triple_cost', true);
     $s_props[] = [
      'property_id' => $rpid,
      'name' => get_the_title($rpid),
      'category' => $rkind,
      'unit_group_label' => $is_cruise_st ? 'Cabins' : 'Rooms',
      'stars' => $rstar,
      'cost_available' => ($rcs > 0 || $rcd > 0 || $rct > 0),
      'delta_selling' => null,
     ];
    }
    if (!empty($s_props)) {
     $stages_out[] = [
      'stage_key' => $rkey,
      'lodging_kind' => $rkind,
      'destination' => $rdest,
      'nights' => $rnights,
      'board' => $rboard,
      'properties' => $s_props,
     ];
    }
   }
  }
  return ['status'=>'ok','tour_id'=>$tour_id,'rate_id'=>$rate_id,'currency'=>$cur,'fx_usd_to_target'=>$fx,'nights'=>$nights,'adults'=>$adults,'items'=>$items,'stages'=>$stages_out];
 }

 public static function get_formulas(): array {
  $def=['schema'=>'mad4b.pricing-formula-config.v1','hotel_delta_tax_mode'=>'pre_tax','hotel_delta_nights_mode'=>'first_stage','hotel_delta_markup_source'=>'dynamic_dimension','hotel_delta_custom_markup_percent'=>20.0,'hotel_delta_include_base_zero'=>true,'tour_rate_pricing_mode'=>'manual','property_cost_resolution_chain'=>['units_rooms_cabins','seasonal_costs','native_base_meta_cost']];
  $cur=get_option(self::FORMULA_OPT,[]);
  return is_array($cur)?array_merge($def,$cur):$def;
 }
 public static function save_formulas(array $in): array {
  $c=self::get_formulas();
  foreach(['hotel_delta_tax_mode'=>['pre_tax','post_tax'],'hotel_delta_nights_mode'=>['first_stage','sum_matching_city_stages','explicit'],'hotel_delta_markup_source'=>['dynamic_dimension','custom_percent'],'tour_rate_pricing_mode'=>['manual','auto_components']] as $k=>$ok){
   if(isset($in[$k])&&in_array($in[$k],$ok,true))$c[$k]=$in[$k];
  }
  if(isset($in['hotel_delta_custom_markup_percent'])&&is_numeric($in['hotel_delta_custom_markup_percent']))$c['hotel_delta_custom_markup_percent']=max(0.0,min(300.0,(float)$in['hotel_delta_custom_markup_percent']));
  if(isset($in['property_cost_resolution_chain'])&&is_array($in['property_cost_resolution_chain'])&&$in['property_cost_resolution_chain'])$c['property_cost_resolution_chain']=array_values($in['property_cost_resolution_chain']);
  update_option(self::FORMULA_OPT,$c,false);
  return $c;
 }
 public static function resolve_property_cost_smart(int $pid,string $occ='double',string $season=''): array {
  $occ=in_array($occ,['single','double','triple'],true)?$occ:'double';
  $cur=strtoupper((string)get_post_meta($pid,'property_cost_currency',true))?:'USD';
  $u=get_post_meta($pid,'property_room_units',true);
  if(is_array($u)&&$u){foreach($u as $r){$a=(float)($r[$occ.'_cost']??($r['cost']??0));if($a>0)return['available'=>true,'property_id'=>$pid,'tier_used'=>'units_rooms_cabins','amount'=>$a,'currency'=>$cur,'occupancy'=>$occ,'fallback_applied'=>false];}}
  $s=get_post_meta($pid,'property_seasonal_costs',true);
  if(is_array($s)&&$s){foreach($s as $r){if($season!==''&&strtolower((string)($r['season_key']??''))!==strtolower($season))continue;$a=(float)($r[$occ.'_cost']??($r[$occ]??0));if($a>0)return['available'=>true,'property_id'=>$pid,'tier_used'=>'seasonal_costs','season_key'=>(string)($r['season_key']??''),'board_type'=>(string)($r['board_type']??''),'amount'=>$a,'currency'=>strtoupper((string)($r['currency']??$cur))?:$cur,'occupancy'=>$occ,'fallback_applied'=>true];}}
  $b=(float)get_post_meta($pid,'property_'.$occ.'_cost',true);if($b<=0)$b=(float)get_post_meta($pid,'property_start_cost',true);
  if($b>0)return['available'=>true,'property_id'=>$pid,'tier_used'=>'native_base_meta_cost','amount'=>$b,'currency'=>$cur,'occupancy'=>$occ,'fallback_applied'=>true];
  return['available'=>false,'property_id'=>$pid,'tier_used'=>null,'amount'=>null,'currency'=>$cur,'occupancy'=>$occ,'fallback_applied'=>false];
 }
 public static function preview_or_apply_rate_auto_components(int $rid,string $mode='',bool $apply=false): array|WP_Error {
  if($rid<1||get_post_type($rid)!=='tour-rates')return new WP_Error('invalid_rate_id','Invalid rate ID',['status'=>422]);
  if($mode!==''&&in_array($mode,['inherit','manual','auto_components'],true))update_post_meta($rid,'_mad4b_tour_rate_pricing_mode_v1',$mode);
  $ovr=(string)get_post_meta($rid,'_mad4b_tour_rate_pricing_mode_v1',true)?:'inherit';
  $f=self::get_formulas();$eff=$ovr==='inherit'?(string)$f['tour_rate_pricing_mode']:$ovr;
  $tid=(int)get_post_meta($rid,'related_tour_id',true);$props=(array)get_post_meta($rid,'related_properties_id',true);$bpid=(int)($props[0]??0);
  $plan=$tid>0?get_post_meta($tid,'_mad4b_package_accommodation_source_plan_v1',true):[];$un=0;
  foreach((array)($plan['stages']??[]) as $st)if(($st['price_status']??'')==='unpriced')$un++;
  return['rate_id'=>$rid,'tour_id'=>$tid,'override'=>$ovr,'effective_mode'=>$eff,'current_prices'=>['single'=>(float)get_post_meta($rid,'single_price',true),'double'=>(float)get_post_meta($rid,'double_price',true),'triple'=>(float)get_post_meta($rid,'triple_price',true)],'base_property_cost'=>$bpid>0?self::resolve_property_cost_smart($bpid,'double'):null,'cruise_stage_property_ids'=>get_post_meta($rid,'_mad4b_cruise_stage_property_ids_v1',true)?:[],'unpriced_stages_count'=>$un,'applied'=>false,'apply_blocked_reason'=>($apply&&$eff==='auto_components'&&$un>0)?'incomplete_component_costs':null];
 }
 public static function register_admin_page(): void {add_submenu_page('edit.php?post_type=tours-and-activities','Pricing Formulas','Pricing Formulas','manage_options','mad4b-pricing-formulas',[self::class,'render_admin_page']);}
 public static function render_admin_page(): void {
  if(!current_user_can('manage_options'))return;
  if($_SERVER['REQUEST_METHOD']==='POST'&&check_admin_referer('mad4b_formulas_save')){$et=isset($_POST['mad4b_elig_types'])&&is_array($_POST['mad4b_elig_types'])?array_values(array_map('sanitize_key',wp_unslash($_POST['mad4b_elig_types']))):[];$fc=get_option(self::FORMULA_OPT,[]);$fc['overnight_eligible_tour_types']=$et;update_option(self::FORMULA_OPT,$fc,false);self::save_formulas(['hotel_delta_tax_mode'=>sanitize_key($_POST['hotel_delta_tax_mode']??'pre_tax'),'hotel_delta_nights_mode'=>sanitize_key($_POST['hotel_delta_nights_mode']??'first_stage'),'hotel_delta_markup_source'=>sanitize_key($_POST['hotel_delta_markup_source']??'dynamic_dimension'),'hotel_delta_custom_markup_percent'=>(float)($_POST['hotel_delta_custom_markup_percent']??20),'tour_rate_pricing_mode'=>sanitize_key($_POST['tour_rate_pricing_mode']??'manual')]);$op=get_option(self::OPTIONAL_SERVICES_OPT,[]);if(!is_array($op))$op=[];if(!isset($op['road_transfers'])||!is_array($op['road_transfers']))$op['road_transfers']=[];$sm=sanitize_key($_POST['rt_schedule_availability_mode']??'generalized');$op['road_transfers']['schedule_availability_mode']=in_array($sm,['generalized','strict_taxonomy'],true)?$sm:'generalized';$op['road_transfers']['enforce_schedule_availability']=!empty($_POST['rt_enforce_schedule_availability']);$op['road_transfers']['schedule_empty_treat_as_select_all']=!empty($_POST['rt_schedule_empty_treat_as_select_all']);$op['road_transfers']['enable_governorate_fallback']=!empty($_POST['rt_enable_governorate_fallback']);$op['road_transfers']['governorate_fallback_max_results']=max(1,min(20,(int)($_POST['rt_governorate_fallback_max_results']??3)));$op['activation_gate']=['enforce_is_public'=>!empty($_POST['ag_enforce_is_public']),'is_public_unset_treat_as_allowed'=>!empty($_POST['ag_is_public_unset_treat_as_allowed']),'enforce_availability_status'=>!empty($_POST['ag_enforce_availability_status']),'enforce_slot_inventory'=>!empty($_POST['ag_enforce_slot_inventory']),'require_package_levels_for_properties'=>!empty($_POST['ag_require_package_levels_for_properties']),'require_active_public_destination'=>!empty($_POST['ag_require_active_public_destination']),'require_tour_linked_destination'=>!empty($_POST['ag_require_tour_linked_destination']),'suppress_alerts_outside_active_destinations'=>!empty($_POST['ag_suppress_alerts_outside_active_destinations']),'default_false_when_unpriced'=>!empty($_POST['ag_default_false_when_unpriced']),'inventory_booking_mode'=>in_array(sanitize_key($_POST['ag_inventory_booking_mode']??'simple_on_request'),['simple_on_request','advanced_live_inventory'],true)?sanitize_key($_POST['ag_inventory_booking_mode']):'simple_on_request','allow_pay_in_advance_without_inventory'=>!empty($_POST['ag_allow_pay_in_advance_without_inventory']),'allow_auto_confirm_without_inventory'=>!empty($_POST['ag_allow_auto_confirm_without_inventory'])];update_option(self::OPTIONAL_SERVICES_OPT,$op,false);echo '<div class="notice notice-success"><p>Saved.</p></div>';}
  $f=self::get_formulas();echo '<div class="wrap"><h1>Pricing Formulas &amp; Modes</h1><form method="post">';wp_nonce_field('mad4b_formulas_save');
  echo '<table class="form-table"><tr><th>Tax Mode</th><td><select name="hotel_delta_tax_mode"><option value="pre_tax" '.selected($f['hotel_delta_tax_mode'],'pre_tax',false).'>Pre-tax</option><option value="post_tax" '.selected($f['hotel_delta_tax_mode'],'post_tax',false).'>Post-tax</option></select></td></tr>';
  echo '<tr><th>Nights Mode</th><td><select name="hotel_delta_nights_mode"><option value="first_stage" '.selected($f['hotel_delta_nights_mode'],'first_stage',false).'>First stage</option><option value="sum_matching_city_stages" '.selected($f['hotel_delta_nights_mode'],'sum_matching_city_stages',false).'>Sum matching city stages</option></select></td></tr>';
  echo '<tr><th>Markup Source</th><td><select name="hotel_delta_markup_source"><option value="dynamic_dimension" '.selected($f['hotel_delta_markup_source'],'dynamic_dimension',false).'>Dynamic dimension</option><option value="custom_percent" '.selected($f['hotel_delta_markup_source'],'custom_percent',false).'>Custom %</option></select></td></tr>';
  echo '<tr><th>Custom Markup %</th><td><input type="number" step="0.1" name="hotel_delta_custom_markup_percent" value="'.esc_attr((string)$f['hotel_delta_custom_markup_percent']).'"></td></tr>';
  echo '<tr><th>Tour Rate Mode</th><td><select name="tour_rate_pricing_mode"><option value="manual" '.selected($f['tour_rate_pricing_mode'],'manual',false).'>Manual</option><option value="auto_components" '.selected($f['tour_rate_pricing_mode'],'auto_components',false).'>Auto components</option></select></td></tr>';
  $rtpol=(array)(get_option(self::OPTIONAL_SERVICES_OPT,[])['road_transfers']??[]);$rtm=(string)($rtpol['schedule_availability_mode']??'generalized');$rte=!empty($rtpol['enforce_schedule_availability']);$rta=array_key_exists('schedule_empty_treat_as_select_all',$rtpol)?!empty($rtpol['schedule_empty_treat_as_select_all']):true;$rtg=array_key_exists('enable_governorate_fallback',$rtpol)?!empty($rtpol['enable_governorate_fallback']):true;$rtgm=max(1,(int)($rtpol['governorate_fallback_max_results']??3));echo '<tr><th>Property Fallback</th><td><code>'.esc_html(implode(' -> ',(array)$f['property_cost_resolution_chain'])).'</code></td></tr>';echo '<tr><th colspan="2"><h2 style="margin:14px 0 4px">Road Transfers &amp; Schedule Availability Policy</h2></th></tr>';echo '<tr><th>Schedule Mode</th><td><select name="rt_schedule_availability_mode"><option value="generalized" '.selected($rtm,'generalized',false).'>Generalized (Default / Select All)</option><option value="strict_taxonomy" '.selected($rtm,'strict_taxonomy',false).'>Strict Taxonomy (Advanced: days &amp; day-times)</option></select></td></tr>';echo '<tr><th>Enforce Schedule</th><td><label><input type="checkbox" name="rt_enforce_schedule_availability" value="1" '.checked($rte,true,false).'> Require matching <code>schudle-days-of-weak</code> &amp; <code>day-times</code></label></td></tr>';echo '<tr><th>Empty = Select All</th><td><label><input type="checkbox" name="rt_schedule_empty_treat_as_select_all" value="1" '.checked($rta,true,false).'> Treat empty schedule terms as open (all days / all times)</label></td></tr>';echo '<tr><th>Governorate Fallback</th><td><label><input type="checkbox" name="rt_enable_governorate_fallback" value="1" '.checked($rtg,true,false).'> Enable governorate-level fallback</label> &nbsp; Max: <input type="number" min="1" max="20" name="rt_governorate_fallback_max_results" value="'.esc_attr((string)$rtgm).'" style="width:68px"></td></tr>';$agpol=(array)(get_option(self::OPTIONAL_SERVICES_OPT,[])['activation_gate']??[]);$ag_pub=!empty($agpol['enforce_is_public']);$ag_unset=array_key_exists('is_public_unset_treat_as_allowed',$agpol)?!empty($agpol['is_public_unset_treat_as_allowed']):true;$ag_av=!empty($agpol['enforce_availability_status']);$ag_sl=!empty($agpol['enforce_slot_inventory']);$ag_pl=array_key_exists('require_package_levels_for_properties',$agpol)?!empty($agpol['require_package_levels_for_properties']):true;echo '<tr><th colspan="2"><h2 style="margin:14px 0 4px">Unified Activation Gate Policy (Per-Company)</h2></th></tr>';echo '<tr><th>Enforce is_public</th><td><label><input type="checkbox" name="ag_enforce_is_public" value="1" '.checked($ag_pub,true,false).'> Enforce <code>prop_puplic</code> / <code>trans_is_puplic</code> (normalized)</label> &nbsp; <label><input type="checkbox" name="ag_is_public_unset_treat_as_allowed" value="1" '.checked($ag_unset,true,false).'> Treat unset as allowed (onboarding)</label></td></tr>';echo '<tr><th>Enforce Availability</th><td><label><input type="checkbox" name="ag_enforce_availability_status" value="1" '.checked($ag_av,true,false).'> Enforce <code>unit_available</code> / <code>trans_available_status</code> / <code>avilabile_status</code> &amp; exclude <code>stop_sale=1</code></label></td></tr>';$ag_ibm=(string)($agpol['inventory_booking_mode']??'simple_on_request');$ag_pia=array_key_exists('allow_pay_in_advance_without_inventory',$agpol)?!empty($agpol['allow_pay_in_advance_without_inventory']):true;$ag_cnf=!empty($agpol['allow_auto_confirm_without_inventory']);echo '<tr><th>Inventory Booking Mode</th><td><select name="ag_inventory_booking_mode"><option value="simple_on_request" '.selected($ag_ibm,'simple_on_request',false).'>Simple (Pay in advance allowed, no auto-confirm)</option><option value="advanced_live_inventory" '.selected($ag_ibm,'advanced_live_inventory',false).'>Advanced (Sell strictly from live inventory / allotments)</option></select> &nbsp; <label><input type="checkbox" name="ag_allow_pay_in_advance_without_inventory" value="1" '.checked($ag_pia,true,false).'> Allow pay-in-advance</label> &nbsp; <label><input type="checkbox" name="ag_allow_auto_confirm_without_inventory" value="1" '.checked($ag_cnf,true,false).'> Allow auto-confirm</label></td></tr>';echo '<tr><th>Enforce Slot Inventory</th><td><label><input type="checkbox" name="ag_enforce_slot_inventory" value="1" '.checked($ag_sl,true,false).'> Require live slots (<code>unit_inventory_quantity</code>, <code>has_allotment_inevntory-sold_allotment</code>, <code>allotment_inevntory</code>, <code>_mad4b_slot_inventory_available</code>)</label></td></tr>';echo '<tr><th>Require package_levels</th><td><label><input type="checkbox" name="ag_require_package_levels_for_properties" value="1" '.checked($ag_pl,true,false).'> Require <code>package_levels</code> assignment for properties activation</label></td></tr>';$ag_dest=array_key_exists('require_active_public_destination',$agpol)?!empty($agpol['require_active_public_destination']):true;$ag_td=array_key_exists('require_tour_linked_destination',$agpol)?!empty($agpol['require_tour_linked_destination']):false;$ag_sup=array_key_exists('suppress_alerts_outside_active_destinations',$agpol)?!empty($agpol['suppress_alerts_outside_active_destinations']):true;echo '<tr><th>Destination Dependency</th><td><label><input type="checkbox" name="ag_require_active_public_destination" value="1" '.checked($ag_dest,true,false).'> Require active/public destination</label> &nbsp; <label><input type="checkbox" name="ag_require_tour_linked_destination" value="1" '.checked($ag_td,true,false).'> Require tour-linked destination</label> &nbsp; <label><input type="checkbox" name="ag_suppress_alerts_outside_active_destinations" value="1" '.checked($ag_sup,true,false).'> Suppress alerts outside active destinations</label> &nbsp; <label><input type="checkbox" name="ag_default_false_when_unpriced" value="1" '.checked(!empty($agpol['default_false_when_unpriced']),true,false).'> Force <code>is_public=false</code> when unpriced (otherwise Price on request)</label></td></tr>';echo '</table><p class="submit"><button class="button button-primary">Save</button></p></form>';
  $pum=self::get_property_unit_markup_rules();
  $tp=self::get_transport_tier_policy();
  $pc=self::parity_check();
  $al=self::alerts(60623);
  echo '<hr style="margin:22px 0"><h2>Control Plane Awareness &amp; Parity (' . (int)$pc['domains_full_parity'] . '/' . (int)$pc['domains_total'] . ' Full Parity · ' . (int)$pc['mcp_tools_total'] . ' MCP Tools)</h2>';
  echo '<p><strong>Markup Sequence:</strong> <code>' . esc_html(implode(' → ', (array)$pum['sequence'])) . '</code> · Property Type Rules: <strong>' . (int)$pum['property_type_count'] . '</strong> · Unit Type Rules: <strong>' . (int)$pum['unit_type_count'] . '</strong></p>';
  echo '<p><strong>Transport Tiers:</strong> ' . esc_html(implode(' | ', array_keys((array)($tp['tiers'] ?? [])))) . ' · <strong>Tour #60623 Alerts:</strong> ' . (int)$al['alerts_count'] . '</p>';
  $aga=self::activation_gate_audit();echo '<p><strong>Activation Gate Readiness:</strong> Destinations active+tour: <strong>'.(int)($aga['destinations']['active_and_tour_linked'] ?? 0).' / '.(int)($aga['destinations']['total'] ?? 0).'</strong> (suppressed noise: <strong>'.(int)($aga['properties']['is_public_unset_suppressed_noise'] ?? 0).'</strong>) · Properties q=1: <strong>'.(int)$aga['properties']['qualified_q1'].' / '.(int)$aga['properties']['publish'].'</strong> (<code>package_levels</code>: '.(int)$aga['properties']['with_package_levels'].', unset <code>prop_puplic</code>: '.(int)$aga['properties']['is_public_unset'].') · Transportations unset <code>trans_is_puplic</code>: <strong>'.(int)$aga['transportations']['is_public_unset'].' / '.(int)$aga['transportations']['publish'].'</strong> · Units unset <code>unit_is_public</code>: <strong>'.(int)($aga['units']['is_public_unset'] ?? 0).' / '.(int)($aga['units']['publish'] ?? 0).'</strong> · Stop-sale Tour Rates: <strong>'.(int)$aga['rates']['tour_rates_stop_sale_1'].'</strong> · QA-blocked Property Rates: <strong>'.(int)$aga['rates']['property_rates_qa_blocked_1'].'</strong></p>';
  echo '<table class="widefat striped" style="max-width:960px"><thead><tr><th>Domain</th><th>REST</th><th>MCP</th><th>WP-CLI</th><th>Admin UI</th></tr></thead><tbody>';
  foreach ((array)$pc['matrix'] as $r) {
   echo '<tr><td><strong>' . esc_html($r['domain']) . '</strong></td><td>' . ($r['rest_ok']?'OK':'MISSING') . ' <code>' . esc_html($r['rest']) . '</code></td><td>' . ($r['mcp_ok']?'OK':'MISSING') . ' <code>' . esc_html($r['mcp']) . '</code></td><td>OK <code>' . esc_html($r['wpcli']) . '</code></td><td>OK <code>' . esc_html($r['admin_ui']) . '</code></td></tr>';
  }
  echo '</tbody></table></div>';
 }
 public static function is_cruise_property(int $pid): bool {
  if ($pid < 1 || get_post_type($pid) !== 'properties') return false;
  $pt = wp_get_object_terms($pid, 'property-types', ['fields'=>'slugs']);
  return !is_wp_error($pt) && (bool)array_intersect(array_map('strtolower',(array)$pt), ['cruise','nile-cruise','dahabiya','boat','vessel']);
 }

 public static function tour_itinerary_context(int $tour_id): array {
  $has_hotel = false; $has_cruise = false;
  if ($tour_id > 0) {
   $plan = get_post_meta($tour_id, '_mad4b_package_accommodation_source_plan_v1', true);
   foreach ((array)($plan['stages'] ?? []) as $st) {
    $k = strtolower((string)($st['lodging_kind'] ?? ''));
    if (in_array($k, ['hotel','resort','lodge','camp'], true)) $has_hotel = true;
    if (in_array($k, ['cruise','nile_cruise','dahabiya','boat','vessel'], true)) $has_cruise = true;
   }
  }
  $mode = ($has_hotel && $has_cruise) ? 'mixed' : ($has_cruise ? 'cruise_only' : ($has_hotel ? 'hotel_only' : 'unknown'));
  return ['tour_id'=>$tour_id,'mode'=>$mode,'has_hotel_stage'=>$has_hotel,'has_cruise_stage'=>$has_cruise];
 }

 public static function sanitize_rate_properties_split(int $rid, $meta_value, ?array $ctx_override = null): array {
  $tour_id = (int)get_post_meta($rid, 'related_tour_id', true);
  $ctx = $ctx_override ?: self::tour_itinerary_context($tour_id);
  $arr = is_array($meta_value) ? $meta_value : (is_string($meta_value)&&$meta_value!=='' ? (array)(maybe_unserialize($meta_value)?:explode(',',$meta_value)) : []);
  $ids = array_values(array_unique(array_filter(array_map('intval', $arr), static fn($i):bool => $i > 0)));
  $kept = []; $routed_cruises = []; $rejected = [];
  foreach ($ids as $pid) {
   if (get_post_type($pid) !== 'properties' || get_post_status($pid) !== 'publish') { $rejected[] = $pid; continue; }
   $is_cr = self::is_cruise_property($pid);
   // Itinerary-aware rule:
   // - cruise_only or unknown: KEEP cruises inside related_properties_id
   // - mixed or hotel_only: KEEP hotels inside related_properties_id, ROUTE cruises to cruise stage meta
   if ($is_cr && in_array($ctx['mode'], ['mixed','hotel_only'], true)) {
    $routed_cruises[] = $pid;
    continue;
   }
   $kept[] = $pid;
  }
  return ['itinerary_context'=>$ctx,'hotels'=>$kept,'cruises'=>$routed_cruises,'rejected'=>$rejected];
 }

 public static function guard_related_properties_meta($check, $object_id, $meta_key, $meta_value) {
  static $busy = false;
  if ($busy || $meta_key !== 'related_properties_id') return $check;
  $rid = (int)$object_id;
  if ($rid < 1 || get_post_type($rid) !== 'tour-rates') return $check;
  $split = self::sanitize_rate_properties_split($rid, $meta_value);
  if (!$split['cruises'] && !$split['rejected']) return $check;
  $busy = true;
  if ($split['cruises']) {
   $prev = get_post_meta($rid, '_mad4b_cruise_stage_property_ids_v1', true);
   $prev_ids = is_array($prev) ? array_map('intval', $prev) : [];
   $merged = array_values(array_unique(array_merge($prev_ids, $split['cruises'])));
   update_post_meta($rid, '_mad4b_cruise_stage_property_ids_v1', array_map('strval', $merged));
  }
  update_post_meta($rid, 'related_properties_id', array_map('strval', $split['hotels']));
  update_post_meta($rid, '_mad4b_related_properties_guard_log_v1', [
   'at'=>gmdate('c'),
   'routed_to_cruise'=>$split['cruises'],
   'rejected_non_publish'=>$split['rejected'],
   'kept_hotels'=>$split['hotels'],
  ]);
  $busy = false;
  return true; // short-circuit original write since sanitized array was persisted
 }

 public static function rest_save_package_rules(WP_REST_Request $q): WP_REST_Response {
  $r = $q->get_param('rules'); if (!is_array($r)) return new WP_REST_Response(['error'=>'rules array required'],422);
  $res = self::save_package_rules($r);
  return is_wp_error($res) ? new WP_REST_Response(['error'=>$res->get_error_message(),'code'=>$res->get_error_code()],422) : new WP_REST_Response($res,200);
 }
 public static function rest_resolve_package_markup(WP_REST_Request $q): WP_REST_Response {
  return new WP_REST_Response(self::resolve_package_markup((int)$q->get_param('tour_id'),(int)$q->get_param('rate_id'),(float)$q->get_param('base_amount')),200);
 }
 public static function rest_sync_rate_properties(WP_REST_Request $q): WP_REST_Response {
  $res = self::plan_or_sync_rate_properties((int)$q->get_param('tour_id'), filter_var($q->get_param('apply'), FILTER_VALIDATE_BOOLEAN));
  return is_wp_error($res) ? new WP_REST_Response(['error'=>$res->get_error_message(),'code'=>$res->get_error_code()],422) : new WP_REST_Response($res,200);
 }
 public static function cli(array $args, array $assoc): void {
  $s=$args[0]??'status'; $a=$args[1]??'';
  $j=JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES;
  if ($s==='status'){WP_CLI::line(wp_json_encode(self::status(),$j));return;}
  if ($s==='alerts'){WP_CLI::line(wp_json_encode(self::alerts((int)($assoc['tour']??0)),$j));return;}
  if ($s==='formulas'){if($a==='set'){WP_CLI::line(wp_json_encode(self::save_formulas($assoc),$j));return;}WP_CLI::line(wp_json_encode(self::get_formulas(),$j));return;}
  if ($s==='property-cost'){WP_CLI::line(wp_json_encode(self::resolve_property_cost_smart((int)($assoc['property']??0),(string)($assoc['occupancy']??'double'),(string)($assoc['season']??'')),$j));return;}
  if ($s==='rate-mode'){$r=self::preview_or_apply_rate_auto_components((int)($assoc['rate']??0),(string)($assoc['mode']??''),!empty($assoc['apply']));if(is_wp_error($r))WP_CLI::error($r->get_error_message());WP_CLI::line(wp_json_encode($r,$j));return;}

  if ($s==='charm-pricing'){
   if ($a==='set'){
    $in=[];
    if(isset($assoc['enabled']))$in['enabled']=filter_var($assoc['enabled'],FILTER_VALIDATE_BOOLEAN);
    if(isset($assoc['mode']))$in['mode']=(string)$assoc['mode'];
    if(isset($assoc['egp_step']))$in['egp_step']=(int)$assoc['egp_step'];
    if(isset($assoc['respect_min_floor']))$in['respect_min_floor']=filter_var($assoc['respect_min_floor'],FILTER_VALIDATE_BOOLEAN);
    if(isset($assoc['tour']))$in['tour_id']=(int)$assoc['tour'];
    if(isset($assoc['tour_override']))$in['tour_override']=(string)$assoc['tour_override'];
    $res=self::save_charm_pricing($in); if(is_wp_error($res))WP_CLI::error($res->get_error_message());
    WP_CLI::line(wp_json_encode($res,$j));return;
   }
   WP_CLI::line(wp_json_encode(self::get_charm_pricing((int)($assoc['tour']??0)),$j));return;
  }
  if ($s==='package-rules'){
   if ($a==='list'||$a===''){WP_CLI::line(wp_json_encode(self::get_package_rules(),$j));return;}
   if ($a==='set'){
    $rule=['term_id'=>(int)($assoc['term_id']??0),'increase_percent'=>$assoc['percent']??null];
    if(isset($assoc['enabled']))$rule['enabled']=filter_var($assoc['enabled'],FILTER_VALIDATE_BOOLEAN);
    if(isset($assoc['priority']))$rule['priority']=(int)$assoc['priority'];
    $res=self::save_package_rules([$rule]); if(is_wp_error($res))WP_CLI::error($res->get_error_message());
    WP_CLI::line(wp_json_encode($res,$j));return;
   }
   if ($a==='resolve'){WP_CLI::line(wp_json_encode(self::resolve_package_markup((int)($assoc['tour']??0),(int)($assoc['rate']??0),(float)($assoc['base']??0)),$j));return;}
  }
  if ($s==='rate-properties' && $a==='sync'){
   $res=self::plan_or_sync_rate_properties((int)($assoc['tour']??0),!empty($assoc['apply']));
   if(is_wp_error($res))WP_CLI::error($res->get_error_message());
   WP_CLI::line(wp_json_encode($res,$j));return;
  }
  if ($s==='transport-policy'){
   if ($a==='set' && !empty($assoc['json'])){
    $d=json_decode((string)$assoc['json'],true);
    if(!is_array($d))WP_CLI::error('Invalid --json payload');
    WP_CLI::line(wp_json_encode(self::save_transport_tier_policy($d),$j));return;
   }
   WP_CLI::line(wp_json_encode(self::get_transport_tier_policy(),$j));return;
  }
  if ($s==='transport-options'){
   $ids=self::qualify_stage_transportations((string)($assoc['stage']??'sleeper_train_1'),(int)($assoc['idx']??1),(int)($assoc['pkg']??0),(string)($assoc['kind']??'sleeper_train'));
   WP_CLI::line(wp_json_encode(['ids'=>$ids,'count'=>count($ids)],$j));return;
  }
  if ($s==='property-unit-markup'){
   if ($a==='resolve'){WP_CLI::line(wp_json_encode(self::resolve_property_and_unit_markup((int)($assoc['property']??0),(string)($assoc['unit-kind']??''),(int)($assoc['unit']??0)),$j));return;}
   WP_CLI::line(wp_json_encode(self::get_property_unit_markup_rules(),$j));return;
  }
  if ($s==='itinerary-overnight'){
   if ($a==='backfill'){WP_CLI::line(wp_json_encode(self::itinerary_overnight_backfill(empty($assoc['apply'])),$j));return;}
   WP_CLI::line(wp_json_encode(self::itinerary_overnight_status(),$j));return;
  }
  if ($s==='hotel-alternatives'){WP_CLI::line(wp_json_encode(self::hotel_alternatives_public((int)($assoc['tour']??0),(int)($assoc['rate']??0),max(1,(int)($assoc['adults']??2)),strtoupper((string)($assoc['currency']??'USD'))?:'USD'),$j));return;}
  if ($s==='media-specs-audit'){WP_CLI::line(wp_json_encode(self::media_specs_audit((int)($assoc['tour']??0)),$j));return;}
  if ($s==='optional-services-policy'){if($a==='set'&&!empty($assoc['json'])){$in=json_decode((string)$assoc['json'],true);if(!is_array($in))WP_CLI::error('Invalid JSON');WP_CLI::line(wp_json_encode(self::save_optional_services_policy($in),$j));return;}WP_CLI::line(wp_json_encode(self::get_optional_services_policy(),$j));return;}
  if ($s==='tour-context-services'){WP_CLI::line(wp_json_encode(self::resolve_tour_context_services((int)($assoc['tour']??0),(int)($assoc['pkg']??0)),$j));return;}
  if ($s==='operational-services-audit'){WP_CLI::line(wp_json_encode(self::operational_services_audit(),$j));return;}
  if ($s==='parity-check'){WP_CLI::line(wp_json_encode(self::parity_check(),$j));return;}
  WP_CLI::error('Use: status | alerts | formulas | package-rules | property-cost | rate-mode | charm-pricing | property-unit-markup | transport-policy | transport-options | itinerary-overnight | hotel-alternatives | media-specs-audit | parity-check | rate-properties sync');
 }

 public static function overnight_eligible_tour_types(): array {
  $cfg = get_option(self::FORMULA_OPT, []);
  $def = ['packages','combined-tours','nile-cruises','luxury-nile-cruises','deluxe-nile-cruises','standard-nile-cruises','ultra-deluxe-nile-cruises','dahabiya-nile-cruise','lake-nasser-cruises','felucca-nile-cruise'];
  $v = is_array($cfg['overnight_eligible_tour_types'] ?? null) ? array_values(array_filter(array_map('sanitize_key', $cfg['overnight_eligible_tour_types']))) : $def;
  return $v ?: $def;
 }

 public static function itinerary_overnight_status(): array {
  $elig = self::overnight_eligible_tour_types();
  $all = get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']);
  $elig_total = 0; $elig_with = 0; $elig_miss = 0; $skipped_non_elig = 0;
  foreach ($all as $tid) {
   $ts = wp_get_object_terms((int)$tid, 'tour-types', ['fields'=>'slugs']);
   $slugs = (!is_wp_error($ts) && is_array($ts)) ? $ts : [];
   if (!array_intersect($slugs, $elig)) { $skipped_non_elig++; continue; }
   $elig_total++;
   $it = get_post_meta((int)$tid, 'itinerary_item', true);
   $ok = false;
   if (is_array($it)) { foreach ($it as $r) { if (!empty($r['mad4b_overnight_kind'])) { $ok = true; break; } } }
   if ($ok) $elig_with++; else $elig_miss++;
  }
  return ['total_published'=>count($all),'eligible_tour_types'=>$elig,'eligible_total'=>$elig_total,'eligible_with_overnight'=>$elig_with,'eligible_missing'=>$elig_miss,'skipped_non_eligible'=>$skipped_non_elig];
 }

 private static function classify_day_overnight(string $title, bool $is_last): array {
  if ($is_last) return ['none', 'none'];
  $t = strtolower(wp_strip_all_tags($title));
  if (preg_match('/sleeper\s*train|overnight\s*train|night\s*train|tren\s*nocturno|schlafzug|train\s*de\s*nuit|treno\s*notturno/', $t)) return ['sleeper_train', 'train'];
  if (preg_match('/dahabiya/', $t)) return ['cruise', 'dahabiya'];
  if (preg_match('/lake\s*nasser|nasser\s*cruise/', $t)) return ['cruise', 'lake_nasser'];
  if (preg_match('/nile\s*cruise|crucero|nilkreuzfahrt|croisi[eè]re|crociera|embark|edfu|kom\s*ombo/', $t)) return ['cruise', 'nile_cruise'];
  if (preg_match('/sharm/', $t)) return ['hotel', 'sharm_el_sheikh'];
  if (preg_match('/hurghada|red\s*sea|mar\s*rojo|mer\s*rouge|rotes\s*meer|mar\s*rosso|el\s*gouna|makadi/', $t)) return ['hotel', 'hurghada'];
  if (preg_match('/marsa\s*alam/', $t)) return ['hotel', 'marsa_alam'];
  if (preg_match('/siwa|oasis|bahariya|white\s*desert|camp/', $t)) return ['hotel', 'oasis'];
  if (preg_match('/alexandria|alejandr|alexandrie/', $t)) return ['hotel', 'alexandria'];
  if (preg_match('/aswan|asu[aá]n|assouan|assuan/', $t)) return ['hotel', 'aswan'];
  if (preg_match('/luxor|louxor/', $t)) return ['hotel', 'luxor'];
  if (preg_match('/dubai|duba[iï]|abu\s*dhabi/', $t)) return ['hotel', 'dubai'];
  if (preg_match('/amman|petra|jordan|dead\s*sea|wadi\s*rum/', $t)) return ['hotel', 'amman-jordan'];
  if (preg_match('/istanbul|cappadocia|turkey/', $t)) return ['hotel', 'turkey'];
  if (preg_match('/cairo|giza|kairo|caire|pyramids|gem/', $t)) return ['hotel', 'cairo'];
  return ['', ''];
 }

 public static function itinerary_overnight_backfill(bool $dry_run = true): array {
  global $wpdb;
  $all = get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']);
  $wpml_synced = 0; $heuristic_filled = 0; $unresolved = 0;
  // Pass 1: WPML sibling inheritance (zero guesswork)
  foreach ($all as $tid) {
   $tid = (int)$tid;
   $ts = wp_get_object_terms($tid, 'tour-types', ['fields'=>'slugs']);
   if (is_wp_error($ts) || !array_intersect((array)$ts, self::overnight_eligible_tour_types())) continue;
   $it = get_post_meta($tid, 'itinerary_item', true);
   if (!is_array($it) || !$it) continue;
   $has = false; foreach ($it as $r) { if (!empty($r['mad4b_overnight_kind'])) { $has = true; break; } }
   if ($has) continue;
   $tr = $wpdb->get_row($wpdb->prepare("SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_id=%d AND element_type='post_tours-and-activities'", $tid));
   if (!$tr) continue;
   $sibs = $wpdb->get_col($wpdb->prepare("SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE trid=%d AND element_id<>%d", $tr->trid, $tid));
   foreach ($sibs as $sid) {
    $si = get_post_meta((int)$sid, 'itinerary_item', true);
    if (!is_array($si) || count($si) !== count($it)) continue;
    $shas = false; foreach ($si as $sr) { if (!empty($sr['mad4b_overnight_kind'])) { $shas = true; break; } }
    if (!$shas) continue;
    $svals = array_values($si); $i = 0; $upd = $it;
    foreach ($upd as $k => $v) {
     $upd[$k]['mad4b_overnight_kind'] = (string)($svals[$i]['mad4b_overnight_kind'] ?? '');
     $upd[$k]['mad4b_overnight_destination'] = (string)($svals[$i]['mad4b_overnight_destination'] ?? '');
     $i++;
    }
    if (!$dry_run) { update_post_meta($tid, 'itinerary_item', $upd); clean_post_cache($tid); }
    $wpml_synced++;
    break;
   }
  }
  // Pass 2: Deterministic title-based classification for canonical tours (only when every day resolves cleanly)
  foreach ($all as $tid) {
   $tid = (int)$tid;
   $ts = wp_get_object_terms($tid, 'tour-types', ['fields'=>'slugs']);
   if (is_wp_error($ts) || !array_intersect((array)$ts, self::overnight_eligible_tour_types())) continue;
   $it = get_post_meta($tid, 'itinerary_item', true);
   if (!is_array($it) || !$it) continue;
   $has = false; foreach ($it as $r) { if (!empty($r['mad4b_overnight_kind'])) { $has = true; break; } }
   if ($has) continue;
   $cnt = count($it); $i = 0; $upd = $it; $complete = true; $last_kind = ''; $last_dest = '';
   foreach ($upd as $k => $v) {
    $is_last = ($cnt > 1 && $i === $cnt - 1);
    [$kd, $ds] = self::classify_day_overnight((string)($v['title'] ?? ''), $is_last);
    if ($kd === '') {
     if ($last_kind !== '' && !$is_last) { $kd = $last_kind; $ds = $last_dest; }
     else { $complete = false; break; }
    } else { $last_kind = $kd; $last_dest = $ds; }
    $upd[$k]['mad4b_overnight_kind'] = $kd;
    $upd[$k]['mad4b_overnight_destination'] = $ds;
    $i++;
   }
   if ($complete) {
    if (!$dry_run) { update_post_meta($tid, 'itinerary_item', $upd); clean_post_cache($tid); }
    $heuristic_filled++;
   } else { $unresolved++; }
  }
  return ['dry_run'=>$dry_run,'wpml_synced'=>$wpml_synced,'heuristic_filled'=>$heuristic_filled,'unresolved'=>$unresolved];
 }


 public static function is_tour_multi_stay(int $post_id = 0): bool {
  if ($post_id <= 0) { $post_id = (int)get_the_ID(); }
  if ($post_id <= 0) { return false; }
  $pt = get_post_type($post_id);
  $tour_id = ($pt === 'tour-rates') ? (int)get_post_meta($post_id, 'related_tour_id', true) : $post_id;
  if ($tour_id <= 0) { return false; }
  $it = get_post_meta($tour_id, 'itinerary_item', true);
  if (!is_array($it) || empty($it)) { return false; }
  $stages = 0; $prev = ''; $kinds = [];
  foreach ($it as $row) {
   if (!is_array($row)) { continue; }
   $k = trim((string)($row['mad4b_overnight_kind'] ?? ''));
   $d = trim((string)($row['mad4b_overnight_destination'] ?? ''));
   if ($k === '' || $k === 'none') { continue; }
   $kinds[$k] = true;
   $sig = $k . '|' . $d;
   if ($sig !== $prev) { $stages++; $prev = $sig; }
  }
  return ($stages >= 2 || count($kinds) >= 2);
 }

 public static function register_jedv_conditions($manager): void {
  if (!class_exists('Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base')
      || !is_object($manager) || !method_exists($manager, 'register_condition')) { return; }
  require_once __DIR__ . '/mad4b-itinerary-stay-conditions.php';
  if (class_exists('MAD4B_Tour_Multi_Stay_Condition', false)) {
   $manager->register_condition(new MAD4B_Tour_Multi_Stay_Condition());
  }
  if (class_exists('MAD4B_Tour_Single_Stay_Condition', false)) {
   $manager->register_condition(new MAD4B_Tour_Single_Stay_Condition());
  }
 }
 public static function qualify_stage_properties(string $kind, string $dest, int $pkg_term_id = 0, array $rate_pinned_ids = []): array {
  $kind = strtolower(trim($kind));
  if ($kind === 'sleeper_train' || $kind === 'none' || $kind === '') {
   return [];
  }
  $rate_pinned_ids = array_values(array_unique(array_filter(array_map('intval', $rate_pinned_ids))));
  $tax_query = ['relation' => 'AND'];
  if ($kind === 'cruise') {
   $tax_query[] = [
    'taxonomy' => 'property-types',
    'field' => 'slug',
    'terms' => ['cruise', 'nile-cruise'],
    'operator' => 'IN',
   ];
  } else {
   $tax_query[] = [
    'taxonomy' => 'property-types',
    'field' => 'slug',
    'terms' => ['hotel'],
    'operator' => 'IN',
   ];
  }
  $dest_slug = sanitize_title(str_replace('_', '-', trim($dest)));
  if ($dest_slug !== '' && $kind === 'hotel') {
   $tax_query[] = [
    'taxonomy' => 'destinations',
    'field' => 'slug',
    'terms' => [$dest_slug],
    'operator' => 'IN',
   ];
  }
  if ($pkg_term_id > 0 && $kind === 'hotel') {
   $tax_query[] = [
    'taxonomy' => 'package_levels',
    'field' => 'term_id',
    'terms' => [$pkg_term_id],
    'operator' => 'IN',
   ];
  }
  $found_ids = [];
  if ($kind === 'hotel') {
   $q = get_posts([
    'post_type' => 'properties',
    'post_status' => 'publish',
    'posts_per_page' => 24,
    'fields' => 'ids',
    'orderby' => 'title',
    'order' => 'ASC',
    'tax_query' => $tax_query,
   ]);
   $found_ids = array_map('intval', (array)$q);
  } elseif (!empty($rate_pinned_ids)) {
   // For cruises with empty package_levels, prioritize rate-assigned cruise vessels first
   $found_ids = $rate_pinned_ids;
  } else {
   $q = get_posts([
    'post_type' => 'properties',
    'post_status' => 'publish',
    'posts_per_page' => 12,
    'fields' => 'ids',
    'orderby' => 'title',
    'order' => 'ASC',
    'tax_query' => $tax_query,
   ]);
   $found_ids = array_map('intval', (array)$q);
  }
  // Merge pinned IDs first so base/selected rate properties are always included at the top
  $merged = [];
  foreach (array_merge($rate_pinned_ids, $found_ids) as $pid) {
   $pid = (int)$pid;
   if ($pid > 0 && !in_array($pid, $merged, true) && get_post_status($pid) === 'publish') {
    $merged[] = $pid;
   }
  }
  return $merged;
 }

 public static function get_transport_tier_policy(): array {
  $def = [
   'schema' => 'mad4b.transport-tier-policy.v1',
   'tiers' => [
    'silver-package' => [
     'allowed_types' => ['talgo', 'vip'],
     'itinerary_context_map' => ['sleeper_train' => ['talgo', 'vip'], 'train' => ['talgo', 'vip'], 'flight' => ['talgo', 'vip']],
     'strict' => true,
     'label' => 'Silver (Talgo / VIP Train)',
    ],
    'gold-package' => [
     'allowed_types' => ['sleeping', 'domestic-flight'],
     'itinerary_context_map' => ['sleeper_train' => ['sleeping', 'domestic-flight'], 'train' => ['sleeping', 'domestic-flight'], 'flight' => ['domestic-flight']],
     'strict' => true,
     'label' => 'Gold (Sleeper Train or Domestic Flight by itinerary context)',
    ],
    'platinum-package' => [
     'allowed_types' => ['domestic-flight', 'sleeping'],
     'itinerary_context_map' => ['sleeper_train' => ['domestic-flight', 'sleeping'], 'train' => ['domestic-flight', 'sleeping'], 'flight' => ['domestic-flight']],
     'strict' => true,
     'label' => 'Platinum (Domestic Flight prioritized, Sleeper Train allowed)',
    ],
    'diamond-package' => [
     'allowed_types' => ['domestic-flight'],
     'itinerary_context_map' => ['sleeper_train' => ['domestic-flight'], 'train' => ['domestic-flight'], 'flight' => ['domestic-flight']],
     'strict' => true,
     'label' => 'Diamond (Domestic Flight ONLY)',
    ],
   ],
  ];
  $saved = get_option('mad4b_transport_tier_policy_v1', []);
  if (!is_array($saved) || empty($saved['tiers'])) { return $def; }
  return array_replace($def, $saved);
 }
 public static function save_transport_tier_policy(array $in): array {
  $cur = self::get_transport_tier_policy();
  if (!empty($in['tiers']) && is_array($in['tiers'])) {
   foreach ($in['tiers'] as $slug => $cfg) {
    if (!is_array($cfg)) continue;
    $k = sanitize_key((string)$slug);
    $cur['tiers'][$k] = [
     'allowed_types' => array_values(array_filter(array_map('sanitize_key', (array)($cfg['allowed_types'] ?? [])))),
     'itinerary_context_map' => is_array($cfg['itinerary_context_map'] ?? null) ? $cfg['itinerary_context_map'] : [],
     'strict' => !empty($cfg['strict']),
     'label' => sanitize_text_field((string)($cfg['label'] ?? $k)),
    ];
   }
  }
  $cur['updated_at'] = gmdate('c');
  update_option('mad4b_transport_tier_policy_v1', $cur, false);
  return $cur;
 }
 public static function rest_transport_options(WP_REST_Request $q): array {
  $pkg = (int)$q->get_param('pkg_term_id');
  $sk = sanitize_key((string)($q->get_param('stage_key') ?: 'sleeper_train_1'));
  $lk = sanitize_key((string)($q->get_param('lodging_kind') ?: 'sleeper_train'));
  $si = max(0, (int)$q->get_param('stage_idx'));
  $ids = self::qualify_stage_transportations($sk, $si, $pkg, $lk);
  $items = [];
  foreach ($ids as $id) {
   $items[] = [
    'id' => $id,
    'title' => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'),
    'types' => wp_get_object_terms($id, 'transportation-types', ['fields' => 'slugs']),
    'package_levels' => wp_get_object_terms($id, 'package_levels', ['fields' => 'slugs']),
    'departure' => (string)get_post_meta($id, 'trans_departure_time', true),
    'arrival' => (string)get_post_meta($id, 'trans_arrival_time', true),
    'duration_hrs' => (string)get_post_meta($id, 'trans_route_estimated_duration', true),
   ];
  }
  return ['pkg_term_id' => $pkg, 'stage_key' => $sk, 'lodging_kind' => $lk, 'count' => count($items), 'items' => $items];
 }
 public static function qualify_stage_transportations(string $stage_key, int $stage_idx, int $pkg_term_id = 0, string $lodging_kind = 'sleeper_train'): array {
  $is_return = (strpos($stage_key, '_2') !== false || strpos($stage_key, 'return') !== false || $stage_idx >= 3);
  $dir = $is_return ? 'return' : 'outbound';
  $pkg_slug = '';
  if ($pkg_term_id > 0) {
   $t = get_term($pkg_term_id, 'package_levels');
   if ($t && !is_wp_error($t)) { $pkg_slug = (string)$t->slug; }
  }
  $policy = self::get_transport_tier_policy();
  $tier_cfg = $policy['tiers'][$pkg_slug] ?? null;
  $allowed_types = ['talgo', 'vip', 'sleeping', 'domestic-flight'];
  $strict = false;
  if (is_array($tier_cfg)) {
   $ctx_map = is_array($tier_cfg['itinerary_context_map'] ?? null) ? $tier_cfg['itinerary_context_map'] : [];
   if (!empty($ctx_map[$lodging_kind]) && is_array($ctx_map[$lodging_kind])) {
    $allowed_types = array_values(array_map('sanitize_key', $ctx_map[$lodging_kind]));
   } elseif (!empty($tier_cfg['allowed_types'])) {
    $allowed_types = array_values(array_map('sanitize_key', (array)$tier_cfg['allowed_types']));
   }
   $strict = !empty($tier_cfg['strict']);
  }
  $tax_q = [
   'relation' => 'AND',
   ['taxonomy' => 'transportation-types', 'field' => 'slug', 'terms' => $allowed_types],
  ];
  if ($pkg_slug !== '' && $strict) {
   $tax_q[] = ['taxonomy' => 'package_levels', 'field' => 'slug', 'terms' => [$pkg_slug]];
  }
  $ids = get_posts([
   'post_type' => 'transportations',
   'post_status' => 'publish',
   'posts_per_page' => 25,
   'fields' => 'ids',
   'orderby' => 'ID',
   'order' => 'ASC',
   'suppress_filters' => true,
   'tax_query' => $tax_q,
  ]);
  if (empty($ids) && !$strict) {
   $ids = get_posts([
    'post_type' => 'transportations',
    'post_status' => 'publish',
    'posts_per_page' => 25,
    'fields' => 'ids',
    'orderby' => 'ID',
    'order' => 'ASC',
    'suppress_filters' => true,
    'tax_query' => [['taxonomy' => 'transportation-types', 'field' => 'slug', 'terms' => $allowed_types]],
   ]);
  }
  $out = [];
  $cur_lang = apply_filters('wpml_current_language', null);
  $seen_trids = [];
  foreach ($ids as $id) {
   $id = (int)$id;
   if ($cur_lang) {
    $el_lang = apply_filters('wpml_element_language_code', null, ['element_id' => $id, 'element_type' => 'transportations']);
    if ($el_lang && $el_lang !== $cur_lang) continue;
    $trid = apply_filters('wpml_element_trid', null, $id, 'post_transportations');
    if ($trid && isset($seen_trids[$trid])) continue;
    if ($trid) $seen_trids[$trid] = true;
   }
   $title = strtolower(html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'));
   $rd = (string)get_post_meta($id, '_mad4b_route_direction', true);
   if ($rd === '') {
    $from_id = (int)get_post_meta($id, 'trans_from_station_id', true);
    $to_id = (int)get_post_meta($id, 'trans_to_station_id', true);
    if ($from_id === 54258 || strpos($title, 'aswan - cairo') !== false || strpos($title, 'aswan – cairo') !== false || strpos($title, 'luxor – cairo') !== false) {
     $rd = 'return';
    } elseif ($to_id === 54258 || strpos($title, 'cairo - aswan') !== false || strpos($title, 'cairo – aswan') !== false) {
     $rd = 'outbound';
    }
   }
   if ($rd === '' || $rd === $dir) {
    $out[] = $id;
   }
  }
  // Order by allowed_types priority
  usort($out, static function (int $a, int $b) use ($allowed_types): int {
   $ta = wp_get_object_terms($a, 'transportation-types', ['fields' => 'slugs']);
   $tb = wp_get_object_terms($b, 'transportation-types', ['fields' => 'slugs']);
   $pa = 99; $pb = 99;
   foreach ($allowed_types as $i => $slug) {
    if ($pa === 99 && is_array($ta) && in_array($slug, $ta, true)) $pa = $i;
    if ($pb === 99 && is_array($tb) && in_array($slug, $tb, true)) $pb = $i;
   }
   return $pa <=> $pb ?: $a <=> $b;
  });
  return array_values(array_unique($out));
 }
 public static function shortcode_accommodation_stages($atts = []): string {
  $a = shortcode_atts(['tour_id' => 0, 'rate_id' => 0, 'adults' => 2, 'currency' => ''], is_array($atts) ? $atts : []);
  $ctx_id = (int)get_the_ID();
  $ctx_pt = $ctx_id > 0 ? get_post_type($ctx_id) : '';
  $tour_id = (int)$a['tour_id'];
  $rate_id = (int)$a['rate_id'];
  if ($tour_id <= 0 && $ctx_pt === 'tour-rates') {
   if ($rate_id <= 0) { $rate_id = $ctx_id; }
   $tour_id = (int)get_post_meta($ctx_id, 'related_tour_id', true);
  }
  if ($tour_id <= 0) { $tour_id = $ctx_id; }
  if ($tour_id <= 0) { return ''; }
  if ($rate_id <= 0) {
   $q_rates = get_posts([
    'post_type' => 'tour-rates',
    'post_status' => 'publish',
    'posts_per_page' => 1,
    'fields' => 'ids',
    'orderby' => 'ID',
    'order' => 'ASC',
    'meta_query' => [['key' => 'related_tour_id', 'value' => $tour_id, 'compare' => '=']],
   ]);
   if (!empty($q_rates)) { $rate_id = (int)$q_rates[0]; }
  }
  $adults = max(1, (int)$a['adults']);
  $cur = strtoupper(trim((string)$a['currency']));
  if ($cur === '' && isset($_GET['wcmlc'])) {
   $cand = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)$_GET['wcmlc']));
   if (strlen($cand) === 3) { $cur = $cand; }
  }
  if ($cur === '') { $cur = 'USD'; }
  $pkg_term_id = $rate_id > 0 ? (int)get_post_meta($rate_id, 'related_package_term_id', true) : 0;
  $rate_hotels = $rate_id > 0 ? (array)get_post_meta($rate_id, 'related_properties_id', true) : [];
  $rate_cruises = $rate_id > 0 ? (array)get_post_meta($rate_id, '_mad4b_cruise_stage_property_ids_v1', true) : [];
  $data = self::hotel_alternatives_public($tour_id, $rate_id, $adults, $cur);
  $item_map = [];
  foreach ((array)($data['items'] ?? []) as $it) {
   if (!empty($it['property_id'])) { $item_map[(int)$it['property_id']] = $it; }
  }
  $stages = isset($data['stages']) && is_array($data['stages']) ? $data['stages'] : [];
  if (empty($stages)) { return ''; }
  $kind_lbl = ['hotel' => 'Hotel', 'cruise' => 'Nile Cruise', 'sleeper_train' => 'Sleeper Train'];
  $rows = '';
  foreach ($stages as $idx => $st) {
   $k = (string)($st['lodging_kind'] ?? 'hotel');
   $dest = (string)($st['destination'] ?? ($kind_lbl[$k] ?? $k));
   $stage_key = sanitize_key((string)($st['stage_key'] ?? ('stage-' . ($idx + 1))));
   $nights = (int)($st['nights'] ?? 0);
   $board = !empty($st['board']) ? ' · ' . esc_html((string)$st['board']) : '';
   $pinned = ($k === 'cruise') ? $rate_cruises : ($k === 'hotel' ? $rate_hotels : []);
   $qualified_ids = self::qualify_stage_properties($k, $dest, $pkg_term_id, $pinned);
   $opts_html = '';
   $stage_has_sleeping = false; $stage_has_seated = false; $stage_has_flight = false;
   if ($k === 'sleeper_train') {
    $t_ids = self::qualify_stage_transportations($stage_key, (int)$idx, $pkg_term_id, $k);
    if (empty($t_ids)) {
     $opts_html = '<div class="mad4b-stage-empty">Overnight sleeper train · provider assigned on confirmation</div>';
    } else {
     $fc_t = self::get_formulas();
     $mk_t = 1.0 + max(0.0, (float)($fc_t['hotel_delta_custom_markup_percent'] ?? 20.0)) / 100.0;
     $fx_t = isset($data['fx_usd_to_target']) && is_numeric($data['fx_usd_to_target']) && (float)$data['fx_usd_to_target'] > 0 ? (float)$data['fx_usd_to_target'] : 1.0;
     $tr_radio = 'mad4b_stage_' . $rate_id . '_' . $stage_key;
     foreach ($t_ids as $tidx => $tid) {
      $ttitle = html_entity_decode(get_the_title($tid), ENT_QUOTES, 'UTF-8');
      $ttypes = wp_get_object_terms($tid, 'transportation-types', ['fields' => 'slugs']);
      $is_fl = is_array($ttypes) && in_array('domestic-flight', $ttypes, true);
      $is_talgo = is_array($ttypes) && in_array('talgo', $ttypes, true);
      $is_vip = is_array($ttypes) && in_array('vip', $ttypes, true);
      $is_sleep = (is_array($ttypes) && in_array('sleeping', $ttypes, true)) || (stripos($ttitle, 'sleeping') !== false) || (stripos($ttitle, 'sleeper') !== false);
      if ($is_fl) $stage_has_flight = true;
      if ($is_talgo || $is_vip) $stage_has_seated = true;
      if ($is_sleep && !$is_fl && !$is_talgo && !$is_vip) $stage_has_sleeping = true;
      $mode_lbl = $is_fl ? 'Domestic Flight · No Overnight Alt' : ($is_talgo ? 'Talgo Train' : ($is_vip ? 'VIP Train' : 'Sleeping Train'));
      $op = trim((string)get_post_meta($tid, 'trans_train_operator', true));
      $dep = trim((string)get_post_meta($tid, 'trans_departure_time', true));
      $arr = trim((string)get_post_meta($tid, 'trans_arrival_time', true));
      $dur = trim((string)get_post_meta($tid, 'trans_route_estimated_duration', true));
      $from_lbl = trim((string)get_post_meta($tid, '_mad4b_from_label', true));
      if ($from_lbl === '') { $fid = (int)get_post_meta($tid, 'trans_from_station_id', true); if ($fid > 0) $from_lbl = get_the_title($fid); }
      $to_lbl = trim((string)get_post_meta($tid, '_mad4b_to_label', true));
      if ($to_lbl === '') { $toid = (int)get_post_meta($tid, 'trans_to_station_id', true); if ($toid > 0) $to_lbl = get_the_title($toid); }
      $stops_arr = get_post_meta($tid, 'trans_train_stops', true);
      $stop_names = [];
      if (is_array($stops_arr)) {
       foreach ($stops_arr as $sr) {
        $st_id = (int)($sr['station_id'] ?? 0);
        if ($st_id > 0) {
         $st_t = trim((string)get_the_title($st_id));
         $st_tm = trim((string)($sr['time'] ?? ''));
         $stop_names[] = $st_t . ($st_tm !== '' ? ' (' . $st_tm . ')' : '');
        }
       }
      }
      // Check indicative reference tariff (Abela Trains 2026 foreign off-peak double)
      $ref_badge = '<span class="mad4b-hotel-delta-badge is-missing">Schedule Ref · Price on confirmation</span>';
      $ev = get_post_meta($tid, '_mad4b_abela_public_tariff_evidence_v1', true);
      if (is_array($ev) && !empty($ev['money']['foreign_usd_one_way_per_person']['off_peak']['standard']['shared_double'])) {
       $base_net = (float)$ev['money']['foreign_usd_one_way_per_person']['off_peak']['standard']['shared_double'];
       $sell_est = round($base_net * $mk_t * $fx_t, 2);
       $ref_badge = '<span class="mad4b-hotel-delta-badge is-plus">From ' . number_format($sell_est, 2) . ' ' . esc_html($cur) . ' /pp</span>'
        . '<span class="mad4b-tier-tag is-fallback">Indicative Ref</span>';
      }
      $tchk = ($tidx === 0) ? ' checked="checked"' : '';
      $tsel = ($tidx === 0) ? ' is-selected' : '';
      $meta_pills = $ref_badge . '<span class="mad4b-hotel-star-tag">' . esc_html($mode_lbl) . '</span>'
       . ($op !== '' ? '<span class="mad4b-tier-tag">' . esc_html($op) . '</span>' : '');
      $sched_items = '';
      if ($from_lbl !== '' && $to_lbl !== '') {
       $sched_items .= '<div class="mad4b-stage-unit-slide"><span class="mad4b-hotel-acc-unit-name">Route</span><span class="mad4b-hotel-acc-unit-price">' . esc_html($from_lbl . ' → ' . $to_lbl) . '</span></div>';
      }
      if ($dep !== '' || $arr !== '') {
       $sched_items .= '<div class="mad4b-stage-unit-slide"><span class="mad4b-hotel-acc-unit-name">Schedule</span><span class="mad4b-hotel-acc-unit-price">' . esc_html($dep . ($arr !== '' ? ' → ' . $arr : '')) . '</span></div>';
      }
      if ($dur !== '') {
       $sched_items .= '<div class="mad4b-stage-unit-slide"><span class="mad4b-hotel-acc-unit-name">Est. Duration</span><span class="mad4b-hotel-acc-unit-price">' . esc_html($dur . ' hrs') . '</span></div>';
      }
      $stops_html = !empty($stop_names) ? '<div class="mad4b-hotel-acc-meals"><span class="mad4b-hotel-acc-meal-pill">Stops: ' . esc_html(implode(' → ', $stop_names)) . '</span></div>' : '';
      $tr_card = self::get_reusable_transport_card_data((int)$tid);
      $tr_gal_html = '';
      if (!empty($tr_card['gallery_urls'])) {
       $timgs = '';
       foreach ($tr_card['gallery_urls'] as $gu) {
        $timgs .= '<img class="mad4b-stage-thumb" src="' . esc_url($gu) . '" alt="' . esc_attr($ttitle) . '" loading="lazy" decoding="async" />';
       }
       $tr_gal_html = '<div class="mad4b-stage-gallery-strip">' . $timgs . '</div>';
      }
      $topen = '';
      $opts_html .= '<div class="mad4b-hotel-acc-card mad4b-stage-card' . $tsel . '" data-stage-key="' . esc_attr($stage_key) . '" data-transport-id="' . $tid . '">'
       . '<label class="mad4b-stage-head"><span class="mad4b-stage-title">' . esc_html($ttitle) . '</span>'
       . '<input type="radio" class="mad4b-stage-radio" name="' . esc_attr($tr_radio) . '" value="' . $tid . '"' . $tchk . ' /></label>'
       . $tr_gal_html
       . '<div class="mad4b-hotel-acc-bar"><div class="mad4b-hotel-acc-meta">' . $meta_pills . '</div></div>'
       . '<details class="mad4b-stage-details"' . $topen . '><summary class="mad4b-hotel-acc-toggle"><span class="mad4b-hotel-acc-chevron">▸</span><span>Route & Schedule (Indicative)</span></summary>'
       . '<div class="mad4b-hotel-acc-panel">' . ($sched_items !== '' ? '<div class="mad4b-stage-unit-slider">' . $sched_items . '</div>' : '') . $stops_html . '</div></details>'
       . '</div>';
     }
    }
   } elseif (empty($qualified_ids)) {
    $opts_html = '<div class="mad4b-stage-empty">Provider pending confirmation</div>';
   } else {
    $radio_name = 'mad4b_stage_' . $rate_id . '_' . $stage_key;
    foreach ($qualified_ids as $oidx => $pid) {
     $meta = $item_map[$pid] ?? null;
     $name = $meta ? (string)($meta['name'] ?? get_the_title($pid)) : get_the_title($pid);
     $stars = $meta && !empty($meta['stars']) ? (string)$meta['stars'] : '';
     if ($stars === '') {
      $st_terms = wp_get_object_terms($pid, 'stars', ['fields' => 'names']);
      if (!is_wp_error($st_terms) && !empty($st_terms)) { $stars = (string)$st_terms[0]; }
     }
     $checked = ($oidx === 0) ? ' checked="checked"' : '';
     $is_selected_cls = ($oidx === 0) ? ' is-selected' : '';
     // Resolve dynamic markup factor from formula config / dynamic dimension (baseline 20% = 1.2)
     $fc_cfg = self::get_formulas();
     $mk_pct = isset($fc_cfg['hotel_delta_custom_markup_percent']) && is_numeric($fc_cfg['hotel_delta_custom_markup_percent']) ? (float)$fc_cfg['hotel_delta_custom_markup_percent'] : 20.0;
     $dim_opt = get_option(self::DIM_OPTION, []);
     if (($fc_cfg['hotel_delta_markup_source'] ?? 'dynamic_dimension') === 'dynamic_dimension' && is_array($dim_opt) && !empty($dim_opt['type_rules'])) {
      $target_lbl = ($k === 'cruise') ? 'Nile Cruises' : 'Packages';
      foreach ($dim_opt['type_rules'] as $tr) {
       if (!empty($tr['enabled']) && ($tr['language'] ?? '') === 'en' && ($tr['label'] ?? '') === $target_lbl && isset($tr['increase_percent'])) {
        $mk_pct = (float)$tr['increase_percent'];
        break;
       }
      }
     }
     $mk_factor = 1.0 + max(0.0, $mk_pct) / 100.0;
     $fx_rate = isset($data['fx_usd_to_target']) && is_numeric($data['fx_usd_to_target']) && (float)$data['fx_usd_to_target'] > 0 ? (float)$data['fx_usd_to_target'] : 1.0;

     $units = ($meta && !empty($meta['units']) && is_array($meta['units'])) ? $meta['units'] : [];
     $meals = ($meta && !empty($meta['meals']) && is_array($meta['meals'])) ? $meta['meals'] : [];
     $tier_badge = '';
     $badge_html = '';

     // Weighted fallback resolution chain: units_rooms_cabins -> seasonal_costs -> native_base_meta_cost
     $resolved_dbl = self::resolve_property_cost_smart($pid, 'double');
     $base_dbl_net = 0.0;
     foreach ((array)($data['items'] ?? []) as $bi) {
      if (!empty($bi['is_base']) && !empty($bi['property_id'])) {
       $br = self::resolve_property_cost_smart((int)$bi['property_id'], 'double');
       if ($br['available'] && (float)$br['amount'] > 0) { $base_dbl_net = (float)$br['amount']; }
       else { $base_dbl_net = (float)get_post_meta((int)$bi['property_id'], 'property_start_cost', true); }
       break;
      }
     }

     if ($meta && isset($meta['delta_selling']) && is_numeric($meta['delta_selling'])) {
      $dv = (float)$meta['delta_selling'];
      $dcur = esc_html((string)($meta['currency'] ?? $cur));
      if ($dv == 0.0) {
       $badge_html = '<span class="mad4b-hotel-delta-badge">Included</span>';
      } else {
       $sign = $dv > 0 ? '+' : '';
       $cls = $dv > 0 ? 'is-plus' : 'is-minus';
       $badge_html = '<span class="mad4b-hotel-delta-badge ' . $cls . '">' . $sign . number_format($dv, 2) . ' ' . $dcur . '</span>';
      }
      $tier_badge = '<span class="mad4b-tier-tag">Unit Rate</span>';
     } elseif ($resolved_dbl['available'] && (float)$resolved_dbl['amount'] > 0) {
      $prop_net = (float)$resolved_dbl['amount'];
      $prop_sell = round($prop_net * $mk_factor * $fx_rate, 2);
      if ($k === 'cruise') {
       $badge_html = '<span class="mad4b-hotel-delta-badge is-plus">From ' . number_format($prop_sell, 2) . ' ' . esc_html($cur) . '/N</span>';
      } elseif ($base_dbl_net > 0) {
       $dv = round(($prop_net - $base_dbl_net) * $mk_factor * max(1, $nights) * $adults * $fx_rate, 2);
       if ($dv == 0.0) {
        $badge_html = '<span class="mad4b-hotel-delta-badge">Included</span>';
       } else {
        $sign = $dv > 0 ? '+' : '';
        $cls = $dv > 0 ? 'is-plus' : 'is-minus';
        $badge_html = '<span class="mad4b-hotel-delta-badge ' . $cls . '">' . $sign . number_format($dv, 2) . ' ' . esc_html($cur) . '</span>';
       }
      } else {
       $badge_html = '<span class="mad4b-hotel-delta-badge is-plus">From ' . number_format($prop_sell, 2) . ' ' . esc_html($cur) . '</span>';
      }
      if (!empty($resolved_dbl['fallback_applied'])) {
       $tier_lbl = ($resolved_dbl['tier_used'] === 'seasonal_costs') ? 'Seasonal Rate' : 'Property Fallback';
       $tier_badge = '<span class="mad4b-tier-tag is-fallback">' . esc_html($tier_lbl) . '</span>';
      } else {
       $tier_badge = '<span class="mad4b-tier-tag">Unit Rate</span>';
      }
     } else {
      $badge_html = '<span class="mad4b-hotel-delta-badge is-missing">' . ($k === 'cruise' ? 'Cabins · Price on request' : 'Price on request') . '</span>';
     }

     // Populate units slider from property_room_units (weighted fallback per unit) when REST item has no units
     if (empty($units)) {
      $pu = get_post_meta($pid, 'property_room_units', true);
      if (is_array($pu) && !empty($pu)) {
       foreach ($pu as $urow) {
        $un = (string)($urow['label'] ?? $urow['name'] ?? '');
        if ($un === '') continue;
        $dc = isset($urow['double_cost']) && (float)$urow['double_cost'] > 0 ? (float)$urow['double_cost'] : 0.0;
        $sc = isset($urow['single_cost']) && (float)$urow['single_cost'] > 0 ? (float)$urow['single_cost'] : 0.0;
        $raw_c = $dc > 0 ? $dc : ($sc > 0 ? $sc : ($resolved_dbl['available'] ? (float)$resolved_dbl['amount'] : 0.0));
        $u_kind_inf = self::infer_unit_kind_label($un, (string)($urow['unit_kind'] ?? ''), (int)($urow['unit_id'] ?? $urow['post_id'] ?? 0));
        $um_info = self::resolve_property_and_unit_markup($pid, $u_kind_inf, (int)($urow['unit_id'] ?? $urow['post_id'] ?? 0), $mk_factor);
        $u_mk = (float)$um_info['factor'];
        $units[] = ['label'=>$un,'unit_kind'=>$u_kind_inf,'markup_pct'=>$um_info['increase_percent'],'markup_source'=>$um_info['source'],'amount'=>$raw_c>0?round($raw_c*$u_mk*$fx_rate,2):null,'currency'=>$cur];
       }
      }
     }
     if (empty($meals)) {
      $pb = trim((string)get_post_meta($pid, 'property_board_type', true));
      if ($pb !== '') { $meals[] = $pb; }
     }
     $star_html = ($stars !== '' ? '<span class="mad4b-hotel-star-tag">' . esc_html($stars) . '</span>' : '') . $tier_badge;
     $group_lbl = ($k === 'cruise') ? 'Cabins' : (string)($meta['unit_group_label'] ?? 'Rooms');
     $has_details = (!empty($units) || !empty($meals));
     $acc_html = '';
     if ($has_details) {
      $u_cards = '';
      if (!empty($units)) {
       $u_idx = -1;
       foreach ($units as $u) {
        $ul = esc_html((string)($u['label'] ?? ''));
        $ua = isset($u['amount']) && is_numeric($u['amount']) ? number_format((float)$u['amount'], 2) . ' ' . esc_html((string)($u['currency'] ?? $cur)) : 'On request';
        $u_idx = isset($u_idx) ? $u_idx + 1 : 0;
        $u_radio_name = 'mad4b_unit_' . $rate_id . '_' . $stage_key . '_' . $pid;
        $u_val = esc_attr((string)($u['label'] ?? ''));
        $u_chk = ($oidx === 0 && $u_idx === 0) ? ' checked="checked"' : '';
        $u_sel = ($oidx === 0 && $u_idx === 0) ? ' is-unit-selected' : '';
        $u_amt = isset($u['amount']) && is_numeric($u['amount']) ? (float)$u['amount'] : 0.0;
        $u_kind_attr = esc_attr((string)($u['unit_kind'] ?? self::infer_unit_kind_label((string)($u['label'] ?? ''), ($k === 'cruise' ? 'cabin' : ''))));
        $u_mk_pct = isset($u['markup_pct']) && is_numeric($u['markup_pct']) ? (string)$u['markup_pct'] : (string)round(($mk_factor - 1.0) * 100.0, 2);
        $u_mk_src = esc_attr((string)($u['markup_source'] ?? 'tour_type_baseline'));
        $u_cards .= '<label class="mad4b-stage-unit-slide' . $u_sel . '"><input type="radio" class="mad4b-stage-unit-radio" name="' . esc_attr($u_radio_name) . '" value="' . $u_val . '" data-unit-amount="' . esc_attr((string)$u_amt) . '" data-unit-currency="' . esc_attr((string)($u['currency'] ?? $cur)) . '" data-unit-kind="' . $u_kind_attr . '" data-markup-pct="' . esc_attr($u_mk_pct) . '" data-markup-source="' . $u_mk_src . '"' . $u_chk . ' /><span class="mad4b-hotel-acc-unit-name">' . $ul . '</span><span class="mad4b-hotel-acc-unit-price">' . $ua . '</span></label>';
       }
      }
      $m_pills = '';
      if (!empty($meals)) {
       foreach ($meals as $m) {
        $m_pills .= '<span class="mad4b-hotel-acc-meal-pill">Meal: ' . esc_html((string)$m) . '</span>';
       }
      }
      $open_attr = '';
      $summary_lbl = esc_html($group_lbl . (!empty($meals) ? ' & Meals' : ''));
      $acc_html = '<details class="mad4b-stage-details"' . $open_attr . '>'
       . '<summary class="mad4b-hotel-acc-toggle"><span class="mad4b-hotel-acc-chevron">▸</span><span>' . $summary_lbl . '</span></summary>'
       . '<div class="mad4b-hotel-acc-panel">'
       . (!empty($u_cards) ? '<div class="mad4b-hotel-acc-section-title">' . esc_html($group_lbl) . '</div><div class="mad4b-stage-unit-slider">' . $u_cards . '</div>' : '')
       . (!empty($m_pills) ? '<div class="mad4b-hotel-acc-meals">' . $m_pills . '</div>' : '')
       . '</div></details>';
     }
     $je_card = self::get_reusable_unit_property_card_data($pid);
     $je_gal_html = '';
     if (!empty($je_card['gallery_urls'])) {
      $imgs = '';
      foreach ($je_card['gallery_urls'] as $gurl) {
       $imgs .= '<img src="' . esc_url($gurl) . '" alt="' . esc_attr($name) . '" loading="lazy" class="mad4b-stage-thumb" />';
      }
      $je_gal_html = '<div class="mad4b-stage-gallery-strip">' . $imgs . '</div>';
     }
     $je_specs_html = '';
     if (!empty($je_card['specs']) || !empty($je_card['amenities'])) {
      $sp = '';
      foreach ($je_card['specs'] as $s_lbl) $sp .= '<span class="mad4b-stage-spec-pill">' . esc_html($s_lbl) . '</span>';
      foreach ($je_card['amenities'] as $a_lbl) $sp .= '<span class="mad4b-stage-amenity-pill">' . esc_html($a_lbl) . '</span>';
      $je_specs_html = '<div class="mad4b-stage-specs-row">' . $sp . '</div>';
     }
     if (!empty($je_card['featured'])) {
      $star_html .= '<span class="mad4b-tier-tag" style="background:#fef9c3;color:#854d0e">Featured</span>';
     }
     $opts_html .= '<div class="mad4b-hotel-acc-card mad4b-stage-card' . $is_selected_cls . '" data-stage-key="' . esc_attr($stage_key) . '" data-property-id="' . $pid . '">'
      . $je_gal_html
      . '<label class="mad4b-stage-head">'
      . '<span class="mad4b-stage-title">' . esc_html($name) . '</span>'
      . '<input type="radio" class="mad4b-stage-radio" name="' . esc_attr($radio_name) . '" value="' . $pid . '"' . $checked . ' />'
      . '</label>'
      . '<div class="mad4b-hotel-acc-bar"><div class="mad4b-hotel-acc-meta">' . $badge_html . $star_html . '</div></div>'
      . $je_specs_html
      . $acc_html
      . '</div>';
    }
   }
   $opt_count = substr_count($opts_html, 'mad4b-stage-card');
   $kind_cls = 'is-' . sanitize_html_class($k);
   $nav_html = ($opt_count > 1)
    ? '<span class="mad4b-stage-nav"><button type="button" class="mad4b-stage-prev" aria-label="Previous option">‹</button><button type="button" class="mad4b-stage-next" aria-label="Next option">›</button></span>'
    : '';
   $body_html = ($opt_count > 0)
    ? '<div class="mad4b-stage-options-slider">' . $opts_html . '</div>'
    : $opts_html;
   $disp_kind_attr = $k;
   $disp_kind_cls = $kind_cls;
   $disp_badge = $kind_lbl[$k] ?? $k;
   $disp_title = 'Stage ' . ($idx + 1) . ': ' . esc_html($dest) . ' (' . $nights . 'N' . $board . ')';
   if ($k === 'sleeper_train' && $opt_count > 0) {
    if (!$stage_has_sleeping) {
     $disp_kind_attr = ($stage_has_flight && !$stage_has_seated) ? 'domestic_flight' : 'train_transport';
     $disp_kind_cls = ($stage_has_flight && !$stage_has_seated) ? 'is-flight' : 'is-road_transfer';
     $disp_badge = ($stage_has_flight && !$stage_has_seated) ? 'Domestic Flight' : (($stage_has_seated && $stage_has_flight) ? 'Train / Flight' : 'Seated Train');
     $disp_title = 'Stage ' . ($idx + 1) . ': ' . esc_html($dest) . ' · Transport Only (No Overnight)';
    } elseif ($stage_has_flight || $stage_has_seated) {
     $disp_badge = $stage_has_flight ? 'Sleeper Train / Flight Alt' : 'Sleeper / Seated Train';
    }
   }
   $rows .= '<div class="mad4b-stage-group ' . $disp_kind_cls . '" data-stage-key="' . esc_attr($stage_key) . '" data-lodging-kind="' . esc_attr($disp_kind_attr) . '">'
    . '<div class="mad4b-stage-group-head">'
    . '<span class="mad4b-stage-group-title">' . $disp_title . '</span>'
    . '<span class="mad4b-stage-group-right">' . ($opt_count > 0 ? '<span class="mad4b-stage-count">' . $opt_count . ' opt</span>' : '') . '<span class="mad4b-stage-group-kind ' . $disp_kind_cls . '">' . esc_html($disp_badge) . '</span>' . $nav_html . '</span></div>'
    . $body_html . '</div>';
  }
  static $style_printed = false;
  $css = '';
  if (!$style_printed) {
   $style_printed = true;
   $css = '<style id="mad4b-stage-unified-css">'
    . '.mad4b-accom-stages-box{margin:12px 0 6px;padding:12px;border:1px solid #d7e0e8;border-radius:12px;background:#f7f9fc}'
    . '.mad4b-accom-stages-heading{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#587188;margin-bottom:8px}'
    . '.mad4b-stage-group+.mad4b-stage-group{border-top:1px solid #e2e8f0;margin-top:12px;padding-top:10px}'
    . '.mad4b-stage-group-head{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px}'
    . '.mad4b-stage-group-title{color:#0f2e4a;font-size:12.5px;font-weight:700}'
    . '.mad4b-stage-group-kind{font-size:10px;font-weight:700;color:#587188;text-transform:uppercase;letter-spacing:.04em;background:#e8eef4;padding:2px 7px;border-radius:999px}'
    . '.mad4b-stage-empty{font-size:11.5px;color:#587188;padding:6px 2px;font-style:italic}'
    . '.mad4b-stage-card{background:#fff;border:1px solid #d7e0e8;border-radius:10px;overflow:hidden;margin-top:7px;transition:border-color .15s ease,box-shadow .15s ease}'
    . '.mad4b-stage-card:has(input.mad4b-stage-radio:checked){border-color:#0f2e4a;box-shadow:0 2px 8px rgba(15,46,74,.10)}'
    . '.mad4b-stage-head{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;cursor:pointer;margin:0;color:#0f2e4a;font-weight:700;font-size:13px;transition:background .15s ease,color .15s ease}'
    . '.mad4b-stage-card:has(input.mad4b-stage-radio:checked) .mad4b-stage-head,.mad4b-stage-card.is-selected .mad4b-stage-head{background:#0f2e4a;color:#fff!important}.mad4b-stage-card:has(input.mad4b-stage-radio:checked) .mad4b-stage-head .mad4b-stage-title,.mad4b-stage-card:has(input.mad4b-stage-radio:checked) .mad4b-stage-head span,.mad4b-stage-card.is-selected .mad4b-stage-head .mad4b-stage-title,.mad4b-stage-card.is-selected .mad4b-stage-head span{color:#fff!important}.mad4b-stage-card .mad4b-tier-tag{font-size:9.5px;font-weight:700;padding:2px 6px;border-radius:999px;background:#e0f2fe;color:#0369a1;text-transform:uppercase;letter-spacing:.03em}.mad4b-stage-card .mad4b-tier-tag.is-fallback{background:#f1f5f9;color:#475569}'
    . '.mad4b-stage-radio{width:17px;height:17px;margin:0;accent-color:#fff;cursor:pointer;flex:0 0 auto}'
    . '.mad4b-stage-card .mad4b-hotel-acc-bar{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 12px;border-top:1px solid #eef2f6;background:#f9fbfd}'
    . '.mad4b-stage-card .mad4b-hotel-acc-meta{display:flex;align-items:center;gap:6px;flex-wrap:wrap}'
    . '.mad4b-stage-card .mad4b-hotel-delta-badge{font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;background:#e6f4ea;color:#137333}'
    . '.mad4b-stage-card .mad4b-hotel-delta-badge.is-plus{background:#fef3c7;color:#92400e}'
    . '.mad4b-stage-card .mad4b-hotel-delta-badge.is-minus{background:#dcfce7;color:#166534}'
    . '.mad4b-stage-card .mad4b-hotel-delta-badge.is-missing{background:#eef2f6;color:#475569}'
    . '.mad4b-stage-card .mad4b-hotel-star-tag{font-size:10.5px;font-weight:600;padding:2px 7px;border-radius:999px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412}'
    . '.mad4b-stage-details{border-top:1px solid #eef2f6;background:#fff}'
    . '.mad4b-stage-details summary{list-style:none;display:flex;align-items:center;gap:5px;padding:7px 12px;font-size:11.5px;font-weight:700;color:#1d4e89;cursor:pointer;user-select:none}'
    . '.mad4b-stage-details summary::-webkit-details-marker{display:none}'
    . '.mad4b-stage-details[open] .mad4b-hotel-acc-chevron{display:inline-block;transform:rotate(90deg)}'
    . '.mad4b-stage-card .mad4b-hotel-acc-panel{padding:6px 12px 10px}'
    . '.mad4b-stage-card .mad4b-hotel-acc-section-title{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:6px}'
    . '.mad4b-stage-unit-slider{display:flex;gap:8px;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:4px;-webkit-overflow-scrolling:touch}'
    . '.mad4b-stage-unit-slide{flex:0 0 auto;min-width:148px;scroll-snap-align:start;display:flex;justify-content:space-between;align-items:center;gap:10px;padding:7px 10px;border:1px solid #dbe4ee;border-radius:8px;background:#f8fafc;font-size:11.5px}'
    . '.mad4b-stage-card .mad4b-hotel-acc-unit-name{color:#334155;font-weight:600}'
    . '.mad4b-stage-card .mad4b-hotel-acc-unit-price{color:#0f2e4a;font-weight:700}'
    . '.mad4b-stage-card .mad4b-hotel-acc-meals{display:flex;flex-wrap:wrap;gap:6px;margin-top:7px}'
    . '.mad4b-stage-card .mad4b-hotel-acc-meal-pill{font-size:10.5px;font-weight:600;padding:2px 8px;border-radius:999px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412}'
    . '.mad4b-stage-group-right{display:flex;align-items:center;gap:6px;flex:0 0 auto}'. '.mad4b-stage-count{font-size:10px;font-weight:700;color:#64748b;background:#fff;border:1px solid #d7e0e8;padding:1px 6px;border-radius:999px}'. '.mad4b-stage-group-kind.is-hotel{background:#e0f2fe;color:#0369a1}'. '.mad4b-stage-group-kind.is-cruise{background:#ede9fe;color:#5b21b6}'. '.mad4b-stage-group-kind.is-sleeper_train{background:#fef3c7;color:#92400e}'. '.mad4b-stage-group-kind.is-flight{background:#dcfce7;color:#166534}'. '.mad4b-stage-nav{display:inline-flex;gap:4px}'. '.mad4b-stage-prev,.mad4b-stage-next{width:24px;height:24px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#0f2e4a;font-size:15px;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;padding:0}'. '.mad4b-stage-prev:hover,.mad4b-stage-next:hover{background:#0f2e4a;color:#fff;border-color:#0f2e4a}'. '.mad4b-stage-options-slider{display:flex;gap:10px;overflow-x:auto;scroll-snap-type:x mandatory;padding:2px 2px 8px;scroll-behavior:smooth;-webkit-overflow-scrolling:touch}'. '.mad4b-stage-options-slider>.mad4b-stage-card{flex:0 0 285px;max-width:85%;scroll-snap-align:start;margin-top:0;display:flex;flex-direction:column}'. '.mad4b-stage-unit-slide{cursor:pointer;position:relative;flex-direction:column;align-items:flex-start;gap:3px;min-width:132px;transition:border-color .15s ease,background .15s ease}'. '.mad4b-stage-unit-slide.is-unit-selected,.mad4b-stage-unit-slide:has(input.mad4b-stage-unit-radio:checked){border-color:#0f2e4a;background:#eff6ff;box-shadow:0 0 0 1px #0f2e4a inset}'. '.mad4b-stage-unit-radio{position:absolute;top:6px;right:6px;width:14px;height:14px;margin:0;accent-color:#0f2e4a;cursor:pointer}'. '.mad4b-stage-unit-slide .mad4b-hotel-acc-unit-name{padding-right:18px;font-size:11px;line-height:1.25}.mad4b-stage-gallery-strip{display:flex;gap:4px;overflow-x:auto;padding:4px 4px 0;background:#f8fafc}.mad4b-stage-thumb{flex:0 0 88px;height:56px;object-fit:cover;border-radius:6px;display:block}.mad4b-stage-specs-row{display:flex;flex-wrap:wrap;gap:4px;padding:5px 10px 6px;border-top:1px solid #eef2f6;background:#fff}.mad4b-stage-spec-pill{font-size:10px;font-weight:600;padding:1px 6px;border-radius:999px;background:#f1f5f9;color:#334155}.mad4b-stage-amenity-pill{font-size:9.5px;font-weight:500;padding:1px 6px;border-radius:999px;background:#ecfdf5;color:#065f46}.mad4b-stage-group-kind.is-road_transfer{background:#ffedd5;color:#9a3412}.mad4b-stage-group-kind.is-optional{background:#d1fae5;color:#065f46}.mad4b-opt-services-group{margin-top:10px;padding-top:8px;border-top:1px dashed #cbd5e1}.mad4b-opt-services-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px;margin-top:6px}.mad4b-opt-service-card{display:flex;align-items:flex-start;gap:8px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;cursor:pointer;transition:border-color .15s ease,background .15s ease}.mad4b-opt-service-card.is-opt-checked,.mad4b-opt-service-card:has(input:checked){border-color:#059669;background:#ecfdf5;box-shadow:0 0 0 1px #059669 inset}.mad4b-opt-service-card.is-opt-included{border-color:#0f2e4a;background:#eff6ff;box-shadow:0 0 0 1px #0f2e4a inset;cursor:default}.mad4b-opt-service-checkbox{width:16px;height:16px;margin:2px 0 0;accent-color:#059669;flex:0 0 auto;cursor:pointer}.mad4b-opt-service-card.is-opt-included .mad4b-opt-service-checkbox{accent-color:#0f2e4a}.mad4b-opt-service-body{display:flex;flex-direction:column;gap:3px;min-width:0}.mad4b-opt-service-title{font-size:12px;font-weight:700;color:#0f2e4a;line-height:1.3}.mad4b-opt-service-meta{display:flex;flex-wrap:wrap;gap:4px;align-items:center}.mad4b-opt-cat-badge,.mad4b-opt-mode-badge{font-size:9.5px;font-weight:700;padding:1px 6px;border-radius:999px;background:#e0f2fe;color:#0369a1}.mad4b-opt-cat-badge.is-visa{background:#fae8ff;color:#86198f}.mad4b-opt-mode-badge.is-included{background:#0f2e4a;color:#fff}.mad4b-opt-mode-badge.is-optional{background:#d1fae5;color:#065f46}.mad4b-opt-price-pill{font-size:10px;font-weight:600;color:#334155}'. '</style>'. '<script id="mad4b-stage-interactive-js">(function(){if(window.__mad4bStageInit)return;window.__mad4bStageInit=true;function occOf(l){l=String(l||"").toLowerCase();return l.indexOf("single")>-1?"single":l.indexOf("triple")>-1?"triple":(l.indexOf("double")>-1||l.indexOf("twin")>-1||l.indexOf("king")>-1)?"double":"";}function getAdults(f){var a=f.querySelector("input[name*=adult i],input[name*=adults i]");var n=a?parseInt(a.value,10):1;return(isFinite(n)&&n>0)?n:1;}function showSum(f,sel){var h=f.querySelector(".shared-fluent-server-quote")||f,b=f.querySelector("#mad4b-form-stage-summary");if(!b){b=document.createElement("div");b.id="mad4b-form-stage-summary";b.style.cssText="margin:8px 0 0;padding:8px 10px;border-radius:8px;background:#f1f5f9;border:1px solid #cbd5e1;font-size:11.5px;color:#0f2e4a;line-height:1.45";h.appendChild(b);}var p=[],optSum=0,ad=getAdults(f);Object.keys(sel.stages||{}).forEach(function(k){var s=sel.stages[k];if(s&&s.label)p.push("<div><strong>"+(s.kind||"Stage").replace(/_/g," ")+":</strong> "+s.label+(s.unit?" &middot; <em>"+s.unit+"</em>":"")+"</div>");});var opts=Array.isArray(sel.optional_services)?sel.optional_services:[];if(opts.length){p.push("<div style=\'margin-top:5px;padding-top:4px;border-top:1px dashed #cbd5e1;font-weight:700;font-size:10px;text-transform:uppercase;color:#475569\'>Services &amp; Add-ons</div>");opts.forEach(function(o){var inc=(o.mode==="included"),pr=parseFloat(o.price_usd||0),bs=String(o.charge_basis||"per_group"),tag="";if(inc){tag="<em>Included</em>";}else if(pr>0){var mul=(bs==="per_person")?ad:1;optSum+=pr*mul;var sfx=(bs==="per_person")?"/pp":(bs==="per_day"?"/day":(bs==="per_hour"?"/hr":(bs==="per_group"?"/group":"/svc")));tag="<em>$"+pr.toFixed(2)+" "+sfx+(mul>1?" (&times;"+mul+")":"")+"</em>";}else{tag="<em>On confirmation</em>";}p.push("<div><strong>"+(o.category==="visa"?"visa":"service")+":</strong> "+o.label+" &middot; "+tag+"</div>");});if(optSum>0){p.push("<div style=\'margin-top:4px;padding-top:4px;border-top:1px solid #cbd5e1;font-weight:700;color:#0f2e4a\'>Optional add-ons estimate: $"+optSum.toFixed(2)+" <span style=\'font-weight:400;font-size:10px;color:#475569\'>(indicative, separate from base quote)</span></div>");}}b.innerHTML=p.length?"<div style=\'font-weight:700;font-size:10px;text-transform:uppercase;color:#475569;margin-bottom:3px\'>Selected Options (Rate #"+sel.rate_id+")</div>"+p.join(""):"";b.style.display=p.length?"block":"none";}function pickRate(tid,rid,occ){if(!rid||rid==="0")return;document.dispatchEvent(new CustomEvent("rate-selection-request",{detail:{tourId:Number(tid)||0,rateId:Number(rid),remove:false}}));document.querySelectorAll("select.shared-form6-rate-selector").forEach(function(rs){if(String(rs.value)!==String(rid)){for(var i=0;i<rs.options.length;i++){if(String(rs.options[i].value)===String(rid)){rs.value=String(rid);rs.dispatchEvent(new Event("change",{bubbles:true}));break;}}}});if(occ){document.querySelectorAll("select.shared-pricing-basis-select").forEach(function(os){if(String(os.value)!==occ){os.value=occ;os.dispatchEvent(new Event("change",{bubbles:true}));}});}}function sync(box,usr,occ){if(!box)return;var rid=box.getAttribute("data-rate-id")||"0",tid=box.getAttribute("data-tour-id")||"0",sel={tour_id:tid,rate_id:rid,stages:{},optional_services:[]};box.querySelectorAll("input.mad4b-opt-service-checkbox:checked").forEach(function(cb){var cd=cb.closest(".mad4b-opt-service-card");if(cd){sel.optional_services.push({key:cb.value,post_id:cd.getAttribute("data-opt-id")||"0",category:cd.getAttribute("data-opt-category")||"service",mode:cd.getAttribute("data-opt-mode")||"optional",label:(cd.querySelector(".mad4b-opt-service-title")?cd.querySelector(".mad4b-opt-service-title").textContent.trim():cb.value),price_usd:parseFloat(cd.getAttribute("data-opt-price")||"0"),charge_basis:cd.getAttribute("data-opt-basis")||"per_group"});}});box.querySelectorAll(".mad4b-stage-group").forEach(function(g){var sk=g.getAttribute("data-stage-key")||"",chk=g.querySelector("input.mad4b-stage-radio:checked");g.querySelectorAll(".mad4b-stage-card").forEach(function(c){c.classList.toggle("is-selected",!!(chk&&c.contains(chk)));});if(!chk)return;var c=chk.closest(".mad4b-stage-card"),u=c?c.querySelector("input.mad4b-stage-unit-radio:checked"):null;sel.stages[sk]={kind:g.getAttribute("data-lodging-kind")||"",property_id:c?c.getAttribute("data-property-id")||"":"",transport_id:c?c.getAttribute("data-transport-id")||"":"",label:(c&&c.querySelector(".mad4b-stage-title")?c.querySelector(".mad4b-stage-title").textContent.trim():""),unit:u?u.value:"",unit_kind:u?u.getAttribute("data-unit-kind")||"":"",unit_amount:u?parseFloat(u.getAttribute("data-unit-amount")||"0"):0,markup_pct:u?parseFloat(u.getAttribute("data-markup-pct")||"0"):0};});window.mad4bStageSelections=window.mad4bStageSelections||{};window.mad4bStageSelections[rid]=sel;var j=JSON.stringify(sel);document.querySelectorAll("form.frm-fluent-form,form.fluentform,form[id^=fluentform_]").forEach(function(f){var inp=f.querySelector("input[name=mad4b_stage_selections]");if(!inp){inp=document.createElement("input");inp.type="hidden";inp.name="mad4b_stage_selections";f.appendChild(inp);}inp.value=j;var r2=f.querySelector("input[name=mad4b_selected_rate_id]");if(!r2){r2=document.createElement("input");r2.type="hidden";r2.name="mad4b_selected_rate_id";f.appendChild(r2);}r2.value=String(rid);if(usr)showSum(f,sel);});if(usr){pickRate(tid,rid,occ||"");Object.keys(sel.stages).forEach(function(sk){var s=sel.stages[sk],oid=Number(s.property_id||s.transport_id||0);if(oid>0)document.dispatchEvent(new CustomEvent("booking-option-selection-change",{detail:{tourId:Number(tid)||0,contextId:Number(rid)||0,stageKey:sk,optionId:oid,selected:true}}));});}document.dispatchEvent(new CustomEvent("mad4b:stage-selection-change",{detail:sel}));}document.addEventListener("change",function(e){var t=e.target;if(!t)return;if(t.matches("input.mad4b-stage-unit-radio")){var c=t.closest(".mad4b-stage-card");if(c){c.querySelectorAll(".mad4b-stage-unit-slide").forEach(function(s){s.classList.toggle("is-unit-selected",s.contains(t));});var p=c.querySelector("input.mad4b-stage-radio");if(p&&!p.checked)p.checked=true;}sync(t.closest(".mad4b-accom-stages-box"),true,occOf(t.value));}else if(t.matches("input.mad4b-stage-radio")){var c2=t.closest(".mad4b-stage-card"),u2=c2?c2.querySelector("input.mad4b-stage-unit-radio:checked"):null;sync(t.closest(".mad4b-accom-stages-box"),true,u2?occOf(u2.value):"");}else if(t.matches("input.mad4b-opt-service-checkbox")){var oc=t.closest(".mad4b-opt-service-card");if(oc)oc.classList.toggle("is-opt-checked",!!t.checked);sync(t.closest(".mad4b-accom-stages-box"),true,"");}else if(t.matches("select.shared-form6-rate-selector")){var bx=document.querySelector(".mad4b-accom-stages-box[data-rate-id=\""+String(t.value)+"\"]");if(bx)sync(bx,false,"");var s2=window.mad4bStageSelections&&window.mad4bStageSelections[String(t.value)];if(s2)document.querySelectorAll("form.frm-fluent-form,form.fluentform,form[id^=fluentform_]").forEach(function(fm){showSum(fm,s2);});}else if(t.matches("input[name*=adult i],input[name*=adults i]")){var f3=t.closest("form"),r3=f3?f3.querySelector("input[name=mad4b_selected_rate_id]"):null,s3=(r3&&window.mad4bStageSelections)?window.mad4bStageSelections[String(r3.value)]:null;if(f3&&s3)showSum(f3,s3);}});document.addEventListener("click",function(e){var btn=e.target&&e.target.closest?e.target.closest(".mad4b-stage-prev,.mad4b-stage-next"):null;if(!btn)return;var sl=btn.closest(".mad4b-stage-group").querySelector(".mad4b-stage-options-slider");if(sl)sl.scrollBy({left:btn.classList.contains("mad4b-stage-next")?300:-300,behavior:"smooth"});});document.querySelectorAll(".mad4b-accom-stages-box").forEach(function(b){sync(b,false,"");});})();</script>';
  }
  $ctx_svc = self::resolve_tour_context_services($tour_id, $pkg_term_id);
  $road_html = '';
  foreach ((array)($ctx_svc['road_transfer_stages'] ?? []) as $rs) {
   $rkey = (string)($rs['stage_key'] ?? '');
   $rname = 'mad4b_stage_' . $rate_id . '_' . $rkey;
   $ropts = (array)($rs['options'] ?? []);
   if (empty($ropts)) continue;
   $rcards = '';
   foreach ($ropts as $ridx => $ro) {
    $rtid = (int)($ro['transport_id'] ?? 0);
    $rtitle = (string)($ro['title'] ?? 'Private Transfer');
    $rchk = ($ridx === 0) ? ' checked="checked"' : '';
    $rsel = ($ridx === 0) ? ' is-selected' : '';
    $rmedia = '';
    $rroute = '';
    if ($rtid > 0) {
     $rgal_ids = [];
     $rthumb = (int)get_post_thumbnail_id($rtid);
     if ($rthumb > 0) $rgal_ids[] = $rthumb;
     $rg_raw = get_post_meta($rtid, 'trans_grid_gallery', true);
     if (is_string($rg_raw) && $rg_raw !== '') {
      foreach (explode(',', $rg_raw) as $gid) { $gid = (int)trim($gid); if ($gid > 0 && !in_array($gid, $rgal_ids, true)) $rgal_ids[] = $gid; }
     }
     if (!empty($rgal_ids)) {
      $rimgs = '';
      foreach (array_slice($rgal_ids, 0, 3) as $gid) {
       $url = wp_get_attachment_image_url($gid, 'medium');
       if ($url) $rimgs .= '<img class="mad4b-stage-thumb" src="' . esc_url($url) . '" alt="' . esc_attr($rtitle) . '" loading="lazy" />';
      }
      if ($rimgs !== '') $rmedia = '<div class="mad4b-stage-gallery-strip">' . $rimgs . '</div>';
     }
     $orig = (string)get_post_meta($rtid, '_mad4b_pdf_route_origin_slug_v1', true);
     if ($orig !== '') $rroute = '<span class="mad4b-stage-spec-pill">' . esc_html(ucwords(str_replace('-', ' ', $orig))) . '</span>';
    }
    $rcards .= '<div class="mad4b-hotel-acc-card mad4b-stage-card' . $rsel . '" data-stage-key="' . esc_attr($rkey) . '" data-transport-id="' . $rtid . '">'
     . '<label class="mad4b-stage-head"><span class="mad4b-stage-title">' . esc_html($rtitle) . '</span>'
     . '<input type="radio" class="mad4b-stage-radio" name="' . esc_attr($rname) . '" value="' . $rtid . '"' . $rchk . ' /></label>'
     . $rmedia
     . '<div class="mad4b-hotel-acc-bar"><div class="mad4b-hotel-acc-meta"><span class="mad4b-hotel-delta-badge is-missing">Itinerary Qualified</span><span class="mad4b-hotel-star-tag">' . esc_html(ucwords(str_replace('-',' ',(string)($ro['type']??'road-transfer')))) . '</span><span class="mad4b-stage-spec-pill">On confirmation</span>' . $rroute . '</div></div></div>';
   }
   if ($road_html === '') { $road_html .= '<div class="mad4b-timeline-subhead" style="margin:12px 0 6px;padding:5px 10px;border-left:3px solid #ea580c;background:#fff7ed;color:#9a3412;font-size:11px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;border-radius:0 6px 6px 0">Transportation Stages &middot; Road Transfers (Point-to-Point)</div>'; }
   $road_html .= '<div class="mad4b-stage-group is-road_transfer" data-stage-key="' . esc_attr($rkey) . '" data-lodging-kind="road_transfer">'
    . '<div class="mad4b-stage-group-head"><span class="mad4b-stage-group-title">' . esc_html((string)($rs['label']??'Road Transfer')) . '</span>'
    . '<div class="mad4b-stage-group-right"><span class="mad4b-stage-count">' . count($ropts) . ' opt</span><span class="mad4b-stage-group-kind is-road_transfer">' . esc_html((string)($rs['badge']??'Road Transfer')) . '</span></div></div>'
    . '<div class="mad4b-stage-options-slider">' . $rcards . '</div></div>';
  }
  $opt_html = '';
  $opt_list = (array)($ctx_svc['optional_services'] ?? []);
  if (!empty($opt_list)) {
   $ocards = '';
   foreach ($opt_list as $os) {
    $is_inc = (($os['inclusion_mode'] ?? 'optional') === 'included');
    $ochk = ($is_inc || !empty($os['default_checked'])) ? ' checked="checked"' : '';
    $odis = $is_inc ? ' disabled="disabled"' : '';
    $ocls = $is_inc ? ' is-opt-included is-opt-checked' : (!empty($os['default_checked']) ? ' is-opt-checked' : '');
    $ocat = (string)($os['category'] ?? 'service');
    $ocards .= '<label class="mad4b-opt-service-card' . $ocls . '" data-opt-key="' . esc_attr((string)$os['key']) . '" data-opt-id="' . (int)$os['post_id'] . '" data-opt-category="' . esc_attr($ocat) . '" data-opt-mode="' . esc_attr((string)($os['inclusion_mode']??'optional')) . '" data-opt-price="' . esc_attr((string)$os['price_usd']) . '" data-opt-basis="' . esc_attr((string)$os['charge_basis']) . '">'
     . '<input type="checkbox" class="mad4b-opt-service-checkbox" name="mad4b_opt_services_' . $rate_id . '[]" value="' . esc_attr((string)$os['key']) . '"' . $ochk . $odis . ' />'
     . '<span class="mad4b-opt-service-body"><span class="mad4b-opt-service-title">' . esc_html((string)$os['label']) . '</span>'
     . '<span class="mad4b-opt-service-meta"><span class="mad4b-opt-cat-badge is-' . esc_attr($ocat) . '">' . esc_html($ocat==='visa'?'Entry Visa':'Meet & Assist') . '</span>'
     . '<span class="mad4b-opt-mode-badge is-' . ($is_inc?'included':'optional') . '">' . ($is_inc?'Included':'Optional') . '</span>'
     . '<span class="mad4b-opt-price-pill">' . esc_html((string)$os['price_label']) . '</span></span></span></label>';
   }
   $opt_html = '<div class="mad4b-opt-services-group" data-rate-id="' . $rate_id . '" data-tier="' . esc_attr((string)$ctx_svc['tier']) . '">'
    . '<div class="mad4b-stage-group-head"><span class="mad4b-stage-group-title">Included &amp; Optional Services · ' . esc_html(ucfirst((string)$ctx_svc['tier'])) . '</span>'
    . '<div class="mad4b-stage-group-right"><span class="mad4b-stage-count">' . count($opt_list) . ' opt</span><span class="mad4b-stage-group-kind is-optional">Checkbox</span></div></div>'
    . '<div class="mad4b-opt-services-grid">' . $ocards . '</div></div>';
  }
  return $css . '<div class="mad4b-accom-stages-box" data-tour-id="' . $tour_id . '" data-rate-id="' . $rate_id . '" data-pkg-term="' . $pkg_term_id . '" data-ssr-ready="1" data-qualified-source="itinerary_city_pkg">'
   . '<div class="mad4b-accom-stages-heading">Accommodation &amp; Transportation Stages · Select Options</div>'
   . $rows . $road_html . $opt_html . '</div>';
 }
}
MAD4B_Package_Ops_Control_V1::boot();

 if (function_exists('add_filter') && !defined('MAD4B_EXCL_TAGS_HOOKED_V1')) {
  define('MAD4B_EXCL_TAGS_HOOKED_V1', 1);
  if (!function_exists('mad4b_resolve_excluded_tier_tags_v1')) {
   function mad4b_resolve_excluded_tier_tags_v1(string $text): array {
    $clean = trim(wp_strip_all_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
    if ($clean === '') return [];
    $policy = class_exists('MAD4B_Package_Ops_Control_V1') ? MAD4B_Package_Ops_Control_V1::get_optional_services_policy() : [];
    $tier_map = (array)($policy['tier_inclusions'] ?? []);
    $order = ['silver' => 'Silver', 'gold' => 'Gold', 'platinum' => 'Platinum', 'diamond' => 'Diamond'];
    $key = '';
    if (preg_match('/\b(entry\s+)?visa\b/i', $clean) || preg_match('/تأشير|فيزا/u', $clean)) {
     $key = 'entry_visa';
    } elseif (preg_match('/meet\s*(&|and)\s*assist|airport\s+assist/i', $clean)) {
     $key = 'op_arrival_airport';
    } elseif (preg_match('/train\s+station\s+assist/i', $clean)) {
     $key = 'op_train_station';
    } elseif (preg_match('/cruise\s+(embark|disembark)/i', $clean)) {
     $key = 'op_cruise_embark';
    }
    $tags = [];
    if ($key !== '') {
     $inc = [];
     $opt = [];
     foreach ($order as $slug => $label) {
      $mode = (string)($tier_map[$slug][$key] ?? '');
      if ($mode === 'included') $inc[] = $label;
      elseif ($mode === 'optional') $opt[] = $label;
     }
     if (!empty($inc)) {
      $tags[] = ['kind' => 'included', 'label' => 'Included in ' . implode(' · ', $inc)];
     }
     if (!empty($opt)) {
      $tags[] = ['kind' => 'optional', 'label' => 'Optional: ' . implode(' · ', $opt)];
     }
    } elseif (preg_match('/\boptional\s+tours?\b/i', $clean)) {
     $tags[] = ['kind' => 'addon', 'label' => 'Available as add-on'];
    }
    return $tags;
   }
  }
  add_filter('elementor/widget/render_content', function($content, $widget) {
   if (!is_object($widget) || !method_exists($widget, 'get_name')) return $content;
   $name = $widget->get_name();
   $settings = method_exists($widget, 'get_settings_for_display') ? (array)$widget->get_settings_for_display() : [];
   if ($name === 'jet-listing-grid' && (string)($settings['lisitng_id'] ?? '') === '15188') {
    $css = '<style id="mad4b-excl-tier-tags-css">'
     . '.mad4b-excl-tier-tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:5px;}'
     . '.mad4b-excl-tier-tag{display:inline-flex;align-items:center;font-size:11px;font-weight:700;line-height:1.2;padding:3px 8px;border-radius:999px;letter-spacing:.01em;}'
     . '.mad4b-excl-tier-tag.is-included{background:#183747;color:#fff;}'
     . '.mad4b-excl-tier-tag.is-optional{background:#F6ECDD;color:#A15C00;border:1px solid #DFB985;}'
     . '.mad4b-excl-tier-tag.is-addon{background:#EEF3F6;color:#183747;border:1px solid #CBD6DD;}'
     . '</style>';
    $updated = preg_replace_callback(
     '/(<div[^>]*class="[^"]*jet-listing-grid__item[^"]*"[^>]*>)(.*?)(<\/div>\s*(?=<div[^>]*class="[^"]*jet-listing-grid__item|<\/div>))/is',
     function($m) {
      $tags = mad4b_resolve_excluded_tier_tags_v1($m[2]);
      if (empty($tags)) return $m[0];
      $badges = '<div class="mad4b-excl-tier-tags">';
      foreach ($tags as $t) {
       $badges .= '<span class="mad4b-excl-tier-tag is-' . esc_attr($t['kind']) . '">' . esc_html($t['label']) . '</span>';
      }
      $badges .= '</div>';
      return $m[1] . $m[2] . $badges . $m[3];
     },
     $content
    );
    if (is_string($updated) && strpos($updated, 'mad4b-excl-tier-tags') !== false) {
     return $css . $updated;
    }
   }
   return $content;
  }, 20, 2);

  add_action('wp_head', function() {
   echo '<style id="mad4b-make-it-yours-cta-css">'
    . '.mad4b-make-it-yours-cta{cursor:pointer;transition:transform .15s ease,opacity .15s ease;}'
    . '.mad4b-make-it-yours-cta:hover{opacity:.92;transform:translateY(-1px);}'
    . '.mad4b-make-it-yours-cta a{text-decoration:none;color:inherit;}'
    . '.mad4b-make-it-yours-action-cue{display:inline-flex;align-items:center;gap:6px;margin-top:8px;font-size:13px;font-weight:700;color:#183747;text-decoration:none;}'
    . '.mad4b-make-it-yours-action-cue:hover{color:#A15C00;}'
    . '</style>';
  }, 99);
 }

}

// MAD4B Native Operational Services Pricing & Tier Controls
add_action('init', static function () {
 foreach (['_mad4b_os_cost_state'=>'string','_mad4b_os_service_unit'=>'string','_mad4b_os_unit_price_usd'=>'number','_mad4b_os_currency'=>'string','_mad4b_os_charge_basis'=>'string','_mad4b_os_category'=>'string','_mad4b_os_auto_signal'=>'string','_mad4b_os_default_checked'=>'string'] as $k=>$t) {
  register_post_meta('operational-services', $k, ['type'=>$t,'single'=>true,'show_in_rest'=>true,'auth_callback'=>static fn()=>current_user_can('edit_posts')]);
 }
}, 25);

add_action('add_meta_boxes_operational-services', static function () {
 add_meta_box('mad4b-os-native-pricing', 'MAD4B Pricing & Package Tier Rules (Native)', static function ($post) {
  wp_nonce_field('mad4b_os_native_save', 'mad4b_os_native_nonce');
  $g = static fn($k,$d='') => get_post_meta($post->ID,$k,true)!=='' ? get_post_meta($post->ID,$k,true) : $d;
  echo '<div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px">';
  echo '<label><b>Cost State</b><br><select name="_mad4b_os_cost_state" style="width:100%">';
  foreach (['unpriced'=>'Unpriced','priced'=>'Priced','included_only'=>'Included Only'] as $k=>$l) echo '<option value="'.$k.'"'.selected($g('_mad4b_os_cost_state','unpriced'),$k,false).'>'.$l.'</option>';
  echo '</select></label><label><b>Unit Price</b><br><input type="number" step="0.01" min="0" name="_mad4b_os_unit_price_usd" value="'.esc_attr($g('_mad4b_os_unit_price_usd','0')).'" style="width:100%"></label>';
  echo '<label><b>Currency</b><br><select name="_mad4b_os_currency" style="width:100%">';
  foreach (['USD','EUR','EGP','GBP'] as $c) echo '<option value="'.$c.'"'.selected($g('_mad4b_os_currency','USD'),$c,false).'>'.$c.'</option>';
  echo '</select></label><label><b>Charge Basis</b><br><select name="_mad4b_os_charge_basis" style="width:100%">';
  foreach (['per_service'=>'Per Service','per_group'=>'Per Group','per_person'=>'Per Person','per_day'=>'Per Day','per_hour'=>'Per Hour'] as $k=>$l) echo '<option value="'.$k.'"'.selected($g('_mad4b_os_charge_basis',$g('_mad4b_os_service_unit','per_service')),$k,false).'>'.$l.'</option>';
  echo '</select></label><label><b>Category</b><br><select name="_mad4b_os_category" style="width:100%">';
  foreach (['representative'=>'Meet & Assist','visa'=>'Entry Visa','operational'=>'Operational','addon'=>'Add-on'] as $k=>$l) echo '<option value="'.$k.'"'.selected($g('_mad4b_os_category','representative'),$k,false).'>'.$l.'</option>';
  echo '</select></label><label><b>Auto-Signal</b><br><select name="_mad4b_os_auto_signal" style="width:100%">';
  foreach (['manual'=>'Manual','always'=>'Always','arrival_airport'=>'Arrival Airport','departure_airport'=>'Departure Airport','train_station'=>'Train Station','cruise_embark'=>'Cruise Embark','hotel_checkin'=>'Hotel Check-in'] as $k=>$l) echo '<option value="'.$k.'"'.selected($g('_mad4b_os_auto_signal','manual'),$k,false).'>'.$l.'</option>';
  echo '</select></label></div><p style="margin-top:10px;color:#475569"><i>Package tier rules (Optional / Included / Hidden) are managed natively on <b>Package Levels</b> term meta (<code>mad4b_package_service_rules_v1</code>).</i></p><p><label><input type="checkbox" name="_mad4b_os_default_checked" value="1"'.checked($g('_mad4b_os_default_checked','0'),'1',false).'> Default checked when optional</label></p>';
 }, 'operational-services', 'normal', 'high');
});

add_action('save_post_operational-services', static function ($id) {
 if (!isset($_POST['mad4b_os_native_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_os_native_nonce'])),'mad4b_os_native_save') || (defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE) || !current_user_can('edit_post',$id)) return;
 $cs=sanitize_key((string)($_POST['_mad4b_os_cost_state']??'unpriced')); update_post_meta($id,'_mad4b_os_cost_state',in_array($cs,['unpriced','priced','included_only'],true)?$cs:'unpriced');
 update_post_meta($id,'_mad4b_os_unit_price_usd',max(0.0,(float)($_POST['_mad4b_os_unit_price_usd']??0)));
 $cur=strtoupper(sanitize_text_field((string)($_POST['_mad4b_os_currency']??'USD'))); update_post_meta($id,'_mad4b_os_currency',in_array($cur,['USD','EUR','EGP','GBP'],true)?$cur:'USD');
 $bs=sanitize_key((string)($_POST['_mad4b_os_charge_basis']??'per_service')); $bs=in_array($bs,['per_service','per_group','per_person','per_day','per_hour'],true)?$bs:'per_service';
 update_post_meta($id,'_mad4b_os_charge_basis',$bs); update_post_meta($id,'_mad4b_os_service_unit',$bs);
 $cat=sanitize_key((string)($_POST['_mad4b_os_category']??'representative')); update_post_meta($id,'_mad4b_os_category',in_array($cat,['representative','visa','operational','addon'],true)?$cat:'representative');
 $sig=sanitize_key((string)($_POST['_mad4b_os_auto_signal']??'manual')); update_post_meta($id,'_mad4b_os_auto_signal',in_array($sig,['manual','always','arrival_airport','departure_airport','train_station','cruise_embark','hotel_checkin'],true)?$sig:'manual');
 update_post_meta($id,'_mad4b_os_default_checked',!empty($_POST['_mad4b_os_default_checked'])?'1':'0');
});

add_shortcode('mad4b_optional_services_listing', static function ($atts) {
 $a=shortcode_atts(['tour_id'=>0,'pkg_term_id'=>0],$atts); $tid=(int)$a['tour_id']?:(int)get_the_ID();
 if ($tid<1||!class_exists('MAD4B_Package_Ops_Control_V1')) return '';
 $ctx=MAD4B_Package_Ops_Control_V1::resolve_tour_context_services($tid,(int)$a['pkg_term_id']); $svcs=(array)($ctx['optional_services']??[]);
 if (!$svcs) return '';
 $out='<div class="mad4b-opt-services-group" data-source="native-operational-services-cpt"><div class="mad4b-stage-group-head"><span>Included &amp; Optional Services &middot; '.esc_html(ucfirst((string)($ctx['tier']??'silver'))).'</span><span class="mad4b-stage-count">'.count($svcs).' opt</span></div><div class="mad4b-opt-services-grid">';
 foreach ($svcs as $sv) {
  $inc=(($sv['inclusion_mode']??'optional')==='included'); $cat=(string)($sv['category']??'representative');
  $out.='<label class="mad4b-opt-service-card'.($inc?' is-opt-included is-opt-checked':'').'" data-opt-id="'.(int)($sv['post_id']??0).'" data-opt-category="'.esc_attr($cat).'" data-opt-basis="'.esc_attr($sv['charge_basis']??'per_group').'" data-opt-mode="'.esc_attr($sv['inclusion_mode']??'optional').'" data-opt-price="'.esc_attr((string)($sv['price_usd']??0)).'"><input type="checkbox" class="mad4b-opt-service-checkbox" value="'.esc_attr($sv['key']??'').'"'.($inc?' checked disabled':'').'><span class="mad4b-opt-service-body"><span class="mad4b-opt-service-title">'.esc_html($sv['label']??'').'</span><span class="mad4b-opt-service-meta"><span class="mad4b-opt-cat-badge'.($cat==='visa'?' is-visa':'').'">'.($cat==='visa'?'Entry Visa':'Meet &amp; Assist').'</span><span class="mad4b-opt-mode-badge is-'.($inc?'included':'optional').'">'.($inc?'Included':'Optional').'</span><span class="mad4b-opt-price-pill">'.esc_html($sv['price_label']??'').'</span></span></span></label>';
 }
 return $out.'</div></div>';
});


// MAD4B Native Package Levels Term Meta (mad4b_package_service_rules_v1)
add_action('init', static function () {
 register_term_meta('package_levels', 'mad4b_package_service_rules_v1', [
  'type' => 'object', 'single' => true, 'show_in_rest' => true,
  'auth_callback' => static fn() => current_user_can('manage_categories'),
 ]);
}, 25);

add_action('package_levels_edit_form_fields', static function ($term) {
 $rules = get_term_meta((int)$term->term_id, 'mad4b_package_service_rules_v1', true);
 if (!is_array($rules)) $rules = [];
 $keys = ['op_arrival_airport'=>'Airport Meet & Assist','op_train_station'=>'Train Station Assistance','op_cruise_embark'=>'Cruise Embarkation Support','op_departure_airport'=>'Airport Departure Assistance','entry_visa'=>'Egypt Entry Visa Assistance'];
 wp_nonce_field('mad4b_pkg_svc_rules_save', 'mad4b_pkg_svc_rules_nonce');
 echo '<tr class="form-field"><th scope="row"><label>Service Inclusion Rules</label></th><td><div style="display:grid;grid-template-columns:repeat(2,minmax(0,260px));gap:10px">';
 foreach ($keys as $k => $lbl) {
  $val = (string)($rules[$k] ?? 'optional');
  echo '<label><b>'.esc_html($lbl).'</b><br><select name="mad4b_pkg_svc_rules['.esc_attr($k).']" style="width:100%">';
  foreach (['optional'=>'Optional (Checkbox)','included'=>'Included (Locked)','hidden'=>'Hidden'] as $m => $ml) echo '<option value="'.$m.'"'.selected($val,$m,false).'>'.$ml.'</option>';
  echo '</select></label>';
 }
 echo '</div><p class="description">Stored natively as term meta <code>mad4b_package_service_rules_v1</code>.</p></td></tr>';
});

add_action('edited_package_levels', static function ($term_id) {
 if (!isset($_POST['mad4b_pkg_svc_rules_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_pkg_svc_rules_nonce'])), 'mad4b_pkg_svc_rules_save') || !current_user_can('manage_categories')) return;
 $raw = (array)($_POST['mad4b_pkg_svc_rules'] ?? []);
 $clean = [];
 foreach ($raw as $k => $v) {
  $sk = sanitize_key((string)$k); $sv = sanitize_key((string)$v);
  if ($sk !== '' && in_array($sv, ['optional','included','hidden'], true)) $clean[$sk] = $sv;
 }
 update_term_meta((int)$term_id, 'mad4b_package_service_rules_v1', $clean);
});


// --- Native Transport Cost & Sheet Sync Meta Box (parity with Tour Cost tab) ---
add_action('init', static function () {
 $fields = [
  'trans_start_cost' => 'number',
  'trans_cost_currency' => 'string',
  'trans_cost_basis' => 'string',
  'trans_profit_override_mode' => 'string',
  'trans_profit_override_percent' => 'number',
  'trans_cost_source_sheet_id' => 'string',
  'trans_cost_source_gid' => 'string',
  'trans_cost_source_tab_name' => 'string',
  'trans_cost_source_row_start' => 'integer',
  'trans_cost_source_price_col' => 'string',
  'trans_cost_source_currency_col' => 'string',
  'trans_cost_source_basis_col' => 'string',
  'trans_cost_source_row_hash' => 'string',
  'trans_cost_last_synced_at' => 'string',
  'trans_cost_sync_status' => 'string',
 ];
 foreach ($fields as $k => $type) {
  register_post_meta('transportations', $k, [
   'type' => $type,
   'single' => true,
   'show_in_rest' => true,
   'auth_callback' => static function () { return current_user_can('edit_posts'); },
  ]);
 }
}, 25);

