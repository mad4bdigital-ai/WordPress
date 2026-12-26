<?php
/**
 * Plugin Name: Wayfa Site Options — Canonical Source Bridge
 * Description: Controlled read/write integration for live Wayfa brand, header CTA, contacts and home sections. Footer intentionally excluded.
 * Version: 0.2.0
 */
defined('ABSPATH') || exit;

final class Wayfa_Options_Source_Bridge {
    private const HOME = ['en'=>35138, 'es'=>43775];
    private const HEADER = ['en'=>26212, 'es'=>43492];
    private const HOME_WIDGETS = [
        'faq_template'=>'a5f0f21',
        'seo_intro_template'=>'a5e0e21',
        'reviews_template'=>'8340799',
    ];
    private const NO_WRITE = [
        'site'=>['default_currency'],
        'header_footer'=>[
            'header_template','footer_template','primary_menu','mobile_menu',
            'sticky_header','show_language_switcher','show_market_switcher','footer_copyright'
        ],
    ];

    public static function is_readonly(string $group,string $field,string $lang='en'): bool {
        if(!Wayfa_Dynamic_Page_Options::scope())return true;
        if(in_array($field,self::NO_WRITE[$group]??[],true))return true;
        // A public Spanish slogan is not approved. The master brand name is not localized.
        if($group==='site' && $lang==='es' && in_array($field,['brand_name','tagline'],true))return true;
        return false;
    }
    public static function hint(string $group,string $field,string $lang='en'): string {
        if($group==='header_footer' && str_starts_with($field,'footer_'))
            return 'Footer is excluded from this integration. Astra remains authoritative; this control does not edit it.';
        if($group==='header_footer' && $field==='header_template')
            return 'Read-only live Elementor header reference. Theme Builder conditions remain authoritative.';
        if($group==='header_footer' && $field==='newsletter_template')
            return 'Connected to the Newsletter section widget on the corresponding home page.';
        if($group==='header_footer')
            return 'Reference only; keep header/menu/market controls in their current native configuration.';
        if($group==='site' && $field==='default_currency')
            return 'Read-only WooCommerce currency. Pricing and WCML must be controlled by the commerce system.';
        if($group==='site' && $field==='tagline' && $lang==='es')
            return 'No canonical Spanish slogan approved. Leave empty until editorial approval.';
        if($group==='site' && $field==='brand_name' && $lang==='es')
            return 'The global master brand name is Wayfa Tours; edit it in the EN tab only.';
        if($group==='site' && in_array($field,['contact_email','contact_phone','instagram_url','facebook_url'],true))
            return 'Live source: JetEngine > Contact and Help Info. Empty means no verified contact detail configured.';
        if($group==='site' && in_array($field,['brand_logo','brand_favicon'],true))
            return 'Live source: Elementor Brand Kit, WordPress and JetEngine. Changing this updates all three.';
        if($group==='site' && in_array($field,['primary_cta_text','primary_cta_url'],true))
            return 'Live source: both primary CTA buttons in the active language Elementor header.';
        return '';
    }
    private static function jet(string $slug,string $field) {
        $arr=get_option($slug,[]);
        return is_array($arr)?($arr[$field]??''):'';
    }
    private static function kit(): array {
        $s=get_post_meta((int)get_option('elementor_active_kit'),'_elementor_page_settings',true);
        return is_array($s)?$s:[];
    }
    private static function doc_node(int $postId,string $nodeId): ?array {
        $nodes=json_decode((string)get_post_meta($postId,'_elementor_data',true),true);
        if(!is_array($nodes))return null;
        $walk=function($items)use(&$walk,$nodeId) {
            foreach((array)$items as $n){
                if(($n['id']??'')===$nodeId)return $n;
                if(isset($n['elements'])){$r=$walk($n['elements']);if($r!==null)return $r;}
            }
            return null;
        };
        return $walk($nodes);
    }
    private static function cta(string $lang): array {
        $node=self::doc_node(self::HEADER[$lang]??0,'4203ab4');
        $s=$node['settings']??[];
        $url=(string)($s['link']['url']??'');
        if($url!=='' && str_starts_with($url,'/'))$url=home_url($url);
        return ['text'=>(string)($s['text']??''),'url'=>$url];
    }
    public static function read(string $group,string $field,int $object=0,string $lang='en') {
        if(!Wayfa_Dynamic_Page_Options::scope())return null;
        $lang=in_array($lang,['en','es'],true)?$lang:'en';
        if($group==='site') {
            switch($field){
                case 'brand_name':return (string)get_option('blogname');
                case 'tagline':
                    if($lang==='es')return '';
                    return (string)self::jet('look-and-feel','mad4b_brand_tagline');
                case 'brand_logo':
                    return (int)(self::kit()['site_logo']['id']??get_theme_mod('custom_logo',0));
                case 'brand_favicon':return (int)get_option('site_icon',0);
                case 'primary_cta_text':return self::cta($lang)['text'];
                case 'primary_cta_url':return self::cta($lang)['url'];
                case 'contact_email':return (string)self::jet('contact-and-help-info','site_email');
                case 'contact_phone':return (string)self::jet('contact-and-help-info','site_whatsapp_num');
                case 'instagram_url':return (string)self::jet('contact-and-help-info','site_instagram_page_link');
                case 'facebook_url':return (string)self::jet('contact-and-help-info','site_facebook_page_link');
                case 'default_currency':return (string)get_option('woocommerce_currency','USD');
            }
        }
        if($group==='header_footer'){
            if($field==='header_template')return self::HEADER[$lang]??'';
            if($field==='newsletter_template') {
                $n=self::doc_node(self::HOME[$lang]??0,'13d1466');
                return (int)($n['settings']['template_id']??0);
            }
            if($field==='show_language_switcher'){
                $data=(string)get_post_meta(self::HEADER[$lang], '_elementor_data',true);
                return str_contains($data,'wpml-language-switcher')?'1':'0';
            }
        }
        if($group==='home' && $object && isset(self::HOME_WIDGETS[$field])){
            if(!in_array($object,self::HOME,true))return null;
            $n=self::doc_node($object,self::HOME_WIDGETS[$field]);
            return (int)($n['settings']['template_id']??0);
        }
        return null;
    }
    private static function set_jet(string $slug,array $changes): void {
        $old=get_option($slug,[]);
        if(!is_array($old))throw new \RuntimeException('Invalid JetEngine options: '.$slug);
        $new=array_replace($old,$changes);
        if($old!==$new)update_option($slug,$new,false);
    }
    private static function set_kit(array $changes): void {
        $id=(int)get_option('elementor_active_kit');
        if(!$id || get_post_type($id)!=='elementor_library')throw new \RuntimeException('Invalid active Elementor Kit');
        $s=self::kit();
        $new=array_replace($s,$changes);
        if($new!==$s)update_post_meta($id,'_elementor_page_settings',$new);
    }
    private static function media(int $id): array {
        $url=wp_get_attachment_url($id);
        if(!$id || get_post_type($id)!=='attachment' || !$url || !wp_attachment_is_image($id) || !file_exists((string)get_attached_file($id)))
            throw new \RuntimeException('Invalid local media image');
        return ['id'=>$id,'url'=>$url,'size'=>'full','source'=>'library'];
    }
    private static function set_widget(int $docId,string $nodeId,callable $mutator): void {
        $data=json_decode((string)get_post_meta($docId,'_elementor_data',true),true);
        if(!is_array($data) || get_post_status($docId)!=='publish')throw new \RuntimeException('Invalid Elementor document '.$docId);
        $count=0;
        $walk=function(&$items)use(&$walk,$nodeId,$mutator,&$count) {
            foreach($items as &$node){
                if(($node['id']??'')===$nodeId){$mutator($node);$count++;}
                if(isset($node['elements']) && is_array($node['elements']))$walk($node['elements']);
            }
        };
        $walk($data);
        if($count!==1)throw new \RuntimeException('Elementor target not unique: '.$docId.':'.$nodeId);
        update_post_meta($docId,'_elementor_data',wp_slash(wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)));
        if(!is_array(json_decode((string)get_post_meta($docId,'_elementor_data',true),true)))
            throw new \RuntimeException('Elementor readback failed: '.$docId);
    }
    private static function cta_write(string $lang,?string $label,?string $url): void {
        $id=self::HEADER[$lang];
        foreach(['4203ab4','c45dc14'] as $nodeId){
            self::set_widget($id,$nodeId,static function(&$node)use($label,$url) {
                if(($node['widgetType']??'')!=='button')throw new \RuntimeException('Expected header CTA button');
                $s=$node['settings']??[];
                if($label!==null)$s['text']=$label;
                if($url!==null){
                    $relative=wp_parse_url($url,PHP_URL_PATH);
                    $query=wp_parse_url($url,PHP_URL_QUERY);
                    $s['link']['url']=$relative.($query?'?'.$query:'');
                }
                $node['settings']=$s;
            });
        }
        self::refresh_css([$id]);
    }
    private static function refresh_css(array $docs): void {
        $cls='Elementor\\Core\\Files\\CSS\\Post';
        if(class_exists($cls))foreach(array_unique($docs) as $id){$css=$cls::create($id);$css->update();}
        $elementor='Elementor\\Plugin';
        if(class_exists($elementor))$elementor::instance()->files_manager->clear_cache();
    }
    public static function verify(string $group,string $field,$value,string $lang): ?\WP_Error {
        try {
            if($group==='site') {
                if(in_array($field,['brand_logo','brand_favicon'],true))self::media((int)$value);
                if($field==='brand_name' && (!is_string($value)||mb_strlen(trim($value))<2))throw new \RuntimeException('Brand name cannot be empty');
                if($field==='primary_cta_text' && (trim((string)$value)===''||mb_strlen((string)$value)>90))throw new \RuntimeException('CTA text must contain 1-90 characters');
                if($field==='primary_cta_url' && $value!==''){
                    $parts=wp_parse_url((string)$value);
                    if(($parts['scheme']??'')!=='https'||($parts['host']??'')!=='wayfatours.com')
                        throw new \RuntimeException('CTA must use a secure wayfatours.com URL');
                }
                if($field==='contact_email' && $value!=='' && !is_email($value))throw new \RuntimeException('Invalid email');
                if($field==='contact_phone' && $value!=='' && !preg_match('/^\\+?[0-9 ()-]{7,24}$/D',(string)$value))
                    throw new \RuntimeException('Invalid public phone number');
                if(in_array($field,['instagram_url','facebook_url'],true) && $value!==''){
                    $host=strtolower((string)wp_parse_url($value,PHP_URL_HOST));
                    $allowed=$field==='instagram_url'?['instagram.com','www.instagram.com']:['facebook.com','www.facebook.com','m.facebook.com'];
                    if(!in_array($host,$allowed,true)||wp_parse_url($value,PHP_URL_SCHEME)!=='https')
                        throw new \RuntimeException('Social URL must use the approved network HTTPS domain');
                }
            }
            if($group==='header_footer' && $field==='newsletter_template') {
                if(get_post_type((int)$value)!=='elementor_library'||get_post_status((int)$value)!=='publish')
                    throw new \RuntimeException('Invalid newsletter template');
                $langDetails=apply_filters('wpml_post_language_details',null,(int)$value);
                if(is_array($langDetails) && !empty($langDetails['language_code']) && $langDetails['language_code']!==$lang)
                    throw new \RuntimeException('Newsletter template language mismatch');
                if(!self::doc_node(self::HOME[$lang],'13d1466'))throw new \RuntimeException('Newsletter widget not found in home');
            }
        } catch(\Throwable $e){return new \WP_Error('wayfa_canonical_invalid',$e->getMessage());}
        return null;
    }
    public static function commit(string $group,string $lang,array $old,array $next): ?\WP_Error {
        if(!Wayfa_Dynamic_Page_Options::scope())return new \WP_Error('tenant_scope','Wrong site');
        $changes=[];
        foreach(Wayfa_Dynamic_Page_Options::definitions($group) as $field=>$spec){
            $key=!empty($spec[2])?$field.'__'.$lang:$field;
            if(self::is_readonly($group,$field,$lang))continue;
            if(!array_key_exists($key,$next))continue;
            $canonical=self::read($group,$field,0,$lang);
            if($canonical===null)continue;
            if((string)$canonical===(string)$next[$key])continue;
            $problem=self::verify($group,$field,$next[$key],$lang);
            if($problem)return $problem;
            $changes[$field]=$next[$key];
        }
        if(!$changes)return null;
        try {
            $kit=[];
            $jetLook=[];
            $jetContact=[];
            $ctaText=$changes['primary_cta_text']??null;
            $ctaUrl=$changes['primary_cta_url']??null;
            foreach($changes as $field=>$v){
                if($group==='site'){
                    switch($field){
                        case 'brand_name':
                            update_option('blogname',$v);
                            $kit['site_name']=$v;
                            $jetLook['mad4b_brand_name']=$v;
                            break;
                        case 'tagline':
                            update_option('blogdescription',$v);
                            $kit['site_description']=$v;
                            $jetLook['mad4b_brand_tagline']=$v;
                            break;
                        case 'brand_logo':
                            $image=self::media((int)$v);
                            $kit['site_logo']=$image;
                            set_theme_mod('custom_logo',(int)$v);
                            $jetLook['mad4b_brand_logo_media']=(int)$v;
                            $jetContact['site_icon_280x100_site_header']=(int)$v;
                            break;
                        case 'brand_favicon':
                            $kit['site_favicon']=self::media((int)$v);
                            update_option('site_icon',(int)$v);
                            $jetLook['mad4b_brand_favicon_media']=(int)$v;
                            $jetContact['site_icon_512x512']=(int)$v;
                            break;
                        case 'contact_email':
                            $jetContact['site_email']=$v;
                            $jetContact['site_email_link']=$v!==''?'mailto:'.$v:'';
                            break;
                        case 'contact_phone':
                            $jetContact['site_whatsapp_num']=$v;
                            $normalized=preg_replace('/[^+0-9]/','',(string)$v);
                            $jetContact['site_wa_tel_link']=$v!==''?'tel:'.$normalized:'';
                            break;
                        case 'instagram_url':$jetContact['site_instagram_page_link']=$v;break;
                        case 'facebook_url':$jetContact['site_facebook_page_link']=$v;break;
                    }
                } elseif($group==='header_footer' && $field==='newsletter_template') {
                    self::set_widget(self::HOME[$lang],'13d1466',static function(&$node)use($v){
                        if(($node['widgetType']??'')!=='template')throw new \RuntimeException('Expected Newsletter template widget');
                        $node['settings']['template_id']=(int)$v;
                    });
                    self::refresh_css([self::HOME[$lang]]);
                }
            }
            if($kit)self::set_kit($kit);
            if($jetLook){
                self::set_jet('look-and-feel',$jetLook);
                if(class_exists('MAD4B_Brand_Experience_Core') && method_exists('MAD4B_Brand_Experience_Core','sync_after_jet_save')){
                    $page=jet_engine()->options_pages->registered_pages['look-and-feel']??null;
                    if($page)MAD4B_Brand_Experience_Core::sync_after_jet_save($page);
                }
            }
            if($jetContact)self::set_jet('contact-and-help-info',$jetContact);
            if($ctaText!==null || $ctaUrl!==null)self::cta_write($lang,$ctaText,$ctaUrl);
            if($kit)self::refresh_css([self::HEADER['en'],self::HEADER['es']]);
        } catch(\Throwable $e) {
            error_log('[Wayfa Options Canonical Bridge] '.$e->getMessage());
            return new \WP_Error('wayfa_canonical_write_failed',$e->getMessage());
        }
        return null;
    }
    public static function sync_home(int $postId): void {
        if(!Wayfa_Dynamic_Page_Options::scope()||!in_array($postId,self::HOME,true)
            ||!current_user_can('edit_post',$postId)||!isset($_POST['wayfa_nonce_home'])
            ||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wayfa_nonce_home'])),'wayfa_post_home'))return;
        $raw=is_array($_POST['wayfa_home']??null)?$_POST['wayfa_home']:[];
        $changed=[];
        foreach(self::HOME_WIDGETS as $field=>$nodeId){
            if(!array_key_exists($field,$raw))continue;
            $spec=Wayfa_Dynamic_Page_Options::definitions('home')[$field];
            $id=Wayfa_Dynamic_Page_Options::sanitize_value($spec,$raw[$field]);
            if(!is_int($id)||$id<=0)continue;
            $existing=(int)self::read('home',$field,$postId,'en');
            if($existing===$id)continue;
            $targetLang=$postId===self::HOME['en']?'en':'es';
            $detail=apply_filters('wpml_post_language_details',null,$id);
            if(is_array($detail) && ($detail['language_code']??$targetLang)!==$targetLang)continue;
            try {
                self::set_widget($postId,$nodeId,static function(&$node)use($id){
                    if(($node['widgetType']??'')!=='template')throw new \RuntimeException('Expected template widget');
                    $node['settings']['template_id']=$id;
                });
                $changed[]=$field;
            } catch(\Throwable $e){error_log('[Wayfa Home Reconcile] '.$e->getMessage());}
        }
        if($changed)self::refresh_css([$postId]);
    }
    /**
     * Elementor's native site-logo tag can resolve to its placeholder on the ES
     * frontend even with a valid active-kit logo. Keep the ES header's native
     * image widget pointed to that kit's exact media attachment.
     * This watches the canonical Elementor Kit, not an independent static ID.
     */
    public static function kit_logo_updated($metaId,$postId,$metaKey,$metaValue): void {
        if($metaKey!=='_elementor_page_settings' || (int)$postId!==(int)get_option('elementor_active_kit')
            || !Wayfa_Dynamic_Page_Options::scope())return;
        $s=is_array($metaValue)?$metaValue:self::kit();
        $id=(int)($s['site_logo']['id']??0);
        if(!$id)return;
        try {
            $image=self::media($id);
            // Elementor Kit is the source of truth for brand imagery.
            if((int)get_theme_mod('custom_logo',0)!==$id)set_theme_mod('custom_logo',$id);
            if((int)self::jet('look-and-feel','mad4b_brand_logo_media')!==$id)
                self::set_jet('look-and-feel',['mad4b_brand_logo_media'=>$id]);
            if((int)self::jet('contact-and-help-info','site_icon_280x100_site_header')!==$id)
                self::set_jet('contact-and-help-info',['site_icon_280x100_site_header'=>$id]);
            $faviconId=(int)($s['site_favicon']['id']??0);
            if($faviconId && get_post_type($faviconId)==='attachment'){
                self::media($faviconId);
                if((int)get_option('site_icon',0)!==$faviconId)update_option('site_icon',$faviconId);
                if((int)self::jet('look-and-feel','mad4b_brand_favicon_media')!==$faviconId)
                    self::set_jet('look-and-feel',['mad4b_brand_favicon_media'=>$faviconId]);
                if((int)self::jet('contact-and-help-info','site_icon_512x512')!==$faviconId)
                    self::set_jet('contact-and-help-info',['site_icon_512x512'=>$faviconId]);
            }
            $node=self::doc_node(self::HEADER['es'],'d570071');
            if(!$node || ($node['widgetType']??'')!=='image')throw new \RuntimeException('Spanish logo widget absent');
            // Do not override a future intentionally reconfigured dynamic image widget.
            if(!empty($node['settings']['__dynamic__']['image']))return;
            if((int)($node['settings']['image']['id']??0)===$id
                && ($node['settings']['image']['url']??'')===$image['url'])return;
            self::set_widget(self::HEADER['es'],'d570071',static function(&$item)use($image) {
                $item['settings']['image']=$image;
            });
            self::refresh_css([self::HEADER['es']]);
        } catch(\Throwable $e) {
            error_log('[Wayfa Elementor Kit logo sync] '.$e->getMessage());
        }
    }
}
add_action('save_post',['Wayfa_Options_Source_Bridge','sync_home'],30,1);
add_action('updated_post_meta',['Wayfa_Options_Source_Bridge','kit_logo_updated'],40,4);
add_action('added_post_meta',['Wayfa_Options_Source_Bridge','kit_logo_updated'],40,4);
