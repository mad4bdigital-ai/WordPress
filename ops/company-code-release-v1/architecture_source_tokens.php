<?php
// Static lexical evidence only: never include or execute inspected source.

// Split only at top-level separators; unknown expressions remain unresolved.
function architecture_split(array $tokens, string $end, int $start = 0, bool $requireEnd = false): ?array {
    $parts = []; $part = []; $stack = [];
    $pairs = ['('=>')','['=>']','{'=>'}'];
    for ($i=$start; $i<count($tokens); $i++) {
        $t=$tokens[$i];
        if (is_array($t) && in_array($t[0], [T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES,T_ATTRIBUTE], true)) {
            $stack[] = $t[0] === T_ATTRIBUTE ? ']' : '}';
        } elseif (is_string($t)) {
            if (isset($pairs[$t])) $stack[]=$pairs[$t];
            elseif (in_array($t, [')',']','}'], true)) {
                if (!$stack) {
                    if ($t !== $end || ($requireEnd && $i !== count($tokens)-1)) return null;
                    if ($part) $parts[]=$part;
                    return $parts;
                }
                if (array_pop($stack)!==$t) return null;
            } elseif ($t===',' && !$stack) {
                if (!$part) return null;
                $parts[]=$part; $part=[]; continue;
            }
        }
        $part[]=$t;
    }
    return null;
}
function architecture_array(array $tokens): ?array {
    if (($tokens[0]??null)==='[' && end($tokens)===']') {
        return architecture_split($tokens, ']', 1, true);
    }
    if (is_array($tokens[0]??null) && $tokens[0][0]===T_ARRAY && ($tokens[1]??null)==='(' && end($tokens)===')') {
        return architecture_split($tokens, ')', 2, true);
    }
    return null;
}
function architecture_literal(array $tokens): ?string {
    return count($tokens)===1 && is_array($tokens[0]) && $tokens[0][0]===T_CONSTANT_ENCAPSED_STRING
        ? substr($tokens[0][1],1,-1) : null;
}
function architecture_methods(array $tokens): ?array {
    $known=['GET','POST','PUT','PATCH','DELETE','HEAD','OPTIONS'];
    $constants=['READABLE'=>['GET'],'CREATABLE'=>['POST'],'EDITABLE'=>['POST','PUT','PATCH'],
        'DELETABLE'=>['DELETE'],'ALLMETHODS'=>['GET','POST','PUT','PATCH','DELETE']];
    $literal=architecture_literal($tokens);
    if ($literal!==null) {
        $methods=preg_split('/\s*,\s*/', strtoupper(trim($literal)));
        return $methods && !array_diff($methods,$known) ? array_values(array_unique($methods)) : null;
    }
    if (count($tokens)===3 && is_array($tokens[0]) && is_array($tokens[1]) && is_array($tokens[2])
        && in_array($tokens[0][0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)
        && strtolower(ltrim($tokens[0][1],'\\'))==='wp_rest_server'
        && $tokens[1][0]===T_DOUBLE_COLON && $tokens[2][0]===T_STRING) {
        return $constants[$tokens[2][1]]??null;
    }
    $items=architecture_array($tokens);
    if ($items===null || !$items) return null;
    $methods=[];
    foreach ($items as $item) {
        // WP REST method maps use METHOD => true, or a list of method names.
        if (count($item)===3 && is_array($item[1]) && $item[1][0]===T_DOUBLE_ARROW) {
            $method=architecture_literal([$item[0]]);
            if ($method===null || !is_array($item[2]) || strtolower($item[2][1])!=='true') return null;
        } else $method=architecture_literal($item);
        if ($method===null || !in_array(strtoupper($method),$known,true)) return null;
        $methods[]=strtoupper($method);
    }
    return array_values(array_unique($methods));
}
function architecture_rest_endpoints(array $tokens, ?callable $resolveCallback=null): ?array {
    $items=architecture_array($tokens);
    if ($items===null) return null;
    $fields=[]; $nested=[];
    foreach ($items as $item) {
        if (is_array($item[1]??null) && $item[1][0]===T_DOUBLE_ARROW) {
            $key=architecture_literal([$item[0]]);
            if ($key===null || isset($fields[$key])) return null;
            $fields[$key]=array_slice($item,2);
        } else {
            $sub=architecture_array($item);
            if ($sub===null) return null;
            $nested[]=$item;
        }
    }
    if ($nested) {
        if (array_key_exists('methods',$fields) || array_key_exists('callback',$fields)) return null;
        $result=[];
        foreach ($nested as $item) {
            $endpoints=architecture_rest_endpoints($item,$resolveCallback);
            if ($endpoints===null) return null;
            $result=array_merge($result,$endpoints);
        }
        return $result;
    }
    if (!array_key_exists('methods',$fields) && !array_key_exists('callback',$fields)) return null;
    return [[
        'methods'=>isset($fields['methods']) ? architecture_methods($fields['methods']) : null,
        'callback'=>isset($fields['callback']) ? ($resolveCallback ? $resolveCallback($fields['callback']) : architecture_literal($fields['callback'])) : null,
        'permission_callback'=>isset($fields['permission_callback']) ? ($resolveCallback ? $resolveCallback($fields['permission_callback']) : architecture_literal($fields['permission_callback'])) : null,
        'callback_resolution'=>'UNVERIFIED',
    ]];
}



// Recognize only a direct, braced negative existence test. The surrounding
// lexical block is not proof of runtime order, exclusivity or equivalence.
function architecture_guard_at(array $tokens, int $i): ?array {
    if (($tokens[$i+1]??null)!=='(' || ($tokens[$i+2]??null)!=='!') return null;
    $call=$tokens[$i+3]??null;
    if (!is_array($call)||!in_array($call[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)) return null;
    $kind=strtolower(ltrim($call[1],'\\'));
    if (!in_array($kind,['function_exists','class_exists','interface_exists','trait_exists','enum_exists'],true)) return null;
    if (($tokens[$i+4]??null)!=='(') return null;
    $arg=$tokens[$i+5]??null;
    if (!is_array($arg)||$arg[0]!==T_CONSTANT_ENCAPSED_STRING) return null;
    $name=substr($arg[1],1,-1);
    // Escaped names are deliberately unresolved rather than decoded incorrectly.
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$name)) return null;
    $j=$i+6; $autoload=null;
    if (($tokens[$j]??null)===',') {
        $v=$tokens[$j+1]??null;
        if ($kind==='function_exists'||!is_array($v)||$v[0]!==T_STRING||!in_array(strtolower($v[1]),['true','false'],true)) return null;
        $autoload=strtolower($v[1])==='true'; $j+=2;
    }
    if (($tokens[$j]??null)!==')'||($tokens[$j+1]??null)!==')'||($tokens[$j+2]??null)!=='{') return null;
    return ['brace_index'=>$j+2,'predicate'=>$kind,'symbol'=>strtolower($name),'autoload'=>$autoload,'polarity'=>'ABSENT','line'=>$tokens[$i][2]];
}
function architecture_guard_contexts(array $tokens): array {
    $byIndex=[]; $starts=[]; $active=[]; $depth=0;
    foreach ($tokens as $i=>$t) {
        if (is_array($t)&&$t[0]===T_IF) {
            $guard=architecture_guard_at($tokens,$i);
            if ($guard!==null) $starts[$guard['brace_index']]=$guard;
        }
        if ($t==='{' || (is_array($t)&&in_array($t[0],[T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES],true))) {
            $depth++;
            if (isset($starts[$i])) {
                $guard=$starts[$i]; unset($guard['brace_index']); $active[$depth]=$guard;
            }
        } elseif ($t==='}') {
            unset($active[$depth]); $depth=max(0,$depth-1);
        } elseif ($active && is_array($t)) {
            $byIndex[$i]=array_values($active);
        }
    }
    return $byIndex;
}
// Narrow forwarding-body candidate: exactly return <named function>(variables).
// Does not certify argument equivalence, side effects, aliases or load order.
function architecture_forwarder(array $tokens, int $open): ?array {
    $depth=0; $n=count($tokens);
    for ($j=$open;$j<$n;$j++) {
        if ($tokens[$j]==='(') $depth++;
        elseif ($tokens[$j]===')' && --$depth===0) break;
    }
    if (($tokens[$j+1]??null)!=='{'||!is_array($tokens[$j+2]??null)||$tokens[$j+2][0]!==T_RETURN) return null;
    $call=$tokens[$j+3]??null;
    if (!is_array($call)||!in_array($call[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)||($tokens[$j+4]??null)!=='(') return null;
    $args=[]; $k=$j+5;
    while (($tokens[$k]??null)!==')') {
        $v=$tokens[$k]??null;
        if (!is_array($v)||$v[0]!==T_VARIABLE) return null;
        $args[]=$v[1]; $k++;
        if (($tokens[$k]??null)===')') break;
        if (($tokens[$k]??null)!==',') return null;
        $k++;
    }
    if (($tokens[$k+1]??null)!==';'||($tokens[$k+2]??null)!=='}') return null;
    return ['target'=>strtolower(ltrim($call[1],'\\')),'fully_qualified'=>$call[0]===T_NAME_FULLY_QUALIFIED,'arguments'=>$args];
}

// Source candidates only: no PHP from the inspected file is ever executed.
function architecture_symbols(array $tokens, array $operations, array $guards, array &$resourceScopes): array {
    $out=[]; $namespace=''; $depth=0; $scopes=[]; $pending=null; $namespaceScopes=[];
    $nameTypes=[T_STRING,T_NAME_QUALIFIED,T_NAME_FULLY_QUALIFIED,T_NAME_RELATIVE];
    $emit=static function($op,$edge,$line,$literal,$extra=[]) use (&$out) {
        $out[]=$extra+['operation'=>$op,'edge'=>$edge,'line'=>$line,'literal'=>$literal,'resolution'=>$literal===null?'UNRESOLVED_DYNAMIC':'LEXICAL_CANDIDATE'];
    };
    $text=static fn($t)=>is_array($t)?$t[1]:$t;
    $isName=static fn($t)=>is_array($t)&&in_array($t[0],$nameTypes,true);
    $qualify=static fn($name,$ns)=>strtolower(($ns!==''?$ns.'\\':'').$name);
    // Separate call-site evidence from ownership observations. The candidate
    // scope is lexical; inheritance, aliases and control flow are not proved.
    $effects=['wp_insert_post'=>'WRITE','wp_update_post'=>'WRITE','wp_delete_post'=>'WRITE','wp_trash_post'=>'WRITE',
        'add_post_meta'=>'WRITE','update_post_meta'=>'WRITE','delete_post_meta'=>'WRITE','update_metadata'=>'WRITE',
        'add_metadata'=>'WRITE','delete_metadata'=>'WRITE','wp_set_object_terms'=>'WRITE','wp_insert_term'=>'WRITE',
        'wp_update_term'=>'WRITE','wp_delete_term'=>'WRITE','wp_insert_user'=>'WRITE','wp_update_user'=>'WRITE',
        'wp_delete_user'=>'WRITE','wp_mail'=>'EXTERNAL','wp_remote_post'=>'EXTERNAL','wp_remote_request'=>'EXTERNAL',
        'wp_remote_get'=>'EXTERNAL','file_put_contents'=>'FILESYSTEM','unlink'=>'FILESYSTEM','rename'=>'FILESYSTEM',
        'fopen'=>'FILESYSTEM_UNKNOWN','exec'=>'EXTERNAL','shell_exec'=>'EXTERNAL','proc_open'=>'EXTERNAL',
        'wp_cache_set'=>'CACHE_WRITE','wp_cache_add'=>'CACHE_WRITE','wp_cache_delete'=>'CACHE_WRITE','wp_cache_flush'=>'CACHE_WRITE'];
    foreach($operations as $api=>$edge){
        if(in_array($edge,['WRITES','UNREGISTERS','UNSUBSCRIBES'],true))$effects[$api]=$edge;
        elseif(preg_match('/^(wp_schedule_|as_(enqueue|schedule)_)/',$api))$effects[$api]='SCHEDULE';
    }
    $imports=['class'=>[],'function'=>[]];$importScopes=[];$importUncertain=false;$importUncertainScopes=[];
    $resolveName=static function($token,$kind)use(&$namespace,&$imports,&$importUncertain){
        if(!is_array($token))return null;
        $raw=strtolower($token[1]);$slash=chr(92);
        if($token[0]===T_NAME_FULLY_QUALIFIED)return ltrim($raw,$slash);
        if($token[0]===T_NAME_RELATIVE)return strtolower(($namespace!==''?$namespace.$slash:'').substr($raw,10));
        if($importUncertain||!in_array($token[0],[T_STRING,T_NAME_QUALIFIED],true))return null;
        $parts=explode($slash,$raw);$first=$parts[0];
        $table=count($parts)>1?'class':$kind;
        if(isset($imports[$table][$first])){
            $base=$imports[$table][$first];array_shift($parts);
            return $base.($parts?$slash.implode($slash,$parts):'');
        }
        if($kind==='function'&&count($parts)===1&&$namespace!=='')return null; // native namespace/global fallback
        return strtolower(($namespace!==''?$namespace.$slash:'').$raw);
    };
    $site=static function($line,$caller,$kind,$target,$extra=[])use($emit){
        $emit('php_callable_site','CALLABLE_CANDIDATE',$line,$target,$extra+['caller'=>$caller,'call_kind'=>$kind]);
    };

    $resolveCallback=static function(array $cb,?string $class)use($resolveName){
        $valid=static fn($v)=>is_string($v)&&preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$v);
        $literal=architecture_literal($cb);
        if($literal!==null){
            $parts=explode('::',ltrim($literal,chr(92)));
            if(count($parts)>2)return null;
            foreach(explode(chr(92),$parts[0]) as $part)if(!$valid($part))return null;
            if(count($parts)===2&&!$valid($parts[1]))return null;
            return strtolower(implode('::',$parts));
        }
        $parts=architecture_array($cb);
        if(count($parts??[])!==2)return null;
        $method=architecture_literal($parts[1]);$base=$parts[0];
        if(!$valid($method))return null;
        $owner=null;
        if(count($base)===1&&is_array($base[0])&&$base[0][0]===T_VARIABLE&&$base[0][1]==='$this')$owner=$class;
        elseif(count($base)===1&&is_array($base[0])&&$base[0][0]===T_CLASS_C)$owner=$class;
        elseif(count($base)===3&&is_array($base[1])&&$base[1][0]===T_DOUBLE_COLON&&is_array($base[2])&&strtolower($base[2][1])==='class'){
            $raw=strtolower($base[0][1]??'');
            if($raw==='self')$owner=$class;
            elseif(!in_array($raw,['static','parent'],true))$owner=$resolveName($base[0],'class');
        }else{
            $value=architecture_literal($base);
            if($value!==null){$owner=ltrim($value,chr(92));foreach(explode(chr(92),$owner) as $part)if(!$valid($part))return null;}
        }
        return $owner!==null?strtolower($owner.'::'.$method):null;
    };
    $plainRoute=static fn($v)=>is_string($v)&&preg_match('~^/[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*/*$~D',$v);
    $abilityId=static fn($v)=>is_string($v)&&preg_match('~^[a-z0-9-]+/[a-z0-9-]+$~D',$v);

    // Fingerprint the lexical declaration through its actual scope terminator.
    // Ignore whitespace/comments, retain token kinds and literal bytes.
    // Attributes and other file-level context remain separate review concerns.
    $finishCallable=static function($scope,$end)use(&$out,$tokens){
        if(!in_array($scope['kind']??null,['function','class'],true)||!isset($scope['definition_index'],$scope['start_index']))return;
        $index=$scope['definition_index'];$start=$scope['start_index'];
        if($end<$start||$out[$index]['literal']!==$scope['name'])return;
        $material=[];
        for($k=$start;$k<=$end;$k++){
            $token=$tokens[$k];$material[]=is_array($token)?[token_name($token[0]),$token[1]]:$token;
        }
        $prefix=$scope['kind']==='class'?'type':'callable';
        $out[$index][$prefix.'_token_sha256']=hash('sha256',serialize($material));
        // Only the declaration identifier is normalized; recursive calls,
        // parameter names, types, modifiers and literals remain significant.
        if(isset($scope['name_index'])&&$end>$scope['name_index']&&($tokens[$end]??null)==='}') {
            $material[$scope['name_index']-$start]=['T_STRING','@declaration'];
            $out[$index][$prefix.'_rename_token_sha256']=hash('sha256',serialize($material));
        }
        $out[$index][$prefix.'_extent']='LEXICAL_TOKEN_CANDIDATE';
    };
    for ($i=0,$n=count($tokens);$i<$n;$i++) {
        $t=$tokens[$i]; $next=$tokens[$i+1]??null; $prev=$tokens[$i-1]??null;
        if ($t==='{') {
            $depth++;
            if ($pending!==null) {
                $scopes[$depth]=$pending; $pending=null;
            }
            continue;
        }
        if (is_array($t)&&in_array($t[0],[T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES],true)) { $depth++; continue; }
        if ($t==='}') {
            $finishCallable($scopes[$depth]??[],$i);
            unset($scopes[$depth]);
            if (isset($namespaceScopes[$depth])) { $namespace=$namespaceScopes[$depth]; unset($namespaceScopes[$depth]); $imports=$importScopes[$depth]??['class'=>[],'function'=>[]];unset($importScopes[$depth]);$importUncertain=$importUncertainScopes[$depth]??false;unset($importUncertainScopes[$depth]); }
            $depth=max(0,$depth-1); continue;
        }
        if ($t===';') { $finishCallable($pending??[],$i); $pending=null; continue; }
        if (!is_array($t)) continue;
        $caller=null;$class=null;
        foreach(array_reverse($scopes,true) as $active){
            if($active['kind']==='function'){$caller=$active['name'];$class=$active['class']??null;break;}
            if($active['kind']==='class')break;
        }
        if ($t[0]===T_NAMESPACE && ($isName($next)||$next==='{')) {
            $end=$next==='{'?$i+1:$i+2;
            if (in_array($tokens[$end]??null,[';','{'],true)) {
                if ($tokens[$end]==='{') {$namespaceScopes[$depth+1]=$namespace;$importScopes[$depth+1]=$imports;$importUncertainScopes[$depth+1]=$importUncertain;}
                $imports=['class'=>[],'function'=>[]];$importUncertain=false;
                $namespace=$next==='{'?'':trim($next[1],'\\');
                $i=$end-1;
            }
            continue;
        }
        // Namespace imports only. Trait use, closure capture and grouped
        // imports are not treated as simple aliases.
        if($t[0]===T_USE&&!$scopes){
            $j=$i+1;$kind='class';
            if(is_array($tokens[$j]??null)&&in_array($tokens[$j][0],[T_FUNCTION,T_CONST],true)){
                $kind=$tokens[$j][0]===T_FUNCTION?'function':'const';$j++;
            }
            $pairs=[];$valid=$kind!=='const';
            while($valid&&$isName($tokens[$j]??null)){
                $name=strtolower(ltrim($tokens[$j++][1],chr(92)));
                $parts=explode(chr(92),$name);$alias=end($parts);
                if(is_array($tokens[$j]??null)&&$tokens[$j][0]===T_AS){
                    $j++;if(!is_array($tokens[$j]??null)||$tokens[$j][0]!==T_STRING){$valid=false;break;}
                    $alias=strtolower($tokens[$j++][1]);
                }
                $pairs[$alias]=$name;
                if(($tokens[$j]??null)===';')break;
                if(($tokens[$j]??null)!==','){$valid=false;break;}
                $j++;
            }
            if($valid&&$pairs&&($tokens[$j]??null)===';'){
                foreach($pairs as $alias=>$name)$imports[$kind][$alias]=$name;
                $i=$j;continue;
            }
            // Do not guess a grouped import's aliases. Invalidate mappings
            // for the affected namespace and keep the uncertainty explicit.
            if($kind!=='const'){$imports[$kind]=[];$importUncertain=true;}
        }
        if (in_array($t[0],[T_CLASS,T_INTERFACE,T_TRAIT,T_ENUM],true)) {
            if (is_array($prev)&&$prev[0]===T_DOUBLE_COLON) continue;
            if ($isName($next)&&$next[0]===T_STRING && !(is_array($prev)&&$prev[0]===T_NEW)) {
                $symbol=$qualify($next[1],$namespace);
                $emit('php_class_definition','DEFINES_SYMBOL',$t[2],$symbol,['symbol_kind'=>strtolower($t[1]),'scope_depth'=>$depth,'lexical_guards'=>$guards[$i]??[]]);
                $definitionIndex=count($out)-1;
                $parent=null;
                if($t[0]===T_CLASS&&is_array($tokens[$i+2]??null)&&$tokens[$i+2][0]===T_EXTENDS)
                    $parent=$resolveName($tokens[$i+3]??null,'class');
                $emit('php_callable_site','CALLABLE_CANDIDATE',$t[2],$parent,['caller'=>null,'call_kind'=>'CLASS_PARENT','class'=>$symbol]);
                // Literal interface declarations are candidate contracts.
                for($j=$i+2;$j<$n&&$tokens[$j]!=='{'&&$tokens[$j]!==';';$j++){
                    if(is_array($tokens[$j])&&$tokens[$j][0]===T_IMPLEMENTS){
                        do{
                            $owner=$resolveName($tokens[++$j]??null,'class');
                            $site($t[2],null,'CLASS_INTERFACE',$owner,['class'=>$symbol]);
                            $j++;
                        }while(($tokens[$j]??null)===',');
                        break;
                    }
                }
                $start=$i;
                $modifiers=[T_FINAL,T_ABSTRACT];
                if(defined('T_READONLY'))$modifiers[]=T_READONLY;
                while($start>0&&is_array($tokens[$start-1])&&in_array($tokens[$start-1][0],$modifiers,true))--$start;
                $pending=['kind'=>'class','name'=>$symbol,'definition_index'=>$definitionIndex,
                          'start_index'=>$start,'name_index'=>$i+1];
            } elseif (is_array($prev)&&$prev[0]===T_NEW) {
                $pending=['kind'=>'class','name'=>null];
            }
            continue;
        }
        // Simple trait composition. Adaptation blocks are explicit gaps,
        // not guessed aliases or precedence.
        $directScope=$scopes[$depth]??null;
        if($t[0]===T_USE&&($directScope['kind']??null)==='class'&&$directScope['name']!==null){
            $j=$i+1;$traits=[];
            while($isName($tokens[$j]??null)){
                $traits[]=$resolveName($tokens[$j++],'class');
                if(($tokens[$j]??null)!==',')break;
                $j++;
            }
            $simple=($tokens[$j]??null)===';'&&$traits&&!in_array(null,$traits,true);
            foreach($traits as $trait)$site($t[2],null,'CLASS_TRAIT',$trait,['class'=>$directScope['name'],'simple'=>(bool)$simple]);
        }
        if ($t[0]===T_FUNCTION && !(is_array($prev)&&$prev[0]===T_USE)) {
            $j=$i+1;
            if ($text($tokens[$j]??null)==='&') $j++;
            $name=$tokens[$j]??null;
            $scope=$scopes[$depth]??null;$functionName=null;$methodClass=null;$definitionIndex=null;
            if ($isName($name)&&$name[0]===T_STRING&&($tokens[$j+1]??null)==='(') {
                if (($scope['kind']??null)==='class') {
                    $methodClass=$scope['name'];
                    if($methodClass!==null)$functionName=$methodClass.'::'.strtolower($name[1]);
                    if ($scope['name']!==null) $emit('php_method_definition','DEFINES_SYMBOL',$t[2],$scope['name'].'::'.strtolower($name[1]),['symbol_kind'=>'method','scope_depth'=>$depth]);
                } else {
                    $functionName=$qualify($name[1],$namespace);
                    $forward=architecture_forwarder($tokens,$j+1);
                    if ($forward!==null && !$forward['fully_qualified'] && $namespace!=='') $forward=null;
                    $emit('php_function_definition','DEFINES_SYMBOL',$t[2],$qualify($name[1],$namespace),['symbol_kind'=>'function','scope_depth'=>$depth,'lexical_guards'=>$guards[$i]??[],'forwarding_candidate'=>$forward]);
                }
            }
            if($functionName!==null){
                $definitionIndex=count($out)-1;
                $params=architecture_split($tokens,')',$j+2);
                foreach($params??[] as $param){
                    $k=0;if(($param[0]??null)==='?')$k++;
                    $type=$param[$k]??null;$variable=$param[$k+1]??null;
                    if(!$isName($type)||!is_array($variable)||$variable[0]!==T_VARIABLE)continue;
                    if(isset($param[$k+2])&&$param[$k+2]!=='=')continue;
                    $name=strtolower($type[1]);
                    if(in_array($name,['int','float','string','bool','array','object','mixed','callable','iterable','null','false','true','void','never','static','parent'],true))continue;
                    $owner=$name==='self'?$methodClass:$resolveName($type,'class');
                    if($owner!==null)$site($t[2],$functionName,'OBJECT_TYPE',$owner,['variable'=>$variable[1],'type_origin'=>'PARAMETER']);
                }
            }
            if($functionName===null&&$caller!==null)$site($t[2],$caller,'UNRESOLVED',null,['reason'=>'CLOSURE_SCOPE']);
            // Named methods and closures can contain nested scopes. Abstract methods have no body.
            $pending=['kind'=>'function','name'=>$functionName,'class'=>$methodClass];
            if($definitionIndex!==null){
                $start=$i;
                while($start>0&&is_array($tokens[$start-1])&&in_array($tokens[$start-1][0],[T_PUBLIC,T_PROTECTED,T_PRIVATE,T_STATIC,T_FINAL,T_ABSTRACT],true))--$start;
                $pending['definition_index']=$definitionIndex;
                $pending['start_index']=$start;
                $pending['name_index']=$j;
            }
            continue;
        }
        if (in_array($t[0],[T_INCLUDE,T_INCLUDE_ONCE,T_REQUIRE,T_REQUIRE_ONCE],true)) {
            $j=$i+1; $wrapped=($tokens[$j]??null)==='('; if ($wrapped) $j++;
            $base=$tokens[$j]??null; $levels=0;
            if (is_array($base)&&$base[0]===T_STRING&&strtolower($base[1])==='dirname'
                && ($tokens[$j+1]??null)==='(' && is_array($tokens[$j+2]??null)&&$tokens[$j+2][0]===T_DIR) {
                $k=$j+3; $levels=1;
                if (($tokens[$k]??null)===',') {
                    $v=$tokens[$k+1]??null;
                    if (!is_array($v)||$v[0]!==T_LNUMBER||!preg_match('/^[1-9][0-9]*$/D',$v[1])||(int)$v[1]>PHP_INT_SIZE*8) $levels=-1;
                    else $levels=(int)$v[1];
                    $k+=2;
                }
                if (($tokens[$k]??null)===')'&&$levels>0) $j=$k;
                else $levels=-1;
            } elseif (!is_array($base)||$base[0]!==T_DIR) $levels=-1;
            $path=$tokens[$j+2]??null; $end=$tokens[$j+3]??null;
            $literal=null;
            if ($levels>=0&&($tokens[$j+1]??null)==='.'&&is_array($path)&&$path[0]===T_CONSTANT_ENCAPSED_STRING
                && ($wrapped?$end===')':$end===';')) {
                $value=substr($path[1],1,-1);
                if (str_starts_with($value,'/')&&!str_contains($value,chr(92))&&!str_contains($value,'$')) $literal=$value;
            }
            $emit('php_include','LOADS_CANDIDATE',$t[2],$literal,['include_kind'=>strtolower($t[1]),'path_base'=>'SOURCE_DIR','parent_levels'=>max(0,$levels),'lexical_guards'=>$guards[$i]??[]]);
            continue;
        }
        // Candidate method/function calls within a named lexical scope.
        // Arrow-function bodies and dynamic dispatch cannot prove execution.
        if($caller!==null&&$t[0]===T_FN)$site($t[2],$caller,'UNRESOLVED',null,['reason'=>'ARROW_FUNCTION_SCOPE']);
        // Local new-expression type evidence is a candidate, not SSA or
        // definite assignment. Conflicting assignments do not choose a type.
        if($caller!==null&&$t[0]===T_VARIABLE&&$next==='='&&!(is_array($prev)&&in_array($prev[0],[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON],true))&&is_array($tokens[$i+2]??null)&&$tokens[$i+2][0]===T_NEW){
            $owner=$resolveName($tokens[$i+3]??null,'class');
            if($owner!==null&&!in_array($owner,['self','static','parent'],true))
                $site($t[2],$caller,'OBJECT_TYPE',$owner,['variable'=>$t[1],'type_origin'=>'NEW_EXPRESSION']);
        }
        // Recognize immediate literal ReflectionMethod invocation only.
        // Merely constructing a reflection object is not an invocation.
        if(($caller!==null||!$scopes)&&$t[0]===T_NEW&&$resolveName($next,'class')==='reflectionmethod'
            &&($tokens[$i+2]??null)==='('&&$prev==='('){
            $args=architecture_split($tokens,')',$i+3);
            if(count($args??[])===2){
                $end=$i+4+count($args[0])+count($args[1]);
                if(($tokens[$end]??null)===')'&&($tokens[$end+1]??null)===')'
                    &&is_array($tokens[$end+2]??null)&&$tokens[$end+2][0]===T_OBJECT_OPERATOR
                    &&is_array($tokens[$end+3]??null)&&in_array(strtolower($tokens[$end+3][1]),['invoke','invokeargs'],true)
                    &&($tokens[$end+4]??null)==='('){
                    $array=[ '[',...$args[0],',',...$args[1],']' ];
                    $target=$resolveCallback($array,$class);
                    if($target!==null)$site($t[2],$caller,'REFLECTION',$target,['dispatch'=>'CANDIDATE']);
                }
            }
        }
        if($caller!==null&&$t[0]===T_NEW)$site($t[2],$caller,'UNRESOLVED',null,['reason'=>'CONSTRUCTOR_UNRESOLVED']);
        if($caller!==null&&$t[0]===T_VARIABLE&&$next==='(')
            $site($t[2],$caller,'UNRESOLVED',null,['reason'=>'DYNAMIC_CALL']);
        if($isName($t)&&$next==='('){
            $api=strtolower(ltrim($t[1],chr(92)));
            // Match the exact token, never the line (several functions can
            // occur on one line). Unresolved namespace aliases and closures
            // cannot be attributed to a named callable.
            if (isset($operations[$api]) && $resolveName($t,'function')===$api
                && !(is_array($prev)&&in_array($prev[0],[T_FUNCTION,T_NEW,T_FN,T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON],true)))
                $resourceScopes[$i]=$caller;

            $name=strtolower(ltrim($t[1],chr(92)));
            $prevType=is_array($prev)?$prev[0]:null;
            $receiver=$tokens[$i-2]??null;
            $firstClass=isset($tokens[$i+2])&&is_array($tokens[$i+2])&&$tokens[$i+2][0]===T_ELLIPSIS&&($tokens[$i+3]??null)===')';
            if(!$firstClass&&in_array($prevType,[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON],true)){
                // Standalone regression scripts often call a class directly at
                // file scope. Keep these separate from named runtime callers.
                if(!$scopes&&$prevType===T_DOUBLE_COLON&&is_array($receiver)
                    &&!in_array(strtolower($receiver[1]),['static','self','parent'],true)
                    &&($base=$resolveName($receiver,'class'))!==null)
                    $emit('php_top_level_call','CALLABLE_CANDIDATE',$t[2],$base.'::'.$name,['call_kind'=>'METHOD']);
                if($caller!==null){
                    $target=null;$effect=null;
                    if(is_array($receiver)&&$receiver[0]===T_VARIABLE&&$receiver[1]==='$this'&&$class!==null)$target=$class.'::'.$name;
                    elseif($prevType===T_DOUBLE_COLON&&is_array($receiver)&&strtolower($receiver[1])==='self'&&$class!==null)$target=$class.'::'.$name;
                    elseif($prevType===T_DOUBLE_COLON&&is_array($receiver)&&strtolower($receiver[1])==='parent'&&$class!==null)$target=$class.'::'.$name;
                    elseif($prevType===T_DOUBLE_COLON&&is_array($receiver)&&!in_array(strtolower($receiver[1]),['static','self','parent'],true)&&($base=$resolveName($receiver,'class'))!==null)$target=$base.'::'.$name;
                    if(is_array($receiver)&&$receiver[0]===T_VARIABLE&&$receiver[1]==='$wpdb'){
                        if(in_array($name,['insert','update','delete','replace'],true))$effect='SQL_WRITE_CANDIDATE';
                        elseif($name==='query'||in_array($name,['get_results','get_row','get_col','get_var'],true)){
                            $args=architecture_split($tokens,')',$i+2);
                            $sql=isset($args[0])?architecture_literal($args[0]):null;
                            $effect='SQL_EFFECT_UNRESOLVED';
                            // Do not output SQL text. Classify only a leading
                            // literal verb; comments, interpolation, CTEs and
                            // composed statements require further analysis.
                            if($sql!==null&&preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME|GRANT|REVOKE|LOAD|CALL|SET|LOCK|UNLOCK|COMMIT|ROLLBACK)\b/i',$sql))
                                $effect='SQL_MUTATION_CANDIDATE';
                            elseif($sql!==null&&preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql))
                                $effect='SQL_READ_VERB_CANDIDATE';
                        }
                    }
                    $site($t[2],$caller,$target!==null?'METHOD':'UNRESOLVED',$target,
                        ['effect'=>$effect,'method'=>$name,'receiver_variable'=>($prevType!==T_DOUBLE_COLON&&is_array($receiver)&&$receiver[0]===T_VARIABLE&&$receiver[1]!=='$this'?$receiver[1]:null),'dispatch'=>($prevType===T_DOUBLE_COLON&&is_array($receiver)&&strtolower($receiver[1])==='parent')?'PARENT':'CANDIDATE','reason'=>$target===null?'RECEIVER_UNRESOLVED':null]);
                }
            }elseif(!$firstClass&&!in_array($prevType,[T_FUNCTION,T_NEW,T_FN],true)&&
                !($text($prev)==='&'&&is_array($tokens[$i-2]??null)&&$tokens[$i-2][0]===T_FUNCTION)){
                if(in_array($name,['add_action','add_filter'],true)&&$resolveName($t,'function')===$name&&($caller!==null||!$scopes)){
                    $args=architecture_split($tokens,')',$i+2);
                    $hook=isset($args[0])?architecture_literal($args[0]):null;
                    $cb=$args[1]??[];$target=architecture_literal($cb);
                    if($target!==null){
                        $target=preg_match('/^[A-Za-z0-9_:]+$/D',str_replace(chr(92),'',$target))?strtolower(ltrim($target,chr(92))):null;
                    }else{
                        $parts=architecture_array($cb);
                        if(is_array($parts)&&count($parts)===2){
                            $method=architecture_literal($parts[1]);$base=$parts[0];
                            if($method!==null&&preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$method)){
                                if(count($base)===1&&is_array($base[0])&&$base[0][0]===T_VARIABLE&&$base[0][1]==='$this'&&$class!==null)$target=$class.'::'.strtolower($method);
                                elseif(count($base)===3&&is_array($base[1])&&$base[1][0]===T_DOUBLE_COLON&&is_array($base[2])&&strtolower($base[2][1])==='class'){
                                    $owner=strtolower($base[0][1]??'')==='self'?$class:$resolveName($base[0],'class');
                                    if($owner!==null)$target=$owner.'::'.strtolower($method);
                                }
                                elseif(($literal=architecture_literal($base))!==null&&preg_match('/^[A-Za-z0-9_]+$/D',str_replace(chr(92),'',$literal)))$target=strtolower(ltrim($literal,chr(92))).'::'.strtolower($method);
                            }
                        }
                    }
                    $site($t[2],$caller,'SUBSCRIPTION',$target,['hook'=>$hook,'hook_kind'=>$name,'native_api_candidate'=>true]);
                }
                if(!$scopes&&in_array($name,['do_action','apply_filters'],true)&&$resolveName($t,'function')===$name){
                    $args=architecture_split($tokens,')',$i+2);
                    $site($t[2],null,'EMISSION',$name,['hook'=>isset($args[0])?architecture_literal($args[0]):null,'hook_kind'=>$name,'native_api_candidate'=>true]);
                }
                if(($caller!==null||!$scopes)&&in_array($name,['register_rest_route','rest_do_request','wp_register_ability','wp_get_ability'],true)&&$resolveName($t,'function')===$name){
                    $args=architecture_split($tokens,')',$i+2);
                    if($name==='register_rest_route'){
                        $ns=architecture_literal($args[0]??[]);$route=architecture_literal($args[1]??[]);
                        $path=is_string($ns)&&is_string($route)?'/'.trim($ns,'/').'/'.ltrim($route,'/'):null;
                        if($plainRoute($path)){
                            $endpoints=architecture_rest_endpoints($args[2]??[],static fn($cb)=>$resolveCallback($cb,$class));
                            foreach($endpoints??[] as $ep)if($ep['methods']){
                                $site($t[2],$caller,'REST_REGISTRATION',$ep['callback'],['route'=>$path,'methods'=>$ep['methods'],'permission_callback'=>$ep['permission_callback'],'native_api_candidate'=>true]);
                            }
                        }
                    }elseif($name==='rest_do_request'&&count($args??[])===1){
                        $arg=$args[0];$method=null;$path=architecture_literal($arg);
                        if($path!==null)$method='GET';
                        elseif(is_array($arg[0]??null)&&$arg[0][0]===T_NEW&&$resolveName($arg[1]??null,'class')==='wp_rest_request'&&($arg[2]??null)==='('&&end($arg)===')'){
                            $params=architecture_split($arg,')',3,true);
                            if(count($params??[])===2){$method=architecture_literal($params[0]);$path=architecture_literal($params[1]);}
                        }
                        if($plainRoute($path)&&in_array($method,['GET','POST','PUT','PATCH','DELETE','HEAD','OPTIONS'],true))
                            $site($t[2],$caller,'REST_REQUEST',$name,['route'=>$path,'method'=>$method,'native_api_candidate'=>true]);
                    }elseif($name==='wp_register_ability'){
                        $id=architecture_literal($args[0]??[]);$fields=architecture_array($args[1]??[]);
                        $callbacks=[];$permission=null;$valid=true;
                        foreach($fields??[] as $field){
                            if(!is_array($field[1]??null)||$field[1][0]!==T_DOUBLE_ARROW){$valid=false;break;}
                            $key=architecture_literal([$field[0]]);
                            if($key===null){$valid=false;break;}
                            if($key==='execute_callback')$callbacks[]=$resolveCallback(array_slice($field,2),$class);
                            if($key==='permission_callback')$permission=$resolveCallback(array_slice($field,2),$class);
                        }
                        if($valid&&$abilityId($id)&&count($callbacks)===1)
                            $site($t[2],$caller,'ABILITY_REGISTRATION',$callbacks[0],['ability'=>$id,'permission_callback'=>$permission,'native_api_candidate'=>true]);
                    }elseif($name==='wp_get_ability'&&count($args??[])===1){
                        $id=architecture_literal($args[0]);$end=$i+2+count($args[0]);
                        if($abilityId($id)&&($tokens[$end]??null)===')'&&is_array($tokens[$end+1]??null)&&$tokens[$end+1][0]===T_OBJECT_OPERATOR
                            &&is_array($tokens[$end+2]??null)&&strtolower($tokens[$end+2][1])==='execute'&&($tokens[$end+3]??null)==='(')
                            $site($t[2],$caller,'ABILITY_REQUEST',$name,['ability'=>$id,'native_api_candidate'=>true]);
                    }
                }
                if(!$scopes&&in_array($name,['call_user_func','call_user_func_array'],true)&&$resolveName($t,'function')===$name){
                    $args=architecture_split($tokens,')',$i+2);
                    $target=$resolveCallback($args[0]??[],null);
                    if($target!==null)$site($t[2],null,'INDIRECT',$target,['dispatch'=>'CANDIDATE']);
                }
                if(!$scopes&&($topTarget=$resolveName($t,'function'))!==null)
                    $emit('php_top_level_call','CALLABLE_CANDIDATE',$t[2],$topTarget,['call_kind'=>'FUNCTION']);
                if($caller!==null){
                    $target=$resolveName($t,'function');
                    $effect=in_array($t[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)?($effects[$name]??null):null;
                    $extra=['effect'=>$effect];
                    if(in_array($target,['call_user_func','call_user_func_array'],true)){
                        $args=architecture_split($tokens,')',$i+2);
                        $indirect=$resolveCallback($args[0]??[],$class);
                        $site($t[2],$caller,$indirect!==null?'INDIRECT':'UNRESOLVED',$indirect,['reason'=>$indirect===null?'DYNAMIC_CALLBACK':null]);
                    }

                    if(in_array($name,['do_action','apply_filters'],true)&&$target===$name){
                        $args=architecture_split($tokens,')',$i+2);
                        $extra['hook']=isset($args[0])?architecture_literal($args[0]):null;
                        $extra['hook_kind']=$name;
                        $extra['native_api_candidate']=true;
                        $site($t[2],$caller,'EMISSION',$target,$extra);
                    }else $site($t[2],$caller,$target!==null?'FUNCTION':'UNRESOLVED',$target,$extra);
                }
            }
        }
        // Explicit global/FQN calls only. Aliases, methods, dynamic and namespaced fallback remain unresolved.
        if ($isName($t)&&$next==='(') {
            if (isset($operations[strtolower(ltrim($t[1],'\\'))])) continue;
            if (is_array($prev)&&in_array($prev[0],[T_FUNCTION,T_NEW,T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON,T_FN],true)) continue;
            if ($text($prev)==='&' && is_array($tokens[$i-2]??null)&&$tokens[$i-2][0]===T_FUNCTION) continue;
            if (($tokens[$i+2]??null)!==null && is_array($tokens[$i+2])&&$tokens[$i+2][0]===T_ELLIPSIS&&($tokens[$i+3]??null)===')') continue;
            if ($t[0]===T_NAME_FULLY_QUALIFIED) $emit('php_function_call','REFERENCES_SYMBOL',$t[2],strtolower(ltrim($t[1],'\\')),['symbol_kind'=>'function']);
            // Global unqualified calls may use function imports. Keep their identity as a candidate, never certify.
            elseif ($t[0]===T_STRING && $namespace==='') $emit('php_function_call','REFERENCES_SYMBOL',$t[2],strtolower($t[1]),['symbol_kind'=>'function','alias_resolution'=>'UNVERIFIED']);
        }
    }
    return $out;
}

function architecture_extract(string $source): array {
$tokens = token_get_all($source);
$evidence = [];
$operations = ['add_action'=>'SUBSCRIBES','add_filter'=>'SUBSCRIBES','do_action'=>'EMITS','apply_filters'=>'EMITS','register_rest_route'=>'REGISTERS','add_shortcode'=>'REGISTERS','register_post_type'=>'REGISTERS','register_taxonomy'=>'REGISTERS','get_option'=>'READS','update_option'=>'WRITES','delete_option'=>'WRITES','wp_schedule_event'=>'REGISTERS'];
// Explicit API signatures: resource position differs between APIs.
$apiSignatures = [
    'add_option'=>['WRITES',0], 'get_site_option'=>['READS',0], 'add_site_option'=>['WRITES',0],
    'update_site_option'=>['WRITES',0], 'delete_site_option'=>['WRITES',0],
    'get_transient'=>['READS',0], 'set_transient'=>['WRITES',0], 'delete_transient'=>['WRITES',0],
    'get_site_transient'=>['READS',0], 'set_site_transient'=>['WRITES',0], 'delete_site_transient'=>['WRITES',0],
    'register_setting'=>['REGISTERS',1], 'unregister_setting'=>['UNREGISTERS',1],
    'wp_schedule_event'=>['REGISTERS',2], 'wp_schedule_single_event'=>['REGISTERS',1],
    'wp_next_scheduled'=>['CONSUMES',0], 'wp_unschedule_event'=>['UNREGISTERS',1],
    'wp_clear_scheduled_hook'=>['UNREGISTERS',0],
    'as_enqueue_async_action'=>['REGISTERS',0], 'as_schedule_single_action'=>['REGISTERS',1],
    'as_schedule_recurring_action'=>['REGISTERS',2], 'as_schedule_cron_action'=>['REGISTERS',2],
    'as_next_scheduled_action'=>['CONSUMES',0], 'as_unschedule_action'=>['UNREGISTERS',0],
    'as_unschedule_all_actions'=>['UNREGISTERS',0],
    'wp_register_script'=>['REGISTERS',0], 'wp_enqueue_script'=>['CONSUMES',0],
    'wp_deregister_script'=>['UNREGISTERS',0], 'wp_dequeue_script'=>['UNREGISTERS',0],
    'wp_register_style'=>['REGISTERS',0], 'wp_enqueue_style'=>['CONSUMES',0],
    'wp_deregister_style'=>['UNREGISTERS',0], 'wp_dequeue_style'=>['UNREGISTERS',0],
    'add_menu_page'=>['REGISTERS',3], 'add_submenu_page'=>['REGISTERS',4],
    'remove_menu_page'=>['UNREGISTERS',0], 'remove_submenu_page'=>['UNREGISTERS',1],
    'register_block_type'=>['REGISTERS',0], 'unregister_block_type'=>['UNREGISTERS',0],
    'add_role'=>['REGISTERS',0], 'remove_role'=>['UNREGISTERS',0],
    'current_user_can'=>['CONSUMES',0], 'user_can'=>['CONSUMES',1],
    'remove_action'=>['UNSUBSCRIBES',0], 'remove_filter'=>['UNSUBSCRIBES',0],
    'has_action'=>['CONSUMES',0], 'has_filter'=>['CONSUMES',0],
    'shortcode_exists'=>['CONSUMES',0], 'remove_shortcode'=>['UNREGISTERS',0],
    'post_type_exists'=>['CONSUMES',0], 'taxonomy_exists'=>['CONSUMES',0],
    'wp_register_ability'=>['REGISTERS',0], 'wp_unregister_ability'=>['UNREGISTERS',0],
    'wp_get_ability'=>['CONSUMES',0], 'wp_has_ability'=>['CONSUMES',0],
    'wp_register_ability_category'=>['REGISTERS',0], 'wp_get_ability_category'=>['CONSUMES',0],
    'wp_has_ability_category'=>['CONSUMES',0], 'wp_unregister_ability_category'=>['UNREGISTERS',0],
    'register_post_meta'=>['REGISTERS',1], 'unregister_post_meta'=>['UNREGISTERS',1],
    'register_term_meta'=>['REGISTERS',1], 'unregister_term_meta'=>['UNREGISTERS',1],
    'register_meta'=>['REGISTERS',1], 'unregister_meta_key'=>['UNREGISTERS',1],
    'get_post_meta'=>['READS',1], 'add_post_meta'=>['WRITES',1], 'update_post_meta'=>['WRITES',1], 'delete_post_meta'=>['WRITES',1],
    'get_term_meta'=>['READS',1], 'add_term_meta'=>['WRITES',1], 'update_term_meta'=>['WRITES',1], 'delete_term_meta'=>['WRITES',1],
    'get_user_meta'=>['READS',1], 'add_user_meta'=>['WRITES',1], 'update_user_meta'=>['WRITES',1], 'delete_user_meta'=>['WRITES',1],
    'get_metadata'=>['READS',2], 'add_metadata'=>['WRITES',2], 'update_metadata'=>['WRITES',2], 'delete_metadata'=>['WRITES',2],
    'get_theme_mod'=>['READS',0], 'set_theme_mod'=>['WRITES',0], 'remove_theme_mod'=>['WRITES',0],

];
foreach ($apiSignatures as $api=>$signature) $operations[$api]=$signature[0];
$significant = array_values(array_filter($tokens, static fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE,T_COMMENT,T_DOC_COMMENT], true)));
$guardContexts=architecture_guard_contexts($significant);
foreach ($significant as $i => $t) {
    if (!is_array($t) || !in_array($t[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)) continue;
    $name = strtolower(ltrim($t[1],chr(92)));
    if (!isset($operations[$name]) || ($significant[$i+1] ?? null) !== '(') continue;
    $previous = $significant[$i-1] ?? null;
    if (is_array($previous) && in_array($previous[0], [T_FUNCTION,T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON,T_NEW], true)) continue;
    $arg = $significant[$i+2] ?? null;
    $next = $significant[$i+3] ?? null;
    $literal = is_array($arg) && $arg[0] === T_CONSTANT_ENCAPSED_STRING && in_array($next,[',',')'],true);
    if (isset($apiSignatures[$name]) && $apiSignatures[$name][1] !== 0) {
        $apiArgs=architecture_split($significant, ')', $i+2);
        $resource=$apiArgs[$apiSignatures[$name][1]]??[];
        $arg=$resource[0]??null;
        $literal=architecture_literal($resource)!==null;
    }
    $extra = ['lexical_guards'=>$guardContexts[$i]??[],'token_index'=>$i];
    $identity=$literal ? substr($arg[1],1,-1) : null;
    // Keep schema scope and data stores distinct. Never guess a post type
    // from a post ID or collapse a schema into a data key.
    if (in_array($name,['register_post_meta','unregister_post_meta','register_term_meta','unregister_term_meta','register_meta','unregister_meta_key','get_metadata','add_metadata','update_metadata','delete_metadata'],true)) {
        $scope=architecture_literal($apiArgs[0]??[]);
        if ($scope===null || $identity===null) $identity=null;
        else $identity=json_encode([$scope,$identity],JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
        $literal=$identity!==null;
    }

    // Discover the versioned policy protocol, not a list of policy IDs.
    // Only its literal contract argument is recorded; payload values are never exported.
    if ($name==='do_action' && is_string($identity) && preg_match('~^mad4b/native_[a-z0-9_]+_policy/[a-z0-9_/-]+$~D',$identity)) {
        $args=architecture_split($significant, ')', $i+2);
        $policy=architecture_literal($args[2]??[]);
        $extra['policy_contract_id']=is_string($policy)&&strlen($policy)<=128&&preg_match('/^[a-z][a-z0-9_.-]*\.v[1-9][0-9]*$/D',$policy)?$policy:null;
        $extra['policy_argument_count']=is_array($args)?count($args)-1:null;
    }
    if ($name === 'register_rest_route') {
        $route = $significant[$i+4] ?? null;
        $extra['route'] = $literal && $next === ',' && is_array($route) && $route[0] === T_CONSTANT_ENCAPSED_STRING && ($significant[$i+5] ?? null) === ',' ? substr($route[1],1,-1) : null;
        $extra['method_resolution'] = 'UNRESOLVED';
        $extra['methods'] = [];
        $args = architecture_split($significant, ')', $i+2);
        $endpoints = isset($args[2]) ? architecture_rest_endpoints($args[2]) : null;
        $extra['endpoints'] = $endpoints ?? [];
        if ($endpoints !== null && $endpoints !== []) {
            $methods = []; $complete = true;
            foreach ($endpoints as $endpoint) {
                if ($endpoint['methods'] === null) $complete = false;
                else $methods = array_merge($methods, $endpoint['methods']);
            }
            $extra['methods'] = array_values(array_unique($methods));
            $extra['method_resolution'] = $complete ? 'LEXICAL_LITERAL' : 'UNRESOLVED';
        }
        $extra['override'] = isset($args[3]) && count($args[3]) === 1 && is_array($args[3][0]) && in_array(strtolower($args[3][0][1]), ['true','false'], true)
            ? strtolower($args[3][0][1]) === 'true' : (isset($args[3]) ? null : false);
    }
    $evidence[] = $extra + ['operation'=>$name,'edge'=>$operations[$name],'line'=>$t[2],'literal'=>$identity,'resolution'=>$literal ? 'LEXICAL_LITERAL' : 'UNRESOLVED_DYNAMIC'];
}
$resourceScopes=[];
$symbols=architecture_symbols($significant,$operations,$guardContexts,$resourceScopes);
foreach ($evidence as &$observation) {
    $observation['api_binding']=array_key_exists($observation['token_index'],$resourceScopes)?'LEXICAL_GLOBAL_CANDIDATE':'UNRESOLVED';
    $observation['caller']=$resourceScopes[$observation['token_index']]??null;
    $observation['callable_scope']=$observation['caller']!==null?'LEXICAL_NAMED_SCOPE':'UNATTRIBUTED';
    unset($observation['token_index']);
}
unset($observation);
$evidence=array_merge($evidence,$symbols);
return ['contract'=>'mad4b.architecture.lexical-evidence.v1','evidence'=>$evidence,'ownership_certified'=>false];
}
if (($argv[1]??null)==='--worker') {
    // Binary-safe length framing; source is tokenized, never executed.
    while (($header=fgets(STDIN))!==false) {
        if (!preg_match('/^(0|[1-9][0-9]*)\n$/D',$header)) exit(2);
        $size=(int)trim($header);
        $source='';
        while (strlen($source)<$size) {
            $chunk=fread(STDIN,min(65536,$size-strlen($source)));
            if ($chunk===false||$chunk==='') exit(3);
            $source.=$chunk;
        }
        try {
            $result=architecture_extract($source);
            $reply=json_encode($result,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $e) {
            $reply=json_encode(['error'=>get_class($e)],JSON_THROW_ON_ERROR);
        }
        echo $reply,PHP_EOL;
        fflush(STDOUT);
        unset($source,$result,$reply);
    }
} else {
    echo json_encode(architecture_extract(stream_get_contents(STDIN)),JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),PHP_EOL;
}
