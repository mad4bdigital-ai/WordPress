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
  add_action('admin_footer-post.php', [self::class, 'render_editor_overnight_gate']);
  add_action('admin_footer-post-new.php', [self::class, 'render_editor_overnight_gate']);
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

 public static function hotel_alternatives_public(int $tour_id, int $rate_id, int $adults = 2, string $currency = 'USD'): array {
  $cur = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD';
  if ($rate_id < 1 || get_post_type($rate_id) !== 'tour-rates') return ['status'=>'invalid_rate','items'=>[]];
  $raw = get_post_meta($rate_id, 'related_properties_id', true);
  $arr = is_array($raw) ? $raw : (is_string($raw) && $raw !== '' ? (array)(maybe_unserialize($raw) ?: explode(',', $raw)) : []);
  $ids = array_values(array_unique(array_filter(array_map('intval', $arr), static fn($i):bool => $i > 0)));
  if (!$ids) return ['status'=>'ok','currency'=>$cur,'fx_usd_to_target'=>1.0,'items'=>[]];
  $fx = function_exists('pricing_public_fx_rate') ? (float)(pricing_public_fx_rate('USD', $cur) ?: 1.0) : 1.0;
  $base_id = $ids[0];
  $base_dbl = (float)get_post_meta($base_id, 'property_double_cost', true);
  $markup = 1.2; // fallback matches 20% dynamic dimension baseline when engine unavailable
  $nights = 1;
  $plan = $tour_id > 0 ? get_post_meta($tour_id, '_mad4b_package_accommodation_source_plan_v1', true) : [];
  if (is_array($plan) && !empty($plan['stages'][0]['nights'])) $nights = max(1, (int)$plan['stages'][0]['nights']);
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
   $pfx = function_exists('pricing_public_fx_rate') ? (float)(pricing_public_fx_rate($pcur, $cur) ?: 1.0) : 1.0;
   $units = [];
   foreach (['single'=>[$s_cost,'Single'],'double'=>[$d_cost,'Double'],'triple'=>[$t_cost,'Triple']] as $uk => [$uc, $ul]) {
    if ($uc <= 0) continue;
    $amt = round($uc * $markup * $pfx, 2);
    $units[] = ['occupancy'=>$uk,'label'=>$ul.' '.($is_cruise?'Cabin':'Room'),'amount'=>$amt,'currency'=>$cur];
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
   } elseif ($has_cost && $base_dbl > 0 && $d_cost > 0) {
    $delta = round(($d_cost - $base_dbl) * $markup * $nights * $adults * $pfx, 2);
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
    'currency'=>$cur,
    'units'=>$units,
    'meals'=>array_values($meals),
   ];
  }
    $stages_out = [];
  $cruise_raw = get_post_meta($rate_id, '_mad4b_cruise_stage_property_ids_v1', true);
  $cruise_arr = is_array($cruise_raw) ? $cruise_raw : (is_string($cruise_raw) && $cruise_raw !== '' ? (array)(maybe_unserialize($cruise_raw) ?: explode(',', $cruise_raw)) : []);
  $cruise_ids = array_values(array_unique(array_filter(array_map('intval', $cruise_arr), static fn($i):bool => $i > 0)));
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
  if($_SERVER['REQUEST_METHOD']==='POST'&&check_admin_referer('mad4b_formulas_save')){$et=isset($_POST['mad4b_elig_types'])&&is_array($_POST['mad4b_elig_types'])?array_values(array_map('sanitize_key',wp_unslash($_POST['mad4b_elig_types']))):[];$fc=get_option(self::FORMULA_OPT,[]);$fc['overnight_eligible_tour_types']=$et;update_option(self::FORMULA_OPT,$fc,false);self::save_formulas(['hotel_delta_tax_mode'=>sanitize_key($_POST['hotel_delta_tax_mode']??'pre_tax'),'hotel_delta_nights_mode'=>sanitize_key($_POST['hotel_delta_nights_mode']??'first_stage'),'hotel_delta_markup_source'=>sanitize_key($_POST['hotel_delta_markup_source']??'dynamic_dimension'),'hotel_delta_custom_markup_percent'=>(float)($_POST['hotel_delta_custom_markup_percent']??20),'tour_rate_pricing_mode'=>sanitize_key($_POST['tour_rate_pricing_mode']??'manual')]);echo '<div class="notice notice-success"><p>Saved.</p></div>';}
  $f=self::get_formulas();echo '<div class="wrap"><h1>Pricing Formulas &amp; Modes</h1><form method="post">';wp_nonce_field('mad4b_formulas_save');
  echo '<table class="form-table"><tr><th>Tax Mode</th><td><select name="hotel_delta_tax_mode"><option value="pre_tax" '.selected($f['hotel_delta_tax_mode'],'pre_tax',false).'>Pre-tax</option><option value="post_tax" '.selected($f['hotel_delta_tax_mode'],'post_tax',false).'>Post-tax</option></select></td></tr>';
  echo '<tr><th>Nights Mode</th><td><select name="hotel_delta_nights_mode"><option value="first_stage" '.selected($f['hotel_delta_nights_mode'],'first_stage',false).'>First stage</option><option value="sum_matching_city_stages" '.selected($f['hotel_delta_nights_mode'],'sum_matching_city_stages',false).'>Sum matching city stages</option></select></td></tr>';
  echo '<tr><th>Markup Source</th><td><select name="hotel_delta_markup_source"><option value="dynamic_dimension" '.selected($f['hotel_delta_markup_source'],'dynamic_dimension',false).'>Dynamic dimension</option><option value="custom_percent" '.selected($f['hotel_delta_markup_source'],'custom_percent',false).'>Custom %</option></select></td></tr>';
  echo '<tr><th>Custom Markup %</th><td><input type="number" step="0.1" name="hotel_delta_custom_markup_percent" value="'.esc_attr((string)$f['hotel_delta_custom_markup_percent']).'"></td></tr>';
  echo '<tr><th>Tour Rate Mode</th><td><select name="tour_rate_pricing_mode"><option value="manual" '.selected($f['tour_rate_pricing_mode'],'manual',false).'>Manual</option><option value="auto_components" '.selected($f['tour_rate_pricing_mode'],'auto_components',false).'>Auto components</option></select></td></tr>';
  echo '<tr><th>Property Fallback</th><td><code>'.esc_html(implode(' -> ',(array)$f['property_cost_resolution_chain'])).'</code></td></tr></table><p class="submit"><button class="button button-primary">Save</button></p></form></div>';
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
  WP_CLI::error('Use: status | package-rules (list|set|resolve) | rate-properties sync --tour=<id> [--apply]');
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
 public static function render_editor_overnight_gate(): void {
  $scr = function_exists('get_current_screen') ? get_current_screen() : null;
  if (!$scr || $scr->post_type !== 'tours-and-activities') return;
  $elig = self::overnight_eligible_tour_types();
  $terms = get_terms(['taxonomy'=>'tour-types','hide_empty'=>false]);
  $elig_ids = [];
  if (!is_wp_error($terms)) {
   foreach ($terms as $t) { if (in_array($t->slug, $elig, true)) $elig_ids[] = (int)$t->term_id; }
  }
  echo '<script>(function(){const E=' . wp_json_encode($elig_ids) . ';function sync(){const box=document.querySelector("#tour-typeschecklist,#taxonomy-tour-types");if(!box)return;const checked=[...box.querySelectorAll("input[type=checkbox]:checked")].map(i=>Number(i.value));const show=checked.length===0||checked.some(v=>E.includes(v));document.querySelectorAll("[data-field-name=\"mad4b_overnight_kind\"],[data-field-name=\"mad4b_overnight_destination\"],.cx-control-mad4b_overnight_kind,.cx-control-mad4b_overnight_destination").forEach(el=>{el.style.display=show?"":"none";});}document.addEventListener("change",e=>{if(e.target&&e.target.closest&&e.target.closest("#tour-typeschecklist,#taxonomy-tour-types"))sync();});if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",sync);else sync();setTimeout(sync,800);})();</script>';
 }
}
}
