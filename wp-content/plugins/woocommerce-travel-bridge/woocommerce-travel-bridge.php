<?php
/**
 * Plugin Name: WooCommerce Travel Bridge
 * Description: Lab foundation for mapping travel content to WooCommerce products and booking contracts; with backward-compatible integration identifiers.
 * Version: 0.1.0
 * Requires Plugins: woocommerce
 */
if (!defined('ABSPATH')) { exit; }
final class Travel_WooCommerce_Bridge {
    const SOURCE_ID = '_etg_source_post_id';
    const SOURCE_TYPE = '_etg_source_post_type';
    const VERSION = '0.1.0';
    public static function source_for_product($product_id) {
        $product = wc_get_product(absint($product_id));
        if (!$product) return new WP_Error('etg_product_missing', 'Product not found');
        $id = absint($product->get_meta(self::SOURCE_ID, true));
        $type = sanitize_key((string) $product->get_meta(self::SOURCE_TYPE, true));
        if (!$id || !$type || get_post_type($id) !== $type) return new WP_Error('etg_source_invalid', 'Invalid source mapping');
        return array('source_post_id' => $id, 'source_post_type' => $type, 'product_id' => $product->get_id());
    }
    public static function product_for_source($source_id, $source_type) {
        $source_id = absint($source_id);
        $source_type = sanitize_key($source_type);
        if (!$source_id || get_post_type($source_id) !== $source_type) return new WP_Error('etg_source_invalid', 'Invalid source');
        $products = wc_get_products(array('limit' => 2, 'status' => array('publish','draft','private','pending'), 'meta_query' => array(array('key' => self::SOURCE_ID, 'value' => (string)$source_id), array('key' => self::SOURCE_TYPE, 'value' => $source_type))));
        if (count($products) > 1) return new WP_Error('etg_duplicate_mapping', 'Multiple mapped products');
        return $products ? $products[0]->get_id() : 0;
    }
    public static function quote_contract($input) {
        if (!is_array($input)) return new WP_Error('etg_invalid_input', 'Expected input array');
        $keys = array('source_post_id','departure_date','travelers','currency');
        foreach ($keys as $key) if (!isset($input[$key]) || $input[$key] === '') return new WP_Error('etg_missing_field', 'Missing field: '.$key);
        return new WP_Error('etg_pricing_not_configured', 'Pricing provider is not yet certified; no amount or booking may be issued');
    }
    public static function init() {
        add_action('rest_api_init', static function() {
            $route = array('methods'=>'GET', 'permission_callback'=>static function(){return current_user_can('manage_woocommerce');}, 'callback'=>static function(){return rest_ensure_response(array('version'=>self::VERSION,'pricing_ready'=>false,'booking_ready'=>false,'hpos_enabled'=>get_option('woocommerce_custom_orders_table_enabled')==='yes','internal_rate_store'=>Travel_Internal_Rate_Store::schema_status()));});
            register_rest_route('travel-commerce/v1', '/status', $route);
            register_rest_route('etg-commerce/v1', '/status', $route); // Legacy compatibility.
        });
    }
}


/** Language-independent rate relations and fail-closed pricing input validation. */
final class Travel_Rate_Domain {
    public static function canonical_post_id($post_id) {
        $post_id = absint($post_id);
        if (!$post_id || !get_post($post_id)) return new WP_Error('etg_missing_post','Source post is missing');
        $type = get_post_type($post_id);
        $language = apply_filters('wpml_default_language', null);
        if (is_string($language) && $language !== '') {
            $translated = apply_filters('wpml_object_id', $post_id, $type, false, $language);
            if ($translated && get_post((int)$translated)) return (int)$translated;
        }
        return $post_id;
    }
    public static function relation_for_type($rate_type) {
        return array('property-rates'=>359, 'transport-rates'=>360)[$rate_type] ?? new WP_Error('etg_unsupported_rate','Rate type unsupported');
    }
    public static function validate_pricing_controls($config) {
        if (!is_array($config)) return new WP_Error('etg_config_invalid','Expected settings array');
        foreach (array('tax_percent','service_fee_percent') as $key) {
            if (isset($config[$key]) && $config[$key] !== '') {
                if (!is_numeric($config[$key]) || (float)$config[$key] < 0 || (float)$config[$key] > 100)
                    return new WP_Error('etg_rate_out_of_range', $key.' must be between 0 and 100');
            }
        }
        foreach (array('quote_ttl_minutes'=>array(1,1440),'minimum_booking_lead_hours'=>array(0,8760)) as $key=>$bounds) {
            if (isset($config[$key]) && $config[$key] !== '') {
                if (!ctype_digit((string)$config[$key]) || (int)$config[$key] < $bounds[0] || (int)$config[$key] > $bounds[1])
                    return new WP_Error('etg_control_out_of_range',$key.' outside safe range');
            }
        }
        if (!empty($config['default_currency']) && !preg_match('/^[A-Z]{3}$/D', (string)$config['default_currency']))
            return new WP_Error('etg_currency_invalid','Currency must use an ISO-style 3-letter code');
        return true;
    }
}

add_action('plugins_loaded', array('Travel_WooCommerce_Bridge','init'), 20);

/** Deterministic expression evaluator. No eval, PHP execution, functions or arbitrary identifiers. */
final class Travel_Safe_Formula {
    private const VARS = ['base','travelers','nights','days','occupancy','extras','tax_rate','fee_rate'];
    public static function controls() {
        $prefix = 'etg-dynamic-pricing-controls_';
        $keys = ['pricing_engine_enabled','booking_enabled','price_formula_version','tour_formula','property_formula','transport_formula','default_currency','tax_percent','service_fee_percent','minimum_booking_lead_hours','quote_ttl_minutes','require_availability','allow_manual_overrides','stop_sale_global'];
        $out=[]; foreach($keys as $key) $out[$key]=get_option($prefix.$key, null);
        return $out;
    }
    public static function calculate($expression, $variables) {
        if (!is_string($expression) || strlen($expression)>300 || trim($expression)==='') return new WP_Error('etg_formula_invalid','Empty or oversized expression');
        if (!is_array($variables)) return new WP_Error('etg_formula_variables','Invalid variables');
        $expr=preg_replace('/\s+/','',$expression);
        if (!preg_match_all('/(?:\d+(?:\.\d+)?|[a-z_]+|[()+*\/\-])/', $expr,$m) || implode('',$m[0])!==$expr || count($m[0])>100) return new WP_Error('etg_formula_syntax','Unsupported expression');
        $tokens=$m[0];$output=[];$ops=[];$prev='start';$precedence=['+'=>1,'-'=>1,'*'=>2,'/'=>2];
        foreach($tokens as $token){
            if (is_numeric($token) || preg_match('/^[a-z_]+$/',$token)) {
                if($prev==='value'||$prev===')')return new WP_Error('etg_formula_syntax','Missing operator');
                if (!is_numeric($token) && !in_array($token,self::VARS,true))return new WP_Error('etg_formula_unknown_variable','Unknown variable');
                $output[]=$token;$prev='value';
            } elseif($token==='('){if($prev==='value'||$prev===')')return new WP_Error('etg_formula_syntax','Unexpected parenthesis');$ops[]=$token;$prev='(';
            } elseif($token===')'){
                if($prev!=='value'&&$prev!==')')return new WP_Error('etg_formula_syntax','Empty parenthesis');
                while($ops && end($ops)!=='(')$output[]=array_pop($ops);
                if(!$ops)return new WP_Error('etg_formula_syntax','Unmatched parenthesis');array_pop($ops);$prev=')';
            } else {
                if($prev!=='value'&&$prev!==')')return new WP_Error('etg_formula_syntax','Unary operators unsupported');
                while($ops&&end($ops)!=='('&&$precedence[end($ops)] >= $precedence[$token])$output[]=array_pop($ops);
                $ops[]=$token;$prev='operator';
            }
        }
        if($prev!=='value'&&$prev!==')')return new WP_Error('etg_formula_syntax','Incomplete expression');
        while($ops){$op=array_pop($ops);if($op==='(')return new WP_Error('etg_formula_syntax','Unmatched parenthesis');$output[]=$op;}
        $stack=[];
        foreach($output as $token){
            if(isset($precedence[$token])){
                if(count($stack)<2)return new WP_Error('etg_formula_syntax','Missing operand');
                $b=array_pop($stack);$a=array_pop($stack);
                if($token==='/' && abs($b)<0.00000000001)return new WP_Error('etg_formula_zero_division','Division by zero');
                $value=match($token){'+'=>$a+$b,'-'=>$a-$b,'*'=>$a*$b,'/'=>$a/$b};
                if(!is_finite($value)||abs($value)>1000000000000)return new WP_Error('etg_formula_overflow','Value outside safe bounds');
                $stack[]=$value;
            } else {
                $v=is_numeric($token)?(float)$token:($variables[$token]??null);
                if(!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>1000000000000)return new WP_Error('etg_formula_variables','Missing or invalid numeric input');
                $stack[]=(float)$v;
            }
        }
        if(count($stack)!==1||$stack[0]<0)return new WP_Error('etg_formula_result','Invalid or negative price');
        return round($stack[0],2);
    }
    public static function preview($service,$variables) {
        $config=self::controls();
        if (!empty($config['stop_sale_global']))return new WP_Error('etg_stop_sale','Stop sale active');
        if (empty($config['pricing_engine_enabled']))return new WP_Error('etg_pricing_disabled','Pricing disabled');
        $key=['tour'=>'tour_formula','property'=>'property_formula','transport'=>'transport_formula'][$service]??null;
        if(!$key)return new WP_Error('etg_service_invalid','Unsupported service');
        $valid=Travel_Rate_Domain::validate_pricing_controls($config);if(is_wp_error($valid))return $valid;
        return self::calculate((string)($config[$key]??''),$variables);
    }
}

require_once __DIR__ . '/includes/class-travel-supplier-repricing.php';

require_once __DIR__ . "/includes/class-etg-internal-rate-store.php";

require_once __DIR__ . "/includes/class-travel-tour-rate-display.php";

require_once __DIR__ . "/includes/class-travel-season-calendar.php";

require_once __DIR__ . "/includes/class-travel-rate-period-mode.php";

if (!class_exists('ETG_WooCommerce_Bridge',false)) { class_alias(Travel_WooCommerce_Bridge::class,'ETG_WooCommerce_Bridge'); }

if (!class_exists('ETG_Rate_Domain',false)) { class_alias(Travel_Rate_Domain::class,'ETG_Rate_Domain'); }

if (!class_exists('ETG_Safe_Formula',false)) { class_alias(Travel_Safe_Formula::class,'ETG_Safe_Formula'); }
