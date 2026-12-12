<?php
declare(strict_types=1);
namespace Elementor {
    class NativeBreakpoint {
        public function __construct(private int $value) {}
        public function get_value(): int { return $this->value; }
        public function get_direction(): string { return "max"; }
    }
    class NativeBreakpoints {
        public function __construct(private int $mobile) {}
        public function get_active_breakpoints(): array {
            return ['mobile'=>new NativeBreakpoint($this->mobile)];
        }
    }
    class Plugin {public static object $instance;}
}
namespace {
    define('ABSPATH','/tmp/');
    define('WP_CONTENT_DIR','/tmp/');
    function add_action(...$args): void {}
    function get_option($key,$default=null) {return $key==='mad4b_css_ai_epoch_v1' ? 129 : ($key==='home'?'https://fixture.invalid':$default);}
    function wp_parse_url($url,$component=null){return parse_url($url,$component);}
    function get_queried_object_id(){return 123;}
    function assertCase(string $label,bool $result): void {
        if (!$result) throw new \RuntimeException('FAIL '.$label);
        echo 'PASS '.$label."\n";
    }
    \Elementor\Plugin::$instance=(object)['breakpoints'=>new \Elementor\NativeBreakpoints(767)];
    function wp_json_encode($value){return json_encode($value);}
    require dirname(__DIR__,3).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-browser-context-coverage.php';
    require dirname(__DIR__,3).'/wp-content/mu-plugins/415-mad4b-critical-css-orchestrator.php';
    $type = new \ReflectionClass('MAD4B_Verified_Critical_CSS_V1');
    $admit = $type->getMethod('adaptive_width_proven');
    $cert599=['adaptive_mobile_breakpoint_px'=>599,
       'native_mobile_breakpoint_px'=>767,
       'decision'=>'passed_evidence',
       'viewports'=>[320,390,414,599,600,767,768]];
    $cert767=['adaptive_mobile_breakpoint_px'=>767,
       'decision'=>'passed_evidence',
       'viewports'=>[320,390,414,767,768]];
    assertCase('legacy Elementor 767px certification unchanged',
       $admit->invoke(null,767,$cert767)===true);
    assertCase('narrower 599px cap requires exact seven-width proof',
       $admit->invoke(null,599,$cert599)===true);
    assertCase('599px submobile cap rejects absent 600px proof',
       $admit->invoke(null,599,[...$cert599,'viewports'=>[320,390,414,599,767,768]])===false);
    assertCase('599px submobile cap rejects missing Elementor 768px edge',
       $admit->invoke(null,599,[...$cert599,'viewports'=>[320,390,414,599,600,767]])===false);
    assertCase('599px cap cannot claim a different native mobile breakpoint',
       $admit->invoke(null,599,[...$cert599,'native_mobile_breakpoint_px'=>759])===false);
    assertCase('unverified width 601 rejected',
       $admit->invoke(null,601,$cert599)===false);
    assertCase('cap wider than Elementor mobile rejected',
       $admit->invoke(null,900,[...$cert599,'adaptive_mobile_breakpoint_px'=>900])===false);
    $buffer='<body><section class="elementor-45927"></section></body>';
    $elementorDoc=hash('sha256','45927');
    $row=['gate_status'=>'pass','route_path'=>'/','language'=>'en','device'=>'mobile',
      'page_id'=>123,'css_epoch'=>129,'elementor_doc_fingerprint'=>$elementorDoc,
      'css_critical_mobile_breakpoint'=>599,
      'evidence'=>['decision'=>'passed_evidence','adaptive_mobile_breakpoint_px'=>599,
       'native_mobile_breakpoint_px'=>767,'viewports'=>[320,390,414,599,600,767,768]]];
    $meta=['bundle_file'=>'0123456789abcdef0123456789abcdef.css',
      'variants'=>['/|en|mobile'=>$row]];
    $m=['version'=>2,'contract'=>'mad4b.mobile-critical-css.v2'];
    $_SERVER['REQUEST_URI']='/';
    $verify=$type->getMethod('verified_variant');
    assertCase('route+locale+template CSS narrow cap accepted with live Elementor',
       $verify->invoke(null,$m,$meta,$meta['bundle_file'],$buffer,'en')===$row);
    assertCase('non-matching Elementor mobile 600 invalidates old 767 certificate',
       (function() use($verify,$m,$meta,$buffer){
          \Elementor\Plugin::$instance=(object)['breakpoints'=>new \Elementor\NativeBreakpoints(600)];
          $result=$verify->invoke(null,$m,$meta,$meta['bundle_file'],$buffer,'en');
          \Elementor\Plugin::$instance=(object)['breakpoints'=>new \Elementor\NativeBreakpoints(767)];
          return $result===null;
       })());
    require dirname(__DIR__,3).'/wp-content/mu-plugins/422-mad4b-public-critical-css-runtime.php';
    class MAD4B_Page_Dependency_Cache {
        public static array $revision=[];
        public static function route_revision($path,$language,$device){return self::$revision;}
    }
    $graph=['contract'=>'mad4b.page-dependency.route-revision.v1','state'=>'observed',
        'site_uuid'=>'12345678-1234-4321-8123-123456789abc','site_host'=>'fixture.invalid',
        'environment'=>'staging','path'=>'/','language'=>'en','device'=>'mobile',
        'graph_epoch'=>'7','edge_digest'=>str_repeat('d',64),'qualification_revision'=>str_repeat('c',64),
        'global_css_epoch'=>129,'requires_global_epoch'=>true,'selective_reuse_authorized'=>false];
    MAD4B_Page_Dependency_Cache::$revision=$graph;
    $bound=$row;$bound['route_graph_revision']=array_intersect_key($graph,array_flip(['contract','site_uuid','site_host','environment','path','language','device','graph_epoch','edge_digest','qualification_revision','global_css_epoch']));
    $boundMeta=$meta;$boundMeta['variants']['/|en|mobile']=$bound;
    assertCase('home graph-bound variant requires matching native observation',
       $verify->invoke(null,$m,$boundMeta,$meta['bundle_file'],$buffer,'en')===$bound);
    MAD4B_Page_Dependency_Cache::$revision['qualification_revision']=str_repeat('e',64);
    assertCase('changed home graph rejects optimized variant',
       $verify->invoke(null,$m,$boundMeta,$meta['bundle_file'],$buffer,'en')===null);
    MAD4B_Page_Dependency_Cache::$revision=[];
    assertCase('missing home graph rejects bound variant',
       $verify->invoke(null,$m,$boundMeta,$meta['bundle_file'],$buffer,'en')===null);
    assertCase('unbound legacy home variant retains original proof gates',
       $verify->invoke(null,$m,$meta,$meta['bundle_file'],$buffer,'en')===$row);
    $style='x'.str_repeat('a',17000);
    $rest='<html><head><style id="mad4b-critical-css-v1" media="(max-width:599px)">'.$style.'</style>'.
      '<link id="mad4b-css-rest-v1" rel="stylesheet" media="not all and (max-width:599px)" href="/wp-content/litespeed/css/0123456789abcdef0123456789abcdef.css">'.
      '<script data-mad4b-css-async-lib="inline-v1"></script></head><body>'.
      str_repeat('<i>static</i>',1000).'</body></html>';
    $complete=$type->getMethod('mobile_home_markup_complete');
    assertCase('old HTML from LiteSpeed never inherits unproven narrow-cap cache readiness',
       $complete->invoke(null,$rest)===false);
    $prop=$type->getProperty('verifiedSubMobileCap');
    $nativeProp=$type->getProperty('verifiedSubMobileNative');
    $prop->setValue(null,599);$nativeProp->setValue(null,767);
    assertCase('only request-local prior verified transform can certify narrow HTML',
       $complete->invoke(null,$rest)===true);
    \Elementor\Plugin::$instance=(object)['breakpoints'=>new \Elementor\NativeBreakpoints(760)];
    assertCase('Elementor breakpoint changed after transform blocks cache readiness',
       $complete->invoke(null,$rest)===false);
    echo "PASS 16/16 safe sub-mobile runtime regression cases\n";
}
