<?php
/** Localized photo attribution and ALT text for licensed category illustrations. */
defined('ABSPATH') || exit;
final class MAD4B_Transport_Media_Credits_V1 {
    private const OPTION='mad4b_transport_public_photo_credits_v1';
    private const LABELS=array(
        'en'=>array('aria'=>'Transport image credits','title'=>'Transport photo sources and licenses',
            'notice'=>'Photos illustrate transport categories, not a guaranteed vehicle or train.',
            'change'=>'Resized for the web'),
        'ar'=>array('aria'=>'حقوق صور وسائل النقل','title'=>'مصادر وترخيص صور النقل',
            'notice'=>'الصور توضيحية لفئات النقل وليست ضمانًا لمركبة أو قطار بعينه.',
            'change'=>'تم تصغير الصورة للويب'),
        'es'=>array('aria'=>'Créditos de imágenes de transporte','title'=>'Fuentes y licencias de las fotos de transporte',
            'notice'=>'Las fotos ilustran categorías de transporte; no garantizan un vehículo o tren específico.',
            'change'=>'Imagen redimensionada para la web'),
        'fr'=>array('aria'=>'Crédits des images de transport','title'=>'Sources et licences des photos de transport',
            'notice'=>'Ces photos illustrent des catégories de transport, sans garantir un véhicule ou train précis.',
            'change'=>'Image redimensionnée pour le Web'),
        'de'=>array('aria'=>'Bildnachweise zum Transport','title'=>'Quellen und Lizenzen der Transportfotos',
            'notice'=>'Die Fotos illustrieren Transportkategorien und garantieren kein bestimmtes Fahrzeug oder Zug.',
            'change'=>'Bild für das Web verkleinert'),
        'it'=>array('aria'=>'Crediti delle immagini di trasporto','title'=>'Fonti e licenze delle foto dei trasporti',
            'notice'=>'Le foto illustrano categorie di trasporto, non garantiscono un veicolo o treno specifico.',
            'change'=>'Immagine ridimensionata per il Web'));
    private static function lang(): string {
        $l=(string)apply_filters('wpml_current_language',null);
        return isset(self::LABELS[$l])?$l:'en';
    }
    public static function notice(string $lang): string { return (self::LABELS[$lang]??self::LABELS['en'])['notice']; }
    public static function alt(array $attrs, $attachment): array {
        if (!is_object($attachment) || empty($attachment->ID)) return $attrs;
        $lang=self::lang();
        $localized=(string)get_post_meta((int)$attachment->ID,
            '_mad4b_transport_media_alt_'.$lang,true);
        if ($localized!=='') $attrs['alt']=$localized;
        return $attrs;
    }
    // Bridge only previously published legacy rights to the canonical CCT.
    // Future independent media rights producers use the registry directly.
    public static function reconcile(): array {
        $result=['registered'=>0,'existing'=>0,'pending'=>0];
        $items=get_option(self::OPTION,[]);
        if (!is_array($items)) return $result;
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['source']) || empty($item['author']) ||
                empty($item['label']) || ($item['license']??'')!=='CC BY-SA 4.0') {
                $result['pending']++; continue;
            }
            if (!class_exists('MAD4B_Media_Attribution_Registry_V1')) {
                $result['pending']++; continue;
            }
            $source=(string)$item['source'];
            $key='transport_'.hash('sha256',rawurldecode($source));
            $ids=get_posts(['post_type'=>'attachment','post_status'=>'inherit','fields'=>'ids',
                'posts_per_page'=>-1,'suppress_filters'=>true,
                'meta_key'=>'_mad4b_transport_media_source','meta_value'=>$source]);
            $ids=array_values(array_filter($ids,static function($id)use($item){
                return get_post_meta($id,'_mad4b_transport_media_creator',true)===$item['author']
                    && get_post_meta($id,'_mad4b_transport_media_license',true)===$item['license']
                    && get_post_meta($id,'_mad4b_transport_media_review_status',true)==='approved_category_illustration_not_supplier_asset';
            }));
            if (count($ids)!==1) {$result['pending']++;continue;}
            $id=(int)$ids[0];
            global $wpdb;
            $table=$wpdb->prefix.'jet_cct_media_rights';
            $matches=$wpdb->get_results($wpdb->prepare("SELECT credit_key,author,source_url,license_label,cct_status,attachment_id FROM {$table} WHERE attachment_id=%d OR source_url=%s",$id,$source),ARRAY_A);
            if (!is_array($matches) || $wpdb->last_error!=='') {$result['pending']++;continue;}
            if ($matches) {
                if(count($matches)===1 && $matches[0]['cct_status']==='publish' &&
                    $matches[0]['author']===$item['author'] && $matches[0]['source_url']===$source &&
                    $matches[0]['license_label']===$item['license'] && (int)$matches[0]['attachment_id']===$id) {
                    $result['existing']++;continue;
                }
                $result['pending']++;continue;
            }
            $saved=MAD4B_Media_Attribution_Registry_V1::upsert_credit($key,[
                'subject'=>$item['label'],'author'=>$item['author'],'source_url'=>$source,
                'license_url'=>'https://creativecommons.org/licenses/by-sa/4.0/',
                'license_label'=>$item['license'],'attachment_id'=>$id]);
            $result[$saved?'registered':'pending']++;
        }
        return $result;
    }
    // Preserve existing published attribution if a legacy record has not yet
    // reconciled. This fallback is page-only and is never a footer renderer.
    public static function credits(): string {
        if (is_admin()) return '';
        $items=get_option(self::OPTION,[]);
        if (!is_array($items)) return '';
        $locale=self::LABELS[self::lang()];
        $rows='';
        foreach ($items as $item) {
            if (!is_array($item)||($item['license']??'')!=='CC BY-SA 4.0'
                || empty($item['source']) || empty($item['author'])) continue;
            global $wpdb;
            $table=$wpdb->prefix.'jet_cct_media_rights';
            $found=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE cct_status='publish' AND source_url=%s AND author=%s AND license_label=%s",$item['source'],$item['author'],$item['license']));
            if ((int)$found>0) continue;
            $rows.='<li>'.esc_html((string)($item['label']??'')).' — '.
                esc_html((string)$item['author']).' · <a rel="license noopener noreferrer" href="'.
                esc_url((string)$item['source']).'">Wikimedia Commons</a> · '.
                '<a rel="license noopener noreferrer" href="https://creativecommons.org/licenses/by-sa/4.0/">CC BY-SA 4.0</a> · '.esc_html($locale['change']).'</li>';
        }
        return $rows===''?'':'<section class="mad4b-transport-photo-credits" aria-label="'.esc_attr($locale['aria']).'"><h2>'.esc_html($locale['title']).'</h2><p>'.esc_html($locale['notice']).'</p><ul>'.$rows.'</ul></section>';
    }
    public static function changed(): void {
        self::reconcile();
        if (class_exists('MAD4B_Media_Attribution_Registry_V1'))
            MAD4B_Media_Attribution_Registry_V1::invalidate_public_pages();
    }
}
add_filter('wp_get_attachment_image_attributes',
    array('MAD4B_Transport_Media_Credits_V1','alt'),10,2);
// Only the canonical rights page owns display. Legacy data is bridged at write time.
add_filter('mad4b/media_attribution/legacy_sections',static function($sections) {
    $section=MAD4B_Transport_Media_Credits_V1::credits();
    if ($section!=='') $sections[]=$section;
    return $sections;
});
add_action('update_option_mad4b_transport_public_photo_credits_v1',['MAD4B_Transport_Media_Credits_V1','changed'],10,0);
add_action('add_option_mad4b_transport_public_photo_credits_v1',['MAD4B_Transport_Media_Credits_V1','changed'],10,0);
