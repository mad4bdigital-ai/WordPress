<?php
/**
 * Plugin Name: MAD4B Itinerary Transport — Shared Destination Query
 * Description: Context-scoped JetEngine itinerary destination and transportation options. Suggestions only; no saved content, pricing, or booking mutation.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Itinerary_Transport_Shared_Query_V1', false)) {
final class MAD4B_Itinerary_Transport_Shared_Query_V1 {
    public const CONTRACT = 'mad4b.itinerary.transport-shared-destination-query.v1';
    private const F = 'MAD4B_Itinerary_Transport_Bridge_V1';
    private static array $canonical = [];
    private static array $cached = [];

    private static function english(int $term): int {
        if ($term < 1) return 0;
        if (isset(self::$canonical[$term])) return self::$canonical[$term];
        $t = get_term($term, 'destinations');
        if (!($t instanceof WP_Term)) return self::$canonical[$term] = 0;
        $mapped = (int) apply_filters('wpml_object_id', $term, 'destinations', true, 'en');
        $m = $mapped ? get_term($mapped, 'destinations') : null;
        return self::$canonical[$term] = (($m instanceof WP_Term) ? (int) $m->term_id : $term);
    }
    private static function concrete(int $term): bool {
        if (class_exists('MAD4B_Extras_Policy_Profiles_V1', false)) {
            return MAD4B_Extras_Policy_Profiles_V1::is_concrete_itinerary_destination($term);
        }
        $term = self::english($term);
        $t = $term ? get_term($term, 'destinations') : null;
        if (!($t instanceof WP_Term)) return false;
        $dt = strtolower(trim((string) get_term_meta($term, 'destination_type', true)));
        if (in_array($dt, ['continent', 'country'], true)) return false;
        return ($t->parent > 0 && count(get_ancestors($term, 'destinations', 'taxonomy')) >= 2);
    }
    private static function termIds($raw): array {
        if (is_string($raw)) {
            $un = maybe_unserialize($raw);
            if ($un !== $raw) $raw = $un;
            else {
                $json = json_decode($raw, true);
                $raw = is_array($json) ? $json : preg_split('/[,|]/', $raw);
            }
        }
        if (!is_array($raw)) $raw = [$raw];
        $out = [];
        foreach ($raw as $value) {
            if (is_array($value) && isset($value['term_id'])) $value = $value['term_id'];
            if (is_object($value) && isset($value->term_id)) $value = $value->term_id;
            if (!is_scalar($value) || !ctype_digit((string)$value)) continue;
            $id = self::english((int)$value);
            if (self::concrete($id)) $out[$id] = $id;
        }
        return array_values($out);
    }
    private static function language(int $tour): string {
        $details = apply_filters('wpml_post_language_details', null, $tour);
        return is_array($details) && is_string($details['language_code'] ?? null)
            ? sanitize_key($details['language_code']) : 'en';
    }
    private static function sourceRows(int $tour, string $type): array {
        $rows = $type === 'programs'
            ? get_term_meta($tour, 'program_itinerary', true)
            : get_post_meta($tour, 'itinerary_item', true);
        return is_array($rows) ? $rows : [];
    }
    private static function scope(int $tour, array &$ids, array &$selected): void {
        if ($tour <= 0 || get_post_type($tour) !== 'tours-and-activities') return;
        $posts = [$tour];
        $original = (int) apply_filters('wpml_object_id', $tour, 'tours-and-activities', false, 'en');
        if ($original && $original !== $tour && get_post_type($original)==='tours-and-activities') $posts[] = $original;
        foreach ($posts as $post) {
            $terms = wp_get_object_terms($post, 'destinations', ['fields' => 'ids']);
            if (!is_wp_error($terms)) foreach (self::termIds($terms) as $id) $ids[$id] = $id;
            foreach (self::sourceRows($post,'tours-and-activities') as $row) {
                if (!is_array($row)) continue;
                foreach (['mad4b_transport_from_term_v1','mad4b_transport_to_term_v1'] as $name) {
                    foreach (self::termIds($row[$name] ?? []) as $id) $ids[$id] = $id;
                }
                foreach (self::selectedIds($row['mad4b_transport_sources_v1'] ?? []) as $id) $selected[$id] = $id;
            }
        }
    }
    private static function selectedIds($v): array {
        if (is_string($v)) {
            $json = json_decode($v, true);
            $v = is_array($json) ? $json : preg_split('/[,|]/',$v);
        }
        if (!is_array($v)) $v = [$v];
        $result = [];
        foreach ($v as $id) if (is_scalar($id) && ctype_digit((string)$id) &&
            (int)$id > 0 && get_post_type((int)$id)==='transportations') $result[(int)$id]=(int)$id;
        return array_values($result);
    }
    public static function contextForTour(int $tour): array {
        $terms = []; $selected = [];
        self::scope($tour,$terms,$selected);
        return ['editor'=>'tour','tour_id'=>$tour,'term_ids'=>array_values($terms),
            'selected_transport_ids'=>array_values($selected),'language'=>self::language($tour),
            'shared_scope_known'=>(bool)$terms,'price_changes'=>false];
    }
    public static function contextForProgram(int $term): array {
        $object = get_term($term, 'programs');
        if (!($object instanceof WP_Term)) return ['editor'=>'program','term_ids'=>[],'selected_transport_ids'=>[],
            'language'=>'en','shared_scope_known'=>false];
        $tours=get_objects_in_term($term,'programs');
        if (is_wp_error($tours)) $tours=[];
        $ids=[];$selected=[];$owners=0;
        foreach (array_slice((array)$tours,0,100) as $tour) {
            if (get_post_type((int)$tour)!=='tours-and-activities') continue;
            $owners++;
            self::scope((int)$tour,$ids,$selected);
        }
        foreach (self::sourceRows($term,'programs') as $row) {
            if (!is_array($row)) continue;
            foreach (['mad4b_transport_from_term_v1','mad4b_transport_to_term_v1'] as $name)
                foreach (self::termIds($row[$name]??[]) as $id) $ids[$id]=$id;
            foreach (self::selectedIds($row['mad4b_transport_sources_v1']??[]) as $id) $selected[$id]=$id;
        }
        $code=apply_filters('wpml_element_language_code',null,
            ['element_id'=>$term,'element_type'=>'tax_programs']);
        $lang=is_string($code)?sanitize_key($code):'en';
        return ['editor'=>'program','program_id'=>$term,'related_tour_count'=>$owners,
            'term_ids'=>array_values($ids),'selected_transport_ids'=>array_values($selected),
            'language'=>$lang ?: 'en','shared_scope_known'=>(bool)$ids,'price_changes'=>false];
    }
    private static function editorContext(): ?array {
        if (!is_admin()) return null;
        $post = absint($_GET['post']??$_POST['post_ID']??0);
        if ($post && get_post_type($post)==='tours-and-activities' && current_user_can('edit_post',$post))
            return self::contextForTour($post);
        $tag = absint($_GET['tag_ID']??$_POST['tag_ID']??0);
        $taxonomy=sanitize_key((string)($_GET['taxonomy']??$_POST['taxonomy']??''));
        if ($tag && $taxonomy === 'programs' && current_user_can('manage_categories'))
            return self::contextForProgram($tag);
        return null;
    }
    private static function routeTerms(int $source): array {
        $ids = [];
        $terms = wp_get_object_terms($source,'destinations',['fields'=>'ids']);
        if (!is_wp_error($terms)) foreach (self::termIds($terms) as $t) $ids[$t]=$t;
        foreach (['trans_pickup_destinations_allowed','trans_dropoff_destinations_allowed',
          '_mad4b_pdf_route_origin_term_id_v1','_mad4b_pdf_route_destination_term_id_v1'] as $key) {
            foreach (self::termIds(get_post_meta($source,$key,true)) as $t) $ids[$t]=$t;
        }
        $slugs=get_post_meta($source,'_mad4b_pdf_route_destination_slugs_v1',true);
        if (!is_array($slugs)) $slugs=[];
        foreach (array_slice($slugs,0,15) as $slug) {
            if (!is_string($slug) || strlen($slug)>100) continue;
            $term=get_term_by('slug',$slug,'destinations');
            if ($term instanceof WP_Term) foreach(self::termIds([$term->term_id]) as $id) $ids[$id]=$id;
        }
        return array_values($ids);
    }
    private static function cityMatch(int $a, int $b): int {
        $a=self::english($a);$b=self::english($b);
        if (!self::concrete($a)||!self::concrete($b)) return 0;
        if ($a===$b) return 3;
        // A specific landmark within an explicitly selected city may share the city.
        $aa=get_ancestors($a,'destinations','taxonomy');
        $bb=get_ancestors($b,'destinations','taxonomy');
        if (in_array($a,$bb,true)||in_array($b,$aa,true)) return 2;
        return 0;
    }
    public static function candidates(array $context): array {
        $key=hash('sha256',wp_json_encode([$context['editor']??'', $context['term_ids']??[],
            $context['selected_transport_ids']??[], $context['language']??'en']));
        if (isset(self::$cached[$key])) return self::$cached[$key];
        $scope=self::termIds($context['term_ids']??[]);
        $chosen=self::selectedIds($context['selected_transport_ids']??[]);
        $records=[];$connections=[];$fallbacks=[];
        if (!$scope) {
            $options=[];$locale=self::uiLanguage();
            foreach($chosen as $id)$options[]=['key'=>(string)$id,
                'value'=>mb_substr(sanitize_text_field(get_the_title($id)),0,140).' · '.self::label('previous',$locale)];
            return self::$cached[$key]=['options'=>$options,'connected_terms'=>[],
                'matched'=>0,'no_scope'=>true,'selected_preserved'=>count($chosen)];
        }
        $ids=get_posts(['post_type'=>'transportations','post_status'=>['publish'],
            'posts_per_page'=>600,'fields'=>'ids','suppress_filters'=>true,
            'meta_key'=>'trans_use_in_tour_rate_generation','meta_value'=>'1',
            'no_found_rows'=>true]);
        if ($ids) {
            update_meta_cache('post',$ids);
            update_object_term_cache($ids,'transportations');
        }
        foreach ($ids as $source) {
            $source=(int)$source;
            $geo=self::routeTerms($source);
            $score=0;$shared=0;
            foreach ($scope as $s)foreach ($geo as $g) {
                $m=self::cityMatch($s,$g);
                if($m>$score){$score=$m;$shared=$g;}
            }
            if (!$score) continue;
            foreach($geo as $t) $connections[$t]=$t;
            $native=(string)get_post_meta($source,'_mad4b_transfer_pdf_2026_editorial_language',true);
            if ($native==='') {
                $postLang=apply_filters('wpml_post_language_details',null,$source);
                $native=is_array($postLang)?sanitize_key((string)($postLang['language_code']??'')):'';
            }
            $family=(string)get_post_meta($source,'_mad4b_transfer_pdf_2026_source_key',true);
            if ($family==='')$family='post-'.$source;
            $availability=(string)get_post_meta($source,'trans_available_status',true)==='1';
            $title=mb_substr(sanitize_text_field(get_the_title($source)),0,140);
            $r=['id'=>$source,'title'=>$title,'score'=>$score,'matched_term_id'=>$shared,
                'term_ids'=>$geo,'language'=>$native,'family'=>$family,
                'availability_confirmed'=>$availability,'status'=>'publish'];
            $records[$family][]=$r;
        }
        $locale=(string)($context['language']??'en');
        $picked=[];
        foreach($records as $family=>$rows) {
            usort($rows,static function($a,$b)use($locale){
                $pa=($a['language']===$locale?0:($a['language']==='en'?1:2));
                $pb=($b['language']===$locale?0:($b['language']==='en'?1:2));
                return ($pa<=>$pb) ?: ($b['score']<=>$a['score']) ?: ($a['id']<=>$b['id']);
            });
            // Keep a single language variant of each immutable service identity.
            $best=$rows[0];$best['translation_fallback']=$best['language']!==$locale;
            $picked[]=$best;
        }
        usort($picked,static function($a,$b){
            $score=$b['score']<=>$a['score'];
            if($score!==0)return $score;
            $availability=($b['availability_confirmed']?1:0)<=>($a['availability_confirmed']?1:0);
            return $availability!==0?$availability:strcmp($a['title'],$b['title']);
        });
        $options=[];$used=[];$uiLocale=self::uiLanguage();
        foreach($picked as $r) {
            $term=self::localizedTerm($r['matched_term_id'],$uiLocale);
            $common=$term instanceof WP_Term ? $term->name : self::label('tour',$uiLocale);
            $flags=$r['availability_confirmed']?'':' · '.self::label('availability',$uiLocale);
            if($r['translation_fallback'])$flags.=' · '.self::label('fallback',$uiLocale);
            $options[]=['key'=>(string)$r['id'],'value'=>$r['title'].' · '.$common.$flags];
            $used[$r['id']]=true;
        }
        foreach($chosen as $id) {
            if(isset($used[$id]))continue;
            $title=mb_substr(sanitize_text_field(get_the_title($id)),0,140);
            $options[]=['key'=>(string)$id,'value'=>$title.' · '.self::label('previous',$uiLocale)];
            $used[$id]=true;
        }
        return self::$cached[$key]=['options'=>$options,'connected_terms'=>array_values($connections),
            'matched'=>count($picked),'no_scope'=>false,'selected_preserved'=>count($chosen)];
    }
    private static function uiLanguage():string {
        $locale=function_exists('get_user_locale')?(string)get_user_locale():get_locale();
        return substr($locale,0,2);
    }
    private static function label(string $key, string $locale):string {
        $labels=[
          'en'=>['select'=>'Select destination','tour'=>'Tour destination','connected'=>'Transport-connected','previous'=>'Previous selection — review','availability'=>'availability review','fallback'=>'language fallback'],
          'ar'=>['select'=>'اختر الوجهة','tour'=>'وجهة الرحلة','connected'=>'مرتبطة بالنقل','previous'=>'اختيار سابق — راجع','availability'=>'التوافر يحتاج مراجعة','fallback'=>'لغة بديلة'],
          'es'=>['select'=>'Elegir destino','tour'=>'Destino del viaje','connected'=>'Conectado por transporte','previous'=>'Selección anterior — revisar','availability'=>'disponibilidad sin verificar','fallback'=>'idioma alternativo'],
          'fr'=>['select'=>'Choisir une destination','tour'=>'Destination du voyage','connected'=>'Relié par transport','previous'=>'Ancienne sélection — vérifier','availability'=>'disponibilité à vérifier','fallback'=>'langue alternative'],
          'de'=>['select'=>'Ziel auswählen','tour'=>'Reiseziel','connected'=>'Über Transport verbunden','previous'=>'Vorherige Auswahl — prüfen','availability'=>'Verfügbarkeit prüfen','fallback'=>'andere Sprache'],
          'it'=>['select'=>'Seleziona destinazione','tour'=>'Destinazione del viaggio','connected'=>'Collegato dal trasporto','previous'=>'Selezione precedente — verificare','availability'=>'disponibilità da verificare','fallback'=>'lingua alternativa'],
        ];
        $lang=isset($labels[$locale])?$locale:'en';
        return $labels[$lang][$key]??$labels['en'][$key]??$key;
    }
    private static function localizedTerm(int $id,string $language):?WP_Term {
        $mapped=(int)apply_filters('wpml_object_id',$id,'destinations',true,$language);
        $t=get_term($mapped?:$id,'destinations');
        return $t instanceof WP_Term?$t:null;
    }
    private static function destinationOptions(array $context,array $connected):array {
        $assigned=self::termIds($context['term_ids']??[]);
        $recommended=self::termIds($connected);
        $locale=self::uiLanguage();
        $result=[['key'=>'0','value'=>'— '.self::label('select',$locale).' —']];
        $used=[];
        foreach([[$assigned,self::label('tour',$locale)],[$recommended,self::label('connected',$locale)]] as $group) {
            foreach($group[0] as $id) {
                if (isset($used[$id]))continue;
                $term=self::localizedTerm($id,$locale);
                if (!($term instanceof WP_Term))continue;
                $used[$id]=true;
                $result[]=['key'=>(string)$id,'value'=>$term->name.' · '.$group[1]];
            }
        }
        return $result;
    }
    public static function apply($fields,$manager=null) {
        if (!is_array($fields))return $fields;
        $context=self::editorContext();
        if (!$context) return $fields;
        $suggestions=self::candidates($context);
        $dest=self::destinationOptions($context,$suggestions['connected_terms']);
        foreach ($fields as &$outer) {
            if(!is_array($outer)||!in_array(($outer['name']??''),['itinerary_item','program_itinerary'],true)||
                !is_array($outer['repeater-fields']??null))continue;
            foreach ($outer['repeater-fields'] as &$field) {
                $name=$field['name']??'';
                if (in_array($name,['mad4b_transport_from_term_v1','mad4b_transport_to_term_v1'],true)) {
                    $field['options_source']='manual';
                    $field['options']=$dest;
                    $field['description']='Tour destinations and destinations connected to matching transport services. Add missing trip cities to the Tour Destinations taxonomy. This choice does not confirm a route.';
                }
                if ($name==='mad4b_transport_sources_v1') {
                    $field['type']='select';
                    $field['options_source']='manual';
                    $field['options']=$suggestions['options'];
                    $field['is_multiple']=true;
                    $field['is_searchable']=true;
                    $field['description']='Only Transportation services sharing a concrete destination with this Tour / Program. Matches are suggestions; confirm the actual day origin, destination, date, vehicle, cost and availability in Tour Rate. Legacy selections remain reviewable.';
                }
            }
            unset($field);
        }
        unset($outer);
        return $fields;
    }
    public static function boot():void {
        add_filter('jet-engine/meta-boxes/raw-fields',[__CLASS__,'apply'],91,2);
    }
}
MAD4B_Itinerary_Transport_Shared_Query_V1::boot();
}

