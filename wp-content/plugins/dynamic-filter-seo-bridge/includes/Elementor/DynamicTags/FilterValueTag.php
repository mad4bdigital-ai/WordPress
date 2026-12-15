<?php
namespace DynamicFilterSEOBridge\Elementor\DynamicTags;

abstract class FilterValueTag extends \Elementor\Core\DynamicTags\Tag {
    use PreviewContextTrait;
    use LiveBindingTrait;

    abstract protected function etgDefinition(): array;

    public function get_name(){ $d=$this->etgDefinition(); return (string) $d[0]; }
    public function get_title(){ $d=$this->etgDefinition(); return (string) $d[1]; }
    public function get_group(){ return 'etg-dfsb'; }
    public function get_categories(){ $d=$this->etgDefinition(); return array((string) $d[3]); }

    protected function register_controls(){
        $this->etgRegisterPreviewControl();
        $d=$this->etgDefinition();
        if('url'!==(string)$d[3]){$this->etgRegisterLiveBindingControls();return;}
        $rawType=defined('\\Elementor\\Controls_Manager::RAW_HTML')?constant('\\Elementor\\Controls_Manager::RAW_HTML'):'raw_html';
        $this->add_control('etg_url_runtime_notice',array(
            'type'=>$rawType,
            'raw'=>'URL Dynamic Tags are resolved at Elementor render time. For live AJAX media use Dynamic Background or media-slot tags.',
            'content_classes'=>'elementor-panel-alert elementor-panel-alert-info etg-dfsb-tag-help',
        ));
    }

    public function get_value(array $options = array()) {
        $resolver = DynamicTagRuntime::resolver();
        if (!$resolver) { return ''; }
        $d = $this->etgDefinition();
        return $resolver->value((string) $d[2], $this->etgPreviewContext());
    }

    public function render(){
        $d = $this->etgDefinition();
        $value = $this->get_value();
        $token = (string) $d[2];
        $type = (string) $d[3];
        if ('url' === $type) { echo esc_url((string) $value); return; }

        $display = $this->etgValueOrFallback($value);
        if (!$this->etgLiveEnabled()) {
            if ('intro' === $token) { echo wp_kses_post($display); }
            else { echo esc_html($display); }
            return;
        }

        $attrs = $this->etgBindingAttributes('token', $token, (string) $this->get_settings('fallback'));
        if (in_array($token, array('result_count', 'result_summary'), true)) {
            // Semantic marker only: the observer reads the tag's current text so
            // AJAX updates and reset cannot leave a stale count attribute behind.
            $attrs .= ' data-etg-dfsb-result-count=""';
        }
        $tag = 'intro' === $token ? 'div' : 'span';
        $open = '<' . $tag . ' class="etg-dfsb-live-value"' . $attrs . '>';
        if ('intro' === $token) { echo $open . wp_kses_post($display) . '</' . $tag . '>'; }
        else { echo $open . esc_html($display) . '</' . $tag . '>'; }
    }
}
