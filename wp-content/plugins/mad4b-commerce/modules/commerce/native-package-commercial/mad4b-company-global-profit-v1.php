<?php
/**
 * Plugin Name: MAD4B Company Global Profit Policy
 * Description: One tenant-wide profit policy on total component cost; no per-item overrides or commerce writes.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Company_Global_Profit_V1', false)) {
final class MAD4B_Company_Global_Profit_V1 {
    public const PROVIDER='company-financial-profit';
    public const POLICY='pricing.company.profit';
    public static function provider(array $items): array {
        $items[self::PROVIDER]=[
            'label'=>'Company Profit · One Global Rate',
            'policy_id'=>self::POLICY,
            'fields'=>[
                'method'=>['type'=>'enum','options'=>[
                    'target_margin_percent'=>'Target gross margin of selling price',
                    'markup_percent'=>'Markup on total cost']],
                'percent'=>['type'=>'int','min'=>0,'max'=>80]
            ],
            'allowed_scopes'=>['company'],
        ];
        return $items;
    }
    public static function current() {
        if (!class_exists('MAD4B_Company_Policy_Registry_V2', false)) {
            return new WP_Error('global_profit_native_policy_registry_missing');
        }
        $store=MAD4B_Company_Policy_Registry_V2::state();
        $active=[];
        foreach ((array)$store['rules'] as $rule) {
            if (!is_array($rule) || ($rule['policy_id']??null)!==self::POLICY) continue;
            if (($rule['scope']??null)!=='company' || (int)($rule['scope_id']??-1)!==0) {
                return new WP_Error('global_profit_detailed_scope_not_supported');
            }
            if (($rule['state']??null)==='active') $active[]=$rule;
        }
        if (count($active)!==1) return new WP_Error('global_profit_requires_exactly_one_active_company_policy');
        $p=$active[0];
        $kind=$p['values']['method']??'';
        $pct=$p['values']['percent']??null;
        if (!in_array($kind,['target_margin_percent','markup_percent'],true)
            || !is_int($pct) || $pct<0 || $pct>80) {
            return new WP_Error('global_profit_rate_invalid');
        }
        return ['contract'=>'mad4b.company.global-profit.v1',
            'scope'=>'company','policy_id'=>self::POLICY,'kind'=>$kind,
            'percent'=>$pct,'rule_id'=>$p['id'],
            'policy_revision'=>(int)$p['revision'],
            'registry_revision'=>(int)$store['revision'],
            'application_basis'=>'certified_total_cost_only',
            'component_level_markups'=>false,
            'stay_nights_margin_override'=>false,
            'no_commercial_writes'=>true];
    }
    /**
     * Demonstrate the company rule with a stated cost amount. This helper
     * never certifies the cost input, publishes a rate, or authorizes checkout.
     */
    public static function preview(int $totalCostMinor, string $currency) {
        $p=self::current();
        if (is_wp_error($p)) return $p;
        if ($totalCostMinor<=0 || $totalCostMinor>1000000000
            || !preg_match('/^[A-Z]{3}$/D',$currency)) {
            return new WP_Error('global_profit_preview_input_invalid');
        }
        $pct=$p['percent'];
        $den=$p['kind']==='target_margin_percent' ? 100-$pct : 100;
        $numerator=$totalCostMinor*($p['kind']==='target_margin_percent'?100:100+$pct);
        $price=intdiv($numerator+$den-1,$den);
        return [
            'contract'=>$p['contract'],'status'=>'illustrative_preview_only',
            'policy'=>$p,'currency'=>$currency,'total_cost_minor'=>$totalCostMinor,
            'indicative_selling_price_minor'=>$price,
            'profit_minor'=>$price-$totalCostMinor,
            'rounding'=>'ceil_to_currency_minor_unit',
            'independent_of_component_count'=>true,
            'cost_certified'=>false,'availability_confirmed'=>false,
            'rate_created'=>false,'public_price_changed'=>false,
            'checkout_authorized'=>false,
        ];
    }
}
add_filter('mad4b/policy_registry/providers',
    ['MAD4B_Company_Global_Profit_V1','provider'],15);
}

