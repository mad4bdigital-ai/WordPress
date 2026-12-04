'use strict';

const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');

const INPUT_CONTRACT = 'mad4b.elementor-active-breakpoints.v1';
const PLAN_CONTRACT = 'mad4b.desktop-breakpoint-plan.v1';
const MAX_WIDTH = 8192;

function buildPlan(profile, host) {
    if (profile?.contract !== INPUT_CONTRACT || typeof host !== 'string' || !/^[a-z0-9][a-z0-9.-]+$/.test(host)
        || profile.site_host !== host || !Number.isSafeInteger(profile.kit_id) || profile.kit_id < 1
        || !Array.isArray(profile.breakpoints) || !profile.breakpoints.length || profile.breakpoints.length > 12) {
        throw new Error('ELEMENTOR_BREAKPOINT_PROFILE_MISSING_OR_UNTRUSTED');
    }

    const names = new Set();
    const breakpoints = profile.breakpoints.map(row => {
        const { name, value, direction } = row || {};
        if (typeof name !== 'string' || !/^[a-z][a-z0-9_-]*$/.test(name) || names.has(name)
            || !Number.isInteger(value) || value < 2 || value >= MAX_WIDTH
            || !['min', 'max'].includes(direction)) {
            throw new Error('ELEMENTOR_ACTIVE_BREAKPOINT_INVALID');
        }
        names.add(name);
        return { name, value, direction };
    }).sort((a, b) => a.name < b.name ? -1 : a.name > b.name ? 1 : 0);

    // Desktop Chromium still visits both sides of each active media query.
    const edges = new Set();
    for (const { value, direction } of breakpoints) {
        edges.add(value);
        edges.add(value + (direction === 'max' ? 1 : -1));
    }
    const widths = [...edges].sort((a, b) => a - b);
    const plan = { contract: PLAN_CONTRACT, site_host: host, kit_id: profile.kit_id, breakpoints, widths };
    return { ...plan, sha256: crypto.createHash('sha256').update(JSON.stringify(plan)).digest('hex') };
}

function parsePlan(input, host) {
    if (input?.contract !== PLAN_CONTRACT) return buildPlan(input, host);
    const recalculated = buildPlan({ ...input, contract: INPUT_CONTRACT }, host);
    assertPlan(input, recalculated);
    return recalculated;
}

function readPlan(directory, host) {
    return parsePlan(JSON.parse(fs.readFileSync(path.join(directory, 'elementor-breakpoints.json'), 'utf8')), host);
}

function sameWidths(widths, expected) {
    return Array.isArray(widths) && widths.length === expected.length
        && new Set(widths).size === expected.length && widths.every(width => expected.includes(width));
}

function assertPlan(receipt, current) {
    if (!receipt || receipt.contract !== PLAN_CONTRACT || receipt.sha256 !== current.sha256
        || receipt.site_host !== current.site_host || receipt.kit_id !== current.kit_id
        || !sameWidths(receipt.widths, current.widths)
        || JSON.stringify(receipt.breakpoints) !== JSON.stringify(current.breakpoints)) {
        throw new Error('ELEMENTOR_BREAKPOINT_PLAN_DRIFT');
    }
}

module.exports = { buildPlan, readPlan, sameWidths, assertPlan };

if (require.main === module) {
    const [, , host, before, after] = process.argv;
    if (Boolean(before) !== Boolean(after)) throw new Error('MEASURED_PROFILE_READBACK_REQUIRED');
    if (before && after) {
        const expected = parsePlan(JSON.parse(fs.readFileSync(before, 'utf8')), host);
        assertPlan(expected, parsePlan(JSON.parse(fs.readFileSync(after, 'utf8')), host));
        process.stdout.write(JSON.stringify(expected) + '\n');
    } else {
        const plan = buildPlan(JSON.parse(fs.readFileSync(0, 'utf8')), host);
        process.stdout.write(JSON.stringify(plan) + '\n');
    }
}
