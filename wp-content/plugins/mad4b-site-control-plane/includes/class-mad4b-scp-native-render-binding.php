<?php
/** Public render identity hints only; no change to conditions, content or native result. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Render_Binding {
    private static array $documents=[];
    private static array $stack=[];
    private static bool $registered=false;
    private static array $decisions=[];
    private static bool $decision_complete=true;
    private static bool $emitted=false;

    public static function register(): void {
        if(self::$registered||is_admin()||is_preview()||is_feed()||is_user_logged_in())return;
        self::$registered=true;
        add_action('elementor/frontend/before_render',[self::class,'before'],PHP_INT_MAX);
        add_action('elementor/frontend/after_render',[self::class,'after'],PHP_INT_MAX);
        // The native print_element() calls this after content buffering and
        // all normal visibility filters. Observe, never override its value.
        foreach(['section','column','widget','container'] as $type){
            add_filter('elementor/frontend/'.$type.'/should_render',[self::class,'observe_input'],PHP_INT_MIN,2);
            add_filter('elementor/frontend/'.$type.'/should_render',[self::class,'observe_decision'],PHP_INT_MAX,2);
        }
        add_filter('jet-engine/modules/dynamic-visibility/condition/args',[self::class,'observe_condition_input'],PHP_INT_MAX,1);
        add_action('jet-engine/listing/dynamic-field/after-field',[self::class,'observe_field_output'],PHP_INT_MAX,1);
        add_action('wp_footer',[self::class,'emit_decisions'],PHP_INT_MAX);
    }

    private static function document_id(): ?int {
        $class='Elementor\\Plugin';
        if(!class_exists($class,false))return null;
        $manager=$class::$instance->documents??null;
        if(!$manager||!is_callable([$manager,'get_current']))return null;
        $doc=$manager->get_current();
        if(!$doc||!is_callable([$doc,'get_post'])||!is_callable([$doc,'get_main_id']))return null;
        $post=$doc->get_post();$id=(int)$doc->get_main_id();
        return $id>0&&(int)($post->ID??0)===$id&&($post->post_status??null)==='publish'&&($post->post_password??'')===''?$id:null;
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
        self::$stack[]=['element'=>$element,'document'=>null,'key'=>null,'attempt'=>null];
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
            $candidates=$index[$element_id]??[];
            $matches=array_values(array_filter($candidates,static fn($row)=>$row['parent_key']===$parent_key));
            $detached=false;
            // Elementor's element-cache shortcode can render an individual
            // dynamic element after the original document stack has unwound.
            // A unique exact authored identity qualifies the local decision,
            // but never reconstructs the missing runtime ancestry.
            if(!$matches&&!is_array($parent)&&count($candidates)===1&&$candidates[0]['parent_key']!==null){
                $matches=$candidates;$detached=true;
            }
            if(count($matches)!==1)return;
            $row=$matches[0];
            $type=$element->get_data('widgetType')?:$element->get_data('elType');
            // Sanitized/default-expanded or rewritten runtime controls may not
            // equal authored data. Such instances remain unqualified.
            if($type!==$row['type'])return;
            foreach($row['_definition'] as $key=>$value)
                if($element->get_data($key)!==$value)return;
            self::$stack[$position]['key']=$row['component_key'];
            if(count(self::$decisions)<500&&!self::$emitted){
                $attempt=count(self::$decisions)+1;
                self::$stack[$position]['attempt']=$attempt;
                self::$decisions[$attempt]=['attempt'=>$attempt,'parent_attempt'=>is_array($parent)?$parent['attempt']:null,
                    'document_id'=>$id,'element_id'=>$element_id,'component_key'=>$row['component_key'],
                    'definition_digest'=>$row['definition_digest'],'decision'=>'unknown','input_gate'=>'unknown','guard'=>'unknown','condition_calls'=>0,'condition_observation_truncated'=>false,'field_output'=>'not_observed','field_observations'=>0,'completed'=>false,
                    'lineage_complete'=>!$detached&&(!is_array($parent)||$parent['attempt']!==null)];
            }else self::$decision_complete=false;
            $element->add_render_attribute('_wrapper','data-mad4b-component-key',$row['component_key'],true);
            $element->add_render_attribute('_wrapper','data-mad4b-definition-digest',$row['definition_digest'],true);
            $element->add_render_attribute('_wrapper','data-mad4b-document-id',(string)$id,true);
        }catch(Throwable $e){self::$stack[$position]['key']=null;}
    }

    /** Inspect the actual WordPress filter tail. If a later callback can
     * change the decision, it is not final evidence. No callbacks removed. */
    private static function final_observer():bool {
        global $wp_filter;
        if(!function_exists('current_filter'))return false;
        $hook=current_filter();$callbacks=$wp_filter[$hook]->callbacks??null;
        if(!is_array($callbacks)||!$callbacks)return false;
        $last=end($callbacks);
        if(!is_array($last)||!$last)return false;
        $entry=end($last);
        return ($entry['function']??null)===[self::class,'observe_decision'];
    }

    /** The native filter input is the content/should_print_empty gate,
     * not a metadata existence check. A false value does not prove missing
     * data, and a true value does not establish nonempty data. */
    public static function observe_input($decision,$element){
        try{
            $frame=end(self::$stack);
            if(!is_array($frame)||$frame['element']!==$element||$frame['attempt']===null)return $decision;
            $row=&self::$decisions[$frame['attempt']];
            if(isset($row['_input_seen'])){$row['input_gate']='unknown';$row['guard']='unknown';return $decision;}
            $row['_input_seen']=true;
            global $wp_filter;
            if(!function_exists('current_filter'))return $decision;
            $callbacks=$wp_filter[current_filter()]->callbacks??null;
            if(!is_array($callbacks)||!$callbacks)return $decision;
            $first=reset($callbacks);$entry=is_array($first)?reset($first):null;
            if(is_bool($decision)&&($entry['function']??null)===[self::class,'observe_input'])
                $row['input_gate']=$decision?'allow':'deny';
            // JetEngine installs a shared __return_false at priority 100.
            // This is evidence of a guard, not proof of its ownership:
            // other plugins can register the same function.
            $guard=false;
            foreach($callbacks[100]??[] as $callback)
                if(($callback['function']??null)==='__return_false'){$guard=true;break;}
            $row['guard']=$guard?'shared_false_guard_present':'shared_false_guard_absent';
        }catch(Throwable $e){self::$decision_complete=false;}
        return $decision;
    }

    /** The vendor passes arguments before check(), not its result. Count
     * only calls whose native integration frame owns this exact element.
     * Never retain or serialize the arguments, field names or operands. */
    public static function observe_condition_input($args){
        try{
            $frame=end(self::$stack);
            if(!is_array($frame)||$frame['attempt']===null)return $args;
            $owner=false;
            foreach(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT,16) as $call){
                if(($call['class']??null)!=='Jet_Engine\Modules\Dynamic_Visibility\Elementor_Integration'||
                    ($call['function']??null)!=='before_element_render')continue;
                $owner=($call['args'][0]??null)===$frame['element'];
                break;
            }
            if(!$owner)return $args;
            $row=&self::$decisions[$frame['attempt']];
            if($row['condition_calls']<100)$row['condition_calls']++;
            else $row['condition_observation_truncated']=true;
        }catch(Throwable $e){self::$decision_complete=false;}
        return $args;
    }

    /** Read flags after the native dynamic-field renderer has selected its
     * output. Exact native widget ownership is required; do not read values,
     * run callbacks, resolve metadata again, or infer field existence. */
    public static function observe_field_output($renderer):void {
        try{
            $frame=end(self::$stack);
            if(!is_array($frame)||$frame['attempt']===null||
                !is_a($renderer,'Jet_Engine_Render_Dynamic_Field')||
                $frame['element']->get_data('widgetType')!=='jet-listing-dynamic-field')return;
            $owned=false;
            foreach(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT|DEBUG_BACKTRACE_IGNORE_ARGS,24) as $call){
                if(($call['function']??null)==='render'&&($call['object']??null)===$frame['element']){
                    $owned=true;break;
                }
            }
            if(!$owned)return;
            $row=&self::$decisions[$frame['attempt']];
            $row['field_observations']=min(2,$row['field_observations']+1);
            if($row['field_observations']!==1){$row['field_output']='unresolved';return;}
            if(!is_bool($renderer->show_field??null)||!is_bool($renderer->show_fallback??null)){
                $row['field_output']='unresolved';return;
            }
            $row['field_output']=!$renderer->show_field?
                ($renderer->show_fallback?'unresolved':'empty_suppressed'):
                ($renderer->show_fallback?'fallback_selected':'primary_selected');
        }catch(Throwable $e){self::$decision_complete=false;}
    }

    public static function observe_decision($decision,$element){
        try{
            $frame=end(self::$stack);
            if(!is_array($frame)||$frame['element']!==$element||$frame['attempt']===null)return $decision;
            $attempt=$frame['attempt'];$row=&self::$decisions[$attempt];
            if(isset($row['_seen'])){$row['decision']='unknown';return $decision;}
            $row['_seen']=true;
            if(is_bool($decision)&&self::final_observer())$row['decision']=$decision?'allow':'deny';
        }catch(Throwable $e){self::$decision_complete=false;}
        return $decision;
    }

    public static function after($element): void {
        $last=array_pop(self::$stack);
        // Hook imbalance is not a valid ancestry proof.
        if(!is_array($last)||$last['element']!==$element){
            self::$stack=[];self::$decision_complete=false;return;
        }
        if($last['attempt']!==null)self::$decisions[$last['attempt']]['completed']=true;
        else self::$decision_complete=false;
    }

    /** Only opaque authored identities and the final native render gate.
     * Never publish condition operands, raw data, user identity or content. */
    public static function decision_snapshot():array {
        $rows=[];
        foreach(self::$decisions as $row){
            unset($row['_seen'],$row['_input_seen']);
            if(!$row['completed']){$row['decision']='unknown';$row['input_gate']='unknown';$row['guard']='unknown';$row['field_output']='unresolved';}
            $rows[]=$row;
        }
        return ['contract'=>'mad4b.native-component-render-decisions.v1','rendered_at'=>gmdate('c'),
            'complete'=>self::$decision_complete&&!self::$stack,'rows'=>$rows,'certifies_condition_cause'=>false];
    }

    public static function emit_decisions():void {
        if(self::$emitted||is_admin()||is_preview()||is_feed()||is_user_logged_in()||
            (function_exists('is_404')&&is_404()))return;
        $trace_allowed = (function_exists('current_user_can') && current_user_can('manage_options')) || (!empty($_SERVER['HTTP_X_MAD4B_TRACE']) && $_SERVER['HTTP_X_MAD4B_TRACE'] === '1') || (function_exists('get_option') && get_option('mad4b_perf_public_traces_v1', 'off') === 'on'); if (!$trace_allowed) return;
        self::$emitted=true;
        $snapshot=self::decision_snapshot();
        if(!$snapshot['rows'])return;
        $json=wp_json_encode($snapshot,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        if(is_string($json))echo '<script type="application/json" id="mad4b-component-render-decisions">'.$json.'</script>';
    }
}
