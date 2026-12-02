<?php
/** Native WordPress owner scope observations, independent of provider binding. */
defined('ABSPATH') || exit;
trait MAD4B_SCP_Native_WP_Policy_Observation {
    private static ?WeakMap $native_wp_policy_rows=null;

    private static function register_wp_policy_observation():void {
        self::$native_wp_policy_rows=new WeakMap;
        add_action('pre_get_terms',[self::class,'native_wp_policy_begin'],PHP_INT_MIN,1);
        add_action('pre_get_posts',[self::class,'native_wp_policy_begin'],PHP_INT_MIN,1);
        add_action('mad4b/native_wp_policy/scope',[self::class,'native_wp_policy_scope'],PHP_INT_MAX,5);
        add_filter('get_terms',[self::class,'native_wp_policy_terms'],PHP_INT_MAX,4);
        add_filter('the_posts',[self::class,'native_wp_policy_posts'],PHP_INT_MAX,2);
    }

    public static function native_wp_policy_begin($query):void {
        if(!is_object($query)||self::$native_wp_policy_rows===null)return;
        $row=self::$native_wp_policy_rows[$query]??null;
        if(is_array($row)&&$row['state']==='PENDING'){
            // A reused object with an unfinished observation is ambiguous.
            $row['valid']=false;self::$native_wp_policy_rows[$query]=$row;
        }else unset(self::$native_wp_policy_rows[$query]);
    }

    private static function native_wp_type_list($types):?array {
        if(!is_array($types)||!array_is_list($types)||count($types)>100)return null;
        foreach($types as $type)if(!is_string($type)||!preg_match('/^[a-z0-9_-]{1,64}$/D',$type)||$type==='any')return null;
        return $types;
    }

    public static function native_wp_policy_scope($query,$policy,$prior,$allowed,$applied):void {
        if(!is_object($query)||self::$native_wp_policy_rows===null)return;
        $descriptor=MAD4B_SCP_Native_Policy_Contracts::lookup($policy,'wp_scope');
        $term=($descriptor['identity']??null)==='destination_terms'&&$query instanceof WP_Term_Query;
        $post=($descriptor['identity']??null)==='public_posts'&&$query instanceof WP_Query;
        if(!$term&&!$post)return;
        $p=$term?self::scope_ids($prior,true):self::native_wp_type_list($prior);
        $a=$term?self::scope_ids($allowed):self::native_wp_type_list($allowed);
        $actual=$term?self::scope_ids($applied,true):self::native_wp_type_list($applied);
        $valid=!isset(self::$native_wp_policy_rows[$query])&&$p!==null&&$a!==null&&$actual!==null;
        $expected=null;
        if($valid){
            if($term)$expected=($p?array_values(array_intersect($a,$p)):$a)?:[0];
            else {
                // The owner's actual retained type list must be an ordered
                // subsequence of the original list, never an expansion.
                $i=0;foreach($p as $type)if(isset($a[$i])&&$type===$a[$i])$i++;
                if($i!==count($a)||!$p||count($a)>=count($p))$valid=false;
                $expected=$a?:['__service_not_available__'];
            }
        }
        self::$native_wp_policy_rows[$query]=['state'=>'PENDING','valid'=>$valid,'policy'=>$policy,'term'=>$term,
            'expected'=>$expected,'applied'=>$actual,'allowed'=>$a];
    }

    private static function native_wp_policy_finish($items,$query,bool $term):void {
        if(!is_object($query)||self::$native_wp_policy_rows===null)return;
        $row=self::$native_wp_policy_rows[$query]??null;
        if(!is_array($row))return;
        $unknown=['state'=>'UNRESOLVED','policy'=>null,'allowed_count'=>null,'returned_count'=>null,'outside_count'=>null,
            'baseline'=>$term?'WP_GET_TERMS_FILTER':'WP_THE_POSTS_FILTER','certifies_native_sql'=>false,
            'certifies_result_universe'=>false,'certifies_pagination'=>false];
        $result=$unknown;
        $current=$term?self::scope_ids($query->query_vars['include']??null,true):self::native_wp_type_list((array)$query->get('post_type'));
        if($row['state']==='PENDING'&&$row['valid']&&$row['term']===$term&&$current===$row['applied']&&
            ($term?array_values((array)($query->query_vars['taxonomy']??[]))===['destinations']:!$query->get('suppress_filters'))&&
            ($term?self::destination_term_ids($items):self::public_post_result_ids($items))!==null){
            $allowed=array_fill_keys($term?array_filter($row['expected']):$row['allowed'],true);$outside=0;$valid=true;
            foreach($items as $item){
                $key=$term?($item->term_id??null):($item->post_type??null);
                if($term?!is_int($key)||$key<1:!is_string($key)){$valid=false;break;}
                if(!isset($allowed[$key]))$outside++;
            }
            if($valid)$result=array_replace($unknown,[
                'state'=>$row['expected']===$row['applied']&&$outside===0?'OWNER_SCOPE_MATCH':'OWNER_SCOPE_MISMATCH',
                'policy'=>$row['policy'],'allowed_count'=>count($allowed),'returned_count'=>count($items),'outside_count'=>$outside]);
        }
        // Discard private decisions and IDs; repeated endpoints cannot qualify.
        self::$native_wp_policy_rows[$query]=['state'=>'FINISHED','term'=>$term,'receipt'=>$result,
            'endpoint_ids'=>$term?self::destination_render_ids($items):self::public_post_result_ids($items),'consumed'=>false];
    }

    public static function native_wp_policy_terms($items,$taxonomies,$args,$query){
        self::native_wp_policy_finish($items,$query,true);
        // No provider-object hook exists for native Terms_Query. The exact
        // direct call from its item method is observable in this stack.
        // Reject count helpers, nested term calls and unknown provider paths.
        if(!is_object($query)||self::$native_wp_policy_rows===null||!isset(self::$native_wp_policy_rows[$query]))return $items;
        $frames=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS|DEBUG_BACKTRACE_PROVIDE_OBJECT,12);
        self::bind_native_term_scope_from_stack($items,$query,$frames);
        return $items;
    }
    private static function bind_native_term_scope_from_stack($items,$native,array $frames):void {
        if(!$native instanceof WP_Term_Query||self::$native_wp_policy_rows===null||self::$query_results===null)return;
        $receipt=self::$native_wp_policy_rows[$native]??null;
        if(!is_array($receipt)||$receipt['state']!=='FINISHED'||!$receipt['term']||$receipt['consumed'])return;
        $provider=null;
        foreach($frames as $i=>$frame){
            if(($frame['function']??null)!=='get_terms'||isset($frame['class']))continue;
            $caller=$frames[$i+1]??[];
            if(($caller['function']??null)!=='_get_items'||($caller['class']??null)!=='Jet_Engine\\Query_Builder\\Queries\\Terms_Query')return;
            $provider=$caller['object']??null;break;
        }
        if(!is_object($provider)||!is_a($provider,'Jet_Engine\\Query_Builder\\Queries\\Terms_Query'))return;
        $row=self::$query_results[$provider]??null;
        if(!is_array($row)||$row['state']!=='PENDING'||$row['depth']!==1||$row['cached']||$row['ambiguous'])return;
        $ids=self::destination_render_ids($items);
        $receipt['consumed']=true;self::$native_wp_policy_rows[$native]=$receipt;
        if(array_key_exists('native_term_scope',$row)||$ids===null||$ids!==$receipt['endpoint_ids']){
            $row['native_term_scope']=null;$row['native_term_ids']=null;
        }else{
            $row['native_term_scope']=$receipt['receipt'];$row['native_term_ids']=$ids;
        }
        self::$query_results[$provider]=$row;
    }

    public static function native_wp_policy_posts($items,$query){
        self::native_wp_policy_finish($items,$query,false);return $items;
    }
    /** The native adapter supplies the very object returned by JetEngine's
     * WP_Query hook. A matching count is never enough. Consume once. */
    private static function consume_native_wp_post_scope($native):?array {
        if(!$native instanceof WP_Query||self::$native_wp_policy_rows===null)return null;
        $row=self::$native_wp_policy_rows[$native]??null;
        if(!is_array($row)||$row['state']!=='FINISHED'||$row['term']||$row['consumed'])return null;
        $row['consumed']=true;
        self::$native_wp_policy_rows[$native]=$row;
        $ids=self::public_post_result_ids($native->posts??null);
        if($ids===null||$ids!==$row['endpoint_ids'])return null;
        return $row['receipt'];
    }

    public static function native_wp_scope_observation(object $query):?array {
        $row=self::$native_wp_policy_rows!==null?(self::$native_wp_policy_rows[$query]??null):null;
        return is_array($row)&&$row['state']==='FINISHED'?$row['receipt']:null;
    }
}
