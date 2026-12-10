<?php
/**
 * Read-only migration census: wp eval-file tools/central_mu_presentation_role_plan.php
 * Native Elementor Advanced CSS Classes are the durable binding, not local IDs in plugin code.
 * Historical IDs below are migration evidence only; existing authored roles survive ID changes.
 * The caller must reconcile ambiguous/unmatched records before a package cutover.
 */
function mad4b_presentation_role_seeds(): array {
    return [
        'listing-background'=>['ids'=>['035c060','46370df3','1bc9269','85bc6bc'],'kinds'=>['container'],'post_type'=>'jet-engine'],
        'destination-card'=>['ids'=>['85bc6bc'],'kinds'=>['container'],'post_type'=>'jet-engine','family'=>'destination-card'],
        'destination-banner'=>['ids'=>['e8501fc'],'kinds'=>['call-to-action'],'post_type'=>'jet-engine'],
        'top-cities-listing'=>['ids'=>['b25dbff'],'kinds'=>['jet-listing-grid'],'post_type'=>'elementor_library'],
        'scenic-label-container'=>['ids'=>['95d1c9c'],'kinds'=>['container'],'post_type'=>'jet-engine','family'=>'scenic'],
        'scenic-title'=>['ids'=>['3b68b75'],'kinds'=>['jet-listing-dynamic-link'],'post_type'=>'jet-engine','family'=>'scenic'],
        'scenic-count'=>['ids'=>['402c8ca'],'kinds'=>['jet-listing-dynamic-field'],'post_type'=>'jet-engine','family'=>'scenic'],
        'reviews-section'=>['ids'=>['dcae8b6'],'kinds'=>['container'],'post_type'=>'elementor_library','family'=>'reviews'],
        'reviews-gallery-container'=>['ids'=>['b9c2361'],'kinds'=>['container'],'post_type'=>'elementor_library','family'=>'reviews'],
        'reviews-gallery'=>['ids'=>['d3b8065'],'kinds'=>['uael-image-gallery'],'post_type'=>'elementor_library','family'=>'reviews'],
    ];
}
function mad4b_presentation_role_flatten(array $nodes,array $parents=[]): array {
    $flat=[];
    foreach ($nodes as $node) {
        if (!is_array($node))continue;
        $id=(string)($node['id']??'');
        if (!preg_match('/^[a-f0-9]{5,16}$/D',$id))continue;
        $flat[]=['id'=>$id,'kind'=>(string)($node['widgetType']??$node['elType']??''),'settings'=>(array)($node['settings']??[]),'parents'=>$parents];
        $flat=array_merge($flat,mad4b_presentation_role_flatten((array)($node['elements']??[]),array_merge($parents,[$id])));
    }
    return $flat;
}
function mad4b_presentation_role_plan(array $document): array {
    $flat=mad4b_presentation_role_flatten((array)($document['elements']??[]));
    $counts=array_count_values(array_column($flat,'id'));
    $by_id=[];
    foreach($flat as $node)if($counts[$node['id']]===1)$by_id[$node['id']]=$node;
    $scenic=isset($by_id['95d1c9c'],$by_id['3b68b75'],$by_id['402c8ca'])
        && in_array('95d1c9c',$by_id['3b68b75']['parents'],true) && in_array('95d1c9c',$by_id['402c8ca']['parents'],true)
        && $by_id['3b68b75']['kind']==='jet-listing-dynamic-link' && $by_id['402c8ca']['kind']==='jet-listing-dynamic-field';
    $reviews=isset($by_id['dcae8b6'],$by_id['b9c2361'],$by_id['d3b8065'])
        && in_array('dcae8b6',$by_id['b9c2361']['parents'],true) && in_array('b9c2361',$by_id['d3b8065']['parents'],true)
        && $by_id['d3b8065']['kind']==='uael-image-gallery';
    // Canonical document lineage is resolved by WPML; a copied widget ID alone is not a card identity.
    $card=($document['source_title']??'')==='Destination/Zone Terms Listing';
    $rows=[];
    foreach ($flat as $node) foreach (mad4b_presentation_role_seeds() as $role=>$seed) {
        $s=$node['settings'];$class='mad4b-role-'.$role;
        $classes=preg_split('/\s+/',trim((string)($s['css_classes']??'').' '.(string)($s['_css_classes']??'')),-1,PREG_SPLIT_NO_EMPTY);
        $authored=in_array($class,$classes,true);
        $legacy=in_array($node['id'],$seed['ids'],true);
        if (!$authored && !$legacy)continue;
        if (($document['post_type']??'')!==$seed['post_type'] || !in_array($node['kind'],$seed['kinds'],true))continue;
        $family=$seed['family']??'';
        // The original background rules applied only to existing listing elements.
        $family_ok=$family===''||($family==='scenic'&&$scenic)||($family==='reviews'&&$reviews)||($family==='destination-card'&&$card);
        $state=$counts[$node['id']]!==1?'AMBIGUOUS':($authored?'ALREADY_AUTHORED':($family_ok?'READY_TO_RECONCILE':'REVIEW_LINEAGE'));
        $rows[]=['document_id'=>(int)$document['id'],'element_id'=>$node['id'],'kind'=>$node['kind'],'role'=>$class,'state'=>$state];
    }
    return $rows;
}
if (defined('WP_CLI')&&WP_CLI&&isset($GLOBALS['wpdb'])) {
    global $wpdb;
    // SQL is read-only and returns the original saved Elementor trees, without mutating options or content.
    $docs=$wpdb->get_results("SELECT p.ID,p.post_type,p.post_title,m.meta_value FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_elementor_data' WHERE p.post_status='publish' AND p.post_type IN ('jet-engine','elementor_library')",ARRAY_A);
    $result=[];$invalid=0;
    foreach ((array)$docs as $doc) {
        $tree=json_decode($doc['meta_value'],true);
        if (!is_array($tree)){$invalid++;continue;}
        $source=(int)$doc['ID'];
        if (defined('ICL_SITEPRESS_VERSION')) {
            $default=apply_filters('wpml_default_language',null);
            if ($default)$source=(int)apply_filters('wpml_object_id',$source,$doc['post_type'],false,$default);
        }
        $title=$source>0?html_entity_decode((string)get_the_title($source),ENT_QUOTES,'UTF-8'):'';
        $rows=mad4b_presentation_role_plan(['id'=>$doc['ID'],'post_type'=>$doc['post_type'],'source_title'=>$title,'elements'=>$tree]);
        foreach($rows as $row)$result[]=$row+['source_document_id'=>$source,'tree_sha256'=>hash('sha256',$doc['meta_value'])];
    }
    $counts=[];foreach($result as $row)$counts[$row['role']][$row['state']]=($counts[$row['role']][$row['state']]??0)+1;
    $missing=[];foreach(array_keys(mad4b_presentation_role_seeds()) as $role)if(empty($counts['mad4b-role-'.$role]['READY_TO_RECONCILE'])&&empty($counts['mad4b-role-'.$role]['ALREADY_AUTHORED']))$missing[]=$role;
    echo wp_json_encode(['contract'=>'mad4b.native-presentation-role-plan.v1','site'=>home_url(),'documents'=>count((array)$docs),'invalid_documents'=>$invalid,'counts'=>$counts,'missing_roles'=>$missing,'records'=>$result],JSON_PRETTY_PRINT);
}
