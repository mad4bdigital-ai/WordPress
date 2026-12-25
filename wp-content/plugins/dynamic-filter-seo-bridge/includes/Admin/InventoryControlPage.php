<?php
namespace DynamicFilterSEOBridge\Admin;

use DynamicFilterSEOBridge\Config\Configuration;
use DynamicFilterSEOBridge\Config\ProfileRegistry;
use DynamicFilterSEOBridge\Diagnostics\DynamicTaxonomyDiscovery;
use DynamicFilterSEOBridge\Diagnostics\InventoryProfilePlanner;
use DynamicFilterSEOBridge\Diagnostics\EvidenceProvider;
use DynamicFilterSEOBridge\Diagnostics\RuntimeInventory;
use DynamicFilterSEOBridge\Runtime\OptionMutationGate;

final class InventoryControlPage {
    const SLUG = 'dfsb-inventory-control';
    private $config;
    private $profiles;
    private $inventory;
    private $planner;
    private $optionLease = null;

    public function __construct(Configuration $config, ProfileRegistry $profiles, RuntimeInventory $inventory, InventoryProfilePlanner $planner) {
        $this->config=$config;$this->profiles=$profiles;$this->inventory=$inventory;$this->planner=$planner;
    }
    public function register(): void { add_action('admin_menu',array($this,'menu')); add_action('admin_post_dfsb_apply_inventory_profile_plan',array($this,'apply')); add_action('admin_post_etg_dfsb_apply_inventory_profile_plan',array($this,'apply')); }
    public function menu(): void { AdminUi::registerPage('Inventory Control', self::SLUG, array($this, 'render')); }

    public function render(): void {
        if(!current_user_can('manage_options')){return;}
        $snapshot=$this->inventory->collect();
        $plan=$this->planner->plan($snapshot,$this->profiles->all());
        $config=$this->config->all();
        $revision=$this->config->revision();
        $globalOn=!empty($config['enabled']);
        $proposals=(array)($plan['proposals']??array());
        $readyCount=0;foreach($proposals as $proposal){if(!empty($proposal['safe_to_apply'])){$readyCount++;}}
        $tabs=array('overview'=>'Overview','dimensions'=>'Generated Pages','plans'=>'Profile Plans','drift'=>'Drift Triage','safety'=>'Safety Contract');
        $tab=AdminUi::activeTab($tabs,'overview');
        if(isset($_GET['profile'])||isset($_GET['applied'])||isset($_GET['unchanged'])||isset($_GET['error'])){$tab='plans';}
        ?>
        <div class="wrap dfsb-admin dfsb-inventory-control">
            <?php AdminUi::renderHeader(self::SLUG,'Inventory Control','Review Runtime Inventory evidence and apply only fail-closed structural profile bindings. This surface never grants combination or publication authority.',array(
                array('label'=>'Reconcile Current Inventory','url'=>AdminUi::pageUrl('dfsb-control-center',array('tab'=>'reconciliation','etg_reconcile_runtime_inventory'=>'1')),'primary'=>true),
                array('label'=>'Dynamic Content','url'=>AdminUi::pageUrl(DynamicContentPage::SLUG)),
            )); ?>
            <?php if(isset($_GET['applied'])):?><div class="notice notice-success is-dismissible"><p>Inventory profile patch applied in disabled/fail-closed mode. Re-run Reconciliation before any activation decision.</p></div><?php endif; ?>
            <?php if(isset($_GET['unchanged'])):?><div class="notice notice-info is-dismissible"><p>Profile is already aligned. No configuration change or publication evidence reset was performed.</p></div><?php endif; ?>
            <?php if(isset($_GET['error'])):?><div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field((string)wp_unslash($_GET['error']))); ?></p></div><?php endif; ?>
            <div class="dfsb-status-grid">
                <div class="dfsb-status-card"><span class="dfsb-status-label">Global Bridge</span><span class="dfsb-status-value"><span class="dfsb-badge <?php echo $globalOn?'dfsb-badge--danger':'dfsb-badge--safe'; ?>"><?php echo $globalOn?'ON · APPLY LOCKED':'OFF · SAFE PLANNING'; ?></span></span><span class="dfsb-status-help">Structural apply is only available while Global is OFF.</span></div>
                <div class="dfsb-status-card"><span class="dfsb-status-label">Profiles Observed</span><span class="dfsb-status-value"><?php echo esc_html((string)count($proposals)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)$readyCount); ?> safe verified proposals.</span></div>
                <div class="dfsb-status-card"><span class="dfsb-status-label">Inventory Fingerprint</span><span class="dfsb-status-value"><code><?php echo esc_html(substr((string)($plan['snapshot_fingerprint']??''),0,16)); ?></code></span><span class="dfsb-status-help">Must remain unchanged between review and apply.</span></div>
                <div class="dfsb-status-card"><span class="dfsb-status-label">Config Revision</span><span class="dfsb-status-value"><code><?php echo esc_html(substr($revision,0,16)); ?></code></span><span class="dfsb-status-help">Concurrency guard prevents stale plan writes.</span></div>
                <div class="dfsb-status-card"><span class="dfsb-status-label">Authority</span><span class="dfsb-status-value"><span class="dfsb-badge dfsb-badge--readonly">NON-AUTHORIZING PLAN</span></span><span class="dfsb-status-help">No taxonomy set or combination is approved here.</span></div>
            </div>
            <?php AdminUi::renderTabs(self::SLUG,$tabs,$tab); ?>
            <?php if('overview'===$tab):$this->renderOverview($proposals,$readyCount,$globalOn);elseif('dimensions'===$tab):$this->renderGeneratedPages();elseif('safety'===$tab):$this->renderSafety();elseif('drift'===$tab):$this->renderDriftTriage($snapshot);else:$this->renderPlans($plan,$proposals,$revision,$globalOn);endif; ?>
        </div>
        <?php
    }

    private function renderGeneratedPages():void{
        $profiles=$this->profiles->all();
        if(!$profiles){echo '<div class="dfsb-empty">No profiles configured yet.</div>';return;}
        foreach($profiles as $profileId=>$profile){
            if(!is_array($profile)){continue;}
            $inv=DynamicTaxonomyDiscovery::discoverForProfile($profile,100);
            $t=(array)($inv['totals']??array());
            $rows=(array)($inv['rows']??array());
            $langs=(array)($inv['languages']??array('en'));
            $curLang=(string)($inv['language']??'en');
            ?>
            <section class="dfsb-panel">
                <div class="dfsb-panel__head">
                    <div>
                        <h2>Profile: <code><?php echo esc_html((string)$profileId); ?></code> — Dynamic Dimensions &amp; Generated Pages</h2>
                        <p class="description">Self-discovered from public taxonomies carrying SEO/descriptive metadata (post types: <code><?php echo esc_html(implode(', ',(array)($inv['post_types']??array()))); ?></code>). Active language: <strong><?php echo esc_html(strtoupper($curLang)); ?></strong> · Languages: <code><?php echo esc_html(implode(', ',$langs)); ?></code> (<?php echo esc_html((string)($inv['languages_count']??1)); ?>). Dynamic discovery enables AJAX/presentation context automatically while SEO indexing stays fail-closed until opted in per rule.</p>
                    </div>
                </div>
                <div class="dfsb-panel__body">
                    <div class="dfsb-status-grid">
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Taxonomies w/ Meta</span><span class="dfsb-status-value"><?php echo esc_html((string)($t['taxonomies_with_meta']??0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($t['taxonomies_configured']??0)); ?> configured · <?php echo esc_html((string)($t['taxonomies_discovered_unconfigured']??0)); ?> auto-discovered</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Terms (<?php echo esc_html(strtoupper($curLang)); ?>)</span><span class="dfsb-status-value"><?php echo esc_html((string)($t['terms_total']??0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($t['terms_with_posts']??0)); ?> with active posts</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">SEO-Ready Terms</span><span class="dfsb-status-value"><?php echo esc_html((string)($t['seo_ready_terms']??0)); ?></span><span class="dfsb-status-help">Has posts &amp; SEO/descriptive meta</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Indexable Single</span><span class="dfsb-status-value"><?php echo esc_html((string)($t['index_single_ready']??0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($t['explicit_indexable_combos']??0)); ?> explicit combos approved</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Est. All Languages</span><span class="dfsb-status-value"><?php echo esc_html((string)($t['est_multilingual_single_pages']??0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($t['terms_with_posts']??0)); ?> × <?php echo esc_html((string)($inv['languages_count']??1)); ?> WPML languages</span></div>
                    </div>
                    <div class="dfsb-table-scroll">
                        <table class="widefat striped">
                            <thead><tr><th>Taxonomy</th><th>Status</th><th>Terms</th><th>With Posts</th><th>SEO-Ready</th><th>Indexing Rule</th><th>Detected Meta Keys</th><th>Est. All Langs</th></tr></thead>
                            <tbody>
                            <?php if(!$rows): ?>
                                <tr><td colspan="8">No public taxonomies registered for this profile.</td></tr>
                            <?php else: foreach($rows as $row):
                                $mode=(string)($row['seo_readiness_mode']??'no_meta');
                                $badgeClass='dfsb-badge--readonly';$badgeLabel='No Meta';
                                if('indexable'===$mode){$badgeClass='dfsb-badge--safe';$badgeLabel='Configured · Indexable';}
                                elseif('ajax_only'===$mode){$badgeClass='dfsb-badge--warn';$badgeLabel='Configured · AJAX Only';}
                                elseif('discovered_ready'===$mode){$badgeClass='dfsb-badge--readonly';$badgeLabel='Discovered · Ready';}
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html((string)$row['taxonomy']); ?></code><br><span class="description"><?php echo esc_html((string)$row['label']); ?></span></td>
                                    <td><span class="dfsb-badge <?php echo esc_attr($badgeClass); ?>"><?php echo esc_html($badgeLabel); ?></span></td>
                                    <td><?php echo esc_html((string)$row['terms_total']); ?></td>
                                    <td><?php echo esc_html((string)$row['terms_with_posts']); ?></td>
                                    <td><?php echo esc_html((string)$row['seo_ready_terms']); ?></td>
                                    <td><?php echo !empty($row['index_single'])?'index_single: ON':'index_single: OFF'; ?><br><span class="description">min_results: <?php echo esc_html((string)$row['min_results']); ?></span></td>
                                    <td><code><?php echo esc_html(implode(', ',(array)($row['detected_meta_keys']??array()))?:'—'); ?></code></td>
                                    <td><?php echo esc_html((string)$row['est_multilingual_pages']); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $combo = DynamicTaxonomyDiscovery::discoverCombinationsForProfile($profile, array(), 3, 20);
                    $shapes = (array)($combo['shapes'] ?? array());
                    ?>
                    <h3 style="margin-top:20px;">Same-Taxonomy &amp; Cross-Taxonomy <code>AND</code> Combinations (Live SQL Co-Occurrence)</h3>
                    <p class="description">Counts only combinations actually populated by published posts in <strong><?php echo esc_html(strtoupper($curLang)); ?></strong> (<?php echo esc_html((string)($combo['posts_count'] ?? 0)); ?> posts). Depth-3 triples are capped at the first 18 sorted terms per post to bound memory.</p>
                    <div class="dfsb-status-grid">
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Same-Tax AND Pairs</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['same_pairs_populated'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['same_pairs_qualifying'] ?? 0)); ?> with &ge;3 posts</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Cross-Tax AND Pairs</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['cross_pairs_populated'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['cross_pairs_qualifying'] ?? 0)); ?> with &ge;3 posts</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Depth-3 AND Triples</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['depth3_populated'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['depth3_qualifying'] ?? 0)); ?> with &ge;3 posts</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Total Depth 2+3</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['total_d2_d3_populated'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['total_d2_d3_qualifying'] ?? 0)); ?> qualifying (&ge;3)</span></div>
                        <div class="dfsb-status-card"><span class="dfsb-status-label">Est. Depth-2 All Langs</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['est_all_langs_d2'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['est_all_langs_d2_qualifying'] ?? 0)); ?> qualifying &times; <?php echo esc_html((string)($combo['languages_count'] ?? 1)); ?> langs</span></div>
                    </div>
                    <div class="dfsb-table-scroll">
                        <table class="widefat striped">
                            <thead><tr><th>Shape (<code>taxA + taxB</code>)</th><th>Type</th><th>Populated (&ge;1)</th><th>Qualifying (&ge;3)</th><th>Est. All Langs</th><th>Top Example</th></tr></thead>
                            <tbody>
                            <?php if (!$shapes): ?>
                                <tr><td colspan="6">No co-occurring combinations observed.</td></tr>
                            <?php else: foreach ($shapes as $sh): ?>
                                <tr>
                                    <td><code><?php echo esc_html((string)$sh['shape']); ?></code></td>
                                    <td><span class="dfsb-badge <?php echo !empty($sh['is_same_taxonomy']) ? 'dfsb-badge--readonly' : 'dfsb-badge--warn'; ?>"><?php echo !empty($sh['is_same_taxonomy']) ? 'Same-Tax AND' : 'Cross-Tax AND'; ?></span></td>
                                    <td><?php echo esc_html((string)$sh['populated']); ?></td>
                                    <td><?php echo esc_html((string)$sh['qualifying']); ?></td>
                                    <td><?php echo esc_html((string)$sh['est_all_langs']); ?></td>
                                    <td><code><?php echo esc_html((string)$sh['top_example']); ?></code></td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
            <?php
        }
    }

    private function renderOverview(array $proposals,int $readyCount,bool $globalOn):void{
        ?>
        <div class="dfsb-overview-grid">
            <article class="dfsb-overview-card"><h3>Review Profile Plans</h3><p><?php echo esc_html((string)count($proposals)); ?> profiles are visible; <?php echo esc_html((string)$readyCount); ?> currently satisfy the safe-to-apply structural contract.</p><a class="button button-primary" href="<?php echo esc_url(AdminUi::pageUrl(self::SLUG,array('tab'=>'plans'))); ?>">Open Plans</a></article>
            <article class="dfsb-overview-card"><h3>Reconcile First</h3><p>Refresh provider/query/Post Type evidence before applying any disabled-profile structural patch.</p><a class="button" href="<?php echo esc_url(AdminUi::pageUrl('dfsb-control-center',array('tab'=>'reconciliation','etg_reconcile_runtime_inventory'=>'1'))); ?>">Run Reconciliation</a></article>
            <article class="dfsb-overview-card"><h3>Safety Boundary</h3><p>Apply remains <?php echo $globalOn?'locked because Global is ON':'available only for individually safe proposals while Global stays OFF'; ?>.</p><a class="button" href="<?php echo esc_url(AdminUi::pageUrl(self::SLUG,array('tab'=>'safety'))); ?>">Read Contract</a></article>
        </div>
        <section class="dfsb-panel"><div class="dfsb-panel__head"><div><h2>Proposal Summary</h2><p class="description">Use this table to choose which profile needs attention before opening full evidence.</p></div></div><div class="dfsb-panel__body"><table class="widefat striped dfsb-profile-summary-table"><thead><tr><th>Profile</th><th>Status</th><th>Safe to apply</th><th>Blocking reasons</th><th></th></tr></thead><tbody>
        <?php if(!$proposals):?><tr><td colspan="5">No profile proposals are available from the current Runtime Inventory.</td></tr><?php else:foreach($proposals as $profileId=>$proposal):?><tr><td><code><?php echo esc_html((string)$profileId); ?></code></td><td><?php echo esc_html((string)($proposal['status']??'unknown')); ?></td><td><span class="dfsb-badge <?php echo !empty($proposal['safe_to_apply'])?'dfsb-badge--safe':'dfsb-badge--warn'; ?>"><?php echo !empty($proposal['safe_to_apply'])?'YES':'NO'; ?></span></td><td><?php echo esc_html(implode(', ',(array)($proposal['blocking_reasons']??array()))); ?></td><td><a class="button button-small" href="<?php echo esc_url(AdminUi::pageUrl(self::SLUG,array('tab'=>'plans','profile'=>$profileId))); ?>">Review</a></td></tr><?php endforeach;endif; ?>
        </tbody></table></div></section>
        <?php
    }

    private function renderPlans(array $plan,array $proposals,string $revision,bool $globalOn):void{
        if(!$proposals){echo '<div class="dfsb-empty">No profile proposals are available from the current Runtime Inventory.</div>';return;}
        $focus=isset($_GET['profile'])?sanitize_key((string)wp_unslash($_GET['profile'])):'';
        foreach($proposals as $profileId=>$proposal){if($focus&&$focus!==$profileId){continue;}$this->renderPlan($plan,$profileId,(array)$proposal,$revision,$globalOn);}
        if($focus){echo '<p><a class="button" href="'.esc_url(AdminUi::pageUrl(self::SLUG,array('tab'=>'plans'))).'">Show all profile plans</a></p>';}
    }

    private function renderPlan(array $plan,string $profileId,array $proposal,string $revision,bool $globalOn):void{
        $safe=!empty($proposal['safe_to_apply']);$candidates=(array)($proposal['taxonomy_candidates']??array());$routeEvidence=(array)($proposal['route_evidence']??array());$route=array();foreach($routeEvidence as $candidateRoute){if(is_array($candidateRoute)&&!empty($candidateRoute['resolved'])){$route=$candidateRoute;break;}}if(!$route&&$routeEvidence){$first=reset($routeEvidence);$route=is_array($first)?$first:array();}$configuredCount=0;foreach($candidates as $candidate){if(!empty($candidate['configured'])){$configuredCount++;}}
        ?>
        <section id="profile-<?php echo esc_attr($profileId); ?>" class="dfsb-panel" data-dfsb-collapsible="1"><div class="dfsb-panel__head"><div><h2>Profile: <code><?php echo esc_html($profileId); ?></code></h2><p class="description"><?php echo esc_html((string)count($candidates)); ?> taxonomy candidates · <?php echo esc_html((string)$configuredCount); ?> configured</p></div><span class="dfsb-badge <?php echo $safe?'dfsb-badge--safe':'dfsb-badge--warn'; ?>"><?php echo esc_html(strtoupper((string)($proposal['status']??'unknown'))); ?></span></div><div class="dfsb-panel__body">
            <?php if(!empty($proposal['blocking_reasons'])):?><div class="notice notice-error inline"><p><strong>Blocked:</strong> <?php echo esc_html(implode(', ',(array)$proposal['blocking_reasons'])); ?></p></div><?php endif; ?>
            <h3>Verified Route Evidence</h3>
            <?php if($route):?><div class="dfsb-route-grid"><div class="dfsb-route-item"><span>Status</span><strong><?php echo !empty($route['resolved'])?'Verified':'Unresolved'; ?></strong></div><div class="dfsb-route-item"><span>Provider</span><code><?php echo esc_html((string)($route['provider']??'')); ?></code></div><div class="dfsb-route-item"><span>Provider Query ID</span><code><?php echo esc_html((string)($route['provider_query_id']??'')); ?></code></div><div class="dfsb-route-item"><span>Query Builder ID</span><code><?php echo esc_html((string)($route['query_builder_query_id']??'')); ?></code></div><div class="dfsb-route-item"><span>Internal Locator</span><code><?php echo esc_html((string)($route['query_builder_internal_id']??'')); ?></code><small class="description">Evidence only</small></div><div class="dfsb-route-item"><span>Query Type</span><code><?php echo esc_html((string)($route['query_type']??'')); ?></code></div><div class="dfsb-route-item"><span>Post Types</span><code><?php echo esc_html(implode(', ',(array)($route['post_types']??array()))); ?></code></div><div class="dfsb-route-item"><span>Reason</span><code><?php echo esc_html((string)($route['reason']??'')); ?></code></div></div><?php endif; ?>
            <details class="dfsb-details"><summary>Raw route evidence</summary><pre><?php echo esc_html(wp_json_encode($routeEvidence,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)); ?></pre></details>
            <h3>Safe Structural Changes</h3>
            <?php if(empty($proposal['changes'])):?><p><span class="dfsb-badge dfsb-badge--safe">No structural changes required</span></p><?php else:?><div class="dfsb-table-scroll"><table class="widefat striped"><thead><tr><th>Field</th><th>Current</th><th>Proposed</th></tr></thead><tbody><?php foreach((array)$proposal['changes'] as $change):?><tr><td><code><?php echo esc_html((string)$change['field']); ?></code></td><td><code><?php echo esc_html(wp_json_encode($change['from'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)); ?></code></td><td><code><?php echo esc_html(wp_json_encode($change['to'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)); ?></code></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="dfsb_apply_inventory_profile_plan"><input type="hidden" name="profile_id" value="<?php echo esc_attr($profileId); ?>"><input type="hidden" name="snapshot_fingerprint" value="<?php echo esc_attr((string)($plan['snapshot_fingerprint']??'')); ?>"><input type="hidden" name="config_revision" value="<?php echo esc_attr($revision); ?>"><?php wp_nonce_field('dfsb_apply_inventory_profile_plan'); ?>
                <h3>Optional Content Taxonomies</h3><p class="description">Opt-in adds a disabled-profile taxonomy rule for presentation/filter context only. It is not added to indexing authority.</p>
                <div class="dfsb-table-scroll"><table class="widefat striped"><thead><tr><th>Use</th><th>Taxonomy</th><th>Role</th><th>Configured</th><th>Attached Post Types</th></tr></thead><tbody><?php foreach($candidates as $taxonomy=>$candidate):?><tr><td><?php if(empty($candidate['configured'])):?><input type="checkbox" name="taxonomy_select[]" value="<?php echo esc_attr((string)$taxonomy); ?>"><?php else:?><span class="dfsb-badge dfsb-badge--safe">In profile</span><?php endif; ?></td><td><code><?php echo esc_html((string)$taxonomy); ?></code><br><span class="description"><?php echo esc_html((string)($candidate['label']??'')); ?></span></td><td><?php if(empty($candidate['configured'])):?><input type="text" name="taxonomy_role[<?php echo esc_attr((string)$taxonomy); ?>]" value="<?php echo esc_attr((string)($candidate['suggested_role']??$taxonomy)); ?>"><?php else:?><code><?php echo esc_html((string)($candidate['suggested_role']??$taxonomy)); ?></code><?php endif; ?></td><td><?php echo !empty($candidate['configured'])?'Yes':'No'; ?></td><td><code><?php echo esc_html(implode(', ',(array)($candidate['attached_post_types']??array()))); ?></code></td></tr><?php endforeach; ?></tbody></table></div>
                <label class="dfsb-confirm"><input type="checkbox" name="confirm_fail_closed" value="1" required><span><strong>Fail-closed confirmation</strong><br>I understand this action forces the profile disabled, keeps Global OFF, and invalidates prior publication-verification evidence.</span></label>
                <div class="dfsb-submit-row"><span class="description"><?php echo $globalOn?'Global is ON, so apply is locked.':($safe?'Proposal is eligible for disabled-profile apply.':'Resolve the blocking evidence before apply.'); ?></span><button type="submit" class="button button-primary" <?php disabled($globalOn||!$safe); ?>>Apply Safe Disabled Profile Patch</button></div>
            </form>
        </div></section>
        <?php
    }

    /**
     * Read-only Configuration Studio evidence: no implicit recommendation is a
     * permission to edit a profile, to activate it or to change publication.
     * Uses the same bounded native EvidenceProvider contract as remote MCP.
     */
    private function renderDriftTriage(array $snapshot):void{
        $offset=isset($_GET['etg_drift_offset'])?max(0,min(500,(int)$_GET['etg_drift_offset'])):0;
        $provider=new EvidenceProvider(
            static function()use($snapshot){return $snapshot;},
            static function(){return array();},
            static function(){return array();}
        );
        $response=$provider->query(array('section'=>'drift_triage','offset'=>$offset,'limit'=>50));
        $payload=(array)($response['payload']??array());
        $summary=(array)($payload['source_category_counts']??array());
        $records=(array)($payload['items']??array());
        ?>
        <section class="dfsb-panel" data-etg-evidence-contract="etg.dfsb.evidence-provider.v1">
            <div class="dfsb-panel__head"><div><h2>Dynamic Configuration Studio — Drift Triage</h2><p class="description">Read-only evidence. Categories can overlap; scope must be confirmed per Profile before any repair. No SEO publication is authorized.</p></div></div>
            <div class="dfsb-panel__body">
                <p><strong>Inventory:</strong> <code><?php echo esc_html(substr((string)($snapshot['snapshot_fingerprint']??''),0,16)); ?></code>
                <strong>Evidence:</strong> <?php echo !empty($payload['source_truncated'])?'PARTIAL / TRUNCATED':'BOUNDED'; ?>
                <strong>Potential findings:</strong> <?php echo esc_html((string)($payload['source_records_count']??0)); ?> (not distinct defects)</p>
                <div class="dfsb-status-grid">
                <?php foreach($summary as $group=>$count): ?>
                    <div class="dfsb-status-card"><span class="dfsb-status-label"><?php echo esc_html(str_replace('_',' ',$group)); ?></span><span class="dfsb-status-value"><?php echo esc_html((string)$count); ?></span></div>
                <?php endforeach; ?>
                </div>
                <div class="dfsb-table-scroll"><table class="widefat striped"><thead><tr><th>Class</th><th>Severity</th><th>Reason</th><th>Template</th><th>Node</th><th>Filter</th><th>Next step</th></tr></thead><tbody>
                <?php if(!$records):?><tr><td colspan="7">No findings in this evidence page; review source completeness before treating it as clean.</td></tr><?php endif; ?>
                <?php foreach($records as $item): ?>
                    <tr><td><?php echo esc_html(str_replace('_',' ',(string)($item['category']??''))); ?></td>
                    <td><?php echo esc_html((string)($item['severity']??'')); ?></td>
                    <td><code><?php echo esc_html((string)($item['reason']??'')); ?></code></td>
                    <td><?php echo esc_html((string)($item['template_id']??0)); ?></td>
                    <td><code><?php echo esc_html((string)($item['node_id']??'')); ?></code></td>
                    <td><?php echo esc_html((string)($item['filter_id']??0)); ?></td>
                    <td><span class="dfsb-badge dfsb-badge--warn">Confirm Profile scope</span></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
                <p>Showing <?php echo esc_html((string)($payload['returned']??0)); ?> of <?php echo esc_html((string)($payload['total']??0)); ?> source records.</p>
                <div class="dfsb-actions">
                    <?php if($offset>0):?><a class="button" href="<?php echo esc_url(AdminUi::pageUrl(self::SLUG,array('tab'=>'drift','etg_drift_offset'=>(string)max(0,$offset-50)))); ?>">Previous 50</a><?php endif; ?>
                    <?php if(!empty($payload['has_more'])):?><a class="button" href="<?php echo esc_url(AdminUi::pageUrl(self::SLUG,array('tab'=>'drift','etg_drift_offset'=>(string)$payload['next_offset']))); ?>">Next 50</a><?php endif; ?>
                    <a class="button" href="<?php echo esc_url(AdminUi::pageUrl(self::SLUG,array('tab'=>'plans'))); ?>">Review Profile Plans</a>
                </div>
            </div>
        </section>
        <?php
    }

    private function renderSafety():void{
        ?>
        <section class="dfsb-panel"><div class="dfsb-panel__head"><div><h2>Inventory Safety Contract</h2><p class="description">What this page can and cannot change.</p></div></div><div class="dfsb-panel__body"><table class="widefat striped"><thead><tr><th>Capability</th><th>Allowed here?</th><th>Rule</th></tr></thead><tbody>
            <tr><td>Observe Runtime Inventory</td><td><span class="dfsb-badge dfsb-badge--safe">YES</span></td><td>Read-only evidence.</td></tr>
            <tr><td>Apply verified structural route/Post Type bindings</td><td><span class="dfsb-badge dfsb-badge--warn">BOUNDED</span></td><td>Global must be OFF; profile is forced disabled.</td></tr>
            <tr><td>Add optional presentation taxonomy rules</td><td><span class="dfsb-badge dfsb-badge--warn">BOUNDED</span></td><td>Does not add allowed taxonomy sets or indexable combinations.</td></tr>
            <tr><td>Enable profile or Global</td><td><span class="dfsb-badge dfsb-badge--danger">NO</span></td><td>Never performed here.</td></tr>
            <tr><td>Authorize indexing / sitemap / canonical</td><td><span class="dfsb-badge dfsb-badge--danger">NO</span></td><td>Separate Publication governance.</td></tr>
        </tbody></table></div></section>
        <?php
    }

    public function apply(): void {
        if(!current_user_can('manage_options')){wp_die('Forbidden','Forbidden',array('response'=>403));}AdminUi::checkActionNonce('etg_dfsb_apply_inventory_profile_plan');$this->optionLease=OptionMutationGate::acquire(Configuration::OPTION_NAME);if(is_wp_error($this->optionLease)){$this->redirectError('Shared option lock is unavailable; no change executed.');}if(empty($_POST['confirm_fail_closed'])){$this->redirectError('Explicit fail-closed confirmation is required.');}$config=$this->config->all();if(!empty($config['enabled'])){$this->redirectError('Global bridge must be OFF before applying an Inventory profile patch.');}$expectedRevision=isset($_POST['config_revision'])?sanitize_text_field(wp_unslash((string)$_POST['config_revision'])):'';if(''===$expectedRevision||!hash_equals($expectedRevision,$this->config->revision())){$this->redirectError('Configuration changed after the proposal was generated. Refresh and review again.');}
        $snapshot=$this->inventory->collect();$expectedFingerprint=isset($_POST['snapshot_fingerprint'])?sanitize_text_field(wp_unslash((string)$_POST['snapshot_fingerprint'])):'';$actualFingerprint=(string)($snapshot['snapshot_fingerprint']??'');if(''===$expectedFingerprint||!hash_equals($expectedFingerprint,$actualFingerprint)){$this->redirectError('Runtime Inventory changed after the proposal was generated. Refresh and review again.');}
        $profileId=isset($_POST['profile_id'])?sanitize_key(wp_unslash((string)$_POST['profile_id'])):'';$plan=$this->planner->plan($snapshot,$this->profiles->all());$proposal=(array)($plan['proposals'][$profileId]??array());if(!$proposal||empty($proposal['safe_to_apply'])){$this->redirectError('The selected profile does not have a safe verified Inventory proposal.');}
        $rawProfiles=json_decode((string)($config['profiles_json']??''),true);if(!is_array($rawProfiles)){$this->redirectError('Surface Profiles JSON is unavailable.');}$index=null;foreach($rawProfiles as $i=>$profile){if(is_array($profile)&&$profileId===sanitize_key((string)($profile['id']??''))){$index=$i;break;}}if(null===$index){$this->redirectError('Profile no longer exists.');}
        $raw=(array)$rawProfiles[$index];$originalRaw=$raw;$proposed=(array)($proposal['proposed_profile']??array());foreach(array('post_types','require_post_type_binding','post_type_authority','routes') as $field){if(array_key_exists($field,$proposed)){$raw[$field]=$proposed[$field];}}if(empty($raw['archive_paths'])&&!empty($proposed['archive_paths'])){$raw['archive_paths']=$proposed['archive_paths'];}$raw['enabled']=false;
        $rules=is_array($raw['taxonomy_rules']??null)?$raw['taxonomy_rules']:array();$priority=0;foreach($rules as $rule){if(is_array($rule)){$priority=max($priority,(int)($rule['priority']??0));}}$selected=isset($_POST['taxonomy_select'])?(array)wp_unslash($_POST['taxonomy_select']):array();$roles=isset($_POST['taxonomy_role'])&&is_array($_POST['taxonomy_role'])?wp_unslash($_POST['taxonomy_role']):array();$candidates=(array)($proposal['taxonomy_candidates']??array());foreach(array_slice($selected,0,20) as $taxonomy){$taxonomy=sanitize_key((string)$taxonomy);if(''===$taxonomy||!isset($candidates[$taxonomy])||!empty($candidates[$taxonomy]['configured'])){continue;}$role=sanitize_key((string)($roles[$taxonomy]??$candidates[$taxonomy]['suggested_role']??$taxonomy));if(''===$role){$role=$taxonomy;}$priority+=10;$rules[$taxonomy]=array('role'=>$role,'priority'=>$priority,'gallery_priority'=>$priority,'index_single'=>false,'min_results'=>3,'required_meta_key'=>'','required_meta_values'=>array(),'meta_constraint_scope'=>'single','field_map'=>array());}$raw['taxonomy_rules']=$rules;
        // An aligned plan is a no-op. Never revoke publication evidence without a structural diff.
        if($raw===$originalRaw){$this->releaseOptionLease();wp_safe_redirect(add_query_arg(array('page'=>self::SLUG,'unchanged'=>'1','profile'=>$profileId),admin_url('options-general.php')));exit;}
        $publication=is_array($raw['publication']??null)?$raw['publication']:array();foreach(array('elementor_content_verified','provider_observation_verified','result_count_parity_verified') as $flag){$publication[$flag]=false;}foreach(array('elementor_verification_evidence_id','provider_observation_evidence_id','result_count_parity_evidence_id') as $field){$publication[$field]='';}$raw['publication']=$publication;$rawProfiles[$index]=$raw;
        $config['enabled']=false;$config['profiles_json']=wp_json_encode($rawProfiles,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);$target=$this->config->sanitizeForStorage($config);update_option(Configuration::OPTION_NAME,$target,false);if(get_option(Configuration::OPTION_NAME,array())!==$target){$this->redirectError('WordPress did not persist the Inventory profile patch.');}$this->releaseOptionLease();wp_safe_redirect(add_query_arg(array('page'=>self::SLUG,'applied'=>'1','profile'=>$profileId),admin_url('options-general.php')));exit;
    }

    private function releaseOptionLease(): void {
        if(is_array($this->optionLease)) OptionMutationGate::release($this->optionLease);
        $this->optionLease=null;
    }
    private function redirectError(string $message): void {$this->releaseOptionLease();wp_safe_redirect(add_query_arg(array('page'=>self::SLUG,'error'=>$message),admin_url('options-general.php')));exit;}
}
