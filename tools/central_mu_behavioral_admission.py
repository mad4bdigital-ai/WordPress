#!/usr/bin/env python3
"""Fail-closed behavioral evidence gate for isolated Central MU -> Native batches.

Never mutates WordPress, Git, or the runtime. A rendered page is not AJAX parity;
a registered script is not proof that a browser executed it.
"""
import argparse
import json
from pathlib import Path

REQUIRED_ROUTES = ('/tours-and-activities/', '/tours-and-activities/nile-cruise-luxor-to-aswan-5-days/')


def evaluate(archive, browser, preferences, *, runtime_assets=None, media=None, jet_search=None, facet_navigation=None, facet_destinations=None, facet_contract=None):
    checks = {}
    for path in REQUIRED_ROUTES:
        item = archive.get('comparisons', {}).get(path, {})
        for key in ('status_equal', 'filter_markers_equal', 'filter_widgets_equal',
                    'tour_links_equal', 'script_handles_equal'):
            checks[f'render:{path}:{key}'] = item.get(key) is True
        modes = archive.get('modes', {})
        checks[f'render:{path}:http_200_both'] = all(
            modes.get(mode, {}).get(path, {}).get('status') == '200'
            for mode in ('reference', 'variant'))
    for mode in ('reference', 'variant'):
        page = browser.get(mode, {})
        checks[f'browser:{mode}:no_js_errors'] = page.get('page_errors') == []
        checks[f'browser:{mode}:market_panel'] = page.get('market_panel', {}).get('pass') is True
        checks[f'browser:{mode}:menu'] = page.get('menu_click', {}).get('open_close_pass') is True
        checks[f'browser:{mode}:zero_local_resource_failures'] = page.get('stats', {}).get('failed') == 0
        checks[f'browser:{mode}:script_executed'] = all(
            root.get('init') == '1' for root in page.get('market_script_state', {}).get('roots', [])) and bool(
            page.get('market_script_state', {}).get('roots'))
    api = preferences.get('reference_and_native', {})
    checks['api:state_http_200'] = api.get('state_route_http') == 200
    checks['api:reject_missing_origin'] = api.get('country_apply_without_origin_http') == 403
    # No synthetic assertion of functional market save, AJAX, or draft preview.
    checks['commercial:approved_market_save'] = api.get('approved_market_save_pass') is True
    checks['commercial:price_revalidation'] = api.get('price_revalidation_pass') is True
    checks['filters:ajax_result_parity'] = api.get('ajax_filter_result_parity_pass') is True
    # Jet Search is a separate REST endpoint, not JetSmartFilters. Never use
    # search-result parity to waive the filter AJAX requirement.
    checks['facets:permalink_navigation_parity'] = bool(facet_navigation) and (
        facet_navigation.get('status') == 'PASS' and facet_navigation.get('reference_count', 0) > 0
        and facet_navigation.get('reference_count') == facet_navigation.get('variant_count')
        and facet_navigation.get('reference_digest') == facet_navigation.get('variant_digest'))
    routes = (facet_destinations or {}).get('routes', {})
    checks['facets:filtered_destination_parity'] = bool(routes) and all(
        item.get('reference', {}).get('http') == '200' and
        item.get('variant', {}).get('http') == '200' and
        item.get('reference', {}).get('tour_links', 0) > 0 and
        item.get('reference', {}).get('tour_links') == item.get('variant', {}).get('tour_links') and
        item.get('reference', {}).get('link_digest') == item.get('variant', {}).get('link_digest')
        for item in routes.values())
    # This scoped contract qualifies the mega-menu only. AJAX elsewhere stays blocked.
    checks['facets:interaction_contract'] = bool(facet_contract) and (
        facet_contract.get('status') == 'PASS' and
        facet_contract.get('scope') == 'mad4b-tour-query-mega-menu-only' and
        facet_contract.get('mechanism') == 'permalink-navigation' and
        facet_contract.get('global_ajax_waived') is False and
        bool(facet_contract.get('checks')) and all(facet_contract['checks'].values()))
    checks['search:jet_search_result_identity'] = bool(jet_search) and (
        jet_search.get('status') == 'PASS' and jet_search.get('result_identity_parity') is True
        and jet_search.get('reference', {}).get('items', 0) > 0
        and jet_search.get('reference') == jet_search.get('variant'))
    checks['editor:authenticated_draft_preview'] = api.get('authenticated_draft_preview_pass') is True
    # Missing independent evidence is a blocker; never assume prior parity.
    checks['assets:runtime_registry_parity'] = bool(runtime_assets) and runtime_assets.get('runtime_parity_verified') is True
    checks['assets:critical_browser_proof'] = bool(runtime_assets) and all(runtime_assets.get('critical_checks', {}).values()) and bool(runtime_assets.get('critical_checks'))
    checks['media:archive_availability_and_hash_parity'] = bool(media) and media.get('qualified') is True
    blocking = [key for key, passed in checks.items() if not passed]
    return {'schema': 'central-mu-behavioral-admission.v1', 'checks': checks,
            'passed': sum(checks.values()), 'total': len(checks), 'blockers': blocking,
            'release_authorized': not blocking, 'retirement_authorized': False,
            'mutations': 'none', 'status': 'PASS' if not blocking else 'HOLD'}


def main():
    p = argparse.ArgumentParser()
    for arg in ('archive', 'browser', 'preferences', 'output'):
        p.add_argument('--' + arg, type=Path, required=True)
    p.add_argument('--runtime-assets', type=Path)
    p.add_argument('--media', type=Path)
    p.add_argument('--jet-search', type=Path)
    p.add_argument('--facet-navigation', type=Path)
    p.add_argument('--facet-destinations', type=Path)
    p.add_argument('--facet-contract', type=Path)
    args = p.parse_args()
    def load(path): return json.loads(path.read_text())
    report = evaluate(load(args.archive), load(args.browser), load(args.preferences),
                      runtime_assets=load(args.runtime_assets) if args.runtime_assets else None,
                      media=load(args.media) if args.media else None,
                      jet_search=load(args.jet_search) if args.jet_search else None,
                      facet_navigation=load(args.facet_navigation) if args.facet_navigation else None,
                      facet_destinations=load(args.facet_destinations) if args.facet_destinations else None,
                      facet_contract=load(args.facet_contract) if args.facet_contract else None)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps({'status': report['status'], 'passed': report['passed'],
                      'total': report['total'], 'blockers': report['blockers']}))
    raise SystemExit(0 if report['release_authorized'] else 2)


if __name__ == '__main__':
    main()
