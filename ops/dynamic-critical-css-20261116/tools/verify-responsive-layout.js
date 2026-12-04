'use strict';

const fs = require('node:fs');
const path = require('node:path');
const playwright = require('playwright');
const { readPlan } = require('./desktop-breakpoint-plan');

const ENGINES = ['chromium', 'firefox', 'webkit'];

function readConfig() {
    const site = new URL(process.env.MAD4B_SOURCE_SITE || '');
    if ((site.protocol !== 'https:' && !(site.protocol === 'http:' && site.hostname === '127.0.0.1'))
        || site.username || site.password || site.pathname !== '/' || site.search || site.hash) {
        throw new Error('RESPONSIVE_QA_REQUIRES_SITE_ORIGIN');
    }
    const output = process.env.MAD4B_OUTPUT || '/out';
    const engines = (process.env.MAD4B_LAYOUT_ENGINES || ENGINES.join(',')).split(',');
    if (new Set(engines).size !== engines.length || engines.some(engine => !ENGINES.includes(engine))) {
        throw new Error('INVALID_PLAYWRIGHT_ENGINE_SELECTION');
    }
    const languages = (process.env.MAD4B_LANGS || 'en,es').split(',');
    const defaultLanguage = process.env.MAD4B_DEFAULT_LANG || 'en';
    if (!/^[a-z]{2}$/.test(defaultLanguage) || languages.length > 20
        || new Set(languages).size !== languages.length || languages.some(language => !/^[a-z]{2}$/.test(language))) {
        throw new Error('INVALID_RESPONSIVE_QA_LOCALE_SELECTION');
    }
    return { site, output, engines, languages, defaultLanguage, plan: readPlan(output, site.hostname) };
}

async function inspect(browser, site, route, width, breakpoints) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
    try {
        const page = await context.newPage();
        const stylesheetFailures = new Set();
        const isLocalStyle = request => request.resourceType() === 'stylesheet'
            && new URL(request.url()).origin === site.origin;
        page.on('response', response => {
            if (response.status() >= 400 && isLocalStyle(response.request())) {
                stylesheetFailures.add(new URL(response.url()).pathname);
            }
        });
        page.on('requestfailed', request => {
            if (isLocalStyle(request)) stylesheetFailures.add(new URL(request.url()).pathname);
        });

        const target = new URL(route, site).href;
        const response = await page.goto(target, { waitUntil: 'domcontentloaded', timeout: 18000 });
        if (!response || response.status() !== 200 || page.url() !== target) {
            return { status: 'failed', reason: 'public_route_identity_or_http_status', http_status: response?.status() };
        }

        try {
            await page.waitForFunction(() => [...document.styleSheets].some(sheet =>
                !sheet.disabled && (!sheet.media.mediaText || matchMedia(sheet.media.mediaText).matches)
                && (!sheet.href || new URL(sheet.href).origin === location.origin)), null, { timeout: 6000 });
        } catch {
            return { status: 'failed', reason: 'first_party_css_not_applied', stylesheet_failures: [...stylesheetFailures] };
        }

        const state = await page.evaluate(queries => ({
            viewport: window.innerWidth,
            overflow: Math.max(0, document.documentElement.scrollWidth - window.innerWidth),
            hasBody: Boolean(document.body?.getBoundingClientRect().height),
            media: queries.map(({ direction, value }) =>
                matchMedia('(' + direction + '-width: ' + value + 'px)').matches),
        }), breakpoints);
        const matchingMedia = breakpoints.every(({ direction, value }, i) =>
            state.media[i] === (direction === 'max' ? width <= value : width >= value));
        const reasons = [];
        if (state.viewport !== width || !matchingMedia) reasons.push('viewport_or_media_mismatch');
        if (!state.hasBody) reasons.push('no_rendered_body');
        if (state.overflow > 1) reasons.push('horizontal_overflow');
        if (stylesheetFailures.size) reasons.push('stylesheet_request_failed');
        return { status: reasons.length ? 'failed' : 'passed', reasons, viewport: state.viewport,
            overflow: state.overflow, stylesheet_failures: [...stylesheetFailures] };
    } catch (error) {
        return { status: 'failed', reason: error.name === 'TimeoutError' ? 'navigation_timeout' : 'navigation_failed' };
    } finally {
        await context.close();
    }
}

async function run() {
    const { site, output, engines, languages, defaultLanguage, plan } = readConfig();
    const results = [];
    for (const engine of engines) {
        let browser;
        try {
            browser = await playwright[engine].launch({ headless: true });
        } catch {
            results.push({ engine, status: 'unavailable', reason: 'browser_binary_or_runtime_dependency_unavailable' });
            continue;
        }
        try {
            for (const language of languages) {
                const route = language === defaultLanguage ? '/' : '/' + language + '/';
                for (const width of plan.widths) {
                    const outcome = await inspect(browser, site, route, width, plan.breakpoints);
                    results.push({ engine, language, width, ...outcome });
                }
            }
        } finally {
            await browser.close();
        }
    }
    const passed = results.length === engines.length * languages.length * plan.widths.length
        && results.every(row => row.status === 'passed');
    const report = { contract: 'mad4b.playwright-responsive-layout.v1', viewport_plan: plan,
        layout_only: true, publish_eligible: false, requested_engines: engines, passed, results };
    fs.writeFileSync(path.join(output, 'responsive-layout.json'), JSON.stringify(report, null, 2) + '\n');
    for (const engine of engines) {
        const rows = results.filter(row => row.engine === engine);
        console.log('PLAYWRIGHT_LAYOUT ' + JSON.stringify({ engine, observed: rows.length,
            passed: rows.filter(row => row.status === 'passed').length,
            failed: rows.filter(row => row.status === 'failed').length,
            unavailable: rows.some(row => row.status === 'unavailable') }));
    }
    if (!passed) process.exitCode = 3;
}

run().catch(error => { console.error('PLAYWRIGHT_LAYOUT_HOLD', error.message); process.exitCode = 2; });
