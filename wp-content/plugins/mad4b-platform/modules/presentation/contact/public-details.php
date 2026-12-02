<?php
/** Read-only projection of the existing company-local JetEngine contact schema. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Contact_Details_V1 {
    private const FIELDS = ['address','phone','email','whatsapp','hours','map'];
    private static function scalar(array $options,string $key):string {
        $value=$options[$key]??'';
        return is_string($value)?trim($value):'';
    }
    private static function language():string {
        $lang=(string)apply_filters('wpml_current_language',null);
        if($lang==='')$lang=(string)apply_filters('wpml_default_language',null);
        if($lang===''&&function_exists('get_locale'))$lang=(string)strtok(get_locale(),'_-');
        return $lang;
    }
    private static function translate(string $value,string $key):string {
        if($value==='')return '';
        $translated=apply_filters('wpml_translate_single_string',$value,'MAD4B Contact Us',$key,self::language());
        return is_string($translated)&&trim($translated)!==''?$translated:$value;
    }
    private static function label(string $field,array $look):string {
        $labels=[
            'en'=>['Address','Phone','Email','WhatsApp','Office hours','View map'],
            'es'=>['Dirección','Teléfono','Correo electrónico','WhatsApp','Horario de oficina','Ver mapa'],
            'fr'=>['Adresse','Téléphone','E-mail','WhatsApp','Horaires','Voir la carte'],
            'de'=>['Adresse','Telefon','E-Mail','WhatsApp','Öffnungszeiten','Karte ansehen'],
            'it'=>['Indirizzo','Telefono','E-mail','WhatsApp','Orari','Vedi mappa'],
            'ar'=>['العنوان','الهاتف','البريد الإلكتروني','واتساب','ساعات العمل','عرض الخريطة'],
        ];
        $key='contact_page_'.$field.'_heading';
        $value=self::scalar($look,$key);
        $index=array_search($field,self::FIELDS,true);
        $fallback=($labels[self::language()]??$labels['en'])[$index];
        return sanitize_text_field($value!==''?self::translate($value,$key):$fallback);
    }
    private static function https_url(string $value):string {
        $parts=wp_parse_url($value);
        if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'
           ||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))return '';
        return esc_url_raw($value,['https']);
    }
    private static function rows():array {
        $contact=get_option('contact-and-help-info',[]);
        $look=get_option('look-and-feel',[]);
        $contact=is_array($contact)?$contact:[];
        $look=is_array($look)?$look:[];
        $address=sanitize_text_field(self::translate(self::scalar($contact,'site_location_address'),'site_location_address'));
        $email=sanitize_email(self::scalar($contact,'site_email'));
        if(!is_email($email))$email='';
        $phone=sanitize_text_field(self::scalar($contact,'site_whatsapp_num'));
        $digits=preg_replace('/[^0-9]/','',$phone);
        if(!preg_match('/^\+?[1-9][0-9\s().-]{6,24}$/D',$phone)
          ||strlen($digits)<8||strlen($digits)>15){$phone='';$digits='';}
        $map=self::https_url(self::scalar($contact,'site_location_address_link'));
        $hours=sanitize_text_field(self::translate(self::scalar($look,'contact_page_office_hours'),'contact_page_office_hours'));
        $rows=[
            'address'=>[$address,$map],
            'phone'=>[$phone,$phone!==''?'tel:'.(str_starts_with($phone,'+')?'+':'').$digits:''],
            'email'=>[$email,$email!==''?'mailto:'.$email:''],
            'whatsapp'=>[$phone,$digits!==''?'https://wa.me/'.$digits:''],
            'hours'=>[$hours,''],
            'map'=>[$map!==''?self::label('map',$look):'',$map],
        ];
        $out=[];
        foreach($rows as $field=>[$value,$url])
            if($value!=='')$out[$field]=['label'=>self::label($field,$look),'value'=>$value,'url'=>$url];
        return $out;
    }
    /** Diagnostics reveal only field readiness, never recipient or contact values. */
    public static function readiness():array {
        $rows=self::rows();$fields=[];
        foreach(self::FIELDS as $field)$fields[$field]=isset($rows[$field]);
        return ['contract'=>'mad4b.contact-public-details.v1','source'=>'contact-and-help-info + look-and-feel',
            'fields'=>$fields,'configured_count'=>count($rows),'read_only'=>true];
    }
    public static function render():string {
        $out='';
        // Keep the original verified runtime as the preferred renderer if present.
        if(is_callable(['MAD4B_Contact_Page_Dynamic','field'])){
            foreach(self::FIELDS as $field)$out.=MAD4B_Contact_Page_Dynamic::field(['field'=>$field]);
        }else{
            foreach(self::rows() as $field=>$row){
                $value=esc_html($row['value']);
                $url=esc_url($row['url']);
                if($url!=='')$value='<a href="'.$url.'">'.$value.'</a>';
                $out.='<div class="mad4b-contact-field mad4b-contact-field--'.esc_attr($field).'"><span class="mad4b-contact-field-label">'.esc_html($row['label']).'</span><span class="mad4b-contact-field-value">'.$value.'</span></div>';
            }
        }
        return $out!==''?'<div class="mad4b-company-contact-details">'.$out.'</div>':'';
    }
    public static function register():void {
        if(!shortcode_exists('mad4b_contact_details'))add_shortcode('mad4b_contact_details',[__CLASS__,'render']);
    }
}
add_action('init',[MAD4B_Native_Contact_Details_V1::class,'register'],40);
