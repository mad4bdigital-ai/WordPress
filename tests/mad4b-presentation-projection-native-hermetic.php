<?php
define('ABSPATH',__DIR__.'/');
$mode=$argv[1]??'presentation';
if($mode==='phase-plan-source'){
    $plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
    $phases=$plugin.'/runtime-phases/';
    $plan=json_decode(file_get_contents($phases.'provider-plan.json'),true,512,JSON_THROW_ON_ERROR);
    require $plugin.'/modules/presentation/company-runtime-capability-contract-v1.php';
    if(array_keys($plan['phase_sha256'])!==MAD4B_Company_Runtime_Capability_Contract_V1::commerce_phase_order()
      ||$plan['files']!==array_keys($plan['provider_sha256']))throw new RuntimeException('plan shape mismatch');
    foreach($plan['phase_sha256'] as $file=>$sha)if(hash_file('sha256',$phases.$file)!==$sha)throw new RuntimeException('phase drift '.$file);
    foreach($plan['provider_sha256'] as $file=>$sha)if(hash_file('sha256',$plugin.'/legacy-mu-tree/shared-product-core/'.$file)!==$sha)
      throw new RuntimeException('provider drift '.$file);
    echo 'PASS '.$mode.' '.count($plan['files']).' provider fingerprints'.PHP_EOL;
    exit(0);
}
if(str_starts_with($mode,'phase-loader-')){
    $plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
    $fixture=sys_get_temp_dir().'/mad4b-phase-fixture-'.bin2hex(random_bytes(8));
    if(!mkdir($fixture,0700))throw new RuntimeException('fixture');
    $created=[];$dirs=[];
    register_shutdown_function(static function()use($fixture,&$created,&$dirs){
        foreach(array_reverse($created) as $file)if(is_file($file))unlink($file);
        foreach(array_reverse($dirs) as $dir)if(is_dir($dir))rmdir($dir);
        rmdir($fixture);
    });
    $write=static function($path,$data)use($fixture,&$created,&$dirs){
        $file=$fixture.'/'.$path;$pending=[];
        for($d=dirname($file);!is_dir($d);$d=dirname($d))$pending[]=$d;
        foreach(array_reverse($pending) as $d){if(!mkdir($d,0700))throw new RuntimeException('fixture mkdir');$dirs[]=$d;}
        if(file_put_contents($file,$data)===false)throw new RuntimeException('fixture write');
        $created[]=$file;
    };
    define('WPMU_PLUGIN_DIR',$fixture.'/mu');
    if($mode!=='phase-loader-disabled')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
    if($mode==='phase-loader-conflict')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
    if($mode==='phase-loader-cli')define('WP_CLI',true);
    function is_admin(){return $GLOBALS['phase_mode']==='phase-loader-admin';}
    function wp_doing_cron(){return $GLOBALS['phase_mode']==='phase-loader-cron';}
    $GLOBALS['phase_mode']=$mode;
    $GLOBALS['phase_trace']=[];
    $plan=json_decode(file_get_contents($plugin.'/runtime-phases/provider-plan.json'),true,512,JSON_THROW_ON_ERROR);
    foreach(['modules/compat/shared-product-core-loader.php','modules/presentation/company-runtime-capability-contract-v1.php','runtime-phases/provider-plan.json'] as $path)
        $write($path,file_get_contents($plugin.'/'.$path));
    foreach(array_keys($plan['phase_sha256']) as $phase){
        if($mode==='phase-loader-missing-phase'&&$phase==='40-booking-and-filters.php')continue;
        $content=file_get_contents($plugin.'/runtime-phases/'.$phase);
        if($mode==='phase-loader-drift'&&$phase==='40-booking-and-filters.php')$content.="\n// changed fixture\n";
        $write('runtime-phases/'.$phase,$content);
    }
    $portable='legacy-mu-tree/shared-product-core/';
    $legacy='mu/shared-product-core/';
    foreach($plan['files'] as $file){
        $stub='<?php $GLOBALS["phase_trace"][]='.var_export($file,true).';';
        if($file==='pricing/rate-generation.php')$stub.=' class Shared_Product_Rate_Generation {}';
        if($file==='pricing/rate-source-batch.php')$stub.=' class Shared_Product_Rate_Source_Batch {}';
        if($mode!=='phase-loader-legacy-only')$write($portable.$file,$stub);
        if(in_array($mode,['phase-loader-legacy','phase-loader-legacy-only','phase-loader-native-partial'],true))$write($legacy.$file,$stub);
    }
    if($mode==='phase-loader-partial')$write($legacy.'core.php','<?php // inert partial legacy');
    if($mode==='phase-loader-native-partial')unlink($fixture.'/'.$portable.'pricing/rate-date-eligibility-readonly-v1.php');
    if($mode==='phase-loader-missing-provider')unlink($fixture.'/'.$portable.'pricing/rate-date-eligibility-readonly-v1.php');
    if($mode==='phase-loader-missing-related-reader')unlink($fixture.'/'.$portable.'adapters/tour-rate-related-options-readonly.php');
    if($mode==='phase-loader-missing-context-reader')unlink($fixture.'/'.$portable.'pricing/tour-context-readonly.php');

    if($mode==='phase-loader-missing-plan')unlink($fixture.'/runtime-phases/provider-plan.json');
    if($mode==='phase-loader-legacy-conflict'){
        foreach($plan['files'] as $file)$write($legacy.$file,'<?php // inert legacy fixture');
        require $fixture.'/'.$legacy.'core.php';
        $GLOBALS['phase_trace']=[];
    }
    $error=match($mode){
        'phase-loader-native-partial','phase-loader-missing-provider','phase-loader-missing-related-reader','phase-loader-missing-context-reader'=>'MAD4B_COMMERCE_PROVIDER_GROUP_INCOMPLETE',
        'phase-loader-missing-plan'=>'MAD4B_COMMERCE_PROVIDER_PLAN_INVALID',
        'phase-loader-missing-phase'=>'MAD4B_COMMERCE_PHASE_MISSING:40-booking-and-filters.php',
        'phase-loader-drift'=>'MAD4B_COMMERCE_PHASE_PLAN_DRIFT:40-booking-and-filters.php',
        'phase-loader-legacy-conflict'=>'MAD4B_COMMERCE_PROVIDER_ROOT_CONFLICT:core.php',
        default=>null
    };
    try{
        require $fixture.'/modules/compat/shared-product-core-loader.php';
        if($error!==null)throw new LogicException('expected preflight failure');
    }catch(RuntimeException $e){
        if($error!==$e->getMessage()||$GLOBALS['phase_trace']!==[])throw $e;
        echo 'PASS '.$mode.PHP_EOL;
        exit(0);
    }
    if(in_array($mode,['phase-loader-disabled','phase-loader-conflict'],true)){
        if($GLOBALS['phase_trace']!==[]||isset($root))throw new RuntimeException('disabled mode loaded');
    }else{
        $admin=in_array($mode,['phase-loader-admin','phase-loader-cli','phase-loader-cron'],true);
        $trace=$GLOBALS['phase_trace'];
        if(count($trace)!==($admin?118:113)||$trace[0]!=='core.php'
            ||$trace[array_key_last($trace)]!=='adapters/commerce-suite-release-certification-v1.php'
            ||count($trace)!==count(array_unique($trace))
            ||class_exists('Shared_Product_Rate_Generation',false))throw new RuntimeException('eager phase trace');
        if(!class_exists('Shared_Product_Rate_Source_Batch')||array_slice($GLOBALS['phase_trace'],-2)!==['pricing/rate-generation.php','pricing/rate-source-batch.php'])
            throw new RuntimeException('lazy phase trace');
        if($root!==$fixture.'/'.($mode==='phase-loader-legacy-only'?$legacy:$portable))throw new RuntimeException('root mismatch');
    }
    echo 'PASS '.$mode.PHP_EOL;
    exit(0);
}
if(str_starts_with($mode,'diagnostic-')){
    $root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
    define('WP_PLUGIN_DIR',dirname($root));
    define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
    define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
    function get_option($key,$default=[]){return $default;}
    function wp_get_environment_type(){return 'production';}
    function plugins_url($path,$file){return 'https://fixture.invalid/plugins/mad4b-commerce/'.$path;}
    function post_type_exists($name){return false;}
    function did_action($name){return 0;}
    function has_filter($name){return false;}
    function rest_get_server(){return new class {function get_routes(){return [];}};}
    function wp_script_is($name,$status){return false;}
    function home_url($path){return 'https://fixture.invalid'.$path;}
    function untrailingslashit($url){return rtrim($url,'/');}
    $GLOBALS['hooks']=[];
    $GLOBALS['wpdb']=new class {public $prefix='fixture_';function prepare($q,...$args){return $q;}function get_var($q){return 1;}};
    $adapters=$root.'/legacy-mu-tree/shared-product-core/adapters/';
    require $root.'/modules/presentation/company-runtime-capability-contract-v1.php';
    require $adapters.'presentation-compatibility-manifest-v1.php';
    require $adapters.'commerce-suite-release-certification-v1.php';
    require $root.'/modules/presentation/company-price-preview-reconcile-provider-v1.php';
    if($mode==='diagnostic-loaded'){
        // Only declare inert test symbols, never call commercial handlers.
        function shared_product_global_offer_coupon_context($cart){}
        function shared_product_global_offer_coupon_code(){}
    }
    $m=Shared_Product_Presentation_Compatibility_v1::manifest();
    $c=shared_commerce_suite_certification_v1();
    $p=MAD4B_Company_Price_Preview_Reconcile_Provider_V1::inspect();
    $pass=$m['capabilities']['presentation_selection_v1']['status']==='supported'
      &&$m['asset_observations']['presentation-selection-state-v1.js']['source']==='packaged_commerce'
      &&$m['asset_observations']['presentation-selection-state-v1.js']['enqueued']===false
      &&$c['projection_asset_observation']['present']===true
      &&$c['projection_provider_loaded']===false
      &&$c['components']['fluent_forms']['checks']['selection_projection']===false
      &&$c['components']['offer_engine']['checks']['coupon_bridge']===($mode==='diagnostic-loaded')
      &&$c['commercial_ready']===false&&$c['writes_performed']===false
      &&$p['selection_assets_present']===true
      &&$p['form6_projection_provider_loaded']===false
      &&$p['price_data_or_date_eligibility_certified']===false
      &&!in_array('presentation_js_assets_missing',$p['failures'],true);
    if(!$pass)throw new RuntimeException('diagnostic contract mismatch');
    echo 'PASS '.$mode.PHP_EOL;
    exit(0);
}
if(str_starts_with($mode,'root-')){
    $fixture=sys_get_temp_dir().'/mad4b-root-'.bin2hex(random_bytes(8));
    if(!mkdir($fixture,0700))throw new RuntimeException('fixture root');
    define('WPMU_PLUGIN_DIR',$fixture);
    $created=[];
    $dirs=[];
    register_shutdown_function(static function()use($fixture,&$created,&$dirs){
        foreach(array_reverse($created) as $file)if(is_file($file)||is_link($file))unlink($file);
        foreach(array_reverse($dirs) as $dir)if(is_dir($dir))rmdir($dir);
        rmdir($fixture);
    });
    $root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
    require $root.'/modules/presentation/company-runtime-capability-contract-v1.php';
    $c=MAD4B_Company_Runtime_Capability_Contract_V1::class;
    $legacy=$fixture.'/shared-product-core/';
    $portable=$root.'/legacy-mu-tree/shared-product-core/';
    $files=['core.php','pricing/currency-provider.php','adapters/form-booking-intent.php'];
    $write=static function(string $rel,bool $link=false)use($legacy,$portable,&$created,&$dirs){
        $file=$legacy.$rel;
        $dir=dirname($file);
        $pending=[];
        for($d=$dir;!is_dir($d);$d=dirname($d))$pending[]=$d;
        foreach(array_reverse($pending) as $d){if(!mkdir($d,0700))throw new RuntimeException('fixture mkdir');$dirs[]=$d;}
        if($link){if(!symlink($portable.$rel,$file))throw new RuntimeException('fixture link');}
        elseif(file_put_contents($file,'<?php // inert fixture')===false)throw new RuntimeException('fixture write');
        $created[]=$file;
    };
    if(str_starts_with($mode,'root-asset-')){
        define('WPMU_PLUGIN_URL','https://fixture.invalid/custom-mu');
        function plugins_url($path,$file){return 'https://fixture.invalid/plugins/'.basename(dirname($file)).'/'.$path;}
        $names=['presentation-selection-state-v1.js','presentation-fluent-projection-v1.js',
         'presentation-fluent-quote-v1.js','presentation-pricing-basis-v1.css','presentation-tour-price-first-qa.css'];
        if($mode==='root-asset-legacy')foreach($names as $name)$write('assets/'.$name);
        if($mode==='root-asset-link')$write('assets/'.$names[0],true);
        foreach($names as $i=>$name){
            $actual=$c::shared_asset($name);
            // Packaged Commerce wins even when stale or linked MU copies exist.
            $path=$portable.'assets/'.$name;
            $url='https://fixture.invalid/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/assets/'.$name;
            $version=$name==='presentation-fluent-quote-v1.js'?hash_file('sha256',$path):(string)filemtime($path);
            if($actual!==['path'=>$path,'url'=>$url,'version'=>$version,'source'=>'packaged_commerce'])
                throw new RuntimeException('asset mismatch '.$name);
        }
        if($mode==='root-asset-portable'){
            function wp_script_is($handle,$status){return $handle==='shared-presentation-selection-v1'&&$status==='registered';}
            function wp_style_is($handle,$status){return false;}
            $observation=$c::shared_asset_observation($names[0],'shared-presentation-selection-v1');
            if($observation!==['present'=>true,'source'=>'packaged_commerce','registered'=>true,'enqueued'=>false,'browser_verified'=>false])
                throw new RuntimeException('registration conflated with browser');
            $observation=$c::shared_asset_observation('missing-fixture.js','shared-presentation-selection-v1');
            if($observation['present']!==false||$observation['registered']!==true||$observation['browser_verified']!==false)
                throw new RuntimeException('stale registration conflated with file');
            $observation=$c::shared_asset_observation($names[3]);
            if($observation['present']!==true||$observation['registered']!==null||$observation['enqueued']!==null)
                throw new RuntimeException('unknown handle conflated with inactive');
        }
        $write('assets/legacy-only-fixture.js');
        $legacyAsset=$c::shared_asset('legacy-only-fixture.js');
        if(($legacyAsset['source']??null)!=='legacy_mu'||($legacyAsset['path']??null)!==$legacy.'assets/legacy-only-fixture.js')
            throw new RuntimeException('legacy-only compatibility missing');
        foreach(['missing-fixture.js','../x.js','a.php','https://fixture.invalid/x.js','a.js?x=1'] as $invalid)
            if($c::shared_asset($invalid)!==null)throw new RuntimeException('invalid asset '.$invalid);
        echo 'PASS '.$mode.PHP_EOL;
        exit(0);
    }
    $expected=match($mode){
        'root-portable','root-legacy','root-partial','root-link'=>$portable,
        'root-missing','root-invalid'=>null,
        default=>throw new RuntimeException('unknown root case')
    };
    if($mode==='root-legacy')foreach($files as $file)$write($file);
    if($mode==='root-partial')$write($files[0]);
    if($mode==='root-link')foreach($files as $file)$write($file,$file===$files[0]);
    if($mode==='root-missing')$files[]='absent-fixture.php';
    if($mode==='root-invalid')$files[]='pricing/../core.php';
    $actual=$c::shared_provider_root($files);
    if($actual!==$expected)throw new RuntimeException('root decision mismatch: '.$mode);
    if($c::shared_provider_root([])!==null||$c::shared_provider_root(['/core.php'])!==null
        ||$c::shared_provider_root(['https://fixture.invalid/core.php'])!==null
        ||$c::shared_provider_root(['pricing//currency-provider.php'])!==null
        ||$c::shared_pricing_root(['adapters/form-booking-intent.php'])!==null)
        throw new RuntimeException('invalid path admitted');
    if($c::runtime_mode()!=='disabled'||function_exists('pricing_public_fx_snapshot'))
        throw new RuntimeException('resolver changed mode or loaded provider');
    echo 'PASS '.$mode.PHP_EOL;
    exit(0);
}
define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
if(in_array($mode,['presentation','partial','existing','conflict'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
if(in_array($mode,['commerce','conflict'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
$GLOBALS['hooks']=[];
if($mode==='appearance'){
 define('WP_CONTENT_DIR', sys_get_temp_dir().'/mad4b-public-appearance-'.bin2hex(random_bytes(10)));
 if (!mkdir(WP_CONTENT_DIR,0700)) throw new RuntimeException('Fixture directory unavailable');
 $GLOBALS['admin']=true;
 $GLOBALS['multi']=false;
 $GLOBALS['name']='Fixture Brand';
 $GLOBALS['origin']='https://fixture.invalid/';
 function current_user_can($c){return $c==='manage_options'&&$GLOBALS['admin'];}
 function is_multisite(){return $GLOBALS['multi'];}
 function get_bloginfo($k){return $GLOBALS['name'];}
 function wp_strip_all_tags($v){return strip_tags($v);}
 function untrailingslashit($v){return rtrim($v,'/');}
 function home_url($x='/'){return $GLOBALS['origin'];}
 function get_option($k,$d=false){return $d;}
 function get_theme_mod($k){return false;}
 function get_site_icon_url($size){return '';}
 function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
 function wp_generate_password($n,$x,$y){return bin2hex(random_bytes(8));}
 function check($v,$name){if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
 require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-system-appearance-v1.php';
 $c='MAD4B_Company_System_Appearance_V1';
 $file=WP_CONTENT_DIR.'/mad4b-company-appearance-public.json';
 try {
 check(!class_exists('MAD4B_SCP_Site_Profile',false),'no site identity class');
 check($c::sync_public_appearance(),'native admin snapshot created');
 $data=json_decode(file_get_contents($file),true);
 check($data['site_origin']==='https://fixture.invalid'&&$data['site_name']==='Fixture Brand','local public branding');
 $original=file_get_contents($file);
 check($c::sync_public_appearance()&&$original===file_get_contents($file),'idempotent write');
 $GLOBALS['name']='New Brand';$GLOBALS['admin']=false;
 check(!$c::sync_public_appearance()&&file_get_contents($file)===$original,'unprivileged update rejected');
 $GLOBALS['admin']=true;$GLOBALS['multi']=true;
 check(!$c::sync_public_appearance()&&file_get_contents($file)===$original,'shared multisite snapshot rejected');
 $GLOBALS['multi']=false;$GLOBALS['origin']='http://fixture.invalid/';
 check(!$c::sync_public_appearance()&&file_get_contents($file)===$original,'invalid origin rejected');
 $GLOBALS['origin']='https://fixture.invalid/';
 check($c::sync_public_appearance()&&json_decode(file_get_contents($file),true)['site_name']==='New Brand','local brand refresh');
 } finally {
  if(is_file($file))unlink($file);
  rmdir(WP_CONTENT_DIR);
 }
 echo "LOCAL_APPEARANCE_PASS".PHP_EOL;
 exit(0);
}
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=$h;}
function add_filter($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=$h;}
function add_shortcode($h,$cb){$GLOBALS['hooks'][]=$h;}
if($mode==='partial'){function pricing_currency_convert(){}}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
require $root.'/modules/presentation/company-runtime-capability-contract-v1.php';
if($mode==='existing'){
 require $root.'/legacy-mu-tree/shared-product-core/pricing/currency-provider.php';
 require $root.'/legacy-mu-tree/shared-product-core/pricing/price-presenter.php';
}
$s=MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_projection_group();
$expected=match($mode){'presentation','existing'=>'symbols_available','partial'=>'partial_provider_conflict',default=>'not_applicable'};
if($s!==$expected)throw new RuntimeException($s);
if($s==='symbols_available'){
 foreach(MAD4B_Company_Runtime_Capability_Contract_V1::presentation_projection_load_plan() as $r)foreach($r['symbols'] as $symbol)if(!function_exists($symbol))throw new RuntimeException($symbol);
 $hooks=$GLOBALS['hooks'];
 if(MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_projection_group()!=='symbols_available'||$hooks!==$GLOBALS['hooks'])throw new RuntimeException('duplicate registration');
 if(pricing_price_amount('12.5')!==12.5||pricing_price_amount(-1)!==null)throw new RuntimeException('native amount contract');
}elseif(function_exists('pricing_tour_price_projection'))throw new RuntimeException('unexpected projection');
// Existing native providers remain authoritative; these fixtures exercise only
// local presentation registration and request-scoped CSS, never checkout.
if(in_array($mode,['presentation','commerce','disabled','conflict'],true)){
 define('LSCWP_V','fixture');
 define('WP_CONTENT_DIR',dirname(__DIR__).'/wp-content');
 $GLOBALS['fixture_route']='tour';
 $GLOBALS['fixture_admin']=false;
 $GLOBALS['fixture_ajax']=false;
 $GLOBALS['fixture_preview']=false;
 $GLOBALS['fixture_status']='publish';
 $GLOBALS['fixture_password']=false;
 $GLOBALS['fixture_assets']=[];
 function did_action($tag){return (int)($GLOBALS['fixture_late']??false);}
 function is_admin(){return $GLOBALS['fixture_admin'];}
 function wp_doing_ajax(){return $GLOBALS['fixture_ajax'];}
 function is_preview(){return $GLOBALS['fixture_preview'];}
 function is_front_page(){return false;}
 function is_singular($type){return $GLOBALS['fixture_route']==='tour'&&$type==='tours-and-activities';}
 function get_queried_object_id(){return 1;}
 function get_post_status($id){return $GLOBALS['fixture_status'];}
 function post_password_required($id){return $GLOBALS['fixture_password'];}
 function do_action(...$args){}
 function content_url($s){return 'https://fixture.invalid/wp-content/'.$s;}
 function plugins_url($s,$f){return 'https://fixture.invalid/wp-content/plugins/'.basename(dirname($f)).'/'.$s;}
 function wp_enqueue_style($h,$url,...$args){$GLOBALS['fixture_assets'][$h.'-css']=$url;}
 function wp_enqueue_script($h,$url,...$args){$GLOBALS['fixture_assets'][$h.'-js']=$url;}
 function wp_add_inline_script(...$args){}
 function local_check($ok,$label){if(!$ok)throw new RuntimeException($label);}
 local_check(!class_exists('MAD4B_SCP_Site_Profile',false),'fixture unexpectedly enrolled');
 $active=in_array($mode,['presentation','commerce'],true);
 $GLOBALS['fixture_late']=true;
 local_check(MAD4B_Company_Runtime_Capability_Contract_V1::load_tour_css_stability()===($active?'registration_already_completed':'not_applicable'),'late css registration');
 $GLOBALS['fixture_late']=false;
 $before=count($GLOBALS['hooks']);
 local_check(MAD4B_Company_Runtime_Capability_Contract_V1::load_tour_css_stability()===($active?'loaded':'not_applicable'),'native css owner load');
 local_check(count($GLOBALS['hooks'])-$before===($active?1:0),'native css hook registration');
 $before=count($GLOBALS['hooks']);
 local_check(MAD4B_Company_Runtime_Capability_Contract_V1::load_tour_css_stability()===($active?'existing_owner':'not_applicable'),'native css owner reuse');
 local_check(count($GLOBALS['hooks'])===$before,'no duplicate CSS hook');
 if(!$active) require $root.'/modules/commerce/378-mad4b-tour-single-css-stability.php';
 require $root.'/modules/presentation/extra-selection-ui.php';
 require dirname($root).'/mad4b-platform/modules/compat/345-mad4b-shared-social-rail.php';
 $active=in_array($mode,['presentation','commerce'],true);
 $c=MAD4B_Tour_Single_CSS_Stability_V1::class;
 local_check($c::eligible()===$active,'local css eligibility');
 $before=count($GLOBALS['hooks']);
 $c::install();
 local_check(count($GLOBALS['hooks'])-$before===($active?2:0),'local css filters');
 if($active){
  foreach(['fixture_route'=>'archive','fixture_admin'=>true,'fixture_ajax'=>true,'fixture_status'=>'draft','fixture_password'=>true] as $key=>$value){
   $old=$GLOBALS[$key];$GLOBALS[$key]=$value;
   local_check(!$c::eligible(),'css excluded '.$key);$GLOBALS[$key]=$old;
  }
 }
 local_check($c::readback()['global_options_mutated']===false,'global options unchanged');
 MAD4B_Extra_Selection_Presentation_V1::init();
 local_check(in_array('extra_select_actions',$GLOBALS['hooks'],true)===$active,'local extra registration');
 MAD4B_Shared_Social_Rail::boot();
 local_check(MAD4B_Shared_Social_Rail::scope(),'local social asset pair');
 MAD4B_Shared_Social_Rail::assets();
 local_check(count($GLOBALS['fixture_assets'])===2,'local social assets enqueued');
 local_check(str_contains($GLOBALS['fixture_assets']['mad4b-shared-social-rail-js'],'/mad4b-platform/legacy-mu-tree/assets/'),'plugin asset fallback');
 $GLOBALS['fixture_admin']=true;
 local_check(!MAD4B_Shared_Social_Rail::frontend(),'social admin excluded');
 $GLOBALS['fixture_admin']=false;$GLOBALS['fixture_preview']=true;
 local_check(!MAD4B_Shared_Social_Rail::frontend(),'social preview excluded');
 echo 'LOCAL_UI_PASS '.$mode.PHP_EOL;
}
echo 'PASS '.$mode.PHP_EOL;
