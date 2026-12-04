<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-resource-registry.php';
require_once __DIR__ . '/class-mad4b-scp-dynamic-expression-intelligence.php';
require_once __DIR__ . '/class-mad4b-scp-elementor-control-discovery.php';

/** Local definition references; not a cross-site identity or execution contract. */
final class MAD4B_SCP_Resource_Dependencies {
	private static function decoded( $v ) {
		return is_string( $v ) && is_serialized( $v ) ? unserialize( $v, array( 'allowed_classes' => false ) ) : $v;
	}
	private static function edge( array &$edges, $from, $family, $selector, $value, $path, $evidence ) {
		if ( ! is_string( $value ) && ! is_int( $value ) ) return;
		$value = (string) $value;
		if ( '' === $value || '0' === $value || ! preg_match( '/^[A-Za-z0-9_-]{1,191}$/D', $value ) ) return;
		$edges[] = array( 'from' => $from, 'target_family' => $family, 'selector' => $selector, 'reference' => $value, 'path' => $path, 'evidence' => $evidence );
	}
	private static function fields( array &$edges, $from, array $fields, $path = 'fields' ) {
		foreach ( $fields as $i => $field ) {
			if ( ! is_array( $field ) ) continue;
			$p = $path . '.' . $i;
			$source = $field['options_source'] ?? '';
			if ( 'glossary' === $source || ! empty( $field['options_from_glossary'] ) ) self::edge( $edges, $from, 'glossary', 'id', $field['glossary_id'] ?? '', $p . '.glossary_id', 'field_option_source' );
			if ( 'query' === $source ) self::edge( $edges, $from, 'query', 'id', $field['query_id'] ?? '', $p . '.query_id', 'field_option_source' );
			if ( 'taxonomy' === $source || 'taxonomy' === ( $field['type'] ?? '' ) ) self::edge( $edges, $from, 'taxonomy', 'slug', $field['taxonomy'] ?? '', $p . '.taxonomy', 'field_taxonomy_binding' );
			if ( is_array( $field['repeater-fields'] ?? null ) ) self::fields( $edges, $from, $field['repeater-fields'], $p . '.repeater-fields' );
		}
	}
    /** Expanded literal template grammar is supported only for the observed
     * native Elementor Pro callback. Registration alone is not a generic
     * parameter schema; never execute the callback. */
    public static function native_template_shortcode_refs($raw):array {
        if(!is_string($raw)||strlen($raw)>262144)return [];
        $callback=$GLOBALS['shortcode_tags']['elementor-template']??null;
        if(!is_array($callback)||count($callback)!==2||!is_object($callback[0]??null)
            ||!is_a($callback[0],'ElementorPro\Modules\Library\Classes\Shortcode')
            ||($callback[1]??null)!=='shortcode')return [];
        // Accept only the two native attributes. Reject duplicate IDs, unknown
        // attributes, dynamic values, escaped forms and unbounded integers.
        $id='(?: "[1-9][0-9]*" | \'[1-9][0-9]*\' | [1-9][0-9]* )';
        $css='(?: " (?:true|false|1|0) " | \' (?:true|false|1|0) \' | (?:true|false|1|0) )';
        $pattern='~(?<!\[)\[elementor-template\s+(?:id\s*=\s*('.$id.')(?:\s+css\s*=\s*'.$css.')?|css\s*=\s*'.$css.'\s+id\s*=\s*('.$id.'))\s*/?\](?!\])~x';
        $count=preg_match_all($pattern,$raw,$matches,PREG_SET_ORDER);
        if(!$count)return [];
        $refs=[];
        foreach($matches as $index=>$match){
            $ref=trim(($match[1]??'')!==''?$match[1]:($match[2]??''),"'".chr(34));
            if((string)(int)$ref===$ref)$refs[$index]=$ref;
        }
        return $refs;
    }
    /** Parse literal direct Elementor render calls without executing application PHP. */
    public static function parse_direct_template_invocations(string $source):array {
        $out=['contract'=>'mad4b.direct-template-invocations.v1','invocations'=>[],
            'dynamic_invocations'=>[],'recognized_calls'=>0,'parse_complete'=>true];
        if(strlen($source)>2097152)return array_replace($out,['parse_complete'=>false,'reason'=>'source_too_large']);
        try{$tokens=token_get_all($source);}catch(Throwable $e){return array_replace($out,['parse_complete'=>false,'reason'=>'tokenization_failed']);}
        $count=count($tokens);$ordinal=0;
        $text=static fn($token)=>is_array($token)?$token[1]:$token;
        $significant=static function(array $tokens,int $at,int $direction)use($count):int{
            while($at>=0&&$at<$count){$t=$tokens[$at];if(is_array($t)&&in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)){$at+=$direction;continue;}return $at;}
            return -1;
        };
        $methods=['get_builder_content_for_display'=>true,'get_builder_content'=>true];
        for($i=0;$i<$count;$i++){
            $token=$tokens[$i];if(!is_array($token)||!in_array($token[0],[T_STRING,defined('T_NAME_FULLY_QUALIFIED')?T_NAME_FULLY_QUALIFIED:-1],true))continue;
            $method=strtolower(ltrim($token[1],'\\'));
            $isRenderMethod=isset($methods[$method]);$isShortcodeFunction=$method==='do_shortcode';
            if(!$isRenderMethod&&!$isShortcodeFunction)continue;
            $previous=$significant($tokens,$i-1,-1);$next=$significant($tokens,$i+1,1);
            if($previous<0||$next<0||$text($tokens[$next])!=='(')continue;
            $previousText=$text($tokens[$previous]);
            if($isRenderMethod&&!in_array($previousText,['->','?->','::'],true))continue;
            if($isShortcodeFunction&&in_array($previousText,['->','?->','::'],true))continue;
            ++$out['recognized_calls'];$line=(int)$token[2];$depth=0;$segment=[];$closed=false;
            for($j=$next+1;$j<$count;$j++){
                $v=$text($tokens[$j]);
                if($v==='('||$v==='['||$v==='{'){$depth++;$segment[]=$tokens[$j];continue;}
                if($v===')'){
                    if($depth===0){$closed=true;break;}
                    $depth--;$segment[]=$tokens[$j];continue;
                }
                if(($v===']'||$v==='}')&&$depth>0){$depth--; $segment[]=$tokens[$j];continue;}
                if($v===','&&$depth===0)break;
                $segment[]=$tokens[$j];
            }
            if(!$closed&&$j>=$count){$out['parse_complete']=false;continue;}
            $parts=[];foreach($segment as $part){
                if(is_array($part)&&in_array($part[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
                $parts[]=$part;
            }
            $id=null;$shortcode_literal=false;
            if(count($parts)===1&&is_array($parts[0])){
                $part=$parts[0];
                if($part[0]===T_LNUMBER&&preg_match('/^[1-9][0-9]{0,14}$/D',$part[1]))$id=(int)$part[1];
                elseif($part[0]===T_CONSTANT_ENCAPSED_STRING){
                    $literal=substr($part[1],1,-1);
                    if(preg_match('/^[1-9][0-9]{0,14}$/D',$literal))$id=(int)$literal;
                    elseif($isShortcodeFunction){
                        $shortcode_literal=true;$literal=stripcslashes($literal);
                        $pattern = <<<'REGEX'
~(?<!\[)\[elementor-template\s+(?:id\s*=\s*["']?([1-9][0-9]*)["']?(?:\s+css\s*=\s*["']?(?:true|false|1|0)["']?)?|css\s*=\s*["']?(?:true|false|1|0)["']?\s+id\s*=\s*["']?([1-9][0-9]*)["']?)\s*/?\](?!\])~i
REGEX;
                        $found=strlen($literal)<=262144?preg_match_all($pattern,$literal,$matches,PREG_SET_ORDER):false;
                        if($found){
                            foreach($matches as $match)$rawId=$match[1]?:($match[2]??'');if(preg_match('/^[1-9][0-9]{0,14}$/D',$rawId))$out['invocations'][]=['method'=>'do_shortcode[elementor-template]','line'=>$line,'ordinal'=>++$ordinal,'argument_state'=>'literal_shortcode_template_id','template_id'=>(int)$rawId];
                        }elseif(strpos($literal,'[elementor-template')!==false){
                            $out['dynamic_invocations'][]=['method'=>'do_shortcode[elementor-template]','line'=>$line,'ordinal'=>++$ordinal,'argument_state'=>'unsupported_or_dynamic_shortcode_attributes','template_id'=>null];
                        }
                    }
                }
            }
            if($isShortcodeFunction){
                if(!$shortcode_literal)$out['dynamic_invocations'][]=['method'=>'do_shortcode','line'=>$line,'ordinal'=>++$ordinal,
                    'argument_state'=>'computed_shortcode_payload','template_id'=>null];
                continue;
            }
            $record=['method'=>$method,'line'=>$line,'ordinal'=>++$ordinal,
                'argument_state'=>$id?'literal_template_id':'computed_or_dynamic','template_id'=>$id];
            if($id)$out['invocations'][]=$record;else $out['dynamic_invocations'][]=$record;
        }
        return $out;
    }

    /** Scan only active WordPress plugin, MU-plugin and theme source roots.
     * Never executes PHP. A bounded source inventory is evidence, not a
     * completeness claim about snippets stored in database options or runtime eval. */
    public static function direct_template_invocation_source_inventory():array {
        static $request_inventory=null;
        if(is_array($request_inventory))return $request_inventory;
        $out=['contract'=>'mad4b.direct-template-source-inventory.v1','state'=>'UNRESOLVED',
            'source_roots_complete'=>false,'consumer_coverage_complete'=>false,'authorizing'=>false,
            'files_scanned'=>0,'bytes_scanned'=>0,'invocations'=>[],'dynamic_invocations'=>[],
            'unscanned_surfaces'=>['database_stored_php_snippets','eval_or_generated_php','runtime_generated_callbacks'],
            'blockers'=>[]];
        if(!defined('WP_CONTENT_DIR')||!is_dir(WP_CONTENT_DIR))return $out+['reason'=>'content_root_unavailable'];
        $content=realpath(WP_CONTENT_DIR);$roots=[];$files=[];$sourceBlockers=[];$addRoot=static function($path,$single=false)use(&$roots,&$files,&$sourceBlockers,$content){
            if(!is_string($path)||$path===''||!file_exists($path))return;
            $real=realpath($path);if(!$real){$sourceBlockers[]='source_root_unreadable';return;}if(strpos($real,$content.DIRECTORY_SEPARATOR)!==0){$sourceBlockers[]='active_source_root_outside_content';return;}
            if(is_file($real)){$files[$real]=true;return;}
            if(is_dir($real))$roots[$real]=true;
        };
        $addRoot(WP_CONTENT_DIR.'/mu-plugins');
        if(defined('WP_PLUGIN_DIR')){
            $active=(array)get_option('active_plugins',[]);
            if(function_exists('wp_get_active_network_plugins'))foreach((array)wp_get_active_network_plugins() as $network)$active[]=$network;
            foreach(array_unique($active) as $plugin){
                if(!is_string($plugin)||$plugin===''||strpos($plugin,'..')!==false||strpos($plugin,'\\')!==false)continue;
                $path=(isset($plugin[0])&&$plugin[0]==='/')?$plugin:(WP_PLUGIN_DIR.'/'.$plugin);
                if(!is_file($path)){$out['blockers'][]='active_plugin_source_unavailable';continue;}
                $dir=dirname($path);$addRoot($dir===WP_PLUGIN_DIR?$path:$dir);
            }
        }
        if(function_exists('wp_get_active_and_valid_themes'))foreach((array)wp_get_active_and_valid_themes() as $theme)$addRoot($theme);
        foreach(['advanced-cache.php','object-cache.php','db.php','sunrise.php'] as $dropin)$addRoot(WP_CONTENT_DIR.'/'.$dropin);
        $out['blockers']=array_merge($out['blockers'],$sourceBlockers);
        $loadedFiles=[];
        $phpExtensions=['php','inc','phtml','module','theme','php5','php7','php8'];
        if(function_exists('get_included_files'))foreach(get_included_files() as $loaded){
            $real=is_string($loaded)?realpath($loaded):false;
            if(!$real||strpos($real,$content.DIRECTORY_SEPARATOR)!==0||!is_file($real)||
                !in_array(strtolower(pathinfo($real,PATHINFO_EXTENSION)),$phpExtensions,true))continue;
            $loadedFiles[$real]=true;$files[$real]=true;
        }
        $skipped=0;
        foreach(array_keys($roots) as $root){
            try{$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));}
            catch(Throwable $e){$out['blockers'][]='source_root_unreadable';continue;}
            try{
                foreach($iterator as $file){
                    if(count($files)>=8000){$skipped++;break;}
                    if($file->isLink()){$out['blockers'][]='source_symlink_not_followed';continue;}
                    if(!$file->isFile()||!in_array(strtolower($file->getExtension()),$phpExtensions,true))continue;
                    $path=$file->getPathname();$parts=explode(DIRECTORY_SEPARATOR,substr($path,strlen($content)+1));
                    if(array_intersect($parts,['.git','node_modules','cache','uploads','languages','tests','test','fixtures','examples','.github','docs']))continue;
                    $files[$path]=true;
                }
            }catch(Throwable $e){$out['blockers'][]='source_tree_traversal_failed';}
        }
        if($skipped)$out['blockers'][]='source_file_budget_exceeded';
        ksort($files,SORT_STRING);$total=0;$unresolved=0;$records=[];$dynamic=[];$fileHashes=[];$rootPrefix=$content.DIRECTORY_SEPARATOR;
        foreach(array_keys($files) as $path){
            if($out['files_scanned']>=8000){$out['blockers'][]='source_file_budget_exceeded';break;}
            $size=@filesize($path);if(!is_int($size)||$size<0||$size>2097152||$size>67108864-$total){$out['blockers'][]='source_byte_or_file_limit';continue;}
            $raw=@file_get_contents($path);if(!is_string($raw)){$out['blockers'][]='source_file_read_failed';continue;}
            $sha=hash('sha256',$raw);$total+=$size;$out['files_scanned']++;$rel=str_replace(DIRECTORY_SEPARATOR,'/',substr($path,strlen($rootPrefix)));
            $parsed=self::parse_direct_template_invocations($raw);if(!$parsed['parse_complete'])$out['blockers'][]='source_parse_incomplete';
            foreach($parsed['invocations'] as $row)$records[]=$row+['source'=>$rel,'source_sha256'=>$sha,'loaded_at_scan'=>isset($loadedFiles[$path])];
            foreach($parsed['dynamic_invocations'] as $row)$dynamic[]=$row+['source'=>$rel,'source_sha256'=>$sha,'loaded_at_scan'=>isset($loadedFiles[$path])];
            $fileHashes[$path]=$sha;
        }
        foreach($fileHashes as $path=>$sha){$again=@hash_file('sha256',$path);if(!is_string($again)||!hash_equals($sha,$again))$out['blockers'][]='source_changed_during_scan';}
        usort($records,static fn($a,$b)=>strcmp($a['source'],$b['source'])?:($a['line']<=>$b['line'])?:($a['ordinal']<=>$b['ordinal']));
        usort($dynamic,static fn($a,$b)=>strcmp($a['source'],$b['source'])?:($a['line']<=>$b['line'])?:($a['ordinal']<=>$b['ordinal']));
        $out['bytes_scanned']=$total;$out['invocations']=$records;$out['dynamic_invocations']=$dynamic;
        $out['literal_invocation_count']=count($records);$out['dynamic_invocation_count']=count($dynamic);
        $out['source_roots_complete']=!$out['blockers'];
        if($dynamic)$out['blockers'][]='computed_template_ids_unresolved';
        $out['state']=!$out['source_roots_complete']?'PARTIAL_ACTIVE_SOURCE_CALL_SCAN':($dynamic?'ACTIVE_SOURCE_CALLS_SCANNED_WITH_DYNAMIC_GAPS':'ACTIVE_SOURCE_CALLS_SCANNED');
        $out['snapshot_sha256']=hash('sha256',serialize([$records,$dynamic,$fileHashes,$out['blockers']]));
        $request_inventory=$out;
        return $out;
    }

    /**
     * Read-only discovery of template render calls stored in WordPress data.
     * Values are never returned; only source identities, hashes and parsed
     * literal/dynamic references leave this method. Bounded queries fail partial.
     */
    public static function persisted_template_invocation_inventory(): array {
        global $wpdb;
        $out=['contract'=>'mad4b.persisted-template-invocations.v1','state'=>'UNRESOLVED',
            'complete'=>false,'authorizing'=>false,'rows_scanned'=>0,'bytes_scanned'=>0,
            'invocations'=>[],'dynamic_invocations'=>[],'blockers'=>[],
            'unscanned_surfaces'=>['third_party_custom_tables','external_snippet_services','runtime_generated_values']];
        if(!is_object($wpdb)||!isset($wpdb->options,$wpdb->posts,$wpdb->postmeta))
            return $out+['reason'=>'wordpress_database_unavailable'];
        $sources=[];
        $scanValue=static function($value,string $source,string $storage)use(&$sources):void{
            $pending=[[$value,0,'root']];$visited=0;
            while($pending){
                [$current,$depth,$path]=array_pop($pending);
                if(++$visited>5000||$depth>12){$sources['budget_exceeded']=true;break;}
                if(is_string($current)){
                    if(strlen($current)>262144){$sources['oversized_value']=true;continue;}
                    if(!preg_match('/(?:elementor-template|get_builder_content|do_shortcode)/i',$current))continue;
                    $hasPhpTag=(bool)preg_match('/<\\?(?:php|=)?/i',$current);
                    $parseSource=$hasPhpTag?$current:"<?php".chr(10).$current;
                    $parsed=MAD4B_SCP_Resource_Dependencies::parse_direct_template_invocations($parseSource);
                    $hash=hash('sha256',$current);
                    $seenShortcodes=[];
                    foreach($parsed['invocations'] as $row){
                        if(!$hasPhpTag)$row['line']=max(1,(int)$row['line']-1);
                        if(strpos((string)$row['method'],'do_shortcode')===0)$seenShortcodes[(string)$row['template_id']]=true;
                        $sources['literal'][]=$row+['storage'=>$storage,'source'=>$source.':'.$path,'value_sha256'=>$hash];
                    }
                    foreach($parsed['dynamic_invocations'] as $row){
                        if(!$hasPhpTag)$row['line']=max(1,(int)$row['line']-1);
                        $sources['dynamic'][]=$row+['storage'=>$storage,'source'=>$source.':'.$path,'value_sha256'=>$hash];
                    }
                    $shortcodePattern='~(?<!\\\\[)\\[elementor-template\\s+id\\s*=\\s*(?:"([1-9][0-9]*)"|\\'([1-9][0-9]*)\\'|([1-9][0-9]*))(?:\\s+css\\s*=\\s*(?:"(?:true|false|1|0)"|\\'(?:true|false|1|0)\\'|(?:true|false|1|0)))?\\s*/?\\](?!\\])~i';
                    $matched=preg_match_all($shortcodePattern,$current,$shortcodes,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
                    if($matched){
                        foreach($shortcodes as $index=>$match){
                            $id=$match[1][0]?:($match[2][0]?:($match[3][0]??''));
                            if($id===''||isset($seenShortcodes[$id]))continue;
                            $offset=(int)$match[0][1];
                            $sources['literal'][]=['method'=>'literal_elementor_template_shortcode',
                                'line'=>substr_count(substr($current,0,$offset),chr(10))+1,'ordinal'=>$index+1,
                                'argument_state'=>'literal_shortcode_template_id','template_id'=>(int)$id,
                                'storage'=>$storage,'source'=>$source.':'.$path,'value_sha256'=>$hash];
                        }
                    }elseif(strpos($current,'[elementor-template')!==false){
                        $sources['dynamic'][]=['method'=>'literal_elementor_template_shortcode',
                            'line'=>1,'ordinal'=>1,'argument_state'=>'unsupported_or_dynamic_shortcode_attributes',
                            'template_id'=>null,'storage'=>$storage,'source'=>$source.':'.$path,'value_sha256'=>$hash];
                    }
                    if(!$parsed['parse_complete'])$sources['parse_incomplete']=true;
                }elseif(is_array($current)){
                    foreach($current as $key=>$child)$pending[]=[$child,$depth+1,$path.'.'.(string)$key];
                }
            }
        };
        try{
            $optionRows=$wpdb->get_results($wpdb->prepare(
                "SELECT option_name, option_value FROM {$wpdb->options}
                 WHERE option_name REGEXP %s ORDER BY option_name LIMIT %d",
                '(snippet|custom.?code|elementor.*code|code.*elementor)',501),ARRAY_A);
            if(!is_array($optionRows)||$wpdb->last_error)$out['blockers'][]='option_inventory_unavailable';
            else{
                if(count($optionRows)>500)$out['blockers'][]='option_inventory_truncated';
                foreach(array_slice($optionRows,0,500) as $row){
                    $name=(string)($row['option_name']??'');$raw=$row['option_value']??'';
                    if(!is_string($raw))continue;
                    if(strlen($raw)>1048576){$out['blockers'][]='option_value_oversized';continue;}
                    $out['bytes_scanned']+=strlen($raw);$out['rows_scanned']++;
                    $decoded=(function_exists('is_serialized')&&is_serialized($raw))?@unserialize($raw,['allowed_classes'=>false]):$raw;
                    $scanValue($decoded,'option:'.$name,'option');
                }
            }
            $postRows=$wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_type, post_content FROM {$wpdb->posts}
                 WHERE post_status NOT IN ('trash','auto-draft')
                   AND (post_type REGEXP %s OR post_content LIKE %s)
                 ORDER BY ID LIMIT %d",
                '(snippet|code)', '%elementor-template%',1001),ARRAY_A);
            if(!is_array($postRows)||$wpdb->last_error)$out['blockers'][]='post_content_inventory_unavailable';
            else{
                if(count($postRows)>1000)$out['blockers'][]='post_content_inventory_truncated';
                foreach(array_slice($postRows,0,1000) as $row){
                    $id=(int)($row['ID']??0);$raw=$row['post_content']??'';
                    if($id<1||!is_string($raw))continue;
                    if(strlen($raw)>1048576){$out['blockers'][]='post_content_oversized';continue;}
                    $out['bytes_scanned']+=strlen($raw);$out['rows_scanned']++;
                    $scanValue($raw,'post:'.$id.':'.(string)($row['post_type']??''),'post_content');
                }
            }
            $metaRows=$wpdb->get_results($wpdb->prepare(
                "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
                 WHERE meta_key REGEXP %s
                    OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s
                 ORDER BY meta_id LIMIT %d",
                '(snippet|custom.?code|elementor.*code|code.*elementor)',
                '%get_builder_content%','%do_shortcode%','%elementor-template%',1001),ARRAY_A);
            if(!is_array($metaRows)||$wpdb->last_error)$out['blockers'][]='postmeta_inventory_unavailable';
            else{
                if(count($metaRows)>1000)$out['blockers'][]='postmeta_inventory_truncated';
                foreach(array_slice($metaRows,0,1000) as $row){
                    $id=(int)($row['post_id']??0);$key=(string)($row['meta_key']??'');$raw=$row['meta_value']??'';
                    if($id<1||!is_string($raw))continue;
                    if(strlen($raw)>1048576){$out['blockers'][]='postmeta_value_oversized';continue;}
                    $out['bytes_scanned']+=strlen($raw);$out['rows_scanned']++;
                    $decoded=(function_exists('is_serialized')&&is_serialized($raw))?@unserialize($raw,['allowed_classes'=>false]):$raw;
                    $scanValue($decoded,'postmeta:'.$id.':'.$key,'postmeta');
                }
            }
        }catch(Throwable $e){$out['blockers'][]='persisted_source_scan_failed';}
        if(!empty($sources['budget_exceeded']))$out['blockers'][]='nested_value_budget_exceeded';
        if(!empty($sources['oversized_value']))$out['blockers'][]='nested_value_oversized';
        if(!empty($sources['parse_incomplete']))$out['blockers'][]='persisted_source_parse_incomplete';
        $literal=$sources['literal']??[];$dynamic=$sources['dynamic']??[];
        usort($literal,static fn($a,$b)=>strcmp($a['source'],$b['source'])?:($a['line']<=>$b['line'])?:($a['ordinal']<=>$b['ordinal']));
        usort($dynamic,static fn($a,$b)=>strcmp($a['source'],$b['source'])?:($a['line']<=>$b['line'])?:($a['ordinal']<=>$b['ordinal']));
        $out['invocations']=$literal;$out['dynamic_invocations']=$dynamic;
        $out['literal_invocation_count']=count($literal);$out['dynamic_invocation_count']=count($dynamic);
        $out['state']=$out['blockers']?'PARTIAL_PERSISTED_SOURCE_SCAN':($dynamic?'PERSISTED_CALLS_SCANNED_WITH_DYNAMIC_GAPS':'PERSISTED_CALLS_SCANNED');
        $out['snapshot_sha256']=hash('sha256',serialize([$literal,$dynamic,$out['rows_scanned'],$out['bytes_scanned'],$out['blockers']]));
        return $out;
    }

    /** Walk saved nested content, without treating arbitrary attributes,
     * dynamic binding payloads or presentation classes as shortcode controls. */
    private static function nested_shortcode_edges(array &$edges,$from,array $settings,string $path,array $skip=[],int $depth=0):void {
        if($depth>40)return;
        $dynamic=is_array($settings['__dynamic__']??null)?$settings['__dynamic__']:[];
        foreach($settings as $key=>$value){
            if($key==='__dynamic__'||in_array($key,$skip,true)||!empty($dynamic[$key]))continue;
            $next=$path.'.'.$key;
            if(is_array($value)){
                self::nested_shortcode_edges($edges,$from,$value,$next,[],$depth+1);
            }elseif(is_string($key)&&preg_match('/(?:^|_)(?:shortcode|html|editor|text|content|description)(?:$|_)/D',$key)){
                foreach(self::native_template_shortcode_refs($value) as $index=>$ref)
                    self::edge($edges,$from,'elementor_template','id',$ref,$next.'.'.$index,'literal_elementor_template_shortcode');
            }
        }
    }
	private static function widgets( array &$edges, $from, array $nodes, array $widget_contracts, array &$signals, $path = 'elements' ) {
		foreach ( $nodes as $i => $n ) {
			if ( ! is_array( $n ) ) continue;
			$p = $path . '.' . $i;
			$s = $n['settings'] ?? array();
			if ( 'jet-listing-grid' === ( $n['widgetType'] ?? '' ) && is_array( $s ) ) {
				if ( empty( $s['__dynamic__']['lisitng_id'] ) ) self::edge( $edges, $from, 'listing', 'id', $s['lisitng_id'] ?? '', $p . '.lisitng_id', 'listing_grid_native_control' );
				if ( filter_var( $s['custom_query'] ?? false, FILTER_VALIDATE_BOOLEAN ) && empty( $s['__dynamic__']['custom_query'] ) && empty( $s['__dynamic__']['custom_query_id'] ) ) self::edge( $edges, $from, 'query', 'id', $s['custom_query_id'] ?? '', $p . '.custom_query_id', 'listing_grid_enabled_query' );
			}
			if ( is_array( $s ) ) {
				$type = $n['widgetType'] ?? '';
                // Native literal Template control; the existing graph resolves
                // only local typed identities. Dynamic values stay unverified.
                if ('template' === $type && empty($s['__dynamic__']['template_id'])) {
                    $ref=$s['template_id']??null;
                    if ((is_int($ref)||is_string($ref)) && preg_match('/^[1-9][0-9]*$/D',(string)$ref) && (string)(int)$ref===(string)$ref)
                        self::edge($edges,$from,'elementor_template','id',$ref,$p.'.template_id','template_widget_native_control');
                }
                if ('shortcode' === $type && empty($s['__dynamic__']['shortcode']) && is_string($s['shortcode']??null)
                    && preg_match('/^\s*\[elementor-template\s+id\s*=\s*(?:"([1-9][0-9]*)"|\'([1-9][0-9]*)\'|([1-9][0-9]*))\s*\]\s*$/D',$s['shortcode'],$match)) {
                    $ref=$match[1]?:($match[2]?:$match[3]);
                    if ((string)(int)$ref===$ref)
                        self::edge($edges,$from,'elementor_template','id',$ref,$p.'.shortcode','literal_elementor_template_shortcode');
                }
                elseif (in_array($type,['shortcode','text-editor'],true)) {
                    $control=$type==='shortcode'?'shortcode':'editor';
                    if(empty($s['__dynamic__'][$control]))
                        foreach(self::native_template_shortcode_refs($s[$control]??null) as $index=>$ref)
                            self::edge($edges,$from,'elementor_template','id',$ref,$p.'.'.$control.'.'.$index,'literal_elementor_template_shortcode');
                }

                $skip=$type==='shortcode'?['shortcode']:($type==='text-editor'?['editor']:[]);
                self::nested_shortcode_edges($edges,$from,$s,$p,$skip);

				if ( isset( $widget_contracts[$type]['filter_id'] ) && empty( $s['__dynamic__']['filter_id'] ) ) foreach ( (array) ( $s['filter_id'] ?? array() ) as $i=>$id ) self::edge( $edges, $from, 'smart_filter', 'id', $id, $p . '.filter_id.' . $i, 'registered_widget_filter_control' );
				if ( isset( $widget_contracts[$type]['content_provider'] ) && empty( $s['__dynamic__']['content_provider'] ) && ! empty( $s['content_provider'] ) && is_string( $s['content_provider'] ) ) {
					$key = $s['content_provider']; $signals['provider_references'][$key] = ( $signals['provider_references'][$key] ?? 0 ) + 1;
				}
				$signals['dynamic_bindings'] += is_array( $s['__dynamic__'] ?? null ) ? count( $s['__dynamic__'] ) : 0;
			}
			if ( is_array( $n['elements'] ?? null ) ) self::widgets( $edges, $from, $n['elements'], $widget_contracts, $signals, $p . '.elements' );
		}
	}

    /** Reuse the authored native widget parser without invoking administrative
     * inventory discovery. Only literal typed references are returned. */
    public static function authored_document_references(array $nodes): array {
        $edges=[];$signals=['provider_references'=>[],'dynamic_bindings'=>0];
        self::widgets($edges,'document',$nodes,[],$signals);
        return array_values(array_filter($edges,static function($edge){
            return in_array($edge['evidence']??null,['template_widget_native_control',
                'literal_elementor_template_shortcode','listing_grid_native_control'],true)
                && in_array($edge['target_family']??null,['elementor_template','listing'],true)
                && preg_match('/^[1-9][0-9]*$/D',$edge['reference']??'')
                && (string)(int)$edge['reference']===$edge['reference'];
        }));
    }

    /** Exact native registry contracts, shared by definition and authored consumers. */
    private static function native_filter_widget_contracts():array {
		$widget_contracts = array();
		if ( function_exists('jet_smart_filters') && class_exists('\\Elementor\\Plugin',false) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name=>$w ) {
				if ( ! is_a( $w, 'Elementor\\Jet_Smart_Filters_Base_Widget' ) ) continue;
				$c = MAD4B_SCP_Elementor_Control_Discovery::definitions($w);
				if ( ( $c['filter_id']['query']['post_type'] ?? null ) === jet_smart_filters()->post_type->slug() ) $widget_contracts[$name]['filter_id'] = true;
				if ( isset( $c['content_provider'] ) ) $widget_contracts[$name]['content_provider'] = true;
			}
		}
        return $widget_contracts;
    }

    /** Literal native filter bindings, including zero-result pages whose
     * authored controls are present but whose listing rendered no objects. */
    public static function authored_filter_consumer_references(array $nodes):array {
        return self::filter_consumer_references($nodes,self::native_filter_widget_contracts());
    }
    private static function filter_consumer_references(array $nodes,array $contracts):array {
        $edges=[];$signals=['provider_references'=>[],'dynamic_bindings'=>0];
        self::widgets($edges,'document',$nodes,$contracts,$signals);
        $refs=[];
        foreach($edges as $edge){
            if(($edge['target_family']??null)!=='smart_filter'||($edge['evidence']??null)!=='registered_widget_filter_control')continue;
            $ref=$edge['reference']??null;
            if(is_string($ref)&&preg_match('/^[1-9][0-9]*$/D',$ref)&&(string)(int)$ref===$ref)$refs[(int)$ref]=true;
        }
        $ids=array_keys($refs);sort($ids,SORT_NUMERIC);
        return ['filter_ids'=>$ids,'native_contracts_available'=>(bool)$contracts,
            'dynamic_bindings'=>$signals['dynamic_bindings'],'document_references'=>self::authored_document_references($nodes),'complete_graph'=>false];
    }

    /** Reverse document closure from literal filter roots. Typed edges keep
     * a template ID from being confused with a listing or ordinary post. */
    public static function project_filter_consumers(array $documents,array $filter_ids):array {
        $roots=array_fill_keys($filter_ids,true);$direct=[];$reverse=[];$unknown=0;
        foreach($documents as $id=>$document){
            foreach($document['filter_ids']??[] as $fid){
                if(isset($roots[$fid]))$direct[$id]=true;else $unknown++;
            }
            foreach($document['document_references']??[] as $ref){
                $target=(int)($ref['reference']??0);$family=$ref['target_family']??null;
                $expected=$family==='elementor_template'?'template':($family==='listing'?'listing':null);
                if(!$expected||($documents[$target]['kind']??null)!==$expected){$unknown++;continue;}
                $reverse[$target][$id]=true;
            }
        }
        $seen=$direct;$queue=array_keys($direct);sort($queue,SORT_NUMERIC);
        for($i=0;$i<count($queue);$i++){
            foreach(array_keys($reverse[$queue[$i]]??[]) as $consumer){
                if(isset($seen[$consumer]))continue;
                $seen[$consumer]=true;$queue[]=$consumer;
            }
        }
        $deps=[];$rows=[];
        foreach(array_keys($seen) as $id){
            $kind=$documents[$id]['kind'];
            $rows[$id]=['kind'=>$kind,'direct'=>isset($direct[$id])];
            if(in_array($kind,['post','template','listing'],true))$deps[$kind.':'.$id]=true;
            else $unknown++;
        }
        ksort($rows,SORT_NUMERIC);$deps=array_keys($deps);sort($deps,SORT_STRING);
        return ['consumers'=>$rows,'dependencies'=>$deps,'direct_consumers'=>count($direct),
            'transitive_consumers'=>count($seen)-count($direct),'unresolved_references'=>$unknown,
            'coverage_complete'=>false,'runtime_effect_verified'=>false];
    }

    /** Explicit administrative inventory. Does not evaluate or render widgets,
     * execute queries, or infer missing pages from an empty runtime result. */
    public static function discover_index_filter_consumers(array $budget):array {
        $base=['contract'=>'mad4b.index-filter-consumers.v1','state'=>'UNRESOLVED',
            'coverage_complete'=>false,'runtime_effect_verified'=>false,'authorizing'=>false];
        try{
            if(!current_user_can('manage_options')||!function_exists('jet_smart_filters'))
                return $base+['reason'=>'native_registry_unavailable'];
            foreach(['documents','filters','bytes','nodes'] as $field)
                if(!is_int($budget[$field]??null)||$budget[$field]<1||$budget[$field]===PHP_INT_MAX)
                    return $base+['reason'=>'invalid_consumer_budget'];
            $contracts=self::native_filter_widget_contracts();
            if(!$contracts)return $base+['reason'=>'native_widget_contracts_unavailable'];
            $slug=jet_smart_filters()->post_type->slug();
            if(!is_string($slug)||!preg_match('/^[a-z0-9_-]+$/D',$slug))
                return $base+['reason'=>'native_filter_identity_unavailable'];
            global $wpdb;
            $filters=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish' AND post_password='' ORDER BY ID LIMIT %d",$slug,$budget['filters']+1));
            if(!is_array($filters)||$wpdb->last_error)return $base+['reason'=>'filter_inventory_unavailable'];
            if(count($filters)>$budget['filters'])return $base+['reason'=>'filter_budget_exceeded'];
            $filters=array_map('intval',$filters);
            if(in_array(0,$filters,true)||count(array_unique($filters))!==count($filters))return $base+['reason'=>'filter_identity_unqualified'];
            $listing_type=null;
            if(function_exists('jet_engine')){
                $listing_type=jet_engine()->listings->post_type->slug();
            }
            $rows=$wpdb->get_results($wpdb->prepare("SELECT p.ID,p.post_type FROM {$wpdb->posts} p
                WHERE p.post_status='publish' AND p.post_password=''
                AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_elementor_data')
                ORDER BY p.ID LIMIT %d",$budget['documents']+1),ARRAY_A);
            if(!is_array($rows)||$wpdb->last_error)return $base+['reason'=>'document_inventory_unavailable'];
            $truncated=count($rows)>$budget['documents'];$rows=array_slice($rows,0,$budget['documents']);
            $documents=[];$unresolved=0;$dynamic=0;$bytes=0;$nodes_seen=0;
            foreach($rows as $row){
                $id=(int)($row['ID']??0);$type=$row['post_type']??null;
                if($id<1||!is_string($type)||isset($documents[$id])){$unresolved++;continue;}
                $kind=$type==='elementor_library'?'template':($type===$listing_type?'listing':
                    (is_post_type_viewable($type)?'post':null));
                if(!$kind){$unresolved++;continue;}
                $raw=get_post_meta($id,'_elementor_data',true);
                if(!is_string($raw)||strlen($raw)>$budget['bytes']-$bytes){$truncated=true;break;}
                $bytes+=strlen($raw);
                $tree=json_decode($raw,true,64);
                if(!is_array($tree)||!array_is_list($tree)){$unresolved++;continue;}
                $pending=$tree;$valid=true;$exhausted=false;
                while($pending){
                    $node=array_pop($pending);
                    if(++$nodes_seen>$budget['nodes']){$truncated=true;$exhausted=true;$valid=false;break;}
                    if(!is_array($node)||!is_array($node['elements']??[])){$valid=false;break;}
                    foreach($node['elements']??[] as $child)$pending[]=$child;
                }
                if($exhausted)break;
                if(!$valid){$unresolved++;continue;}
                $refs=self::filter_consumer_references($tree,$contracts);
                $dynamic+=$refs['dynamic_bindings'];
                $documents[$id]=['kind'=>$kind,'filter_ids'=>$refs['filter_ids'],'document_references'=>$refs['document_references']];
            }
            $projection=self::project_filter_consumers($documents,$filters);
            return array_replace($base,$projection,['state'=>'CONSUMER_CANDIDATES_DISCOVERED',
                'filter_count'=>count($filters),'documents_scanned'=>count($documents),
                'inventory_truncated'=>$truncated,'unresolved_documents'=>$unresolved,
                'dynamic_binding_observations'=>$dynamic,
                'requires_native_display_condition_verification'=>true]);
        }catch(Throwable $e){return $base+['reason'=>'consumer_discovery_unavailable'];}
    }


	/** Expression references are observed candidates, not proven active runtime dependencies. */
	private static function expressions(array &$edges,$key,$value,array $registry,$manager,array &$signals,$prefix) {
		$r=MAD4B_SCP_Dynamic_Expression_Intelligence::scan($value,$registry,$manager);
		$signals['expression_opaque']+=$r['opaque_count'];
		$signals['expression_unresolved_value']+=$r['unresolved_reference_count'];
		foreach($r['references'] as $i=>$ref){
			// Structured path retains escaped keys and occurrence index, even for composite strings.
			self::edge($edges,$key,$ref['family'],'id',$ref['local_id'],$prefix.':'.wp_json_encode($ref['path']).'#'.$i,'dynamic_expression_reference_candidate');
		}
	}
    /** Diagnostic reverse paths within the observed local definition graph.
     * A shortest predecessor chain is evidence of a candidate consumer,
     * not of route visibility, runtime membership or execution authority. */
    public static function observed_reverse_impact(string $root,array $nodes,array $edges):array {
        $out=['root'=>$root,'consumers'=>[],'family_counts'=>[],
            'complete_graph'=>false,'runtime_effect_verified'=>false,'authorizing'=>false];
        if(!isset($nodes[$root]))return $out;
        $reverse=[];
        foreach($edges as $e){
            $from=$e['from']??null;$to=$e['to']??null;
            if(!is_string($from)||!is_string($to)||!isset($nodes[$from],$nodes[$to])
                ||($e['state']??null)!=='local_identity_resolved')continue;
            $candidate=['via'=>$to,'basis'=>$e['evidence']??'','path'=>$e['path']??''];
            if(!isset($reverse[$to][$from])||strcmp(serialize($candidate),serialize($reverse[$to][$from]))<0)
                $reverse[$to][$from]=$candidate;
        }
        foreach($reverse as &$group)ksort($group,SORT_STRING);
        unset($group);
        $distance=[$root=>0];$pending=[$root];
        for($i=0;$i<count($pending);++$i){
            $target=$pending[$i];
            foreach($reverse[$target]??[] as $consumer=>$proof){
                if(isset($distance[$consumer]))continue;
                $distance[$consumer]=$distance[$target]+1;
                $pending[]=$consumer;
                $family=(string)($nodes[$consumer]['family']??'unknown');
                $out['consumers'][]=['node'=>$consumer,'family'=>$family,
                    'distance'=>$distance[$consumer],'via'=>$proof['via'],
                    'basis'=>$proof['basis'],'source_path'=>$proof['path'],
                    'runtime_effect_verified'=>false];
                $out['family_counts'][$family]=($out['family_counts'][$family]??0)+1;
            }
        }
        ksort($out['family_counts'],SORT_STRING);
        return $out;
    }

	/** Dependency-first ordering of observed local edges only. Residual includes cycles and their consumers. */
	public static function order( array $nodes, array $edges ) {
		$requires = array_fill_keys( $nodes, array() ); $dependents = $requires;
		foreach ( $edges as $e ) {
			$a = $e['from'] ?? null; $b = $e['to'] ?? null;
			if ( null === $a || null === $b || ! isset( $requires[$a], $requires[$b] ) ) continue;
			$requires[$a][$b] = true; $dependents[$b][$a] = true;
		}
		$ready = array(); $layers = array(); $done = array();
		foreach ( $requires as $n=>$deps ) if ( ! $deps ) $ready[] = $n;
		while ( $ready ) {
			sort( $ready, SORT_STRING ); $layers[] = $ready; $next = array();
			foreach ( $ready as $n ) {
				$done[$n] = true;
				foreach ( $dependents[$n] as $consumer=>$_ ) {
					unset( $requires[$consumer][$n] );
					if ( ! $requires[$consumer] ) $next[$consumer] = true;
				}
			}
			$ready = array_keys( $next );
		}
		$residual = array_diff_key( $requires, $done );
		// Tarjan on the residual distinguishes real cycles from blocked downstream consumers.
		$idx = array(); $low = array(); $stack = array(); $on = array(); $cycles = array(); $serial = 0;
		$visit = static function($n) use (&$visit,&$idx,&$low,&$stack,&$on,&$cycles,&$serial,$residual) {
			$idx[$n] = $low[$n] = $serial++; $stack[] = $n; $on[$n] = true;
			foreach ( $residual[$n] as $b=>$_ ) {
				if ( ! isset( $idx[$b] ) ) { $visit($b); $low[$n] = min($low[$n],$low[$b]); }
				elseif ( isset($on[$b]) ) $low[$n] = min($low[$n],$idx[$b]);
			}
			if ( $low[$n] === $idx[$n] ) {
				$group = array(); do { $b = array_pop($stack); unset($on[$b]); $group[] = $b; } while ( $b !== $n );
				if ( count($group)>1 || isset($residual[$n][$n]) ) { sort($group,SORT_STRING); $cycles[]=$group; }
			}
		};
		foreach ( array_keys($residual) as $n ) if (!isset($idx[$n])) $visit($n);
		$cycle_nodes = array(); foreach ($cycles as $group) foreach($group as $n) $cycle_nodes[$n]=true;
		$blocked = array_keys(array_diff_key($residual,$cycle_nodes)); sort($blocked,SORT_STRING);
		usort($cycles,static fn($a,$b)=>strcmp($a[0],$b[0]));
		return array('layers'=>$layers,'ordered_count'=>count($done),'cycles'=>$cycles,'cycle_node_count'=>count($cycle_nodes),'blocked_by_cycle'=>$blocked,'execution_ready'=>false);
	}

	/** Condense SCCs without removing original edges. Phase candidates are advisory, not save capabilities. */
	public static function group_plan( array $nodes, array $edges ) {
		$ordered = self::order( $nodes, $edges );
		$groups = array(); $owners = array();
		$register = static function( array $members, $cyclic ) use ( &$groups, &$owners ) {
			sort( $members, SORT_STRING );
			$id = 'group:' . hash( 'sha256', serialize( $members ) );
			$groups[$id] = array( 'members'=>$members, 'cyclic'=>$cyclic, 'prerequisite_groups'=>array(), 'internal_references'=>array(), 'unresolved_references'=>array(), 'external_object_references'=>0 );
			foreach ( $members as $n ) $owners[$n] = $id;
		};
		foreach ( $ordered['cycles'] as $members ) $register( $members, true );
		foreach ( $nodes as $n ) if ( ! isset( $owners[$n] ) ) $register( array( $n ), false );
		$links = array(); $binding_candidates = 0; $unknown_internal = 0; $expression_review=array();
		foreach ( $edges as $e ) {
			$a = $e['from'] ?? ''; $b = $e['to'] ?? null;
			if ( ! isset( $owners[$a] ) ) continue;
			$g = $owners[$a];
			if(($e['evidence']??'')==='dynamic_expression_reference_candidate')$expression_review[$g]=true;
			if ( null === $b || ! isset( $owners[$b] ) ) {
				if ( 'registered_wordpress_object_outside_inventory' === ( $e['state'] ?? '' ) ) ++$groups[$g]['external_object_references'];
				else $groups[$g]['unresolved_references'][] = $e;
				continue;
			}
			$h = $owners[$b];
			if ( $g !== $h ) {
				$groups[$g]['prerequisite_groups'][$h] = true;
				$links[$g][$h] = true;
				continue;
			}
			// A field options source can be a late-binding candidate. Whether the native editor
			// accepts temporary omission is a distinct provider qualification, never inferred here.
			$late = 'field_option_source' === ( $e['evidence'] ?? '' );
			$reference = $e;
			$reference['phase_candidate'] = $late ? 'deferred_binding_review' : 'native_prerequisite_review';
			$reference['defer_qualified'] = false;
			$groups[$g]['internal_references'][] = $reference;
			if ( $late ) ++$binding_candidates; else ++$unknown_internal;
		}
		$condensed = array();
		foreach ( $links as $a=>$targets ) foreach ( $targets as $b=>$_ ) $condensed[] = array( 'from'=>$a, 'to'=>$b );
		$plan = self::order( array_keys( $groups ), $condensed );
		$layer_sizes = array(); $cycle_groups = array(); $blocked = array();
		foreach ( $plan['layers'] as $i=>$layer ) {
			$size = 0;
			foreach ( $layer as $g ) {
				$r = &$groups[$g]; $size += count($r['members']);
				$r['prerequisite_groups'] = array_keys($r['prerequisite_groups']); sort($r['prerequisite_groups'], SORT_STRING);
				$reasons = array();
				if ( $r['cyclic'] ) $reasons[] = 'native_cycle_split_unqualified';
				if(isset($expression_review[$g]))$reasons[]='expression_runtime_review';
				if ( $r['unresolved_references'] ) $reasons[] = 'unresolved_reference';
				if ( $r['external_object_references'] ) $reasons[] = 'external_provider_review';
				foreach ( $r['prerequisite_groups'] as $dep ) if ( isset($blocked[$dep]) ) { $reasons[] = 'prerequisite_group_review'; break; }
				if ( $reasons ) $blocked[$g] = true;
				$r['review_reasons'] = $reasons;
				$r['layer'] = $i + 1;
				$r['phases'] = $r['cyclic'] ? array('resolve_existing_identities','qualify_base_definition_and_deferred_bindings','reconcile_base_definitions','resolve_internal_references','verify_complete_group','review_activation') : array('resolve_identity','review_definition_plan','verify_resource');
				$r['execution_ready'] = false;
				if ( $r['cyclic'] ) {
					$base_edges = array_values(array_filter($r['internal_references'],static fn($e)=>$e['phase_candidate']!=='deferred_binding_review'));
					$base_order = self::order($r['members'],$base_edges);
					$r['hypothetical_base_order'] = array('layers'=>$base_order['layers'],'remaining_cycles'=>$base_order['cycles'],'ordered_count'=>$base_order['ordered_count'],'deferred_reference_count'=>count($r['internal_references'])-count($base_edges),'provider_qualification_required'=>true,'execution_ready'=>false);
					$cycle_groups[$g] = $r;
				}
				unset($r);
			}
			$layer_sizes[] = $size;
		}
		ksort($groups,SORT_STRING); ksort($cycle_groups,SORT_STRING);
		return array('contract'=>'mad4b.resource-group-plan.v1','group_count'=>count($groups),'ordered_group_count'=>$plan['ordered_count'],'ordered_resource_count'=>array_sum($layer_sizes),'layer_sizes'=>$layer_sizes,'cyclic_groups'=>array_values($cycle_groups),'binding_review_candidates'=>$binding_candidates,'internal_prerequisite_review'=>$unknown_internal,'groups_requiring_review'=>count($blocked),'groups'=>$groups,'group_layers'=>$plan['layers'],'all_edges_preserved'=>true,'complete_graph'=>false,'execution_ready'=>false,'authorizing'=>false);
	}

	/** Read-only instance discovery; existing definition graph stays separate. */
	/** Bounded breadth-first traversal of verified post endpoints.
	 * Membership links are not mutation prerequisites or execution order.
	 */
	private static function walk_post_instances(string $id,array $lease,int $depth,bool $typed=false):array {
		$root='wordpress.post:'.$id;$queue=[['wordpress.post',$id,0]];$queued=[$root=>true];
		$nodes=[];$links=[];$expanded=[];$blockers=[];$declarations=[];
		while($queue){
			[$type,$post,$level]=array_shift($queue);$from=$type.':'.$post;
			$direct=$typed?MAD4B_SCP_Resource_Registry::inspect_owned_typed_dependencies($type,$post,$lease):MAD4B_SCP_Resource_Registry::inspect_owned_post_dependencies($post,$lease,true);
			if(($direct['state']??null)!=='DIRECT_CANDIDATES_OBSERVED')return ['state'=>'READBACK_UNAVAILABLE'];
			$expanded[$from]=$level;
			if($typed)$declarations[$from]=$direct['root_declaration'];
			foreach($direct['blockers'] as $b)$blockers[$from.':'.$b]=true;
			foreach($direct['members'] as $m){
				$key=$m['resource_type'].':'.$m['resource_id'];
				if(!isset($nodes[$key])){
					if(count($nodes)>=20){$blockers['global_candidate_limit']=true;continue;}
					$nodes[$key]=['resource_type'=>$m['resource_type'],'resource_id'=>$m['resource_id']];
				}
				if($key!==$from)$links[$from.'>'.$key]=['from'=>$from,'to'=>$key,'basis'=>$m['basis']];
				if(!in_array($m['resource_type'],$typed?['wordpress.post','wordpress.term','jetengine.cct']:['wordpress.post'],true)||isset($queued[$key]))continue;
				if($level>=$depth){$blockers['depth_frontier']=true;continue;}
				$queued[$key]=true;$queue[]=[$m['resource_type'],$m['resource_id'],$level+1];
			}
		}
		ksort($nodes,SORT_STRING);ksort($links,SORT_STRING);ksort($expanded,SORT_STRING);ksort($blockers,SORT_STRING);ksort($declarations,SORT_STRING);
		return ['state'=>'RECURSIVE_CANDIDATES_OBSERVED','root'=>$root,'members'=>array_values($nodes),
			'membership_links'=>array_values($links),($typed?'expanded_resources':'expanded_posts')=>$expanded,'blockers'=>array_keys($blockers),
			'depth_limit'=>$depth,'recursive'=>true,'effect_closure_verified'=>false,'authorizing'=>false]+($typed?['expanded_declarations'=>$declarations]:[]);
	}
	public static function observe_typed_instance_graph(string $id,int $depth=2):array {
		return self::observe_post_instance_internal($id,$depth,true);
	}
	/** Discover a bounded union and reuse the original typed physical set
	 * reader. Current related resources are not proven operation effects. */
	public static function observe_cross_storage_candidates(array $roots,int $depth=1):array {
		$out=['contract'=>'mad4b.cross-storage-candidate-evidence.v1','state'=>'READBACK_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'snapshot_certified'=>false,
			'effect_closure_verified'=>false,'causal_effect_verified'=>false];
		$reader='MAD4B_Company_Exact_Resource_Evidence_V1';
		if(!current_user_can('manage_options')||!array_is_list($roots)||!$roots||count($roots)>20||
			$depth<0||$depth>3||!is_callable([$reader,'observe_committed_resource_set']))return $out;
		foreach($roots as $id)if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',$id))return $out;
		if(count(array_unique($roots))!==count($roots))return $out;
		sort($roots,SORT_STRING);
		$read=static function()use($roots,$depth){
			$graphs=[];$members=[];$blockers=[];
			foreach($roots as $id){
				$g=self::observe_typed_instance_graph($id,$depth);
				if(($g['state']??null)!=='RECURSIVE_CANDIDATES_OBSERVED')return null;
				$graphs[$id]=$g;
				foreach($g['members'] as $m)$members[$m['resource_type'].':'.$m['resource_id']]=$m;
				foreach($g['blockers'] as $b)$blockers[$id.':'.$b]=true;
			}
			ksort($members,SORT_STRING);ksort($blockers,SORT_STRING);
			return ['graphs'=>$graphs,'members'=>array_values($members),'blockers'=>array_keys($blockers)];
		};
		$before=$read();if($before===null)return $out;
		$out['root_ids']=$roots;$out['depth_limit']=$depth;$out['candidate_members']=$before['members'];$out['discovery_blockers']=$before['blockers'];
		$out['discovery_sha256']=hash('sha256',serialize($before));
		if(count($before['members'])>20){$out['state']='CANDIDATE_SET_LIMIT';return $out;}
		$sample=$reader::observe_committed_resource_set($before['members']);
		if($before!==$read()){$out['state']='DISCOVERY_CHANGED';return $out;}
		if(($sample['state']??null)!=='PHYSICAL_SET_SAMPLE_OBSERVED'){
			$out['state']='CANDIDATE_PHYSICAL_READBACK_UNAVAILABLE';
			$out['physical_reader_state']=$sample['state']??'UNKNOWN';
			return $out;
		}
		$out['state']='CANDIDATE_PHYSICAL_SET_OBSERVED';
		$out['physical_observation']=$sample;
		$out['observation_sha256']=hash('sha256',serialize($out));
		return $out;
	}
	public static function observe_post_instance_graph(string $id,int $depth=2):array {
		return self::observe_post_instance_internal($id,$depth);
	}
	public static function observe_post_instance(string $id):array {
		return self::observe_post_instance_internal($id,null);
	}
	private static function observe_post_instance_internal(string $id,?int $depth,bool $typed=false):array {
		$out=['contract'=>$typed?'mad4b.resource-typed-instance-dependencies.v1':($depth===null?'mad4b.resource-direct-instance-dependencies.v1':'mad4b.resource-recursive-instance-dependencies.v1'),'state'=>'READBACK_UNAVAILABLE',
			'authorizing'=>false,'effect_closure_verified'=>false,'execution_ready'=>false,'snapshot_certified'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';$schema='MAD4B_SCP_Schema';
		if(($depth!==null&&($depth<0||$depth>3))||!current_user_can('manage_options')||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||
			!is_callable([$guard,'assert_no_external_transaction'])||$guard::assert_no_external_transaction()!==true||
			!is_callable([$schema,'wordpress_term_resource_storage_status']))return $out;
		$before=$schema::wordpress_term_resource_storage_status();if(empty($before['ready']))return $out;
		$lease=$guard::begin('resource_direct_dependencies',['outbox'],true);
		if(is_wp_error($lease))return $out;
		$sample=null;$closed=false;
		try{
			$read=static fn()=>$depth===null?MAD4B_SCP_Resource_Registry::inspect_owned_post_dependencies($id,$lease):self::walk_post_instances($id,$lease,$depth,$typed);
			$sample=$read();if($sample!==$read())$sample=null;
			$after=$schema::wordpress_term_resource_storage_status();
			if(empty($after['ready'])||$before['observation_sha256']!==$after['observation_sha256'])$sample=null;
		}catch(Throwable $e){$sample=null;}
		finally{$closed=$guard::rollback($lease)===true;}
		if(!$closed){$out['state']='READBACK_TRANSACTION_UNCERTAIN';return $out;}
		if(($sample['state']??null)!==($depth===null?'DIRECT_CANDIDATES_OBSERVED':'RECURSIVE_CANDIDATES_OBSERVED'))return $out;
		$out=array_replace($out,$sample);
		$out['observation_sha256']=hash('sha256',serialize($out));
		return $out;
	}
	/** Reverse definition-reference projection; never executes a query,
	 * expands a dynamic expression or infers affected result membership. */
	/** Match only registered, physically observed instance targets.
	 * Table-level readership is broader than field/row impact. Shared
	 * relation tables intentionally retain all observed relation owners.
	 */
	private static function sql_storage_edges(array &$edges,string $from,array $dependencies,array $families,array $nodes,array $slugs):void {
		foreach($dependencies as $dep){
			if(($dep['kind']??null)!=='sql_table_candidate')continue;
			foreach($families as $f){
				$physical=$f['physical_storage_observation']??[];
				foreach($physical['targets']??[] as $t){
					if(($t['state']??null)!=='TABLE_OBSERVED'||($t['table']??null)!==$dep['key'])continue;
					$selector=$t['selector']??[];$role=$t['role']??null;$family=$f['family']??null;
					$kind=null;$reference=null;$mode='slug';
					if($family==='content_type'&&$role==='content_rows'){
						$kind='content_type';$reference=$selector['instance']??null;
						if(!is_string($reference)||$reference==='')continue;
						$matches=$slugs[$kind][$reference]??[];
						if(count($matches)!==1||$matches[0]!==$kind.':'.($selector['definition_id']??''))continue;
					}elseif($family==='post_type'&&$role==='custom_metadata_rows'&&($selector['object_type']??null)==='post'&&
						($selector['binding_observation']['state']??null)==='MATCHING_NATIVE_OWNER_FIELD_DECLARATION'){
						$kind='post_type';$reference=$selector['object_slug']??null;
						if(!is_string($reference)||count($slugs[$kind][$reference]??[])!==1)continue;
					}elseif($family==='relation'&&in_array($role,['relation_edges','relation_metadata'],true)){
						$kind='relation';$reference=$selector['relation_id']??null;$mode='id';
						if(!isset($nodes[$kind.':'.$reference]))continue;
					}else continue;
					$n=count($edges);
					self::edge($edges,$from,$kind,$mode,$reference,'sql.'.$dep['path'],'query_physical_table_owner_candidate');
					if(count($edges)>$n)$edges[$n]['storage_observation']=['table'=>$t['table'],'role'=>$role,
						'physical_observation_sha256'=>$physical['observation_sha256'],'row_impact_verified'=>false];
				}
			}
		}
	}
	private static function project_consumers(array $nodes,array $edges,array $declarations):array {
		$seeds=[];$reverse=[];$blockers=[];$found=[];$pending=[];$sources=[];
		$families=['posts'=>'post_type','terms'=>'taxonomy','cct'=>'content_type'];
		foreach($declarations as $decl){
			if(is_string($decl)&&preg_match('/^relation::([1-9][0-9]{0,9})$/D',$decl,$m)){
				$key='relation:'.$m[1];
				if(!isset($nodes[$key])){$blockers['relation_seed_missing']=true;continue;}
				$seeds[$key]=true;continue;
			}
			if(!is_string($decl)||!preg_match('/^(posts|terms|cct)::([a-z0-9_-]{1,80})$/D',$decl,$m)){$blockers['unsupported_declaration']=true;continue;}
			$seeds[$families[$m[1]].':'.$m[2]]=true;
		}
		foreach($edges as $e){
			if(($e['state']??null)==='local_identity_resolved'&&isset($nodes[$e['to']],$nodes[$e['from']]))$reverse[$e['to']][]=$e;
			$key=($e['target_family']??'').':'.($e['reference']??'');
			if(!isset($seeds[$key])||(($e['selector']??null)!=='slug'&&!(($e['selector']??null)==='id'&&($e['target_family']??null)==='relation')))continue;
			if(!in_array($e['state'],['local_identity_resolved','registered_wordpress_object_outside_inventory'],true)){$blockers['ambiguous_or_missing_seed_reference']=true;continue;}
			if(!isset($nodes[$e['from']]))continue;
			$sources[$key]=true;
			$pending[]=['node'=>$e['from'],'distance'=>1,'basis'=>$e['evidence'],'from'=>$key];
		}
		// Stable ordering across source enumeration and duplicate references.
		usort($pending,static fn($a,$b)=>strcmp(serialize($a),serialize($b)));
		for($i=0;$i<count($pending);++$i){
			$x=$pending[$i];$key=$x['node'];
			if(isset($found[$key]))continue;
			if(count($found)>=100){$blockers['consumer_limit']=true;break;}
			$found[$key]=['node'=>$key,'family'=>$nodes[$key]['family'],'distance'=>$x['distance'],
				'basis'=>$x['basis'],'via'=>$x['from'],'definition_sha256'=>$nodes[$key]['definition_sha256']??null];
			if($x['distance']>=4){foreach($reverse[$key]??[] as $e)if(!isset($found[$e['from']]))$blockers['consumer_depth_frontier']=true;continue;}
			$next=$reverse[$key]??[];usort($next,static fn($a,$b)=>strcmp(serialize($a),serialize($b)));
			foreach($next as $e)if(!isset($found[$e['from']]))$pending[]=['node'=>$e['from'],'distance'=>$x['distance']+1,'basis'=>$e['evidence'],'from'=>$key];
		}
		ksort($found,SORT_STRING);ksort($seeds,SORT_STRING);ksort($sources,SORT_STRING);ksort($blockers,SORT_STRING);
		return ['seed_declarations'=>array_keys($seeds),'seeds_with_references'=>array_keys($sources),'consumers'=>array_values($found),
			'blockers'=>array_keys($blockers),'runtime_effect_verified'=>false,'authorizing'=>false,'execution_ready'=>false];
	}
	/** Observe priority for an original single-key metadata operation.
	 * Missing explicit reference never means a consumer is unaffected.
	 */
	public static function observe_post_meta_impact(string $ability,string $id,string $key){
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$binding=MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability);
		if(!$binding||$binding['selector_kind']!=='post_meta'||isset($binding['field_map'])||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$key)||
			is_wp_error(rest_validate_value_from_schema((int)$id,$binding['id_schema'],$binding['id_parameter']))||
			is_wp_error(rest_validate_value_from_schema($key,$binding['key_schema'],$binding['key_parameter'])))
			return new WP_Error('dependency_impact_input_invalid','Exact registered metadata operation required.');
		return self::observe_bound_meta_impact($ability,$id,[$key],$binding);
	}
	private static function observe_bound_meta_impact(string $ability,string $id,array $keys,array $binding){
		$before=self::observe_typed_instance_graph($id,0);
		$decl=$before['expanded_declarations']['wordpress.post:'.$id]??null;
		if(($before['state']??null)!=='RECURSIVE_CANDIDATES_OBSERVED'||!is_string($decl))
			return new WP_Error('dependency_instance_unavailable','Physical root unavailable.');
		$observed=self::inspect_internal([],[$decl],isset($binding['field_map'])?$keys:$keys[0]);
		if(is_wp_error($observed))return $observed;
		if($binding!==MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability)||$before!==self::observe_typed_instance_graph($id,0))
			return new WP_Error('dependency_instance_changed','Physical root graph changed during observation.');
		return ['contract'=>isset($binding['field_map'])?'mad4b.resource-post-meta-group-impact.v1':'mad4b.resource-post-meta-impact.v1','ability'=>$ability,'resource_key'=>'wordpress.post:'.$id,
			(isset($binding['field_map'])?'meta_keys':'meta_key')=>isset($binding['field_map'])?$keys:$keys[0],'registered_impact_binding'=>$binding,'instance_graph_sha256'=>$before['observation_sha256'],'instance_blockers'=>$before['blockers'],
			'definition_observation'=>$observed,'effect_closure_verified'=>false,'snapshot_certified'=>false,
			'cache_invalidation_authorized'=>false,'execution_ready'=>false,'authorizing'=>false];
	}
	public static function observe_registered_meta_impact(string $ability,array $selectors){
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$b=MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability);
		if(!$b||$b['selector_kind']!=='post_meta'||count($selectors)!==2||!is_int($selectors[$b['id_parameter']]??null))
			return new WP_Error('dependency_impact_input_invalid','Only exact registered identity selectors accepted.');
		$id=$selectors[$b['id_parameter']];$selection=$selectors[$b['key_parameter']]??null;
		if(!isset($b['field_map'])){
			if(!is_string($selection))return new WP_Error('dependency_impact_input_invalid','Exact field selector required.');
			return self::observe_post_meta_impact($ability,(string)$id,$selection);
		}
		if(!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)||is_wp_error(rest_validate_value_from_schema($id,$b['id_schema'],$b['id_parameter']))||
			!is_array($selection)||!array_is_list($selection)||!$selection||count($selection)>count($b['field_map']))
			return new WP_Error('dependency_impact_input_invalid','A bounded list of declared field aliases is required, not values.');
		$keys=[];
		foreach($selection as $alias){
			if(!is_string($alias)||!isset($b['field_map'][$alias])||isset($keys[$alias]))
				return new WP_Error('dependency_impact_input_invalid','Unknown or duplicate field alias.');
			$keys[$alias]=$b['field_map'][$alias];
		}
		sort($keys,SORT_STRING);
		return self::observe_bound_meta_impact($ability,(string)$id,$keys,$b);
	}

	/** Compare current consumer candidates through the original metadata impact observer.
	 * Shared references are review hints; disjoint projections do not prove independence. */
	public static function observe_registered_meta_dependency_overlap(string $leftAbility,array $left,string $rightAbility,array $right):array {
		$out=['contract'=>'mad4b.meta-dependency-overlap-review.v1','state'=>'DEPENDENCY_OVERLAP_UNAVAILABLE','authorizing'=>false,
			'execution_ready'=>false,'historical_effect_verified'=>false,'effect_closure_verified'=>false,'conflicts_excluded'=>false];
		if(!current_user_can('manage_options'))return $out;
		$read=static fn()=>[self::observe_registered_meta_impact($leftAbility,$left),self::observe_registered_meta_impact($rightAbility,$right)];
		$pair=$read();foreach($pair as $r)if(is_wp_error($r)||!is_array($r)||!isset($r['definition_observation']['meta_impact']))return $out;
		[$l,$r]=$pair;$ld=$l['definition_observation'];$rd=$r['definition_observation'];
		if($ld['definition_graph_sha256']!==$rd['definition_graph_sha256']||$pair!==$read()){$out['state']='DEPENDENCY_OVERLAP_CHANGED';return $out;}
		$intersection=static function(array $a,array $b):array{$v=array_values(array_intersect($a,$b));sort($v,SORT_STRING);return $v;};
		$out['state']='CURRENT_DEPENDENCY_OVERLAP_OBSERVED';
		$out['same_resource']=$l['resource_key']===$r['resource_key'];
		$out['shared_field_reference_query_count']=count($intersection($ld['meta_impact']['field_reference_query_ids'],$rd['meta_impact']['field_reference_query_ids']));
		$out['shared_configured_cached_query_count']=count($intersection($ld['meta_impact']['configured_cached_query_ids'],$rd['meta_impact']['configured_cached_query_ids']));
		$out['shared_consumer_count']=count($intersection(array_column($ld['consumers'],'node'),array_column($rd['consumers'],'node')));
		$out['left_impact_sha256']=hash('sha256',serialize($l));$out['right_impact_sha256']=hash('sha256',serialize($r));
		$out['definition_graph_sha256']=$ld['definition_graph_sha256'];$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Observe native membership identities before and after the definition
	 * scan. Proposed additions/removals are not committed effects. */
	private static function observe_membership_sample(int $id,string $taxonomy,array $desired):?array {
		global $wpdb;
		$guard='MAD4B_SCP_Database_Transaction_Guard';$schema='MAD4B_SCP_Schema';
		if(!is_callable([$guard,'assert_no_external_transaction'])||$guard::assert_no_external_transaction()!==true||
			!is_callable([$schema,'wordpress_term_resource_storage_status']))return null;
		$before=$schema::wordpress_term_resource_storage_status();
		if(empty($before['ready']))return null;
		$lease=$guard::begin('resource_membership_impact',['outbox'],true);
		if(is_wp_error($lease))return null;
		$result=null;$closed=false;
		try{
			$read=static function()use($wpdb,$id,$taxonomy,$desired,$lease,$guard){
				$p=$wpdb->get_row($wpdb->prepare("SELECT ID,post_type FROM {$wpdb->posts} WHERE ID=%d",$id),ARRAY_A);
				if($wpdb->last_error||(string)($p['ID']??'')!==(string)$id||!post_type_exists($p['post_type']??'')||
					!is_object_in_taxonomy($p['post_type'],$taxonomy))return null;
				$rows=$wpdb->get_results($wpdb->prepare("SELECT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tr.object_id=%d AND tt.taxonomy=%s AND BINARY tt.taxonomy=BINARY %s ORDER BY tt.term_id LIMIT 101",$id,$taxonomy,$taxonomy),ARRAY_A);
				if($wpdb->last_error||!is_array($rows)||count($rows)>100)return null;
				$current=array_map(static fn($r)=>(int)$r['term_id'],$rows);
				if(count(array_unique($current))!==count($current))return null;
				$ids=array_values(array_unique(array_merge($current,$desired)));sort($ids,SORT_NUMERIC);
				foreach($ids as $tid){
					$t=$wpdb->get_results($wpdb->prepare("SELECT t.term_id,tt.taxonomy FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE t.term_id=%d LIMIT 2",$tid),ARRAY_A);
					if($wpdb->last_error||!is_array($t)||count($t)!==1||(int)$t[0]['term_id']!==$tid||$t[0]['taxonomy']!==$taxonomy)return null;
				}
				if(is_wp_error($guard::observe_owned_transaction($lease)))return null;
				return ['post_type'=>$p['post_type'],'current'=>$current,'term_ids'=>$ids];
			};
			$result=$read();if($result!==$read())$result=null;
			$after=$schema::wordpress_term_resource_storage_status();
			if(empty($after['ready'])||$before['observation_sha256']!==$after['observation_sha256'])$result=null;
		}catch(Throwable $e){$result=null;}
		finally{$closed=$guard::rollback($lease)===true;}
		return $closed?$result:null;
	}
	public static function observe_registered_membership_impact(string $ability,array $selectors){
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$b=MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability);
		$invalid=static fn()=>new WP_Error('dependency_impact_input_invalid','Exact registered membership selectors required.');
		if(!$b||$b['selector_kind']!=='taxonomy_membership'||count($selectors)!==5)return $invalid();
		foreach($b['selector_schemas'] as $p=>$s){
			if(!array_key_exists($p,$selectors)||is_wp_error(rest_validate_value_from_schema($selectors[$p],$s,$p)))return $invalid();
		}
		$id=$selectors[$b['id_parameter']];$taxonomy=$selectors[$b['taxonomy_parameter']];
		$desired=$selectors[$b['terms_parameter']];$expected=$selectors[$b['expected_parameter']];$append=$selectors[$b['append_parameter']];
		if(!is_int($id)||$id<1||$id>9999999999||!is_string($taxonomy)||!taxonomy_exists($taxonomy)||!is_bool($append))return $invalid();
		foreach([$desired,$expected] as $ids){
			if(!is_array($ids)||!array_is_list($ids)||count(array_unique($ids,SORT_REGULAR))!==count($ids))return $invalid();
			foreach($ids as $tid)if(!is_int($tid)||$tid<1||$tid>9999999999)return $invalid();
		}
		sort($desired,SORT_NUMERIC);sort($expected,SORT_NUMERIC);
		$sample=self::observe_membership_sample($id,$taxonomy,$desired);
		if($sample===null)return new WP_Error('dependency_membership_unavailable','Physical membership identities unavailable.');
		if($sample['current']!==$expected)return new WP_Error('dependency_membership_drift','Expected membership differs from physical membership.');
		$target=$append?array_values(array_unique(array_merge($expected,$desired))):$desired;sort($target,SORT_NUMERIC);
		$derived=self::inspect_definition_consumers(['posts::'.$sample['post_type'],'terms::'.$taxonomy]);
		if(is_wp_error($derived))return $derived;
		if($sample!==self::observe_membership_sample($id,$taxonomy,$desired)||$b!==MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability))
			return new WP_Error('dependency_instance_changed','Membership or registered contract changed during observation.');
		$members=[['resource_type'=>'wordpress.post','resource_id'=>(string)$id]];
		foreach($sample['term_ids'] as $tid)$members[]=['resource_type'=>'wordpress.term','resource_id'=>(string)$tid];
		return ['contract'=>'mad4b.resource-membership-impact.v1','ability'=>$ability,'registered_impact_binding'=>$b,
			'resource_key'=>'wordpress.post:'.$id,'taxonomy'=>$taxonomy,'append'=>$append,'members'=>$members,
			'current_term_ids'=>$expected,'proposed_term_ids'=>$target,'candidate_additions'=>array_values(array_diff($target,$expected)),
			'candidate_removals'=>array_values(array_diff($expected,$target)),'definition_observation'=>$derived,
			'count_effect_verified'=>false,'effect_closure_verified'=>false,'snapshot_certified'=>false,
			'cache_invalidation_authorized'=>false,'execution_ready'=>false,'authorizing'=>false];
	}
	private static function creation_type_exists(array $b,string $type):bool {
		return $b['selector_kind']==='term_creation'?
			(bool)preg_match('/^[a-z0-9_-]{1,32}$/D',$type)&&taxonomy_exists($type):
			(bool)preg_match('/^[a-z0-9_-]{1,20}$/D',$type)&&post_type_exists($type);
	}
	/** Pre-create type candidates: no destination ID or binding is invented. */
	public static function observe_registered_creation_impact(string $ability,array $selectors){
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$b=MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability);
		if(!$b||!in_array($b['selector_kind'],['post_creation','term_creation'],true)||count($selectors)!==1||
			!is_string($type=$selectors[$b['type_parameter']]??null)||
			is_wp_error(rest_validate_value_from_schema($type,$b['type_schema'],$b['type_parameter']))||
			!self::creation_type_exists($b,$type))
			return new WP_Error('dependency_creation_input_invalid','Exact registered creation type required.');
		$term=$b['selector_kind']==='term_creation';
		$derived=self::inspect_definition_consumers([($term?'terms::':'posts::').$type]);
		if(is_wp_error($derived))return $derived;
		if(!self::creation_type_exists($b,$type)||$b!==MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability))
			return new WP_Error('dependency_instance_changed','Creation declaration changed.');
		return ['contract'=>'mad4b.resource-creation-impact.v1','ability'=>$ability,'registered_impact_binding'=>$b,
			'state'=>'CREATION_TYPE_CANDIDATES',($b['selector_kind']==='term_creation'?'taxonomy':'post_type')=>$type,'resource_id'=>null,'binding'=>null,
			'definition_observation'=>$derived,'effect_closure_verified'=>false,'execution_ready'=>false,'authorizing'=>false];
	}
	/** Observe a supplied original rollback target. It is not a verified
	 * journal target or proof that the requested operation created the row. */
	public static function observe_registered_creation_identity(string $ability,array $target){
		global $wpdb;
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$b=MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability);
		$invalid=static fn()=>new WP_Error('dependency_creation_identity_invalid','Exact original creation target required.');
		if(!$b||!in_array($b['selector_kind'],['post_creation','term_creation'],true)||count($target)!==3||
			($target['kind']??null)!==$b['target_kind']||!is_string($type=$target[$b['selector_kind']==='term_creation'?'taxonomy':'post_type']??null)||
			!self::creation_type_exists($b,$type)||
			is_wp_error(rest_validate_value_from_schema($type,$b['type_schema'],$b['type_parameter']))||
			!is_string($binding=$target['binding']??null)||!preg_match('/^[a-f0-9]{64}$/D',$binding))return $invalid();
		$guard='MAD4B_SCP_Database_Transaction_Guard';$schema='MAD4B_SCP_Schema';
		$hold=static fn()=>new WP_Error('dependency_creation_identity_unavailable','Physical creation identity unavailable or ambiguous.');
		if(!is_callable([$guard,'assert_no_external_transaction'])||$guard::assert_no_external_transaction()!==true||
			!is_callable([$schema,'wordpress_term_resource_storage_status']))return $hold();
		$before=$schema::wordpress_term_resource_storage_status();
		if(empty($before['ready']))return $hold();
		$lease=$guard::begin('resource_creation_identity',['outbox'],true);
		if(is_wp_error($lease))return $hold();
		$result=null;$closed=false;
		try{
			$read=static function()use($wpdb,$b,$type,$binding,$guard,$lease){
				$key=$b['binding_meta_key'];
				$term=$b['selector_kind']==='term_creation';
				if($term){
					$rows=$wpdb->get_results($wpdb->prepare("SELECT m.meta_id,m.term_id AS resource_id,t.term_id AS physical_id,tt.taxonomy AS resource_kind FROM {$wpdb->termmeta} m LEFT JOIN {$wpdb->terms} t ON t.term_id=m.term_id LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE m.meta_key=%s AND BINARY m.meta_key=BINARY %s AND BINARY m.meta_value=BINARY %s ORDER BY m.meta_id LIMIT 2",$key,$key,$binding),ARRAY_A);
				}else{
					$rows=$wpdb->get_results($wpdb->prepare("SELECT m.meta_id,m.post_id AS resource_id,p.ID AS physical_id,p.post_type AS resource_kind FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key=%s AND BINARY m.meta_key=BINARY %s AND BINARY m.meta_value=BINARY %s ORDER BY m.meta_id LIMIT 2",$key,$key,$binding),ARRAY_A);
				}
				if($wpdb->last_error||!is_array($rows)||count($rows)>1)return null;
				if(!$rows)return ['state'=>'NO_EXACT_BINDING_ROW_OBSERVED','resource_id'=>null];
				$r=$rows[0];
				if(!isset($r['physical_id'])||(string)$r['resource_id']!==(string)$r['physical_id']||$r['resource_kind']!==$type||
					!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$r['physical_id']))return null;
				$table=$term?$wpdb->termmeta:$wpdb->postmeta;$column=$term?'term_id':'post_id';
				$ids=$wpdb->get_col($wpdb->prepare("SELECT meta_id FROM {$table} WHERE {$column}=%d AND meta_key=%s LIMIT 2",(int)$r['physical_id'],$key));
				if($wpdb->last_error||!is_array($ids)||count($ids)!==1||(string)$ids[0]!==(string)$r['meta_id']||
					is_wp_error($guard::observe_owned_transaction($lease)))return null;
				return ['state'=>'EXACT_BINDING_ROW_OBSERVED','resource_id'=>(string)$r['physical_id'],'binding_row_id'=>(string)$r['meta_id']];
			};
			$result=$read();if($result!==$read())$result=null;
			$after=$schema::wordpress_term_resource_storage_status();
			if(empty($after['ready'])||$before['observation_sha256']!==$after['observation_sha256']||
				is_wp_error($guard::observe_owned_transaction($lease)))$result=null;
		}catch(Throwable $e){$result=null;}
		finally{$closed=$guard::rollback($lease)===true;}
		if(!$closed||$result===null||$b!==MAD4B_SCP_Progressive_Operation_Discovery::observe_registered_impact($ability))return $hold();
		$out=['contract'=>'mad4b.resource-creation-identity-observation.v1','ability'=>$ability,
			'registered_impact_binding'=>$b,($b['selector_kind']==='term_creation'?'taxonomy':'post_type')=>$type,'binding'=>$binding,'journal_target_verified'=>false,
			'absence_certified'=>false,'effect_closure_verified'=>false,'snapshot_certified'=>false,'execution_ready'=>false,'authorizing'=>false]+$result;
		$out['observation_sha256']=hash('sha256',serialize($out));return $out;
	}
	private static function prioritize_meta_consumers(array $out,array $items,$key) {
		if(!is_string($key)&&!is_array($key))throw new TypeError("Meta key must be a string or array");
		$perKey=[];$ids=[];$cached=[];
		foreach((array)$key as $field){
			$r=MAD4B_SCP_Query_Cache_Dependencies::affected($items,'post_meta',$field);
			if(is_wp_error($r))return $r;
			$perKey[$field]=$r['observed_query_ids'];
			$ids=array_merge($ids,$r['observed_query_ids']);$cached=array_merge($cached,$r['configured_cached_query_ids']);
		}
		$ids=array_values(array_unique($ids));sort($ids,SORT_STRING);
		$cached=array_values(array_unique($cached));sort($cached,SORT_STRING);
		$affected=['observed_query_ids'=>$ids,'configured_cached_query_ids'=>$cached];
		$matches=array_fill_keys($affected['observed_query_ids'],true);
		$by=[];foreach($items as $i)$by[$i['id']]=$i;
		$seen=[];foreach($out['consumers'] as &$c){
			$seen[$c['node']]=true;$id=substr($c['node'],6);
			$c['impact_priority']='context_review';
			if($c['family']==='query'&&isset($matches[$id])){
				$c['impact_priority']='field_reference_candidate';
				$c['query_review']=$by[$id]['review'];
			}
		}unset($c);
		$outside=[];
		foreach($affected['observed_query_ids'] as $id)if(!isset($seen['query:'.$id]))$outside[]=$id;
		$out['meta_impact']=['field_reference_query_ids'=>$affected['observed_query_ids'],
			'configured_cached_query_ids'=>$affected['configured_cached_query_ids'],
			'field_reference_outside_type_projection'=>$outside,'unmatched_consumers_retained'=>true,
			'coverage_complete'=>false,'runtime_effect_verified'=>false,'authorizing'=>false];
		if(is_array($key))$out['meta_impact']['per_field_query_ids']=$perKey;
		return $out;
	}
	public static function inspect_definition_consumers(array $declarations){
		if(!array_is_list($declarations)||!$declarations||count($declarations)>20)return new WP_Error('dependency_seed_invalid','Bounded native declarations required.');
		return self::inspect_internal([], $declarations);
	}
	public static function observe_derived_post_candidates(string $id,int $depth=2){
		$before=self::observe_typed_instance_graph($id,$depth);
		if(($before['state']??null)!=='RECURSIVE_CANDIDATES_OBSERVED')return new WP_Error('dependency_instance_unavailable','Instance graph unavailable.');
		$declarations=array_values(array_unique($before['expanded_declarations']));
		sort($declarations,SORT_STRING);
		$derived=self::inspect_definition_consumers($declarations);
		if(is_wp_error($derived))return $derived;
		$after=self::observe_typed_instance_graph($id,$depth);
		if($before!==$after)return new WP_Error('dependency_instance_changed','Instance graph changed during definition observation.');
		return ['contract'=>'mad4b.resource-derived-candidates.v1','instance_graph_sha256'=>$before['observation_sha256'],
			'instance_blockers'=>$before['blockers'],'definition_observation'=>$derived,
			'effect_closure_verified'=>false,'snapshot_certified'=>false,'execution_ready'=>false,'authorizing'=>false];
	}
	public static function inspect( array $input = array() ) {
		return self::inspect_internal($input,null);
	}
    /** Internal read projection for reference review. The public graph
     * response is unchanged; no stored observation is reused across calls. */
    public static function reference_review_observation(array $input=[]){
        return self::inspect_internal($input,null,null,null,true);
    }
    private static function reference_review_index(array $nodes,array $coverage):array {
        $families=['query','relation','glossary','post_type','taxonomy','options_page','content_type','data_store'];
        $ids=[];$missing=[];
        foreach($families as $family){
            if(!isset($coverage[$family])){$missing[]=$family;continue;}
            foreach($nodes as $row){
                if($row['family']===$family)$ids[$row['id']][]=$family;
            }
        }
        return ['known_ids'=>$ids,'missing_families'=>$missing];
    }
    /** Multiple advisory roots share one authorized definition observation. */
    public static function inspect_resource_roots(array $roots) {
        $keys=[];
        foreach($roots as $root){
            if(!is_string($root)||!preg_match('/^[a-z_]+:[1-9][0-9]*$/D',$root))continue;
            $keys[$root]=true;
        }
        $keys=array_keys($keys);sort($keys,SORT_STRING);
        return self::inspect_internal([],null,null,array_slice($keys,0,32));
    }
    /** Validate the complete second native definition observation before deriving edges.
     * This is provider-read consistency, not a database transaction snapshot. */
    private static function validate_definition_observation(string $family,array $nodes,$rows){
        $expected=[];
        foreach($nodes as $key=>$node){
            if(($node['family']??null)===$family)$expected[$key]=$node['definition_sha256']??null;
        }
        $seen=[];
        if(!is_array($rows)&&!($rows instanceof Traversable))
            return new WP_Error('dependency_snapshot_changed','Native definition observation unavailable.');
        foreach($rows as $row){
            if(!is_array($row)||!isset($row['id'])||(!is_int($row['id'])&&!is_string($row['id']))||(string)$row['id']==='')
                return new WP_Error('dependency_snapshot_changed','Native definition identity changed during observation.');
            $key=$family.':'.$row['id'];
            if(!isset($expected[$key])||isset($seen[$key])||$expected[$key]!==hash('sha256',serialize($row)))
                return new WP_Error('dependency_snapshot_changed','Native definition membership or content changed during observation.');
            $seen[$key]=$row;
        }
        if(count($seen)!==count($expected))return new WP_Error('dependency_snapshot_changed','Native definition disappeared during observation.');
        return array_values($seen);
    }
    private static function inspect_internal(array $input,?array $declarations,$metaKey=null,?array $resourceRoots=null,bool $referenceReview=false) {
		if($metaKey!==null&&!is_string($metaKey)&&!is_array($metaKey))throw new TypeError("Meta key must be a string, array or null");
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'dependency_access_denied', 'Administrator required.' );
		$registry = MAD4B_SCP_Resource_Registry::discover(); if ( is_wp_error( $registry ) ) return $registry;
		$queryItems=[];
		$nodes = array(); $slugs = array(); $edges = array(); $coverage = array(); $snapshots = array();
		$signals = array( 'provider_references'=>array(), 'dynamic_bindings'=>0, 'expression_opaque'=>0, 'expression_unresolved_value'=>0 );
		$expression_registry=MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
		$expression_manager=class_exists('Elementor\\Plugin',false)?\Elementor\Plugin::$instance->dynamic_tags:null;
		$widget_contracts = self::native_filter_widget_contracts();
		foreach ( $registry['families'] as $f ) {
			$family = $f['family'];
			$page = MAD4B_SCP_Resource_Registry::inventory_complete( $family );
			if ( is_wp_error( $page ) ) return $page;
			$sha = $page['snapshot_sha256'];
			foreach ( $page['items'] as $row ) {
				$key = $family . ':' . $row['id']; $nodes[$key] = $row + array( 'family' => $family );
				if ( ! empty( $row['slug'] ) ) $slugs[$family][$row['slug']][] = $key;
			}
			$snapshots[$family] = $sha; $coverage[$family] = 'inventory_only';
		}
        $directInvocationInventory=null;
        if(($input['include_direct_invocations']??false)===true){
            $directInvocationInventory=self::direct_template_invocation_source_inventory();
            $coverage['php_direct_invocation_sources']=$directInvocationInventory['state'];
            foreach($directInvocationInventory['invocations'] as $invocation){
                $identity=hash('sha256',serialize([$invocation['source'],$invocation['line'],$invocation['ordinal'],$invocation['method'],$invocation['template_id'],$invocation['source_sha256']]));
                $sourceKey='php_direct_invocation:'.$identity;
                $nodes[$sourceKey]=['id'=>$identity,'family'=>'php_direct_invocation',
                    'slug'=>$invocation['source'].':'.$invocation['line'],'subtype'=>$invocation['method'],
                    'definition_sha256'=>$invocation['source_sha256'],'source_path'=>$invocation['source'],
                    'source_line'=>$invocation['line'],'source_ordinal'=>$invocation['ordinal'],
                    'argument_state'=>$invocation['argument_state'],'loaded_at_scan'=>(bool)($invocation['loaded_at_scan']??false)];
                self::edge($edges,$sourceKey,'elementor_template','id',$invocation['template_id'],
                    $invocation['source'].':'.$invocation['line'],'php_direct_render_invocation');
            }
            $signals['php_direct_invocation_literal_count']=$directInvocationInventory['literal_invocation_count'];
            $signals['php_direct_invocation_dynamic_count']=$directInvocationInventory['dynamic_invocation_count'];
        }
        $persistedInvocationInventory=null;
        if(($input['include_direct_invocations']??false)===true){
            $persistedInvocationInventory=self::persisted_template_invocation_inventory();
            $coverage['persisted_template_invocation_sources']=$persistedInvocationInventory['state'];
            foreach($persistedInvocationInventory['invocations'] as $invocation){
                $identity=hash('sha256',serialize([$invocation['storage'],$invocation['source'],$invocation['line'],$invocation['ordinal'],$invocation['method'],$invocation['template_id'],$invocation['value_sha256']]));
                $sourceKey='database_direct_invocation:'.$identity;
                $nodes[$sourceKey]=['id'=>$identity,'family'=>'database_direct_invocation',
                    'slug'=>$invocation['source'].':'.$invocation['line'],'subtype'=>$invocation['method'],
                    'definition_sha256'=>$invocation['value_sha256'],'source_path'=>$invocation['source'],
                    'source_line'=>$invocation['line'],'source_ordinal'=>$invocation['ordinal'],
                    'storage'=>$invocation['storage'],'argument_state'=>$invocation['argument_state']];
                self::edge($edges,$sourceKey,'elementor_template','id',$invocation['template_id'],
                    $invocation['source'].':'.$invocation['line'],'persisted_template_render_invocation');
            }
            $signals['database_direct_invocation_literal_count']=$persistedInvocationInventory['literal_invocation_count'];
            $signals['database_direct_invocation_dynamic_count']=$persistedInvocationInventory['dynamic_invocation_count'];
        }
		if ( function_exists( 'jet_engine' ) ) {
			$j = jet_engine();
			foreach ( array( 'post_type'=>'cpt', 'taxonomy'=>'taxonomies', 'meta_box'=>'meta_boxes', 'options_page'=>'options_pages', 'relation'=>'relations' ) as $family=>$prop ) {
				if ( ! isset( $coverage[$family] ) ) continue;
				$d = $j->$prop->data ?? null;
				if ( ! is_object($d) || ! is_callable([$d,'get_raw']) ) return new WP_Error('dependency_snapshot_changed','Native definition provider unavailable.');
				$observed=self::validate_definition_observation($family,$nodes,$d->get_raw());
				if(is_wp_error($observed))return $observed;
				foreach ( $observed as $r ) {
					$key = $family . ':' . $r['id'];
					$fields = self::decoded( $r['meta_fields'] ?? array() );
					if ( is_array( $fields ) ) self::fields( $edges, $key, $fields );
					$args = self::decoded( $r['args'] ?? array() );
					if ( 'relation' === $family && is_array( $args ) ) self::edge( $edges, $key, 'relation', 'id', $args['parent_rel'] ?? '', 'parent_rel', 'native_parent_relation' );
					if ( 'relation' === $family && is_array( $args ) ) foreach ( array( 'parent_object', 'child_object' ) as $control ) {
						$parts = explode( '::', (string) ( $args[$control] ?? '' ) );
						$kind = array( 'posts'=>'post_type', 'terms'=>'taxonomy', 'cct'=>'content_type' )[$parts[0]] ?? '';
						if ( count( $parts ) === 2 && $kind ) self::edge( $edges, $key, $kind, 'slug', $parts[1], $control, 'relation_object_binding' );
					}
				}
				$coverage[$family] = 'selected_native_definition_references';
			}
		}
		if ( isset( $coverage['query'] ) && class_exists( '\\Jet_Engine\\Query_Builder\\Manager', false ) ) {
			$q = \Jet_Engine\Query_Builder\Manager::instance();
			$d=$q->data??null;
			if(!is_object($d)||!is_callable([$d,'get_raw']))return new WP_Error('dependency_snapshot_changed','Native query provider unavailable.');
			$observed=self::validate_definition_observation('query',$nodes,$d->get_raw());
			if(is_wp_error($observed))return $observed;
			foreach ( $observed as $r ) {
				$key = 'query:' . $r['id'];
				if($metaKey!==null){
					require_once __DIR__.'/class-mad4b-scp-query-cache-dependencies.php';
					$item=MAD4B_SCP_Query_Cache_Dependencies::project($r,$expression_registry);
					if(is_wp_error($item))return $item;
					$queryItems[]=$item;
				}
				$a = self::decoded( $r['args'] ); $type = $a['query_type'] ?? '';
				$b = $a[$type] ?? array(); $dynamic = $a['__dynamic_' . $type] ?? array();
				self::expressions($edges,$key,$dynamic,$expression_registry,$expression_manager,$signals,'query_dynamic');
				if ( ! is_array( $b ) ) continue;
				if ( 'posts' === $type && empty( $dynamic['post_type'] ) ) foreach ( (array) ( $b['post_type'] ?? array() ) as $i=>$v ) self::edge( $edges, $key, 'post_type', 'slug', $v, 'posts.post_type.' . $i, 'query_post_type_control' );
				if ( 'terms' === $type && empty( $dynamic['taxonomy'] ) ) foreach ( (array) ( $b['taxonomy'] ?? array() ) as $i=>$v ) self::edge( $edges, $key, 'taxonomy', 'slug', $v, 'terms.taxonomy.' . $i, 'query_taxonomy_control' );
				if ( 'posts' === $type && empty( $dynamic['tax_query'] ) ) foreach ( (array) ( $b['tax_query'] ?? array() ) as $i=>$v ) if ( is_array( $v ) ) self::edge( $edges, $key, 'taxonomy', 'slug', $v['taxonomy'] ?? '', 'posts.tax_query.' . $i . '.taxonomy', 'query_tax_clause_control' );
				if ( in_array($type,['custom-content-type','repeater','sql'],true) ) {
					require_once __DIR__.'/class-mad4b-scp-query-cache-dependencies.php';
					$projected=MAD4B_SCP_Query_Cache_Dependencies::project($r,$expression_registry);
					if(is_wp_error($projected))return $projected;
					foreach($projected['dependencies'] as $dep)
						if($dep['kind']==='cct'&&in_array($dep['path'],['content_type','custom_content_type_field'],true))
							self::edge($edges,$key,'content_type','slug',$dep['key'],$type.'.'.$dep['path'],'query_cct_source_candidate');
					if($type==='sql')self::sql_storage_edges($edges,$key,$projected['dependencies'],$registry['families'],$nodes,$slugs);

				}
				if ( 'merged-query' === $type && empty( $dynamic['queries'] ) ) foreach ( (array) ( $b['queries'] ?? array() ) as $i=>$v ) if ( is_array( $v ) ) self::edge( $edges, $key, 'query', 'id', $v['query_id'] ?? '', 'merged-query.queries.' . $i . '.query_id', 'merged_query_member' );
			}
			$coverage['query'] = 'selected_native_definition_references';
		}
		foreach ( array( 'content_type'=>'Jet_Engine\\Modules\\Custom_Content_Types\\Module', 'data_store'=>'Jet_Engine\\Modules\\Data_Stores\\Module' ) as $family=>$class ) {
			if ( ! isset( $coverage[$family] ) || ! class_exists( $class, false ) ) continue;
			$m = $class::instance(); $d = 'content_type' === $family ? ( $m->manager->data ?? null ) : ( $m->data ?? null );
			if(!is_object($d)||!is_callable([$d,'get_raw']))return new WP_Error('dependency_snapshot_changed','Native module provider unavailable.');
			$observed=self::validate_definition_observation($family,$nodes,$d->get_raw());
			if(is_wp_error($observed))return $observed;
			foreach ( $observed as $r ) {
				$key = $family . ':' . $r['id'];
				$a = self::decoded( $r['args'] ?? array() );
				if ( 'content_type' === $family ) {
					$f = self::decoded( $r['meta_fields'] ?? array() );
					if ( is_array( $f ) ) self::fields( $edges, $key, $f );
				} elseif ( is_array( $a ) ) {
					if ( filter_var( $a['is_cct'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) self::edge( $edges, $key, 'content_type', 'slug', $a['related_cct'] ?? '', 'related_cct', 'store_cct_binding' );
					if ( filter_var( $a['store_on_view'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) self::edge( $edges, $key, 'post_type', 'slug', $a['on_post_type'] ?? '', 'on_post_type', 'store_on_view_binding' );
				}
				self::edge( $edges, $key, 'jetengine_module', 'id', 'content_type' === $family ? 'custom-content-types' : 'data-stores', 'runtime_module', 'native_module_owner' );
			}
			$coverage[$family] = 'selected_native_definition_references';
		}
		foreach ( $nodes as $key=>$row ) {
			$family = $row['family']; if ( ! in_array( $family, array( 'listing', 'component', 'smart_filter', 'elementor_template' ), true ) ) continue;
			$id = (int) $row['id']; $meta = get_post_meta( $id ); $post = get_post( $id );
			unset( $meta['_edit_lock'], $meta['_edit_last'] ); ksort( $meta, SORT_STRING );
			if ( ! $post || $row['definition_sha256'] !== hash( 'sha256', serialize( array( $post->post_title, $post->post_name, $post->post_status, $post->post_content, $meta ) ) ) ) return new WP_Error( 'dependency_snapshot_changed', 'Post changed during observation.' );
			if ( 'smart_filter' === $family ) {
				$source = $meta['_data_source'][0] ?? '';
				$mapping = array( 'query_builder'=>array('query','id','_query_builder_query'), 'glossary'=>array('glossary','id','_glossary_id'), 'taxonomies'=>array('taxonomy','slug','_source_taxonomy'), 'posts'=>array('post_type','slug','_source_post_type') );
				if ( isset( $mapping[$source] ) ) {
					[$kind,$selector,$control] = $mapping[$source];
					if ( count( $meta[$control] ?? array() ) === 1 ) self::edge( $edges, $key, $kind, $selector, $meta[$control][0], $control, 'filter_selected_data_source' );
				}
			} else {
				$page = self::decoded( $meta['_elementor_page_settings'][0] ?? array() );
				$data = self::decoded( $meta['_listing_data'][0] ?? array() );
				if ( 'elementor_template' !== $family && is_array( $page ) && is_array( $data ) ) {
					$source = $page['listing_source'] ?? $data['source'] ?? '';
					if ( ! isset( $page['listing_source'], $data['source'] ) || $page['listing_source'] === $data['source'] ) {
						if ( 'query' === $source && count( $meta['_query_id'] ?? array() ) === 1 ) self::edge( $edges, $key, 'query', 'id', $meta['_query_id'][0], '_query_id', 'listing_selected_source' );
						if ( 'posts' === $source ) self::edge( $edges, $key, 'post_type', 'slug', $page['listing_post_type'] ?? '', 'listing_post_type', 'listing_selected_source' );
						if ( 'terms' === $source ) self::edge( $edges, $key, 'taxonomy', 'slug', $page['listing_tax'] ?? '', 'listing_tax', 'listing_selected_source' );
						if ( in_array( $source, array('custom_content_type','custom_content_type_repeater'), true ) ) self::edge( $edges, $key, 'content_type', 'slug', $page['cct_type'] ?? $page['listing_post_type'] ?? '', 'cct_type', 'listing_cct_source' );
					}
				}
                // The content is already covered by the verified post fingerprint.
                foreach(self::native_template_shortcode_refs($post->post_content) as $index=>$ref)
                    self::edge($edges,$key,'elementor_template','id',$ref,'post_content.'.$index,'literal_elementor_template_shortcode');
				$tree = json_decode( (string) ( $meta['_elementor_data'][0] ?? '' ), true );
				if ( is_array( $tree ) ) {
					self::widgets( $edges, $key, $tree, $widget_contracts, $signals );
					self::expressions($edges,$key,$tree,$expression_registry,$expression_manager,$signals,'elementor_data');
				}
			}
			$coverage[$family] = 'selected_native_definition_references';
		}
		foreach ( $edges as &$e ) {
			$target = $e['target_family'] . ':' . $e['reference'];
			$matches = 'id' === $e['selector'] ? ( isset( $nodes[$target] ) ? array( $target ) : array() ) : ( $slugs[$e['target_family']][$e['reference']] ?? array() );
			$e['state'] = count( $matches ) === 1 ? 'local_identity_resolved' : ( $matches ? 'ambiguous' : 'outside_inventory_or_missing' );
			$e['to'] = count( $matches ) === 1 ? $matches[0] : null;
			// Elementor legacy/native listing documents can reside in elementor_library.
			// Resolve only the exact native Listing Grid control and actual registered document class.
			$alternate = 'elementor_template:' . $e['reference'];
			if ( !$matches && 'listing' === $e['target_family'] && 'id' === $e['selector'] && 'listing_grid_native_control' === $e['evidence'] && isset($nodes[$alternate]) && 'jet-listing-items' === ($nodes[$alternate]['subtype']??null) && class_exists('Elementor\\Plugin',false) && class_exists('Jet_Listing_Item_Document',false) ) {
				$doc = \Elementor\Plugin::$instance->documents->get((int)$e['reference']);
				if ( is_a($doc,'Jet_Listing_Item_Document') && (int)$doc->get_main_id() === (int)$e['reference'] ) {
					$e['state']='local_identity_resolved';$e['to']=$alternate;
					$e['resolution_evidence']='native_elementor_listing_document';
				}
			}
			if ( ! $matches && 'slug' === $e['selector'] && ( ( 'post_type' === $e['target_family'] && post_type_exists( $e['reference'] ) ) || ( 'taxonomy' === $e['target_family'] && taxonomy_exists( $e['reference'] ) ) ) ) $e['state'] = 'registered_wordpress_object_outside_inventory';
		} unset( $e );
		$confirmed=MAD4B_SCP_Resource_Registry::confirm_graph_inventory($registry['families'],$snapshots);
		if(is_wp_error($confirmed))return $confirmed;
		usort( $edges, static fn($a,$b) => strcmp( serialize($a), serialize($b) ) );
		$graph = array( 'signals' => $signals, 'widget_contracts' => $widget_contracts, 'expression_registry'=>$expression_registry, 'nodes' => $nodes, 'edges' => $edges, 'coverage' => $coverage, 'family_snapshots' => $snapshots );
		$sha = hash( 'sha256', serialize( $graph ) );
		if ( isset( $input['snapshot_sha256'] ) && $input['snapshot_sha256'] !== $sha ) return new WP_Error( 'dependency_snapshot_stale', 'Refresh graph observation.' );
		if($referenceReview){
			return ['snapshot_sha256'=>$sha,
				'unresolved_references'=>array_values(array_filter($edges,static fn($e)=>in_array($e['state'],['outside_inventory_or_missing','ambiguous'],true))),
				'authorizing'=>false]+self::reference_review_index($nodes,$coverage);
		}
		if($declarations!==null){
			$out=self::project_consumers($nodes,$edges,$declarations);
			if($metaKey!==null){
				require_once __DIR__.'/class-mad4b-scp-query-cache-dependencies.php';
				$out=self::prioritize_meta_consumers($out,$queryItems,$metaKey);
				if(is_wp_error($out))return $out;
			}
			return ['contract'=>'mad4b.resource-definition-consumer-candidates.v1','definition_graph_sha256'=>$sha,'coverage'=>$coverage,
				'complete_graph'=>false,'expression_opaque_count'=>$signals['expression_opaque'],'expression_unresolved_value_count'=>$signals['expression_unresolved_value']]+$out;
		}
        if($resourceRoots!==null){
            $observed=[];$missing=[];
            foreach($resourceRoots as $key){
                if(!isset($nodes[$key])){$missing[]=$key;continue;}
                $observed[$key]=self::observed_reverse_impact($key,$nodes,$edges);
            }
            return ['contract'=>'mad4b.resource-root-observation.v1','snapshot_sha256'=>$sha,
                'roots'=>$observed,'missing_roots'=>$missing,
                'complete_graph'=>false,'runtime_effect_verified'=>false,'authorizing'=>false];
        }
		$root = $input['root'] ?? null;
		if ( null !== $root && ( ! is_string( $root ) || ! isset( $nodes[$root] ) ) ) return new WP_Error( 'dependency_root_missing', 'Exact local resource required.' );
		$result = array( 'contract'=>'mad4b.resource-dependencies.v1', 'snapshot_sha256'=>$sha, 'node_count'=>count($nodes), 'edge_count'=>count($edges), 'coverage'=>$coverage, 'complete_graph'=>false, 'cross_site_identity_verified'=>false, 'authorizing'=>false );
		$order = self::order(array_keys($nodes),$edges);
		$result['order_summary'] = array('layers'=>count($order['layers']),'ordered_count'=>$order['ordered_count'],'cycle_groups'=>count($order['cycles']),'cycle_nodes'=>$order['cycle_node_count'],'blocked_by_cycle'=>count($order['blocked_by_cycle']),'execution_ready'=>false);
		$group_plan = self::group_plan(array_keys($nodes),$edges);
		$result['group_plan_summary'] = array_intersect_key($group_plan,array_flip(array('contract','group_count','ordered_group_count','ordered_resource_count','layer_sizes','binding_review_candidates','internal_prerequisite_review','groups_requiring_review','all_edges_preserved','execution_ready','authorizing')));
		$result['states'] = array_count_values( array_column( $edges, 'state' ) );
		$result['edge_families'] = array();
		$result['widget_contract_count'] = count($widget_contracts);
		$result['expression_reference_states']=array_count_values(array_column(array_filter($edges,static fn($e)=>$e['evidence']==='dynamic_expression_reference_candidate'),'state'));
		$result['expression_reference_count']=array_sum($result['expression_reference_states']);
		$result['native_document_alias_count']=count(array_filter($edges,static fn($e)=>($e['resolution_evidence']??'')==='native_elementor_listing_document'));
		$result['expression_opaque_count']=$signals['expression_opaque'];
		$result['expression_unresolved_value_count']=$signals['expression_unresolved_value'];
		$result['expression_candidates_runtime_verified']=false;
		$result['family_node_counts']=array_count_values(array_column($nodes,'family'));
        if($directInvocationInventory!==null){
            $result['direct_invocation_source_inventory']=[
                'state'=>$directInvocationInventory['state'],
                'source_roots_complete'=>$directInvocationInventory['source_roots_complete'],
                'consumer_coverage_complete'=>false,
                'files_scanned'=>$directInvocationInventory['files_scanned'],
                'bytes_scanned'=>$directInvocationInventory['bytes_scanned'],
                'literal_invocations'=>$directInvocationInventory['literal_invocation_count'],
                'dynamic_invocations'=>$directInvocationInventory['dynamic_invocation_count'],
                'snapshot_sha256'=>$directInvocationInventory['snapshot_sha256'],
                'blockers'=>$directInvocationInventory['blockers'],
            ];
            $result['direct_invocation_dynamic_sites']=$directInvocationInventory['dynamic_invocations'];
            if(true===($input['include_diagnostics']??false))$result['direct_invocation_candidates']=$directInvocationInventory['invocations'];
        }
        if($persistedInvocationInventory!==null){
            $result['persisted_invocation_source_inventory']=[
                'state'=>$persistedInvocationInventory['state'],'complete'=>false,'authorizing'=>false,
                'rows_scanned'=>$persistedInvocationInventory['rows_scanned'],
                'bytes_scanned'=>$persistedInvocationInventory['bytes_scanned'],
                'literal_invocations'=>$persistedInvocationInventory['literal_invocation_count'],
                'dynamic_invocations'=>$persistedInvocationInventory['dynamic_invocation_count'],
                'snapshot_sha256'=>$persistedInvocationInventory['snapshot_sha256'],
                'blockers'=>$persistedInvocationInventory['blockers'],
                'unscanned_surfaces'=>$persistedInvocationInventory['unscanned_surfaces']];
            $result['persisted_invocation_dynamic_sites']=$persistedInvocationInventory['dynamic_invocations'];
            if(true===($input['include_diagnostics']??false))$result['persisted_invocation_candidates']=$persistedInvocationInventory['invocations'];
        }

		if ( true === ( $input['include_diagnostics'] ?? false ) ) {
			$result['cycle_groups'] = $order['cycles'];
			$result['cyclic_group_plans'] = $group_plan['cyclic_groups'];
			$result['layer_sizes'] = array_map('count',$order['layers']);
			$result['unresolved_references'] = array_values(array_filter($edges,static fn($e)=>in_array($e['state'],array('outside_inventory_or_missing','ambiguous'),true)));
		}
		$result['dynamic_binding_observations'] = $signals['dynamic_bindings'];
		$result['provider_reference_counts'] = $signals['provider_references'];
		$result['unresolved_by_family'] = array();
		foreach ( $edges as $e ) if ( 'outside_inventory_or_missing' === $e['state'] || 'ambiguous' === $e['state'] ) {
			$k = $nodes[$e['from']]['family'] . '->' . $e['target_family'];
			$result['unresolved_by_family'][$k] = ($result['unresolved_by_family'][$k] ?? 0) + 1;
		}
		foreach ( $edges as $e ) { $k = $nodes[$e['from']]['family'] . '->' . $e['target_family']; $result['edge_families'][$k] = ( $result['edge_families'][$k] ?? 0 ) + 1; }
		if ( null !== $root ) {
			$seen = array( $root=>true ); $queue = array( $root ); $reverse = array();
			foreach ( $edges as $e ) if ( null !== $e['to'] ) $reverse[$e['to']][] = $e['from'];
			for ( $i=0; $i<count($queue); ++$i ) foreach ( $reverse[$queue[$i]] ?? array() as $n ) if ( ! isset($seen[$n]) ) { $seen[$n]=true; $queue[]=$n; }
			$forward = array(); foreach($edges as $e) if(null!==$e['to']) $forward[$e['from']][]=$e['to'];
			$requirements=array($root=>true);$pending=array($root);
			for($i=0;$i<count($pending);++$i) foreach($forward[$pending[$i]]??array() as $n) if(!isset($requirements[$n])){$requirements[$n]=true;$pending[]=$n;}
			$result['required_nodes']=array_slice($pending,1);
			$result['observed_requirement_order']=self::order(array_keys($requirements),$edges);
			$root_edges=array_values(array_filter($edges,static fn($e)=>isset($requirements[$e['from']])));
			$result['observed_group_plan']=self::group_plan(array_keys($requirements),$root_edges);
			$result['root'] = $root; $result['dependent_nodes'] = array_slice($queue,1);
			if ( true === ( $input['include_diagnostics'] ?? false ) ) $result['observed_reverse_impact']=self::observed_reverse_impact($root,$nodes,$edges);
			$result['direct_references'] = array_values(array_filter($edges,static fn($e)=>$e['from']===$root||$e['to']===$root));
            if($directInvocationInventory!==null){
                $result['direct_template_invocation_candidates']=[];
                foreach($edges as $edge){
                    if(($edge['to']??null)!==$root||($edge['evidence']??null)!=='php_direct_render_invocation')continue;
                    $node=$nodes[$edge['from']]??[];
                    $result['direct_template_invocation_candidates'][]=[
                        'source_path'=>$node['source_path']??null,'source_line'=>$node['source_line']??null,
                        'method'=>$node['subtype']??null,'source_ordinal'=>$node['source_ordinal']??null,
                        'argument_state'=>$node['argument_state']??null,'source_sha256'=>$node['definition_sha256']??null,
                        'loaded_at_scan'=>(bool)($node['loaded_at_scan']??false),
                        'evidence'=>'literal_php_render_invocation','template_id'=>(int)($nodes[$root]['id']??0),
                        'route_consumer_unresolved'=>true,'runtime_render_verified'=>false];
                }
            }
		}
		return $result;
	}
}
