<?php
namespace ElementorPro\Modules\ThemeBuilder {
    class Module {
        public static function instance(){return new self;}
        public function get_locations_manager(){return new Manager;}
        public function get_conditions_manager(){return new Conditions;}
    }
    class Manager {
        public function get_locations(){return ['header'=>[],'footer'=>[],'empty'=>[]];}
        public function get_documents_for_location($location){return $location==='header'?[10=>10,12=>12]:($location==='footer'?[20=>20]:[]);}
        public function is_printed($location,$id){return $id!==20;}
    }
    class Conditions {
        public function get_documents_for_location($location){return $location==='header'?[10=>new \stdClass]:($location==='footer'?[20=>new \stdClass]:[]);}
    }
}
namespace {
    define('ABSPATH',__DIR__);
    function is_admin(){return false;}
    function is_preview(){return false;}
    function is_feed(){return false;}
    function is_404(){return false;}
    function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$hook][]=$callback;}
    function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
    require __DIR__.'/../includes/class-mad4b-scp-content-readiness-alerts.php';
    $class='MAD4B_SCP_Content_Readiness_Alerts';
    $class::browser_register_frontend_locations();
    $manager=new \ElementorPro\Modules\ThemeBuilder\Manager;
    foreach(['header','footer'] as $location){
        foreach(['before','after'] as $phase){
            foreach($GLOBALS['hooks']['elementor/theme/'.$phase.'_do_'.$location] as $cb)$cb($manager);
        }
    }
    ob_start();$class::browser_emit_frontend_locations();$html=ob_get_clean();
    if(!preg_match('~<script[^>]+>(.*)</script>~s',$html,$m))throw new \RuntimeException('missing marker');
    $e=json_decode($m[1],true,512,JSON_THROW_ON_ERROR);
    if($e['locations']['header']!==['expected'=>[10,12],'complete'=>true,'printed'=>[10,12],'selection_complete'=>true])throw new \RuntimeException('manual queue parity');
    if($e['locations']['footer']!==['expected'=>[20],'complete'=>true,'printed'=>[],'selection_complete'=>true])throw new \RuntimeException('missing printed document');
    if($e['locations']['empty']!==['expected'=>[],'printed'=>[],'complete'=>true,'selection_complete'=>true,'invocation'=>'not_required_empty_selection'])throw new \RuntimeException('native empty location receipt');
    echo "browser-elementor-frontend-runtime: PASS\n";
}
