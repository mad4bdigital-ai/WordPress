<?php
namespace Elementor {
    class Plugin {}
    class Element_Base {
        public int $calls=0;
        public bool $throw=false;
        public function get_children(){
            ++$this->calls;
            if(isset($GLOBALS['filters'][10]['__return_false']) ||
               isset($GLOBALS['filters'][100]['__return_false']))
                throw new \RuntimeException('visibility leaked into CSS');
            if(!isset($GLOBALS['filters'][10]['native_global_widget']))
                throw new \RuntimeException('unrelated filter removed');
            if($this->throw)throw new \RuntimeException('native exception');
            return [];
        }
    }
}
namespace Elementor\Core\Files\CSS {
    class Post {
        public function __construct(public int $id=0){}
        public static function create($id){return new static($id);}
        public function enqueue(){$GLOBALS['native_enqueues'][]=$this->id;}
        public function get_name(){return 'post';}
        public function get_post_id(){return $this->id;}
        public function get_path(){return $GLOBALS['fixture_dir'].'/post-'.$this->id.'.css';}
        public function get_content(){return $GLOBALS['native_content']??'';}
        protected function use_external_file(){return ($GLOBALS['options']['elementor_css_print_method']??'external')!=='internal';}
        public function write(){file_put_contents($this->get_path(),$this->get_content());}
        public function delete(){unlink($this->get_path());}
        public function update(){
            if($this->get_content()!=='')$this->write();else $this->delete();
            $GLOBALS['meta'][$this->id]['_elementor_css']=$this->use_external_file()?['status'=>'file']:['status'=>'inline','css'=>$this->get_content()];
        }
    }
    class Dynamic extends Post {public function get_name(){return 'dynamic';}}
}
namespace {
    define('ABSPATH',__DIR__);
    define('WP_PLUGIN_DIR',__DIR__.'/../wp-content/plugins');
    $GLOBALS['filters']=[];
    function add_action(...$args){$GLOBALS['registered_actions'][]=$args;}
    function absint($v){return abs((int)$v);}
    function get_option($key,$default=[]){return $GLOBALS['options'][$key]??$default;}
    function update_option($key,$value,$autoload=false){$GLOBALS['options'][$key]=$value;return true;}
    function apply_filters($hook,$value){return $value;}
    function get_post_type($id){return $id===120?'page':($id%2?'jet-engine':'elementor_library');}
    function metadata_exists($type,$id,$key){return isset($GLOBALS['meta'][$id][$key]);}
    function delete_post_meta($id,$key){unset($GLOBALS['meta'][$id][$key]);return true;}
    function get_post_meta($id,$key,$single){if(isset($GLOBALS['meta'][$id][$key]))return $GLOBALS['meta'][$id][$key];if($key!=='_elementor_data')return '';return json_encode([['id'=>'root','elType'=>'container','settings'=>[],'elements'=>[['id'=>'child','elType'=>'container','settings'=>['container_type'=>'grid'],'elements'=>[]]]]]);}
    function home_url($path=''){return ($GLOBALS['fixture_origin']??'https://fixture.invalid').$path;}
    function wp_style_is($handle,$status){return ($GLOBALS['printed_styles'][$handle]??false)&&$status==='done';}
    function wp_get_environment_type(){return 'staging';}
    function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
    function wp_cache_delete(...$args){return true;}
    function update_post_meta($id,$key,$value){$GLOBALS['meta'][$id][$key]=$value;return true;}
    function get_post($id){return (object)['ID'=>$id,'post_type'=>get_post_type($id),'post_status'=>'publish'];}
    function add_option($key,$value,...$args){if(isset($GLOBALS['options'][$key]))return false;return update_option($key,$value);}
    function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
    function is_preview(){return false;}
    function is_singular($type){return $type==='tours-and-activities';}
    function esc_attr($value){return htmlspecialchars($value,ENT_QUOTES);}
    function wp_next_scheduled($hook){return false;}
    function wp_schedule_single_event(...$args){return true;}
    class WP_Error {
        public function __construct(public string $code,public string $message=''){}
        public function get_error_code(){return $this->code;}
    }
    class WP_CLI {
        public static function add_command(...$args){}
        public static function error($message){throw new RuntimeException($message);}
        public static function line($message){$GLOBALS['cli_report']=json_decode($message,true);}
    }
    class MAD4B_SCP_Policy {public static function can_mutate(){return true;}}

    function is_admin(){return $GLOBALS['is_admin']??false;}
    function current_user_can($cap){return $cap==='manage_options'&&($GLOBALS['manage_options']??false);}
    function wp_doing_ajax(){return $GLOBALS['is_ajax']??false;}
    function delete_transient($key){unset($GLOBALS['transients'][$key]);}
    function get_transient($key){return $GLOBALS['transients'][$key]??false;}
    function set_transient($key,$value,$ttl){$GLOBALS['transients'][$key]=$value;return true;}
    class FixtureDB {
        public $posts='posts';
        public $postmeta='postmeta';
        public function prepare($sql,...$args){if(stripos($sql,'LIMIT')!==false||stripos($sql,'post_type IN')!==false)throw new RuntimeException('discovery cap or hardcoded type');return $sql;}
        public function get_col($sql){return range(1,120);}
    }

    function add_filter($hook,$fn,$priority=10,$args=1){$GLOBALS['filters'][$priority][$fn]=$args;return true;}
    function remove_filter($hook,$fn,$priority=10){
        if(!isset($GLOBALS['filters'][$priority][$fn]))return false;
        unset($GLOBALS['filters'][$priority][$fn]);return true;
    }
    function check($condition,$message){
        if(!$condition)throw new RuntimeException($message);
        echo "PASS $message\n";
    }
    require $argv[1]??__DIR__.'/../wp-content/plugins/mad4b-platform/modules/presentation/mad4b-elementor-widget-css-integrity-v1.php';
    $class=MAD4B_Elementor_Widget_CSS_Integrity_V1::class;
    if(!isset($argv[1])){
        $owner=(new ReflectionClass($class))->getFileName();
        check(realpath($owner)===realpath(WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/native-elementor-css-lifecycle.php'),'Platform owns CSS lifecycle implementation');
        $registered=count($GLOBALS['registered_actions']);
        require WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/native-elementor-css-lifecycle.php';
        require __DIR__.'/../wp-content/plugins/mad4b-platform/modules/presentation/mad4b-elementor-widget-css-integrity-v1.php';
        check(count($GLOBALS['registered_actions'])===$registered,'MU compatibility and native owner do not duplicate hooks');
    }

    if(($argv[2]??'')==='--atomic-worker'){
        for($i=0;$i<25;$i++)$class::atomic_native_file($argv[3],str_repeat($argv[4],131072));
        exit(0);
    }

    $css=new \Elementor\Core\Files\CSS\Post();
    $el=new \Elementor\Element_Base();
    $h='elementor/element/get_child_type';
    add_filter($h,'native_global_widget',10,2);
    $class::prepare_native_css_children($css,$el);
    check($el->calls===0,'no extra traversal without visibility pruning');
    add_filter($h,'__return_false',10);
    add_filter($h,'__return_false',100);
    $class::prepare_native_css_children($css,$el);
    check($el->calls===1,'native child traversal restored');
    check(isset($GLOBALS['filters'][10]['__return_false'],$GLOBALS['filters'][100]['__return_false']),'both visibility callbacks restored');
    check($GLOBALS['filters'][10]['native_global_widget']===2,'native global widget callback preserved');
    $class::prepare_native_css_children(new \Elementor\Core\Files\CSS\Dynamic(),$el);
    check($el->calls===1,'context-dependent dynamic CSS unchanged');
    $el->throw=true;
    try{$class::prepare_native_css_children($css,$el);throw new RuntimeException('expected exception missing');}
    catch(RuntimeException $e){check($e->getMessage()==='native exception','native exception preserved');}
    check(isset($GLOBALS['filters'][10]['__return_false'],$GLOBALS['filters'][100]['__return_false']),'visibility restored after exception');
    remove_filter($h,'__return_false',10);
    $el->throw=false;
    $class::prepare_native_css_children($css,$el);
    check(!isset($GLOBALS['filters'][10]['__return_false'])&&isset($GLOBALS['filters'][100]['__return_false']),'only originally present callback restored');
    $GLOBALS['options']['mad4b_native_elementor_css_templates_v1']=range(1,48);
    $GLOBALS['wpdb']=new FixtureDB();
    $preview=$class::reconcile_route_templates(false);
    check($preview['candidate_count']===120,'discover every template beyond previous 64 cap');
    check($preview['catalog_size']===120 && count($preview['would_add'])===72,'nested authored layouts enrolled beyond previous 48 cap');
    check(count($class::template_ids())===48,'preview does not persist catalog');
    $applied=$class::reconcile_route_templates(true);
    check($applied['state']==='written_verified' && count($class::template_ids())===120,'uncapped catalog roundtrip');
    $GLOBALS['options']['mad4b_native_elementor_css_templates_v1']=range(1,48);
    $class::maybe_admin_reconcile();
    check(count($class::template_ids())===48,'frontend cannot enroll catalog');
    $GLOBALS['is_admin']=true;
    $class::maybe_admin_reconcile();
    check(count($class::template_ids())===48,'unprivileged admin cannot enroll catalog');
    $GLOBALS['manage_options']=true;
    $GLOBALS['is_ajax']=true;
    $class::maybe_admin_reconcile();
    check(count($class::template_ids())===48,'AJAX cannot enroll catalog');
    $GLOBALS['is_ajax']=false;
    $class::maybe_admin_reconcile();
    check(count($class::template_ids())===120,'existing authorized admin native enrollment preserved');

    $dir=sys_get_temp_dir().'/mad4b-css-fixture-'.bin2hex(random_bytes(6));
    mkdir($dir);
    $GLOBALS['fixture_dir']=$dir;
    $GLOBALS['options']['elementor_active_kit']=900;
    $GLOBALS['meta'][501]['_elementor_data']=json_encode([
        ['widgetType'=>'template','settings'=>['template_id'=>502]],
        ['widgetType'=>'jet-accordion','settings'=>['toggles'=>[
            ['content_type'=>'template','item_template_id'=>503],
            ['content_type'=>'editor','item_template_id'=>999]
        ]]],
        ['widgetType'=>'jet-listing-grid','settings'=>['__dynamic__'=>['lisitng_id'=>'dynamic']]]
    ]);
    $GLOBALS['meta'][502]['_elementor_data']=json_encode([['widgetType'=>'template','settings'=>['template_id'=>501]]]);
    $GLOBALS['meta'][503]['_elementor_data']='[]';
    $graph=$class::dependency_snapshot(501);
    check(array_keys($graph['sources'])===[501,502,503],'native nested and accordion template dependencies resolved');
    check($graph['cycles']===[501],'cyclic dependencies terminate without arbitrary limits');
    check($graph['unresolved'][501]===['listing'],'dynamic provider dependency reported without guessing');
    $rev=$class::source_revision(501);
    $GLOBALS['meta'][503]['_elementor_page_settings']=['changed'=>true];
    check($class::source_revision(501)!==$rev,'nested template edit invalidates parent source identity');
    $GLOBALS['meta'][503]['_elementor_data']='';
    check($class::dependency_snapshot(501)['unresolved'][503]===['missing_source'],'missing referenced source reported');

    $GLOBALS['meta'][900]['_elementor_page_settings']=['primary'=>'#123456'];
    $GLOBALS['meta'][1]['_elementor_css']=['status'=>'file'];
    $file=$dir.'/post-1.css';
    $original='.elementor-element-child{--display:grid}';
    file_put_contents($file,$original);
    $first=$class::fast_audit(1);
    check($first['status']==='complete','native external CSS audit');
    $time=filemtime($file);
    file_put_contents($file,str_replace('child','xxxxx',$original));touch($file,$time);
    check($class::fast_audit(1)['status']==='incomplete','same-length same-mtime corruption invalidates receipt');
    file_put_contents($file,$original);
    check($class::fast_audit(1)['status']==='complete','valid external CSS recertified');
    file_put_contents($file,str_replace('grid','flex',$original));touch($file,$time);
    check($class::fast_audit(1)['status']==='revision_changed','same-selector declaration change requires native comparison');
    file_put_contents($file,$original);
    $GLOBALS['meta'][1]['_elementor_element_cache']=['stale'=>true];
    $GLOBALS['meta'][1]['_elementor_page_settings']=['new'=>'style'];
    $class::track_elementor_source(1,1,'_elementor_data','changed');
    check(!isset($GLOBALS['meta'][1]['_elementor_element_cache']),'native editor save invalidates only derived element cache');
    check($class::fast_audit(1)['status']==='revision_changed','editor source change retains prior receipt for comparison');
    $GLOBALS['meta'][900]['_elementor_page_settings']=['primary'=>'#abcdef'];
    check($class::fast_audit(1)['status']==='revision_changed','global kit revision cannot reuse old receipt');
    $GLOBALS['meta'][1]['_elementor_css']=['status'=>'inline','css'=>$original];
    check($class::fast_audit(1)['status']==='revision_changed','native inline CSS mode change requires native comparison');
    $GLOBALS['meta'][1]['_elementor_css']['css']=str_replace('child','xxxxx',$original);
    check($class::fast_audit(1)['status']==='incomplete','inline content change invalidates receipt');
    $tokens=$class::inspect_kit_tokens([
        'system_typography'=>[['_id'=>'shared','font'=>'A']],
        'custom_typography'=>[['_id'=>'shared','font'=>'B'],['_id'=>'same','font'=>'C'],['font'=>'C','_id'=>'same']],
        'system_colors'=>[['_id'=>'primary','color'=>'#000']],
        'custom_colors'=>[['_id'=>'primary','color'=>'#fff'],['bad'=>true]]
    ]);
    check($tokens['typography']['conflicting_ids']===['shared'=>2],'conflicting global token identities detected across native groups');
    check($tokens['typography']['duplicate_ids']===['shared'=>2,'same'=>2],'identical duplicate tokens distinguished from conflicting tokens');
    check($tokens['colors']['conflicting_ids']===['primary'=>2]&&$tokens['colors']['invalid_rows']===1,'native color conflicts and invalid identities reported');
    $settings=['custom_typography'=>[
        ['_id'=>'font','typography_font_family'=>'Cairo','weight'=>700],
        ['_id'=>'font','typography_font_family'=>'Nunito','weight'=>700],
        ['_id'=>'font','typography_font_family'=>'Nunito','weight'=>700],
        ['_id'=>'hold','typography_font_family'=>'A','weight'=>400],
        ['_id'=>'hold','typography_font_family'=>'B','weight'=>700]
    ]];
    $plan=$class::plan_typography_reconciliation($settings,['font'=>['en'=>'Nunito','ar'=>'Nunito'],'hold'=>['en'=>'B']]);
    check($plan['removed']===2&&$plan['resolved']===['font'=>2],'observed effective native font retained while duplicates collapse');
    check($plan['held']===['hold'=>'effective_context_or_non_font_conflict'],'different authored controls never silently removed');
    $plan=$class::plan_typography_reconciliation($settings,['font'=>['en'=>'Nunito','ar'=>'Cairo']]);
    check($plan['removed']===0,'different locale font observations prevent collapse');
    $plan=$class::plan_typography_reconciliation($settings,[]);
    check($plan['removed']===0,'missing context evidence prevents conflicting token rewrite');

    $GLOBALS['native_content']=$original;
    $GLOBALS['meta'][1]['_elementor_css']=['status'=>'file'];
    check($class::native_comparison(1)['state']==='exact_native_match','full native artifact comparison distinct from coverage');
    $GLOBALS['native_content']=str_replace('grid','flex',$original);
    check($class::native_comparison(1)['state']==='context_or_artifact_difference','native comparison reports declaration divergence without write');
    check(file_get_contents($file)===$original,'comparison does not overwrite CSS');
    $GLOBALS['options']['elementor_css_print_method']='external';
    $revision=$class::source_revision(1);
    $GLOBALS['native_content']=$original;
    $digest=hash('sha256',$original);
    $class::publish_native_repair(1,$revision,$digest);
    check(file_get_contents($file)===$original,'atomic native external repair publishes exact bytes');
    check(!$class::native_style_already_delivered(1,$digest),'matching file without delivery cannot suppress fallback');
    $GLOBALS['printed_styles']['elementor-post-1']=true;
    check($class::native_style_already_delivered(1,$digest),'matching native printed style can suppress duplicate fallback');
    check(!$class::native_style_already_delivered(1,hash('sha256','other')),'different native CSS cannot suppress fallback');

    $lockPath=sys_get_temp_dir().'/mad4b-native-elementor-css-'.hash('sha256',realpath(dirname($file)).'/'.basename($file)).'.lock';
    $held=fopen($lockPath,'c');
    flock($held,LOCK_EX);
    try{$class::publish_native_repair(1,$revision,$digest);throw new RuntimeException('expected lock rejection');}
    catch(RuntimeException $e){check($e->getMessage()==='native_css_lock_busy','all managed writers respect the same document lock');}
    finally{flock($held,LOCK_UN);fclose($held);}

    $GLOBALS['native_content']='partial';
    try{$class::publish_native_repair(1,$revision,$digest);throw new RuntimeException('expected divergence');}
    catch(RuntimeException $e){check($e->getMessage()==='native_css_publish_revision_changed','divergent compiler output rejected before write');}
    check(file_get_contents($file)===$original,'divergence preserves previous file');
    $GLOBALS['native_content']='';
    try{$class::publish_native_repair(1,$revision,$digest);throw new RuntimeException('expected empty rejection');}
    catch(RuntimeException $e){check($e->getMessage()==='native_css_publish_unexpected_empty','unexpected empty native output cannot delete existing file');}
    $GLOBALS['native_content']=$original;
    $GLOBALS['meta'][900]['_elementor_page_settings']=['primary'=>'#654321'];
    try{$class::publish_native_repair(1,$revision,$digest);throw new RuntimeException('expected source rejection');}
    catch(RuntimeException $e){check($e->getMessage()==='native_css_publish_revision_changed','stale source rejected before publication');}
    $GLOBALS['options']['elementor_css_print_method']='internal';
    $class::publish_native_repair(1,$class::source_revision(1),$digest);
    check($GLOBALS['meta'][1]['_elementor_css']['css']===$original,'native inline publication preserves native metadata mode');
    check(file_get_contents($file)===$original,'inline publication does not overwrite external file');
    check(count(glob($dir.'/.mad4b-native-css-*'))===0,'atomic temporary files removed');
    $a=str_repeat('a',131072);$b=str_repeat('b',131072);
    $class::atomic_native_file($file,$a);
    $workers=[];
    foreach(['a','b'] as $char){
        $pipes=[];
        $proc=proc_open([PHP_BINARY,__FILE__,$argv[1]??__DIR__.'/../wp-content/plugins/mad4b-platform/modules/presentation/mad4b-elementor-widget-css-integrity-v1.php','--atomic-worker',$file,$char],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('worker start failed');
        fclose($pipes[0]);$workers[]=[$proc,$pipes];
    }
    $valid=true;
    $reads=0;
    $deadline=microtime(true)+10;
    do{
        $raw=file_get_contents($file);
        $valid=$valid&&($raw===$a||$raw===$b);
        $reads++;
        usleep(1000);
        $running=false;
        foreach($workers as [$proc,$pipes])if(proc_get_status($proc)['running'])$running=true;
    }while($running&&microtime(true)<$deadline);
    foreach($workers as [$proc,$pipes]){
        if(proc_get_status($proc)['running']){proc_terminate($proc);$valid=false;}
        $stderr=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);proc_close($proc);
        if($stderr!=='')$valid=false;
    }
    check($valid&&$reads>0,'concurrent atomic writers and reader never expose partial bytes');
    check(count(glob($dir.'/.mad4b-native-css-*'))===0,'concurrent temporary files removed');
    // Exercise the two actual compatibility callers with the shared publisher.
    $GLOBALS['fixture_origin']='https://tours.dev.mad4b.com';
    $GLOBALS['is_admin']=false;
    $GLOBALS['options']['elementor_css_print_method']='external';
    require WP_PLUGIN_DIR.'/mad4b-commerce/modules/commerce/312-mad4b-rate-css-resilience.php';
    $rate=MAD4B_Rate_CSS_Resilience_V1::class;
    $target=$rate::TARGET;
    $GLOBALS['options']['mad4b_scp_brand_context_profile_v1']=['site_uuid'=>$rate::UUID];
    $rateFile=$dir.'/post-'.$target.'.css';
    $rateCss=str_repeat('.elementor-56197 .elementor-element-2d192ba .jet-toggle__label-text{color:blue}',80);
    file_put_contents($rateFile,$rateCss);
    $GLOBALS['meta'][$target]['_elementor_css']=['status'=>'file'];
    check($rate::canonical_css()===$rateCss,'legacy rate owner resolves native external CSS');
    $rate::enqueue_native();
    check($GLOBALS['native_enqueues']===[$target],'native rate stylesheet registered before head through vendor enqueue');
    $GLOBALS['is_admin']=true;
    $rate::enqueue_native();
    check($GLOBALS['native_enqueues']===[$target],'legacy early native enqueue remains frontend-scoped');
    $GLOBALS['is_admin']=false;

    $GLOBALS['printed_styles']['elementor-post-'.$target]=true;
    ob_start();$rate::render();$html=ob_get_clean();
    check($html==='','legacy shadow not duplicated when native CSS already delivered');
    $GLOBALS['printed_styles']['elementor-post-'.$target]=false;
    ob_start();$rate::render();$html=ob_get_clean();
    check(str_contains($html,'mad4b-rate-css-shadow'),'legacy fallback retained when native delivery not observed');
    $GLOBALS['native_content']=$rateCss;
    $result=$rate::refresh();
    check(is_array($result)&&$result['ok']&&$result['sha256']===hash('sha256',$rateCss),'legacy refresh calls shared native publication and verifies readback');
    unlink($rateFile);
    define('WP_CLI',true);
    require WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/380-mad4b-elementor-css-native-reconcile.php';
    $cli=new MAD4B_Elementor_CSS_Native_Reconcile_CLI();
    $GLOBALS['native_content']=str_repeat('.elementor-element-child{display:grid}',10);
    $GLOBALS['meta'][1]['_elementor_css']=['status'=>'file'];
    $cli->reconcile([],['origin'=>home_url('/'),'ids'=>'1','only-ids'=>true,'apply'=>true,'expected-kit-css-sha256'=>hash('sha256','')]);
    check($GLOBALS['cli_report']['applied_ids']===[1]&&$GLOBALS['cli_report']['readback_verified'],'existing CLI reconciliation uses shared writer and verifies exact readback');
    file_put_contents($file,'stale');
    $result=MAD4B_Elementor_CSS_Native_Reconcile_CLI::after_wpml_publication(1);
    check(is_array($result)&&$result['regenerated']&&$result['independent_native_readback'],'WPML post-publication uses shared writer and verifies readback');
    unlink($file);rmdir($dir);


}
