<?php
/**
 * Plugin Name: Wayfa Dynamic Page Options
 * Description: Company-scoped, EN/ES-aware Site, Page, Archive, Destination, Tour and Theme Builder options.
 * Version: 0.1.0
 */
defined('ABSPATH') || exit;

final class Wayfa_Dynamic_Page_Options {
    const PREFIX = '_wayfa_page_options_v1_';
    const GLOBAL_OPTION = 'wayfa_site_options_v1';
    const LANGUAGES = ['en', 'es'];

    public static function scope(): bool {
        if (!defined('MAD4B_TENANT_COMPANY_CODE') || MAD4B_TENANT_COMPANY_CODE === '' ||
            !defined('MAD4B_TENANT_SITE_UUID') || !wp_is_uuid((string)MAD4B_TENANT_SITE_UUID) ||
            !defined('MAD4B_TENANT_ORIGIN') || MAD4B_TENANT_ORIGIN === '' ||
            !defined('MAD4B_TENANT_ENVIRONMENT') || MAD4B_TENANT_ENVIRONMENT !== 'production' ||
            rtrim((string)home_url('/'), '/') !== MAD4B_TENANT_ORIGIN ||
            wp_get_environment_type() !== 'production') return false;
        if (class_exists('MAD4B_SCP_Site_Profile') && MAD4B_SCP_Site_Profile::configured()) {
            return MAD4B_SCP_Site_Profile::site_uuid() === MAD4B_TENANT_SITE_UUID;
        }
        return true;
    }

    /** Contract-first: presentation controls never override the JetEngine rate source. */
    public static function groups(): array {
        return [
          'site' => ['label'=>'01 · Site & Brand', 'storage'=>'global',
            'fields'=>[
              'brand_name'=>['Brand name','text',true],
              'tagline'=>['Brand tagline','text',true],
              'brand_logo'=>['Logo attachment','media',false],
              'brand_favicon'=>['Favicon attachment','media',false],
              'primary_cta_text'=>['Primary CTA label','text',true],
              'primary_cta_url'=>['Primary CTA URL','url',true],
              'contact_email'=>['Public business email','email',false],
              'contact_phone'=>['Public business phone','text',false],
              'instagram_url'=>['Instagram URL','url',false],
              'facebook_url'=>['Facebook URL','url',false],
              'default_currency'=>['Default display currency','currency',false],
            ]],
          'header_footer'=>['label'=>'02 · Header & Footer','storage'=>'global',
            'fields'=>[
              'header_template'=>['Header template (Elementor)','template',true],
              'footer_template'=>['Footer template (Elementor)','template',true],
              'primary_menu'=>['Primary menu','menu',true],
              'mobile_menu'=>['Mobile menu','menu',true],
              'sticky_header'=>['Enable sticky header','boolean',false],
              'show_language_switcher'=>['Show EN/ES switcher','boolean',false],
              'show_market_switcher'=>['Show market selector','boolean',false],
              'footer_copyright'=>['Footer copyright text','text',true],
              'newsletter_template'=>['Newsletter Elementor section','template',true],
            ]],
          'archive'=>['label'=>'03 · Tour & Blog Archives','storage'=>'global',
            'fields'=>[
              'hero_title'=>['Archive hero title','text',true],
              'hero_intro'=>['Archive introduction','textarea',true],
              'hero_media'=>['Archive hero image','media',true],
              'listing_template'=>['JetEngine listing','listing',true],
              'query_builder'=>['JetEngine Query Builder','query',true],
              'filter_template'=>['JetSmartFilters layout','template',true],
              'sort_default'=>['Default sort','sort',false],
              'show_filters'=>['Show filters','boolean',false],
              'show_pagination'=>['Show pagination','boolean',false],
              'seo_intro'=>['SEO read-more introduction','textarea',true],
            ]],
          'popup'=>['label'=>'04 · Popups & Announcements','storage'=>'global',
            'fields'=>[
              'promo_popup_template'=>['Promotional popup','template',true],
              'notice_popup_template'=>['Travel notice popup','template',true],
              'show_promotions'=>['Enable promotion popup','boolean',false],
              'announcement_text'=>['Announcement text','text',true],
              'announcement_url'=>['Announcement destination','url',true],
            ]],
          'page'=>['label'=>'Page Options · Layout & SEO','storage'=>'post',
            'fields'=>[
              'hero_title'=>['Hero title override','text',false],
              'hero_subtitle'=>['Hero subtitle','textarea',false],
              'hero_image'=>['Hero attachment ID','media',false],
              'hero_cta_text'=>['Hero CTA label','text',false],
              'hero_cta_url'=>['Hero CTA link','url',false],
              'section_intro'=>['Page section introduction','textarea',false],
              'layout'=>['Page layout','layout',false],
              'header_template'=>['Override header template','template',false],
              'footer_template'=>['Override footer template','template',false],
              'show_breadcrumbs'=>['Show breadcrumbs','boolean',false],
            ]],
          'home'=>['label'=>'Home Page Options · Dynamic Sections','storage'=>'post',
            'fields'=>[
              'featured_query'=>['Featured tours query','query',false],
              'featured_listing'=>['Featured tours listing','listing',false],
              'show_featured'=>['Show featured tours','boolean',false],
              'halfday_query'=>['Half-day tours query','query',false],
              'show_halfday'=>['Show half-day section','boolean',false],
              'nile_query'=>['Nile cruises query','query',false],
              'show_nile'=>['Show Nile section','boolean',false],
              'destinations_query'=>['Destinations query','query',false],
              'show_destinations'=>['Show destinations section','boolean',false],
              'faq_template'=>['FAQ Elementor section','template',false],
              'show_faq'=>['Show FAQs','boolean',false],
              'seo_intro_template'=>['SEO introduction section','template',false],
              'reviews_template'=>['Reviews section','template',false],
              'listing_limit'=>['Items per section','limit',false],
            ]],
          'tour'=>['label'=>'Single Tour Options · Presentation Only','storage'=>'post',
            'fields'=>[
              'hero_variant'=>['Tour hero layout','layout',false],
              'show_itinerary'=>['Show itinerary','boolean',false],
              'show_inclusions'=>['Show inclusions','boolean',false],
              'show_faq'=>['Show FAQs','boolean',false],
              'show_related'=>['Show related tours','boolean',false],
              'related_query'=>['Related tours query','query',false],
              'inquiry_form'=>['Inquiry form ID','form',false],
              'price_widget'=>['Show live rate widget','boolean',false],
              'share_template'=>['Share widget Elementor section','template',false],
              'seo_intro'=>['Optional page SEO introduction','textarea',false],
            ]],
          'destination'=>['label'=>'Destination Options · Taxonomy Term','storage'=>'term',
            'fields'=>[
              'hero_title'=>['Destination hero title','text',false],
              'hero_subtitle'=>['Destination subtitle','textarea',false],
              'hero_media'=>['Destination hero image','media',false],
              'destination_intro'=>['Destination introduction','textarea',false],
              'featured_query'=>['Destination tours query','query',false],
              'related_destinations'=>['Show related destinations','boolean',false],
              'related_activities'=>['Show activities','boolean',false],
              'seo_intro'=>['Destination SEO introduction','textarea',false],
            ]],
          'template'=>['label'=>'Theme Builder · Overrides','storage'=>'post',
            'fields'=>[
              'editorial_label'=>['Editorial label for this template','text',false],
              'hero_image'=>['Fallback hero image','media',false],
              'template_note'=>['Editor notes','textarea',false],
            ]],
        ];
    }

    public static function language(?string $lang=null): string {
        if(in_array($lang,self::LANGUAGES,true))return $lang;
        $active=apply_filters('wpml_current_language',null);
        return in_array($active,self::LANGUAGES,true)?$active:'en';
    }
    public static function definitions(string $group): array {
        return self::groups()[$group]['fields']??[];
    }
    public static function sanitize_value(array $spec, $raw) {
        $type=$spec[1];
        if($type==='boolean') return !empty($raw)?'1':'0';
        if(is_array($raw)||is_object($raw)) return null;
        $value=trim((string)wp_unslash($raw));
        if($value==='')return '';
        if($type==='textarea')return sanitize_textarea_field($value);
        if($type==='text')return sanitize_text_field($value);
        if($type==='url')return esc_url_raw($value,['https','http']);
        if($type==='email')return sanitize_email($value);
        if($type==='currency')return in_array($value,['USD','EUR','GBP','EGP'],true)?$value:null;
        if($type==='sort')return in_array($value,['date_desc','price_asc','price_desc','title_asc'],true)?$value:null;
        if($type==='layout')return in_array($value,['default','full','compact','cinematic'],true)?$value:null;
        if($type==='limit')return ctype_digit($value)&&((int)$value>=1)&&((int)$value<=48)?(string)(int)$value:null;
        if(!ctype_digit($value)||(int)$value<1)return null;
        $id=(int)$value;
        if($type==='media')return get_post_type($id)==='attachment'?$id:null;
        if($type==='template'){
            $post=get_post($id);
            return $post&&$post->post_type==='elementor_library'&&$post->post_status==='publish'?$id:null;
        }
        if($type==='listing'){
            $post=get_post($id);
            return $post&&$post->post_type==='jet-engine'&&$post->post_status==='publish'?$id:null;
        }
        if($type==='menu')return wp_get_nav_menu_object($id)?$id:null;
        if($type==='form'){
            $post=get_post($id);
            return $post&&$post->post_type==='jet-form-builder'?$id:null;
        }
        if($type==='query'){
            global $wpdb;
            return (int)$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}jet_post_types WHERE id=%d AND status='query' LIMIT 1",
                $id))===$id?$id:null;
        }
        return null;
    }
    public static function saved(string $group,int $object=0,?string $language=null): array {
        if(!isset(self::groups()[$group]))return [];
        $storage=self::groups()[$group]['storage'];
        if($storage==='global'){
            $all=get_option(self::GLOBAL_OPTION,[]);
            return is_array($all)?(array)($all[$group]??[]):[];
        }
        if(!$object)return [];
        $get=$storage==='term'?'get_term_meta':'get_post_meta';
        $value=$get($object,self::PREFIX.$group,true);
        return is_array($value)?$value:[];
    }
    public static function value(string $group,string $field,int $object=0,?string $language=null) {
        $def=self::definitions($group);
        if(!isset($def[$field])||!self::scope())return '';
        $spec=$def[$field];
        $lang=self::language($language);
        if(class_exists('Wayfa_Options_Source_Bridge')) {
            $canonical=Wayfa_Options_Source_Bridge::read($group,$field,$object,$lang);
            if($canonical!==null)return $canonical;
        }
        $data=self::saved($group,$object,$language);
        $key=!empty($spec[2])?$field.'__'.$lang:$field;
        return $data[$key]??'';
    }

    public static function render_field(string $group,string $key,array $spec,$value,string $hint=''): void {
        $name=(self::groups()[$group]['storage']==='post'?'wayfa_'.$group:'wayfa_fields').'['.$key.']';
        $id='wayfa_'.sanitize_html_class($group.'_'.$key);
        [$label,$type]=$spec;
        echo '<tr><th scope="row"><label for="'.esc_attr($id).'">'.esc_html($label).'</label></th><td>';
        if($type==='boolean'){
            echo '<label><input type="checkbox" name="'.esc_attr($name).'" id="'.esc_attr($id).'" value="1" '.checked($value,'1',false).'> Enabled</label>';
        }elseif($type==='textarea'){
            echo '<textarea id="'.esc_attr($id).'" name="'.esc_attr($name).'" rows="3" class="large-text">'.esc_textarea((string)$value).'</textarea>';
        }elseif(in_array($type,['layout','sort','currency'],true)){
            $choices=$type==='layout'?['default'=>'Default','full'=>'Full width','compact'=>'Compact','cinematic'=>'Cinematic']:
                     ($type==='sort'?['date_desc'=>'Newest','price_asc'=>'Price: low to high','price_desc'=>'Price: high to low','title_asc'=>'Alphabetical']:
                     ['USD'=>'USD','EUR'=>'EUR','GBP'=>'GBP','EGP'=>'EGP']);
            echo '<select id="'.esc_attr($id).'" name="'.esc_attr($name).'"><option value="">Use default</option>';
            foreach($choices as $v=>$name_label)echo '<option value="'.esc_attr($v).'" '.selected((string)$value,(string)$v,false).'>'.esc_html($name_label).'</option>';
            echo '</select>';
        }elseif(in_array($type,['template','listing','query','menu'],true)){
            $choices=self::choices($type);
            echo '<select id="'.esc_attr($id).'" name="'.esc_attr($name).'" class="regular-text"><option value="">Select dynamically</option>';
            foreach($choices as $option=>$title){
                echo '<option value="'.esc_attr((string)$option).'" '.selected((string)$value,(string)$option,false).'>'.esc_html($title).'</option>';
            }
            echo '</select>';
        }else{
            $html_type=in_array($type,['url','email'],true)?$type:($type==='media'||$type==='form'||$type==='limit'?'number':'text');
            echo '<input id="'.esc_attr($id).'" name="'.esc_attr($name).'" type="'.esc_attr($html_type).'" class="regular-text" value="'.esc_attr((string)$value).'">';
            if($type==='media')echo '<p class="description">Choose an existing media attachment ID from Media Library.</p>';
        }
        if($hint!=='')echo '<p class="description">'.esc_html($hint).'</p>';
        echo '</td></tr>';
    }
    public static function choices(string $type): array {
        $result=[];
        if($type==='menu'){
            foreach((array)wp_get_nav_menus() as $menu)$result[$menu->term_id]=$menu->name;
            return $result;
        }
        if($type==='query'){
            global $wpdb;
            $rows=$wpdb->get_results("SELECT id,labels FROM {$wpdb->prefix}jet_post_types WHERE status='query' ORDER BY id DESC LIMIT 400",ARRAY_A);
            foreach((array)$rows as $row){
                $labels=maybe_unserialize($row['labels']);
                $result[(int)$row['id']]='#'.$row['id'].' — '.($labels['name']??'Query');
            }
            return $result;
        }
        $post_type=$type==='template'?'elementor_library':'jet-engine';
        $posts=get_posts(['post_type'=>$post_type,'post_status'=>'publish','posts_per_page'=>500,
          'orderby'=>'title','order'=>'ASC','suppress_filters'=>true]);
        foreach($posts as $post)$result[$post->ID]='#'.$post->ID.' — '.$post->post_title;
        return $result;
    }

    public static function admin_menu(): void {
        if(!self::scope())return;
        add_menu_page('Wayfa Site & Page Options','Wayfa Options','manage_options',
            'wayfa-dynamic-options',[__CLASS__,'render_global'],'dashicons-admin-generic',59);
    }
    public static function render_global(): void {
        if(!current_user_can('manage_options')||!self::scope())wp_die('Not authorized');
        $groups=array_filter(self::groups(),fn($g)=>$g['storage']==='global');
        $group=sanitize_key((string)($_GET['group']??'site'));
        if(!isset($groups[$group]))$group='site';
        $lang=self::language(sanitize_key((string)($_GET['lang']??'en')));
        $saved=self::saved($group);
        echo '<div class="wrap"><h1>Wayfa Site Options</h1><p>EN/ES. Connected Brand, Contact, CTA, and Newsletter fields read/write their live sources. Footer stays under Astra and is not modified. Prices stay in WooCommerce / JetEngine.</p>';
        if(in_array($group,['archive','popup'],true))echo '<div class="notice notice-info inline"><p>These are stored presentation overrides only. Do not assume an archive or popup uses them until its Elementor / JetEngine template is explicitly connected.</p></div>';
        echo '<nav class="nav-tab-wrapper">';
        foreach($groups as $key=>$data)echo '<a class="nav-tab '.($key===$group?'nav-tab-active':'').'" href="'.esc_url(admin_url('admin.php?page=wayfa-dynamic-options&group='.$key.'&lang='.$lang)).'">'.esc_html($data['label']).'</a>';
        echo '</nav><p><strong>Language:</strong> ';
        foreach(self::LANGUAGES as $code)echo '<a style="margin-right:15px" href="'.esc_url(admin_url('admin.php?page=wayfa-dynamic-options&group='.$group.'&lang='.$code)).'">'.($code===$lang?'<strong>':'').strtoupper($code).($code===$lang?'</strong>':'').'</a>';
        echo '</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="wayfa_save_options">';
        echo '<input type="hidden" name="group" value="'.esc_attr($group).'"><input type="hidden" name="lang" value="'.esc_attr($lang).'">';
        wp_nonce_field('wayfa_options_'.$group);
        echo '<table class="form-table"><tbody>';
        foreach($groups[$group]['fields'] as $key=>$spec){
            $name=!empty($spec[2])?$key.'__'.$lang:$key;
            $current=self::value($group,$key,0,$lang);
            $bridge=class_exists('Wayfa_Options_Source_Bridge');
            $readonly=$bridge && Wayfa_Options_Source_Bridge::is_readonly($group,$key,$lang);
            $hint=$bridge?Wayfa_Options_Source_Bridge::hint($group,$key,$lang):'';
            if($readonly){
                echo '<tr><th scope="row">'.esc_html($spec[0]).'</th><td><input type="text" class="regular-text" readonly value="'.esc_attr(is_scalar($current)?(string)$current:'').'">';
                echo '<p class="description">'.esc_html($hint!==''?$hint:'Read-only native configuration; no changes are written here.').'</p></td></tr>';
            }else{
                self::render_field($group,$key,$spec,$current,$hint);
            }
        }
        echo '</tbody></table>';submit_button('Save Wayfa Options');echo '</form></div>';
    }
    public static function save_global(): void {
        if(!self::scope()||!current_user_can('manage_options'))wp_die('Not authorized',403);
        $group=sanitize_key((string)($_POST['group']??''));
        if(!isset(self::groups()[$group])||self::groups()[$group]['storage']!=='global')wp_die('Invalid group',422);
        check_admin_referer('wayfa_options_'.$group);
        $lang=self::language(sanitize_key((string)($_POST['lang']??'')));
        $fields=is_array($_POST['wayfa_fields']??null)?$_POST['wayfa_fields']:[];
        $all=get_option(self::GLOBAL_OPTION,[]);
        if(!is_array($all))$all=[];
        $saved=(array)($all[$group]??[]);
        $previous=$saved;
        foreach(self::definitions($group) as $name=>$spec){
            if(class_exists('Wayfa_Options_Source_Bridge') && Wayfa_Options_Source_Bridge::is_readonly($group,$name,$lang))continue;
            $key=!empty($spec[2])?$name.'__'.$lang:$name;
            $value=self::sanitize_value($spec,$fields[$name]??'');
            if($value!==null)$saved[$key]=$value;
        }
        if(class_exists('Wayfa_Options_Source_Bridge')){
            $result=Wayfa_Options_Source_Bridge::commit($group,$lang,$previous,$saved);
            if(is_wp_error($result))wp_die(esc_html($result->get_error_message()),'Wayfa Options - source write refused',['response'=>422]);
        }
        $all[$group]=$saved;
        update_option(self::GLOBAL_OPTION,$all,false);
        wp_safe_redirect(admin_url('admin.php?page=wayfa-dynamic-options&group='.$group.'&lang='.$lang.'&updated=1'));
        exit;
    }
    public static function meta_boxes(): void {
        if(!self::scope())return;
        foreach(['page','post','tours-and-activities','properties','transportations','elementor_library'] as $type){
            add_meta_box('wayfa_general_page_options','Wayfa · Page Layout Options',[__CLASS__,'render_meta_box'],$type,'normal','default',['group'=>'page']);
        }
        foreach(['page'] as $type)
            add_meta_box('wayfa_home_sections','Wayfa · Home Dynamic Sections',[__CLASS__,'render_meta_box'],$type,'normal','default',['group'=>'home']);
        foreach(['tours-and-activities'] as $type)
            add_meta_box('wayfa_tour_display','Wayfa · Tour Presentation',[__CLASS__,'render_meta_box'],$type,'normal','default',['group'=>'tour']);
        add_meta_box('wayfa_elementor_template_options','Wayfa · Theme Builder Options',[__CLASS__,'render_meta_box'],'elementor_library','normal','default',['group'=>'template']);
    }
    public static function render_meta_box($post,$box): void {
        $group=$box['args']['group']??'page';
        $saved=self::saved($group,(int)$post->ID);
        wp_nonce_field('wayfa_post_'.$group,'wayfa_nonce_'.$group);
        echo '<p>Per-page options. Each WPML translation has separate text and media choices. Query/listing selections resolve within this WordPress.</p><table class="form-table"><tbody>';
        foreach(self::definitions($group) as $key=>$spec){
            $current=self::value($group,$key,(int)$post->ID);
            self::render_field($group,$key,$spec,$current);
        }
        echo '</tbody></table>';
    }
    public static function save_post(int $id): void {
        if(!self::scope()||!current_user_can('edit_post',$id)||wp_is_post_revision($id)||
           (defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE))return;
        foreach(['page','home','tour','template'] as $group){
            if(!isset($_POST['wayfa_nonce_'.$group])||
               !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wayfa_nonce_'.$group])),'wayfa_post_'.$group))continue;
            $definitions=self::definitions($group);
            // Isolated namespace per metabox. Never persist unrelated form fields.
            $raw=is_array($_POST['wayfa_'.$group]??null)?$_POST['wayfa_'.$group]:[];
            $saved=self::saved($group,$id);
            foreach($definitions as $key=>$spec){
                $value=self::sanitize_value($spec,$raw[$key]??'');
                if($value!==null)$saved[$key]=$value;
            }
            update_post_meta($id,self::PREFIX.$group,$saved);
        }
    }
    public static function term_form($term): void {
        if(!self::scope())return;
        $saved=$term&&is_object($term)?self::saved('destination',(int)$term->term_id):[];
        wp_nonce_field('wayfa_term_destination','wayfa_term_nonce');
        foreach(self::definitions('destination') as $key=>$spec){
            $name='wayfa_destination['.$key.']';
            echo '<tr class="form-field"><th><label>'.esc_html($spec[0]).'</label></th><td>';
            if($spec[1]==='boolean')echo '<input type="checkbox" name="'.esc_attr($name).'" value="1" '.checked($saved[$key]??'','1',false).'>';
            elseif($spec[1]==='textarea')echo '<textarea name="'.esc_attr($name).'">'.esc_textarea((string)($saved[$key]??'')).'</textarea>';
            else echo '<input name="'.esc_attr($name).'" value="'.esc_attr((string)($saved[$key]??'')).'"><p class="description">'.esc_html($spec[1]).' (linked to this term)</p>';
            echo '</td></tr>';
        }
    }
    public static function save_term(int $id): void {
        if(!self::scope()||!current_user_can('edit_term',$id)||
          !isset($_POST['wayfa_term_nonce'])||
          !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wayfa_term_nonce'])),'wayfa_term_destination'))return;
        $raw=is_array($_POST['wayfa_destination']??null)?$_POST['wayfa_destination']:[];
        $saved=self::saved('destination',$id);
        foreach(self::definitions('destination') as $key=>$spec){
            $value=self::sanitize_value($spec,$raw[$key]??'');
            if($value!==null)$saved[$key]=$value;
        }
        update_term_meta($id,self::PREFIX.'destination',$saved);
    }
    public static function register_shortcodes(): void {
        if(!self::scope())return;
        add_shortcode('wayfa_option',function($atts){
            $a=shortcode_atts(['group'=>'page','field'=>'','object_id'=>0,'lang'=>''],$atts,'wayfa_option');
            $v=self::value(sanitize_key((string)$a['group']),sanitize_key((string)$a['field']),
                 (int)$a['object_id']?:get_queried_object_id(),$a['lang']?:null);
            return is_scalar($v)?esc_html((string)$v):'';
        });
        add_shortcode('wayfa_section',function($atts){
            static $render_stack=[];
            $a=shortcode_atts(['group'=>'home','field'=>'faq_template','object_id'=>0],$atts,'wayfa_section');
            $group=sanitize_key($a['group']);$field=sanitize_key($a['field']);
            $object=(int)$a['object_id']?:get_queried_object_id();
            if(!isset(self::definitions($group)[$field])||self::definitions($group)[$field][1]!=='template')return '';
            $id=(int)self::value($group,$field,$object);
            if(!$id||in_array($id,$render_stack,true)||!class_exists('Elementor\\Plugin'))return '';
            $p=get_post($id);
            if(!$p||$p->post_type!=='elementor_library'||$p->post_status!=='publish')return '';
            $render_stack[]=$id;
            try{return \Elementor\Plugin::instance()->frontend->get_builder_content_for_display($id);}
            finally{array_pop($render_stack);}
        });
    }
    public static function register_elementor_tags($manager): void {
        if(!self::scope()||!class_exists('Elementor\Core\DynamicTags\Tag'))return;
        $support = (defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/portable-modules/wayfa-elementor-dynamic-tags.php';
        if (!is_readable($support)) {
            $GLOBALS['mad4b_native_module_missing'][] = 'portable-modules/wayfa-elementor-dynamic-tags.php';
            return;
        }
        require_once $support;
        if(!class_exists('Wayfa_Elementor_Option_Text_Tag'))return;
        $manager->register_group('wayfa-options',['title'=>'Wayfa Dynamic Options']);
        $manager->register(new Wayfa_Elementor_Option_Text_Tag());
        $manager->register(new Wayfa_Elementor_Option_Image_Tag());
    }
    public static function init(): void {
        add_action('admin_menu',[__CLASS__,'admin_menu']);
        add_action('admin_post_wayfa_save_options',[__CLASS__,'save_global']);
        add_action('add_meta_boxes',[__CLASS__,'meta_boxes']);
        add_action('save_post',[__CLASS__,'save_post']);
        foreach(array_unique(['destinations','tour_categories','tour-types','destination','zones','attractions']) as $taxonomy){
            add_action($taxonomy.'_edit_form_fields',[__CLASS__,'term_form']);
            add_action('edited_'.$taxonomy,[__CLASS__,'save_term']);
        }
        add_action('init',[__CLASS__,'register_shortcodes'],30);
        add_action('elementor/dynamic_tags/register',[__CLASS__,'register_elementor_tags'],20);
    }
}
Wayfa_Dynamic_Page_Options::init();
