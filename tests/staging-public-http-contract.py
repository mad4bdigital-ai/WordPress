#!/usr/bin/env python3
"""Hermetic multi-business target scoping and public HTTPS transport contract."""
import contextlib
import copy
import importlib.util
import io
import json
from pathlib import Path
import tempfile

root = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("public_smoke", root / "tools/staging-public-http-smoke.py")
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)
targets = [
    {"id": "retail", "origin": "https://shop.example.org", "environment": "staging",
     "routes": [["catalog", "/products/"]]},
    {"id": "education", "origin": "https://learn.example.net", "environment": "staging",
     "routes": [["courses", "/courses/"]]},
    {"id": "services", "origin": "https://practice.example.com", "environment": "staging"},
]
calls = []
def offline(label, path, *, target):
    calls.append((target["id"], path))
    return {"route": label, "http_status": 503, "response_body_retained": False}
real_fetch = mod.fetch
mod.fetch = offline
with tempfile.TemporaryDirectory() as folder, contextlib.redirect_stdout(io.StringIO()):
    assert mod.main([], folder) == [] and not calls
    records = mod.main(targets, folder)
    assert len(records) == 3 and len(calls) == 5
    for target, record in zip(targets, records):
        assert record["site"] == target["origin"] and record["site_id"] == target["id"]
        assert record["read_only"] is True
        for key in ("mutation_performed", "browser_runtime_executed",
                    "site_acceptance_certified", "authority_granted", "seo_publication_performed"):
            assert record[key] is False
        assert Path(folder, target["id"] + "-staging-public-smoke.json").exists()
    for patch in ({"origin": "http://shop.example.org"}, {"origin": "https://user:pass@shop.example.org"},
                  {"origin": "https://shop.example.org/"}, {"origin": "https://shop.example.org:443"},
                  {"environment": "production"}, {"id": "../escape"},
                  {"routes": [["admin", "/wp-admin/"]]}, {"routes": [["escape", "//foreign.example/"]]},
                  {"routes": [["query", "/?action=delete"]]}, {"routes": [["escape", "/%2fadmin"]]},
                  {"routes": [["traverse", "/one/../two"]]}):
        invalid = dict(targets[0], **patch)
        count = len(calls)
        try:
            mod.main([targets[1], invalid], folder)
        except ValueError:
            pass
        else:
            raise AssertionError(patch)
        assert len(calls) == count, "Entire scope must validate before any network request"
mod.fetch = real_fetch
try:
    mod.fetch("other", "/unapproved", target=targets[0])
except ValueError:
    pass
else:
    raise AssertionError("Unapproved route reached transport")
real_dns = mod.socket.getaddrinfo
for ip in ("127.0.0.1", "10.0.0.2", "169.254.169.254", "::1", "192.0.2.1"):
    mod.socket.getaddrinfo = lambda *a, ip=ip, **k: [(None, None, None, None, (ip, 443))]
    try:
        mod.public_endpoint("public.example")
    except ValueError:
        pass
    else:
        raise AssertionError("Private or non-global endpoint accepted")
mod.socket.getaddrinfo = lambda *a, **k: [(None, None, None, None, ("8.8.8.8", 443))]
assert mod.public_endpoint("public.example") == "8.8.8.8"
mod.socket.getaddrinfo = real_dns
transport = []
class Response:
    status = 302
    def read(self, limit):
        assert limit == mod.MAX_BODY + 1
        return b""
    def getheaders(self):
        return [("Location", "http://127.0.0.1/private")]
class Connection:
    def __init__(self, host, address):
        transport.append((host, address))
    def request(self, method, path, headers):
        assert method == "GET" and path == "/products/"
        assert not any(k.lower() in ("cookie", "authorization") for k in headers)
    def getresponse(self):
        return Response()
    def close(self):
        pass
mod.public_endpoint = lambda host: "8.8.8.8"
mod.PinnedHTTPSConnection = Connection
with contextlib.redirect_stdout(io.StringIO()):
    assert mod.fetch("catalog", "/products/", target=targets[0])["http_status"] == 302
assert len(transport) == 1, "Redirect must never be followed"
assert mod.probe_exit_status([]) == 0
assert mod.probe_exit_status([{"observations": [{"observed_issues": ["php_diagnostic_output"]}]}]) == 1
assert mod.probe_exit_status([{"observations": [{"observed_issues": []}]}]) == 0
# Real response-shape regressions: HTTP 200 is not a clean PHP/JSON response.
for body, expected in (
    (b'<b>Deprecated</b>: Using null as an array offset in <b>/private/site/plugin.php</b> on line <b>113</b>', 1),
    (b'<b>Warning</b>: Array to string conversion in /private/site/tag.php on line 66<br>Warning: Array to string conversion in /private/site/tag.php on line 66', 2),
    (b'Deprecated: Case statements followed by a semicolon (;) are deprecated in C:\\site\\lottie.php on line 519', 1),
    (b'<p>Warning: limited availability. Deprecated products are listed below.</p>', 0),
    (b'<script>"Warning: example in /private/foo.php on line 1"</script><!-- Warning: comment in /foo.php on line 2 -->', 0),
):
    result = mod.runtime_diagnostics(body)
    assert result['observed_count'] == expected, result
    assert '/private' not in json.dumps(result) and 'lottie.php' not in json.dumps(result)
Response.status = 200
Response.getheaders = lambda self: [("Content-Type", "text/html")]
Response.read = lambda self, limit: b'<b>Warning</b>: Array to string conversion in /private/site/plugin.php on line 66'
with contextlib.redirect_stdout(io.StringIO()):
    warning_row = mod.fetch("catalog", "/products/", target=targets[0])
assert warning_row['http_status'] == 200 and warning_row['observed_issues'] == ['php_diagnostic_output']
assert '/private' not in json.dumps(warning_row) and warning_row['response_body_retained'] is False
Response.getheaders = lambda self: [("Content-Type", "application/json")]
Response.read = lambda self, limit: b'<b>Warning</b>: bad output in /site/a.php on line 1 {"ok":true}'
with contextlib.redirect_stdout(io.StringIO()):
    invalid_json = mod.fetch("catalog", "/products/", target=targets[0])
assert 'invalid_json_response' in invalid_json['observed_issues']
Response.read = lambda self, limit: b'x' * limit
with contextlib.redirect_stdout(io.StringIO()):
    bounded = mod.fetch("catalog", "/products/", target=targets[0])
assert bounded['body_scan_complete'] is False and bounded['body_scan_bytes'] == mod.MAX_BODY
assert bounded['json_inspection_state'] == 'deferred_body_budget'
# The fixed REST/OAuth readiness suite has its own explicitly scoped target
# inventory; it shares the same origin validator but never borrows routes.
assert mod.readiness_matrix("") == []
assert mod.readiness_matrix("[]") == []
identities = [{k: v for k, v in target.items() if k != "routes"} for target in targets]
assert mod.readiness_matrix(json.dumps(identities)) == [
    {"id": "retail", "host": "shop.example.org"},
    {"id": "education", "host": "learn.example.net"},
    {"id": "services", "host": "practice.example.com"},
]
for invalid in (targets, [dict(identities[0], environment="production")],
                [dict(identities[0], origin="https://user@shop.example.org")],
                [identities[0], identities[0]], {"id": "not-a-list"}):
    try:
        mod.readiness_matrix(json.dumps(invalid))
    except ValueError:
        pass
    else:
        raise AssertionError("Invalid readiness inventory was accepted")
# Test all four environments using the original operations suite offline.
import runpy
operations = runpy.run_path(str(root / "wp-content/plugins/mad4b-site-control-plane/tests/are-staging-operations-http-contract.py"))
env_targets = [{"id": env, "origin": "https://" + env + ".example.org", "environment": env}
               for env in ("local", "development", "staging", "production")]
seen = []
def operation_fixture(target, method, path, headers, body):
    seen.append((target["environment"], method, path))
    site = target["origin"]
    if path == "/wp-json/mcp/mad4b-chatgpt":
        return 401, b'{"error":"mad4b_oauth_bearer_required"}', {
            "WWW-Authenticate": 'Bearer resource_metadata="' + site + '/.well-known/oauth-protected-resource/wp-json/mcp/mad4b-chatgpt"'}
    if "oauth-protected-resource" in path:
        return 200, json.dumps({"resource": site + "/wp-json/mcp/mad4b-chatgpt",
                                "authorization_servers": [site], "scopes_supported": ["mad4b:read"]}).encode(), {}
    return 200, b"[]", {}
with contextlib.redirect_stdout(io.StringIO()):
    assert operations["main"]("", operation_fixture) == [] and not seen
    env_records = operations["main"](json.dumps(env_targets), operation_fixture)
assert len(env_records) == 4
assert len([row for row in seen if row[1] == "POST"]) == 4
assert all(row[0] == "staging" for row in seen if row[1] == "POST")
assert all(not row["site_acceptance_certified"] and not row["authority_granted"] for row in env_records)
assert len([row for row in seen if row[0] == "production"]) == 7
before = len(seen)
try:
    operations["main"](json.dumps(env_targets + [{"id":"unknown","origin":"https://unknown.example.org","environment":"unknown"}]), operation_fixture)
except ValueError:
    pass
else:
    raise AssertionError("Unknown environment accepted")
assert len(seen) == before
# Original Company Environment Registry V2 shape, independent of company names.
registry = {"contract": "mad4b.company.environment-registry.v2", "live": True, "companies": {}}
for index in range(3):
    company = "fixture-" + str(index)
    rows = {}
    for env in ("local", "development", "staging", "production"):
        rows[env] = {"company_id": company, "environment": env,
                     "canonical_origin": "https://" + company + "-" + env + ".example.org",
                     "site_uuid": "12345678-1234-1234-1234-123456789abc",
                     "identity_evidence": {"source": "fixture", "profile_digest": "never-export-this"},
                     "capabilities": {"identity.read": {"candidate_available": True, "execute_authorized": False}}}
    registry["companies"][company] = {"company_id": company, "environments": rows}
registry["companies"]["fixture-2"]["environments"]["local"]["site_uuid"] = None
projected = mod.registry_operations_inventory(registry)
assert projected["candidate_count"] == 11
assert [len(batch) for batch in projected["target_batches"]] == [5, 5, 1]
assert len(projected["excluded"]) == 1
assert projected["review_required"] is True
assert all(projected[key] is False for key in ("source_authentication_verified", "authorizing",
                                              "site_acceptance_certified", "network_requests_performed",
                                              "mutation_performed"))
assert "never-export-this" not in json.dumps(projected)
for batch in projected["target_batches"]:
    assert len(mod.environment_operations_targets(json.dumps(batch))) == len(batch)
for kind in ("binding", "duplicate", "bad-origin", "snapshot"):
    bad = copy.deepcopy(registry)
    row = bad["companies"]["fixture-0"]["environments"]["staging"]
    if kind == "binding":
        row["environment"] = "production"
    elif kind == "duplicate":
        row["canonical_origin"] = bad["companies"]["fixture-0"]["environments"]["production"]["canonical_origin"]
    elif kind == "bad-origin":
        row["canonical_origin"] = "https://user@example.org"
    else:
        bad["live"] = False
    try:
        mod.registry_operations_inventory(bad)
    except ValueError:
        pass
    else:
        raise AssertionError("Invalid original registry projection: " + kind)
print("ORIGINAL_ENVIRONMENT_REGISTRY_PROJECTION: PASS (bounded batches; no authority or network)")
# Deployment checks consume one exact identity, not an arbitrary caller URL.
for target in env_targets:
    assert mod.deployment_target(json.dumps(env_targets), target["id"]) == target
for raw, ident in (("", "staging"), (json.dumps(env_targets), ""),
                   (json.dumps(env_targets), "unknown"),
                   (json.dumps(env_targets), "https://production.example.org")):
    try:
        mod.deployment_target(raw, ident)
    except ValueError:
        pass
    else:
        raise AssertionError("Invalid deployment target selection")
print("ENVIRONMENT_DEPLOYMENT_TARGET: PASS (all four environments; exact configured identity)")
print("ENVIRONMENT_OPERATIONS_SCOPE: PASS (four environments; negative POST Staging only)")
print("CONFIGURED_STAGING_HTTP: PASS (three business fixtures; no default targets; scoped public GET)")
