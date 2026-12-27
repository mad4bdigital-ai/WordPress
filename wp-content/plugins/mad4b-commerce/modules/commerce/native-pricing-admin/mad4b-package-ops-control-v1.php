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

 public static function boot(): void {
  add_action('rest_api_init', [self::class, 'register_rest_routes']);
  add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
  add_filter('mad4b_pricing_ops_mcp_tools', [self::class, 'mcp_tools_manifest']);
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
  register_rest_route(self::REST_NS, '/ops/hotel-alternatives', ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::hotel_alternatives_public((int)$q->get_param('tour_id'),(int)$q->get_param('rate_id'),max(1,(int)$q->get_param('adults')),strtoupper((string)$q->get_param('currency'))?:'USD'),200)]);
  register_rest_route(self::REST_NS, '/ops/charm-pricing', [
   ['methods'=>'GET','permission_callback'=>$a,'callback'=>static fn(WP_REST_Request $q)=>new WP_REST_Response(self::get_charm_pricing((int)$q->get_param('tour_id')),200)],
   ['methods'=>'POST','permission_callback'=>$a,'callback'=>[self::class,'rest_save_charm_pricing']],
  ]);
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

 public static function resolve_package_markup(int $tour_id, int $rate_id = 0, float $base = 0.0): array {
  $dim = get_option(self::DIM_OPTION, []);
  $pkg = $rate_id > 0 ? (int)get_post_meta($rate_id,'related_package_term_id',true) : 0;
  if ($rate_id > 0 && $base <= 0.0) $base = (float)get_post_meta($rate_id,'double_price',true);
  $out = ['tour_id'=>$tour_id,'rate_id'=>$rate_id,'package_term_id'=>$pkg,'base_amount'=>round($base,2),'adjusted_amount'=>round($base,2),'increase_percent'=>0.0,'factor_percent'=>100.0,'source'=>'manual_fallback','reason'=>'no_enabled_package_rule'];
  if (!is_array($dim) || empty($dim['enabled']) || empty($dim['commercial_active'])) { $out['reason'] = 'dynamic_policy_disabled'; return $out; }
  $rules = is_array($dim['package_rules'] ?? null) ? $dim['package_rules'] : [];
  if (!$rules) { $out['reason'] = 'package_rules_empty'; return $out; }
  $tids = $pkg > 0 ? [$pkg] : (taxonomy_exists('package_levels') ? wp_get_post_terms($tour_id,'package_levels',['fields'=>'ids']) : []);
  if (is_wp_error($tids) || !is_array($tids) || !$tids) { $out['reason'] = 'no_package_level_term'; return $out; }
  $tids = array_map('intval', $tids); $best = null;
  foreach ($rules as $r) {
   if (!is_array($r) || empty($r['enabled']) || !in_array((int)($r['term_id']??0),$tids,true)) continue;
   $pr = (int)($r['priority']??0); $pc = (float)($r['increase_percent']??0);
   if ($best===null || $pr>(int)($best['priority']??0) || ($pr===(int)($best['priority']??0) && $pc>(float)($best['increase_percent']??0))) $best = $r;
  }
  if ($best === null) { $out['reason'] = 'no_matching_enabled_package_rule'; return $out; }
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
  if (!empty($st['manual_fallback_active'])) {
   $alerts[] = ['code'=>'package_rules_unconfigured','severity'=>'warning','message'=>'No enabled package_rules in mad4b_dynamic_dimension_markup_v1; manual_fallback is active.'];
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
     if ($sc === '' && $ss === '') {
      $alerts[] = ['code'=>'rate_property_missing_cost','severity'=>'warning','tour_id'=>(int)$tid,'rate_id'=>(int)$row['rate_id'],'property_id'=>(int)$pid,'title'=>get_the_title((int)$pid)];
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
  return ['status'=>'ok','tour_id'=>$tour_id,'rate_id'=>$rate_id,'currency'=>$cur,'fx_usd_to_target'=>$fx,'nights'=>$nights,'adults'=>$adults,'items'=>$items];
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
}
MAD4B_Package_Ops_Control_V1::boot();
}
