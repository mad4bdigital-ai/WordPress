'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const { execFile } = require('node:child_process');
const { promisify } = require('node:util');

const exec = promisify(execFile);
const runner = path.join(__dirname, '../tools/verify-responsive-layout.js');

async function main() {
    const output = fs.mkdtempSync(path.join(os.tmpdir(), 'responsive-qa-fixture.'));
    let overflow = false;
    const server = http.createServer((req, res) => {
        if (req.url === '/theme.css') {
            res.setHeader('Content-Type', 'text/css; charset=UTF-8');
            res.end('body { margin: 0 } main { width: ' + (overflow ? 'calc(100vw + 70px)' : '100%') + ' }');
        } else {
            res.setHeader('Content-Type', 'text/html; charset=UTF-8');
            res.end('<!doctype html><link rel="stylesheet" href="/theme.css"><main>Responsive layout fixture</main>');
        }
    });

    try {
        await new Promise((resolve, reject) => {
            server.once('error', reject);
            server.listen(0, '127.0.0.1', resolve);
        });
        fs.writeFileSync(path.join(output, 'elementor-breakpoints.json'), JSON.stringify({
            contract: 'mad4b.elementor-active-breakpoints.v1',
            site_host: '127.0.0.1',
            kit_id: 501,
            breakpoints: [
                { name: 'custom_tablet', direction: 'max', value: 991 },
                { name: 'custom_wide', direction: 'min', value: 1400 },
            ],
        }));

        const configured = process.env.MAD4B_FIXTURE_ENGINES || 'chromium';
        const env = { ...process.env, MAD4B_SOURCE_SITE: 'http://127.0.0.1:' + server.address().port,
            MAD4B_OUTPUT: output, MAD4B_LANGS: 'en', MAD4B_LAYOUT_ENGINES: configured };
        const report = () => JSON.parse(fs.readFileSync(path.join(output, 'responsive-layout.json'), 'utf8'));
        const browsers = configured.split(',');
        await exec(process.execPath, [runner], { env, timeout: 60000 });
        const good = report();
        assert.deepEqual(good.requested_engines, browsers);
        assert.deepEqual(good.viewport_plan.widths, [991, 992, 1399, 1400]);
        assert.equal(good.results.length, 4 * browsers.length);
        assert.ok(good.passed && good.layout_only && !good.publish_eligible);
        assert.ok(good.results.every(row => row.status === 'passed' && row.viewport === row.width));

        overflow = true;
        await assert.rejects(exec(process.execPath, [runner], { env, timeout: 60000 }),
            error => error.code === 3);
        const bad = report();
        assert.equal(bad.passed, false);
        assert.ok(bad.results.every(row => row.reasons.includes('horizontal_overflow')));
        await assert.rejects(exec(process.execPath, [runner], {
            env: { ...env, MAD4B_LAYOUT_ENGINES: 'unsupported' }, timeout: 10000,
        }), error => error.code === 2 && error.stderr.includes('INVALID_PLAYWRIGHT_ENGINE_SELECTION'));

        if (process.env.MAD4B_FIXTURE_MISSING_ENGINE) {
            const engine = process.env.MAD4B_FIXTURE_MISSING_ENGINE;
            await assert.rejects(exec(process.execPath, [runner], {
                env: { ...env, MAD4B_LAYOUT_ENGINES: engine }, timeout: 15000,
            }), error => error.code === 3);
            assert.deepEqual(report().results, [{
                engine, status: 'unavailable', reason: 'browser_binary_or_runtime_dependency_unavailable',
            }]);
        }
        console.log('RESPONSIVE_LAYOUT_FIXTURE_PASS ' + JSON.stringify({
            verified: browsers, dynamicWidths: good.viewport_plan.widths, layoutChecks: good.results.length,
            overflowDetected: bad.results.length, unavailableEngine: process.env.MAD4B_FIXTURE_MISSING_ENGINE || null,
        }));
    } finally {
        await new Promise(resolve => server.close(resolve));
        fs.rmSync(output, { recursive: true });
    }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
