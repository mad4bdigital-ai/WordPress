<?php
/**
 * Plugin Name: MAD4B — Nile Cruise Combined/Reverse Program Composer
 * Version: 1.0.0
 * Description: Read-only, term-slug-driven itinerary composition. Never rewrites taxonomy, tour rates or pricing.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Cruise_Program_Composer_V1', false)) {
final class MAD4B_Cruise_Program_Composer_V1 {
    const CONTRACT='mad4b.nile-composition.v1';
    const TAX='programs';
    const COMBINED='7-nights-8-day-itinerary';
    const SEGMENTS=['aswan_to_luxor'=>'3-nights-4-day-itinerary',
                    'luxor_to_aswan'=>'4-nights-5-day-itinerary'];
    const VARIANTS=[
        'luxor_roundtrip'=>['segments'=>['luxor_to_aswan','aswan_to_luxor'],
            'mode'=>'combined','start'=>'Luxor','finish'=>'Luxor'],
        'aswan_roundtrip'=>['segments'=>['aswan_to_luxor','luxor_to_aswan'],
            'mode'=>'combined','start'=>'Aswan','finish'=>'Aswan'],
        'luxor_to_aswan_leisure'=>['segments'=>['luxor_to_aswan'],
            'mode'=>'segment_plus_leisure','start'=>'Luxor','finish'=>'Aswan'],
        'aswan_to_luxor_leisure'=>['segments'=>['aswan_to_luxor'],
            'mode'=>'segment_plus_leisure','start'=>'Aswan','finish'=>'Luxor'],
    ];
    public static function day_rows(int $term_id):array {
        if(!$term_id || !term_exists($term_id,self::TAX))return ['days'=>[],'warnings'=>['invalid_term']];
        $rows=get_term_meta($term_id,'program_itinerary',true);
        $days=[];$warnings=[];$fallback=0;
        foreach((array)$rows as $key=>$row){
            if(!is_array($row))continue;
            $title=trim(html_entity_decode(wp_strip_all_tags((string)($row['title']??'')),ENT_QUOTES|ENT_HTML5,'UTF-8'));
            $detail=trim(html_entity_decode(wp_strip_all_tags((string)($row['description']??'')),ENT_QUOTES|ENT_HTML5,'UTF-8'));
            if($title===''&&$detail==='')continue;
            $fallback++;
            $stored=absint($row['number']??0);
            $number=$stored?:$fallback;
            if(preg_match('/\b(?:day|dia|día|jour|tag|giorno)\s*([0-9]{1,2})\b/iu',$title,$m)){
                $number=absint($m[1]);
                if($stored && $number!==$stored)$warnings[]=[
                    'code'=>'stored_day_number_disagrees_with_title',
                    'program_id'=>$term_id,'row_key'=>(string)$key,
                    'title_day'=>$number,'stored_day'=>$stored];
            }
            if($number<1||$number>45||isset($days[$number])){
                $warnings[]=['code'=>'duplicate_or_invalid_day','program_id'=>$term_id,'row_key'=>(string)$key];
                continue;
            }
            $days[$number]=['day'=>$number,'title'=>$title,'detail'=>$detail,
                'source_program_id'=>$term_id,'source_day_number'=>$number,
                'operator_confirmation_required'=>false,
                'gallery'=>(string)($row['gellery']??''),
                'featured_image'=>(string)($row['featured_image']??'')];
        }
        ksort($days,SORT_NUMERIC);
        return ['days'=>array_values($days),'warnings'=>$warnings];
    }
    private static function terms(int $combined):array {
        $term=get_term($combined,self::TAX);
        if(!$term instanceof WP_Term || $term->slug!==self::COMBINED || !$term->parent)return [];
        $out=[];
        foreach(self::SEGMENTS as $type=>$slug){
            $matches=get_terms(['taxonomy'=>self::TAX,'slug'=>$slug,
                'hide_empty'=>false,'parent'=>(int)$term->parent,'number'=>2]);
            if(is_wp_error($matches)||count($matches)!==1)return [];
            $out[$type]=$matches[0];
        }
        return $out;
    }
    public static function definition(int $term_id):?array {
        $term=get_term($term_id,self::TAX);
        if(!$term instanceof WP_Term || $term->slug!==self::COMBINED)return null;
        $terms=self::terms($term_id);
        if(count($terms)!==2)return ['contract'=>self::CONTRACT,
            'status'=>'missing_component_programs','expected_days'=>8,'expected_nights'=>7,
            'variants'=>array_keys(self::VARIANTS),'components'=>[]];
        $components=[];$healthy=true;$warnings=[];
        foreach($terms as $type=>$t){
            $parsed=self::day_rows((int)$t->term_id);
            $count=count($parsed['days']);
            $expected=$type==='aswan_to_luxor'?4:5;
            if($count!==$expected)$healthy=false;
            foreach($parsed['warnings'] as $warn)$warnings[]=$warn;
            $components[$type]=['term_id'=>(int)$t->term_id,'slug'=>$t->slug,
                'name'=>$t->name,'days'=>$count,'nights'=>$count?($count-1):0,
                'expected_days'=>$expected];
        }
        $sum=array_sum(array_column($components,'days'));
        return ['contract'=>self::CONTRACT,'status'=>$healthy&&$sum===9?'ready':'components_incomplete',
            'expected_days'=>8,'expected_nights'=>7,'overlap_days'=>1,
            'supports_reverse_combined'=>true,'supports_leisure_extension'=>true,
            'variants'=>array_keys(self::VARIANTS),'components'=>$components,
            'warnings'=>$warnings,'requires_explicit_variant'=>true,
            'commercial_authority'=>false];
    }
    private static function normal_day(array $row,int $day,int $term_id):array {
        $original=(string)($row['title']??'');
        $row['source_title']=$original;
        // Once two itineraries are combined, the source Day 1 could be the
        // actual Day 5. Display a coherent 1..8 timeline, preserve lineage.
        $normalized=preg_replace('/^\s*(?:day|dia|día|jour|tag|giorno)\s*[0-9]{1,2}\s*[:.\-–]?\s*/iu','',$original);
        $row['title']='Day '.$day.($normalized!==''?': '.$normalized:'');
        $row['day']=$day;$row['source_program_id']=$term_id;
        $row['source_day_number']=(int)$row['source_day_number'];
        $row['operator_confirmation_required']=false;
        return $row;
    }
    public static function compose(int $term_id,string $variant=''):array {
        $definition=self::definition($term_id);
        $base=['contract'=>self::CONTRACT,'program_id'=>$term_id,
            'variant'=>$variant,'days'=>[],'day_count'=>0,
            'expected_days'=>8,'expected_nights'=>7,
            'commercial_authority'=>false,'supplier_confirmation_required'=>true];
        if(!$definition)return array_merge($base,['status'=>'not_composite']);
        if(($definition['status']??'')!=='ready')
            return array_merge($base,['status'=>$definition['status'],'warnings'=>$definition['warnings']??[]]);
        if($variant==='' || !isset(self::VARIANTS[$variant]))
            return array_merge($base,['status'=>'route_variant_required',
                'available_variants'=>array_keys(self::VARIANTS)]);
        $plan=self::VARIANTS[$variant];$terms=self::terms($term_id);
        $components=[];
        foreach($plan['segments'] as $type){
            $term=$terms[$type];$parsed=self::day_rows((int)$term->term_id);
            $components[]=['type'=>$type,'term_id'=>(int)$term->term_id,'days'=>$parsed['days']];
        }
        $days=[];
        if($plan['mode']==='combined'){
            $first=$components[0];$second=$components[1];
            foreach(array_slice($first['days'],0,-1) as $item)
                $days[]=self::normal_day($item,count($days)+1,$first['term_id']);
            $seam=count($days)+1;
            $turnaround=$first['type']==='aswan_to_luxor'?'Luxor':'Aswan';
            $days[]=['day'=>$seam,'title'=>'Day '.$seam.' — '.$turnaround.' turnaround / program changeover',
                'detail'=>'Program legs meet on this day. The operator must confirm which visits, boarding and departure operations apply.',
                'source_program_ids'=>[$first['term_id'],$second['term_id']],
                'source_day_numbers'=>[(int)end($first['days'])['day'],(int)$second['days'][0]['day']],
                'source_titles'=>[(string)end($first['days'])['title'],(string)$second['days'][0]['title']],
                'operator_confirmation_required'=>true,
                'kind'=>'turnaround_overlap','featured_image'=>'','gallery'=>''];
            foreach(array_slice($second['days'],1) as $item)
                $days[]=self::normal_day($item,count($days)+1,$second['term_id']);
        } else {
            $segment=$components[0];
            foreach($segment['days'] as $item)
                $days[]=self::normal_day($item,count($days)+1,$segment['term_id']);
            while(count($days)<8){
                $index=count($days)+1;
                $days[]=['day'=>$index,'title'=>'Day '.$index.' — Onboard leisure (subject to operator confirmation)',
                    'detail'=>'Leisure extension only. No specific excursion or sailing activity is guaranteed.',
                    'source_program_ids'=>[$segment['term_id']],
                    'source_day_numbers'=>[],'operator_confirmation_required'=>true,
                    'kind'=>'leisure_extension','featured_image'=>'','gallery'=>''];
            }
            // The final day of a one-way segment may contain check-out that
            // needs revising when leisure nights follow. Flag, do not erase.
            if(count($days)>count($segment['days']))
                $days[count($segment['days'])-1]['operator_confirmation_required']=true;
        }
        $ok=count($days)===8;
        return array_merge($base,['status'=>$ok?'preview_requires_supplier_confirmation':'invalid_day_count',
            'mode'=>$plan['mode'],'start'=>$plan['start'],'finish'=>$plan['finish'],
            'segments'=>array_map(fn($x)=>['type'=>$x['type'],'term_id'=>$x['term_id']],$components),
            'days'=>$ok?$days:[],'day_count'=>$ok?8:0,
            'overlap_days'=>$plan['mode']==='combined'?1:0]);
    }
    public static function cli($args,$flags):void {
        $id=absint($args[0]??0);
        $variant=(string)($flags['variant']??'');
        WP_CLI::line(wp_json_encode($variant?self::compose($id,$variant):self::definition($id),
            JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
}
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b compose-program',[MAD4B_Cruise_Program_Composer_V1::class,'cli']);
}
