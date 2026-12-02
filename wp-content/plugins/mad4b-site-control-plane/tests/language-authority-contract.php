<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-mad4b-scp-language-authority.php';
foreach ([['fr',null,'en_US','fr','wpml'],[null,'es','en_US','es','polylang'],[null,null,'ar_EG','ar_EG','wordpress'],['fr','es','en_US',null,'conflict'],[null,null,null,null,null]] as [$w,$p,$l,$expected,$provider]) {
 $r=MAD4B_SCP_Language_Authority::select($w,$p,$l);
 if($r['language']!==$expected || $r['provider']!==$provider) throw new RuntimeException('Language authority mismatch');
 echo 'PASS '.($provider??'unresolved').PHP_EOL;
}

function get_option($name,$default=null) { return $GLOBALS['site_locale'] ?? $default; }
function get_locale() { return 'de_DE'; } // switched request locale, not site default
function has_filter($name) { return !empty($GLOBALS['wpml_active']); }
function apply_filters($name,$value,...$args) {
    if ($name==='wpml_default_language') return $GLOBALS['wpml_default'] ?? null;
    if ($name==='wpml_post_language_details') return $GLOBALS['post_languages'][$args[0]] ?? null;
    return $value;
}
function authority_assert($label,$actual,$expected) {
    if ($actual!==$expected) throw new RuntimeException($label.': '.json_encode($actual));
    echo 'PASS '.$label.PHP_EOL;
}
$GLOBALS['site_locale']='';
authority_assert('native default ignores switched locale',MAD4B_SCP_Language_Authority::resolve_default_language()['language'],'en_US');
$GLOBALS['site_locale']='es_ES';
$a=MAD4B_SCP_Language_Authority::resolve_default_language();
authority_assert('configured site locale',$a['language'],'es_ES');
authority_assert('native post language',MAD4B_SCP_Language_Authority::document_context(3,$a)['is_default_language'],true);
$GLOBALS['wpml_active']=true;
authority_assert('active provider unresolved',MAD4B_SCP_Language_Authority::resolve_default_language()['state'],'unresolved');
$GLOBALS['wpml_default']='es';
$GLOBALS['post_languages']=[11=>['language_code'=>'es'],12=>['language_code'=>'fr']];
$a=MAD4B_SCP_Language_Authority::resolve_default_language();
authority_assert('provider source default',$a['language'],'es');
authority_assert('reference document',MAD4B_SCP_Language_Authority::document_context(11,$a)['is_default_language'],true);
authority_assert('translated document',MAD4B_SCP_Language_Authority::document_context(12,$a)['is_default_language'],false);
authority_assert('missing provider evidence',MAD4B_SCP_Language_Authority::document_context(13,$a)['is_default_language'],null);
authority_assert('locale spelling',MAD4B_SCP_Language_Authority::language_key('pt_BR'),'pt-br');
authority_assert('regional language is not collapsed',MAD4B_SCP_Language_Authority::select('pt-BR','pt-PT','en_US')['state'],'unresolved');
authority_assert('equivalent locale spelling',MAD4B_SCP_Language_Authority::select('pt-BR','pt_BR',null)['provider'],'wpml');
$GLOBALS['wpml_default']='nl';
$GLOBALS['post_languages'][14]=['language_code'=>'nl'];
$GLOBALS['post_languages'][15]=['language_code'=>'nl_NL'];
$a=MAD4B_SCP_Language_Authority::resolve_default_language();
authority_assert('new provider language',$a['language'],'nl');
authority_assert('new language document',MAD4B_SCP_Language_Authority::document_context(14,$a)['is_default_language'],true);
authority_assert('distinct regional document',MAD4B_SCP_Language_Authority::document_context(15,$a)['is_default_language'],false);
authority_assert('invalid language syntax',MAD4B_SCP_Language_Authority::language_key('en<script>'),null);
