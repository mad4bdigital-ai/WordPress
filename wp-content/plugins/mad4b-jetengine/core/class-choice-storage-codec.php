<?php
defined('ABSPATH') || exit;
/** Canonical comparison projection only; never writes or converts persisted values. */
final class MAD4B_JetEngine_Choice_Storage_Codec_V1 {
    public static function format(array $field): ?string {
        $type=$field['type']??null;
        if(!in_array($type,['select','posts','radio','checkbox'],true))return null;
        $flag=$type==='checkbox'?'is_array':'is_multiple';
        $value=$field[$flag]??false;
        if(!is_scalar($value))return null;
        $multiple=filter_var($value,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
        if($multiple===null)return null;
        if($type==='radio')return $multiple?null:'scalar';
        if($type==='checkbox')return $multiple?'list':'boolean_map';
        return $multiple?'list':'scalar';
    }
    public static function keys($value,string $format): ?array {
        $key=static fn($v)=>is_string($v)||is_int($v)?(string)$v:null;
        if($value==='')return [];
        if($format==='scalar'){
            $v=$key($value);return $v===null?null:[$v];
        }
        if(!is_array($value))return null;
        $out=[];
        if($format==='list'){
            if($value!==array_values($value))return null;
            foreach($value as $v){$k=$key($v);if($k===null||$k===''||isset($out[$k]))return null;$out[$k]=true;}
        }elseif($format==='boolean_map'){
            foreach($value as $k=>$v){
                $k=$key($k);
                if($k===null||$k===''||!is_scalar($v)||!in_array($v,[true,false,1,0,'1','0','true','false','on','off','yes','no'],true))return null;
                if(filter_var($v,FILTER_VALIDATE_BOOLEAN))$out[$k]=true;
            }
        }else return null;
        $keys=array_map('strval',array_keys($out));sort($keys,SORT_STRING);return $keys;
    }
    /** Discover a single definition from current native provider registries. */
    public static function native_formats(string $type,array $contract): ?array {
        if(!function_exists('jet_engine'))return null;
        $j=jet_engine();$groups=[];
        // JetEngine's meta-box manager aggregates CPT and Meta Box fields.
        // Its registered list is the authority; do not count the CPT copy twice.
        $provider=$j->meta_boxes??null;
        if(!is_object($provider)||!is_callable([$provider,'get_meta_fields_for_object']))return null;
        $fields=$provider->get_meta_fields_for_object($type);
        if(!is_array($fields))return null;
        foreach($fields as $field)if(is_array($field)&&($field['name']??null)===$contract['group'])$groups[]=$field;
        if(count($groups)!==1||($groups[0]['type']??null)!=='repeater')return null;
        $separate=filter_var($groups[0]['repeater_save_separate']??false,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
        if($separate===null||!is_array($groups[0]['repeater-fields']??null))return null;
        $formats=[];
        foreach(['selector','field'] as $role){
            $matches=array_values(array_filter($groups[0]['repeater-fields'],static fn($f)=>is_array($f)&&($f['name']??null)===$contract[$role]));
            if(count($matches)!==1||($format=self::format($matches[0]))===null)return null;
            $formats[$role]=$format;
        }
        $formats['separate_projection']=$separate;
        return $formats;
    }
}
