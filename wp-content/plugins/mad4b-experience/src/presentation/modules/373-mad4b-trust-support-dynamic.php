<?php
/**
 * MAD4B Trust & Support Elementor dynamic tags for existing JetEngine Look & Feel.
 * Text is localized per WPML language, icon sources remain site-owned.
 */
defined('ABSPATH') || exit;

final class MAD4B_Trust_Support_Dynamic {
    private const PAGE='look-and-feel';
    private const LANGS=['en'=>'English','fr'=>'Français','de'=>'Deutsch','es'=>'Español','it'=>'Italiano','ar'=>'العربية'];
    private const TOUR_CTA_NAMES=[
       'tour_cta_heading'=>'Tour Single Page · Consultation heading',
       'tour_cta_description'=>'Tour Single Page · Consultation description',
       'tour_cta_button_label'=>'Tour Single Page · Consultation button label',
    ];
    private const TOUR_CTA_COPY=[
       'en'=>['heading'=>'Ready to experience this journey?','description'=>'Our travel specialists are here to help.','button'=>'Speak with a travel specialist'],
       'es'=>['heading'=>'¿Listo para vivir este viaje?','description'=>'Nuestros especialistas en viajes están aquí para ayudarte.','button'=>'Habla con un especialista'],
       'fr'=>['heading'=>'Prêt à vivre ce voyage ?','description'=>'Nos spécialistes du voyage sont là pour vous aider.','button'=>'Parler à un spécialiste'],
       'de'=>['heading'=>'Bereit für diese Reise?','description'=>'Unsere Reiseexperten helfen Ihnen gerne weiter.','button'=>'Mit einem Reiseexperten sprechen'],
       'it'=>['heading'=>'Pronto a vivere questo viaggio?','description'=>'I nostri esperti di viaggio sono a tua disposizione.','button'=>'Parla con un esperto'],
       'ar'=>['heading'=>'هل أنت مستعد لخوض هذه الرحلة؟','description'=>'خبراء السفر لدينا جاهزون لمساعدتك.','button'=>'تحدث مع خبير سفر']
    ];
    public static function tour_cta_fallbacks():array {return self::TOUR_CTA_COPY;}
    public static function tour_cta_text(string $field,?string $locale=null):string {
        if(!isset(self::TOUR_CTA_NAMES[$field]))return '';
        $locale=($locale!==null&&isset(self::LANGS[$locale]))?$locale:self::language();
        $name=['tour_cta_heading'=>'heading','tour_cta_description'=>'description','tour_cta_button_label'=>'button'][$field];
        $key=$name==='button'&&$locale==='en'?'mad4b_tour_inquiry_cta':
          'mad4b_tour_inquiry_'.($name==='button'?'cta':$name).'_'.$locale;
        $options=get_option(self::PAGE,[]);
        $saved=is_array($options)?($options[$key]??''):'';
        if(is_string($saved)&&trim(wp_strip_all_tags($saved))!=='')return trim(wp_strip_all_tags($saved));
        return self::TOUR_CTA_COPY[$locale][$name]??self::TOUR_CTA_COPY['en'][$name];
    }
    private static function insert_tour_cta_fields(array $fields):array {
        // Move—not duplicate—the existing English tour inquiry CTA control.
        $names=array_fill_keys(array_column(array_filter($fields,'is_array'),'name'),true);
        if(isset($names['mad4b_tour_inquiry_heading_en'])||!isset($names['mad4b_brand_template_tab']))return $fields;
        $existing=null;
        foreach($fields as $index=>$field){
            if(!is_array($field))continue;
            if(($field['name']??'')==='mad4b_tour_inquiry_cta'){
                if($existing!==null)return $fields;
                $existing=$field;array_splice($fields,$index,1);break;
            }
        }
        if($existing===null)return $fields; // The canonical EN field must exist.
        $names=array_fill_keys(array_column(array_filter($fields,'is_array'),'name'),true);
        if(isset($names['mad4b_tour_inquiry_heading_en']))return $fields;
        $insert=null;
        foreach($fields as $index=>$field)
            if(is_array($field)&&($field['name']??'')==='mad4b_brand_template_tab'){$insert=$index;break;}
        if($insert===null)return $fields;
        $block=[
            ['name'=>'mad4b_tour_single_cta_tab','title'=>'Tour Single Page · Consultation CTA','type'=>'text','object_type'=>'tab'],
            ['name'=>'mad4b_tour_single_cta_help','title'=>'Native Elementor CTA · centralized copy & translations',
             'type'=>'html','object_type'=>'field',
             'html'=>'<p>Native Elementor Heading, Text Editor, Icon and Button. This section keeps the original JetEngine visibility rules and WPML templates. The button destination is controlled in Contact and Help Info (support URL → ChatbotX → WhatsApp → Help Center). No second link is stored here.</p>'],
        ];
        $existing['title']='Tour inquiry CTA · English';$block[]=$existing;
        foreach(self::LANGS as $lang=>$language){
            foreach(['heading'=>'Consultation heading','description'=>'Consultation description'] as $key=>$title){
                $block[]=['name'=>'mad4b_tour_inquiry_'.$key.'_'.$lang,
                  'title'=>$title.' — '.$language,
                  'type'=>$key==='description'?'textarea':'text','object_type'=>'field',
                  'description'=>'Shared per-company Tour Single Page text. Leave empty to use the approved locale fallback.'];
            }
            if($lang==='en')continue;
            $block[]=['name'=>'mad4b_tour_inquiry_cta_'.$lang,
                'title'=>'Tour inquiry CTA — '.$language,'type'=>'text','object_type'=>'field',
                'description'=>'Localized button text; inherits the shared support destination.'];
        }
        array_splice($fields,$insert,0,$block);
        return $fields;
    }
    private const HELP=[
        'help_heading'=>'Help section heading',
        'help_community_title'=>'Community card title',
        'help_community_desc'=>'Community card description',
        'help_chat_title'=>'Live chat card title',
        'help_chat_desc'=>'Live chat card description',
    ];
    private const WHY=[
        'why_heading'=>'Why Us section heading',
        'why_1_title'=>'Feature 1 title','why_1_desc'=>'Feature 1 description',
        'why_2_title'=>'Feature 2 title','why_2_desc'=>'Feature 2 description',
        'why_3_title'=>'Feature 3 title','why_3_desc'=>'Feature 3 description',
        'why_4_title'=>'Feature 4 title','why_4_desc'=>'Feature 4 description',
        'why_5_title'=>'Feature 5 title','why_5_desc'=>'Feature 5 description',
        'why_6_title'=>'Feature 6 title','why_6_desc'=>'Feature 6 description',
    ];
    private const ICON_WIDGETS=[
        'e4856eb'=>'why_1_icon','a6e6230'=>'why_2_icon','9568b5c'=>'why_3_icon',
        'eef8ab1'=>'why_4_icon','8667918'=>'why_5_icon','f365531'=>'why_6_icon',
        '411c0c4'=>'help_community_icon','c372c3d'=>'help_chat_icon',
    ];
    public static function names():array {return self::HELP+self::WHY+self::TOUR_CTA_NAMES;}
    public static function language():string {
        $lang=apply_filters('wpml_current_language',null);
        $lang=is_string($lang)?$lang:'en';
        return isset(self::LANGS[$lang])?$lang:'en';
    }
    public static function text(string $field):string {
        if(!array_key_exists($field,self::names()))return '';
        if(isset(self::TOUR_CTA_NAMES[$field]))return self::tour_cta_text($field);
        $raw=get_option(self::PAGE,[]);
        $value=is_array($raw)?($raw['mad4b_ux_'.$field.'_'.self::language()]??''):'';
        return is_string($value)?$value:'';
    }
    public static function icon_attachment(string $key):int {
        if(!preg_match('/^why_[1-6]_icon$/D',$key))return 0;
        $raw=get_option(self::PAGE,[]);
        $v=is_array($raw)?($raw['mad4b_ux_'.$key]??0):0;
        $id=(int)(is_array($v)?($v['id']??0):$v);
        if($id<1 || get_post_type($id)!=='attachment')return 0;
        if (get_post_mime_type($id) !== 'image/svg+xml') return 0;
        $file=get_attached_file($id);
        if (!is_string($file) || !is_file($file)) return 0;
        return $id;
    }
    public static function option_fields($fields,$page) {
        if(!is_array($fields)||!is_object($page)||($page->slug??'')!==self::PAGE)return $fields;
        $known=[];
        foreach($fields as $f)if(is_array($f)&&isset($f['name']))$known[$f['name']]=true;
        $add=[
            ['name'=>'mad4b_ux_help_tab','title'=>'Need Help · dynamic section','object_type'=>'tab','tab_layout'=>'horizontal'],
            ['name'=>'mad4b_ux_help_info','title'=>'Support links remain in Contact and Help Info: support_group_url / support_chat_url','type'=>'html','object_type'=>'field',
             'html'=>'<p>Only enter titles, descriptions and icons here. Existing support URLs are controlled from Contact and Help Info.</p>'],
        ];
        foreach(self::HELP as $key=>$label) {
            foreach(self::LANGS as $lang=>$name)
                $add[]=['name'=>'mad4b_ux_'.$key.'_'.$lang,'title'=>$label.' — '.$name,'type'=>str_ends_with($key,'_desc')?'textarea':'text','object_type'=>'field'];
        }
        $add[]=['name'=>'mad4b_ux_help_community_icon','title'=>'Community icon · Font Awesome class','type'=>'text','object_type'=>'field','description'=>'For example fas fa-theater-masks'];
        $add[]=['name'=>'mad4b_ux_help_chat_icon','title'=>'Live chat icon · Font Awesome class','type'=>'text','object_type'=>'field','description'=>'For example far fa-comments'];
        $add[]=['name'=>'mad4b_ux_why_tab','title'=>'Why Us · 6 feature cards','object_type'=>'tab','tab_layout'=>'horizontal'];
        foreach(self::WHY as $key=>$label) {
            foreach(self::LANGS as $lang=>$name)
                $add[]=['name'=>'mad4b_ux_'.$key.'_'.$lang,'title'=>$label.' — '.$name,'type'=>str_ends_with($key,'_desc')?'textarea':'text','object_type'=>'field'];
        }
        for($n=1;$n<=6;$n++)$add[]=[
            'name'=>'mad4b_ux_why_'.$n.'_icon','title'=>'Feature '.$n.' icon · Media Library','type'=>'media',
            'object_type'=>'field','value_format'=>'id',
            'allowed_mime_types'=>['image/svg+xml'],
            'description'=>'SVG only, required by the existing Elementor Icon widget. The icon is shared across six languages.',
        ];
        foreach($add as $f)if(!isset($known[$f['name']])){$fields[]=$f;$known[$f['name']]=true;}
        return self::insert_tour_cta_fields($fields);
    }
    public static function tag($manager):void {
        if(!class_exists('Elementor\\Core\\DynamicTags\\Tag'))return;
        require_once __DIR__.'/373-mad4b-trust-support-tag.php';
        $manager->register(new MAD4B_Trust_Support_Text_Tag());
        $manager->register(new MAD4B_Support_Action_URL_Tag());
    }
    public static function bind_icon($widget):void {
        if(!is_object($widget)||!method_exists($widget,'get_id')||
            !isset(self::ICON_WIDGETS[(string)$widget->get_id()]))return;
        $key=self::ICON_WIDGETS[(string)$widget->get_id()];
        $type=(string)$widget->get_name();
        if(str_starts_with($key,'why_')){
            if($type!=='icon')return;
            $id=self::icon_attachment($key);
            if(!$id)return;
            $url=wp_get_attachment_url($id);
            if(!$url)return;
            $mime=get_post_mime_type($id);
            if($mime!=='image/svg+xml') {
                // Non-SVG media cannot be passed as Elementor Icon control;
                // the original icon remains intact until an SVG is selected.
                return;
            }
            $widget->set_settings('selected_icon',[
                'value'=>['id'=>$id,'url'=>$url],'library'=>'svg'
            ]);
        } elseif($type==='hfe-infocard') {
            $options=get_option(self::PAGE,[]);
            $class=is_array($options)?($options['mad4b_ux_'.$key]??''):'';
            if(!is_string($class)||!preg_match('/^(fas|far|fab) fa-[a-z0-9-]{2,65}$/D',$class))return;
            [$library,$icon]=explode(' ',$class,2);
            $libs=['fas'=>'fa-solid','far'=>'fa-regular','fab'=>'fa-brands'];
            $widget->set_settings('infocard_select_icon',['value'=>$class,'library'=>$libs[$library]]);
        }
    }
    public static function fields_changed($old,$new):bool {
        if(!is_array($old)||!is_array($new))return false;
        foreach(array_unique(array_merge(array_keys($old),array_keys($new))) as $key) {
            if(!is_string($key)||(!str_starts_with($key,'mad4b_ux_') && !str_starts_with($key,'mad4b_tour_inquiry_')))continue;
            if(($old[$key]??null)!==($new[$key]??null))return true;
        }
        return false;
    }
    public static function invalidate_when_saved(string $option,$old,$new):void {
        if($option!==self::PAGE || !self::fields_changed($old,$new))return;
        if(class_exists('Elementor\Plugin',false) && isset(\Elementor\Plugin::$instance->files_manager))
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        do_action('mad4b/public_html/safe_purge_all', 'trust_support_dynamic');
    }
    /** Retains the original Elementor Heading and JetEngine Option tag in storage.
     * Frontend binding is a rendering projection, never a template rewrite.
     * Priority: configured support chat -> native ChatbotX launcher -> WhatsApp -> help page.
     */
    public const CHATBOTX_ANCHOR = '#mad4b-chatbotx-open';
    private const LEGACY_OPTION = 'contact-and-help-info::support_chat_url';
    private static function safe_url($raw):string {
        if (!is_string($raw)) return '';
        $raw=trim($raw);
        if ($raw===''||$raw==='#'||str_starts_with($raw,'//')||preg_match('/[\\x00-\\x20<>"\x27]/',$raw))return '';
        if (str_starts_with($raw,'/'))return esc_url_raw(home_url($raw),['http','https']);
        $parts=wp_parse_url($raw);
        if (!is_array($parts)||!in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true)||empty($parts['host']))return '';
        return esc_url_raw($raw,['http','https']);
    }
    private static function whatsapp_url(array $values):string {
        $url=self::safe_url($values['site_wa_tel_link']??'');
        if ($url) {
            $host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));
            if (in_array($host,['wa.me','www.wa.me','api.whatsapp.com','web.whatsapp.com'],true))return $url;
        }
        // A tel: destination is NOT a WhatsApp action. Require a usable
        // international number from the canonical JetEngine contact option.
        $number=trim((string)($values['site_whatsapp_num']??''));
        if (!preg_match('/^\+?[1-9][0-9\s().-]{6,20}$/D',$number))return '';
        $digits=preg_replace('/\D+/','',$number);
        if(strlen($digits)<8||strlen($digits)>15)return '';
        return 'https://wa.me/'.$digits;
    }
    public static function resolve_support_url(array $values,bool $chatbot_ready):string {
        $chat=self::safe_url($values['support_chat_url']??'');
        if ($chat)return $chat;
        if($chatbot_ready)return self::CHATBOTX_ANCHOR;
        $wa=self::whatsapp_url($values);
        if($wa)return $wa;
        $help=self::safe_url($values['support_group_url']??'');
        if($help && preg_match('~^/help-center/?(?:[?#]|$)~', (string)wp_parse_url($help, PHP_URL_PATH)))return $help;
        return esc_url_raw(home_url('/help-center/'),['http','https']);
    }
    public static function support_action_url():string {
        $raw=get_option('contact-and-help-info',[]);
        $ready=class_exists('Customer_Messaging_Bridge',false) && Customer_Messaging_Bridge::ready();
        return self::resolve_support_url(is_array($raw)?$raw:[],$ready);
    }
    /** Transform only the exact original JetEngine Support Chat dynamic link.
     * No post IDs or per-language templates are hardcoded; JetEngine conditions,
     * parent containers, WPML strings and stored Elementor documents remain intact.
     */
    public static function bind_support_url($nodes,$document_id=null) {
        if(!is_array($nodes))return $nodes;
        foreach($nodes as &$node){
            if(!is_array($node))continue;
            if(($node['elType']??'')==='widget'&&($node['widgetType']??'')==='heading'){
                $tag=$node['settings']['__dynamic__']['link']??'';
                if(is_string($tag)&&str_contains($tag,'name="jet-options-page"')
                   &&str_contains(strtolower(rawurldecode($tag)),self::LEGACY_OPTION)){
                    $node['settings']['__dynamic__']['link']=
                      '[elementor-tag id="04f5295" name="mad4b-support-action-url" settings="%7B%7D"]';
                    if(self::support_action_url()===self::CHATBOTX_ANCHOR)
                       $node['settings']['link']['is_external']='';
                }
            }
            if(is_array($node['elements']??null))
                $node['elements']=self::bind_support_url($node['elements'],$document_id);
        }
        unset($node);
        return $nodes;
    }
    public static function support_action_assets():void {
        if(is_admin()||self::support_action_url()!==self::CHATBOTX_ANCHOR)return;
        $file=MAD4B_Presentation_Experience::asset_path('mad4b-support-action.js');
        if(!is_readable($file))return;
        wp_enqueue_script('mad4b-support-action',MAD4B_Presentation_Experience::asset_url('mad4b-support-action.js'),[],(string)filemtime($file),['in_footer'=>true,'strategy'=>'defer']);
        wp_add_inline_script('mad4b-support-action','window.MAD4B_SUPPORT_HELP_URL='.wp_json_encode(home_url('/help-center/'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
    }
    public static function support_option_changed($old,$new):void {
        $old=is_array($old)?$old:[];$new=is_array($new)?$new:[];
        foreach(['support_chat_url','support_group_url','site_wa_tel_link','site_whatsapp_num'] as $field)
            if(($old[$field]??null)!==($new[$field]??null)){
                if(class_exists('Elementor\\Plugin',false)&&isset(\Elementor\Plugin::$instance->files_manager))
                    \Elementor\Plugin::$instance->files_manager->clear_cache();
                do_action('mad4b/public_html/safe_purge_all','support_action_link');
                return;
            }
    }
    public static function chatbot_option_changed($old,$new):void {
        if(($old['enabled']??null)===($new['enabled']??null)&&($old['workspace_id']??null)===($new['workspace_id']??null)&&($old['webchat_id']??null)===($new['webchat_id']??null))return;
        if(class_exists('Elementor\\Plugin',false)&&isset(\Elementor\Plugin::$instance->files_manager))
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        do_action('mad4b/public_html/safe_purge_all','support_action_chatbotx');
    }
    public static function tour_cta_assets():void {
        if(is_admin()||!is_singular('tours-and-activities'))return;
        $file=MAD4B_Presentation_Experience::asset_path('mad4b-tour-consult-card.css');
        if(!is_readable($file))return;
        wp_enqueue_style('mad4b-tour-consult-card',MAD4B_Presentation_Experience::asset_url('mad4b-tour-consult-card.css'),[],(string)filemtime($file));
    }
    public static function boot():void {
        add_filter('jet-engine/options-pages/raw-fields',[__CLASS__,'option_fields'],96,2);
        add_action('elementor/dynamic_tags/register',[__CLASS__,'tag'],56);
        add_filter('elementor/frontend/builder_content_data',[__CLASS__,'bind_support_url'],110,2);
        add_action('wp_enqueue_scripts',[__CLASS__,'support_action_assets'],106);
        add_action('wp_enqueue_scripts',[__CLASS__,'tour_cta_assets'],107);
        add_action('update_option_contact-and-help-info',[__CLASS__,'support_option_changed'],70,2);
        add_action('update_option_cmb_settings_v1',[__CLASS__,'chatbot_option_changed'],70,2);
        add_action('elementor/frontend/widget/before_render',[__CLASS__,'bind_icon'],12,1);
        add_action('updated_option',[__CLASS__,'invalidate_when_saved'],25,3);
    }
}
MAD4B_Trust_Support_Dynamic::boot();
