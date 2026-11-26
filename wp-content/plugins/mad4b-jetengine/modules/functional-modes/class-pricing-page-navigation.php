<?php
defined('ABSPATH') || exit;
/** Read-only navigation and field observation for the existing native pricing page.
 * The original Access class remains the owner of permissions, route and saves.
 */
final class MAD4B_Pricing_Page_Navigation_V1 {
    public static function source_slug(): string {
        return MAD4B_JetEngine_Pricing_Controls_Access_V1::SOURCE_SLUG;
    }
    public static function public_slug(): string {
        return MAD4B_JetEngine_Pricing_Controls_Access_V1::PUBLIC_ALIAS;
    }
    public static function matches(string $slug): bool {
        return in_array($slug,[self::source_slug(),self::public_slug()],true);
    }
    /** Never instantiate a factory, replay filters or read option values. */
    public static function native_fields(): ?array {
        if(!function_exists('jet_engine'))return null;
        $pages=jet_engine()->options_pages->registered_pages??null;
        $slug=self::source_slug();
        $factory=is_array($pages)?($pages[$slug]??null):null;
        if(!($factory instanceof Jet_Engine_Options_Page_Factory)
            ||$factory->slug!==$slug||($factory->page['slug']??null)!==$slug
            ||!is_array($factory->meta_box??null))return null;
        $names=[];
        foreach($factory->meta_box as $field){
            if(!is_array($field))return null;
            $name=$field['name']??'';
            if($name==='')continue;
            if(!is_string($name)||isset($names[$name]))return null;
            $names[$name]=true;
        }
        foreach(['pricing_engine_enabled','tax_percent','service_fee_percent'] as $name)
            if(!isset($names[$name]))return null;
        return $factory->meta_box;
    }
    public static function url(): ?string {
        if(!MAD4B_JetEngine_Pricing_Controls_Access_V1::authorized()
            ||self::native_fields()===null)return null;
        global $menu,$submenu;
        $slug=self::source_slug();
        $can=static function($row)use($slug):bool {
            return ($row[2]??null)===$slug && !empty($row[1])
                && current_user_can((string)$row[1]);
        };
        foreach((array)$menu as $row)if($can($row))
            return MAD4B_JetEngine_Pricing_Controls_Access_V1::canonical_url();
        foreach((array)$submenu as $items)foreach((array)$items as $row)if($can($row))
            return MAD4B_JetEngine_Pricing_Controls_Access_V1::canonical_url();
        return null;
    }
}
