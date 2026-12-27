<?php
/**
 * Company-scoped, read-only runtime capability inventory.
 *
 * Execution authority belongs to the installed Booking Fulfillment, WooCommerce,
 * Master Admin and signed Host policies. This contract never grants any of it.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)) {
final class MAD4B_Company_Runtime_Capability_Contract_V1 {
    public const BOOKING_OPTION = 'etg-dynamic-pricing-controls_booking_fulfillment_mode';

    public static function runtime_mode(): string {
        $commerce = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
        $presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
        return $commerce && $presentation ? 'conflict_hold' : ($commerce ? 'commerce' : ($presentation ? 'presentation' : 'disabled'));
    }

    /** Resolve local Tour presentation roles from explicit settings or an exact
     * Theme Builder Tour root and its literal native Template references.
     * This is discovery only, never a template publication or quote grant. */
    public static function tour_template_role(string $role): int {
        $options=[
            'content'=>'mad4b_tour_content_master_template',
            'hero'=>'mad4b_tour_hero_master_template',
            'rates'=>'mad4b_tour_rate_archive_template',
            'extras'=>'mad4b_tour_extra_presentation_template',
        ];
        if(!isset($options[$role]))return 0;
        $valid=static function(int $id):bool{
            $post=get_post($id);
            return $post && $post->post_type==='elementor_library' && $post->post_status==='publish'
                && $post->post_password==='' && in_array(get_post_meta($id,'_elementor_template_type',true),
                    ['section','container','single','single-page','single-post','page','archive'],true);
        };
        $configured=get_option($options[$role],null);
        if($configured!==null && $configured!==false && $configured!==''){
            if(!is_scalar($configured)||is_bool($configured)||!ctype_digit((string)$configured))return 0;
            $id=(int)$configured;
            if($id>0)return $valid($id)?$id:0;
        }
        if(!function_exists('get_posts'))return 0;
        return self::tour_template_role_graph($valid)[$role]??0;
    }

    /** One discovery pass for all roles; request-local read-only memoization.
     * Admin and mutation requests deliberately resolve fresh source data. */
    private static function tour_template_role_graph(callable $valid):array {
        static $memo=[];
        $default=apply_filters('wpml_default_language',null);
        $current=apply_filters('wpml_current_language',null);
        $tourContext=function_exists('did_action')&&did_action('wp')>0
            && function_exists('is_singular')&&is_singular('tours-and-activities')
            && function_exists('get_queried_object_id')?(int)get_queried_object_id():0;
        $cacheable=function_exists('is_admin')&&!is_admin()
            && in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)
            && !(defined('REST_REQUEST')&&REST_REQUEST)
            && !(defined('DOING_AJAX')&&DOING_AJAX)
            && function_exists('get_current_blog_id')&&function_exists('wp_cache_get_last_changed');
        $key=$cacheable?serialize([get_current_blog_id(),$default,$current,$tourContext,wp_cache_get_last_changed('posts')]):null;
        if($key!==null&&array_key_exists($key,$memo))return $memo[$key];
        // Reuse only generic, visitor-independent discovery across requests.
        // Native per-tour conditions and editorial/mutation requests remain fresh.
        $group='mad4b_tour_role_graph_v1';
        $persistent=self::$tour_graph_observers_registered && $key!==null && $tourContext===0
            && function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()
            && function_exists('is_user_logged_in') && !is_user_logged_in()
            && !isset($_GET['elementor-preview']) && !isset($_GET['preview_id']) && !isset($_GET['preview'])
            && !isset($_GET['rest_route'])
            && strpos((string)($_SERVER['REQUEST_URI']??''),'/wp-json/')===false;
        $persistentKey=$persistent?hash('sha256',serialize([$key,wp_cache_get_last_changed($group)])):null;
        if($persistentKey!==null){
            $cached=wp_cache_get($persistentKey,$group);
            if(is_array($cached)&&$cached&&!array_diff(array_keys($cached),['content','hero','rates','extras'])){
                $usable=true;
                foreach($cached as $id)if(!is_int($id)||$id<1||!$valid($id)){$usable=false;break;}
                if($usable)return $memo[$key]=$cached;
            }
        }
        $finish=static function(array $result)use(&$memo,$key,$persistentKey,$group):array{
            if($key!==null)$memo[$key]=$result;
            // Failed/ambiguous discovery is never persisted.
            if($persistentKey!==null&&$result)wp_cache_set($persistentKey,$result,$group,120);
            return $result;
        };
        $qualified=[];
        // On a resolved Tour request the native Theme Builder is the
        // authority for Include/Exclude, taxonomy and document priority.
        // An empty, ambiguous or failed native selection is not a reason
        // to substitute another template.
        if($tourContext>0 && class_exists(\ElementorPro\Modules\ThemeBuilder\Module::class)){
            try{
                $manager=\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
                $selected=$manager->get_documents_for_location('single');
                if(!is_array($selected)||count($selected)!==1)return $finish([]);
                foreach($selected as $id=>$doc){
                    if(!is_object($doc)||!is_callable([$doc,'get_main_id'])||
                       (int)$id!==(int)$doc->get_main_id())return $finish([]);
                    $id=(int)$id;
                    if(!$valid($id)||!in_array(get_post_meta($id,'_elementor_template_type',true),
                       ['single','single-page','single-post'],true))return $finish([]);
                    $qualified[$id]=$id;
                }
            }catch(\Throwable $e){return $finish([]);}
        }else{
            // Without a resolved native selection, only the existing exact
            // unambiguous generic Tour rule is accepted for discovery.
            $roots=get_posts(['post_type'=>'elementor_library','post_status'=>'publish','fields'=>'ids',
                'posts_per_page'=>201,'suppress_filters'=>true,'no_found_rows'=>true,
                'meta_query'=>[['key'=>'_elementor_conditions','value'=>'include/singular/tours-and-activities','compare'=>'LIKE']]]);
            if(!is_array($roots)||count($roots)>200)return $finish([]);
            foreach($roots as $raw){
                $id=absint($raw);
                if(!$valid($id))continue;
                if(is_string($default)&&$default!==''){
                    $id=absint(apply_filters('wpml_object_id',$id,'elementor_library',false,$default));
                    if(!$id||!$valid($id))continue;
                }
                $type=get_post_meta($id,'_elementor_template_type',true);
                $conditions=get_post_meta($id,'_elementor_conditions',true);
                if(in_array($type,['single','single-page','single-post'],true)
                   && $conditions===['include/singular/tours-and-activities'])$qualified[$id]=$id;
            }
        }
        if(count($qualified)!==1)return $finish([]);
        $seen=[];$visiting=[];$matches=['content'=>[],'hero'=>[],'rates'=>[],'extras'=>[]];$budget=12000;$invalid=false;
        $visit=function(int $id,int $depth=0)use(&$visit,&$seen,&$visiting,&$matches,&$budget,&$invalid,$valid):void{
            if(isset($visiting[$id])||$depth>20||count($seen)>=80){$invalid=true;return;}
            if(isset($seen[$id]))return;
            if(!$valid($id)){$invalid=true;return;}
            $raw=get_post_meta($id,'_elementor_data',true);
            if(!is_string($raw)||strlen($raw)>4000000){$invalid=true;return;}
            $tree=json_decode($raw,true,64);
            if(!is_array($tree)){$invalid=true;return;}
            $seen[$id]=true;$visiting[$id]=true;
            $found=[];$children=[];
            $walk=static function(array $nodes,int $level=0)use(&$walk,&$budget,&$invalid,&$found,&$children):void{
                if($level>40){$invalid=true;return;}
                foreach($nodes as $node){
                    if(--$budget<0){$invalid=true;return;}
                    if(!is_array($node)){$invalid=true;return;}
                    $s=$node['settings']??[];
                    if(!is_array($s))$s=[];
                    $kind=$node['widgetType']??'';
                    $short=$kind==='shortcode' && is_string($s['shortcode']??null) && empty($s['__dynamic__']['shortcode'])?$s['shortcode']:'';
                    if((($kind==='fluent-form-widget' && in_array($s['form_list']??null,[6,'6'],true)
                       && empty($s['__dynamic__']['form_list']))||preg_match('/^\s*\[fluentform\s+id\s*=\s*(?:"6"|\'6\'|6)\s*\]\s*$/D',$short)))$found['content']=true;
                    {
                        $tag=$s['__dynamic__']['background_image']??'';
                        if(is_string($tag)&&preg_match('/"img_field"\s*:\s*"(?:image_vertical|grid_image_[a-zA-Z0-9_]{1,80})"/',rawurldecode($tag)))$found['hero']=true;
                    }
                    if($kind==='jet-listing-grid'&&!empty($s['custom_query_id'])){
                        foreach((array)($s['jedv_conditions']??[]) as $c)
                            if(is_array($c)&&in_array($c['jedv_value']??null,['Accordion','Grid Listing'],true))$found['rates']=true;
                    }
                    if(is_string($s['css_classes']??null)){
                        $classes=preg_split('/\s+/',$s['css_classes'],-1,PREG_SPLIT_NO_EMPTY);
                        if(array_intersect($classes,['shared-extra-standard-listing','shared-extra-feature-carousel']))$found['extras']=true;
                    }
                    if($kind==='template'){
                        $ref=$s['template_id']??null;
                        if(!empty($s['__dynamic__']['template_id'])||!is_scalar($ref)||is_bool($ref)||!ctype_digit((string)$ref)||(int)$ref<1){$invalid=true;return;}
                        $children[]=(int)$ref;
                    }elseif(preg_match('/^\s*\[elementor-template\s+id\s*=\s*(?:"([1-9][0-9]*)"|\'([1-9][0-9]*)\'|([1-9][0-9]*))\s*\]\s*$/D',$short,$m)){
                        $children[]=(int)($m[1]?:($m[2]?:$m[3]));
                    }
                    if(is_array($node['elements']??null))$walk($node['elements'],$level+1);
                }
            };
            $walk($tree);
            foreach(array_keys($found) as $kind)$matches[$kind][$id]=$id;
            foreach(array_unique($children) as $child){if($invalid)break;$visit($child,$depth+1);}
            unset($visiting[$id]);
        };
        $visit((int)reset($qualified));
        if($invalid)return $finish([]);
        $result=[];
        foreach($matches as $kind=>$ids)
            if(count($ids)===1)$result[$kind]=(int)reset($ids);
        return $finish($result);
    }

    private static $tour_graph_observers_registered=false;

    /** The Tour Layout owner explicitly admits persistent discovery invalidation. */
    public static function register_tour_template_graph_invalidation():void {
        if(self::$tour_graph_observers_registered||!function_exists('add_action'))return;
        self::$tour_graph_observers_registered=true;
        foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook){
            add_action($hook,static function($metaId,$postId,$name){
                if(in_array($name,['_elementor_data','_elementor_conditions','_elementor_template_type'],true))
                    self::invalidate_tour_template_graph();
            },100,3);
        }
        add_action('wpml_after_save_post',static function($postId){
            if(get_post_type($postId)==='elementor_library')self::invalidate_tour_template_graph();
        },100,1);
    }

    public static function invalidate_tour_template_graph():void {
        if(function_exists('wp_cache_set_last_changed'))wp_cache_set_last_changed('mad4b_tour_role_graph_v1');
    }

    /** Fixed read-only provider set. No arbitrary include or operation authority. */
    public static function shared_preview_load_plan(): array {
        if (!in_array(self::runtime_mode(), ['commerce', 'presentation'], true)) return [];
        return [
            ['file' => 'unit-resolver.php', 'symbol' => 'shared_product_resolve_price_unit', 'kind' => 'function'],
            ['file' => 'shared-extra-unit-v1.php', 'symbol' => 'Shared_Extra_Unit_V1', 'kind' => 'class'],
        ];
    }

    /**
     * Resolve the existing selected pricing group without mixing legacy and
     * relocated trees. Path resolution never selects a runtime mode.
     */
    public static function shared_pricing_root(array $files): ?string {
        if (!$files) return null;
        foreach ($files as $file) {
            if (!is_string($file) || !preg_match('/^[a-zA-Z0-9._-]+\.php$/D', $file)) return null;
        }
        $root = self::shared_provider_root(array_map(static fn($file) => 'pricing/' . $file, $files));
        return $root === null ? null : $root . 'pricing/';
    }

    /**
     * Locate a complete, explicitly selected provider group. The caller owns
     * the file plan and admission; this method neither includes files nor
     * selects a runtime mode. An incomplete native group is not mixed with
     * the legacy tree.
     */
    public static function shared_provider_root(array $files): ?string {
        if (!$files || !defined('WPMU_PLUGIN_DIR')) return null;
        foreach ($files as $file) {
            if (!is_string($file) || !preg_match('~^[a-zA-Z0-9._-]+(?:/[a-zA-Z0-9._-]+)*\.php$~D', $file)) return null;
            foreach (explode('/', $file) as $part) {
                if ($part === '.' || $part === '..') return null;
            }
        }
        return self::selected_shared_root($files);
    }

    /**
     * Reuse the original Form 6 stay and occupancy providers. No quote or
     * booking authority is granted. Keep stay endpoint registration on the
     * original Commerce boot lane; occupancy is requested lazily by consumers.
     */
    public static function load_form6_stay_provider(bool $withStay = false): bool {
        $mode = self::runtime_mode();
        if ($withStay ? $mode !== 'commerce' : !in_array($mode, ['commerce','presentation'], true)) return false;
        $plan = [
            'adapters/presentation-form6-occupancy-policy-v1.php' => [
                'shared_form6_verified_rate_parent_v1','shared_form6_stay_ui_contract_v1',
                'shared_form6_accommodation_policy_v1',
            ],
            'adapters/presentation-form6-stay-options-v1.php' => [
                'shared_form6_stay_stage','shared_form6_stay_catalog','shared_form6_review_stays',
            ],
        ];
        $wanted = [$withStay ? array_key_last($plan) : array_key_first($plan)];
        $stayLoaded = count(array_filter($plan[array_key_last($plan)], 'function_exists')) > 0;
        // A presentation-only occupancy consumer does not require the optional
        // stay endpoint file unless that endpoint is already loaded.
        $root = self::shared_provider_root($withStay || $stayLoaded ? array_keys($plan) : $wanted);
        if ($root === null) return false;
        foreach ($plan as $file => $symbols) {
            $count = count(array_filter($symbols, 'function_exists'));
            if ($count !== 0 && $count !== count($symbols)) return false;
            if ($count) {
                $expected = realpath($root . $file);
                foreach ($symbols as $symbol) {
                    $actual = (new ReflectionFunction($symbol))->getFileName();
                    if (!$actual || realpath($actual) !== $expected) return false;
                }
            }
        }
        foreach ($wanted as $file) {
            if (function_exists($plan[$file][0])) continue;
            require_once $root . $file;
            foreach ($plan[$file] as $symbol) if (!function_exists($symbol)) return false;
        }
        return true;
    }

    /** The original read-only context and optional-tour provider cohort. */
    private static function optional_tour_relations_group(): array {
        return [
            'pricing/tour-context-readonly.php'=>['shared_product_tour_context'],
            'pricing/optional-tour-relations-readonly.php'=>['shared_product_allowed_optional_tour_ids','shared_product_optional_tour_ids_for_tour'],
        ];
    }

    /** Reuse the original read-only optional-tour providers for direct previews.
     * No mode, schema, booking or pricing authority is selected here. */
    public static function load_optional_tour_relations_readonly(): string {
        return self::load_readonly_provider_group(self::optional_tour_relations_group());
    }

    /** Load only canonical data readers on demand. This is not a Commerce
     * mode selection and never installs search, quote or checkout hooks. */
    public static function load_rate_related_options_readonly(): string {
        $group=self::optional_tour_relations_group()+[
            'adapters/tour-rate-related-options-readonly.php'=>['shared_product_related_post_ids','shared_product_related_option_details','shared_product_rate_related_options'],
        ];
        $symbols=array_merge(...array_values($group));
        if(count(array_filter($symbols,'function_exists'))===count($symbols))return 'existing_owner';
        if(!function_exists('post_type_exists')||!post_type_exists('tour-rates')||
            !post_type_exists('tours-and-activities')||!post_type_exists('properties'))return 'native_schema_unavailable';
        // A partially loaded legacy adapter is not a reason to mix two owners.
        $related=$group['adapters/tour-rate-related-options-readonly.php'];
        if(count(array_filter($related,'function_exists'))!==0)return 'partial_provider_conflict';
        return self::load_readonly_provider_group($group);
    }

    private static function load_readonly_provider_group(array $group): string {
        $symbols=array_merge(...array_values($group));
        if(count(array_filter($symbols,'function_exists'))===count($symbols))return 'existing_owner';
        $root=self::shared_provider_root(array_keys($group));
        if($root===null)return 'provider_missing';
        foreach($group as $file=>$owned){
            $expected=realpath($root.$file);
            foreach($owned as $symbol)if(function_exists($symbol)){
                $actual=(new ReflectionFunction($symbol))->getFileName();
                if(!$actual||realpath($actual)!==$expected)return 'provider_owner_conflict';
            }
        }
        foreach($group as $file=>$owned){
            require_once $root.$file;
            foreach($owned as $symbol)if(!function_exists($symbol))return 'provider_unavailable';
        }
        return 'symbols_available';
    }

    /** File and URL are resolved from one source; existence is not runtime readiness. */
    public static function shared_asset(string $file): ?array {
        if (!preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*\.(?:js|css)$/D', $file)) return null;
        if (!defined('WPMU_PLUGIN_DIR')) return null;
        $relative = 'assets/' . $file;
        // Commerce owns its shipped presentation assets. A stale MU copy
        // must not shadow a packaged asset. Keep legacy-only compatibility
        // separate from PHP provider ownership and never follow a symlink.
        $portable = dirname(__DIR__, 2) . '/legacy-mu-tree/shared-product-core/';
        $legacy = WPMU_PLUGIN_DIR . '/shared-product-core/';
        $nativePath = $portable . $relative;
        $root = (file_exists($nativePath) || is_link($nativePath)) ? $portable : $legacy;
        $path = $root . $relative;
        if (!is_file($path) || !is_readable($path) || is_link($path)) return null;
        // Form6 immutable assets are derived from the selected source only.
        // Never resolve an obsolete MU artifact when Commerce owns the source.
        $contentVersion = null;
        if ($file === 'presentation-fluent-quote-v1.js') {
            $contentVersion = hash_file('sha256', $path);
            if ($contentVersion === false) return null;
            $immutable = 'assets/presentation-fluent-quote-v1-' . substr($contentVersion, 0, 16) . '.js';
            $candidate = $root . $immutable;
            if (file_exists($candidate) || is_link($candidate)) {
                if (!is_file($candidate) || !is_readable($candidate) || is_link($candidate)
                    || !hash_equals($contentVersion, (string)hash_file('sha256', $candidate))) return null;
                $relative = $immutable;
                $path = $candidate;
            }
        }
        if ($root === WPMU_PLUGIN_DIR . '/shared-product-core/') {
            $url = defined('WPMU_PLUGIN_URL')
                ? rtrim(WPMU_PLUGIN_URL, '/') . '/shared-product-core/' . $relative
                : content_url('mu-plugins/shared-product-core/' . $relative);
            $source = 'legacy_mu';
        } else {
            $url = plugins_url('legacy-mu-tree/shared-product-core/' . $relative,
                dirname(__DIR__, 2) . '/mad4b-commerce.php');
            $source = 'packaged_commerce';
        }
        $version = $contentVersion ?? filemtime($path);
        if ($version === false) return null;
        return ['path'=>$path,'url'=>$url,'version'=>(string)$version,'source'=>$source];
    }

    /** Resolve Platform-owned public assets from one canonical file and URL. */
    public static function platform_asset(string $file): ?array {
        if (!preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*\.(?:js|css)$/D', $file)) return null;
        if (!defined('WP_PLUGIN_DIR') || !defined('WPMU_PLUGIN_DIR')) return null;
        $relative = 'assets/' . $file;
        $plugin = WP_PLUGIN_DIR . '/mad4b-platform/';
        $native = $plugin . 'legacy-mu-tree/' . $relative;
        $legacy = WPMU_PLUGIN_DIR . '/' . $relative;
        $packaged = file_exists($native) || is_link($native);
        $path = $packaged ? $native : $legacy;
        if (!is_file($path) || !is_readable($path) || is_link($path)) return null;
        $version = filemtime($path);
        if ($version === false) return null;
        $url = $packaged
            ? plugins_url('legacy-mu-tree/' . $relative, $plugin . 'mad4b-platform.php')
            : (defined('WPMU_PLUGIN_URL') ? rtrim(WPMU_PLUGIN_URL, '/') . '/' . $relative
                : content_url('mu-plugins/' . $relative));
        return ['path'=>$path,'url'=>$url,'version'=>(string)$version,
            'source'=>$packaged ? 'packaged_platform' : 'legacy_mu'];
    }

    /** Distinguish disk presence from request-local registration and enqueue. */
    public static function shared_asset_observation(string $file, string $handle = ''): array {
        $asset = self::shared_asset($file);
        $isStyle = str_ends_with($file, '.css');
        $status = $isStyle ? 'wp_style_is' : 'wp_script_is';
        $observable = $handle !== '' && function_exists($status);
        return [
            'present' => $asset !== null,
            'source' => $asset['source'] ?? null,
            'registered' => $observable ? $status($handle, 'registered') : null,
            'enqueued' => $observable ? $status($handle, 'enqueued') : null,
            'browser_verified' => false,
        ];
    }

    /** Shared physical resolution only; callers retain their own eligibility. */
    private static function selected_shared_root(array $files): ?string {
        $legacy = WPMU_PLUGIN_DIR . '/shared-product-core/';
        $portable = dirname(__DIR__, 2) . '/legacy-mu-tree/shared-product-core/';
        // A complete packaged group is the native owner. Partial native
        // installation is an error, not permission to downgrade to MU.
        // Legacy-only groups remain available during explicit source migration.
        $portablePresent = false;
        foreach ($files as $file) {
            if (file_exists($portable . $file) || is_link($portable . $file)) $portablePresent = true;
        }
        $root = $portablePresent ? $portable : $legacy;
        foreach ($files as $file) {
            if (!is_file($root . $file) || !is_readable($root . $file) || is_link($root . $file)) return null;
        }
        return $root;
    }

    /** Original read-only price projection providers, owned by Commerce. */
    public static function presentation_projection_load_plan(): array {
        if (self::runtime_mode() !== 'presentation') return [];
        return [
            ['file'=>'currency-provider.php','symbols'=>['pricing_public_fx_snapshot','pricing_public_fx_rate']],
            ['file'=>'rate-locale-policy.php','symbols'=>['shared_product_rate_locale_decision']],
            ['file'=>'financial-field-choices-readonly.php','symbols'=>['shared_product_financial_field_choices']],
            ['file'=>'jetengine-policy-provider.php','symbols'=>['shared_product_jet_policy_raw','shared_product_jet_policy_raw_uncached','shared_product_jet_policy_json','shared_product_financial_policies','shared_product_mode_policy_defaults_v1','shared_product_apply_mode_defaults_v1','shared_product_mode_policies','shared_product_mode_policies_uncached','shared_product_structured_policy_rows','shared_product_structured_mode_policies','shared_product_structured_financial_policies','shared_product_validate_policy_contract']],
            ['file'=>'source-resolution-policy.php','symbols'=>['shared_product_price_source_policy','shared_product_price_source_policy_uncached','shared_product_resolve_price_sources']],
            ['file'=>'group-tier-policy.php','symbols'=>['shared_product_group_tier_preview','shared_product_group_tier_from_taxonomy']],
            ['file'=>'price-presenter.php','symbols'=>['pricing_display_currency','pricing_currency_convert','pricing_currency_markup','pricing_post_currency_display']],
            ['file'=>'rate-date-eligibility-readonly-v1.php','symbols'=>['shared_product_booking_v2_rate_iso','shared_product_booking_v2_rate_effective_window','shared_product_booking_v2_rate_covers_date','shared_product_booking_v2_rate_covers_window']],
            ['file'=>'price-resolver.php','symbols'=>['pricing_price_amount','shared_product_card_date_policy','pricing_rate_presentation','pricing_price_html','pricing_tour_price_projection']],
        ];
    }

    public static function load_presentation_projection_group(): string {
        return self::load_function_group(self::presentation_projection_load_plan());
    }

    /** Existing presentation-only preview group. Preserve original include order. */
    public static function presentation_preview_load_plan(): array {
        if (self::runtime_mode() !== 'presentation') return [];
        return [
            ['file' => 'audience-resolver.php', 'symbols' => ['pricing_audience_quote', 'pricing_audience_display']],
            ['file' => 'strategy-registry.php', 'symbols' => ['shared_product_tour_context', 'shared_product_strategy_types', 'shared_product_strategy_policy', 'shared_product_resolve_strategy', 'shared_product_strategy_quote']],
            ['file' => 'quote-snapshot-readonly-v1.php', 'symbols' => ['shared_product_quote_snapshot']],
            ['file' => 'rate-date-eligibility-readonly-v1.php', 'symbols' => ['shared_product_booking_v2_rate_iso', 'shared_product_booking_v2_rate_effective_window', 'shared_product_booking_v2_rate_covers_date', 'shared_product_booking_v2_rate_covers_window']],
            ['file' => 'extra-source-quote.php', 'symbols' => ['shared_product_extra_source_visible', 'shared_product_extra_source_quote']],
        ];
    }

    /** Preflight the whole existing group before including any absent provider. */
    public static function load_presentation_preview_group(): string {
        return self::load_function_group(self::presentation_preview_load_plan());
    }

    private static function load_function_group(array $plan): string {
        if (!$plan) return 'not_applicable';
        $pending = [];
        foreach ($plan as $provider) {
            $count = count(array_filter($provider['symbols'], 'function_exists'));
            if ($count === count($provider['symbols'])) continue;
            if ($count !== 0) return 'partial_provider_conflict';
            $pending[] = $provider;
        }
        if (!$pending) return 'symbols_available';
        $root = self::shared_pricing_root(array_column($pending, 'file'));
        if ($root === null) return 'provider_missing';
        foreach ($pending as $provider) {
            require_once $root . $provider['file'];
            foreach ($provider['symbols'] as $symbol) {
                if (!function_exists($symbol)) return 'provider_unavailable';
            }
        }
        return 'symbols_available';
    }

    /** Register only the original request-local CSS presentation owner. */
    public static function load_tour_css_stability(): string {
        if (!in_array(self::runtime_mode(), ['presentation', 'commerce'], true)) return 'not_applicable';
        if (class_exists('MAD4B_Tour_Single_CSS_Stability_V1', false)) return 'existing_owner';
        if (did_action('wp')) return 'registration_already_completed';
        $file = dirname(__DIR__) . '/commerce/378-mad4b-tour-single-css-stability.php';
        if (!is_file($file) || !is_readable($file)) return 'provider_missing';
        require_once $file;
        return class_exists('MAD4B_Tour_Single_CSS_Stability_V1', false) ? 'loaded' : 'provider_unavailable';
    }

    /** Existing UI-only adapters, fixed paths and original priorities. */
    public static function presentation_ui_load_plan(): array {
        $mode = self::runtime_mode();
        if (!in_array($mode, ['presentation', 'commerce'], true)) return [];
        $plan = [
            ['file' => 'pricing-header-switcher.php', 'priority' => 15, 'symbols' => ['pricing_render_currency_header'], 'shortcode' => 'pricing_header_switcher'],
        ];
        // Resolver symbols and shortcode renderers can have separate owners.
        $plan[] = ['file' => 'local-tour-public-price-v1.php', 'priority' => 25, 'symbols' => ['shared_lab_tour_price_resolve', 'shared_lab_tour_price_resolve_uncached'], 'shortcode' => 'etg_dynamic_tour_price', 'symbols_independent_of_shortcode' => true];
        return $plan;
    }

    public static function load_presentation_ui(int $priority): string {
        foreach (self::presentation_ui_load_plan() as $provider) {
            if ($provider['priority'] !== $priority) continue;
            if (empty($provider['symbols_independent_of_shortcode']) && shortcode_exists($provider['shortcode'])) return 'existing_shortcode_owner';
            $count = count(array_filter($provider['symbols'], 'function_exists'));
            if ($count === count($provider['symbols'])) return 'existing_symbol_owner';
            if ($count !== 0) return 'partial_provider_conflict';
            $file = dirname(__DIR__) . '/commerce/' . $provider['file'];
            if (!is_file($file) || !is_readable($file)) return 'provider_missing';
            require_once $file;
            foreach ($provider['symbols'] as $symbol) {
                if (!function_exists($symbol)) return 'provider_unavailable';
            }
            return 'symbols_available';
        }
        return 'not_applicable';
    }

    /** Same policy owner in Commerce and Presentation; no new mutation authority. */
    public static function load_adaptive_policy_projection(): string {
        if(!in_array(self::runtime_mode(),['commerce','presentation'],true))return 'not_applicable';
        if(!defined('MAD4B_Company_Adaptive_Controls::OWNER'))return 'legacy_or_missing_owner';
        foreach(['company-adaptive-pricing-bridge-v1.php','company-adaptive-listing-policy-v1.php'] as $file){
            if(!is_readable(__DIR__.'/'.$file))return 'provider_missing';
        }
        require_once __DIR__.'/company-adaptive-pricing-bridge-v1.php';
        require_once __DIR__.'/company-adaptive-listing-policy-v1.php';
        MAD4B_Company_Adaptive_Listing_Policy_V1::boot();
        return function_exists('mad4b_company_adaptive_pricing_resolve')?'symbols_available':'provider_unavailable';
    }

    /** Existing operational fallback eligibility only; not write authorization.
     * A conflicting or disabled runtime must not select fallback providers.
     */
    public static function operational_provider_fallback_enabled(): bool {
        return in_array(self::runtime_mode(), ['commerce', 'presentation'], true);
    }

    /** Existing early Commerce phases. Ordering only, not admission or write authority. */
    public static function commerce_phase_order(): array {
        return [
            '00-foundation.php',
            '10-financial.php',
            '20-pricing.php',
            '30-presentation.php',
            '40-booking-and-filters.php',
        ];
    }

    /** Observe the original module owners without loading providers or invoking
     * their callbacks. Symbol presence does not certify hook or business parity. */
    public static function compatibility_owner_observations(): array {
        $groups=[
            'property_market_pricing'=>['367-mad4b-property-market-pricing.php','class',['MAD4B_Property_Market_Pricing']],
            'property_amenity_offers'=>['368-shared-property-amenity-offers.php','class',['Shared_Property_Amenity_Offers']],
            'extra_tour_price_tags'=>['extra-tour-price-tags.php','function',['tour_component_price_current_id','tour_component_price_date_scope','tour_component_price_unit','tour_component_company_price_auto_audience','tour_component_price_evidence','tour_component_price_html']],
            'tour_origin_sync'=>['tour-origin-sync.php','function',['tk_tour_origin_sync_post_type','tk_tour_origin_sync_taxonomy','tk_tour_origin_sync_reference_lang','tk_tour_origin_sync_debug','tk_tour_origin_sync_extract_id','tk_tour_origin_sync_map_term_to_reference_lang','tk_tour_origin_sync_read_location_term_meta','tk_tour_origin_sync_parse_lat_lng','tk_tour_origin_sync_clear_post_meta','tk_tour_origin_sync_save']],
        ];
        $included=array_filter(array_map('realpath',get_included_files()));$rows=[];
        foreach($groups as $key=>[$file,$kind,$symbols]){
            $native=realpath(dirname(__DIR__).'/commerce/'.$file);
            $legacy=defined('WPMU_PLUGIN_DIR')?realpath(WPMU_PLUGIN_DIR.'/'.$file):false;
            $owners=[];$present=0;
            foreach($symbols as $symbol){
                $exists=$kind==='class'?class_exists($symbol,false):function_exists($symbol);
                if(!$exists){$owners[$symbol]='absent';continue;}
                ++$present;
                $reflection=$kind==='class'?new ReflectionClass($symbol):new ReflectionFunction($symbol);
                $source=$reflection->getFileName();$real=$source?realpath($source):false;
                $owners[$symbol]=$real&&$native&&$real===$native?'native':($real&&$legacy&&$real===$legacy?'legacy_mu':'external');
            }
            $unique=array_unique(array_values($owners));
            $state=!$present?'absent':($present!==count($symbols)?'partial':(count($unique)===1?reset($unique):'mixed'));
            $rows[$key]=['state'=>$state,'symbols'=>$owners,
                'native_file_present'=>$native&&is_file($native),'native_file_included'=>$native&&in_array($native,$included,true),
                'legacy_file_included'=>$legacy&&in_array($legacy,$included,true),
                'hook_parity_verified'=>false,'functional_parity_verified'=>false,'retirement_authorized'=>false];
        }
        return $rows;
    }

    public static function snapshot(): array {
        $mode = self::runtime_mode();
        $active = in_array($mode, ['commerce', 'presentation'], true);
        // The native booking policy owns fulfillment normalization. Keep
        // the original physical option as a standalone compatibility reader.
        $owner = class_exists('MAD4B_Booking_Fulfillment_Policy_V1', false)
            && is_callable(['MAD4B_Booking_Fulfillment_Policy_V1', 'global_mode']);
        $observation = $owner && is_callable(['MAD4B_Booking_Fulfillment_Policy_V1','global_observation'])
            ? MAD4B_Booking_Fulfillment_Policy_V1::global_observation() : null;
        $policy = $observation !== null ? $observation['mode'] : ($owner
            ? MAD4B_Booking_Fulfillment_Policy_V1::global_mode() : get_option(self::BOOKING_OPTION, 'inquiry_only'));
        if (!is_string($policy) || !in_array($policy, ['inquiry_only', 'request_to_book', 'instant_booking'], true)) {
            $policy = 'inquiry_only';
        }
        $read = $active && function_exists('tour_component_structured_price_value')
            && function_exists('tour_component_price_evidence');
        $preview = $active && function_exists('shared_lab_tour_price_resolve');
        $requestCandidate = $active && in_array($policy, ['request_to_book', 'instant_booking'], true);
        $instantCandidate = $active && $policy === 'instant_booking';

        return [
            'contract' => 'mad4b.company-runtime-capability.readonly.v1',
            'runtime_mode' => $mode,
            'compatibility_owner_observations' => self::compatibility_owner_observations(),
            'booking_policy_source' => $observation !== null ? $observation['source'] : self::BOOKING_OPTION,
            'booking_policy' => $policy,
            'readiness' => [
                'native_price_display' => $read,
                'public_indicative_quote' => $preview,
                'booking_v2_preview' => $active && function_exists('shared_product_booking_v2_preview'),
                'form6_booking_v2' => $active && function_exists('shared_presentation_form6_price_quote'),
                'pricing_rules_v2' => $active && function_exists('shared_product_pricing_quote_contract_v2'),
                'rate_generation_provider' => $active && class_exists('Shared_Product_Rate_Generation', false),
                'price_cache_recovery' => $active && function_exists('mad4b_commerce_native_card_price_cache_reconcile_v1'),
            ],
            // Global options identify possible intent only. Every actual Tour/Rate
            // still requires native per-product authorization and readiness.
            'intents' => [
                'inquiry_preview' => $preview,
                'quote_preview' => $preview,
                'request_candidate' => $requestCandidate,
                'instant_candidate' => $instantCandidate,
                'request_authorized' => false,
                'instant_authorized' => false,
            ],
            'execution_authority' => [
                'granted_by_this_contract' => false,
                'order_write' => 'delegate_to_native_booking_and_woocommerce',
                'payment' => 'delegate_to_gateway_and_native_readiness',
                'refund' => 'delegate_to_native_financial_authority',
                'production_deployment' => 'delegate_to_original313_release_policy',
            ],
            'price_data_written' => false,
            'booking_created' => false,
        ];
    }
}
}
