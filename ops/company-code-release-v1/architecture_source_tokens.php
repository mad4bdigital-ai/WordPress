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
    }
    $evidence[] = $extra + ['operation'=>$name,'edge'=>$operations[$name],'line'=>$t[2],'literal'=>$literal ? substr($arg[1],1,-1) : null,'resolution'=>$literal ? 'LEXICAL_LITERAL' : 'UNRESOLVED_DYNAMIC'];
}
echo json_encode(['contract'=>'mad4b.architecture.lexical-evidence.v1','evidence'=>$evidence,'ownership_certified'=>false], JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
