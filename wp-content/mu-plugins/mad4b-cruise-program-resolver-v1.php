<?php
/**
 * Plugin Name: MAD4B Cruise Program Context V1
 * Description: Site-neutral, read-only authority resolver for reusable Nile cruise Programs taxonomy, tour links and rate assignments.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Cruise_Program_Context_V1', false)) {
final class MAD4B_Cruise_Program_Context_V1 {
    public const TAX='programs';
    public const CONTRACT='mad4b.cruise-program-context.v1';
    public const RATE_KEY='related_program_term_id';
    public const TOUR_KEY='related_tour_id';

    /** A published WPML family has one effective content context, even if EN is unpublished. */
    public static function family(int $tour):array {
        if($tour<=0 || get_post_type($tour)!=='tours-and-activities')return [];
        $trid=apply_filters('wpml_element_trid',null,$tour,'post_tours-and-activities');
        $items=$trid?apply_filters('wpml_get_element_translations',[],$trid,'post_tours-and-activities'):[];
        $out=[];
        foreach((array)$items as $lang=>$item){
            $id=(int)($item->element_id??0);
            if($id && get_post_type($id)==='tours-and-activities'
                   && get_post_status($id)==='publish')$out[(string)$lang]=$id;
        }
        if(!$out && get_post_status($tour)==='publish'){
            $out[(string)apply_filters('wpml_current_language','en')]=$tour;
        }
        ksort($out,SORT_STRING);
        return $out;
    }
    public static function canonical(int $tour):int {
        $list=self::family($tour);
        $primary=(string)apply_filters('wpml_default_language','en');
        return (int)($list[$primary]??($list?min(array_values($list)):0));
    }
    private static function canonical_term(int $id):int {
        if(!$id)return 0;
        $t=get_term($id,self::TAX);
        if(!$t instanceof WP_Term)return 0;
        $default=(string)apply_filters('wpml_default_language','en');
        $translated=(int)apply_filters('wpml_object_id',$id,self::TAX,false,$default);
        $candidate=$translated?:$id;
        $v=get_term($candidate,self::TAX);
        return $v instanceof WP_Term?(int)$v->term_id:0;
    }
    public static function program(int $term_id):?array {
        $id=self::canonical_term($term_id);
        $term=$id?get_term($id,self::TAX):null;
        if(!$term instanceof WP_Term)return null;
        $parser=class_exists('MAD4B_Cruise_Program_Composer_V1',false)
            ? MAD4B_Cruise_Program_Composer_V1::day_rows($id)
            : ['days'=>[],'warnings'=>['composer_unavailable']];
        $days=$parser['days'];
        $description=trim(wp_strip_all_tags((string)get_term_meta($id,'program_description',true)));
        $template=(string)get_term_meta($id,'template_shortcode',true);
        $composition=class_exists('MAD4B_Cruise_Program_Composer_V1',false)
            ? MAD4B_Cruise_Program_Composer_V1::definition($id):null;
        if(!$days&&$description===''&&$template===''&&!$composition)return null;
        $status=$composition ? (($composition['status']??'')==='ready'
            ? 'combined_route_variant_required':'combined_component_incomplete')
            : ($days?'day_by_day':($description!==''?'summary_only':'template_only'));
        return ['id'=>$id,'slug'=>$term->slug,'label'=>$term->name,
            'parent_id'=>(int)$term->parent,'days'=>$days,
            'day_count'=>count($days),'expected_days'=>$composition['expected_days']??count($days),
            'has_presentation_template'=>$template!=='',
            'has_description'=>$description!=='','itinerary_status'=>$status,
            'composition'=>$composition,'warnings'=>$parser['warnings']];
    }
    public static function catalog():array {
        // Discover the existing hierarchy by slug, not tenant-local IDs.
        $root=get_terms(['taxonomy'=>self::TAX,'slug'=>'egypt-nile-cruises',
            'hide_empty'=>false,'parent'=>0,'number'=>2]);
        if(is_wp_error($root)||!$root)return [];
        $parent=(int)$root[0]->term_id;
        $terms=get_terms(['taxonomy'=>self::TAX,'parent'=>$parent,
            'hide_empty'=>false,'orderby'=>'name','order'=>'ASC','number'=>20]);
        $result=[];
        if(is_wp_error($terms))return [];
        foreach($terms as $term){
            $program=self::program((int)$term->term_id);
            if(!$program||$program['parent_id']!==$parent)continue;
            $result[$program['id']]=$program;
        }
        ksort($result,SORT_NUMERIC);
        return array_values($result);
    }
    private static function linked_ids(int $tour):array {
        $out=[];
        foreach(array_values(self::family($tour)) as $id){
            $wp=wp_get_object_terms($id,self::TAX,['fields'=>'ids']);
            if(!is_wp_error($wp))foreach((array)$wp as $value){
                $canon=self::canonical_term((int)$value);
                if($canon && self::program($canon))$out[$canon]=true;
            }
            $raw=get_post_meta($id,'related_program_terms',true);
            if(is_string($raw))$raw=maybe_unserialize($raw);
            foreach((array)$raw as $v){
                $ref=is_array($v)?($v['term_id']??$v['value']??0):$v;
                $canon=self::canonical_term(absint($ref));
                if($canon && self::program($canon))$out[$canon]=true;
            }
        }
        $ids=array_map('intval',array_keys($out));sort($ids,SORT_NUMERIC);
        return $ids;
    }
    public static function is_cruise(int $tour):array {
        $family=self::family($tour);if(!$family)return ['yes'=>false,'proof'=>'invalid_tour'];
        foreach(array_values($family) as $id){
            if((string)get_post_meta($id,'tour_mode',true)==='cruise_tour')
                return ['yes'=>true,'proof'=>'tour_mode'];
            $taxes=['tour-types_jet','tour-types','tour_type'];
            foreach($taxes as $tax){
                if(!taxonomy_exists($tax))continue;
                $terms=wp_get_object_terms($id,$tax,['fields'=>'slugs']);
                if(!is_wp_error($terms) && array_intersect((array)$terms,
                    ['nile-cruises','deluxe-nile-cruises','ultra-deluxe-nile-cruises','standard-nile-cruises']))
                    return ['yes'=>true,'proof'=>'tour_type_taxonomy'];
            }
        }
        if(self::linked_ids($tour))return ['yes'=>true,'proof'=>'assigned_programs'];
        // Imported vessels can have an obsolete generic tour_mode and no EN
        // source post. Multiple translations explicitly describing a vessel
        // are discovery evidence, NEVER authority to activate commerce.
        $vessel=0;
        foreach(array_values($family) as $id){
            $title=remove_accents(mb_strtolower(html_entity_decode(get_the_title($id),ENT_QUOTES|ENT_HTML5,'UTF-8'),'UTF-8'));
            $strong=(bool)preg_match('/(?:croisiere sur le nil a bord de|nilkreuzfahrt|^crociera sul nilo\b|^crucero por el nilo\b|^ms\s+.+nile cruise\b|^m\/s\s+.+nile cruise\b)/u',$title);
            if($strong && !get_post_meta($id,'itinerary_item',true))$vessel++;
        }
        if($vessel>=2)return ['yes'=>true,'proof'=>'legacy_vessel_titles_review_only'];
        return ['yes'=>false,'proof'=>'not_cruise'];
    }
    /** No selected Program without an explicit rate FK or one explicitly linked Tour Program. */
    public static function resolve(int $tour,int $rate_id=0):array {
        $family=self::family($tour);$canonical=self::canonical($tour);
        $cruise=self::is_cruise($tour);
        $empty=['contract'=>self::CONTRACT,'tour_id'=>$tour,'canonical_tour_id'=>$canonical,
            'cruise'=>$cruise['yes'],'cruise_evidence'=>$cruise['proof'],
            'family_language_codes'=>array_keys($family),'linked_program_ids'=>[],
            'catalog_programs'=>[],'candidate_source'=>'none','selected_program_id'=>0,
            'selected_by'=>'none','selection_status'=>'not_cruise','rate_id'=>0,
            'program_day_count'=>0,'itinerary_status'=>'none',
            'route_variant'=>'','route_variant_status'=>'not_applicable',
            'route_variant_source'=>'none','commercial_authority'=>false];
        if(!$cruise['yes'])return $empty;
        $catalog=self::catalog();$indexed=[];
        foreach($catalog as $row)$indexed[(int)$row['id']]=$row;
        $explicit=self::linked_ids($tour);
        $chosen=0;$chosen_by='none';$rate_valid=false;
        $route='';$route_source='none';
        if($rate_id>0&&get_post_type($rate_id)==='tour-rates'
          && get_post_status($rate_id)==='publish'){
            $linked=absint(get_post_meta($rate_id,self::TOUR_KEY,true));
            if($linked && in_array($linked,array_values($family),true)){
                $rate_valid=true;
                $raw=absint(get_post_meta($rate_id,self::RATE_KEY,true));
                $linked_term=self::canonical_term($raw);
                if($linked_term && isset($indexed[$linked_term])){
                    $chosen=$linked_term;$chosen_by='rate_explicit';
                }
                $possible=sanitize_key((string)get_post_meta($rate_id,'mad4b_cruise_route_variant_v1',true));
                if($possible!==''){$route=$possible;$route_source='rate_meta';}
            }
        }
        if(!$chosen && count($explicit)===1){
            $possible=(int)$explicit[0];
            if(isset($indexed[$possible])){$chosen=$possible;$chosen_by='tour_explicit_unique';}
        }
        $status=$chosen?'selected':($explicit?'tour_program_choice_required':'catalog_only_unassigned');
        $selected=$chosen?($indexed[$chosen]??null):null;
        $route_status='not_applicable';$days=[];$expected=0;
        if($selected){
            $days=$selected['days']??[];
            $expected=(int)($selected['expected_days']??count($days));
            if(!empty($selected['composition'])){
                $result=MAD4B_Cruise_Program_Composer_V1::compose($chosen,$route);
                $route_status=$result['status'];
                $days=$result['days']??[];
            }
        }
        return array_merge($empty,[
            'linked_program_ids'=>$explicit,
            'catalog_programs'=>array_values(array_map(static function($p){
                unset($p['days']);return $p;
            },$catalog)),
            'candidate_source'=>$explicit?'tour_explicit_links':'nile_cruise_catalog_candidates',
            'selected_program_id'=>$chosen,'selected_by'=>$chosen_by,
            'selection_status'=>$status,
            'rate_id'=>$rate_valid?$rate_id:0,
            'rate_reference_valid'=>$rate_valid,
            'program_day_count'=>count($days),
            'program_expected_day_count'=>$expected,
            'itinerary_status'=>$selected['itinerary_status']??'not_selected',
            'route_variant'=>$route,'route_variant_status'=>$route_status,
            'route_variant_source'=>$route_source,
            'requires_supplier_confirmation'=>(bool)!empty($selected['composition']),
            'commercial_authority'=>false,
            'days'=>$days,
        ]);
    }
    public static function cli($args,$assoc):void {
        $command=$args[0]??'context';
        if($command==='catalog')$result=self::catalog();
        elseif($command==='context')$result=self::resolve(absint($args[1]??0),absint($assoc['rate']??0));
        elseif($command==='preview'){
            $term=absint($args[1]??0);
            $variant=sanitize_key((string)($assoc['variant']??''));
            $result=MAD4B_Cruise_Program_Composer_V1::compose($term,$variant);
        }
        else WP_CLI::error('Supported: catalog | context TOUR_ID [--rate=RATE_ID] | preview TERM_ID [--variant=VARIANT]');
        WP_CLI::line(wp_json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
}
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b cruise-program',[MAD4B_Cruise_Program_Context_V1::class,'cli']);
}
