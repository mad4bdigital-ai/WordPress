#!/usr/bin/env python3
"""Prove exact byte-preserving Authorization recovery extraction from reviewed predecessor.

No authority is granted by this test. Requires complete ancestry (fetch-depth: 0).
"""
import sys as _sqg_sys
from pathlib import Path as _SqgPath
_sqg_root = str(_SqgPath(__file__).resolve().parents[1])
if _sqg_root not in _sqg_sys.path:
    _sqg_sys.path.insert(0, _sqg_root)
from tools.source_quality_guard import advisory_line_budget, assert_read_only_php
from pathlib import Path
import hashlib
import subprocess

REPO = Path(__file__).resolve().parents[1]
BASE = "4395f71da86859439f21cfaa6d77cf2b55ee4eb1"
FACADE = "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-authorization.php"
TRAIT = "wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-authorization-recovery-state.php"
MARK_BEGIN = "\tprivate static function execution_attempt_sha256("
MARK_END = "\tpublic static function finalize_execution_claim("
REQUIRE_OLD = "if ( ! class_exists( 'MAD4B_SCP_Authorization_Target_Fingerprint' ) ) require_once __DIR__ . '/class-mad4b-scp-authorization-target-fingerprint.php';\n"
REQUIRE_NEW = "require_once __DIR__ . '/trait-mad4b-scp-authorization-recovery-state.php';\n"
CLASS = "final class MAD4B_SCP_Authorization {\n"
USE = "\tuse MAD4B_SCP_Authorization_Recovery_State_Trait;\n"
TRAIT_HEADER = "<?php\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n/** Original, byte-preserved execution attempt recovery and boundary observation helpers. */\ntrait MAD4B_SCP_Authorization_Recovery_State_Trait {\n"
SCOPED_GUARD = '''        // Signed material proof supplements NHI, one-time tickets, and owner grants.
        if ( 'mad4b-write' === $server_id && class_exists( 'MAD4B_SCP_Scoped_Build_Verification' )
            && MAD4B_SCP_Scoped_Build_Verification::governs_content_write( $ability_name ) ) {
            $build_proof = MAD4B_SCP_Scoped_Build_Verification::verify( $ability_name, $input );
            if ( is_wp_error( $build_proof ) || ! is_array( $build_proof ) || empty( $build_proof['verification_ready'] ) )
                return self::error( 'mad4b_content_material_build_not_verified', 'Content mutation requires current material-file integrity or full exact package provenance.' );
        }
'''

NAMES = (
    "execution_attempt_sha256", "execution_attempt_state",
    "execution_boundary_verified", "local_approval_planner_execution",
)

def check(original: str, facade: str, trait: str) -> None:
    assert original.count(MARK_BEGIN) == 1 and original.count(MARK_END) == 1
    assert original.count(REQUIRE_OLD) == 1 and original.count(CLASS) == 1
    start, end = original.index(MARK_BEGIN), original.index(MARK_END)
    assert start < end
    extracted = original[start:end]
    assert all(extracted.count("function " + name + "(") == 1 for name in NAMES)
    assert len(extracted.splitlines()) > 95
    assert trait == TRAIT_HEADER + extracted + "}\n", "Trait body does not match previously reviewed original"
    remainder = original[:start] + original[end:]
    expect = remainder.replace(REQUIRE_OLD, REQUIRE_OLD + REQUIRE_NEW).replace(CLASS, CLASS + USE)
    # Preserve the one separately reviewed live rc128 content-build gate.
    # It must be byte-exact, before resource compilation and cannot alter
    # the extracted recovery trait or any other original Authorization bytes.
    anchor = "\t\t$authorization_input = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::authorization_input( $input, $ability_name ) : $input;"
    assert expect.count(anchor) == 2
    expect = expect.replace(anchor, SCOPED_GUARD + anchor, 1)
    assert facade == expect, "Authorization facade diverged beyond exact trait extraction and reviewed scoped guard"
    advisory_line_budget("authorization-facade", facade, 950)
    assert all("function " + name + "(" not in facade for name in NAMES)
    assert all(("function " + name + "(") in trait for name in NAMES)

# Fixed ancestry checkpoints; these are source comparisons, not release approvals.
# The original four-method recovery proof remains unchanged. The two intervening
# receipt-handoff commits are verified separately by the terminal-evidence fixture.
GUARDED_PREDECESSOR = "7a618b54e7d50753f2eba3af22160831c9db3e84"
GUARDED_BLOB = "ce96cf8b4e0186816a44903da75f8fec066a23b6"
HANDOFF_PREDECESSOR = "b542785035b6ca13e2c002373867be0d4f0650f4"
HANDOFF_BLOB = "12db6c0f261e34d8f6130eb9a94358d3c0df46d7"
OBSERVATION = "wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-authorization-callback-observation.php"
OBS_REQUIRE = "require_once __DIR__ . '/trait-mad4b-scp-authorization-callback-observation.php';\n"
OBS_USE = "\tuse MAD4B_SCP_Authorization_Callback_Observation_Trait;\n"
OBS_HEADER = "<?php\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n/** Request-local execution observation and receipt handoff; no admission policy. */\ntrait MAD4B_SCP_Authorization_Callback_Observation_Trait {\n"
OBS_PROPERTIES = "\tprivate static $execution_callback_started = array();\n\tprivate static $execution_callback_evidence = array();\n"
OBS_START = "\tprivate static $remote_permission_denial_codes = array();\n"
OBS_END = "\tpublic static function capability_descriptor_binding( $ability_name ) {"
TRUSTED = "\tprivate static $trusted_execution_boundaries = array();"
OBS_NAMES = (
    "begin_execution_callback_observation", "mark_execution_callback_started",
    "execution_callback_started", "capture_execution_callback_evidence",
    "take_execution_callback_evidence", "remote_permission_denial_code",
    "clear_execution_callback_observation", "request_scope_state", "reset_request_cache",
)


def fixed_git_source(commit: str, blob: str) -> str:
    data = subprocess.check_output(["git", "show", commit + ":" + FACADE], cwd=REPO)
    material = b"blob " + str(len(data)).encode("ascii") + b"\0" + data
    assert hashlib.sha1(material).hexdigest() == blob, "Historical source identity changed"
    return data.decode("utf-8")


# Exact reviewed successor, not a wildcard exception or a replacement historical pin.
CAPABILITY_SCOPE_EDITS = (
    ("\t\t// admission, fail closed unless the current bulk grant snapshot is still\n\t\t// zero-drift. The one bounded candidate-bootstrap exception is evaluated by\n",
     "\t\t// admission, preserve shared security checks and isolate only fully observed\n\t\t// unrelated missing grants after the exact grant above. The bounded bootstrap is evaluated by\n"),
    ("\t\t\t$current_write = MAD4B_SCP_Staging_Write_Authority::current_execution_readiness( $ability_name, $input );",
     "\t\t\t$current_write = MAD4B_SCP_Staging_Write_Authority::current_execution_readiness( $ability_name, $input, $provider );"),
    ("\t\t\t\t\t\t\t&& ( $current_write['current_grant_snapshot_ready'] ?? null ) === true,\n",
     "\t\t\t\t\t\t\t&& ( $current_write['current_grant_snapshot_ready'] ?? null ) === true,\n\t\t\t\t\t\t'ability_grant_observation' => is_array( $current_write ) && is_array( $current_write['ability_grant_observation'] ?? null )\n\t\t\t\t\t\t\t? $current_write['ability_grant_observation'] : null,\n"),
)

def capability_scope_successor(expected: str) -> str:
    for before, after in CAPABILITY_SCOPE_EDITS:
        assert expected.count(before) == 1, "Ambiguous capability-scope predecessor"
        expected = expected.replace(before, after, 1)
    return expected

# A selected native principal must revalidate the exact delegated capability.
# The generic dispatcher may otherwise switch to independent authority after
# identity drift. Preserve every other byte of the historical facade.
DELEGATED_GUARD_BEFORE = """                    $capability_guard = MAD4B_SCP_Delegation_Mode::authorize_ability(
                        $subject, $name, $input );
                    if ( is_wp_error( $capability_guard ) || true !== $capability_guard )"""
DELEGATED_GUARD_AFTER = DELEGATED_GUARD_BEFORE.replace(
    "::authorize_ability(", "::authorize_delegated_ability(", 1)

def delegated_guard_successor(expected: str) -> str:
    assert expected.count(DELEGATED_GUARD_BEFORE) == 1, "Ambiguous delegated guard predecessor"
    return expected.replace(DELEGATED_GUARD_BEFORE, DELEGATED_GUARD_AFTER, 1)

def check_observation(predecessor: str, facade: str, observation: str) -> None:
    # Reconstruct from the immutable pre-extraction source, not the current HEAD.
    for anchor in (OBS_PROPERTIES, OBS_START, OBS_END, TRUSTED, REQUIRE_NEW, USE):
        assert predecessor.count(anchor) == 1, "Ambiguous historical observation anchor"
    start, end = predecessor.index(OBS_START), predecessor.index(OBS_END)
    assert start < end
    extracted = predecessor[start:end]
    assert observation == OBS_HEADER + OBS_PROPERTIES + extracted + "}\n", "Observation trait is not an exact extraction"
    expected = predecessor.replace(OBS_PROPERTIES, "", 1).replace(extracted, "", 1)
    expected = expected.replace(REQUIRE_NEW, REQUIRE_NEW + OBS_REQUIRE, 1).replace(USE, USE + OBS_USE, 1)
    expected = capability_scope_successor(expected)
    expected = delegated_guard_successor(expected)
    assert facade == expected, "Authorization facade changed beyond exact observation extraction and reviewed capability scope"
    advisory_line_budget("authorization-facade", facade, 950)
    for name in OBS_NAMES:
        assert observation.count("function " + name + "(") == 1
        assert "function " + name + "(" not in facade
    assert all("function " + name + "(" not in observation for name in NAMES)
    assert facade.count(SCOPED_GUARD) == 1


# Review only the exact additive bounded-audit guard; every original byte remains pinned.
RECOVERY_BOUND_GUARD = "\t\tif ( ( $lookup['scan_bound_reached'] ?? true ) !== false ) {\n            return array(\n                'contract' => 'mad4b.execution-attempt-recovery.v1',\n                'execution_attempt_sha256' => $attempt,\n                'state' => 'RECONCILING',\n                'terminal' => false,\n                'reconciliation_required' => true,\n                'blind_retry_allowed' => false,\n                'client_action' => 'review_bounded_audit_evidence_before_execution_recovery',\n                'evidence_count' => count( $events ),\n                'scan_bound_reached' => true,\n                'authorizing' => false,\n            );\n        }\n"

def check_recovery_successor(historical: str, current: str) -> None:
    anchor = "\t\tif ( empty( $events ) ) {"
    assert historical.count(anchor) == 1
    assert current == historical.replace(anchor, RECOVERY_BOUND_GUARD + anchor, 1), "Unreviewed Recovery Trait successor"

def main() -> None:
    original = subprocess.run(
        ["git", "show", BASE + ":" + FACADE], cwd=REPO,
        capture_output=True, text=True, check=True,
    ).stdout
    facade = (REPO / FACADE).read_text(encoding="utf-8")
    trait = (REPO / TRAIT).read_text(encoding="utf-8")
    guarded = fixed_git_source(GUARDED_PREDECESSOR, GUARDED_BLOB)
    predecessor = fixed_git_source(HANDOFF_PREDECESSOR, HANDOFF_BLOB)
    observation = (REPO / OBSERVATION).read_text(encoding="utf-8")
    historical_trait = TRAIT_HEADER + original[original.index(MARK_BEGIN):original.index(MARK_END)] + "}\n"
    check(original, guarded, historical_trait)
    check_recovery_successor(historical_trait, trait)
    for damaged in (trait.replace(RECOVERY_BOUND_GUARD, "", 1),
                    trait.replace("['scan_bound_reached'] ?? true", "['scan_bound_reached'] ?? false", 1),
                    trait.replace("'blind_retry_allowed' => false", "'blind_retry_allowed' => true", 1),
                    trait + "\n"):
        # Mutants must actually change the input.
        if damaged == trait:
            continue
        try:
            check_recovery_successor(historical_trait, damaged)
        except AssertionError:
            continue
        raise AssertionError("Unauthorized Recovery Trait successor accepted")
    subprocess.run(["php", str(REPO / "tests/authorization-recovery-bounded-audit-hermetic.php")], cwd=REPO, check=True, timeout=30)
    check_observation(predecessor, facade, observation)
    subprocess.run(["php", str(REPO / "wp-content/plugins/mad4b-site-control-plane/tests/delegated-boundary-revalidation-hermetic.php")], cwd=REPO, check=True, timeout=30)
    subprocess.run(["php", str(REPO / "wp-content/plugins/mad4b-site-control-plane/tests/write-ability-grant-observation-runtime.php")], cwd=REPO, check=True, timeout=30)
    # Regression: missing source loader/use, or any altered method byte fails.
    for damaged_facade, damaged_trait in (
        (guarded.replace(REQUIRE_NEW, ""), historical_trait),
        (guarded.replace(USE, ""), historical_trait),
        (guarded, historical_trait.replace("blind_retry_allowed", "blind_retry_may_skip", 1)),
        (guarded.replace(SCOPED_GUARD, ''), historical_trait),
        (guarded.replace('mad4b_content_material_build_not_verified', 'unguarded_material', 1), historical_trait),
    ):
        try:
            check(original, damaged_facade, damaged_trait)
        except AssertionError:
            continue
        raise AssertionError("Unauthorized Authorization source change accepted")
    # Reject loader loss, altered result binding, repeated consumption,
    # missing scope guard, duplicate methods and any unrelated facade drift.
    for damaged_facade, damaged_observation in (
        (facade.replace(OBS_REQUIRE, ""), observation),
        (facade.replace(DELEGATED_GUARD_AFTER, DELEGATED_GUARD_BEFORE, 1), observation),
        (facade.replace(DELEGATED_GUARD_AFTER, DELEGATED_GUARD_AFTER.replace(
            "true !== $capability_guard", "false", 1), 1), observation),
        (facade.replace("current_execution_readiness( $ability_name, $input, $provider )", "current_execution_readiness( $ability_name, $input )", 1), observation),
        (facade.replace("if ( is_wp_error( $grant ) ) return $grant;", "", 1), observation),
        (facade.replace("( $current_write['ready'] ?? null ) !== true", "false", 1), observation),
        (facade.replace(OBS_USE, ""), observation),
        (facade.replace(SCOPED_GUARD, ""), observation),
        (facade + "\n", observation),
        (facade, observation.replace("hash_equals(", "strcmp(", 1)),
        (facade, observation.replace("bounded_write_dispatch_active_for", "different_scope", 1)),
        (facade, observation.replace("self::$execution_callback_evidence[$name]=null;", "", 1)),
        (facade, observation.replace("private static function capture_execution_callback_evidence", "public static function capture_execution_callback_evidence", 1)),
        (facade, observation + "\n"),
    ):
        assert (damaged_facade, damaged_observation) != (facade, observation)
        try:
            check_observation(predecessor, damaged_facade, damaged_observation)
        except AssertionError:
            continue
        raise AssertionError("Unauthorized observation source change accepted")
    print("AUTHORIZATION_RECOVERY_TRAIT_BYTE_PARITY: PASS (4 original recovery methods, 9 exact observation methods, bounded guard, denials)")

if __name__ == "__main__":
    main()
