'use strict';

const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const {assertPlan, readPlan, sameWidths} = require('./desktop-breakpoint-plan');

const receiptName = 'qualification.json';
const receiptContract = 'mad4b.ccss.qualification.v1';
const sha = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
const shaPattern = /^[a-f0-9]{64}$/;

function readCandidates(directory, name, host) {
    if (!/^[a-z0-9-]+\.json$/.test(name)) throw Error('CCSS_CANDIDATE_FILENAME_INVALID');
    const bytes = fs.readFileSync(path.join(directory, name));
    const inventory = JSON.parse(bytes);
    const device = {
        'mad4b.mobile-critical.candidates.v1': 'mobile',
        'mad4b.desktop-critical.candidates.v1': 'desktop',
    }[inventory.contract];
    const {candidates} = inventory;
    if (inventory.host !== host || !device
        || (inventory.device ?? 'mobile') !== device
        || !Array.isArray(inventory.errors) || inventory.errors.length
        || !Array.isArray(candidates) || !candidates.length) {
        throw Error('CCSS_CANDIDATE_COHORT_INVALID');
    }

    const plan = device === 'desktop' ? readPlan(directory, host) : null;
    if (plan) {
        assertPlan(inventory.viewport_plan, plan);
        if (inventory.publish_eligible !== false) throw Error('CCSS_DESKTOP_SCOPE_INVALID');
    }

    const languages = new Set();
    for (const row of candidates) {
        const {lang, widths} = row;
        if (!/^[a-z]{2}$/.test(lang) || languages.has(lang) || (row.device ?? 'mobile') !== device
            || typeof row.route !== 'string' || !/^\/(?!\/)[^\\?#]*$/.test(row.route)
            || !Number.isSafeInteger(row.page_id) || row.page_id < 0
            || !Array.isArray(widths) || !widths.length || widths.length !== new Set(widths).size
            || widths.some(width => !Number.isSafeInteger(width) || width <= 0)
            || (plan && !sameWidths(widths, plan.widths))) {
            throw Error('CCSS_CANDIDATE_SCOPE_INVALID');
        }
        languages.add(lang);
        if (!/^[a-f0-9]{32}\.css$/.test(row.css_file) || !shaPattern.test(row.source_sha)
            || !Number.isSafeInteger(row.source_bytes) || row.source_bytes <= 0
            || !shaPattern.test(row.dom_sha) || !shaPattern.test(row.critical_sha)
            || row.critical_file !== row.critical_sha + '.css'
            || !Number.isSafeInteger(row.critical_bytes) || row.critical_bytes < 16000
            || row.critical_bytes > 1048576 || row.stats?.failed !== 0) {
            throw Error('CCSS_CANDIDATE_ARTIFACT_INVALID');
        }
        const css = fs.readFileSync(path.join(directory, row.critical_file));
        if (css.length !== row.critical_bytes || sha(css) !== row.critical_sha
            || /<\/style/i.test(css.toString('utf8'))) {
            throw Error('CCSS_CANDIDATE_ARTIFACT_DRIFT');
        }
    }
    const identity = {
        contract: receiptContract,
        status: 'qualified',
        host,
        device,
        candidates_sha256: sha(bytes),
        ...(plan ? {viewport_plan_sha256: plan.sha256} : {}),
    };
    return {inventory, identity};
}

function assertNativeSources(inventory, sourceDirectory) {
    for (const row of inventory.candidates) {
        const source = fs.readFileSync(path.join(sourceDirectory, row.css_file));
        if (source.length !== row.source_bytes || sha(source) !== row.source_sha) {
            throw Error('CCSS_NATIVE_SOURCE_DRIFT');
        }
    }
}

function qualify(directory, name, host, sourceDirectory) {
    const {inventory, identity} = readCandidates(directory, name, host);
    assertNativeSources(inventory, sourceDirectory);
    const receipt = path.join(directory, receiptName);
    const pending = receipt + '.' + crypto.randomUUID() + '.tmp';
    const bytes = JSON.stringify(identity, null, 2) + '\n';
    fs.writeFileSync(pending, bytes, {mode: 0o600, flag: 'wx'});
    fs.renameSync(pending, receipt);
    console.log('CCSS_QUALIFIED', JSON.stringify({...identity, qualification_sha256: sha(bytes)}));
}

function readQualified(directory, name, host, device) {
    const bytes = fs.readFileSync(path.join(directory, receiptName));
    const receipt = JSON.parse(bytes);
    const {inventory, identity} = readCandidates(directory, name, host);
    if ((device && identity.device !== device)
        || Object.entries(identity).some(([key, value]) => receipt[key] !== value)) {
        throw Error('CCSS_QUALIFICATION_DRIFT');
    }
    return {inventory, device: identity.device, qualificationSha: sha(bytes)};
}

if (require.main === module) {
    const args = process.argv.slice(2);
    const check = args[0] === '--check';
    const [directory, host, sourceDirectory] = check ? args.slice(1) : args;
    if (!directory || !host || !sourceDirectory) {
        throw Error('Usage: node candidate-qualification.js [--check] JOB_DIRECTORY HOST NATIVE_CSS_DIRECTORY');
    }
    const name = process.env.MAD4B_CANDIDATES_FILE || 'candidates.json';
    if (check) {
        const {inventory, device, qualificationSha} = readQualified(directory, name, host);
        assertNativeSources(inventory, sourceDirectory);
        console.log(device, qualificationSha, inventory.candidates.map(row => row.lang).join(','));
    } else {
        qualify(directory, name, host, sourceDirectory);
    }
}

module.exports = {readQualified};
