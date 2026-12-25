<?php
/**
 * Local Lab only — unified indicative tour price for single and listing views.
 * Never updates stored prices, currency settings, Rates or orders.
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_resolve_dimension_rule_v1')) {
 function mad4b_resolve_dimension_rule_v1(array $matched, string $taxonomy = 'tour-types', string $conflict_mode = 'priority_then_max'): ?array {
  if (!$matched) return null;
  if (count($matched) === 1) return reset($matched);

  // 1. Remove any matched term that is an ancestor of another matched term (deepest child wins).
  $ancestors = [];
  foreach (array_keys($matched) as $mtid) {
   foreach ((array)get_ancestors((int)$mtid, $taxonomy, 'taxonomy') as $anc) {
    $ancestors[(int)$anc] = true;
   }
  }
  $deepest = array_diff_key($matched, $ancestors);
  if ($deepest) $matched = $deepest;
  if (count($matched) === 1) return reset($matched);

  // 2. Resolve remaining sibling conflicts using configured policy mode.
  $mode = in_array($conflict_mode, ['priority_then_max', 'max_margin', 'strict'], true) ? $conflict_mode : 'priority_then_max';
  if ($mode === 'strict') return null;

  $rules = array_values($matched);
  usort($rules, static function (array $a, array $b) use ($mode): int {
   if ($mode === 'max_margin') {
    $by_pct = ((float)($b['increase_percent'] ?? 0)) <=> ((float)($a['increase_percent'] ?? 0));
    if ($by_pct !== 0) return $by_pct;
    $by_prio = ((int)($b['priority'] ?? 0)) <=> ((int)($a['priority'] ?? 0));
    if ($by_prio !== 0) return $by_prio;
   } else {
    $by_prio = ((int)($b['priority'] ?? 0)) <=> ((int)($a['priority'] ?? 0));
    if ($by_prio !== 0) return $by_prio;
    $by_pct = ((float)($b['increase_percent'] ?? 0)) <=> ((float)($a['increase_percent'] ?? 0));
    if ($by_pct !== 0) return $by_pct;
   }
   return ((int)($a['term_id'] ?? 0)) <=> ((int)($b['term_id'] ?? 0));
  });
  return $rules[0] ?? null;
 }
}

// The public indicative price badge is a read-only presentation provider.
// Do not load financial booking/supplier mutation adapters for tenant sites.
$mad4b_public_price_commerce=defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED===true;
$mad4b_public_price_presentation=defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED===true;
if (!$mad4b_public_price_commerce && !$mad4b_public_price_presentation) return;


foreach(['clean_post_cache','added_post_meta','updated_post_meta','deleted_post_meta','set_object_terms'] as $mad4b_price_event){
 add_action($mad4b_price_event,static function(){ $GLOBALS['mad4b_pricing_request_revision_v1']=(int)($GLOBALS['mad4b_pricing_request_revision_v1']??0)+1; },1);
}


/**
 * Resolve active dynamic cost mapping for tours-and-activities from MAD4B_Cost_Source_Registry_V1.
 * Read-only; never mutates posts, meta, rates, or options.
 */
function mad4b_tour_cost_active_mapping_v1(): ?array {
 if (!class_exists('MAD4B_Cost_Source_Registry_V1', false)) return null;
 $mappings = MAD4B_Cost_Source_Registry_V1::mappings();
 $fallback = null;
 foreach ($mappings as $key => $m) {
  if (!is_array($m) || ($m['kind'] ?? '') !== 'post_type' || ($m['slug'] ?? '') !== 'tours-and-activities') continue;
  if (empty($m['amount_field']) || !is_string($m['amount_field'])) continue;
  $entry = $m + ['mapping_key' => (string)$key];
  if (($m['component_key'] ?? '') === 'tour_start_cost') return $entry;
  if ($fallback === null) $fallback = $entry;
 }
 return $fallback;
}

/**
 * Compute dynamic selling price from the mapped tour start cost + company profit policy + enabled dynamic dimensions.
 * Read-only; returns null when the tour has no valid mapped cost so legacy start_price fallback stays intact.
 */

function mad4b_tour_profit_policy_resolve_v1(int $tour_id): ?array {
 $mode = trim((string)get_post_meta($tour_id, 'tour_profit_override_mode', true));
 $raw_pct = get_post_meta($tour_id, 'tour_profit_override_percent', true);
 if (in_array($mode, ['target_margin_percent', 'markup_percent'], true) && is_numeric($raw_pct)) {
  $pct = (int)round((float)$raw_pct);
  if ($pct >= 0 && $pct <= 80) {
   return ['scope' => 'tour', 'kind' => $mode, 'percent' => $pct, 'rule_id' => 'tour-override:' . $tour_id];
  }
 }
 if (!class_exists('MAD4B_Company_Global_Profit_V1', false)) return null;
 $policy = MAD4B_Company_Global_Profit_V1::current();
 if (is_wp_error($policy) || !is_array($policy)) return null;
 $kind = (string)($policy['kind'] ?? '');
 $pct = $policy['percent'] ?? null;
 if (!in_array($kind, ['target_margin_percent', 'markup_percent'], true) || !is_int($pct) || $pct < 0 || $pct > 80) return null;
 return ['scope' => 'company', 'kind' => $kind, 'percent' => $pct, 'rule_id' => (string)($policy['rule_id'] ?? 'company-global-profit-v1')];
}

function mad4b_tour_cost_mapped_selling_price_v1(int $tour_id, ?int $package_term_id = null, array $selected_components = []): ?array {
 if (class_exists('MAD4B_Tour_Cost_Composition_V1', false)) {
  $gov = MAD4B_Tour_Cost_Composition_V1::resolve_mode_governance($tour_id);
  if (empty($gov['cost_based_enabled'])) return null;
 }
 $mapping = mad4b_tour_cost_active_mapping_v1();
 if (!$mapping) return null;
 $amount_field = (string)$mapping['amount_field'];
 $currency_field = (string)($mapping['currency_field'] ?? '');
 $basis_field = (string)($mapping['basis_field'] ?? '');

 $raw_cost = get_post_meta($tour_id, $amount_field, true);
 if (!is_numeric($raw_cost) || !is_finite((float)$raw_cost) || (float)$raw_cost <= 0) return null;
 $cost = round((float)$raw_cost, 2);

 $cost_currency = $currency_field !== '' ? strtoupper(trim((string)get_post_meta($tour_id, $currency_field, true))) : '';
 if ($cost_currency === '' || !preg_match('/^[A-Z]{3}$/D', $cost_currency)) {
  $cost_currency = strtoupper(trim((string)($mapping['currency'] ?? 'USD')));
 }
 if (!preg_match('/^[A-Z]{3}$/D', $cost_currency)) return null;
 if (function_exists('get_woocommerce_currencies') && !array_key_exists($cost_currency, get_woocommerce_currencies())) return null;

 $basis = $basis_field !== '' ? trim((string)get_post_meta($tour_id, $basis_field, true)) : '';
 if ($basis === '') $basis = (string)($mapping['basis'] ?? 'per_person');

 // Step 0.5: Apply multi-layer cost composition (Global -> Dimensions -> Policy -> Post Override).
 $composition = null;
 $effective_cost = $cost;
 if (class_exists('MAD4B_Tour_Cost_Composition_V1', false)) {
  $composition = MAD4B_Tour_Cost_Composition_V1::compose_cost($tour_id, $cost, $cost_currency, $selected_components);
  if (!empty($composition['delegate_to_components'])) return null;
  if (isset($composition['final_cost']) && is_numeric($composition['final_cost']) && (float)$composition['final_cost'] > 0) {
   $effective_cost = round((float)$composition['final_cost'], 2);
  }
 }

 // Step 1: Apply effective profit policy (Single Margin Owner: per-tour override > company global > fail-closed).
 $policy = mad4b_tour_profit_policy_resolve_v1($tour_id);
 if ($policy === null) return null;
 $minor = (int)round($effective_cost * 100);
 $pct = (int)$policy['percent'];
 $kind = (string)$policy['kind'];
 $den = $kind === 'target_margin_percent' ? (100 - $pct) : 100;
 if ($den <= 0) return null;
 $num = $minor * ($kind === 'target_margin_percent' ? 100 : (100 + $pct));
 $after_profit_minor = intdiv($num + $den - 1, $den);
 if ($after_profit_minor <= 0) return null;
 $after_profit = round($after_profit_minor / 100, 2);
 $profit_meta = [
  'applied' => true,
  'scope' => (string)$policy['scope'],
  'kind' => $kind,
  'percent' => $pct,
  'rule_id' => (string)$policy['rule_id'],
 ];

 // Step 2: Apply enabled dynamic dimensions (tour_type + package_level) according to company settings.
 $selling = $after_profit;
 $dimensions = ['enabled' => false, 'tour_type' => null, 'package_level' => null];
 $dim_opt = get_option('mad4b_dynamic_dimension_markup_v1', []);
 if (is_array($dim_opt) && ($dim_opt['schema'] ?? '') === 'mad4b.dynamic-dimensions.v1' && ($dim_opt['enabled'] ?? null) === true) {
  $dimensions['enabled'] = true;
  $rules_by_term = [];
  foreach ((array)($dim_opt['type_rules'] ?? []) as $r) {
   $tid = (int)($r['term_id'] ?? 0);
   $pct = $r['increase_percent'] ?? null;
   if ($tid > 0 && !empty($r['enabled']) && is_numeric($pct) && (float)$pct >= 0 && (float)$pct <= 300) {
    $rules_by_term[$tid] = ['term_id' => $tid, 'increase_percent' => (float)$pct, 'priority' => (int)($r['priority'] ?? 0), 'label' => (string)($r['label'] ?? '')];
   }
  }
  if ($rules_by_term) {
   global $wpdb;
   $tour_terms = array_values(array_unique(array_map('intval', (array)$wpdb->get_col($wpdb->prepare(
    "SELECT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id=tt.term_taxonomy_id WHERE tr.object_id=%d AND tt.taxonomy='tour-types' ORDER BY tt.term_id",
    $tour_id
   )))));
   $matched = [];
   foreach ($tour_terms as $ttid) {
    if (isset($rules_by_term[$ttid])) {
     $matched[$ttid] = $rules_by_term[$ttid];
    } else {
     $en_tid = apply_filters('wpml_object_id', $ttid, 'tour-types', false, 'en');
     if (is_numeric($en_tid) && isset($rules_by_term[(int)$en_tid])) {
      $matched[(int)$en_tid] = $rules_by_term[(int)$en_tid];
     }
    }
   }
   $conflict_mode = (string)($dim_opt['conflict_mode'] ?? 'priority_then_max');
   $rule = mad4b_resolve_dimension_rule_v1($matched, 'tour-types', $conflict_mode);
   if (is_array($rule)) {
    $selling = round($selling * (1 + $rule['increase_percent'] / 100), 2);
    $dimensions['tour_type'] = $rule + ['price_after' => $selling];
   }
  }
  // Unified single-source Package Level lookup: read canonical package_rules from mad4b_dynamic_dimension_markup_v1 first.
  $pkg_rules_by_term = [];
  if (!empty($dim_opt['package_rules']) && is_array($dim_opt['package_rules'])) {
   foreach ($dim_opt['package_rules'] as $pr) {
    $ptid = (int)($pr['term_id'] ?? 0);
    $ppct = $pr['increase_percent'] ?? null;
    if ($ptid > 0 && !empty($pr['enabled']) && is_numeric($ppct) && (float)$ppct >= 0 && (float)$ppct <= 300) {
     $pkg_rules_by_term[$ptid] = (float)$ppct;
    }
   }
  }
  if ($pkg_rules_by_term) {
   $pkg_candidates = ($package_term_id !== null && $package_term_id > 0) ? [$package_term_id] : [];
   if (!$pkg_candidates) {
    global $wpdb;
    $pkg_candidates = array_values(array_unique(array_map('intval', (array)$wpdb->get_col($wpdb->prepare(
     "SELECT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id=tt.term_taxonomy_id WHERE tr.object_id=%d AND tt.taxonomy='package_levels' ORDER BY tt.term_id",
     $tour_id
    )))));
   }
   $best_pkg = null;
   foreach ($pkg_candidates as $pid) {
    $inc = null;
    if (isset($pkg_rules_by_term[$pid])) {
     $inc = $pkg_rules_by_term[$pid];
    } else {
     $en_pid = apply_filters('wpml_object_id', $pid, 'package_levels', false, 'en');
     if (is_numeric($en_pid) && isset($pkg_rules_by_term[(int)$en_pid])) {
      $inc = $pkg_rules_by_term[(int)$en_pid];
     }
    }
    if ($inc === null || $inc <= 0) continue;
    $adj = round($selling * (1 + $inc / 100), 2);
    if ($adj > 0 && ($best_pkg === null || $adj < $best_pkg['adjusted_amount'])) {
     $best_pkg = ['term_id' => $pid, 'factor_percent' => round(100.0 + $inc, 4), 'adjusted_amount' => $adj];
    }
   }
   if ($best_pkg !== null) {
    $selling = $best_pkg['adjusted_amount'];
    $dimensions['package_level'] = $best_pkg;
   }
  } elseif (function_exists('shared_product_package_level_preview')) {
   $pkg_candidates = [];
   if ($package_term_id !== null && $package_term_id > 0) {
    $pkg_candidates = [$package_term_id];
   } else {
    global $wpdb;
    $pkg_candidates = array_values(array_unique(array_map('intval', (array)$wpdb->get_col($wpdb->prepare(
     "SELECT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id=tt.term_taxonomy_id WHERE tr.object_id=%d AND tt.taxonomy='package_levels' ORDER BY tt.term_id",
     $tour_id
    )))));
   }
   $best_pkg = null;
   $before_lang = (string)apply_filters('wpml_current_language', null);
   $post_lang_details = apply_filters('wpml_post_language_details', null, $tour_id);
   $post_lang = is_array($post_lang_details) ? (string)($post_lang_details['language_code'] ?? '') : '';
   try {
    if ($post_lang && $post_lang !== $before_lang) do_action('wpml_switch_language', $post_lang);
    foreach ($pkg_candidates as $pid) {
     $native = shared_product_package_level_preview($tour_id, null, $pid, $selling);
     if (is_wp_error($native) || !is_array($native)) continue;
     $adj = round((float)($native['adjusted_amount'] ?? 0), 2);
     if ($adj <= 0) continue;
     if ($best_pkg === null || $adj < $best_pkg['adjusted_amount']) {
      $best_pkg = ['term_id' => $pid, 'factor_percent' => (float)($native['percent'] ?? 100), 'adjusted_amount' => $adj];
     }
    }
   } finally {
    if ($post_lang && $post_lang !== $before_lang && $before_lang) do_action('wpml_switch_language', $before_lang);
   }
   if ($best_pkg !== null) {
    $selling = $best_pkg['adjusted_amount'];
    $dimensions['package_level'] = $best_pkg;
   }
  }
 }

 $selling = (float) round($selling, 0);

 return [
  'status' => 'available',
  'source' => 'dynamic_cost_mapping',
  'mapping_key' => (string)$mapping['mapping_key'],
  'cost' => $effective_cost,
  'base_cost' => $cost,
  'composition' => $composition,
  'cost_currency' => $cost_currency,
  'basis' => $basis,
  'after_profit' => $after_profit,
  'profit_policy' => $profit_meta,
  'dimensions' => $dimensions,
  'selling_amount' => $selling,
  'selling_currency' => $cost_currency,
 ];
}

function mad4b_tour_simple_fallback_allowed_v1(int $tour_id): bool {
 if (class_exists('MAD4B_Tour_Cost_Composition_V1', false)) {
  $gov = MAD4B_Tour_Cost_Composition_V1::resolve_mode_governance($tour_id);
  if (empty($gov['start_price_fallback_enabled'])) return false;
 }
 if (function_exists('shared_product_price_source_policy')) {
  $pol = shared_product_price_source_policy((string)get_post_meta($tour_id, 'tour_mode', true));
  if (!is_wp_error($pol) && ($pol['fallback'] ?? 'strict') !== 'next_valid') return false;
 }
 return true;
}

function mad4b_tour_resolve_simple_fallback_v1(int $tour_id, string $target, string $rateDisplay): ?array {
 if (!mad4b_tour_simple_fallback_allowed_v1($tour_id)) return null;
 $amount = get_post_meta($tour_id, 'start_price', true);
 if (!is_numeric($amount) || (float)$amount <= 0) return null;
 $from = strtoupper(trim((string)get_post_meta($tour_id, 'tour_base_currency', true)));
 if ($from === '' || !array_key_exists($from, get_woocommerce_currencies())) {
  foreach ($rateDisplay::language_ids($tour_id) as $translation) {
   $lang = apply_filters('wpml_post_language_details', null, $translation);
   if (!is_array($lang) || ($lang['language_code'] ?? '') !== 'en') continue;
   $orig = get_post_meta($translation, 'start_price', true);
   $cur  = strtoupper(trim((string)get_post_meta($translation, 'tour_base_currency', true)));
   if (is_numeric($orig) && (float)$orig === (float)$amount && array_key_exists($cur, get_woocommerce_currencies())) {
    $from = $cur; break;
   }
  }
 }
 if ($from === '' || !array_key_exists($from, get_woocommerce_currencies())) return null;
 $converted = pricing_currency_convert((float)$amount, $from, $target);
 if ($converted === null) return null;
 return [
  'status' => 'available', 'source' => 'simple', 'period' => 'fallback', 'currency' => $target,
  'best' => ['rate_id' => 0, 'regular' => $converted, 'final' => $converted, 'currency' => $target, 'source_currency' => $from],
  'rate_count' => 0,
 ];
}

function shared_lab_tour_price_resolve(int $tour_id, ?string $day = null): array {
 // The source resolver is read-only for a fixed tour/date/currency/language.
 // Memoization is request-local; no persisted prices, market rates or Orders.
 // Never memoize POST or REST write flows.
 if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET')
  return shared_lab_tour_price_resolve_uncached($tour_id,$day);
 static $memo=[];
 $effective_day=$day?:current_time('Y-m-d');
 $currency=function_exists('pricing_display_currency')?pricing_display_currency():get_woocommerce_currency();
 $language=(string)apply_filters('wpml_current_language',null);
 $revision=(int)($GLOBALS['mad4b_pricing_request_revision_v1']??0);
 $context=hash('sha256',serialize([$_COOKIE,$_GET]));
 $key=hash('sha256',serialize([$tour_id,$effective_day,$currency,$language,$revision,$context]));
 if(array_key_exists($key,$memo))return $memo[$key];
 return $memo[$key]=shared_lab_tour_price_resolve_uncached($tour_id,$effective_day);
}
function shared_lab_tour_price_resolve_uncached(int $tour_id, ?string $day = null): array {
 if(get_post_type($tour_id)!=='tours-and-activities'||get_post_status($tour_id)!=='publish')
  return ['status'=>'unavailable','reason'=>'invalid_tour'];
 $day=$day?:current_time('Y-m-d');
 $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$day,new DateTimeZone('UTC'));
 if(!$dt||$dt->format('Y-m-d')!==$day)return ['status'=>'unavailable','reason'=>'date_invalid'];
 if(function_exists('pricing_scope_resolve')){
  $scope=pricing_scope_resolve($tour_id,0,[]);
  if(!empty($scope['values']['stop_sale_global']))
   return ['status'=>'unavailable','reason'=>'stop_sale_global'];
 }
 if(!class_exists('Travel_Tour_Rate_Display')&&!class_exists('ETG_Tour_Rate_Display'))return ['status'=>'unavailable','reason'=>'retail_source_unavailable'];
 $rateDisplay=(class_exists('Travel_Tour_Rate_Display',false)?Travel_Tour_Rate_Display::class:ETG_Tour_Rate_Display::class);
 $gov_mode=class_exists('MAD4B_Tour_Cost_Composition_V1',false)?MAD4B_Tour_Cost_Composition_V1::resolve_mode_governance($tour_id):null;
 $authority=(is_array($gov_mode)&&empty($gov_mode['tour_rates_enabled']))
  ?new WP_Error('tour_rates_disabled_by_policy')
  :$rateDisplay::resolve($tour_id,$day);
 // When no active tour-rates plan governs this tour, evaluate the dynamically mapped
 // tour start cost with the company's profit margin and enabled dynamic dimensions.
 if(is_wp_error($authority)||($authority['source']??'')!=='tour-rates'){
  $dyn=mad4b_tour_cost_mapped_selling_price_v1($tour_id);
  if(is_array($dyn)&&($dyn['status']??'')==='available'){
   $target_dyn=function_exists('pricing_display_currency')?pricing_display_currency():get_woocommerce_currency();
   $converted=pricing_currency_convert($dyn['selling_amount'],$dyn['selling_currency'],$target_dyn);
   if($converted!==null){
    $res_dyn=['status'=>'available','source'=>'dynamic_cost_mapping','period'=>'dynamic_cost','currency'=>$target_dyn,
      'best'=>['rate_id'=>0,'regular'=>$converted,'final'=>$converted,'currency'=>$target_dyn,
        'source_currency'=>$dyn['selling_currency'],'cost'=>$dyn['cost'],'cost_currency'=>$dyn['cost_currency'],
        'basis'=>$dyn['basis'],'mapping_key'=>$dyn['mapping_key'],'profit_policy'=>$dyn['profit_policy'],
        'dimensions'=>$dyn['dimensions']],
      'rate_count'=>0];
    return class_exists('MAD4B_Tour_Cost_Composition_V1',false)?MAD4B_Tour_Cost_Composition_V1::apply_charm_pricing_to_result($tour_id,$res_dyn):$res_dyn;
   }
  }
 }
 // An explicit strict-source rejection is never a license for a direct price.
 // A currency-only recovery is permissible only under the existing fallback policy.
 if(is_wp_error($authority)&&in_array($authority->get_error_code(),['etg_price_unavailable','tour_rates_disabled_by_policy'],true)
     &&function_exists('shared_product_price_source_policy')
     &&!is_wp_error($policy=shared_product_price_source_policy((string)get_post_meta($tour_id,'tour_mode',true)))
     &&($policy['fallback']??'strict')==='next_valid'){
  $amount=get_post_meta($tour_id,'start_price',true);
  if(is_numeric($amount)&&(float)$amount>0){
   $own=strtoupper((string)get_post_meta($tour_id,'tour_base_currency',true));
   if(array_key_exists($own,get_woocommerce_currencies()))
    $authority=['source'=>'simple','rates'=>[$own=>['price'=>(float)$amount,'currency'=>$own]]];
   if(is_wp_error($authority))foreach($rateDisplay::language_ids($tour_id) as $translation){
    $lang=apply_filters('wpml_post_language_details',null,$translation);
    if(!is_array($lang)||($lang['language_code']??'')!=='en')continue;
    $original=get_post_meta($translation,'start_price',true);
    $currency=strtoupper((string)get_post_meta($translation,'tour_base_currency',true));
    if(is_numeric($original)&&(float)$original===(float)$amount&&
      array_key_exists($currency,get_woocommerce_currencies())){
     $authority=['source'=>'simple','rates'=>[$currency=>['price'=>(float)$amount,'currency'=>$currency]]];break;
    }
   }
  }
 }
 if(is_wp_error($authority))return ['status'=>'unavailable','reason'=>$authority->get_error_code()];
 $target=function_exists('pricing_display_currency')?pricing_display_currency():get_woocommerce_currency();
 $source=$authority['source']??'';
 if($source==='simple'){
  if(!mad4b_tour_simple_fallback_allowed_v1($tour_id))return ['status'=>'unavailable','reason'=>'simple_fallback_disabled'];
  $row=reset($authority['rates']);$from=(string)($row['currency']??'');
  $amount=pricing_currency_convert($row['price']??null,$from,$target);
  if($amount===null)return ['status'=>'unavailable','reason'=>'fx_unavailable'];
  $res_s=['status'=>'available','source'=>'simple','period'=>'fallback','currency'=>$target,
    'best'=>['rate_id'=>0,'regular'=>$amount,'final'=>$amount,'currency'=>$target,'source_currency'=>$from],
    'rate_count'=>0];
  return class_exists('MAD4B_Tour_Cost_Composition_V1',false)?MAD4B_Tour_Cost_Composition_V1::apply_charm_pricing_to_result($tour_id,$res_s):$res_s;
 }
 if($source!=='tour-rates')return ['status'=>'unavailable','reason'=>'unknown_source'];
 $ids=$rateDisplay::language_ids($tour_id);
 global $wpdb;
 // The catalog range adapter can supply a request-local relationship map
 // from the same postmeta authority. Single tours keep their original query.
 $map=$GLOBALS['mad4b_catalog_rate_lookup_v1']??null;
 if(is_array($map)){
  $rate_ids=[];
  foreach($ids as $source_id)
   foreach((array)($map[(string)$source_id]??[]) as $rid)$rate_ids[(int)$rid]=(int)$rid;
  $rate_ids=array_values($rate_ids);
 }else{
  $placeholders=implode(',',array_fill(0,count($ids),'%s'));
  $sql="SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='related_tour_id' AND meta_value IN ($placeholders)";
  $rate_ids=array_map('intval',$wpdb->get_col($wpdb->prepare($sql,...array_map('strval',$ids))));
 }
 $today=$dt->getTimestamp();$eligible=[];
 $native_ids=null;
 $native_day_provider=function_exists('shared_product_eligible_tour_rate_ids_for_day');
 $is_today=$day===current_time('Y-m-d');
 $parent=$tour_id;
 if(class_exists('MAD4B_Tour_Rate_Language_Policy_V1',false))
  $parent=(int)(MAD4B_Tour_Rate_Language_Policy_V1::resolve_context($tour_id)['query_tour_id']??0);
 if($native_day_provider)
  $native_ids=$parent>0?array_map('intval',shared_product_eligible_tour_rate_ids_for_day($parent,$day)):[];
 elseif($is_today&&function_exists('shared_product_eligible_tour_rate_ids'))
  $native_ids=$parent>0?array_map('intval',shared_product_eligible_tour_rate_ids($parent)):[];
 elseif(!$is_today)
  return ['status'=>'unavailable','reason'=>'rate_date_eligibility_provider_missing'];
 $upcoming_native_ids=[];
 foreach($rate_ids as $rid){
  if(get_post_type($rid)!=='tour-rates'||get_post_status($rid)!=='publish')continue;
  if(in_array(strtolower((string)get_post_meta($rid,'stop_sale',true)),['1','true','yes'],true)||
    (string)get_post_meta($rid,'avilabile_status',true)==='0')continue;
  $start=(int)get_post_meta($rid,'tour_rate_start_date',true);
  $end=(int)get_post_meta($rid,'tour_rate_end_date',true);
  if(!$start||!$end||$start>$end||$end<$today)continue;
  if($native_ids!==null&&!in_array($rid,$native_ids,true)){
   // Preserve the explicit-date nearest-upcoming policy, but qualify every
   // candidate at its own start day through the SAME native eligibility owner.
   if(!$native_day_provider||$is_today||$parent<1||$start<=$today)continue;
   $start_day=gmdate('Y-m-d',$start);
   if(!array_key_exists($start_day,$upcoming_native_ids))
    $upcoming_native_ids[$start_day]=array_map('intval',shared_product_eligible_tour_rate_ids_for_day($parent,$start_day));
   if(!in_array($rid,$upcoming_native_ids[$start_day],true))continue;
  }
  $terms=wp_get_object_terms($rid,'season',['fields'=>'ids']);
  if(is_wp_error($terms))continue;
  $terms=array_values(array_unique(array_map('intval',$terms)));
  if(count($terms)!==1)continue;
  if(!class_exists('Travel_Season_Calendar')&&!class_exists('ETG_Season_Calendar'))continue;
  $seasonCalendar=(class_exists('Travel_Season_Calendar',false)?Travel_Season_Calendar::class:ETG_Season_Calendar::class);
  $season=$seasonCalendar::get_config((int)$terms[0]);
  if(is_wp_error($season)||is_wp_error($seasonCalendar::validate($season))||
    !in_array((string)($season['season_enabled']??''),['1','true','on'],true))continue;
  if($seasonCalendar::contains((int)$terms[0],gmdate('Y-m-d',$start))!==true||
     $seasonCalendar::contains((int)$terms[0],gmdate('Y-m-d',$end))!==true)continue;
  $currency=(string)get_post_meta($rid,'base_currency',true);
  if(!array_key_exists($currency,get_woocommerce_currencies()))continue;
  foreach(['single','double','triple'] as $occupancy){
   $raw=get_post_meta($rid,$occupancy.'_price',true);
   if(!is_numeric($raw)||(float)$raw<=0)continue;
   $regular=(float)$raw;$final=$regular;
   $sale=get_post_meta($rid,$occupancy.'_sale_price',true);
   if((string)get_post_meta($rid,'is_on_sale',true)==='1'&&is_numeric($sale)&&
     (float)$sale>0&&(float)$sale<$regular)$final=(float)$sale;
   $eligible[]=['rate_id'=>$rid,'start'=>$start,'end'=>$end,'currency'=>$currency,
     'regular'=>$regular,'final'=>$final,'occupancy'=>$occupancy];
  }
 }
 if(!$eligible){
  $allow_next = $is_today && $parent > 0 && class_exists('MAD4B_Tour_Cost_Composition_V1', false)
   && (!function_exists('shared_product_price_source_policy')
    || (!is_wp_error($rp = shared_product_price_source_policy((string)get_post_meta($tour_id,'tour_mode',true))) && ($rp['fallback']??'strict')==='next_valid'));
  if($allow_next){
   $dyn_fb = mad4b_tour_cost_mapped_selling_price_v1($tour_id);
   if(is_array($dyn_fb) && ($dyn_fb['status']??'')==='available'){
    $conv_fb = pricing_currency_convert($dyn_fb['selling_amount'],$dyn_fb['selling_currency'],$target);
    if($conv_fb!==null){
     $res_fb=['status'=>'available','source'=>'dynamic_cost_mapping','period'=>'fallback_from_expired_rates','currency'=>$target,
       'best'=>['rate_id'=>0,'regular'=>$conv_fb,'final'=>$conv_fb,'currency'=>$target,
         'source_currency'=>$dyn_fb['selling_currency'],'cost'=>$dyn_fb['cost'],'cost_currency'=>$dyn_fb['cost_currency'],
         'basis'=>$dyn_fb['basis'],'mapping_key'=>$dyn_fb['mapping_key'],'profit_policy'=>$dyn_fb['profit_policy'],
         'dimensions'=>$dyn_fb['dimensions'],'composition'=>$dyn_fb['composition']??null],
       'rate_count'=>0];
     return class_exists('MAD4B_Tour_Cost_Composition_V1',false)?MAD4B_Tour_Cost_Composition_V1::apply_charm_pricing_to_result($tour_id,$res_fb):$res_fb;
    }
   }
   $simple_fb = mad4b_tour_resolve_simple_fallback_v1($tour_id, $target, $rateDisplay);
   if(is_array($simple_fb)) return $simple_fb;
  }
  return ['status'=>'unavailable','reason'=>'rate_unavailable'];
 }
 $current=array_values(array_filter($eligible,static fn($r)=>$r['start']<=$today));
 $period='current';
 if(!$current){
  $period='upcoming';$nearest=min(array_column($eligible,'start'));
  $current=array_values(array_filter($eligible,static fn($r)=>$r['start']===$nearest));
 }
 // A WPML translation is another representation of one commercial Rate.
 $lang=apply_filters('wpml_current_language',null);$groups=[];
 foreach($current as $row){
  $gid=(string)(apply_filters('wpml_element_trid',null,$row['rate_id'],'post_tour-rates')?:$row['rate_id']);
  $details=apply_filters('wpml_post_language_details',null,$row['rate_id']);
  $code=is_array($details)?($details['language_code']??''):'';
  $key=$gid.':'.$row['occupancy'];
  if(!isset($groups[$key])||($code===$lang&&$groups[$key]['lang']!==$lang))
   $groups[$key]=['row'=>$row,'lang'=>$code];
 }
 $compare=[];$missing_fx=false;
 foreach($groups as $group){
  $row=$group['row'];
  $regular=pricing_currency_convert($row['regular'],$row['currency'],$target);
  $final=pricing_currency_convert($row['final'],$row['currency'],$target);
  if($regular===null||$final===null){$missing_fx=true;continue;}
  $row['regular']=$regular;$row['final']=$final;
  $row['source_currency']=$row['currency'];$row['currency']=$target;
  $compare[]=$row;
 }
 if($missing_fx)return ['status'=>'unavailable','reason'=>'fx_unavailable'];
 if(!$compare)return ['status'=>'unavailable','reason'=>'rate_unavailable'];
 usort($compare,static fn($a,$b)=>($a['final']<=>$b['final'])?:($a['start']<=>$b['start'])?:($a['rate_id']<=>$b['rate_id']));
 $rate_result=['status'=>'available','source'=>'tour-rates','period'=>$period,
   'currency'=>$target,'best'=>$compare[0],'rate_count'=>count($compare)];
 if(class_exists('MAD4B_Tour_Cost_Composition_V1',false)){
  $dyn_cand=mad4b_tour_cost_mapped_selling_price_v1($tour_id);
  $dyn_result=null;
  if(is_array($dyn_cand)&&($dyn_cand['status']??'')==='available'){
   $conv_d=pricing_currency_convert($dyn_cand['selling_amount'],$dyn_cand['selling_currency'],$target);
   if($conv_d!==null){
    $dyn_result=['status'=>'available','source'=>'dynamic_cost_mapping','period'=>'dynamic_cost','currency'=>$target,
      'best'=>['rate_id'=>0,'regular'=>$conv_d,'final'=>$conv_d,'currency'=>$target,
        'source_currency'=>$dyn_cand['selling_currency'],'cost'=>$dyn_cand['cost'],'cost_currency'=>$dyn_cand['cost_currency'],
        'basis'=>$dyn_cand['basis'],'mapping_key'=>$dyn_cand['mapping_key'],'profit_policy'=>$dyn_cand['profit_policy'],
        'dimensions'=>$dyn_cand['dimensions'],'composition'=>$dyn_cand['composition']??null],
      'rate_count'=>0];
   }
  }
  $resolved=MAD4B_Tour_Cost_Composition_V1::resolve_source_priority($tour_id,$rate_result,$dyn_result);
  if(is_array($resolved))return MAD4B_Tour_Cost_Composition_V1::apply_charm_pricing_to_result($tour_id,$resolved);
 }
 return $rate_result;
}
// Native migration: adopt only the verified predecessor, not arbitrary custom
// shortcode owners. The historical MU file remains untouched on disk.
function mad4b_public_price_known_predecessor_v1($callback):bool {
 if(is_array($callback)&&count($callback)===2&&($callback[1]??null)==='shortcode'){
  $owner=is_object($callback[0])?get_class($callback[0]):$callback[0];
  return in_array($owner,['Travel_Tour_Rate_Display','ETG_Tour_Rate_Display'],true);
 }
 if(!($callback instanceof Closure)||!defined('WPMU_PLUGIN_DIR'))return false;
 $reflection=new ReflectionFunction($callback);
 $path=realpath(WPMU_PLUGIN_DIR.'/mad4b-eligible-tour-price-display-staging.php');
 $file=$reflection->getFileName();
 return $path!==false&&is_string($file)&&realpath($file)===$path
  &&$reflection->getStartLine()===9&&$reflection->getEndLine()===40
  &&hash_file('sha256',$path)==='0e3489fa717cb10f58659e1e6ab8da0794d9707553676fc071791f0ac868ba0c';
}
// A separate display owner must not prevent loading the read-only resolver.
$mad4b_public_price_renderer=null;
$mad4b_public_price_owns_shortcode=static function() use (&$mad4b_public_price_renderer): bool {
 global $shortcode_tags;
 return $mad4b_public_price_renderer!==null
  && (($shortcode_tags['travel_dynamic_tour_price']??null)===$mad4b_public_price_renderer
   || ($shortcode_tags['etg_dynamic_tour_price']??null)===$mad4b_public_price_renderer);
};
add_action('init',static function() use (&$mad4b_public_price_renderer){
 $render=static function($atts){
  $data=shortcode_atts(['tour_id'=>get_the_ID(),'date'=>''],$atts,'etg_dynamic_tour_price');
  $tour=absint($data['tour_id']);
  $r=shared_lab_tour_price_resolve($tour,$data['date']?:null);
  if(($r['status']??'')!=='available')return '';
  $b=$r['best'];
  $icon='<svg width="22" height="22" viewBox="0 0 25 24" fill="none" aria-hidden="true" focusable="false"><path d="M12.5 17C12.5 19.7614 14.7386 22 17.5 22C20.2614 22 22.5 19.7614 22.5 17C22.5 14.2386 20.2614 12 17.5 12C14.7386 12 12.5 14.2386 12.5 17ZM12.5 17C12.5 15.8742 12.8721 14.8353 13.5 13.9995V5M12.5 17C12.5 17.8254 12.7 18.604 13.0541 19.2901C12.2117 20.0018 10.2658 20.5 8 20.5C4.96243 20.5 2.5 19.6046 2.5 18.5V5M13.5 5C13.5 6.10457 11.0376 7 8 7C4.96243 7 2.5 6.10457 2.5 5M13.5 5C13.5 3.89543 11.0376 3 8 3C4.96243 3 2.5 3.89543 2.5 5M2.5 14C2.5 15.1046 4.96243 16 8 16C10.189 16 12.0793 15.535 12.9646 14.8618M13.5 9.5C13.5 10.6046 11.0376 11.5 8 11.5C4.96243 11.5 2.5 10.6046 2.5 9.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  $label=$r['period']==='upcoming'?__('Upcoming from','woocommerce'):__('From','woocommerce');
  return '<span class="etg-tour-price etg-price-native" data-price-source="'.esc_attr($r['source']).'" data-price-period="'.esc_attr($r['period']).'" data-rate-id="'.esc_attr($b['rate_id']).'">'
   .'<span class="etg-price-icon">'.$icon.'</span><span class="etg-price-prefix">'.esc_html($label).'</span>'
   .'<strong class="etg-price-number">'.esc_html(number_format_i18n(round((float)$b['final'],0),0)).'</strong>'
   .'<span class="etg-price-code">'.esc_html($r['currency']).'</span></span>';
 };
 $mad4b_public_price_renderer=$render;
 global $shortcode_tags;
 $native_ready=(class_exists('Travel_Tour_Rate_Display',false)||class_exists('ETG_Tour_Rate_Display',false))
   &&function_exists('pricing_currency_convert');
 foreach(['travel_dynamic_tour_price','etg_dynamic_tour_price'] as $tag){
  if(!shortcode_exists($tag)||($native_ready&&mad4b_public_price_known_predecessor_v1($shortcode_tags[$tag]??null)))
   add_shortcode($tag,$render);
 }
},$mad4b_public_price_commerce?PHP_INT_MAX:70);
add_action('wp_head',static function() use ($mad4b_public_price_owns_shortcode){
 if(is_admin()||!$mad4b_public_price_owns_shortcode())return;
 ?>
<style id="lab-tour-price-presentation-v1">
/* Shared indicative retail price, dark booking heading and archive listings. */
.etg-price-native{display:inline-flex;align-items:center;gap:5px;max-width:100%;
 flex-wrap:wrap;font-size:12px;line-height:1.25;color:#f4f8fc;
 font-weight:500;white-space:normal;background:transparent!important}
.etg-price-native .etg-price-icon{display:inline-flex;color:#d5ae75;flex:0 0 auto}
.etg-price-native .etg-price-icon svg{width:22px;height:22px;display:block;
 stroke:currentColor!important;fill:none!important}
.etg-price-native .etg-price-prefix{font-size:10px;opacity:.78}
.etg-price-native .etg-price-number{font-size:17px;line-height:1.1;
 font-weight:700;color:#fff;font-variant-numeric:tabular-nums}
.etg-price-native .etg-price-code{font-size:11px;color:#e2c18d;font-weight:600}
.etg-price-migrated .etg-price-native,
body.single-tours-and-activities .elementor-location-single .etg-price-native{color:#edf5fc}
.jet-listing-grid__item .tour-component-price{
 display:inline-flex;align-items:baseline;flex-wrap:wrap;gap:3px;
 font-variant-numeric:tabular-nums;line-height:1.4}
.jet-listing-grid__item .tour-component-price .woocommerce-Price-amount,
.jet-listing-grid__item .tour-component-price .price-current{font-weight:650}
.jet-listing-grid__item .tour-component-price .price-unit{font-size:.75em;opacity:.85}
@media(max-width:600px){
 .etg-price-native .etg-price-number{font-size:15px}
 .etg-price-native .etg-price-icon svg{width:19px;height:19px}
 .etg-price-native .etg-price-prefix{font-size:9px}
}
/* MAD4B Inquiry Price Header Standardization v1 */
.etg-price-migrated .tour-price-inquiry,
body.single-tours-and-activities .elementor-location-single .tour-price-inquiry,
.etg-price-migrated .price-on-request,
.etg-price-migrated .price-unavailable{display:inline-flex;align-items:center;justify-content:center;gap:6px;margin:0!important;padding:0;max-width:100%;font-size:14px;line-height:1.25;font-weight:600;letter-spacing:.01em;color:#fff;background:transparent!important}
.etg-price-migrated .tour-price-inquiry::before,
body.single-tours-and-activities .elementor-location-single .tour-price-inquiry::before{content:"";display:inline-block;width:18px;height:18px;flex:0 0 18px;background-color:#d5ae75;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='1.75' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'/%3E%3C/svg%3E") center/contain no-repeat;mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='1.75' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'/%3E%3C/svg%3E") center/contain no-repeat}
@media(max-width:600px){
 .etg-price-migrated .tour-price-inquiry,
 body.single-tours-and-activities .elementor-location-single .tour-price-inquiry{font-size:13px}
 .etg-price-migrated .tour-price-inquiry::before,
 body.single-tours-and-activities .elementor-location-single .tour-price-inquiry::before{width:16px;height:16px;flex-basis:16px}
}
</style>
 <?php
},45);
add_action('wp_head',static function() use ($mad4b_public_price_owns_shortcode){
 if(is_admin()||!$mad4b_public_price_owns_shortcode())return;
 echo '<style id="lab-tour-price-card-contrast">.jet-listing-grid__item .etg-price-native,body.single-tours-and-activities .elementor-location-single .etg-price-native[data-price-surface="light"],.etg-price-native[data-price-surface="light"]{color:#294d6f}.jet-listing-grid__item .etg-price-native .etg-price-number,.etg-price-native[data-price-surface="light"] .etg-price-number{color:#225e91}.jet-listing-grid__item .etg-price-native .etg-price-code,.etg-price-native[data-price-surface="light"] .etg-price-code{color:#587188}.jet-listing-grid__item .etg-price-native .etg-price-icon,.etg-price-native[data-price-surface="light"] .etg-price-icon{color:#315e86}.jet-listing-grid__item .tour-price-inquiry{margin:0!important;color:#294d6f;font-size:13px;font-weight:600}.jet-listing-grid__item .tour-price-inquiry::before{background-color:#315e86}body.single-tours-and-activities .elementor-location-single .etg-price-native[data-price-surface="dark"],.etg-price-native[data-price-surface="dark"]{color:#edf5fc}.etg-price-native[data-price-surface="dark"] .etg-price-number{color:#fff}.etg-price-native[data-price-surface="dark"] .etg-price-code{color:#e2c18d}.etg-price-native[data-price-surface="dark"] .etg-price-icon{color:#d5ae75}</style>';
},46);
add_action('wp_footer',static function() use ($mad4b_public_price_owns_shortcode){
 if(is_admin()||!$mad4b_public_price_owns_shortcode())return;
 echo '<script id="lab-tour-price-dynamic-contrast">(function(){var t=null;function p(c){var m=/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)(?:\s*,\s*([\d.]+))?\s*\)/i.exec(c||"");if(!m)return null;var a=m[4]===undefined?1:parseFloat(m[4]);return a<0.15?null:[+m[1],+m[2],+m[3]];}function s(el){var cur=el,rgb=null;while(cur&&cur.nodeType===1){rgb=p(getComputedStyle(cur).backgroundColor);if(rgb)break;cur=cur.parentElement;}if(!rgb)rgb=[255,255,255];var y=(rgb[0]*299+rgb[1]*587+rgb[2]*114)/1000;var v=y>=150?"light":"dark";if(el.getAttribute("data-price-surface")!==v)el.setAttribute("data-price-surface",v);}function run(){document.querySelectorAll(".etg-price-native").forEach(s);}function sched(){if(t)return;t=setTimeout(function(){t=null;run();},60);}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",run,{once:true});}else{run();}window.addEventListener("load",run,{once:true});document.addEventListener("jet-filter-content-rendered",sched);if(typeof MutationObserver==="function"&&document.documentElement){new MutationObserver(sched).observe(document.documentElement,{childList:true,subtree:true});}})();</script>';
},95);
