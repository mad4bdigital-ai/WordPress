#!/usr/bin/env python3
"""Execute each newly mapped regression test and record exact-head CI execution.

Local Python scripts are run as subprocesses. PHPUnit files need an available
PHPUnit runner; php -l alone is deliberately not counted as functional testing.
No PR-provided JSON or static filepath can assert test success without execution.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
SHA = re.compile(r"^[a-f0-9]{40}$")

# These exact tests exercise the real POSIX euid==0 branch of original
# Host CLI authority. CI's normal runner is unprivileged, so launch ONLY
# reviewed, offline fixtures with a passwordless root process. This is not
# evidence of a production Host NHI, grant, operator approval, or signed lane.
# sudo's default environment reset prevents inherited user/token identity.
HOST_ROOT_HERMETIC_REGRESSIONS = frozenset((
    "tests/execution-authority-identity-native-hermetic.php",
    "tests/authority-auto-reconcile-host-hermetic.php",
    "tests/authority-servers-original-review-suite.py",
))

# Review-bound CLI PHP scripts, not a blanket PHP execution policy.
# Each path contains exit-on-failure assertions and a positive PASS marker.
# Other PHP files continue to require PHPUnit; unknown paths fail closed.
STANDALONE_PHP_REGRESSIONS = frozenset((
    "wp-content/plugins/mad4b-site-control-plane/tests/admin-suite-nav-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/google-sheets-remote-contract.php",
    # Isolated site-neutral tour card integrity discovery and save-guard fixture.
    "wp-content/plugins/mad4b-site-control-plane/tests/tour-card-integrity-hermetic.php",
    "tests/mad4b-critical-plugin-health-guard-hermetic.php",
    "tests/lifecycle-editorial-financial-capability-hermetic.php",
    # Exact offline native editor fixture, no live WordPress or grants.
    'tests/test-native-query-batch-preview.php',
    # Exact signed frontend probe fixture: isolated WP stubs, no live credentials.
    'wp-content/plugins/mad4b-site-control-plane/tests/native-frontend-performance-probe-runtime.php',
    # Exact offline readiness fixture: no WP bootstrap, credentials or live grants.
    "wp-content/plugins/mad4b-site-control-plane/tests/oauth-subject-readiness-continuity-runtime.php",
    # Isolated native option schema, dependency and visibility assertions; no live WP.
    'tests/mad4b-native-option-field-type-hermetic.php',
    # Reviewed isolated WordPress stubs; no live grants or provider execution.
    'wp-content/plugins/mad4b-site-control-plane/tests/connector-resilience-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/post-update-approved-grant-recovery-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/staging-write-owner-grant-local-preview-runtime.php',
    # Reviewed standalone source fixtures: exact paths, isolated WP stubs,
    # actual CLI execution and exact positive terminal receipts below.
    'tests/skills-operations-source-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-candidate-binding-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-inspection-lifecycle-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-review-retention-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/auto-reconcile-scenario-registry-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/browser-template-retirement-queue-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/cli-skill-init-order-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/delegated-boundary-revalidation-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/elementor-native-jetengine-listing-policy-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/g8-cron-generation-guard.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/gateway-regression-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/guided-runtime-convergence-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/capability-delta-observation-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-bounded-transaction-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-journal-runtime-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-native-term-resolver-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-native-update-executor-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-wpdb-storage-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/native-plugin-management-zero-touch-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/production-native-principal-parity-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/query-intelligence-native-editor-lifecycle-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/restore-epoch-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/runtime-restart-barrier-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/runtime-transport-lifecycle-owner-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/schema-lifecycle-noop-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/schema-lifecycle-single-owner-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/upgrade-authority-diagnostic-lanes-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/wpcli-passive-gate-contract.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/write-authority-hotpath-projection-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/bootstrap-policy-projection-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/large-option-store-operations-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/options-retention-operations-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/site-policy-operations-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/mcp-peer-uael-admin-contract-hermetic.php',
    # Exact offline peer-inventory fixture: exercises 517 accepted and 1200
    # rejected before reads/bindings; no WordPress bootstrap or external access.
    'wp-content/plugins/mad4b-site-control-plane/tests/mcp-peer-inventory-bounds-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/write-authority-noop-binding-continuity-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/write-authority-snapshot-coherence-hermetic.php',
    # Exact Alpha13 legacy-only service fixture; fake WordPress, no network or writes.
    'tests/dfsb-alpha13-unified-read-hermetic.php',
    # DFSB unified writer fixture uses in-memory WordPress option/slot stubs.
    # Assertions require a journaled apply/rollback and reject direct writes,
    # including a simulated Production environment. No real site is loaded.
    'wp-content/plugins/mad4b-site-control-plane/tests/runtime-dfsb-unified-write-smoke.php',
    # Reviewed hermetic fixtures: exact paths, no WordPress bootstrap or sudo.
    'tests/authorization-recovery-bounded-audit-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/ability-contract-inspector-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/elementor-control-discovery-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/object-cache-diagnostics-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/source-convergence-content-role-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/write-ability-grant-observation-runtime.php',
    # Existing offline featured principal and journal schema fixture.
    'wp-content/plugins/mad4b-site-control-plane/tests/native-featured-principal-contract.php',
    # Host identity signature and socket denial are self-contained, non-authorizing fixtures.
    'wp-content/plugins/mad4b-site-control-plane/tests/host-identity-live-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/host-identity-socket-denial-runtime.php',
    # Standalone Elementor trace contract uses in-file fail-on-assertion checks, not PHPUnit.
    'wp-content/plugins/mad4b-site-control-plane/tests/elementor-runtime-trace-contract.php',
    # Reviewed source-owned, isolated PHP fixtures (no live WordPress bootstrap).
    'tests/firecrawl-control-plane-bridge-test.php',
    'tests/firecrawl-external-discovery-test.php',
    'tests/firecrawl-owner-handoff-test.php',
    'tests/firecrawl-provider-routing-test.php',
    'tests/firecrawl-research-workflow-test.php',
    'tests/native-principal-and-lease-diagnostic-hermetic.php',
    'tests/presentation-native-index-cache-impact-hermetic.php',
    'tests/presentation-native-index-calculation-hermetic.php',
    'tests/presentation-native-index-filter-consumers-hermetic.php',
    'tests/presentation-native-index-fixture-executor-hermetic.php',
    'tests/presentation-native-index-reconciliation-hermetic.php',
    'tests/presentation-native-policy-contracts-hermetic.php',
    'tests/presentation-recheck-native-events-hermetic.php',
    'tests/presentation-responsive-adapter-hermetic.php',
    'tests/presentation-transitive-document-dependencies-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/browser-wpml-origin-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/capability-first-mcp-adapter-gate-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/content-job-dependency-recovery-contract.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/content-job-transaction-fault-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/pending-claim-observation-hermetic.php',
    # Offline audit snapshot fixture: fake SQL reads; no site or provider access.
    'wp-content/plugins/mad4b-site-control-plane/tests/audit-checkpoint-snapshot-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/live-truth-dynamic-subject-policy-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-registry-counts-hermetic.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/managed-skills-heartbeat-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/mcp-runtime-recovery-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/provider-version-neutral-read-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/runtime-release-set-admin-preflight-runtime.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/skills-workspace-readiness-runtime.php',
    # Hermetic Firecrawl fixtures: synthetic WordPress options/permissions and HTTP
    # responses only. No real provider requests, database writes or site grants.
    "tests/firecrawl-unregistered-site-status-test.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/firecrawl-enrollment-client.php",
    # Original staff-skill authority fixture: in-memory roles and negative
    # capability assertions, no real WP bootstrap or external provider.
    "wp-content/plugins/mad4b-site-control-plane/tests/staff-skill-source-parity-runtime.php",
    # Original Site Profile tested with hermetic WPML/WordPress functions.
    # 12 positive/negative canonical-origin checks, PHP 7.4-compatible and
    # source-only: no network, cookies, database, grants or Production change.
    "tests/visitor-session-wpml-origin-hermetic.php",
    # Exact CI-only, no-WordPress fixtures mapping the newly reviewed source:
    # destination hierarchy, optional staging safeguards, adapter metadata
    # integrity and reversible full-content Ability inventory. Each fails on
    # assertion, emits an anchored PASS, and cannot touch a live provider/site.
    "tests/mad4b-destination-route-normalization-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-grant-plan-read-lane-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/jetengine-route-observation-runtime.php",
    # Pure routing and lifecycle projection fixture, no WordPress or live operations.
    "wp-content/plugins/mad4b-site-control-plane/tests/native-update-routing-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/acceptance-target-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/context-write-mount-runtime.php",
    "tests/test_are_destination_taxonomy_query_fix.php",
    "tests/runtime/site-environment-safety.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/adapter-runtime-contract-drift-fixtures.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/full-content-ability-inventory-parity.php",
    # Exact source-reviewed PHP CLI contracts with isolated WordPress stubs
    # and negative site/provider grant checks. These scripts are not PHPUnit
    # suites. No real WordPress, external API, owner approval or site write.
    # Every path is exhaustively bounded below; arbitrary PHP still denied.
    "wp-content/plugins/mad4b-site-control-plane/tests/chatgpt-file-transfer-permission-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/dynamic-company-environment-provider-parity-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/post-update-continuation-guards-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/tours-dev-live-source-skills-parity-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/optional-governance-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-grant-reviewed-inventory-runtime.php",
    # Three separately reviewed original source-only fixtures. The Operation
    # Registry uses a process-scoped /tmp catalog and negative mutation policy;
    # Presentation Evidence and Integrity use fake WP state, local temporary
    # files or in-memory DB and deny implicit visual/Elementor mutations.
    # No real WordPress install, provider network, owner approval or grants.
    "tests/operation-registry-native-policy-boundary-hermetic.php",
    "tests/presentation-browser-evidence-local-import-hermetic.php",
    "tests/presentation-integrity-jetengine-source-hermetic.php",
    # PR #1352 read-only diagnostic contracts use isolated stubs, temporary
    # local fixtures, fail-fast assertions and anchored PASS output only.
    "wp-content/plugins/mad4b-site-control-plane/tests/native-pr1352-perf-parity-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/native-pr1352-presentation-integrity-contract.php",
    # Real Adaptive Search provider enrollment runs only against first-party
    # in-memory fixture HTTP/WordPress stores; successful assertions precede
    # the terminal PASS and unsuccessful cases retain exit(1).
    "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-search-provider-enrollment-runtime.php",
    # Reviewed isolated fixtures: fake Site Profile lineage, fake-DB Drive
    # continuation, provider TTL with stub OAuth, and in-memory QA30 Admin.
    # No real site, provider HTTP, credentials, mutation or release authority.
    "wp-content/plugins/mad4b-site-control-plane/tests/brand-asset-source-binding-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/drive-scan-continuation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-session-ttl-partial-context.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/qa30-native-general-settings-rest-lifecycle.php",
    # Official MCP Adapter DTO test is allowed only with the exact pinned,
    # SHA256-checked packaged provider extracted into an isolated /tmp tree.
    # The real registered DTOs and negative schemas execute; no network/OAuth
    # or WordPress mutation. Unknown PHP remains denied.
    "wp-content/plugins/mad4b-site-control-plane/tests/mcp-official-required-preflight-runtime.php",
    # Exact no-WordPress Brand Quality/issue-ledger closure fixture. It uses
    # synthetic WP functions and a positive fail-on-assertion PASS marker;
    # no DB, publish, email or authorization. Unknown PHP stays denied.
    "tests/brand-quality-readiness-coverage-hermetic.php",
    # The exact first-party media-rights fixture uses a temporary image
    # placeholder, hermetic WordPress stubs and fail-on-assertion checks.
    # It cannot grant a license, publish, perform network access, or write a
    # live site; unknown PHP files still require the trusted PHPUnit runner.
    "tests/media-rights/media-rights-source-convergence-hermetic.php",
    # Original Catalog Intent read-only source planner, deterministic fake
    # WordPress abilities and invalid URLs. No crawl, content creation, write,
    # network, or signed owner admission; unknown PHP paths remain blocked.
    "tests/catalog-intent-source-relevance-hermetic.php",
    # Isolated signed Central source+Company rollout fixture uses an ephemeral
    # RSA key and an .invalid origin; executes assertions with zero live grants.
    "tests/central-company-release-signed-readonly-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/first-party-release-evidence-inspection.php",
    # Original ChatbotX 11-read/3-write source registration and negative
    # mutation checks, using only in-memory fake WordPress / no network.
    "tests/chatbotx-native-adapter-surface-hermetic.php",
    # Original site source pages and stubbed receipt denial tests only.
    # No cryptographic verification, live grant, network or site mutation.
    "tests/company-code-cryptographic-pages-hermetic.php",
    # Exact no-network company settings REST permission fixture with
    # bounded positive and denial assertions; unknown PHP remains blocked.
    "tests/company-communication-policy-rest-hermetic.php",
    # Exact original Company Master Admin actor/tenant REST contract fixture.
    # No user creation or role migration; production/staging denial asserted.
    "tests/company-master-native-rest-gates-hermetic.php",
    # Exact fake-DB tenant policy-only CAS, independent-owner reviewer and
    # transaction rollback fixture. External site/provider writes stay zero.
    "tests/company-migration-decisions-transaction-hermetic.php",
    # Exact original company Skill Set fixture; real policy JSON loaded into
    # a temporary local Skill Registry. No network/provider execution or
    # authority mutation; acceptance remains explicitly untested.
    "tests/company-reconcile-skill-set-no-executor-hermetic.php",
    # Exact, in-memory WP-CLI read/inventory with scheduled intent/commit
    # audit and negative Host/no-SQL execution; no real WordPress mutation.
    # Original read-only Company Release and FAORE staging inspection;
    # synthetic WordPress stubs reject grant, deployment, options and broker
    # mutations. Exact source test only; no live Original313 authority.
    "tests/native-release-and-staging-canary-denial-hermetic.php",
    # Reviewed native Search Console site-only OAuth/retained-observation
    # fixture: in-memory provider/WP stubs; no HTTP, real grants or writes.
    "tests/native-search-console-site-scope-php74-hermetic.php",
    # Audited no-WordPress source fixtures: deny incomplete Brand owner proof,
    # ensure Selected HEAD remains non-authorizing, provider OAuth health
    # plans do not grant refresh, and Search Provider budget/rights denials.
    "wp-content/plugins/mad4b-site-control-plane/tests/brand-context-owner-evidence-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/control-plane-test-router-source-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-connection-center-runtime.php",
    "tests/search-provider-autoprovision-runtime-denials-hermetic.php",
    # Three exact source-audited negative fixtures: admin-only CWV REST,
    # readonly Provider field/locale metadata and synthetic bounded Cron.
    # No real WordPress DB, provider HTTP or license/grant mutations.
    "tests/readiness-core-web-vitals-rest-cron-hermetic.php",
    "tests/provider-field-intelligence-site-readonly-php74-hermetic.php",
    "tests/readiness-native-cron-ownership-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/portable-readonly-cross-tenant-runtime.php",
    # Exact independently inspected offline WordPress source fixtures: native
    # Server catalog isolation, Origin research evidence-only stubs, and
    # Firecrawl route/SSRF denials. No live provider HTTP, site writes, grants
    # or credential lookup. Each asserts denials before canonical terminal PASS.
    "tests/servers-native-core-catalog-hermetic.php",
    "tests/origin-external-research-source-bound-hermetic.php",
    "tests/unified-provider-routing-native-safety-hermetic.php",
    # Source-only Skills Cron dedupe, in-memory WP scheduler and denied
    # nonenrolled/mismatched origin before any Skill filesystem or DB writes.
    "tests/native-skills-seeder-enrollment-cron-hermetic.php",
    # Tour Highlights Elementor/JetEngine/WPML source behavior uses only
    # in-memory WP metadata/terms and .invalid URLs; denied publishing and
    # cross-locale writes are asserted. No site/database mutations.
    "tests/native-tour-highlights/acceptance.php",
    "tests/native-cli-context-and-company-inventory-hermetic.php",
    # Exact hermetic source-only Company/ContentJob/Media Rights regressions:
    # fake FluentBoards, in-memory WP users/roles/CAS and role transactions,
    # synthetic provider callbacks and local image/path stubs. No network,
    # WP/DB/Commerce writes, live tenant operations or release grants.
    # Real external provider calls are replaced by source-owned denial stubs.
    "tests/company-task-handoff-native-cas-hermetic.php",
    "tests/company-tenant-migration-rollback-hermetic.php",
    "tests/company-user-native-lifecycle-hermetic.php",
    "tests/content-completeness-original-hermetic.php",
    "tests/content-job-groups-admission-original-hermetic.php",
    "tests/content-job-register-native-hermetic.php",
    "tests/content-job-structural-qa-admission-original-hermetic.php",
    "tests/content-media-local-missing-rights-original-hermetic.php",
    "tests/content-media-rights-guard-original-hermetic.php",
    # Twenty exact reviewed, standalone source-owned denial fixtures for
    # identity, granted scopes, tenant vault, Developer/DFSB, Site Profile,
    # native Elementor, Firecrawl provider and frontend sampling boundaries.
    # All source tests use fake WP providers/HTTP, no real network/DB/site
    # execution, persistent grant, publish or protected environment mutation.
    "tests/converged-grant-eligibility-hermetic.php",
    "tests/core-ai-governance-usage-and-admission-hermetic.php",
    "tests/core-connector-vault-original-hermetic.php",
    "tests/delegation-owner-original-hermetic.php",
    "tests/developer-policy-v2-original-hermetic.php",
    "tests/developer-workspace-admission-original-hermetic.php",
    "tests/dfsb-environment-policy-original-hermetic.php",
    "tests/dfsb-read-adapter-original-hermetic.php",
    "tests/drive-scan-cron-original-hermetic.php",
    "tests/dynamic-provider-manifest-original-hermetic.php",
    "tests/elementor-native-mcp-awareness-original-hermetic.php",
    "tests/execution-authority-identity-native-hermetic.php",
    "tests/fcp-local-observability-site-bound-hermetic.php",
    "tests/firecrawl-page-store-original-hermetic.php",
    "tests/firecrawl-provider-php74-crawl-and-host-scope-hermetic.php",
    "tests/firecrawl-research-adapter-provider-presence-hermetic.php",
    "tests/frontend-impact-same-origin-budget-hermetic.php",
    "tests/geo-quality-original-hermetic.php",
    "tests/global-runtime-lifecycle-original-hermetic.php",
    "tests/guided-continuation-write-surface-denial-hermetic.php",
    # Exact source-only Host Bridge Ed25519 readback, JetEngine, LiteSpeed,
    # local brand, locale and MCP scope tests. Host Bridge cleanup uses native
    # bounded temporary directory recursion, never any shell executor.
    "tests/host-node-inventory-signed-readback-hermetic.php",
    "tests/hub-jetengine-consumer-fence-original-hermetic.php",
    "tests/litespeed-adapter-original-hermetic.php",
    "tests/local-brand-draft-adapter-original-hermetic.php",
    "tests/locale-experience-alerts-owned-observations-hermetic.php",
    "tests/mcp-adapter-dynamic-integrity-original-hermetic.php",
    "tests/mcp-protocol-scope-original-hermetic.php",
    "tests/mcp-provider-matrix-readonly-inheritance-hermetic.php",
    # Canonical Inspector + Server evidence on synthetic WordPress Ability;
    # owner scopes and grant checks are not mocked as approved live writes.
    "tests/server-descriptor-canonical-multilane-hermetic.php",
    # Exact source-owned no-WordPress capability lane fixture: 19 fail-on-
    # assertion positive and negative checks, no database/network/real grants.
    # The full foreign-class recovery remains a separate actual WP CI job.
    "wp-content/plugins/mad4b-site-control-plane/tests/server-capability-lane-isolation.php",
    "tests/remote-execution/chatgpt-optional-catalog-smoke.php",
    "tests/remote-execution/developer-preparation-bridge-smoke.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/mcp-catalog-adaptive-budget.php",
    # QA31 exact hermetic PHP fixtures; arbitrary PHP execution remains blocked.
    "wp-content/plugins/mad4b-site-control-plane/tests/live-write-provider-snapshot-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/native-plugin-management-menu-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-interaction-broker/contract-test.php",
    # Exact, hermetic PHP scripts; never promote arbitrary runtime PHP to CLI.
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-domain-executors-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-native-owner-receipts-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-only-local-early-auth-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-grant-mode-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-model-routing-worker-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-review-worker-guard-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-review-crossenv-scope-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-review-credential-expiry-hermetic.php",
    # Exact signed-market and source-bootstrap fixtures execute without WordPress.
    # Review-bound paths only; unlisted PHP still requires PHPUnit.
    # Isolated WCML actor preference fixture; no real account, DB or network.
    "tests/native-wcml-preference-actor-hermetic.php",
    "tests/switchers/test-market-compatibility.php",
    "tests/switchers/test-market-context-boundaries.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/market-bootstrap-compatibility.php",
    # Exact no-network PHP fixture reviewed for external Skill source discovery only.
    "wp-content/plugins/mad4b-site-control-plane/tests/external-skill-sources-runtime.php",
    # CI-reviewed standalone Skill fixtures: exit-on-assertion-failure and
    # require a positive PASS marker. Authenticated WordPress smoke is excluded.
    "wp-content/plugins/mad4b-site-control-plane/tests/external-skill-source-provider-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/skill-task-abilities-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/skill-task-composition-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/egress-policy-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/market-source-read-abilities-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/market-source-calendar-cron-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/market-source-calendar-authority-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-setup-coverage-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/authority-setup-fields-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/background-authorization-verified-identity-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-policy-gate-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-queue-extension-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-workflow-inspect-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/context-pipeline-admission-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/oauth-preflight-denial-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/passwordless-mcp-identity-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/cross-plugin-lifecycle-admission-hermetic.php",
    # Exact original cross-plugin planning fixture: inert WP stubs, no live requests or grants.
    "wp-content/plugins/mad4b-site-control-plane/tests/cross-plugin-deployment-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/browser-operator-integrity-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/plugin-lifecycle-preflight-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/local-client-request-boundary-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/context-admin-integrity-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/google-revocation-boundary-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/oauth-resource-signature-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-admin-rest-permissions-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/media-inventory-authorization-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-source-repair-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-approval-ai-first/local-rest-fastpath-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/public-holiday-hermetic-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/application-password-agent-bridge-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-review-lifecycle-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-review-lifecycle-media-evidence-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/ai-review-lifecycle-history-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-connections-admin-read-hermetic.php",
    # First-party native LiteSpeed read / cache purge source evidence.
    "tests/litespeed-adapter-original-hermetic.php",
    # Original first-party Brand/Provider source receipts: no live mutation.
    "tests/context-provider-gateway-original-hermetic.php",
    # Exact original WordPress evidence-only source regression suites.
    "tests/external-media-ingest-original-hermetic.php",
    "tests/cli-readiness-original-hermetic.php",
    # Native source grant PLAN only: no REST owner promotion or grant mutation.
    "tests/agent-grant-plan-original-hermetic.php",
    # Original native pending-ticket gate, no creation of a real approval ticket.
    "tests/staging-write-planning-guard-original-hermetic.php",
    # Original MCP runtime, REST capability and native write preflight; no real grants.
    "tests/mcp-protocol-scope-original-hermetic.php",
    "tests/unified-gateway-permission-original-hermetic.php",
    "tests/authorization-preflight-original-hermetic.php",
    # Original nonmutating Developer/diagnostic gate and NHI Undo journal fixtures.
    "tests/developer-authority-access-original-hermetic.php",
    "tests/mcp-request-scope-original-hermetic.php",
    # Original metadata-only catalog, DB preflight, and zero-touch plugin/skill cases.
    "tests/artifacts-original-hermetic.php",
    "tests/research-intelligence-original-hermetic.php",
    "tests/remote-operation-catalog-original-hermetic.php",
    "tests/plugin-bootstrap-original-hermetic.php",
    "tests/skill-provider-source-original-hermetic.php",
    # Native P1 scheduler and review routing admission (no live Google or agent approval).
    "tests/drive-scan-cron-original-hermetic.php",
    "tests/brand-review-routing-original-hermetic.php",
    # Original first-party P1 content/read-only storage and owner admission.
    "tests/firecrawl-page-store-original-hermetic.php",
    "tests/readiness-workflow-options-original-hermetic.php",
    "tests/content-job-structural-qa-admission-original-hermetic.php",
    "tests/content-job-groups-admission-original-hermetic.php",
    "tests/content-relationship-owner-cert-original-hermetic.php",
    # Native first-party origin/relationship admission and exact central CWA source.
    "tests/origin-evidence-workflow-original-hermetic.php",
    "tests/content-relationship-writeback-admission-original-hermetic.php",
    "tests/central-write-acceptance-permission-original-hermetic.php",
    "tests/central-transport-write-source-hermetic.php",
    # First-party P1 visual/content/interaction original no-write admission suites.
    "tests/content-completeness-original-hermetic.php",
    "tests/content-relationship-graph-site-original-hermetic.php",
    "tests/visual-seo-strategy-original-hermetic.php",
    "tests/adaptive-interaction-ui-original-hermetic.php",
    "tests/content-relationship-media-owner-original-hermetic.php",
    "tests/contentjob-structural-cwa-original-hermetic.php",
    # First-party Content Readiness isolated Ledger, exact original PHP runtime.
    "wp-content/plugins/mad4b-site-control-plane/tests/content-readiness/isolated-contract.php",
    # Exact first-party no-write admin, source rights and QA evidence fixtures.
    "tests/admin-navigation-manifest-original-hermetic.php",
    "tests/admin-surfaces-authorization-original-hermetic.php",
    "tests/content-media-rights-guard-original-hermetic.php",
    # First-party CCT public-credit postcommit only: no external WordPress state.
    "tests/media-rights-cct-after-commit-original-hermetic.php",
    # Original local WordPress image rights remain unknown, not fabricated.
    "tests/content-media-local-missing-rights-original-hermetic.php",
    "tests/developer-workspace-admission-original-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/content-intelligence-pipeline-contract.php",

    # Original Scheduler and Queue behavior plus Skill Registry exact enrollment.
    "wp-content/plugins/mad4b-site-control-plane/tests/scheduler-admission-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/scheduler-backlog-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/remote-work-queue-cancellation-runtime.php",
    "tests/skill-registry-enrollment-original-hermetic.php",






    "wp-content/plugins/mad4b-site-control-plane/tests/undo-intent-fault-injection.php",


    # Hermetic native provider/add-on source fixture.
    "wp-content/plugins/mad4b-site-control-plane/tests/wordpress-addon-execution-guard-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-obstacle-resolution-runtime.php",

    "wp-content/plugins/mad4b-site-control-plane/tests/provider-compatibility-engine-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-first-party-context-artifact-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/context-ai-agent-review-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/generation-snapshot-exception-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/no-input-read-ability-schema-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/operator-doctor-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/oauth-secondary-diagnostic-exception-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/staging-mcp-skills-recertify-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/developer-external-backend-discovery-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/developer-runner-lifecycle-fetch-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-backend-registry-contract.php",
    # Original OAuth subject remapping regression with fake site/client, no token validation or live grant.
    "wp-content/plugins/mad4b-site-control-plane/tests/oauth-multi-user-tenant-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-backend-deactivation-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-runner-bridge-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/performance-differential-diagnostic-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/mcp-origin-error-preservation-runtime.php",
    "tests/remote-execution/operator-grants-convergence-smoke.php",
    "tests/remote-execution/operator-grant-rollout-smoke.php",
    "tests/remote-execution/operator-bridge-admission.php",
    "tests/remote-execution/operator-operation-policy-smoke.php",
    "tests/remote-execution/operator-oauth-session-smoke.php",
    "tests/remote-execution/operator-runner-profile-smoke.php",
    # QA32B: hermetic site-private RBAC fixtures with exit-on-failure assertions,
    # positive PASS marker and no WordPress, network, filesystem writes or secrets.
    "wp-content/plugins/mad4b-site-control-plane/tests/private-operations-behavioral-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/private-operations-isolated-php-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/self-update-selected-head-release-trust-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/staging-source-selector-runtime.php",
    "tests/remote-execution/unified-operator-session-policy-smoke.php",
    # Original authority lifecycle code, fake PHP memory only. Exact reviewed
    # host-CAS fixtures: never permit arbitrary PHP CLI execution via wildcard.
    "tests/authority-auto-reconcile-host-hermetic.php",
    "tests/agent-registry-exact-revoke-cas-hermetic.php",
    # Original host actor and owner review inbox, no runtime site writes.
    "tests/execution-authority-identity-native-hermetic.php",
    "tests/authority-review-inbox-native-hermetic.php",
    # Original source-bound registry write preflight, PHP 7.4/8.5 tested.
    "tests/remote-execution/governed-write-admission-smoke.php",
    # Native signed Brand Draft Context receipt and quality preflight test;
    # no WordPress, network, or Production write in this exact fixture.
    "wp-content/plugins/mad4b-site-control-plane/tests/context-preflight-runtime.php",
    # Review-bound original host, MCP registration and runtime guards.
    # No network, site mutation or arbitrary CLI PHP file is accepted.
    "tests/servers-original-native-transport-hermetic.php",
    # Three first-party native read-only service contracts; hermetic fake
    # WordPress and temporary isolated plugin filesystem, no site writes.
    "tests/original-native-service-trust-hermetic.php",
    # Explicit original remote readback and content QA review tests.
    "tests/original-queue-and-review-modes-native.php",
    "tests/original-research-tour-workflow-native.php",
    "tests/global-runtime-lifecycle-original-hermetic.php",
    "tests/mutation-principal-first-party-hermetic.php",
    "tests/developer-policy-v2-original-hermetic.php",
    "tests/core-connector-vault-original-hermetic.php",
    "tests/dfsb-environment-policy-original-hermetic.php",
    "tests/mcp-adapter-dynamic-integrity-original-hermetic.php",
    "tests/source-lifecycle-original-hermetic.php",
    "tests/site-lifecycle-rest-original-hermetic.php",
    "tests/staging-context-fixtures-original-hermetic.php",
    "tests/staging-brand-trial-original-hermetic.php",
    "tests/staging-fixture-drafts-original-hermetic.php",
    "tests/readiness-draft-only-original-hermetic.php",
    "tests/readiness-scopes-events-original-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/readiness-menu-source-convergence.php",
    # Exact non-authorizing first-party provider/owner fixtures, no live WordPress.
    "tests/company-cloudflare-admission-original-hermetic.php",
    "tests/company-email-routing-original-hermetic.php",
    # Exact offline presentation fixtures: in-memory provider stubs only.
    "wp-content/plugins/mad4b-site-control-plane/tests/language-authority-contract.php",
    "tests/presentation-native-render-binding-hermetic.php",
    "tests/browser-context-coverage-hermetic.php",
    "tests/presentation-behavior-plan-hermetic.php",
    "tests/presentation-native-adapters-hermetic.php",
    "tests/presentation-native-query-consumers-hermetic.php",
    "tests/presentation-runtime-behavior-hermetic.php",
    "tests/presentation-current-document-hermetic.php",
    "tests/presentation-component-observation-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/elementor-cross-site-reconciliation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/elementor-native-settings-comparison-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/elementor-native-template-parity-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/elementor-native-plain-projection-hermetic.php",
    "tests/ai-task-routing-original-hermetic.php",
    "tests/delegation-owner-original-hermetic.php",
    # Exact original MCP transport and provider discovery read-only assertions.
    "tests/transport-context-permission-original-hermetic.php",
    "tests/provider-mcp-path-original-hermetic.php",

    "tests/content-relationship-terms-original-hermetic.php",
    # Newly reviewed first-party read-only Elementor, geo and migration fixtures.
    "tests/elementor-native-mcp-awareness-original-hermetic.php",
    "tests/geo-quality-original-hermetic.php",
    "tests/migration-decision-catalog-original-hermetic.php",
    "tests/hub-jetengine-consumer-fence-original-hermetic.php",
    # Native first-party source tests for vetted and dormant adapters only.
    "tests/local-brand-draft-adapter-original-hermetic.php",
    "tests/dfsb-read-adapter-original-hermetic.php",
    "tests/operator-runner-profile-original-hermetic.php",
    "tests/capability-dependency-planner-original-hermetic.php",
    "tests/switcher-sources-original-hermetic.php",
    # Exact original read-only source/CAS/transaction regression fixtures.
    "tests/operational-integrity-original-hermetic.php",
    "tests/dynamic-provider-manifest-original-hermetic.php",
    "tests/plugin-transaction-plan-original-hermetic.php",






    "tests/adaptive-asset-bridge-original-hermetic.php",

    "tests/staging-grant-agent-proof-native.php",
    "tests/server-registration-descriptor-boundary-hermetic.php",
    "tests/staging-write-delegated-identity-native-hermetic.php",
    "tests/staging-write-host-candidate-native-hermetic.php",
    "tests/runtime-convergence-owner-gate-native-hermetic.php",
    "tests/staging-host-candidate-gate-native-hermetic.php",
    "tests/native-capability-registry-adapter-first-party.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/deployment-binding-native-runtime.php",


    # Reviewed isolated rc129 safety fixture: exact archive/signature denials,
    # fake WordPress types, no network/database/Production side effect.
    # Executed with real PASS assertions; not generic PHP admission.
    "wp-content/plugins/mad4b-site-control-plane/tests/live-safety-rc129-reconciliation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/public-document-kernel-live-parity-runtime.php",
    # Exact source-owned Approval / Host / Readiness / Provider fixtures.
    # They define their own bounded WP stubs and perform no real DB, site,
    # provider or Host mutations. Every test asserts denial and a PASS marker.
    "wp-content/plugins/mad4b-site-control-plane/tests/approval-handoff-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/approval-plan-route-preflight-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/approval-decision-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/approval-decision-admin-post-lifecycle-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/approval-ticket-replay-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/original305-host-review-denial-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/readiness-event-observation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-behavioral-recertification-runtime.php",
    # Exact original Authority/Enrollment/Remediation read and request fixtures.
    # These are bounded native PHP stubs; the only simulated local state write
    # is an idempotent, exact Staging request option; no host call is executed.
    "wp-content/plugins/mad4b-site-control-plane/tests/authority-mode-review.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/central-bootstrap-request-local-state.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/operational-remediation-control-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/enrollment-request-permission-runtime.php",
    # Pure original Resource identity/normalization projections. Synthetic
    # snapshots only; no WordPress bootstrap, JetEngine provider, DB or writes.
    "wp-content/plugins/mad4b-site-control-plane/tests/resource-identity-projection-hermetic.php",
    # Pure cache/query event, source-resolution, dependency and qualification
    # contracts. Uses synthetic native definitions only; no hooks, DB or cache writes.
    "wp-content/plugins/mad4b-site-control-plane/tests/cache-query-contracts-hermetic.php",
    # Pure Resource Registry/Dependencies projections and graph algorithms.
    # No JetEngine provider, WordPress bootstrap, DB connection or write calls.
    "wp-content/plugins/mad4b-site-control-plane/tests/resource-registry-projection-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/resource-dependency-order-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/resource-dependency-candidate-match-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/resource-dependency-native-capture-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/dynamic-expression-intelligence-hermetic.php",
    # Request-local authorization evidence and passive JetEngine provider
    # observation traits. Synthetic context only; no real provider or DB access.
    "wp-content/plugins/mad4b-site-control-plane/tests/authorization-callback-observation-hermetic.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/resource-provider-observation-hermetic.php",
    # Real original Site Profile/enrollment source, using isolated in-memory options.
    "wp-content/plugins/mad4b-site-control-plane/tests/site-profile-feature-reenrollment-runtime.php",
    # Original Owner Intent lifecycle with fake WP state and synthetic signer;
    # no live Owner grant, signature, remote call or Production attestation.
    "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-owner-intent-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/live-acceptance-observer-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/standalone-build-control-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-agent-connection-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-dispatch-admission-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-adapter-bootstrap-runtime.php",
    # Recovered local standalone cases verified against their current source owners.
    "wp-content/plugins/mad4b-site-control-plane/tests/deferred-admin-reports-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/content-experience-recipe-scope-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/content-experience-media-validation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/wp-cli-readonly-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/skills-list-pagination-runtime.php",
    # Exact-source service regressions; PHP 8.3/8.5 PASS in network-disabled containers.
    # These use bounded stubs/in-memory state only; no shell, network or live DB.
    "tests/company-executor-time-cas-offline.php",
    "tests/content-media-publication-effect-original-hermetic.php",
    "tests/content-media-target-binding-original-hermetic.php",
    "tests/gateway-singular-preparation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/acceptance-core-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-runtime-convergence-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/maintainability-domain-service-runtime.php",
    # Isolated in-memory SLO/maintenance and pure recovery projection fixtures.
    "wp-content/plugins/mad4b-site-control-plane/tests/g8-automation-slo-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-maintenance-lease-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/recovery-lifecycle-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-recovery-workspace-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/browser-acceptance-core-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/capability-atlas-contract.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/catalog-transport-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/chatgpt-auto-binding-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/cross-provider-remediation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/database-resource-scope-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/database-transaction-guard-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/dynamic-content-pipeline-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/external-snapshot-finalizer-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/g7-native-receipt-baseline-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/g7-ownership-reconciliation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/gateway-singular-preparation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/live-acceptance-reconciler-runtime.php",
    # Exact isolated Control Plane fixtures: in-memory WP stubs, no live runtime or privileged executor.
    "wp-content/plugins/mad4b-site-control-plane/tests/agent-binding-recovery-diagnostics-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/delegated-provision-environment-policy-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/delegated-provision-lifecycle-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/local-source-cached-status-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/official-release-default-route-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/plugin-package-self-update-route-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/first-party-package-registry-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/self-update-pointer-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/self-update-source-plan-policy-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/skill-capability-diagnostic-projection-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-agent-connection-user-routing-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/local-git-package-route-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/native-principal-gateway-route-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/package-route-resolver-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/production-promotion-attestation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/progressive-requirements-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/progressive-rest-resource-facets-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/projection-registration-lifecycle.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-shared-meta-read-parity-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/replay-policy-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/resource-custom-meta-owner-binding-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-g1-evidence-graph.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/schema-diagnostic-binding-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/site-profile-general-distribution-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/staging-selected-head-execution-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-capability-pagination-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-capability-sources-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-release-discovery-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-resource-discovery-runtime.php",
))



def ensure(ok, message):
    if not ok:
        raise ValueError(message)


# Only these two reviewed, self-contained Node vm/DOM source fixtures may
# execute as JS. No arbitrary scripts, browser network or WordPress admin.
STANDALONE_JS_REGRESSIONS = frozenset((
    "tests/journey-asset-bootstrap-runtime.js",
    "tests/operational-remediation-tabs-runtime.js",
))


# Genuine disposable WordPress tests, not bare PHP or forged PHPUnit results.
# These exact fixtures read source-registered Abilities and fail if assertions fail.
WORDPRESS_RUNTIME_REGRESSIONS = frozenset((
    # Native connection diagnostics require real disposable WordPress and MCP init.
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-connection-readiness-smoke.php",
    # Full admin-page rendering requires the disposable WP installation and
    # an authenticated CI administrator; it must never run as standalone PHP.
    "wp-content/plugins/mad4b-site-control-plane/tests/admin-pages-wordpress.php",
    "tests/test_brand_integrity_lifecycle_runtime.php",
    "tests/test_brand_integrity_runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-firecrawl-unready-write-mount.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/runtime-local-oauth-chatgpt-http-smoke.php",
))
# JetEngine real-engine fixtures are paired PHP payloads and reviewed shell
# launchers. Never run a PHP payload directly: it requires a disposable WP
# tree, a network-disabled Docker PHP image and a fresh MariaDB socket.
JETENGINE_EXECUTOR_PAIRS = {
    "glossary-store": "glossary-store",
    "jetengine-definition": "jetengine-definition",
    "jetengine-settings": "jetengine-settings",
    "listing": "listing",
    "query": "query",
    "smart-filter": "smart-filter",
}
JE_TEST_ROOT = "wp-content/plugins/mad4b-site-control-plane/tests/"
JE_PAIRED_TESTS = {
    name: (JE_TEST_ROOT + "run-" + stem + "-executor-fixture.sh")
    for stem in JETENGINE_EXECUTOR_PAIRS
    for name in (JE_TEST_ROOT + stem + "-executor-fixture.php",
                 JE_TEST_ROOT + "run-" + stem + "-executor-fixture.sh")
}

WP_CLI_PHAR = "/tmp/wp-cli.phar"
WP_SANDBOX = "/tmp/mad4b-readiness-wordpress"


def trusted_wordpress_readback(test, stdout):
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/runtime-connection-readiness-smoke.php":
        return isinstance(stdout, str) and stdout.strip() == "mad4b.site-control-plane.runtime-connection-readiness.v7: PASS"
    # This one authenticated smoke has a review-bound PASS envelope, not bare JSON.
    # Evaluate it before the generic JSON decoder; preserve every field/denial gate.
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/runtime-local-oauth-chatgpt-http-smoke.php":
        prefix = "mad4b.site-control-plane.runtime-local-oauth-chatgpt-http.v7: PASS "
        if not isinstance(stdout, str) or not stdout.startswith(prefix):
            return False
        try:
            result = json.loads(stdout[len(prefix):].strip())
        except (ValueError, TypeError):
            return False
        expected = (
            "session_established", "bearer_identity_verified", "prior_site_uuid_aliases_denied",
            "registration_bearer_invariant", "preauth_internal_primitives_hidden",
            "read_bearer_step_up_hidden", "read_bearer_step_up_denied",
            "step_up_bearer_scope_verified", "step_up_bearer_projection_visible",
            "foreign_step_up_client_hidden", "foreign_step_up_client_denied",
            "false_exact_identity_fail_closed", "browser_read_dispatch_verified",
        )
        return (isinstance(result, dict) and all(result.get(k) is True for k in expected)
                and isinstance(result.get("tool_count"), int) and result["tool_count"] > 0
                and result.get("http_filter_calls") == 0
                and result.get("unpreempted_http_calls") == 0)
    try:
        payload = json.loads(stdout.strip())
    except (ValueError, TypeError):
        return False
    if not isinstance(payload, dict):
        return False
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/admin-pages-wordpress.php":
        # A disposable WP administrator must render actual pages and assert
        # denial paths; never treat a bare status or empty census as success.
        return (payload.get("contract") == "mad4b.admin-pages-disposable-evidence.v1"
                and payload.get("status") == "PASS"
                and isinstance(payload.get("page_count"), int) and payload["page_count"] > 0
                and isinstance(payload.get("renders"), int) and payload["renders"] > 0
                and isinstance(payload.get("assertions"), int) and payload["assertions"] > 0
                and payload.get("outbound_requests") == 0
                and payload.get("evidence_class") == "disposable_wordpress"
                and payload.get("live_browser_acceptance") is False
                and isinstance(payload.get("control_census"), dict)
                and len(payload["control_census"]) > 0
                and payload.get("control_census_coverage") == "rendered_disposable_html_only"
                and payload.get("per_control_js_interaction_verified") is False
                and payload.get("authorizing") is False)
    if test == "tests/test_brand_integrity_lifecycle_runtime.php":
        return (payload.get("contract") == "mad4b.brand-integrity.lifecycle-qa.v1"
                and isinstance(payload.get("tests"), int) and payload["tests"] >= 20
                and payload.get("passed") == payload["tests"]
                and payload.get("failures") == [] and isinstance(payload.get("actual_post_id"), int)
                and payload["actual_post_id"] > 0)
    if test == "tests/test_brand_integrity_runtime.php":
        return (payload.get("contract") == "mad4b.brand-integrity.runtime-test.v1"
                and isinstance(payload.get("total"), int) and payload["total"] >= 20
                and payload.get("passed") == payload["total"]
                and payload.get("failures") == [])
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/runtime-firecrawl-unready-write-mount.php":
        available = payload.get("adapter_available")
        mounted = payload.get("write_mounted")
        return (payload.get("contract") == "mad4b.firecrawl-native-unready-mount-regression.v1"
                and payload.get("ability_registered") is True
                and payload.get("authorizing") is False
                and payload.get("mutation_performed") is False
                and payload.get("external_provider_called") is False
                and isinstance(available, bool) and isinstance(mounted, bool)
                and payload.get("state") == ("ELIGIBILITY_PRESENT_NOT_EXECUTED"
                                             if available else "DORMANT_WRITE_NOT_MOUNTED")
                and (available or not mounted))
    return False


# Exact reviewed fixtures requiring native PHP assertions and source-owned receipts.
ASSERTION_REQUIRED_PHP_REGRESSIONS = frozenset((
    'tests/firecrawl-control-plane-bridge-test.php',
    'tests/firecrawl-provider-routing-test.php',
    'tests/firecrawl-research-workflow-test.php',
    'wp-content/plugins/mad4b-site-control-plane/tests/runtime-release-set-admin-preflight-runtime.php',
))

EXACT_STANDALONE_RECEIPTS = {
    "wp-content/plugins/mad4b-site-control-plane/tests/admin-suite-nav-runtime.php": ("OK: admin-suite-nav-runtime passed (5 suites, 58 active-state renders)",),
    "wp-content/plugins/mad4b-site-control-plane/tests/tour-card-integrity-hermetic.php": ("TOUR_CARD_INTEGRITY_HERMETIC_OK",),
    "tests/mad4b-critical-plugin-health-guard-hermetic.php": ("PASS: mad4b-critical-plugin-health-guard-hermetic (4/4 assertions passed)",),
    "wp-content/plugins/mad4b-site-control-plane/tests/first-party-package-registry-runtime.php": ("FIRST_PARTY_PACKAGE_ONLY_REGISTRY: PASS",),
    "wp-content/plugins/mad4b-site-control-plane/tests/cross-plugin-deployment-runtime.php": ("CROSS_PLUGIN_DEPLOYMENT: PASS",),
    'tests/test-native-query-batch-preview.php': ("PASS two control candidate", "PASS local policy preserved", "PASS no mutation or authority", "PASS public digest only", "PASS duplicate rejected", "PASS unregistered rejected", "PASS stale definition rejected", "PASS stale schema rejected", "PASS complex value rejected", "PASS permission preserved", "PASS batch read catalog", "PASS private nonauthorizing registration", "PASS dynamic strict input schema", "PASS registered callback digest only", "PASS dynamic batch exceeds former cap", "PASS one schema discovery with final readback", "PASS batch readback drift rejected", "PASS registered callback denies nonadmin"),
    'tests/native-wcml-preference-actor-hermetic.php': (
        'PASS anonymous session only',
        'PASS display only clears incompatible commercial selection',
        'PASS only current actor preference written',
        'PASS reject ar/USD/en-us', 'PASS reject ar/USD/ar-eg',
        'PASS reject zz/USD/', 'PASS reject ar/BAD/',
        'PASS rejected inputs do not mutate actor or session',
        'PASS independent session cannot inherit previous selection',
        'PASS second actor remains isolated',
    ),
    'wp-content/plugins/mad4b-site-control-plane/tests/native-frontend-performance-probe-runtime.php': ('NATIVE_FRONTEND_PERFORMANCE_PROBE_PASS',),
    "wp-content/plugins/mad4b-site-control-plane/tests/oauth-subject-readiness-continuity-runtime.php": ("OAuth subject readiness continuity: 57 cases PASS",),
    'wp-content/plugins/mad4b-site-control-plane/tests/native-update-routing-runtime.php': ('NATIVE_UPDATE_ROUTING_PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/acceptance-target-runtime.php': ('acceptance target runtime smoke: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/context-write-mount-runtime.php': ('mad4b.site-control-plane.context-write-mount.runtime.v6: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/portable-readonly-cross-tenant-runtime.php': ('mad4b.portable-readonly.cross-tenant.foreign: PASS',),
    'tests/mad4b-native-option-field-type-hermetic.php': ('PASS 22 typed option field, dependency and visibility cases',),
    'tests/mad4b-destination-route-normalization-hermetic.php': (
        'PASS decoded Arabic', 'PASS encoded Arabic', 'PASS mixed encoding',
        'PASS valid suffix', 'PASS wrong parent', 'PASS encoded slash',
        'PASS encoded dot segment', 'PASS English', 'PASS shared slug Arabic',
        'PASS shared slug English', 'PASS wrong shared language path',
    ),
    'wp-content/plugins/mad4b-site-control-plane/tests/staging-write-grant-plan-read-lane-runtime.php': (
        'PASS: grant reconciliation planning stays on original read lane; no grant mutation',
        'PASS: 9 continuity partition assertions; no new write authorization',
        'PASS both original grant inventories: bulk parity, fresh observation, fallback and fail-closed checks',
    ),
    'wp-content/plugins/mad4b-site-control-plane/tests/connector-resilience-runtime.php': ('mad4b.connector-resilience.runtime.v1: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/post-update-approved-grant-recovery-runtime.php': ('POST_UPDATE_APPROVED_GRANT_RECOVERY_RUNTIME: PASS (production, baseline, cron)', 'POST_UPDATE_RECOVERY_RECEIPT: PASS (16 cases)', 'POST_UPDATE_RECOVERY_NO_OP: PASS (3 cases)', 'POST_UPDATE_RECOVERY_EARLY_NO_OP: PASS (12 cases)', 'POST_UPDATE_RECOVERY_NO_PERMIT_OBSERVATION: PASS (11 cases)', 'POST_UPDATE_RECOVERY_RETAINED_PERMIT: PASS (14 cases)', 'POST_UPDATE_RECOVERY_MIXED_DRIFT: PASS (8 cases)', 'POST_UPDATE_DEFERRED_CONTINUITY: PASS (4 cases)'),
    'wp-content/plugins/mad4b-site-control-plane/tests/staging-write-owner-grant-local-preview-runtime.php': ('EXACT_ACTOR_OBSERVATION_STAGING_PRODUCTION_PASS', 'STAGING_WRITE_OWNER_GRANT_PREVIEW_RUNTIME_PASS'),
    'tests/skills-operations-source-hermetic.php': ('PASS diagnostic remains nonauthorizing malformed',),
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-candidate-binding-runtime.php': ('mad4b.governed-write-authority-candidate-binding.v2: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-inspection-lifecycle-hermetic.php': (
        'Authority inspection lifecycle: PASS (32 scheduling + 5 diagnostic cases)',
        'Authority continuity worklist: PASS',
    ),
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-review-retention-hermetic.php': ('Authority review retention and baseline scan isolation: PASS (9 cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/auto-reconcile-scenario-registry-runtime.php': ('Non-Staging no-work scenario guards: PASS (21 cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/browser-template-retirement-queue-runtime.php': ('browser-template-retirement-queue-runtime: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/cli-skill-init-order-runtime.php': ('PASS native provider initialization precedes existing Skill reconciliation order',),
    'wp-content/plugins/mad4b-site-control-plane/tests/delegated-boundary-revalidation-hermetic.php': ('PASS: 6 selected delegated boundary denial cases; no downstream effects',),
    'wp-content/plugins/mad4b-site-control-plane/tests/elementor-native-jetengine-listing-policy-hermetic.php': ('RESULT 18/18 PASS; NO WRITE ATTEMPTED',),
    'wp-content/plugins/mad4b-site-control-plane/tests/g8-cron-generation-guard.php': ('G8_CRON_GENERATION_GUARD: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/gateway-regression-runtime.php': ('PASS: two selected delegated dispatch denial cases',),
    'wp-content/plugins/mad4b-site-control-plane/tests/guided-runtime-convergence-runtime.php': ('Current Skill certification no-op: PASS (8 cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/capability-delta-observation-hermetic.php': ('PASS complete drift classification and no authority', 'PASS deterministic', 'PASS duplicate inventory', 'PASS incomplete retirement inventory', 'PASS incomplete live inventory', 'PASS ambiguous transition', 'PASS binding boundary', 'PASS unmounted capability', 'PASS canonical contract observation and ordering', 'PASS classification drift', 'PASS provider drift', 'PASS missing descriptor fails closed', 'PASS incomplete contract census', 'PASS cross environment isolation', 'PASS conflicting exact pairs', 'PASS contradictory grant evidence'),
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-bounded-transaction-hermetic.php': ('TOTAL=104 PASS; HERMETIC_IN_MEMORY_ONLY; NO_WORDPRESS_SITE_WRITE',),
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-journal-runtime-hermetic.php': ('TOTAL=39 PASS QUERY_PUBLIC_RECERTIFICATION_HERMETIC_NO_SITE_WRITE',),
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-native-term-resolver-hermetic.php': ('TOTAL=26 PASS HERMETIC_WPML_SQL_MODEL_NO_SITE_WRITE',),
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-native-update-executor-hermetic.php': ('TOTAL=18 PASS ISOLATED_BRIDGE_NO_WORDPRESS_MUTATION',),
    'wp-content/plugins/mad4b-site-control-plane/tests/jet-query-wpdb-storage-hermetic.php': ('TOTAL=69 PASS HERMETIC_FAKE_DB_NO_SITE_WRITE',),
    'wp-content/plugins/mad4b-site-control-plane/tests/native-plugin-management-zero-touch-runtime.php': ('PASS: one activation storage preparation and four failure propagation cases',),
    'wp-content/plugins/mad4b-site-control-plane/tests/production-native-principal-parity-runtime.php': ('{"state":"PASS","checks":78,"mode":"production_native_parity"}',),
    'wp-content/plugins/mad4b-site-control-plane/tests/query-intelligence-native-editor-lifecycle-hermetic.php': ('TOTAL=22 ALL_PASS HERMETIC_NO_WORDPRESS_WRITE',),
    'wp-content/plugins/mad4b-site-control-plane/tests/restore-epoch-runtime.php': ('mad4b.restore-authority-epoch.runtime.v1: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/runtime-restart-barrier-runtime.php': ('mad4b.runtime-restart-barrier.v1: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/runtime-transport-lifecycle-owner-hermetic.php': ('Transport lifecycle ownership: PASS (40 cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/schema-lifecycle-noop-runtime.php': ('Migration contract change: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/schema-lifecycle-single-owner-hermetic.php': ('Explicit completion continuity: PASS (4 checks)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/upgrade-authority-diagnostic-lanes-hermetic.php': ('Native WordPress diagnostic separation: PASS (13 cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/wpcli-passive-gate-contract.php': ('mad4b.wpcli-passive-gate.v1: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/write-authority-hotpath-projection-hermetic.php': ('Write authority hotpath projection isolation: PASS (24 cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/bootstrap-policy-projection-hermetic.php': ('Bootstrap policy projection: PASS (16 cases; observations 3 to 1)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/mcp-peer-uael-admin-contract-hermetic.php': ('UAEL administrative REST classification: PASS (unreviewed source + negative cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/mcp-peer-inventory-bounds-runtime.php': ('MCP peer inventory bounds runtime: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/write-authority-noop-binding-continuity-hermetic.php': ('Registry change preparation: PASS (20 cases)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/write-authority-snapshot-coherence-hermetic.php': ('Coherent authority snapshot: PASS (28 cases)', 'Live vs historical write inventory: PASS (16 cases)'),
    'tests/authorization-recovery-bounded-audit-hermetic.php': ('PASS bounded recovery evidence; 6 cases',),
    'wp-content/plugins/mad4b-site-control-plane/tests/ability-contract-inspector-runtime.php': ('PASS canonical Ability inspection: projection-independent descriptor, stable array/object ordering, object/list fidelity, finite floats and semantic drift detection', 'Native permission contract discovery: PASS'),
    'wp-content/plugins/mad4b-site-control-plane/tests/elementor-control-discovery-runtime.php': ('PASS structural target remains denied on existing write path', 'PASS native container is discoverable for read plan', 'PASS duplicate structural target denied', 'PASS FAQ native dynamic binding remains intact', 'PASS container native style controls discovered', 'PASS FAQ native accordion style controls discovered', 'PASS unknown element controls denied'),
    'wp-content/plugins/mad4b-site-control-plane/tests/elementor-runtime-trace-contract.php': ('elementor-runtime-trace-contract: PASS (nested lifecycle, ordering, bounded claims, URL privacy)',),
    'wp-content/plugins/mad4b-site-control-plane/tests/host-identity-live-runtime.php': ('PASS: 13 signed live Host identity, replay, cloning and denial checks',),
    'wp-content/plugins/mad4b-site-control-plane/tests/host-identity-socket-denial-runtime.php': ('PASS: configured Host socket denial with zero alternate-source fallback',),
    'wp-content/plugins/mad4b-site-control-plane/tests/object-cache-diagnostics-runtime.php': ('PASS native provider states, Memcache availability and staging-only ephemeral acceptance',),
    'wp-content/plugins/mad4b-site-control-plane/tests/source-convergence-content-role-runtime.php': ('SOURCE_CONVERGENCE_CONTENT_TYPE_ROLE: PASS',),
    'wp-content/plugins/mad4b-site-control-plane/tests/write-ability-grant-observation-runtime.php': ('write ability grant observation: PASS', 'unrelated grant coverage classification: PASS'),
    'tests/firecrawl-external-discovery-test.php': (
        'available PASS',
        'enrollment_available PASS',
        'registration_required PASS',
        'credential_issued PASS',
    ),
    'tests/presentation-native-index-cache-impact-hermetic.php': (
        'PRESENTATION_NATIVE_INDEX_FULL_SCOPE: PASS native global definitions, unaffected rows, source drift, stale plans, custom writers and unresolved metadata',
        'PRESENTATION_NATIVE_INDEX_READBACK: PASS exact row and numeric projection, stale source and duplicates',
        'PRESENTATION_NATIVE_INDEX_CACHE_IMPACT: PASS prior membership, verified readback gate, missing graph and dependency budgets',
        'PRESENTATION_NATIVE_INDEX_GRAPH_HANDOFF: PASS existing census, zero matches, incomplete coverage and bounded lookups',
    ),
    'tests/presentation-native-index-calculation-hermetic.php': (
        'PRESENTATION_NATIVE_INDEX_CALCULATION: PASS direct source scope, zero, drift, native hook, privacy and conservative qualification',
        'PRESENTATION_NATIVE_META_INDEX: PASS scalar, inclusive range, zero, overlap, drift, ambiguity, privacy and budgets',
        'PRESENTATION_NATIVE_META_REPRESENTATION: PASS decimal boundaries, flat serialized list/map, overlap, objects, privacy and qualified comparison',
        'PRESENTATION_NATIVE_COMPOSITE_INDEX: PASS disjoint sources, shared budgets, collisions, partial and mismatch preservation',
    ),
    'tests/presentation-native-index-filter-consumers-hermetic.php': (
        'PRESENTATION_NATIVE_INDEX_FILTER_CONSUMERS: PASS native controls, zero result, transitive typed cycle, dynamic, unresolved and budgets',
    ),
    'tests/presentation-native-index-fixture-executor-hermetic.php': (
        'PRESENTATION_NATIVE_INDEX_FULL_SCOPE: PASS native global definitions, unaffected rows, source drift, stale plans, custom writers and unresolved metadata',
        'PRESENTATION_NATIVE_INDEX_READBACK: PASS exact row and numeric projection, stale source and duplicates',
        'PRESENTATION_NATIVE_INDEX_CACHE_IMPACT: PASS prior membership, verified readback gate, missing graph and dependency budgets',
        'PRESENTATION_NATIVE_INDEX_FIXTURE_EXECUTION: PASS mocked native writer, transaction, stale plan, readback and fixture isolation',
    ),
    'tests/presentation-native-index-reconciliation-hermetic.php': (
        'PRESENTATION_NATIVE_INDEX_RECONCILIATION: PASS membership swaps, duplicates, source qualification, native table identity, budgets, revision and nonauthorizing plan',
        'PRESENTATION_NATIVE_INDEX_FULL_SCOPE: PASS native global definitions, unaffected rows, source drift, stale plans, custom writers and unresolved metadata',
        'PRESENTATION_NATIVE_INDEX_READBACK: PASS exact row and numeric projection, stale source and duplicates',
        'PRESENTATION_NATIVE_INDEX_CACHE_IMPACT: PASS prior membership, verified readback gate, missing graph and dependency budgets',
    ),
    'tests/presentation-native-policy-contracts-hermetic.php': (
        'NATIVE_POLICY_CONTRACTS: PASS builtins, extensibility, lane isolation, immutable lifecycle and wire compatibility',
    ),
    'tests/presentation-recheck-native-events-hermetic.php': (
        'PRESENTATION_INDEX_CACHE_WATCHDOG: PASS configurable policy, invalid defaults and missing schedule recovery',
        'PRESENTATION_DISPATCH_CURSOR: PASS exact route, scope, generation and revision CAS',
        'PRESENTATION_DISPATCH_LEASE: PASS active lease, exact receipt fence, expiry and release CAS',
        'PRESENTATION_DISPATCH_HEARTBEAT: PASS configurable policy, exact renewal, expiry, invalid token and generation',
    ),
    'tests/presentation-responsive-adapter-hermetic.php': (
        'PRESENTATION_RESPONSIVE_ADAPTER: PASS native ranges, authored switchers, boundary, comparison and stale context',
    ),
    'wp-content/plugins/mad4b-site-control-plane/tests/authority-registry-counts-hermetic.php': (
        'AUTHORITY_REGISTRY_COUNTS: PASS (6 cases; normal queries 4 to 1)',
    ),
    'wp-content/plugins/mad4b-site-control-plane/tests/live-truth-dynamic-subject-policy-runtime.php': (
        'LIVE_TRUTH_DYNAMIC_SUBJECT_POLICY: PASS (3 cases)',
        'LIVE_TRUTH_BULK_PROVIDER_OBSERVATION: PASS',
    ),
    'wp-content/plugins/mad4b-site-control-plane/tests/provider-version-neutral-read-runtime.php': (
        'ADAPTER_GENERATION_OBSERVATION_PASS 6',
        'PROVIDER_VERSION_NEUTRAL_READ_RUNTIME_PASS',
    ),
}


def command_for(test):
    path = (ROOT / test).resolve()
    ensure(path.is_relative_to(ROOT), "Test escapes checkout")
    ensure((test.startswith("tests/") or
            test.startswith("wp-content/plugins/mad4b-site-control-plane/tests/")) and
           ".." not in Path(test).parts and path.is_file(),
           "Untrusted or absent regression-test path " + test)
    if test in JE_PAIRED_TESTS:
        launcher = ROOT / JE_PAIRED_TESTS[test]
        ensure(not path.is_symlink() and launcher.is_file() and not launcher.is_symlink(),
               "Untrusted JetEngine fixture or launcher")
        source = os.environ.get("MAD4B_JETENGINE_FIXTURE_WORDPRESS_ROOT", "")
        ensure(source and Path(source).is_absolute(), "JetEngine isolated source root not configured")
        core = Path(source).resolve()
        ensure(core.is_dir() and (core / "wp-settings.php").is_file()
               and (core / "wp-admin").is_dir() and (core / "wp-includes").is_dir(),
               "JetEngine fixture WordPress core missing")
        for plugin in ("jet-engine",):
            ensure((core / "wp-content/plugins" / plugin).is_dir(),
                   "JetEngine isolated fixture plugin missing")
        if "smart-filter" in test:
            for plugin in ("jet-smart-filters", "jet-engine-items-number-filter"):
                ensure((core / "wp-content/plugins" / plugin).is_dir(),
                       "Smart Filter isolated fixture plugin missing")
        return ["bash", str(launcher), str(core)]
    if test in HOST_ROOT_HERMETIC_REGRESSIONS:
        ensure(not path.is_symlink(), "Privileged hermetic test symlink denied")
        if path.suffix == ".php":
            ensure(test in STANDALONE_PHP_REGRESSIONS,
                   "Unreviewed privileged PHP fixture denied")
            return ["/usr/bin/sudo", "-n", "--", "php", str(path)]
        ensure(test == "tests/authority-servers-original-review-suite.py"
               and path.suffix == ".py",
               "Unreviewed privileged Python suite denied")
        return ["/usr/bin/sudo", "-n", "--", sys.executable, str(path)]
    if path.suffix == ".py":
        return [sys.executable, str(path)]
    if path.suffix == ".php":
        if test in WORDPRESS_RUNTIME_REGRESSIONS:
            ensure(not path.is_symlink(), "WordPress runtime test symlink denied")
            command = ["php", WP_CLI_PHAR, "eval-file", str(path),
                       "--path=" + WP_SANDBOX, "--user=mad4b-ci-admin"]
            if test == "wp-content/plugins/mad4b-site-control-plane/tests/runtime-connection-readiness-smoke.php":
                # Same disposable runtime invocation as Connection Governance.
                command.append('--exec=define("MAD4B_SCP_MCP_CLI_REQUEST", true);')
            return command
        if test == "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-search-provider-enrollment-runtime.php":
            ensure(not path.is_symlink(), "Adaptive Search isolated test symlink denied")
            return ["php", str(path), "--readiness-pass"]
        if test == "wp-content/plugins/mad4b-site-control-plane/tests/mcp-official-required-preflight-runtime.php":
            ensure(not path.is_symlink(), "Official MCP test symlink denied")
            return ["php", str(path), "/tmp/mad4b-readiness-certified-mcp-adapter/mcp-adapter"]
        if test in STANDALONE_PHP_REGRESSIONS:
            ensure(not path.is_symlink(), "Standalone test symlink denied " + test)
            if test in ASSERTION_REQUIRED_PHP_REGRESSIONS:
                return ["php", "-d", "zend.assertions=1", "-d", "assert.exception=1", str(path)]
            return ["php", str(path)]
        # Unreviewed PHP still requires a dedicated trusted PHPUnit runner.
        runner = ROOT / "vendor/bin/phpunit"
        if not runner.is_file():
            runner = ROOT / "wp-content/plugins/mad4b-site-control-plane/vendor/bin/phpunit"
        ensure(runner.is_file(), "No trusted PHPUnit runner for " + test)
        return ["php", str(runner), str(path)]
    if path.suffix == ".js":
        ensure(test in STANDALONE_JS_REGRESSIONS and not path.is_symlink(),
               "Unreviewed JS regression-test path " + test)
        return ["node", str(path)]
    raise ValueError("No supported behavioral test executor for " + test)


def has_assertion_pass(stdout, test=None):
    # A small set of original fixtures use non-standard terminal receipts.
    # Bind each receipt to its exact test path and validate its full envelope.
    if not isinstance(stdout, str) or not stdout:
        return False
    if re.search(r"(?m)^(?:FAIL(?::|\s)|[^\n]{3,130}: FAIL(?:\s|$))", stdout):
        return False
    lines = [line.strip() for line in stdout.splitlines() if line.strip()]
    if test in EXACT_STANDALONE_RECEIPTS:
        expected = EXACT_STANDALONE_RECEIPTS[test]
        return tuple(lines[-len(expected):]) == expected
    if test == "tests/company-executor-time-cas-offline.php":
        try:
            result = json.loads(lines[-1]) if lines else {}
        except (ValueError, TypeError):
            return False
        return (
            result.get("pass") is True
            and isinstance(result.get("assertions"), int)
            and result["assertions"] >= 1
            and result.get("failed") == []
            and result.get("test_broker_key_is_ephemeral") is True
            and result.get("real_broker_private_key_used") is False
            and result.get("real_site_modified") is False
            and result.get("original_313_signed") is False
        )
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/browser-acceptance-core-contract.php":
        return bool(lines and lines[-1] == "MAD4B Browser Acceptance Core contract smoke passed.")
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/cross-provider-remediation-runtime.php":
        return "CROSS_PROVIDER_REMEDIATION_RUNTIME_PASS" in lines
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-owner-intent-runtime.php":
        return bool(lines and lines[-1] == "STAGING_WRITE_OWNER_INTENT: PASS (hermetic fixture)")
    if test == "wp-content/plugins/mad4b-site-control-plane/tests/staging-selected-head-execution-runtime.php":
        return bool(lines and lines[-1] in (
            "SELECTED_HEAD_GOVERNED_EXECUTION: PASS (local)",
            "SELECTED_HEAD_GOVERNED_EXECUTION: PASS (github)",
        ))
    if re.search(r"(?m)^PASS(?::|\s)", stdout):
        return True
    if re.search(r"(?m)^[A-Za-z][A-Za-z0-9 _./:-]{2,110}: PASS(?: [1-9][0-9]*(?: [A-Za-z][A-Za-z ]{0,30})?)?[ \t]*$", stdout):
        return True
    return bool(re.search(
        r"(?m)^SUMMARY (?:pass=[1-9][0-9]* fail=0|"
        r"checks=[1-9][0-9]* failures=0)[ \t]*$", stdout))



def run_tests(impact, head, timeout, *, child_environment=None):
    ensure(SHA.fullmatch(head or "") and impact.get("exact_head_sha") == head,
           "Exact HEAD mismatch in regression test plan")
    ensure(impact.get("contract") == "mad4b.dynamic-readiness-capability-impact.v1"
           and impact.get("authorizing") is False and
           impact.get("production_authorized") is False,
           "Untrusted coverage execution request")
    tests = impact.get("required_regression_tests")
    ensure(isinstance(tests, list) and len(tests) == len(set(tests)),
           "Missing or duplicate execution plan")
    # Preflight every exact mapped runner before starting ANY test. This is
    # discovery only, not executable allowlisting: unknown PHP remains blocked.
    # Reporting all admission gaps together avoids repeated 85-job CI cycles.
    admission_gaps = []
    for name in tests:
        try:
            ensure(isinstance(name, str), "Regression path must be string")
            command_for(name)
        except (ValueError, OSError, TypeError) as error:
            admission_gaps.append((str(name), str(error)))
    if admission_gaps:
        detail = "; ".join(f"{name}: {reason}" for name, reason in admission_gaps[:40])
        raise ValueError(
            "Untrusted mapped regression runners ("
            + str(len(admission_gaps)) + "): " + detail
            + ("; additional admissions withheld" if len(admission_gaps) > 40 else "")
        )
    results = []
    for name in tests:
        ensure(isinstance(name, str), "Regression path must be string")
        cmd = command_for(name)
        try:
            child_env = os.environ.copy() if child_environment is None else dict(child_environment)
            if name == "wp-content/plugins/mad4b-site-control-plane/tests/runtime-local-oauth-chatgpt-http-smoke.php":
                # Materialize real OAuth/MCP tools only in this isolated process.
                child_env["MAD4B_SCP_MCP_CLI_REQUEST"] = "1"
            result = subprocess.run(cmd, cwd=ROOT, capture_output=True, text=True,
                                    timeout=timeout, check=False, env=child_env)
            ok = result.returncode == 0
            if name in WORDPRESS_RUNTIME_REGRESSIONS:
                ok = ok and trusted_wordpress_readback(name, result.stdout)
            if name in JE_PAIRED_TESTS:
                # Require the terminal receipt emitted only after original
                # Docker fixture assertions and isolation cleanup.
                ok = ok and ("FIXTURE_ONLY_NO_LIVE_DATA" in result.stdout
                             or (name.endswith("jetengine-settings-executor-fixture.php")
                                 or "run-jetengine-settings-executor-fixture.sh" in name)
                             and "INTERNAL=13 CASES=19" in result.stdout)
            if name in STANDALONE_PHP_REGRESSIONS or name in STANDALONE_JS_REGRESSIONS:
                # Require positive assertions, never accept exit(0) or lint-only
                # output. Existing original contracts also print N test cases
                # in an anchored success-only terminal summary.
                ok = ok and has_assertion_pass(result.stdout, name)
            tail = (result.stdout + "\n" + result.stderr)[-5000:]
            outcome = "PASS" if ok else "FAIL"
            code = result.returncode
        except (subprocess.TimeoutExpired, OSError) as exc:
            outcome = "FAIL"
            tail = str(exc)[-5000:]
            code = -1
        results.append({
            "path": name, "result": outcome, "return_code": code,
            "output_tail_sha256": hashlib.sha256(tail.encode()).hexdigest(),
            "reason": "" if outcome == "PASS" else tail[-500:],
        })
    done = all(x["result"] == "PASS" for x in results)
    return {
        "contract": "mad4b.readiness-executed-regressions.v1",
        "exact_head_sha": head, "source": "CURRENT_CI_SUBPROCESS_EXECUTION",
        "github_run_id": os.environ.get("GITHUB_RUN_ID"),
        "status": ("PASS_ALL_MAPPED_TESTS" if done else "FAIL_MAPPED_TESTS")
            if tests else "NO_NEW_MAPPED_TESTS",
        "required_count": len(tests), "passed_count": sum(
            x["result"] == "PASS" for x in results),
        "tests": results, "authorizing": False,
        "live_evidence_verified": False, "production_authorized": False,
    }


def admitted_candidate_paths(plan):
    """Previously reviewed standalone fixture identities only."""
    eligible = STANDALONE_PHP_REGRESSIONS - HOST_ROOT_HERMETIC_REGRESSIONS - WORDPRESS_RUNTIME_REGRESSIONS - set(JE_PAIRED_TESTS)
    eligible -= {
        "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-search-provider-enrollment-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/mcp-official-required-preflight-runtime.php",
    }
    return {t["path"] for item in plan["items"] for t in item["test_candidates"]
            if t["path"] in eligible and candidate_priority(t) is not None}


def candidate_priority(test):
    if test["changed_in_pr"]:
        return 0
    # Re-run an unchanged mapped fixture on the new code for diagnostics.
    # Never execute a lexical match alone or grant same-PR review credit.
    reasons = test.get("reasons", [])
    if "BASE_REVIEW_REGRESSION" in reasons:
        return 1
    if "HISTORICAL_REVIEW_REGRESSION" in reasons:
        return 2
    return None


def candidate_execution_selection(plan, maximum):
    """Give changed fixtures first use of the existing budget."""
    ensure(type(maximum) is int and 1 <= maximum <= 64, "Invalid candidate execution budget")
    eligible = admitted_candidate_paths(plan)
    selected = set()
    for priority in range(3):
        queues = [[t["path"] for t in item["test_candidates"]
                   if t["path"] in eligible and candidate_priority(t) == priority]
                  for item in plan["items"]]
        while any(queues) and len(selected) < maximum:
            for queue in queues:
                if queue and len(selected) < maximum:
                    selected.add(queue.pop(0))
    return sorted(selected)


def run_incremental_candidates(plan, head, timeout, maximum):
    import production_readiness_registry as registry
    ensure(plan.get("contract") == "mad4b.incremental-source-review-plan.v1"
           and plan.get("exact_head_sha") == head and plan.get("authorizing") is False
           and plan.get("production_authorized") is False, "Untrusted candidate plan")
    ensure(registry.git("rev-parse", "HEAD").stdout.decode().strip() == head
           and registry.git("diff", "--quiet", "HEAD", "--", checked=False).returncode == 0,
           "Candidate execution requires clean exact tracked HEAD")
    fresh = registry.evaluate(plan["base_sha"], head)["incremental_source_review"]
    ensure(plan == fresh, "Candidate plan differs from current exact-source discovery")
    names = candidate_execution_selection(fresh, maximum)
    source_paths = sorted({row["path"] for row in fresh["items"]} | set(names))
    blobs = registry.review_source_tree(head, *source_paths) if source_paths else {}
    def verify_checkout():
        ensure(registry.git("rev-parse", "HEAD").stdout.decode().strip() == head
               and registry.git("diff", "--quiet", "HEAD", "--", checked=False).returncode == 0,
               "Candidate execution changed tracked checkout")
        for path in source_paths:
            ensure((ROOT/path).is_file() and not (ROOT/path).is_symlink()
                   and registry.git("hash-object", "--no-filters", "--", path).stdout.decode().strip() == blobs.get(path),
                   "Candidate source or test blob mismatch: " + path)
    verify_checkout()
    # Strip inherited provider credentials. Not a new OS/network sandbox.
    environment = {k: os.environ[k] for k in ("PATH", "LANG", "LC_ALL", "TZ", "HOME", "TMPDIR") if k in os.environ}
    run = run_tests({"contract": "mad4b.dynamic-readiness-capability-impact.v1",
                     "exact_head_sha": head, "authorizing": False, "production_authorized": False,
                     "required_regression_tests": names}, head, timeout, child_environment=environment)
    verify_checkout()
    results = {x["path"]: {k: v for k, v in x.items() if k != "reason"} for x in run["tests"]}
    changed = {t["path"] for item in fresh["items"] for t in item["test_candidates"] if t["changed_in_pr"]}
    for name, row in results.items():
        row["changed_in_pr"] = name in changed
        row["test_blob"] = blobs[name]
    sources = []
    admitted = admitted_candidate_paths(fresh)
    for item in fresh["items"]:
        evidence = [results[t["path"]] for t in item["test_candidates"] if t["path"] in results]
        deferred = sorted(t["path"] for t in item["test_candidates"] if t["path"] in admitted - set(names))
        sources.append({"path": item["path"], "source_blob": item["head_blob"],
                        "deferred_tests": deferred,
                        "state": "CANDIDATE_FAILED" if any(t["result"] != "PASS" for t in evidence) else
                                 "CANDIDATE_PASS_REVIEW_REQUIRED" if evidence else
                                 "DEFERRED_BY_BUDGET" if deferred else "NO_ADMITTED_CANDIDATE",
                        "tests": evidence, "review_record_created": False})
    return {"contract": "mad4b.incremental-source-regression-evidence.v1",
            "exact_head_sha": head, "base_sha": fresh["base_sha"],
            "plan_sha256": hashlib.sha256(json.dumps(fresh, sort_keys=True, separators=(",", ":")).encode()).hexdigest(),
            "selected_count": len(names), "admitted_count": len(admitted), "passed_count": run["passed_count"],
            "candidate_budget": maximum, "review_records_created": 0,
            "authorizing": False, "production_authorized": False, "live_evidence_verified": False,
            "sources": sources, "tests": list(results.values())}


def self_test():
    editorial = "tests/lifecycle-editorial-financial-capability-hermetic.php"
    assert command_for(editorial) == ["php", str(ROOT / editorial)]
    assert editorial not in HOST_ROOT_HERMETIC_REGRESSIONS
    for name in (
        "deferred-admin-reports-runtime.php",
        "content-experience-recipe-scope-runtime.php",
        "content-experience-media-validation-runtime.php",
        "wp-cli-readonly-contract.php",
        "skills-list-pagination-runtime.php",
    ):
        exact = "wp-content/plugins/mad4b-site-control-plane/tests/" + name
        assert command_for(exact) == ["php", str((ROOT / exact).resolve())]
    # Historical resource fixtures require a WordPress context and must not
    # inherit the local proposal's standalone classification.
    for name in (
        "resource-definition-normalization-runtime.php",
        "resource-dependency-identity-runtime.php",
        "resource-reference-review-runtime.php",
        "resource-semantic-identity-runtime.php",
    ):
        exact = "wp-content/plugins/mad4b-site-control-plane/tests/" + name
        assert exact not in STANDALONE_PHP_REGRESSIONS
    for test in WORDPRESS_RUNTIME_REGRESSIONS:
        expected = ["php", WP_CLI_PHAR, "eval-file",
                    str((ROOT / test).resolve()),
                    "--path=" + WP_SANDBOX, "--user=mad4b-ci-admin"]
        if test == "wp-content/plugins/mad4b-site-control-plane/tests/runtime-connection-readiness-smoke.php":
            expected.append('--exec=define("MAD4B_SCP_MCP_CLI_REQUEST", true);')
        assert command_for(test) == expected
        assert not trusted_wordpress_readback(test, "PASS: just a line")
        assert not trusted_wordpress_readback(test, "{}")
    assert trusted_wordpress_readback(
        "tests/test_brand_integrity_runtime.php",
        json.dumps({"contract": "mad4b.brand-integrity.runtime-test.v1",
                    "total": 29, "passed": 29, "failures": []}))
    assert not trusted_wordpress_readback(
        "tests/test_brand_integrity_runtime.php",
        json.dumps({"contract": "mad4b.brand-integrity.runtime-test.v1",
                    "total": 29, "passed": 28, "failures": [{}]}))
    readiness_path = "wp-content/plugins/mad4b-site-control-plane/tests/runtime-connection-readiness-smoke.php"
    standalone_path = "wp-content/plugins/mad4b-site-control-plane/tests/oauth-subject-readiness-continuity-runtime.php"
    assert readiness_path not in STANDALONE_PHP_REGRESSIONS
    assert standalone_path not in WORDPRESS_RUNTIME_REGRESSIONS
    assert command_for(standalone_path) == ["php", str((ROOT / standalone_path).resolve())]
    assert has_assertion_pass("OAuth subject readiness continuity: 57 cases PASS\n", standalone_path)
    assert not has_assertion_pass("OAuth subject readiness continuity: 56 cases PASS\n", standalone_path)
    assert not has_assertion_pass("PASS: arbitrary\n", standalone_path)
    assert trusted_wordpress_readback(readiness_path, "mad4b.site-control-plane.runtime-connection-readiness.v7: PASS\n")
    assert not trusted_wordpress_readback(readiness_path, "FAIL\nmad4b.site-control-plane.runtime-connection-readiness.v7: PASS")
    assert not trusted_wordpress_readback(readiness_path, "PASS")
    oauth_path = "wp-content/plugins/mad4b-site-control-plane/tests/runtime-local-oauth-chatgpt-http-smoke.php"
    oauth_evidence = {
        "session_established": True,
        "bearer_identity_verified": True,
        "prior_site_uuid_aliases_denied": True,
        "registration_bearer_invariant": True,
        "preauth_internal_primitives_hidden": True,
        "read_bearer_step_up_hidden": True,
        "read_bearer_step_up_denied": True,
        "step_up_bearer_scope_verified": True,
        "step_up_bearer_projection_visible": True,
        "foreign_step_up_client_hidden": True,
        "foreign_step_up_client_denied": True,
        "false_exact_identity_fail_closed": True,
        "browser_read_dispatch_verified": True,
        "tool_count": 43,
        "http_filter_calls": 0,
        "unpreempted_http_calls": 0,
    }
    oauth_prefix = "mad4b.site-control-plane.runtime-local-oauth-chatgpt-http.v7: PASS "
    oauth_serialized = oauth_prefix + json.dumps(oauth_evidence)
    assert trusted_wordpress_readback(oauth_path, oauth_serialized)
    assert not trusted_wordpress_readback(oauth_path, json.dumps(oauth_evidence))
    assert not trusted_wordpress_readback(oauth_path, oauth_serialized + "\\nUNEXPECTED_OUTPUT")
    for invalid_field, invalid_value in (
        ("tool_count", 0),
        ("read_bearer_step_up_denied", False),
        ("foreign_step_up_client_hidden", False),
        ("unpreempted_http_calls", 1),
    ):
        altered = dict(oauth_evidence)
        altered[invalid_field] = invalid_value
        assert not trusted_wordpress_readback(oauth_path, oauth_prefix + json.dumps(altered))
    for path, receipt in EXACT_STANDALONE_RECEIPTS.items():
        assert path in STANDALONE_PHP_REGRESSIONS
        assert command_for(path) == ["php", str((ROOT / path).resolve())]
        output = "\n".join(receipt) + "\n"
        assert has_assertion_pass(output, path)
        assert not has_assertion_pass(output.replace(receipt[-1], "PASS unrelated"), path)
        assert not has_assertion_pass("FAIL: earlier assertion\n" + output, path)
        assert not has_assertion_pass("No syntax errors detected\n", path)
    grant_fixture = "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-grant-plan-read-lane-runtime.php"
    grant_receipt = EXACT_STANDALONE_RECEIPTS[grant_fixture]
    assert len(grant_receipt) == 3
    for i in range(len(grant_receipt)):
        incomplete = grant_receipt[:i] + grant_receipt[i+1:]
        assert not has_assertion_pass("\n".join(incomplete) + "\n", grant_fixture)
    assert not has_assertion_pass("\n".join(reversed(grant_receipt)) + "\n", grant_fixture)
    assert not has_assertion_pass("\n".join(grant_receipt) + "\nUNEXPECTED_OUTPUT\n", grant_fixture)
    recovery_fixture = "wp-content/plugins/mad4b-site-control-plane/tests/post-update-approved-grant-recovery-runtime.php"
    recovery_receipt = EXACT_STANDALONE_RECEIPTS[recovery_fixture]
    assert len(recovery_receipt) == 8
    for i in range(len(recovery_receipt)):
        incomplete = recovery_receipt[:i] + recovery_receipt[i+1:]
        assert not has_assertion_pass("\n".join(incomplete) + "\n", recovery_fixture)
    assert not has_assertion_pass("\n".join(recovery_receipt) + "\nUNEXPECTED_OUTPUT\n", recovery_fixture)
    delta_fixture = "wp-content/plugins/mad4b-site-control-plane/tests/capability-delta-observation-hermetic.php"
    delta_receipt = EXACT_STANDALONE_RECEIPTS[delta_fixture]
    assert len(delta_receipt) == 16
    for i in range(len(delta_receipt)):
        incomplete = delta_receipt[:i] + delta_receipt[i+1:]
        assert not has_assertion_pass("\n".join(incomplete) + "\n", delta_fixture)
    assert not has_assertion_pass("\n".join(reversed(delta_receipt)) + "\n", delta_fixture)
    assert not has_assertion_pass("\n".join(delta_receipt) + "\nUNEXPECTED_OUTPUT\n", delta_fixture)
    inspection_fixture = "wp-content/plugins/mad4b-site-control-plane/tests/authority-inspection-lifecycle-hermetic.php"
    inspection_receipt = EXACT_STANDALONE_RECEIPTS[inspection_fixture]
    assert len(inspection_receipt) == 2
    assert not has_assertion_pass("\n".join(inspection_receipt[:1]) + "\n", inspection_fixture)
    assert not has_assertion_pass("\n".join(inspection_receipt) + "\nUNEXPECTED_OUTPUT\n", inspection_fixture)
    # The expanded native-owner fixture has one exact terminal receipt.
    cache_fixture = "wp-content/plugins/mad4b-site-control-plane/tests/object-cache-diagnostics-runtime.php"
    assert has_assertion_pass("PASS native provider states, Memcache availability and staging-only ephemeral acceptance\n", cache_fixture)
    assert not has_assertion_pass("PASS Memcached/LSMCD passive diagnostics and staging-only ephemeral acceptance\n", cache_fixture)
    for path in ASSERTION_REQUIRED_PHP_REGRESSIONS:
        assert path in STANDALONE_PHP_REGRESSIONS
        assert command_for(path) == ["php", "-d", "zend.assertions=1", "-d", "assert.exception=1", str((ROOT / path).resolve())]
    assert has_assertion_pass("PASS: verified real case\n")
    assert has_assertion_pass("SUMMARY pass=8 fail=0\n")
    assert has_assertion_pass("SUMMARY checks=21 failures=0\n")
    assert has_assertion_pass("BROWSER_OPERATOR_INTEGRITY: PASS 15\n")
    assert has_assertion_pass("Context admin recovery render/handler runtime: PASS\n")
    assert has_assertion_pass("PLUGIN_LIFECYCLE_PREFLIGHT: PASS 9 added checks\n")
    assert not has_assertion_pass("PASS: first success\nFAIL: second\n")
    assert not has_assertion_pass("SUMMARY pass=0 fail=0\n")
    assert not has_assertion_pass("SUMMARY pass=8 fail=1\n")
    assert not has_assertion_pass("No syntax errors detected\n")
    assert has_assertion_pass(
        '{"pass":true,"assertions":34,"failed":[],"test_broker_key_is_ephemeral":true,'
        '"real_broker_private_key_used":false,"real_site_modified":false,"original_313_signed":false}\n',
        "tests/company-executor-time-cas-offline.php")
    assert not has_assertion_pass(
        '{"pass":true,"assertions":0,"failed":[],"test_broker_key_is_ephemeral":true,'
        '"real_broker_private_key_used":false,"real_site_modified":false,"original_313_signed":false}\n',
        "tests/company-executor-time-cas-offline.php")
    assert has_assertion_pass(
        "MAD4B Browser Acceptance Core contract smoke passed.\n",
        "wp-content/plugins/mad4b-site-control-plane/tests/browser-acceptance-core-contract.php")
    assert has_assertion_pass(
        "CROSS_PROVIDER_REMEDIATION_RUNTIME_PASS\n",
        "wp-content/plugins/mad4b-site-control-plane/tests/cross-provider-remediation-runtime.php")
    assert has_assertion_pass(
        "STAGING_WRITE_OWNER_INTENT: PASS (hermetic fixture)\n",
        "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-owner-intent-runtime.php")
    assert not has_assertion_pass(
        "STAGING_WRITE_OWNER_INTENT: FAIL (hermetic fixture)\n",
        "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-owner-intent-runtime.php")
    assert has_assertion_pass(
        "SELECTED_HEAD_GOVERNED_EXECUTION: PASS (local)\n",
        "wp-content/plugins/mad4b-site-control-plane/tests/staging-selected-head-execution-runtime.php")

    for path in (
        "wp-content/plugins/mad4b-site-control-plane/tests/private-operations-behavioral-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/private-operations-isolated-php-contract.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/self-update-selected-head-release-trust-runtime.php",
    ):
        assert command_for(path) == ["php", str((ROOT / path).resolve())]
    # Exact reviewed standalone contracts are executable only when their
    # source-owned assertions are registered; synthetic runtime-wide WPML
    # providers and unknown WordPress PHP fixtures remain denied.
    for reviewed in (
        "wp-content/plugins/mad4b-site-control-plane/tests/chatgpt-file-transfer-permission-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/dynamic-company-environment-provider-parity-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/optional-governance-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-grant-reviewed-inventory-runtime.php",
    ):
        assert command_for(reviewed) == ["php", str((ROOT / reviewed).resolve())]
    for reviewed in (
        "wp-content/plugins/mad4b-site-control-plane/tests/approval-handoff-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/approval-plan-route-preflight-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/approval-decision-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/approval-decision-admin-post-lifecycle-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/approval-ticket-replay-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/original305-host-review-denial-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/readiness-event-observation-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/provider-behavioral-recertification-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/authority-mode-review.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/central-bootstrap-request-local-state.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/operational-remediation-control-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/enrollment-request-permission-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/resource-identity-projection-hermetic.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/cache-query-contracts-hermetic.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/resource-registry-projection-hermetic.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/resource-dependency-order-hermetic.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/authorization-callback-observation-hermetic.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/resource-provider-observation-hermetic.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/site-profile-feature-reenrollment-runtime.php",
    # Original Owner Intent lifecycle with fake WP state and synthetic signer;
    # no live Owner grant, signature, remote call or Production attestation.
    "wp-content/plugins/mad4b-site-control-plane/tests/staging-write-owner-intent-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/live-acceptance-observer-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/standalone-build-control-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/unified-agent-connection-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-dispatch-admission-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-adapter-bootstrap-runtime.php",
        "tests/company-executor-time-cas-offline.php",
        "tests/content-media-publication-effect-original-hermetic.php",
        "tests/content-media-target-binding-original-hermetic.php",
        "tests/gateway-singular-preparation-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/acceptance-core-contract.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-runtime-convergence-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/browser-acceptance-core-contract.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/capability-atlas-contract.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/catalog-transport-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/chatgpt-auto-binding-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/cross-provider-remediation-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/database-resource-scope-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/database-transaction-guard-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/dynamic-content-pipeline-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/external-snapshot-finalizer-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/g7-native-receipt-baseline-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/g7-ownership-reconciliation-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/gateway-singular-preparation-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/live-acceptance-reconciler-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/local-git-package-route-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/native-principal-gateway-route-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/package-route-resolver-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/production-promotion-attestation-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/progressive-requirements-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/progressive-rest-resource-facets-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/projection-registration-lifecycle.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/provider-shared-meta-read-parity-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/replay-policy-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/resource-custom-meta-owner-binding-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/runtime-g1-evidence-graph.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/schema-diagnostic-binding-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/site-profile-general-distribution-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/staging-selected-head-execution-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/unified-capability-pagination-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/unified-capability-sources-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/unified-release-discovery-runtime.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/unified-resource-discovery-runtime.php",
    ):
        assert command_for(reviewed) == ["php", str((ROOT / reviewed).resolve())]
    assert ("wp-content/plugins/mad4b-site-control-plane/tests/runtime-dynamic-skills-wpml-readonly-fixture.php"
            not in STANDALONE_PHP_REGRESSIONS)
    for rejected in (
        "wp-content/plugins/mad4b-site-control-plane/tests/runtime-dynamic-skills-wpml-readonly-fixture.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/unknown-arbitrary-php.php",
    ):
        assert rejected not in STANDALONE_PHP_REGRESSIONS
    for reviewed in (
        "tests/operation-registry-native-policy-boundary-hermetic.php",
        "tests/presentation-browser-evidence-local-import-hermetic.php",
        "tests/presentation-integrity-jetengine-source-hermetic.php",
    ):
        assert command_for(reviewed) == ["php", str((ROOT / reviewed).resolve())]
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/mcp-official-required-preflight-runtime.php") == [
        "php", str((ROOT / "wp-content/plugins/mad4b-site-control-plane/tests/mcp-official-required-preflight-runtime.php").resolve()), "/tmp/mad4b-readiness-certified-mcp-adapter/mcp-adapter"]
    assert command_for("tests/brand-quality-readiness-coverage-hermetic.php") == [
        "php", str((ROOT / "tests/brand-quality-readiness-coverage-hermetic.php").resolve())]
    assert command_for("tests/media-rights/media-rights-source-convergence-hermetic.php") == [
        "php", str((ROOT / "tests/media-rights/media-rights-source-convergence-hermetic.php").resolve())]
    assert command_for("tests/catalog-intent-source-relevance-hermetic.php") == [
        "php", str((ROOT / "tests/catalog-intent-source-relevance-hermetic.php").resolve())]
    assert command_for("tests/central-company-release-signed-readonly-hermetic.php") == [
        "php", str((ROOT / "tests/central-company-release-signed-readonly-hermetic.php").resolve())]
    assert command_for("tests/chatbotx-native-adapter-surface-hermetic.php") == [
        "php", str((ROOT / "tests/chatbotx-native-adapter-surface-hermetic.php").resolve())]
    assert command_for("tests/company-code-cryptographic-pages-hermetic.php") == [
        "php", str((ROOT / "tests/company-code-cryptographic-pages-hermetic.php").resolve())]
    assert command_for("tests/company-communication-policy-rest-hermetic.php") == [
        "php", str((ROOT / "tests/company-communication-policy-rest-hermetic.php").resolve())]
    assert command_for("tests/company-master-native-rest-gates-hermetic.php") == [
        "php", str((ROOT / "tests/company-master-native-rest-gates-hermetic.php").resolve())]
    assert command_for("tests/company-migration-decisions-transaction-hermetic.php") == [
        "php", str((ROOT / "tests/company-migration-decisions-transaction-hermetic.php").resolve())]
    assert command_for("tests/company-reconcile-skill-set-no-executor-hermetic.php") == [
        "php", str((ROOT / "tests/company-reconcile-skill-set-no-executor-hermetic.php").resolve())]
    assert command_for("tests/native-cli-context-and-company-inventory-hermetic.php") == [
        "php", str((ROOT / "tests/native-cli-context-and-company-inventory-hermetic.php").resolve())]
    for reviewed_source in (
        "tests/converged-grant-eligibility-hermetic.php",
        "tests/core-ai-governance-usage-and-admission-hermetic.php",
        "tests/core-connector-vault-original-hermetic.php",
        "tests/delegation-owner-original-hermetic.php",
        "tests/developer-policy-v2-original-hermetic.php",
        "tests/developer-workspace-admission-original-hermetic.php",
        "tests/dfsb-environment-policy-original-hermetic.php",
        "tests/dfsb-read-adapter-original-hermetic.php",
        "tests/drive-scan-cron-original-hermetic.php",
        "tests/dynamic-provider-manifest-original-hermetic.php",
        "tests/elementor-native-mcp-awareness-original-hermetic.php",
        "tests/execution-authority-identity-native-hermetic.php",
        "tests/fcp-local-observability-site-bound-hermetic.php",
        "tests/firecrawl-page-store-original-hermetic.php",
        "tests/firecrawl-provider-php74-crawl-and-host-scope-hermetic.php",
        "tests/firecrawl-research-adapter-provider-presence-hermetic.php",
        "tests/frontend-impact-same-origin-budget-hermetic.php",
        "tests/geo-quality-original-hermetic.php",
        "tests/global-runtime-lifecycle-original-hermetic.php",
        "tests/guided-continuation-write-surface-denial-hermetic.php",
    ):
        expected = (["/usr/bin/sudo", "-n", "--", "php"]
                    if reviewed_source in HOST_ROOT_HERMETIC_REGRESSIONS
                    else ["php"])
        assert command_for(reviewed_source) == expected + [
            str((ROOT / reviewed_source).resolve())]
    for exact_host_and_provider in (
        "tests/host-node-inventory-signed-readback-hermetic.php",
        "tests/hub-jetengine-consumer-fence-original-hermetic.php",
        "tests/litespeed-adapter-original-hermetic.php",
        "tests/local-brand-draft-adapter-original-hermetic.php",
        "tests/locale-experience-alerts-owned-observations-hermetic.php",
        "tests/mcp-adapter-dynamic-integrity-original-hermetic.php",
        "tests/mcp-protocol-scope-original-hermetic.php",
        "tests/mcp-provider-matrix-readonly-inheritance-hermetic.php",
    ):
        assert command_for(exact_host_and_provider) == ["php", str((ROOT / exact_host_and_provider).resolve())]
    for reviewed in (
        "tests/company-task-handoff-native-cas-hermetic.php",
        "tests/company-tenant-migration-rollback-hermetic.php",
        "tests/company-user-native-lifecycle-hermetic.php",
        "tests/content-completeness-original-hermetic.php",
        "tests/content-job-groups-admission-original-hermetic.php",
        "tests/content-job-register-native-hermetic.php",
        "tests/content-job-structural-qa-admission-original-hermetic.php",
        "tests/content-media-local-missing-rights-original-hermetic.php",
        "tests/content-media-rights-guard-original-hermetic.php",
    ):
        assert command_for(reviewed) == ["php", str((ROOT / reviewed).resolve())]
    for js in STANDALONE_JS_REGRESSIONS:
        assert command_for(js) == ["node", str((ROOT / js).resolve())]
    for exact_root in sorted(HOST_ROOT_HERMETIC_REGRESSIONS):
        root_cmd = command_for(exact_root)
        assert root_cmd[:3] == ["/usr/bin/sudo", "-n", "--"]
        assert root_cmd[-1] == str((ROOT / exact_root).resolve())
        assert root_cmd[3] == (sys.executable if exact_root.endswith(".py") else "php")
    assert len(HOST_ROOT_HERMETIC_REGRESSIONS) == 3
    assert command_for("tests/server-descriptor-canonical-multilane-hermetic.php") == [
        "php", str((ROOT / "tests/server-descriptor-canonical-multilane-hermetic.php").resolve())]
    assert has_assertion_pass("PASS: brand quality exact context revision and same-site issue closure\n")
    reviewed_rc129 = "wp-content/plugins/mad4b-site-control-plane/tests/live-safety-rc129-reconciliation-runtime.php"
    assert command_for(reviewed_rc129) == ["php", str((ROOT / reviewed_rc129).resolve())]
    assert has_assertion_pass("PASS exact signed master candidate denied without trust\nRECONCILED_LIVE_SAFETY_PASS 19\n")
    assert not has_assertion_pass("No syntax errors detected in fixture.php")
    exact_kernel = "wp-content/plugins/mad4b-site-control-plane/tests/public-document-kernel-live-parity-runtime.php"
    assert command_for(exact_kernel) == ["php", str((ROOT / exact_kernel).resolve())]
    assert has_assertion_pass("PASS private execution flag index 8 denied\nPUBLIC_DOCUMENT_KERNEL_LIVE_PARITY_PASS 31\n")
    # New standalone source regressions require explicit, reviewed admission
    # and must still prove actual positive assertions, not lint-only output.
    for reviewed in (
        "tests/test_are_destination_taxonomy_query_fix.php",
        "tests/runtime/site-environment-safety.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/adapter-runtime-contract-drift-fixtures.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/full-content-ability-inventory-parity.php",
    ):
        assert command_for(reviewed) == ["php", str((ROOT / reviewed).resolve())]
        assert has_assertion_pass("PASS exact hermetic regression\n", reviewed)
        assert not has_assertion_pass("No syntax errors detected in fixture.php", reviewed)
    # No wildcard admission: unknown PHP still requires a trusted PHPUnit runner.
    try:
        command_for("wp-content/plugins/mad4b-site-control-plane/tests/private-operations-foreign-smoke.php")
    except ValueError:
        pass
    else:
        raise AssertionError("Unreviewed operations PHP fixture admitted")
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/staging-source-selector-runtime.php")[0] == "php"
    assert command_for("tests/production_readiness_registry_contract.py")[0] == sys.executable
    assert command_for("tests/remote-execution/operator-grants-convergence-smoke.php")[0] == "php"
    assert command_for("tests/remote-execution/governed-write-admission-smoke.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/context-preflight-runtime.php")[0] == "php"
    assert command_for("tests/servers-original-native-transport-hermetic.php")[0] == "php"
    assert command_for("tests/original-native-service-trust-hermetic.php")[0] == "php"
    assert command_for("tests/server-registration-descriptor-boundary-hermetic.php")[0] == "php"
    assert command_for("tests/staging-write-delegated-identity-native-hermetic.php")[0] == "php"
    assert command_for("tests/staging-write-host-candidate-native-hermetic.php")[0] == "php"
    assert command_for("tests/runtime-convergence-owner-gate-native-hermetic.php")[0] == "php"
    assert command_for("tests/staging-host-candidate-gate-native-hermetic.php")[0] == "php"
    assert command_for("tests/native-release-and-staging-canary-denial-hermetic.php")[0] == "php"
    assert command_for("tests/native-search-console-site-scope-php74-hermetic.php")[0] == "php"
    assert command_for("tests/native-skills-seeder-enrollment-cron-hermetic.php")[0] == "php"
    assert command_for("tests/native-tour-highlights/acceptance.php")[0] == "php"
    assert command_for("tests/native-capability-registry-adapter-first-party.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/deployment-binding-native-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/generation-snapshot-exception-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/adaptive-interaction-broker/contract-test.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/no-input-read-ability-schema-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/operator-doctor-contract.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/oauth-secondary-diagnostic-exception-runtime.php")[0] == "php"
    assert command_for("tests/remote-execution/operator-bridge-admission.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-domain-executors-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-native-owner-receipts-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-only-local-early-auth-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-grant-mode-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-model-routing-worker-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-review-worker-guard-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-review-crossenv-scope-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-review-credential-expiry-hermetic.php")[0] == "php"
    for path in (
        "tests/switchers/test-market-compatibility.php",
        "tests/switchers/test-market-context-boundaries.php",
        "wp-content/plugins/mad4b-site-control-plane/tests/market-bootstrap-compatibility.php",
    ):
        assert command_for(path) == ["php", str((ROOT / path).resolve())]
    assert not has_assertion_pass("UNREVIEWED_TEST=PASS\n")
    for standalone in (
        "external-skill-source-provider-runtime.php",
        "skill-task-abilities-runtime.php",
        "skill-task-composition-runtime.php",
        "egress-policy-runtime.php",
    ):
        exact = "wp-content/plugins/mad4b-site-control-plane/tests/" + standalone
        assert command_for(exact) == ["php", str((ROOT / exact).resolve())]
    # WordPress-integrated smoke cannot be silently run as bare PHPUnit or CLI.
    try:
        command_for("wp-content/plugins/mad4b-site-control-plane/tests/runtime-dynamic-skills-smoke.php")
    except ValueError:
        pass
    else:
        raise AssertionError("WordPress runtime smoke was incorrectly admitted as standalone")
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/market-source-read-abilities-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/market-source-calendar-cron-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/market-source-calendar-authority-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/provider-setup-coverage-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/authority-setup-fields-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/background-authorization-verified-identity-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/unified-policy-gate-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/unified-queue-extension-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/unified-workflow-inspect-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/context-pipeline-admission-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/oauth-preflight-denial-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/passwordless-mcp-identity-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/cross-plugin-lifecycle-admission-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/browser-operator-integrity-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/plugin-lifecycle-preflight-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/local-client-request-boundary-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/context-admin-integrity-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/google-revocation-boundary-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/oauth-resource-signature-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/unified-admin-rest-permissions-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/media-inventory-authorization-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-source-repair-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/unified-approval-ai-first/local-rest-fastpath-contract.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/public-holiday-hermetic-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/application-password-agent-bridge-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-review-lifecycle-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-review-lifecycle-media-evidence-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/ai-review-lifecycle-history-runtime.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/provider-connections-admin-read-hermetic.php")[0] == "php"
    assert command_for("wp-content/plugins/mad4b-site-control-plane/tests/context-ai-agent-review-runtime.php")[0] == "php"
    try:
        command_for("wp-content/plugins/mad4b-site-control-plane/tests/runtime-gateway-cookie-http.php")
    except ValueError:
        pass
    else:
        raise AssertionError("WP-authenticated HTTP fixture must not run as bare standalone PHP")
    # Explicit, source-owned, isolated MCP lane fixture only. Do not admit
    # the full WordPress mixed-class HTTP fixture as bare PHP or PHPUnit.
    isolated = "wp-content/plugins/mad4b-site-control-plane/tests/server-capability-lane-isolation.php"
    assert command_for(isolated) == ["php", str((ROOT / isolated).resolve())]
    try:
        command_for("wp-content/plugins/mad4b-site-control-plane/tests/runtime-mcp-mixed-class-first-request.php")
    except ValueError:
        pass
    else:
        raise AssertionError("Mixed-class runtime test gained untrusted standalone execution")
    assert has_assertion_pass("PASS: exact MCP descriptor routing and quarantine 19 positive-negative checks\n")
    assert has_assertion_pass("QA31 Live Write Provider Snapshot: PASS\n")
    assert has_assertion_pass("PASS: native plugin list retains MAD4B sidebar without heavy lifecycle\n")
    for path in ("README.md", "../secrets.py", "tests/does-not-exist.py"):
        try:
            command_for(path)
        except ValueError:
            pass
        else:
            raise AssertionError("Unsafe or missing test accepted: " + path)
    head = "a" * 40
    plan = {
        "contract": "mad4b.dynamic-readiness-capability-impact.v1",
        "exact_head_sha": head, "authorizing": False,
        "production_authorized": False, "required_regression_tests": [],
    }
    record = run_tests(plan, head, 15)
    assert record["status"] == "NO_NEW_MAPPED_TESTS"
    assert record["production_authorized"] is False
    plan["required_regression_tests"] = ["tests/not-exist.py"]
    try:
        run_tests(plan, head, 15)
    except ValueError:
        pass
    else:
        raise AssertionError("Nonexecuted file reported as pass")
    print("READINESS_EXECUTED_REGRESSIONS_SELF_TEST: PASS")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("command", choices=("self-test", "evaluate", "candidates"))
    parser.add_argument("--head-sha", default="")
    parser.add_argument("--impact", default="artifacts/production-readiness/capability-impact.json")
    parser.add_argument("--out", default="artifacts/production-readiness")
    parser.add_argument("--timeout-seconds", type=int, default=120)
    parser.add_argument("--candidate-plan", default="artifacts/production-readiness/incremental-source-review-plan.json")
    parser.add_argument("--max-candidates", type=int, default=12)
    args = parser.parse_args()
    try:
        if args.command == "self-test":
            self_test()
            return 0
        ensure(1 <= args.timeout_seconds <= 300, "Bounded test timeout needed")
        if args.command == "candidates":
            plan = json.loads(Path(args.candidate_plan).read_text(encoding="utf-8"))
            report = run_incremental_candidates(plan, args.head_sha, args.timeout_seconds, args.max_candidates)
            target = Path(args.out)
            target.mkdir(parents=True, exist_ok=True)
            (target / "incremental-source-regression-evidence.json").write_text(
                json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
            print("READINESS_CANDIDATE_REGRESSIONS:", report["passed_count"], "/", report["selected_count"], "REVIEW_REQUIRED")
            return 0 if report["passed_count"] == report["selected_count"] else 1
        plan = json.loads(Path(args.impact).read_text(encoding="utf-8"))
        report = run_tests(plan, args.head_sha, args.timeout_seconds)
        target = Path(args.out)
        target.mkdir(parents=True, exist_ok=True)
        (target / "executed-regressions.json").write_text(
            json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        print("READINESS_EXECUTED_REGRESSIONS:", report["status"],
              report["passed_count"], "/", report["required_count"])
        return 0 if report["status"] != "FAIL_MAPPED_TESTS" else 1
    except (ValueError, OSError, KeyError, TypeError) as exc:
        print("READINESS_EXECUTED_REGRESSIONS_FAIL_CLOSED:", exc, file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
