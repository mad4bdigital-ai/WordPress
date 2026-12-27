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
