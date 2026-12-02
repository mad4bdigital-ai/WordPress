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
function architecture_rest_endpoints(array $tokens): ?array {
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
            $endpoints=architecture_rest_endpoints($item);
            if ($endpoints===null) return null;
            $result=array_merge($result,$endpoints);
        }
        return $result;
    }
    if (!array_key_exists('methods',$fields) && !array_key_exists('callback',$fields)) return null;
    return [[
        'methods'=>isset($fields['methods']) ? architecture_methods($fields['methods']) : null,
        'callback'=>isset($fields['callback']) ? architecture_literal($fields['callback']) : null,
        'permission_callback'=>isset($fields['permission_callback']) ? architecture_literal($fields['permission_callback']) : null,
        'callback_resolution'=>'UNVERIFIED',
    ]];
}

$source = stream_get_contents(STDIN);
$tokens = token_get_all($source);
$evidence = [];
$operations = ['add_action'=>'SUBSCRIBES','add_filter'=>'SUBSCRIBES','do_action'=>'EMITS','apply_filters'=>'EMITS','register_rest_route'=>'REGISTERS','add_shortcode'=>'REGISTERS','register_post_type'=>'REGISTERS','register_taxonomy'=>'REGISTERS','get_option'=>'READS','update_option'=>'WRITES','delete_option'=>'WRITES','wp_schedule_event'=>'REGISTERS'];
$significant = array_values(array_filter($tokens, static fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE,T_COMMENT,T_DOC_COMMENT], true)));
foreach ($significant as $i => $t) {
    if (!is_array($t) || $t[0] !== T_STRING) continue;
    $name = strtolower($t[1]);
    if (!isset($operations[$name]) || ($significant[$i+1] ?? null) !== '(') continue;
    $previous = $significant[$i-1] ?? null;
    if (is_array($previous) && in_array($previous[0], [T_FUNCTION,T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON,T_NEW], true)) continue;
    $arg = $significant[$i+2] ?? null;
    $next = $significant[$i+3] ?? null;
    $literal = is_array($arg) && $arg[0] === T_CONSTANT_ENCAPSED_STRING && in_array($next,[',',')'],true);
    $extra = [];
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
    $evidence[] = $extra + ['operation'=>$name,'edge'=>$operations[$name],'line'=>$t[2],'literal'=>$literal ? substr($arg[1],1,-1) : null,'resolution'=>$literal ? 'LEXICAL_LITERAL' : 'UNRESOLVED_DYNAMIC'];
}
echo json_encode(['contract'=>'mad4b.architecture.lexical-evidence.v1','evidence'=>$evidence,'ownership_certified'=>false], JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
