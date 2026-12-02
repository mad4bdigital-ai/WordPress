<?php
/** Native Elementor brand values; no global styles, settings writes or commercial execution. */
defined('ABSPATH') || exit;
function company_brand_presentation_context(): array {
    if (!function_exists('company_brand_context')) return [];
    $context=company_brand_context();
    return is_array($context) ? $context : [];
}
add_action('elementor/dynamic_tags/register',static function($manager): void {
    if(!class_exists('\Elementor\Core\DynamicTags\Data_Tag'))return;
    $manager->register_group('company_brand',['title'=>'Company Brand']);
    if(!class_exists('Company_Brand_Text_Tag',false)) {
        class Company_Brand_Text_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
            public function get_name(){return 'company-brand-text';}
            public function get_title(){return 'Company Brand · Identity';}
            public function get_group(){return 'company_brand';}
            public function get_categories(){return ['text'];}
            protected function register_controls(){
                $this->add_control('field',['label'=>'Identity field','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'name','options'=>['name'=>'Brand name','profile'=>'Profile','palette'=>'Palette','revision'=>'Identity revision']]);
            }
            public function get_value(array $options=[]){
                $key=(string)($this->get_settings('field')?:'name');
                if(!in_array($key,['name','profile','palette','revision'],true))return '';
                return sanitize_text_field((string)(company_brand_presentation_context()[$key]??''));
            }
        }
        class Company_Brand_Color_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
            public function get_name(){return 'company-brand-color';}
            public function get_title(){return 'Company Brand · Color';}
            public function get_group(){return 'company_brand';}
            public function get_categories(){return ['color','text'];}
            protected function register_controls(){
                $this->add_control('role',['label'=>'Color role','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'primary','options'=>['primary'=>'Primary','secondary'=>'Secondary','accent'=>'Accent','text'=>'Text','muted'=>'Muted','surface'=>'Surface','border'=>'Border','focus'=>'Focus']]);
            }
            public function get_value(array $options=[]){
                $role=(string)($this->get_settings('role')?:'primary');
                if(!in_array($role,['primary','secondary','accent','text','muted','surface','border','focus'],true))return '';
                $color=company_brand_presentation_context()['colors'][$role]??'';
                return is_string($color)&&preg_match('/^#[a-f0-9]{6}$/iD',$color)?$color:'';
            }
        }
        class Company_Brand_Media_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
            public function get_name(){return 'company-brand-media';}
            public function get_title(){return 'Company Brand · Artwork';}
            public function get_group(){return 'company_brand';}
            public function get_categories(){return ['image'];}
            protected function register_controls(){
                $this->add_control('role',['label'=>'Artwork role','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'logo_default','options'=>['logo_default'=>'Default logo','logo_inverse'=>'Logo on dark','logo_compact'=>'Compact logo','logo_mobile'=>'Mobile logo','favicon'=>'Site icon','pattern'=>'Decorative pattern']]);
            }
            public function get_value(array $options=[]){
                $role=(string)($this->get_settings('role')?:'logo_default');
                if(!in_array($role,['logo_default','logo_inverse','logo_compact','logo_mobile','favicon','pattern'],true))return ['id'=>0,'url'=>''];
                $context=company_brand_presentation_context();
                return ['id'=>absint($context['media_ids'][$role]??0),'url'=>esc_url_raw((string)($context['media'][$role]??''))];
            }
        }
        class Company_Brand_URL_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
            public function get_name(){return 'company-brand-media-url';}
            public function get_title(){return 'Company Brand · Artwork URL';}
            public function get_group(){return 'company_brand';}
            public function get_categories(){return ['url'];}
            protected function register_controls(){
                $this->add_control('role',['label'=>'Artwork role','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'logo_default','options'=>['logo_default'=>'Default logo','logo_inverse'=>'Logo on dark','logo_compact'=>'Compact logo','logo_mobile'=>'Mobile logo','favicon'=>'Site icon','pattern'=>'Decorative pattern']]);
            }
            public function get_value(array $options=[]){
                $role=(string)($this->get_settings('role')?:'logo_default');
                if(!in_array($role,['logo_default','logo_inverse','logo_compact','logo_mobile','favicon','pattern'],true))return '';
                return esc_url_raw((string)(company_brand_presentation_context()['media'][$role]??''));
            }
        }
    }
    $manager->register(new Company_Brand_Text_Tag());
    $manager->register(new Company_Brand_Color_Tag());
    $manager->register(new Company_Brand_Media_Tag());
    $manager->register(new Company_Brand_URL_Tag());
},70);
