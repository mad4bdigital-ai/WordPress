"""Full-site closure contract; missing evidence is never a pass."""
GROUPS = {
 'identity': 'site_identity brand_kit company_profile url_resolution language currency',
 'data': 'schema content media relationships wpml reference_mapping',
 'presentation': 'template_graph display_conditions widgets dynamic_tags global_tokens responsive theme_settings',
 'runtime': 'plugins shortcodes hooks snippets javascript ajax forms queries listings filters configuration',
 'styles': 'theme_css additional_css plugin_css mu_css snippet_css elementor_css inline_css css_variables fonts icons cascade computed_styles',
 'delivery': 'generated_assets critical_css used_css cache cdn rewrite_rules',
 'verification': 'desktop mobile interaction visual_parity functional_parity rollback residual_scan'
}
REQUIRED=tuple(x for group in GROUPS.values() for x in group.split())
def validate(report):
    checks=report.get('checkpoints')
    if not isinstance(checks,dict): return ['CHECKPOINT_REPORT_MISSING']
    errors=[]
    for name in REQUIRED:
        item=checks.get(name)
        if not isinstance(item,dict):
            errors.append(name+':MISSING');continue
        if item.get('status')!='PASS' or not isinstance(item.get('evidence'),list) or not item['evidence'] or any(not isinstance(e,str) or not e.strip() for e in item['evidence']):
            errors.append(name+':UNVERIFIED')
    return errors
