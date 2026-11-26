<?php
if (!defined('ABSPATH')) exit;
/** Pure, non-publishing preview of supplier cost -> proposed sell price. */
final class Travel_Supplier_Repricing {
    private static function error($code,$message) { return new WP_Error($code,$message); }
    private static function nonnegative($v) { return is_numeric($v) && is_finite((float)$v) && (float)$v>=0 && (float)$v<=1000000000; }
    /** Rules ordered by priority; only one base repricing policy is selected; seasonal adjustments are explicit. */
    public static function propose($input, $rules) {
        if (!is_array($input)||!is_array($rules)) return self::error('etg_invalid_payload','Expected input and rules arrays');
        foreach (['supplier_sku','currency','travel_date','cost'] as $key) if (!isset($input[$key]) || $input[$key]==='') return self::error('etg_missing_'.$key,'Missing '.$key);
        $sku=(string)$input['supplier_sku'];$currency=(string)$input['currency'];$day=(string)$input['travel_date'];
        if (!preg_match('/^[A-Za-z0-9._:-]{1,96}$/D',$sku)||!preg_match('/^[A-Z]{3}$/D',$currency)) return self::error('etg_identity_invalid','Invalid SKU or currency');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$day);
        if(!$date||$date->format('Y-m-d')!==$day) return self::error('etg_date_invalid','Invalid travel date');
        if(!self::nonnegative($input['cost']))return self::error('etg_cost_invalid','Cost must be nonnegative and finite');
        $cost=(float)$input['cost'];$baseRules=[];$adjustments=[];
        foreach($rules as $r){
            if(!is_array($r)||empty($r['id'])||empty($r['kind'])||!array_key_exists('value',$r))return self::error('etg_rule_invalid','Invalid rule structure');
            if(!self::nonnegative($r['value']))return self::error('etg_rule_value_invalid','Invalid rule amount');
            if(!in_array($r['kind'],['markup_percent','target_margin_percent','fixed_profit','season_markup_percent','season_fixed_amount'],true))return self::error('etg_rule_kind_invalid','Unknown rule kind');
            if(in_array($r['kind'],['markup_percent','target_margin_percent','season_markup_percent'],true) && (float)$r['value']>100) return self::error('etg_percent_invalid','Percentage exceeds cap');
            if($r['kind']==='target_margin_percent' && (float)$r['value']>=100) return self::error('etg_margin_invalid','Target margin must be below 100');
            if(isset($r['from']) || isset($r['to'])) {
                if(empty($r['from'])||empty($r['to'])||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$r['from'])||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$r['to'])||$r['from']>$r['to'])return self::error('etg_season_invalid','Invalid season window');
                if($day<$r['from']||$day>$r['to'])continue;
            }
            foreach(['supplier_sku','product_type','product_id'] as $key) {
                if(isset($r[$key]) && (string)$r[$key] !== (string)($input[$key]??''))continue 2;
            }
            $r['priority']=isset($r['priority'])?(int)$r['priority']:0;
            if(str_starts_with($r['kind'],'season_'))$adjustments[]=$r;else $baseRules[]=$r;
        }
        usort($baseRules,static fn($a,$b)=>($b['priority']<=>$a['priority']) ?: strcmp((string)$a['id'],(string)$b['id']));
        if(!$baseRules)return self::error('etg_no_matching_policy','No matching base repricing rule');
        $base=$baseRules[0];$v=(float)$base['value'];
        $sell=match($base['kind']){'markup_percent'=>$cost*(1+$v/100),'target_margin_percent'=>$cost/(1-$v/100),'fixed_profit'=>$cost+$v};
        usort($adjustments,static fn($a,$b)=>($b['priority']<=>$a['priority']) ?: strcmp((string)$a['id'],(string)$b['id']));
        $applied=[(string)$base['id']];
        foreach($adjustments as $r){$sell= $r['kind']==='season_markup_percent' ? $sell*(1+(float)$r['value']/100) : $sell+(float)$r['value'];$applied[]=(string)$r['id'];}
        if(!is_finite($sell)||$sell>1000000000)return self::error('etg_price_overflow','Proposed price exceeds safe limit');
        $sell=round($sell,2);$profit=round($sell-$cost,2);
        return ['supplier_sku'=>$sku,'currency'=>$currency,'travel_date'=>$day,'purchase_cost'=>$cost,'proposed_sell_price'=>$sell,'gross_profit'=>$profit,'gross_margin_percent'=>$sell>0?round(100*$profit/$sell,4):0,'rule_ids'=>$applied,'status'=>'pending_approval','published'=>false];
    }
}

/** Legacy supplier engine provider: exposes a brand-neutral, replaceable contract. */
add_filter('booking_experience_supplier_pricing_callback',static function($provider){
    if($provider!==null)return $provider;
    return [Travel_Supplier_Repricing::class,'propose'];
},10,1);

if (!class_exists('ETG_Supplier_Repricing',false)) { class_alias(Travel_Supplier_Repricing::class,'ETG_Supplier_Repricing'); }
