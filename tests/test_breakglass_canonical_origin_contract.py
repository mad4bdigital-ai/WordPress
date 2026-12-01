"""Hermetic, negative-path contract for exact Breakglass Site Profile origin binding.

The real PHP+HTTP Breakglass/PKCE execution lives in MAD4B Local OAuth
Standalone. This source-bound test is the safe, no-WordPress/no-network
regression mapped into Production Readiness.
"""
from __future__ import annotations

from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / ("wp-content/plugins/mad4b-site-control-plane/includes/"
                 "class-mad4b-scp-approval-tickets.php")
E2E = ROOT / ("wp-content/plugins/mad4b-site-control-plane/tests/"
              "runtime-chatgpt-breakglass-independent-http.php")


def approval_method(source: str) -> str:
    a = source.index("public static function canonical_payload_hash(")
    b = source.index("\n\tpublic static function create_pending(", a)
    return source[a:b]


def has_exact_enrolled_breakglass_binding(source: str) -> bool:
    try:
        method = approval_method(source)
    except ValueError:
        return False
    matches = [
        "'breakglass' === $ticket_class && 'mad4b-breakglass' === $server_id",
        "MAD4B_SCP_Site_Profile::origin_enrolled()",
        "MAD4B_SCP_Site_Profile::site_urls_match_enrollment()",
        "self::profile_snapshot( true )",
        "$site = $profile_binding['origin'];",
        "'mad4b_approval_site_profile_drift'",
        "$envelope['site_profile_binding'] = array(",
        "'profile_revision' => $profile_binding['profile_revision']",
        "'profile_digest' => $profile_binding['profile_digest']",
        "'origin' => $profile_binding['origin']",
    ]
    if any(method.count(phrase) != (
        2 if phrase == "$site = $profile_binding['origin'];" else 1
    ) for phrase in matches):
        return False
    start = method.index("} elseif ( 'breakglass' === $ticket_class")
    end = method.index("\n\t\t$approval_binding = ", start)
    branch = method[start:end]
    if (branch.index("origin_enrolled()") > branch.index("site_urls_match_enrollment()")
            or branch.index("site_urls_match_enrollment()") >
            branch.index("self::profile_snapshot( true )")
            or branch.index("self::profile_snapshot( true )") >
            branch.index("$site = $profile_binding['origin'];")):
        return False
    # Mutation and all other ticket classes must keep their original
    # canonical payload and site-scoped impact binding.
    if "self::is_governed_remote_mutation( $ticket_class, $server_id )" not in method:
        return False
    if "MAD4B_SCP_Approval_Impact_Binding::build(" not in method:
        return False
    if "return hash( 'sha256', $canonical );" not in method:
        return False
    return True


class BreakglassCanonicalOriginContract(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = SOURCE.read_text(encoding="utf-8")
        cls.e2e = E2E.read_text(encoding="utf-8")

    def test_exact_source_keeps_enrolled_origin_revision_and_digest(self):
        self.assertTrue(has_exact_enrolled_breakglass_binding(self.source))

    def test_request_scheme_coercion_never_replaces_enrolled_origin(self):
        method = approval_method(self.source)
        self.assertIn("$site = $profile_binding['origin'];", method)
        self.assertIn("$site = function_exists( 'site_url' ) ? site_url() : '';", method)
        self.assertEqual(method.count("} elseif ( 'breakglass' === $ticket_class"), 1)

    def test_real_http_fixture_proves_scheme_stability_and_foreign_origin_denial(self):
        for evidence in (
            "CLI HTTP scheme coercion changed the exact enrolled Breakglass ticket hash.",
            "Foreign site origin could mint a Breakglass approval hash.",
            "MAD4B_SCP_Approval_Tickets::canonical_payload_hash(",
            "MAD4B_SCP_Approval_Tickets::create_pending(",
            "'mad4b_approval_site_profile_drift'",
            "One-time Breakglass approval replay was accepted.",
        ):
            with self.subTest(evidence=evidence):
                self.assertIn(evidence, self.e2e)

    def test_negative_source_mutations_fail_closed(self):
        replacements = [
            ("MAD4B_SCP_Site_Profile::origin_enrolled()", "true"),
            ("MAD4B_SCP_Site_Profile::site_urls_match_enrollment()", "true"),
            ("self::profile_snapshot( true )", "self::profile_snapshot( false )"),
            ("$site = $profile_binding['origin'];", "$site = site_url();"),
            ("'profile_digest' => $profile_binding['profile_digest']", ""),
            ("'profile_revision' => $profile_binding['profile_revision']", ""),
            ("'mad4b_approval_site_profile_drift'", "'allowed'"),
        ]
        for old, new in replacements:
            self.assertIn(old, self.source)
            mutated = self.source.replace(old, new, 1)
            with self.subTest(mutation=old):
                self.assertFalse(has_exact_enrolled_breakglass_binding(mutated))


if __name__ == "__main__":
    unittest.main()
