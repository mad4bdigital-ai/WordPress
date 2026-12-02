<?php
// Static lexical evidence only: never include or execute inspected source.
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
        // Resolve only a direct literal methods field in a single endpoint array.
        if (($significant[$i+6] ?? null) === '[') {
            $depth = 1; $fields = 0; $methods = []; $ambiguous = false;
            for ($j=$i+7; isset($significant[$j]) && $depth>0; $j++) {
                $v=$significant[$j];
                if ($depth===1 && is_array($v) && $v[0]===T_ELLIPSIS) $ambiguous=true;
                if ($depth===1 && is_array($v) && $v[0]===T_CONSTANT_ENCAPSED_STRING && substr($v[1],1,-1)==='methods' && is_array($significant[$j+1]??null) && $significant[$j+1][0]===T_DOUBLE_ARROW) {
                    $fields++; $m=$significant[$j+2]??null;
                    if (is_array($m) && $m[0]===T_CONSTANT_ENCAPSED_STRING && in_array($significant[$j+3]??null,[',',']'],true)) {
                        $methods=preg_split('/\s*,\s*/',strtoupper(substr($m[1],1,-1)));
                    } else $ambiguous=true;
                }
                if (in_array($v,['[','(','{'],true)) $depth++;
                if (in_array($v,[']',')','}'],true)) $depth--;
            }
            if (!$ambiguous && $fields===1 && $methods && !array_diff($methods,['GET','POST','PUT','PATCH','DELETE','HEAD','OPTIONS'])) {
                $extra['methods']=array_values(array_unique($methods));
                $extra['method_resolution']='LEXICAL_LITERAL';
            }
        }
    }
    $evidence[] = $extra + ['operation'=>$name,'edge'=>$operations[$name],'line'=>$t[2],'literal'=>$literal ? substr($arg[1],1,-1) : null,'resolution'=>$literal ? 'LEXICAL_LITERAL' : 'UNRESOLVED_DYNAMIC'];
}
echo json_encode(['contract'=>'mad4b.architecture.lexical-evidence.v1','evidence'=>$evidence,'ownership_certified'=>false], JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
