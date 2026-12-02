<?php
/** Public render identity hints only; no change to conditions, content or native result. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Render_Binding {
    private static array $documents=[];
    private static array $stack=[];
    private static bool $registered=false;

    public static function register(): void {
        if(self::$registered||is_admin()||is_preview()||is_feed()||is_user_logged_in())return;
        self::$registered=true;
        add_action('elementor/frontend/before_render',[self::class,'before'],PHP_INT_MAX);
        add_action('elementor/frontend/after_render',[self::class,'after'],PHP_INT_MAX);
    }

    private static function document_id(): ?int {
        $class='Elementor\\Plugin';
        if(!class_exists($class,false))return null;
        $manager=$class::$instance->documents??null;
        if(!$manager||!is_callable([$manager,'get_current']))return null;
        $doc=$manager->get_current();
        if(!$doc||!is_callable([$doc,'get_post'])||!is_callable([$doc,'get_main_id']))return null;
        $post=$doc->get_post();$id=(int)$doc->get_main_id();
        return $id>0&&(int)($post->ID??0)===$id&&($post->post_status??null)==='publish'?$id:null;
    }

    private static function inventory(int $id): array {
        if(array_key_exists($id,self::$documents))return self::$documents[$id];
        $raw=get_post_meta($id,'_elementor_data',true);
        $nodes=is_string($raw)?json_decode($raw,true):null;
        if(!is_array($nodes))return self::$documents[$id]=[];
        $inventory=MAD4B_SCP_Presentation_Integrity_V1::document_components($id,$nodes);
        if(!$inventory['complete'])return self::$documents[$id]=[];
        $index=[];
        foreach($inventory['components'] as $row){
            $list=$nodes;$node=null;
            foreach($row['path'] as $part){
                $node=$list[$part]??null;
                if(!is_array($node))break;
                $list=$node['elements']??[];
            }
            if(!is_array($node))return self::$documents[$id]=[];
            unset($node['elements']);
            $index[$row['element_id']][]=$row+['_definition'=>$node];
        }
        return self::$documents[$id]=$index;
    }

    public static function before($element): void {
        // Keep the stack balanced even when native provenance is unavailable.
        $parent=end(self::$stack);
        self::$stack[]=['element'=>$element,'document'=>null,'key'=>null];
        $position=array_key_last(self::$stack);
        try {
            if(!is_object($element)||!is_callable([$element,'get_id'])||
                !is_callable([$element,'get_data'])||!is_callable([$element,'add_render_attribute'])||
                !is_callable([$element,'remove_render_attribute']))return;
            foreach(['data-mad4b-component-key','data-mad4b-definition-digest','data-mad4b-document-id'] as $attribute)
                $element->remove_render_attribute('_wrapper',$attribute);
            $id=self::document_id();
            if($id===null)return;
            self::$stack[$position]['document']=$id;
            $parent_key=null;
            if(is_array($parent)&&$parent['document']===$id){
                if(!is_string($parent['key']))return;
                $parent_key=$parent['key'];
            }
            $index=self::inventory($id);
            $element_id=$element->get_id();
            if(!is_string($element_id))return;
            $matches=array_values(array_filter($index[$element_id]??[],static fn($row)=>$row['parent_key']===$parent_key));
            if(count($matches)!==1)return;
            $row=$matches[0];
            $type=$element->get_data('widgetType')?:$element->get_data('elType');
            // Sanitized/default-expanded or rewritten runtime controls may not
            // equal authored data. Such instances remain unqualified.
            if($type!==$row['type'])return;
            foreach($row['_definition'] as $key=>$value)
                if($element->get_data($key)!==$value)return;
            self::$stack[$position]['key']=$row['component_key'];
            $element->add_render_attribute('_wrapper','data-mad4b-component-key',$row['component_key'],true);
            $element->add_render_attribute('_wrapper','data-mad4b-definition-digest',$row['definition_digest'],true);
            $element->add_render_attribute('_wrapper','data-mad4b-document-id',(string)$id,true);
        }catch(Throwable $e){self::$stack[$position]['key']=null;}
    }

    public static function after($element): void {
        $last=array_pop(self::$stack);
        // Hook imbalance is not a valid ancestry proof.
        if(!is_array($last)||$last['element']!==$element)self::$stack=[];
    }
}
