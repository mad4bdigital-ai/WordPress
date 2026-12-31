#!/usr/bin/env python3
import subprocess
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
SOURCE='wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-readiness-alerts.php'
BASE='5ded198a1f3968c675b059e529bb6b196f70feaa'
TRAITS=[('browser-events', 'Browser_Events'), ('cache-receipts', 'Cache_Receipts'), ('browser-impact', 'Browser_Impact'), ('browser-dispatch', 'Browser_Dispatch')]
CONST="    const BROWSER_QUEUE='mad4b_browser_recheck_queue_v1';\n"
def reconstruct(facade, bodies):
    for name,cls in TRAITS:
        require="require_once __DIR__.'/trait-mad4b-scp-content-readiness-"+name+".php';\n"
        use='    use MAD4B_SCP_Content_Readiness_'+cls+'_Trait;\n'
        assert facade.count(require)==facade.count(use)==1
        facade=facade.replace(require,'').replace(use,'')
    assert facade.count(CONST)==1
    facade=facade.replace(CONST,'')
    first=bodies[0]
    marker='    /** Native provider identity, not guessed post type names or numeric IDs. */'
    assert first.count(marker)==1
    first=first.replace(marker,CONST+marker)
    anchor='    public static function summary($issues=null) {'
    assert facade.count(anchor)==1
    return facade.replace(anchor,first+''.join(bodies[1:])+anchor)
# Only these independently reviewed post-extraction integrations may differ from BASE.
# A changed or missing anchor fails closed instead of silently refreshing the baseline.
APPROVED_CHANGES = [
    ("if (is_readable(__DIR__.'/class-mad4b-scp-tour-card-integrity.php')) { require_once __DIR__.'/class-mad4b-scp-tour-card-integrity.php'; }\n", ""),
    ("if (is_readable(__DIR__.'/class-mad4b-scp-dfsb-publication-alerts.php')) { require_once __DIR__.'/class-mad4b-scp-dfsb-publication-alerts.php'; }\n", ""),
    ("        add_action('wp',[MAD4B_SCP_Elementor_Runtime_Trace::class,'register'],100);\n", ""),
    # Explicit lifecycle integration; the historical extraction baseline remains unchanged.
    ("            // Retired template events cannot retain a stable object-specific scope.\n            // Consolidate under the existing queue lock, without touching recovery jobs.\n            $retired=false;\n            foreach($queue as $pending_key=>$pending){\n                if(!is_array($pending)||!in_array($pending['reason']??null,['template_changed','template_status_changed'],true))continue;\n                $id=(int)($pending['object_id']??0);\n                if($id>0&&get_post_status($id)!=='publish'){\n                    unset($queue[$pending_key]);\n                    $retired=true;\n                }\n            }\n            if(in_array($reason,['template_changed','template_status_changed'],true)&&$object_id>0&&get_post_status($object_id)!=='publish'){\n                $reason='sitewide_recheck';$object_id=0;\n            }\n            // Advance the generation so pre-retirement receipts cannot close the new scope.\n            if($retired&&$reason!=='sitewide_recheck'){\n                $queue['sitewide']=['reason'=>'sitewide_recheck','object_id'=>0,'generation'=>wp_generate_uuid4(),'requested_at'=>gmdate('c')];\n            }\n            if($reason==='sitewide_recheck'&&$object_id===0)unset($queue[hash('sha256','sitewide_recheck|0')]);\n            $key=$reason==='sitewide_recheck'&&$object_id===0?'sitewide':hash('sha256',$reason.'|'.$object_id);\n            $previous=$queue[$key]??null;", "            $key=hash('sha256',$reason.'|'.$object_id);\n            $previous=$queue[$key]??null;"),
    ("$dependency_snapshot=null;$direct_invocation_candidates=[];$direct_invocation_inventory=[];$direct_invocation_dynamic_sites=[];",
     "$dependency_snapshot=null;"),
    ("'root'=>'elementor_template:'.$id,'include_direct_invocations'=>true,'include_diagnostics'=>true",
     "'root'=>'elementor_template:'.$id"),
    ("""                    $direct_invocation_candidates=(array)($graph['direct_template_invocation_candidates']??[]);
                    $direct_invocation_inventory=(array)($graph['direct_invocation_source_inventory']??[]);
                    $direct_invocation_dynamic_sites=(array)($graph['direct_invocation_dynamic_sites']??[]);
                    if($direct_invocation_candidates)$blockers[]='direct_php_invocation_route_context_not_verified';
                    if(($direct_invocation_inventory['source_roots_complete']??false)!==true)$blockers[]='direct_php_source_inventory_incomplete';
                    if($direct_invocation_dynamic_sites)$blockers[]='direct_php_template_id_computed_or_dynamic';
""", ""),
    ("""        // Stable candidate-scope digest is calculated before joining browser observations.
        // Adding a fresh DOM observation must never invalidate the scope that produced it.
        $scope_digest=hash('sha256',wp_json_encode(['urls'=>$urls,'conditions'=>$conditions,'nodes'=>$nodes,
            'blockers'=>$blockers,'trusted_origins'=>$trusted_origins,'elementor_condition_inventory'=>$elementor_inventory,
            'dependency_snapshot'=>$dependency_snapshot,'viewport_plan'=>$viewport_plan,
            'direct_template_invocation_candidates'=>$direct_invocation_candidates,
            'direct_invocation_source_inventory'=>$direct_invocation_inventory,
            'direct_invocation_dynamic_sites'=>$direct_invocation_dynamic_sites]));
        $rendered_consumer_observation=['contract'=>'mad4b.elementor-rendered-template-consumers.v1',
            'state'=>'NOT_APPLICABLE','document_id'=>$id,'scope_digest'=>$scope_digest,'observed_consumers'=>[],
            'coverage_complete'=>false,'absence_proven'=>false,'authorizing'=>false];
        if($id&&class_exists('MAD4B_SCP_Presentation_Browser_Evidence_V1')&&($viewport_plan['complete']??false)===true){
            $rendered_consumer_observation=MAD4B_SCP_Presentation_Browser_Evidence_V1::discover_rendered_template_consumers(
                $id,$urls,$viewport_plan['viewports'],$direct_invocation_candidates,$scope_digest);
            if(isset($rendered_consumer_observation['reason']))$blockers[]='rendered_consumer_observation_unavailable';
        }elseif($id)$blockers[]='rendered_consumer_viewport_plan_unavailable';
""", ""),
    ("""            'direct_template_invocation_candidates'=>$direct_invocation_candidates,
            'rendered_template_consumer_observation'=>$rendered_consumer_observation,
            'direct_invocation_source_inventory'=>$direct_invocation_inventory,
            'direct_invocation_dynamic_sites'=>$direct_invocation_dynamic_sites,
            // DOM readback is result evidence, not part of the immutable source/route candidate scope.
            'scope_digest'=>$scope_digest];""",
     """            // The snapshot identity must change when the template's rules or dependency graph changes,
            // even if the resulting public URLs happen to remain identical.
            'scope_digest'=>hash('sha256',wp_json_encode(['urls'=>$urls,'conditions'=>$conditions,'nodes'=>$nodes,'blockers'=>$blockers,'trusted_origins'=>$trusted_origins,'elementor_condition_inventory'=>$elementor_inventory,'dependency_snapshot'=>$dependency_snapshot,'viewport_plan'=>$viewport_plan]))];"""),
    # Exact native definition routing and shared public-locale permalink integration.
    ("    public static function browser_is_definition_post_type($type):bool {\n        return self::browser_definition_family($type)!=='';\n    }\n",
     ""),
    ("        // Internal JetEngine listings and filters are definition dependencies, not public pages.\n        if($reason==='public_content_changed'&&$object_id>0){\n            $post=get_post($object_id);\n            if(!$post||$post->post_status!=='publish')return false;\n            $type_object=get_post_type_object($post->post_type);\n            $family=self::browser_definition_family($post->post_type);\n            if($family!==''||!$type_object||empty($type_object->publicly_queryable)){\n                if(!in_array($family,['listing','smart_filter'],true))return false;\n                $resource_root=self::browser_resource_root($family,$object_id);\n                if(!$resource_root)return false;\n                $reason=$family.'_definition_changed';\n                $object_id=0;\n            }\n        }\n",
     ""),
    ("            // Native provider definitions are not standalone public page routes.\n            if(MAD4B_SCP_Content_Readiness_Alerts::browser_is_definition_post_type($type->name))continue;\n",
     ""),
    ("                    $permalink=$type->name==='elementor_library'||empty($type->publicly_queryable)\n                        ?get_permalink($post_id)\n                        :MAD4B_SCP_Locale_Experience_Alerts::browser_public_post_permalink((int)$post_id);",
     "                    $permalink=get_permalink($post_id);"),
    ("                        $translated_permalink=$type->name==='elementor_library'||empty($type->publicly_queryable)\n                            ?get_permalink((int)$translated)\n                            :MAD4B_SCP_Locale_Experience_Alerts::browser_public_post_permalink((int)$translated,$lang);",
     "                        $translated_permalink=get_permalink((int)$translated);"),
    ("                $item['page']=MAD4B_SCP_Locale_Experience_Alerts::browser_public_post_permalink((int)$item['object_id']);",
     "                $item['page']=get_permalink((int)$item['object_id']);"),
    # Exact reviewed public-route enumeration corrections: the original
    # extraction remains immutable, and runtime fixtures cover this behavior.
    ("""            // Elementor Library documents are template definitions, not public routes,
            // even when an administrator context makes the post type viewable.
            if($type->name==='elementor_library')continue;
""", ""),
    ("""            // Query-only taxonomy URLs cannot satisfy browser's canonical,
            // query-free page contract. Their consumers remain covered by
            // public pages and the native template/dependency inventory.
            if(empty($taxonomy->rewrite)||!is_array($taxonomy->rewrite))continue;
""", ""),
    ("""                // WPML can return a translated term object whose term_id differs
                // from the original SQL row. The keyset cursor must follow the
                // ordered SQL IDs, not locale-filtered get_term() results.
                if($term_ids&&((int)reset($term_ids)<=$last_term_id||(int)end($term_ids)<=$last_term_id)){$blockers[]='taxonomy_inventory_nonprogress:'.$taxonomy->name;break;}
                if($term_ids)$last_term_id=(int)end($term_ids);
""", """                if($terms&&((int)reset($terms)->term_id<=$last_term_id||(int)end($terms)->term_id<=$last_term_id)){$blockers[]='taxonomy_inventory_nonprogress:'.$taxonomy->name;break;}
                if($terms)$last_term_id=(int)end($terms)->term_id;
"""),
    ("""        echo '<div class="wrap"><h1>Content Readiness &amp; Alerts</h1>';
        if ( class_exists( 'MAD4B_SCP_Dynamic_Enrichment_Rules' ) && method_exists( 'MAD4B_SCP_Dynamic_Enrichment_Rules', 'render_suite_nav' ) ) { MAD4B_SCP_Dynamic_Enrichment_Rules::render_suite_nav( self::PAGE ); }
        echo '<p>Source-backed issue ledger.""", """        echo '<div class="wrap"><h1>Content Readiness &amp; Alerts</h1>';
        echo '<p>Source-backed issue ledger."""),
]
def remove_approved_integrations(reconstructed):
    for current, baseline in APPROVED_CHANGES:
        assert reconstructed.count(current)==1, 'Approved integration drift or missing anchor: '+current[:90]
        reconstructed=reconstructed.replace(current,baseline,1)
    return reconstructed

class Extraction(unittest.TestCase):
    def test_exact_method_extraction(self):
        facade=(ROOT/SOURCE).read_text()
        bodies=[]
        for name,cls in TRAITS:
            path=(ROOT/SOURCE).with_name('trait-mad4b-scp-content-readiness-'+name+'.php')
            text=path.read_text()
            marker='trait MAD4B_SCP_Content_Readiness_'+cls+'_Trait {\n'
            self.assertEqual(text.count(marker),1)
            self.assertTrue(text.endswith('}\n'))
            self.assertLessEqual(len(text.splitlines()),900)
            bodies.append(text.split(marker,1)[1][:-2])
        self.assertLessEqual(len(facade.splitlines()),900)
        original=subprocess.check_output(['git','show',BASE+':'+SOURCE],cwd=ROOT).decode()
        self.assertEqual(remove_approved_integrations(reconstruct(facade,bodies)),original)
        modified=bodies[:];modified[0]+='    // changed bytes\n'
        self.assertNotEqual(reconstruct(facade,modified),original)
    def test_approved_integrations_are_exact_and_required(self):
        # The historical baseline is never silently advanced.
        self.assertEqual(len(APPROVED_CHANGES), 19)
        for current, baseline in APPROVED_CHANGES:
            self.assertNotEqual(current, baseline)
            with self.assertRaises(AssertionError):
                remove_approved_integrations('')
        # Unexpected bytes cannot be normalized away by the allowlist.
        sample=''.join(current for current, _ in APPROVED_CHANGES)
        expected=''.join(baseline for _, baseline in APPROVED_CHANGES)
        self.assertEqual(remove_approved_integrations(sample), expected)
        self.assertEqual(remove_approved_integrations(sample+'UNREVIEWED'), expected+'UNREVIEWED')
        for current, _ in APPROVED_CHANGES:
            with self.subTest(anchor=current[:60]):
                with self.assertRaises(AssertionError):
                    remove_approved_integrations(sample.replace(current, '', 1))
                with self.assertRaises(AssertionError):
                    remove_approved_integrations(sample+current)
if __name__=='__main__':unittest.main()
