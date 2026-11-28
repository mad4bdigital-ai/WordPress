#!/usr/bin/env python3
"""Environment-neutral public HTTP and MCP denial observations.

Configured identity is not signed enrollment. Only public HTTPS is supported
by this external transport. Private Local targets require the native runner.
Negative POST cases are limited to configured Staging, with no real credentials.
"""
import json
import os
import runpy
import socket
import time
import urllib.parse
from pathlib import Path

ROOT = Path(__file__).resolve().parents[4]
shared = runpy.run_path(str(ROOT / "tools/staging-public-http-smoke.py"))
MCP_PATH = "/wp-json/mcp/mad4b-chatgpt"
DISCOVERY_PATH = "/.well-known/oauth-protected-resource" + MCP_PATH

def jsonrpc(method, params):
    return {"jsonrpc": "2.0", "id": 431, "method": method, "params": params}

def observe(target, transport=None):
    site = target["origin"]
    host = urllib.parse.urlsplit(site).hostname
    MCP, DISCOVERY = site + MCP_PATH, site + DISCOVERY_PATH
    environment = target["environment"]
    if environment not in ("local", "development", "staging", "production"):
        raise ValueError("Unknown environment")
    calls = []
    def call(label, path, expected, *, method="GET", body=None, bearer=None):
        if method not in ("GET", "POST") or (method == "POST" and
                (environment != "staging" or path != MCP_PATH or expected != 401)):
            raise ValueError("Operation outside environment observation scope")
        if bearer not in (None, "Bearer definitely-not-a-jwt", "Basic deliberately-invalid"):
            raise ValueError("Real credentials are not accepted")
        if not path.startswith("/") or path.startswith("//"):
            raise ValueError("Exact relative path required")
        headers = {"User-Agent": "MAD4B-Environment-Operations-Contract/1.0",
                   "Accept": "application/json, text/event-stream"}
        if body is not None:
            headers["Content-Type"] = "application/json"
        if bearer is not None:
            headers["Authorization"] = bearer
        encoded = json.dumps(body, separators=(",", ":")).encode() if body is not None else None
        start = time.monotonic()
        for attempt in range(2 if method == "GET" else 1):
            client = None
            try:
                if transport is not None:
                    status, data, response_headers = transport(target, method, path, headers, encoded)
                else:
                    client = shared["PinnedHTTPSConnection"](host, shared["public_endpoint"](host))
                    client.timeout = 18
                    client.request(method, path, body=encoded, headers=headers)
                    response = client.getresponse()
                    status, data, response_headers = response.status, response.read(2_000_000), response.headers
                break
            except (TimeoutError, socket.timeout):
                if method != "GET" or attempt:
                    raise
            finally:
                if client is not None:
                    client.close()
        print(f"{target['id']} {label}: HTTP {status}, {time.monotonic()-start:.3f}s", flush=True)
        calls.append({"label": label, "method": method, "http_status": status})
        if status != expected:
            raise AssertionError(f"{label}: expected HTTP {expected}, got {status}")
        try:
            payload = json.loads(data)
        except (ValueError, UnicodeDecodeError):
            payload = {}
        return payload, response_headers

    def challenge(headers, label):
        value = headers.get("WWW-Authenticate", "")
        if not value.startswith("Bearer ") or DISCOVERY not in value:
            raise AssertionError(f"{label}: missing canonical WWW-Authenticate metadata challenge")

    call("WordPress home", "/", 200)
    call("REST discovery", "/wp-json/", 200)
    for label, route in (
        ("Public posts query", "/wp-json/wp/v2/posts?per_page=1&_fields=id,type,status"),
        ("Public pages query", "/wp-json/wp/v2/pages?per_page=1&_fields=id,type,status"),
    ):
        result, _ = call(label, route, 200)
        assert isinstance(result, list), f"{label}: unexpected response type"

    # The legacy mad4b-read facade is registered but not materialized on the
    # enrolled Staging runtime. Test the active ChatGPT MCP resource instead:
    # missing authentication must still be denied with OAuth Bearer challenge.
    _, headers = call("Anonymous ChatGPT resource", "/wp-json/mcp/mad4b-chatgpt", 401)
    challenge(headers, "GET resource")
    resource, _ = call("RFC9728 OAuth resource discovery",
                        "/.well-known/oauth-protected-resource/wp-json/mcp/mad4b-chatgpt", 200)
    assert resource.get("resource") == MCP, "Discovery identifies the wrong resource"
    assert resource.get("authorization_servers"), "No authorization server advertised"
    assert "mad4b:read" in resource.get("scopes_supported", []), "Read scope absent"
    internal, _ = call("Internal OAuth resource metadata",
                       "/wp-json/mad4b/v1/oauth-protected-resource", 200)
    assert internal.get("resource") == MCP, "Internal OAuth metadata resource mismatch"
    if environment == "staging":
        for label, m, params, token in (
            ("No bearer tools/list", "tools/list", {}, None),
            ("Malformed bearer tools/list", "tools/list", {}, "Bearer definitely-not-a-jwt"),
            ("Wrong authorization scheme", "tools/list", {}, "Basic deliberately-invalid"),
            ("No bearer tools/call", "tools/call",
             {"name": "mad4b-write-execute", "arguments": {}}, None),
        ):
            result, headers = call(
                label, "/wp-json/mcp/mad4b-chatgpt", 401,
                method="POST", body=jsonrpc(m, params), bearer=token
            )
            challenge(headers, label)
            if result.get("error") not in (
                "mad4b_oauth_bearer_required",
                "mad4b_oauth_bearer_malformed",
                "mad4b_oauth_jwt_header_invalid",
                "mad4b_oauth_jwt_malformed",
                "mad4b_oauth_jwt_decode_failed",
            ):
                raise AssertionError(f"{label}: unexpected auth error {result.get('error')!r}")
    return {"site_id": target["id"], "environment": environment,
            "observations": calls, "negative_post_suite_executed": environment == "staging",
            "site_acceptance_certified": False, "authority_granted": False,
            "production_mutation_authorized": False}

def main(raw, transport=None):
    targets = shared["environment_operations_targets"](raw)
    if not targets:
        print("NOT_CONFIGURED: no environment targets; zero network requests")
        return []
    return [observe(target, transport) for target in targets]

if __name__ == "__main__":
    records = main(os.environ.get("MAD4B_ENVIRONMENT_OPERATIONS_TARGETS_JSON", ""))
    Path("environment-operations-observations.json").write_text(json.dumps({
        "contract": "mad4b.environment-operations-observations.v1",
        "configuration_state": "configured" if records else "not_configured",
        "site_acceptance_certified": False, "authority_granted": False,
        "records": records,
    }, indent=2) + "\n")
    if records:
        print("ENVIRONMENT_OPERATIONS_HTTP: PASS (observations only)")
