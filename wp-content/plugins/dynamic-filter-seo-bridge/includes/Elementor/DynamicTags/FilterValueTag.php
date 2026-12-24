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

    /**
     * Narrow, read-only total count fallback for unfiltered post-type archives.
     * Never relaxes PresentationResolver::renderable() or exposes SEO/term content.
     */
    private function etgUnfilteredArchiveCount(string $token): string {
        if (!in_array($token, array('result_count', 'result_summary'), true)) {
            return '';
        }
        if ((function_exists('is_admin') && is_admin()) || !function_exists('is_post_type_archive') || !is_post_type_archive()) {
            return '';
        }
        $resolver = DynamicTagRuntime::resolver();
        if ($resolver) {
            $c = $resolver->context();
            if (!empty($c['filters']) || !empty($c['commerce_date_params']) || !empty($c['malformed']) || !empty($c['unknown_filters']) || !empty($c['missing_terms'])) {
                return '';
            }
        }
        return $this->dfsbArchiveTotalCount($token);
    }

    private function dfsbArchiveTotalCount(string $token): string {
        if (!in_array($token, array('result_count', 'result_summary'), true)) {
            return '';
        }
        if ((function_exists('is_admin') && is_admin()) || !function_exists('is_post_type_archive') || !is_post_type_archive()) {
            return '';
        }
        $qo = function_exists('get_queried_object') ? get_queried_object() : null;
        $postType = is_object($qo) && !empty($qo->name) ? (string) $qo->name : '';
        if ('' === $postType) {
            return '';
        }
        $n = null;
        if (defined('ICL_SITEPRESS_VERSION') && function_exists('apply_filters')) {
            $lang = apply_filters('wpml_current_language', null);
            global $wpdb;
            if (is_string($lang) && '' !== $lang && is_object($wpdb) && !empty($wpdb->posts) && !empty($wpdb->prefix)) {
                $elementType = 'post_' . $postType;
                $sql = $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->prefix}icl_translations t ON t.element_id = p.ID AND t.element_type = %s WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s",
                    $elementType,
                    $postType,
                    $lang
                );
                $val = $wpdb->get_var($sql);
                if (is_numeric($val)) {
                    $n = (int) $val;
                }
            }
        }
        if (null === $n && function_exists('wp_count_posts')) {
            $counts = wp_count_posts($postType);
            if (is_object($counts) && isset($counts->publish) && is_numeric($counts->publish)) {
                $n = (int) $counts->publish;
            }
        }
        if (null === $n || $n < 0) {
            return '';
        }
        return 'result_count' === $token
            ? (string) $n
            : sprintf(_n('%d result', '%d results', $n, 'etg-dynamic-filter-seo-bridge'), $n);
    }

    public function render(){
        $d = $this->etgDefinition();
        $value = $this->get_value();
        $token = (string) $d[2];
        $type = (string) $d[3];
        if ('url' === $type) { echo esc_url((string) $value); return; }

        if ('' === trim((string) $value) && in_array($token, array('result_count', 'result_summary'), true)) {
            $archiveCount = $this->etgUnfilteredArchiveCount($token);
            if ('' !== $archiveCount) {
                $value = $archiveCount;
            }
        }

        $display = $this->etgValueOrFallback($value);
        if (!$this->etgLiveEnabled()) {
            if ('intro' === $token) { echo wp_kses_post($display); }
            else { echo esc_html($display); }
            return;
        }

        $fallbackAttr = (string) $this->get_settings('fallback');
        if ('' === trim(wp_strip_all_tags($fallbackAttr)) && in_array($token, array('result_count', 'result_summary'), true)) {
            $fallbackAttr = $this->dfsbArchiveTotalCount($token);
        }
        $attrs = $this->etgBindingAttributes('token', $token, $fallbackAttr);
        if (in_array($token, array('result_count', 'result_summary'), true)) {
            // Semantic marker only: the observer reads the tag's current text so
            // AJAX updates and reset cannot leave a stale count attribute behind.
            $attrs .= ' data-dfsb-result-count="" data-etg-dfsb-result-count=""';
        }
        $tag = 'intro' === $token ? 'div' : 'span';
        $open = '<' . $tag . ' class="etg-dfsb-live-value"' . $attrs . '>';
        if ('intro' === $token) { echo $open . wp_kses_post($display) . '</' . $tag . '>'; }
        else { echo $open . esc_html($display) . '</' . $tag . '>'; }
    }
}
