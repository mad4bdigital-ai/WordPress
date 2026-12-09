<?php
/** Contract proof of typed JetEngine Listing references; never boots WordPress or writes sites. */
namespace Elementor {
    class Native_Listing_Widget {
        public $control_enabled = true;
        public function get_controls($id) {
            return $this->control_enabled && $id === 'lisitng_id' ? ['type'=>'jet-query','label'=>'Listing'] : false;
        }
    }
    class Widget_Manager {
        public $widget;
        public function __construct() {$this->widget=new Native_Listing_Widget();}
        public function get_widget_types($id) {return $id === 'jet-listing-grid' ? $this->widget : null;}
    }
    class Plugin {
        public static $instance;
        public $widgets_manager;
    }
}
namespace {
    define('ABSPATH',__DIR__.'/');
    class MAD4B_SCP_Adapter_Base {}
    class WP_Error {
        private $code;
        public function __construct($code,$message='') {$this->code=$code;}
        public function get_error_code() {return $this->code;}
    }
    function is_wp_error($x) {return $x instanceof WP_Error;}
    function wp_json_encode($v) {return json_encode($v);}
    function absint($v) {return abs((int)$v);}
    $postmap=[
        35134=>['post_type'=>'elementor_library','post_status'=>'publish'],
        35104=>['post_type'=>'elementor_library','post_status'=>'publish'],
        33747=>['post_type'=>'jet-engine','post_status'=>'publish'],
        33749=>['post_type'=>'jet-engine','post_status'=>'publish'],
        33751=>['post_type'=>'jet-engine','post_status'=>'publish'],
        44444=>['post_type'=>'post','post_status'=>'publish'],
        55555=>['post_type'=>'jet-engine','post_status'=>'draft'],
    ];
    $language=[35134=>'de',35104=>'fr',33747=>'en',33749=>'fr',33751=>'de',44444=>'de',55555=>'de'];
    function get_post($id) {global $postmap;return isset($postmap[$id])?(object)$postmap[$id]:null;}
    function apply_filters($hook,$initial,$id) {global $language;return $hook==='wpml_post_language_details'&&isset($language[$id])?['language_code'=>$language[$id]]:null;}
    \Elementor\Plugin::$instance=new \Elementor\Plugin();
    \Elementor\Plugin::$instance->widgets_manager=new \Elementor\Widget_Manager();
    require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-elementor-adapter.php';
    $a=new MAD4B_SCP_Elementor_Adapter();
    $policy=new \ReflectionMethod($a,'validate_settings_policy');
    $passed=0;
    function check_policy($name,$result,$expect) {
        global $passed;
        $actual=is_wp_error($result)?$result->get_error_code():'allowed';
        if($actual!==$expect){fwrite(STDERR,"FAIL $name: expected=$expect actual=$actual\n");exit(1);}
        $passed++;echo "PASS $name\n";
    }
    $fr=['post_id'=>35104,'widget_id'=>'f7aad8'];
    $de=['post_id'=>35134,'widget_id'=>'f7aad8'];
    check_policy('French listing allowed',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33749'],[],$fr),'allowed');
    check_policy('German listing allowed',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751'],[],$de),'allowed');
    check_policy('Cross-language English listing rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33747'],[],$de),'mad4b_elementor_listing_language_unverified');
    check_policy('Cross-language German listing rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751'],[],$fr),'mad4b_elementor_listing_language_unverified');
    check_policy('Wrong post type rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'44444'],[],$de),'mad4b_elementor_listing_reference_type_mismatch');
    check_policy('Unpublished Listing rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'55555'],[],$de),'mad4b_elementor_listing_reference_type_mismatch');
    check_policy('Unknown listing rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'88888'],[],$de),'mad4b_elementor_listing_reference_type_mismatch');
    check_policy('Non-numeric Listing rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751;DROP'],[],$de),'mad4b_elementor_listing_reference_invalid');
    check_policy('Zero Listing rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'0'],[],$de),'mad4b_elementor_listing_reference_invalid');
    check_policy('Negative Listing rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>-33751],[],$de),'mad4b_elementor_listing_reference_invalid');
    check_policy('Missing context rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751'],[],null),'mad4b_elementor_listing_reference_invalid');
    check_policy('Multiple keys rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751','posts_query'=>[]],[],$de),'mad4b_elementor_listing_reference_scope_denied');
    check_policy('Setting and removal rejected',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751'],['lisitng_id'],$de),'mad4b_elementor_listing_reference_scope_denied');
    check_policy('Unreviewed key denied',$policy->invoke($a,'jet-listing-grid',['secret'=>'arbitrary'],[],$de),'mad4b_elementor_setting_policy_denied');
    check_policy('Unlisted widget denied',$policy->invoke($a,'heading',['title'=>'German title'],[],$de),'mad4b_elementor_widget_policy_denied');
    check_policy('Existing post query policy retained',$policy->invoke($a,'jet-listing-grid',['posts_query'=>[]],[],$de),'allowed');
    \Elementor\Plugin::$instance->widgets_manager->widget->control_enabled=false;
    check_policy('Unregistered native control denied',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751'],[],$de),'mad4b_elementor_listing_native_control_missing');
    \Elementor\Plugin::$instance->widgets_manager->widget->control_enabled=true;
    unset($language[33751]);
    check_policy('Unknown WPML language fails closed',$policy->invoke($a,'jet-listing-grid',['lisitng_id'=>'33751'],[],$de),'mad4b_elementor_listing_language_unverified');
    echo "RESULT $passed/$passed PASS; NO WRITE ATTEMPTED\n";
}
