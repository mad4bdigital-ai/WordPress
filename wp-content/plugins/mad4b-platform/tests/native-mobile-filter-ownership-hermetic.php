<?php
// Exercise the actual enqueue callback and the native document selection.
namespace ElementorPro\Modules\ThemeBuilder {
    class Module {
        public static function instance() { return new self(); }
        public function get_conditions_manager() { return $this; }
        public function get_documents_for_location( $location ) {
            if ( $location !== 'archive' ) { throw new \RuntimeException('wrong location'); }
            return $GLOBALS['docs'];
        }
    }
}
namespace {
    define('ABSPATH', '/');
    $tmp = sys_get_temp_dir() . '/mad4b-feature009-' . bin2hex(random_bytes(8));
    define('WP_CONTENT_DIR', $tmp);
    $assets = $tmp . '/mu-plugins/assets/feature009-mobile-filters';
    mkdir($assets, 0700, true);
    $css = $assets . '/mad4b-feature009-mobile-filters.css';
    $js = $assets . '/mad4b-feature009-mobile-filters.js';
    touch($css); touch($js);
    register_shutdown_function(static function () use ($css, $js, $assets, $tmp) {
        unlink($css); unlink($js); rmdir($assets); rmdir(dirname($assets));
        rmdir(dirname(dirname($assets))); rmdir($tmp);
    });
    function add_action($hook, $callback, $priority) { $GLOBALS['callback'] = $callback; }
    function is_post_type_archive($type) { return $type === 'tours-and-activities' && $GLOBALS['is_archive']; }
    function get_post_status($id) { return $id === 12345 ? 'draft' : 'publish'; }
    function get_post_type($id) { return $id === 12346 ? 'post' : 'elementor_library'; }
    function get_post_meta($id, $key, $single) { return $id === 12347 ? 'section' : 'popup'; }
    function content_url($path) { return 'https://example.invalid' . $path; }
    function wp_enqueue_style($handle, ...$args) { $GLOBALS['enqueued'][] = 'css:' . $handle; }
    function wp_enqueue_script($handle, ...$args) { $GLOBALS['enqueued'][] = 'js:' . $handle; }
    require dirname(__DIR__) . '/modules/presentation/mu-batch/mad4b-feature009-mobile-filters.php';
    function trigger($id, $settings) {
        return ['id'=>$id, 'widgetType'=>'button', 'settings'=>['__dynamic__'=>['link'=>
            '[elementor-tag id="0d0dc91" name="popup" settings="' . rawurlencode(json_encode($settings)) . '"]']]];
    }
    function doc($elements) {
        return new class($elements) {
            private $elements;
            public function __construct($elements) { $this->elements = $elements; }
            public function get_elements_data() { return $this->elements; }
        };
    }
    function check($label, $documents, $archive, $expected) {
        $GLOBALS['docs'] = $documents;
        $GLOBALS['is_archive'] = $archive;
        $GLOBALS['enqueued'] = [];
        ($GLOBALS['callback'])();
        if ($GLOBALS['enqueued'] !== $expected) {
            fwrite(STDERR, "FAIL $label\n"); exit(1);
        }
        echo "PASS $label\n";
    }
    $fallback = ['css:mad4b-feature009-mobile-archive-filters','js:mad4b-feature009-mobile-archive-filters'];
    $native = trigger('697ba59f', ['popup'=>'15234']);
    check('native nested published popup owns both assets', [doc([['elements'=>[$native]]])], true, []);
    check('legacy-only archive retains both assets', [doc([])], true, $fallback);
    check('draft popup remains fallback', [doc([trigger('697ba59f',['popup'=>12345])])], true, $fallback);
    check('non-library post remains fallback', [doc([trigger('697ba59f',['popup'=>12346])])], true, $fallback);
    check('non-popup template remains fallback', [doc([trigger('697ba59f',['popup'=>12347])])], true, $fallback);
    check('close action remains fallback', [doc([trigger('697ba59f',['popup'=>15234,'action'=>'close'])])], true, $fallback);
    check('unrelated button remains fallback', [doc([trigger('other',['popup'=>15234])])], true, $fallback);
    check('unknown selection remains fallback', [], true, $fallback);
    check('ambiguous document selection remains fallback', [doc([$native]),doc([])], true, $fallback);
    check('invalid document remains fallback', [new \stdClass()], true, $fallback);
    check('unrelated page enqueues nothing', [doc([])], false, []);
}
