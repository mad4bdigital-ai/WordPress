<?php
/** Native responsive projection; shared by the original presentation adapter. */
defined('ABSPATH') || exit;

trait MAD4B_SCP_Native_Responsive_Observation {
    public static function responsive_lineage(array $component): ?array {
        $lineage=$component['native_element_lineage']??null;
        $target=$component['binding']['element_instance']??null;
        if(!is_array($lineage)||!array_is_list($lineage)||!$lineage||
            !is_object($target)||end($lineage)!==$target)return null;
        $seen=new SplObjectStorage;$layers=[];$parent=null;
        try {
            foreach($lineage as $depth=>$element){
                if(!is_object($element)||isset($seen[$element]))return null;
                if($parent!==null){
                    if(!is_callable([$parent,'get_children']))return null;
                    $children=$parent->get_children();
                    if(!is_array($children)||count(array_filter($children,static fn($child)=>$child===$element))!==1)return null;
                }
                $seen[$element]=true;
                $layers[]=['provider'=>'elementor_native_responsive','mandatory'=>true,
                    'binding'=>['element_instance'=>$element],'lineage_depth'=>$depth];
                $parent=$element;
            }
        }catch(Throwable $e){return null;}
        return $layers;
    }

    /**
     * Elementor registers hide_<device> switchers with native return_value.
     * Its stylesheet uses disjoint device ranges, not cumulative max-width
     * switches. Resolve ranges from the live breakpoint manager.
     */
    public static function responsive_visibility(array $component,array $context): array {
        $base=self::base($component,$context,'elementor_native_responsive_controls')+['gate_complete'=>false];
        $element=$component['binding']['element_instance']??null;
        $width=$context['viewport']['width']??null;
        $class='Elementor\\Plugin';
        if(!self::actual_context($context)||!is_int($width)||$width<1||
            ($context['breakpoints_complete']??false)!==true||!class_exists($class,false)||
            !is_object($element)||!is_callable([$element,'get_controls'])||!is_callable([$element,'get_settings_for_display']))return $base;
        try {
            $manager=$class::$instance->breakpoints??null;
            if(!$manager||!is_callable([$manager,'get_active_devices_list'])||
                !is_callable([$manager,'get_active_breakpoints'])||!is_callable([$manager,'get_desktop_min_point'])||
                !is_callable([$manager,'get_device_min_breakpoint']))return $base;
            $points=$manager->get_active_breakpoints();$devices=$manager->get_active_devices_list();
            if(!is_array($points)||!is_array($devices)||!$devices||
                count($devices)!==count(array_unique($devices))||
                count($devices)!==count($points)+1||!in_array('desktop',$devices,true))return $base;
            $ranges=[];$native=[];$upper_min=null;
            foreach($points as $name=>$point){
                if(!is_string($name)||!in_array($name,$devices,true)||$name==='desktop'||
                    !is_callable([$point,'get_value'])||!is_callable([$point,'get_direction']))return $base;
                $value=$point->get_value();$direction=$point->get_direction();
                if(is_string($value)&&ctype_digit($value))$value=(int)$value;
                if(!is_int($value)||$value<1||!in_array($direction,['min','max'],true))return $base;
                $native[$name]=['value'=>$value,'direction'=>$direction];
                if($direction==='min'){
                    if($upper_min!==null)return $base;
                    $upper_min=$value;
                    $ranges[$name]=[$value,PHP_INT_MAX];
                }else{
                    // The smallest active range has no CSS min-width constraint.
                    $lower=$name===array_key_first($points)?1:$manager->get_device_min_breakpoint($name);
                    if(!is_int($lower)||$lower<1||$lower>$value)return $base;
                    $ranges[$name]=[$lower,$value];
                }
            }
            $context_points=$context['breakpoints']??null;
            if(!is_array($context_points))return $base;
            foreach($context_points as &$p){
                if(is_array($p)&&is_string($p['value']??null)&&ctype_digit($p['value']))$p['value']=(int)$p['value'];
            }unset($p);
            ksort($native);ksort($context_points);
            if($native!==$context_points)return $base;
            $desktop_min=$manager->get_desktop_min_point();
            $desktop_max=$upper_min===null?PHP_INT_MAX:$upper_min-1;
            if(!is_int($desktop_min)||$desktop_min<1||$desktop_min>$desktop_max)return $base;
            $ranges['desktop']=[$desktop_min,$desktop_max];
            $matches=[];
            foreach($ranges as $name=>[$min,$max])if($width>=$min&&$width<=$max)$matches[]=$name;
            if(count($matches)!==1)return $base;
            $device=$matches[0];$key='hide_'.$device;
            $controls=$element->get_controls();$settings=$element->get_settings_for_display();
            if(!is_array($controls)||!is_array($settings))return $base;
            $control=$controls[$key]??null;
            if(!is_array($control)||($control['type']??null)!=='switcher'||
                ($control['prefix_class']??null)!=='elementor-'||
                ($control['return_value']??null)!=='hidden-'.$device)return $base;
            $value=$settings[$key]??($control['default']??null);
            if(!in_array($value,['','hidden-'.$device],true))return $base;
            $hidden=$value==='hidden-'.$device;
            return array_replace($base,['gate_complete'=>true,'visibility_gate'=>$hidden?'deny':'allow',
                'visibility_reason'=>$hidden?'responsive':null,'device'=>$device]);
        }catch(Throwable $e){return $base;}
    }
}
