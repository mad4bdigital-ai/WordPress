<?php
namespace DynamicFilterSEOBridge\Admin;

use DynamicFilterSEOBridge\Config\Configuration;
use DynamicFilterSEOBridge\Config\ProfileRegistry;
use DynamicFilterSEOBridge\Diagnostics\DynamicTaxonomyDiscovery;
use DynamicFilterSEOBridge\Runtime\LegacyOptionMirror;

defined('ABSPATH') || exit;

/**
 * Comprehensive read-only Admin Statistics & Inventory Dashboard for DFSB.
 * Consolidates global health, option mirror parity, WPML per-language counts,
 * dynamic taxonomy SEO readiness, and same-tax/cross-tax AND co-occurrence
 * estimates in a single page.
 */
final class AnalyticsDashboardPage {
    const SLUG = 'dfsb-analytics-dashboard';

    private $config;
    private $profiles;

    public function __construct(Configuration $config, ProfileRegistry $profiles) {
        $this->config = $config;
        $this->profiles = $profiles;
    }

    public function register(): void {
        add_action('admin_menu', array($this, 'menu'));
    }

    public function menu(): void {
        AdminUi::registerPage('SEO Analytics', self::SLUG, array($this, 'render'));
    }

    public function render(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        $profiles = $this->profiles->all();
        $globalOn = $this->config->enabled();
        $mirror = LegacyOptionMirror::observe();
        $mirrorState = 'unknown';
        foreach ((array)($mirror['rows'] ?? array()) as $mRow) {
            if (($mRow['neutral_option'] ?? '') === 'dfsb_settings') {
                $mirrorState = (string)($mRow['state'] ?? 'unknown');
                break;
            }
        }

        $autoPublishProfiles = 0;
        $totalAllowedSets = 0;
        $totalSeoTaxonomies = 0;
        $totalPublicTaxonomies = 0;
        $totalPostTypes = array();
        $inventories = array();
        $combos = array();

        foreach ($profiles as $profileId => $profile) {
            if (!is_array($profile)) {
                continue;
            }
            if (!empty($profile['publication']['auto_publish'])) {
                $autoPublishProfiles++;
            }
            $totalAllowedSets += count((array)($profile['allowed_taxonomy_sets'] ?? array()));
            $inv = DynamicTaxonomyDiscovery::discoverForProfile($profile, 100);
            $inventories[$profileId] = $inv;
            $t = (array)($inv['totals'] ?? array());
            $totalSeoTaxonomies += (int)($t['taxonomies_with_meta'] ?? 0);
            $totalPublicTaxonomies += (int)($t['taxonomies_public'] ?? 0);
            foreach ((array)($inv['post_types'] ?? array()) as $pt) {
                $totalPostTypes[$pt] = true;
            }
            $combos[$profileId] = DynamicTaxonomyDiscovery::discoverCombinationsForProfile($profile, array(), 3, 25);
        }

        $langCounts = self::publishedCountsByLanguage(array_keys($totalPostTypes));
        $totalLangPosts = 0;
        foreach ($langCounts as $cnt) {
            $totalLangPosts += (int)$cnt;
        }
        ?>
        <div class="wrap dfsb-admin dfsb-analytics-dashboard">
            <?php AdminUi::renderHeader(
                self::SLUG,
                'SEO Analytics & Inventory Dashboard',
                'Comprehensive read-only view of Global/Profile status, WPML language counts, dynamically discovered SEO taxonomies, allowed sets, and live SQL co-occurrence AND combinations.',
                array(
                    array('label' => 'Generated Pages Tab', 'url' => AdminUi::pageUrl(InventoryControlPage::SLUG, array('tab' => 'dimensions')), 'primary' => true),
                    array('label' => 'SEO Publication', 'url' => AdminUi::pageUrl('dfsb-publication')),
                    array('label' => 'Inventory Control', 'url' => AdminUi::pageUrl(InventoryControlPage::SLUG)),
                )
            ); ?>

            <div class="dfsb-status-grid">
                <div class="dfsb-status-card">
                    <span class="dfsb-status-label">Global Bridge</span>
                    <span class="dfsb-status-value"><span class="dfsb-badge <?php echo $globalOn ? 'dfsb-badge--safe' : 'dfsb-badge--warn'; ?>"><?php echo $globalOn ? 'ON' : 'OFF'; ?></span></span>
                    <span class="dfsb-status-help"><?php echo esc_html((string)count($profiles)); ?> profile(s) loaded</span>
                </div>
                <div class="dfsb-status-card">
                    <span class="dfsb-status-label">Settings Mirror</span>
                    <span class="dfsb-status-value"><span class="dfsb-badge <?php echo $mirrorState === 'equal' ? 'dfsb-badge--safe' : 'dfsb-badge--danger'; ?>"><?php echo esc_html(strtoupper($mirrorState)); ?></span></span>
                    <span class="dfsb-status-help"><code>dfsb_settings</code> parity</span>
                </div>
                <div class="dfsb-status-card">
                    <span class="dfsb-status-label">Auto-Publish</span>
                    <span class="dfsb-status-value"><?php echo esc_html($autoPublishProfiles . ' / ' . count($profiles)); ?></span>
                    <span class="dfsb-status-help">Profiles with auto_publish ON</span>
                </div>
                <div class="dfsb-status-card">
                    <span class="dfsb-status-label">Allowed Sets</span>
                    <span class="dfsb-status-value"><?php echo esc_html((string)$totalAllowedSets); ?></span>
                    <span class="dfsb-status-help">Active taxonomy-set shapes</span>
                </div>
                <div class="dfsb-status-card">
                    <span class="dfsb-status-label">SEO Taxonomies</span>
                    <span class="dfsb-status-value"><?php echo esc_html($totalSeoTaxonomies . ' / ' . $totalPublicTaxonomies); ?></span>
                    <span class="dfsb-status-help">With real SEO/descriptive meta</span>
                </div>
                <div class="dfsb-status-card">
                    <span class="dfsb-status-label">Published (All Langs)</span>
                    <span class="dfsb-status-value"><?php echo esc_html((string)$totalLangPosts); ?></span>
                    <span class="dfsb-status-help"><?php echo esc_html((string)count($langCounts)); ?> language(s) observed</span>
                </div>
            </div>

            <?php $this->renderCompatibilityAudit($inventories); ?>

            <section class="dfsb-panel">
                <div class="dfsb-panel__head">
                    <div>
                        <h2>WPML Language Breakdown (Published Posts)</h2>
                        <p class="description">Post types: <code><?php echo esc_html(implode(', ', array_keys($totalPostTypes)) ?: 'none'); ?></code></p>
                    </div>
                </div>
                <div class="dfsb-panel__body">
                    <div class="dfsb-table-scroll">
                        <table class="widefat striped">
                            <thead><tr><th>Language</th><th>Published Posts</th><th>Share</th></tr></thead>
                            <tbody>
                            <?php if (!$langCounts): ?>
                                <tr><td colspan="3">No published posts observed.</td></tr>
                            <?php else: foreach ($langCounts as $code => $cnt):
                                $pct = $totalLangPosts > 0 ? round(($cnt / $totalLangPosts) * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html(strtoupper((string)$code)); ?></code></td>
                                    <td><?php echo esc_html((string)$cnt); ?></td>
                                    <td><?php echo esc_html($pct . '%'); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <?php foreach ($profiles as $profileId => $profile):
                if (!is_array($profile) || !isset($inventories[$profileId])) {
                    continue;
                }
                $inv = $inventories[$profileId];
                $t = (array)($inv['totals'] ?? array());
                $rows = (array)($inv['rows'] ?? array());
                $combo = (array)($combos[$profileId] ?? array());
                $shapes = (array)($combo['shapes'] ?? array());
                $allowedSets = array_values(array_filter(array_map('strval', (array)($profile['allowed_taxonomy_sets'] ?? array())), 'strlen'));
                sort($allowedSets, SORT_STRING);
                $curLang = strtoupper((string)($inv['language'] ?? 'en'));
                ?>
                <section class="dfsb-panel">
                    <div class="dfsb-panel__head">
                        <div>
                            <h2>Profile: <code><?php echo esc_html((string)$profileId); ?></code></h2>
                            <p class="description">
                                Active language: <strong><?php echo esc_html($curLang); ?></strong> ·
                                Max filters: <strong><?php echo esc_html((string)($profile['max_filters'] ?? 3)); ?></strong> ·
                                Exact combo approval required: <strong><?php echo !empty($profile['require_exact_combination_approval']) ? 'YES' : 'NO'; ?></strong> ·
                                Auto-publish: <strong><?php echo !empty($profile['publication']['auto_publish']) ? 'ON' : 'OFF'; ?></strong>
                            </p>
                        </div>
                        <span class="dfsb-badge <?php echo !empty($profile['enabled']) ? 'dfsb-badge--safe' : 'dfsb-badge--warn'; ?>"><?php echo !empty($profile['enabled']) ? 'PROFILE ON' : 'PROFILE OFF'; ?></span>
                    </div>
                    <div class="dfsb-panel__body">
                        <div class="dfsb-status-grid">
                            <div class="dfsb-status-card"><span class="dfsb-status-label">Depth 1 (Single)</span><span class="dfsb-status-value"><?php echo esc_html((string)($t['terms_with_posts'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($t['seo_ready_terms'] ?? 0)); ?> SEO-ready · <?php echo esc_html((string)($t['index_single_ready'] ?? 0)); ?> indexable</span></div>
                            <div class="dfsb-status-card"><span class="dfsb-status-label">Same-Tax AND</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['same_pairs_populated'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['same_pairs_qualifying'] ?? 0)); ?> with &ge;3 posts</span></div>
                            <div class="dfsb-status-card"><span class="dfsb-status-label">Cross-Tax AND</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['cross_pairs_populated'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['cross_pairs_qualifying'] ?? 0)); ?> with &ge;3 posts</span></div>
                            <div class="dfsb-status-card"><span class="dfsb-status-label">Depth 3 Triples</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['depth3_populated'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['depth3_qualifying'] ?? 0)); ?> with &ge;3 posts</span></div>
                            <div class="dfsb-status-card"><span class="dfsb-status-label">Est. D1 All Langs</span><span class="dfsb-status-value"><?php echo esc_html((string)($t['est_multilingual_single_pages'] ?? 0)); ?></span><span class="dfsb-status-help">&times; <?php echo esc_html((string)($inv['languages_count'] ?? 1)); ?> WPML languages</span></div>
                            <div class="dfsb-status-card"><span class="dfsb-status-label">Est. D2 All Langs</span><span class="dfsb-status-value"><?php echo esc_html((string)($combo['est_all_langs_d2'] ?? 0)); ?></span><span class="dfsb-status-help"><?php echo esc_html((string)($combo['est_all_langs_d2_qualifying'] ?? 0)); ?> qualifying</span></div>
                        </div>

                        <h3>Taxonomy Readiness &amp; Single-Term Inventory (<?php echo esc_html($curLang); ?>)</h3>
                        <div class="dfsb-table-scroll">
                            <table class="widefat striped">
                                <thead><tr><th>Taxonomy</th><th>Status</th><th>Terms</th><th>With Posts</th><th>SEO-Ready</th><th>Rule</th><th>Detected Meta</th><th>Est. All Langs</th></tr></thead>
                                <tbody>
                                <?php foreach ($rows as $row):
                                    $mode = (string)($row['seo_readiness_mode'] ?? 'no_meta');
                                    $badgeClass = 'dfsb-badge--readonly';
                                    $badgeLabel = 'No Meta';
                                    if ($mode === 'indexable') { $badgeClass = 'dfsb-badge--safe'; $badgeLabel = 'Indexable'; }
                                    elseif ($mode === 'ajax_only') { $badgeClass = 'dfsb-badge--warn'; $badgeLabel = 'AJAX Only'; }
                                    elseif ($mode === 'discovered_ready') { $badgeClass = 'dfsb-badge--readonly'; $badgeLabel = 'Discovered'; }
                                    ?>
                                    <tr>
                                        <td><code><?php echo esc_html((string)$row['taxonomy']); ?></code><br><span class="description"><?php echo esc_html((string)$row['label']); ?></span></td>
                                        <td><span class="dfsb-badge <?php echo esc_attr($badgeClass); ?>"><?php echo esc_html($badgeLabel); ?></span></td>
                                        <td><?php echo esc_html((string)$row['terms_total']); ?></td>
                                        <td><?php echo esc_html((string)$row['terms_with_posts']); ?></td>
                                        <td><?php echo esc_html((string)$row['seo_ready_terms']); ?></td>
                                        <td><?php echo !empty($row['index_single']) ? 'index_single: ON' : 'index_single: OFF'; ?><br><span class="description">min: <?php echo esc_html((string)$row['min_results']); ?></span></td>
                                        <td><code><?php echo esc_html(implode(', ', (array)($row['detected_meta_keys'] ?? array())) ?: '—'); ?></code></td>
                                        <td><?php echo esc_html((string)$row['est_multilingual_pages']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <h3 style="margin-top:20px;">Active <code>allowed_taxonomy_sets</code> (<?php echo esc_html((string)count($allowedSets)); ?>)</h3>
                        <p style="line-height:2;">
                            <?php if (!$allowedSets): ?>
                                <em>None configured.</em>
                            <?php else: foreach ($allowedSets as $sig): ?>
                                <code style="display:inline-block;margin:2px 6px 2px 0;padding:2px 6px;background:#f0f0f1;border-radius:4px;"><?php echo esc_html($sig); ?></code>
                            <?php endforeach; endif; ?>
                        </p>

                        <h3 style="margin-top:20px;">Top <code>AND</code> Co-Occurrence Shapes (<?php echo esc_html($curLang); ?>)</h3>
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
            <?php endforeach; ?>
        </div>
        <?php
    }

    private static function publishedCountsByLanguage(array $postTypes): array {
        global $wpdb;
        $postTypes = array_values(array_unique(array_filter(array_map('sanitize_key', $postTypes), 'strlen')));
        if (!$postTypes) {
            return array();
        }
        $iclTable = $wpdb ? $wpdb->prefix . 'icl_translations' : '';
        if ($wpdb && $iclTable && $wpdb->get_var("SHOW TABLES LIKE '{$iclTable}'") === $iclTable) {
            $ptIn = "'" . implode("','", array_map('esc_sql', $postTypes)) . "'";
            $elTypes = array();
            foreach ($postTypes as $pt) {
                $elTypes[] = "'post_" . esc_sql($pt) . "'";
            }
            $sql = "
                SELECT icl.language_code, COUNT(DISTINCT p.ID) AS cnt
                FROM {$wpdb->posts} p
                INNER JOIN {$iclTable} icl ON icl.element_id = p.ID AND icl.element_type IN (" . implode(',', $elTypes) . ")
                WHERE p.post_status = 'publish' AND p.post_type IN ({$ptIn})
                GROUP BY icl.language_code
                ORDER BY icl.language_code ASC
            ";
            $rows = $wpdb->get_results($sql);
            if (is_array($rows) && $rows) {
                $out = array();
                foreach ($rows as $r) {
                    $code = sanitize_key((string)($r->language_code ?? ''));
                    if ($code !== '') {
                        $out[$code] = (int)($r->cnt ?? 0);
                    }
                }
                if ($out) {
                    return $out;
                }
            }
        }
        $total = 0;
        foreach ($postTypes as $pt) {
            if (function_exists('wp_count_posts')) {
                $counts = wp_count_posts($pt);
                $total += isset($counts->publish) ? (int)$counts->publish : 0;
            }
        }
        return array(DynamicTaxonomyDiscovery::currentLanguage() => $total);
    }

    private function renderCompatibilityAudit(array $inventories): void {
        $jsf = function_exists('get_option') ? (array)get_option('jet-smart-filters-settings', array()) : array();
        $rmSitemap = function_exists('get_option') ? (array)get_option('rank-math-options-sitemap', array()) : array();
        $rmTitles = function_exists('get_option') ? (array)get_option('rank-math-options-titles', array()) : array();
        $blogPublic = function_exists('get_option') ? (string)get_option('blog_public', '1') : '1';
        $physicalRobots = defined('ABSPATH') && file_exists(ABSPATH . 'robots.txt');

        $useSeoSitemap = filter_var($jsf['use_seo_sitemap'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $useIndexed = filter_var($jsf['use_indexed_filters'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $urlType = (string)($jsf['url_structure_type'] ?? 'plain');
        $termName = (string)($jsf['url_taxonomy_term_name'] ?? 'term_id');

        $checks = array(
            array('label' => 'JSF use_seo_sitemap', 'value' => $useSeoSitemap ? 'true' : 'false', 'ok' => !$useSeoSitemap, 'note' => 'Must remain false so Rank Math stays active and no duplicate sitemap is written.'),
            array('label' => 'JSF use_indexed_filters', 'value' => $useIndexed ? 'true' : 'false', 'ok' => $useIndexed, 'note' => 'Required for clean indexed filter counts and states.'),
            array('label' => 'JSF url_structure_type', 'value' => $urlType, 'ok' => $urlType === 'permalink', 'note' => 'Expected: permalink.'),
            array('label' => 'JSF url_taxonomy_term_name', 'value' => $termName, 'ok' => $termName === 'slug', 'note' => 'Expected: slug (avoid numeric term_id URLs).'),
            array('label' => 'WordPress blog_public', 'value' => $blogPublic, 'ok' => $blogPublic === '1', 'note' => $physicalRobots ? 'Physical robots.txt present (overrides dynamic output).' : 'Dynamic robots.txt active.'),
        );

        foreach ($inventories as $profileId => $inv) {
            foreach ((array)($inv['post_types'] ?? array()) as $pt) {
                $desc = (string)($rmTitles["pt_{$pt}_archive_description"] ?? '');
                $broken = strpos($desc, '%customterm_desc(') !== false;
                $checks[] = array('label' => "Rank Math {$pt} archive desc", 'value' => $broken ? 'UNRESOLVED_TOKEN' : ($desc !== '' ? 'SET' : 'EMPTY'), 'ok' => !$broken && $desc !== '', 'note' => $broken ? 'Contains literal %customterm_desc(...) placeholder.' : 'Archive description configured.');
            }
            $missingSm = array();
            foreach ((array)($inv['rows'] ?? array()) as $row) {
                if (empty($row['has_seo_meta'])) {
                    continue;
                }
                $tax = (string)($row['taxonomy'] ?? '');
                if ($tax !== '' && ($rmSitemap["tax_{$tax}_sitemap"] ?? 'off') !== 'on') {
                    $missingSm[] = $tax;
                }
            }
            $checks[] = array('label' => "Rank Math taxonomy sitemaps ({$profileId})", 'value' => $missingSm ? 'MISSING: ' . implode(', ', $missingSm) : 'ALIGNED', 'ok' => !$missingSm, 'note' => 'All SEO-meta taxonomies should have tax_<slug>_sitemap = on.');
        }
        ?>
        <section class="dfsb-panel">
            <div class="dfsb-panel__head">
                <div>
                    <h2>JetSmartFilters &amp; Rank Math Compatibility Audit</h2>
                    <p class="description">Live verification of native JSF crawl/URL flags and Rank Math SEO alignment. Enforces safe integration without duplicate sitemaps.</p>
                </div>
            </div>
            <div class="dfsb-panel__body">
                <div class="dfsb-table-scroll">
                    <table class="widefat striped">
                        <thead><tr><th>Check</th><th>Current Value</th><th>Status</th><th>Requirement / Note</th></tr></thead>
                        <tbody>
                        <?php foreach ($checks as $chk): ?>
                            <tr>
                                <td><strong><?php echo esc_html((string)$chk['label']); ?></strong></td>
                                <td><code><?php echo esc_html((string)$chk['value']); ?></code></td>
                                <td><span class="dfsb-badge <?php echo !empty($chk['ok']) ? 'dfsb-badge--safe' : 'dfsb-badge--warn'; ?>"><?php echo !empty($chk['ok']) ? 'PASS' : 'CHECK'; ?></span></td>
                                <td><?php echo esc_html((string)$chk['note']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
    }
}
