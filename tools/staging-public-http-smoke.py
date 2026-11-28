#!/usr/bin/env python3
"""Explicitly configured public HTTPS GET observations; no default sites or acceptance claims."""
import argparse
import http.client
import hashlib
import ipaddress
import json
import os
import re
import socket
import ssl
import sys
import time
import urllib.parse
from html.parser import HTMLParser
from pathlib import Path

MAX_BODY = 200_000
MAX_TARGETS = 5
MAX_REQUESTS = 20
DEFAULT_ROUTES = (("homepage", "/"), ("rest_root", "/wp-json/"), ("robots", "/robots.txt"))


def validate_targets(value, *, environments=('staging',)):
    if not isinstance(value, list) or len(value) > MAX_TARGETS:
        raise ValueError("Expected at most five explicitly approved targets")
    ids, origins, result, total = set(), set(), [], 0
    for item in value:
        if not isinstance(item, dict) or set(item) - {"id", "origin", "environment", "routes"}:
            raise ValueError("Invalid target fields")
        ident, origin = item.get("id"), item.get("origin")
        if not isinstance(ident, str) or not re.fullmatch(r"[a-z][a-z0-9_-]{0,39}", ident) or ident in ids:
            raise ValueError("Unique safe target ID required")
        if item.get("environment") not in environments or not isinstance(origin, str):
            raise ValueError("Explicit supported environment identity required")
        u = urllib.parse.urlsplit(origin)
        if (u.scheme != "https" or not u.hostname or u.netloc != u.hostname
                or u.path or u.query or u.fragment or origin != "https://" + u.hostname
                or not re.fullmatch(r"[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?", u.hostname)
                or ".." in u.hostname or origin in origins):
            raise ValueError("Exact HTTPS origin without credentials, port or path required")
        routes = item.get("routes", [list(r) for r in DEFAULT_ROUTES])
        if not isinstance(routes, list) or not 1 <= len(routes) <= 6:
            raise ValueError("One to six explicitly approved public routes required")
        clean, labels, paths = [], set(), set()
        for route in routes:
            if not isinstance(route, (list, tuple)) or len(route) != 2:
                raise ValueError("Route must contain a label and relative path")
            label, path = route
            if not isinstance(label, str) or not re.fullmatch(r"[a-z][a-z0-9_-]{0,39}", label) or label in labels:
                raise ValueError("Invalid or duplicate route label")
            if (not isinstance(path, str) or not re.fullmatch(r"/[A-Za-z0-9/_.-]*", path)
                    or "//" in path or any(part in (".", "..") for part in path.split("/")) or path in paths or len(path) > 240
                    or path.startswith(("/wp-admin", "/wp-login", "/wp-cron", "/xmlrpc"))):
                raise ValueError("Bounded public relative paths only; no admin, query, fragment or escapes")
            labels.add(label); paths.add(path); clean.append((label, path))
        total += len(clean)
        if total > MAX_REQUESTS:
            raise ValueError("Request budget exceeded")
        ids.add(ident); origins.add(origin)
        result.append({"id": ident, "origin": origin, "environment": item["environment"], "routes": clean})
    return result


def environment_operations_targets(raw):
    """Read-only projection of configured environment identities, not enrollment."""
    if not isinstance(raw, str) or len(raw) > 16384:
        raise ValueError("Target configuration exceeds size limit")
    data = json.loads(raw or "[]")
    if not isinstance(data, list) or any(not isinstance(row, dict) or "routes" in row for row in data):
        raise ValueError("Operations inventory requires explicit environment identities only")
    return validate_targets(data, environments=("local", "development", "staging", "production"))

def registry_operations_inventory(payload):
    """Project the ORIGINAL admin-only V2 REST readback into reviewable batches.

    A readback is input evidence, not authenticated by this pure converter.
    No request is sent; no credentials, profile digests or grants are exported.
    The caller must independently approve targets before a live probe.
    """
    if (not isinstance(payload, dict)
            or payload.get("contract") != "mad4b.company.environment-registry.v2"
            or payload.get("live") is not True
            or not isinstance(payload.get("companies"), dict)):
        raise ValueError("Original live Company Environment Registry V2 readback required")
    candidates, excluded, origins = [], [], set()
    for company, entry in sorted(payload["companies"].items()):
        if (not isinstance(company, str) or not re.fullmatch(r"[a-z][a-z0-9-]{2,47}", company)
                or not isinstance(entry, dict) or entry.get("company_id") != company
                or not isinstance(entry.get("environments"), dict)):
            raise ValueError("Invalid company registry binding")
        for env, row in sorted(entry["environments"].items()):
            if (env not in ("local", "development", "staging", "production")
                    or not isinstance(row, dict) or row.get("company_id") != company
                    or row.get("environment") != env):
                raise ValueError("Invalid environment registry binding")
            ident = "site-" + hashlib.sha256((company + ":" + env).encode()).hexdigest()[:24]
            origin = row.get("canonical_origin")
            # Validate even excluded entries so a malformed registry never
            # silently yields a partial set of otherwise plausible targets.
            target = {"id": ident, "origin": origin, "environment": env}
            validate_targets([target], environments=("local", "development", "staging", "production"))
            if origin in origins:
                raise ValueError("Canonical origin appears under multiple environment identities")
            origins.add(origin)
            evidence = row.get("identity_evidence")
            caps = row.get("capabilities")
            identity = caps.get("identity.read") if isinstance(caps, dict) else None
            uuid = row.get("site_uuid")
            if (not isinstance(evidence, dict) or not isinstance(identity, dict)
                    or identity.get("candidate_available") is not True
                    or not isinstance(uuid, str)
                    or not re.fullmatch(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}", uuid, re.I)):
                excluded.append({"id": ident, "environment": env, "reason": "identity_candidate_missing"})
                continue
            candidates.append(target)
    batches = [candidates[i:i + MAX_TARGETS] for i in range(0, len(candidates), MAX_TARGETS)]
    for batch in batches:
        environment_operations_targets(json.dumps(batch))
    return {"contract": "mad4b.environment-operations-inventory-projection.v1",
            "source_contract": payload["contract"], "candidate_count": len(candidates),
            "target_batches": batches, "excluded": excluded,
            "source_authentication_verified": False, "review_required": True,
            "authorizing": False, "site_acceptance_certified": False,
            "network_requests_performed": False, "mutation_performed": False}

def deployment_target(raw, target_id):
    """Choose one exact configured identity for a read-only release observation."""
    targets = environment_operations_targets(raw)
    if not isinstance(target_id, str) or not target_id:
        raise ValueError("Explicit deployment target ID required")
    matches = [row for row in targets if row["id"] == target_id]
    if len(matches) != 1:
        raise ValueError("Deployment target is not in the configured inventory")
    row = matches[0]
    return {"id": row["id"], "origin": row["origin"], "environment": row["environment"]}

def readiness_matrix(raw):
    """Resolve explicitly configured targets for the fixed REST/OAuth suite.

    This purpose-specific inventory does not inherit arbitrary public routes.
    Validation happens before any DNS or HTTP request.
    """
    if not isinstance(raw, str) or len(raw) > 16384:
        raise ValueError("Target configuration exceeds size limit")
    data = json.loads(raw or "[]")
    if not isinstance(data, list) or any(not isinstance(row, dict) or "routes" in row for row in data):
        raise ValueError("Readiness inventory must contain only explicit site identities")
    targets = validate_targets(data)
    return [{"id": row["id"], "host": urllib.parse.urlsplit(row["origin"]).hostname}
            for row in targets]


def public_endpoint(host):
    rows = socket.getaddrinfo(host, 443, type=socket.SOCK_STREAM)
    addresses = [row[4][0] for row in rows]
    if not addresses or any(not ipaddress.ip_address(ip).is_global for ip in addresses):
        raise ValueError("Public DNS addresses required")
    return addresses[0]


class PinnedHTTPSConnection(http.client.HTTPSConnection):
    """Pin the validated address while retaining TLS hostname verification."""
    def __init__(self, host, address):
        super().__init__(host, timeout=12, context=ssl.create_default_context())
        self.address = address

    def connect(self):
        sock = socket.create_connection((self.address, 443), self.timeout)
        try:
            self.sock = self._context.wrap_socket(sock, server_hostname=self.host)
        except Exception:
            sock.close()
            raise


class LinkMetadata(HTMLParser):
    def __init__(self):
        super().__init__()
        self.canonicals = []
        self.hreflang = []
        self.robots = []

    def handle_starttag(self, tag, attrs):
        if tag.lower() not in ("link", "meta"):
            return
        a = dict((k.lower(), v or "") for k, v in attrs)
        if tag.lower() == "link":
            rel = a.get("rel", "").lower().split()
            if "canonical" in rel:
                self.canonicals.append(a.get("href", "")[:1000])
            if "alternate" in rel and a.get("hreflang"):
                self.hreflang.append(a["hreflang"][:40])
        elif a.get("name", "").lower() == "robots":
            self.robots.append(a.get("content", "")[:180])


class DiagnosticText(HTMLParser):
    """Inspect rendered text, excluding scripts/styles and HTML comments."""
    def __init__(self):
        super().__init__()
        self.parts, self.hidden = [], 0

    def handle_starttag(self, tag, attrs):
        if tag.lower() in ("script", "style"):
            self.hidden += 1

    def handle_endtag(self, tag):
        if tag.lower() in ("script", "style"):
            self.hidden = max(0, self.hidden - 1)

    def handle_data(self, data):
        if not self.hidden:
            self.parts.append(data)


def runtime_diagnostics(body):
    # Require PHP's source/line suffix, rather than treating ordinary business
    # copy such as "Warning: limited availability" as a runtime error.
    parser = DiagnosticText()
    parser.feed(body.decode("utf-8", "replace"))
    text = re.sub(r"\s+", " ", " ".join(parser.parts))
    pattern = (r"\b(Deprecated|Warning|Notice|Fatal error|Parse error|Recoverable fatal error|Strict Standards)"
               r"\s*:\s*.{0,1800}?\s+in\s+(?:[A-Za-z]:[\\/]|/|phar://)"
               r".{1,1000}?\s+on\s+line\s+\d+")
    counts = {}
    for match in re.finditer(pattern, text, re.I):
        severity = re.sub(r"\s+", "_", match.group(1).lower())
        counts[severity] = counts.get(severity, 0) + 1
    # Never return messages, paths, line text, tokens or the response body.
    return {"observed_count": sum(counts.values()), "severity_counts": counts}


def probe_exit_status(records):
    """Fail on observed errors only; this never certifies unobserved behavior."""
    return int(any(row.get("observed_issues") for record in records
                   for row in record["observations"]))


def fetch(label, path, *, target):
    # Validate at the I/O boundary too; callers cannot substitute a route/origin.
    approved = validate_targets([target])[0]
    if (label, path) not in approved["routes"]:
        raise ValueError("Route not in this target's approved scope")
    host = urllib.parse.urlsplit(approved["origin"]).hostname
    start, code, body, headers, error_class = time.monotonic(), 0, b"", {}, ""
    client = None
    try:
        client = PinnedHTTPSConnection(host, public_endpoint(host))
        client.request("GET", path, headers={"User-Agent": "MAD4B-Staging-ReadOnly/2.0",
                       "Accept": "text/html,application/json;q=0.8", "Cache-Control": "no-cache, no-store"})
        response = client.getresponse()
        code, body, headers = response.status, response.read(MAX_BODY + 1), dict(response.getheaders())
    except Exception as exc:
        error_class = type(exc).__name__[:90]
    finally:
        if client is not None:
            client.close()
    low = {k.lower(): v for k, v in headers.items()}
    truncated, body = len(body) > MAX_BODY, body[:MAX_BODY]
    parsed = LinkMetadata()
    diagnostics = {"observed_count": 0, "severity_counts": {}}
    inspection_error = ""
    try:
        if "text/html" in low.get("content-type", "").lower() and body:
            parsed.feed(body.decode("utf-8", "replace"))
        diagnostics = runtime_diagnostics(body)
    except Exception as exc:
        inspection_error = type(exc).__name__[:90]
    json_state = "not_json"
    if "json" in low.get("content-type", "").lower():
        json_state = "deferred_body_budget" if truncated else "valid"
        if not truncated:
            try:
                json.loads(body)
            except (ValueError, UnicodeError):
                json_state = "invalid"
    challenge = bool(re.search(b"hcdn-cgi/jschallenge|Checking your browser before accessing", body[:2500], re.I))
    issues = []
    if error_class: issues.append("transport_error")
    if not 200 <= code < 300: issues.append("http_status_not_success")
    if challenge: issues.append("browser_challenge")
    if diagnostics["observed_count"]: issues.append("php_diagnostic_output")
    if json_state == "invalid": issues.append("invalid_json_response")
    if inspection_error: issues.append("body_inspection_failed")
    row = {"route": label, "http_status": code,
           "elapsed_ms": round((time.monotonic() - start) * 1000, 1), "error_class": error_class,
           "content_type": low.get("content-type", "").split(";")[0][:80],
           "cache_headers_present": any(k in low for k in ("x-hcdn-cache-status", "x-litespeed-cache", "x-cache")),
           "hcdn_challenge": challenge,
           "runtime_diagnostics": diagnostics, "observed_issues": issues,
           "body_scan_complete": not truncated and not error_class and not inspection_error,
           "body_scan_bytes": len(body), "body_scan_limit": MAX_BODY,
           "json_inspection_state": json_state,
           "canonical_count": len(parsed.canonicals),
           "canonical_same_origin": bool(parsed.canonicals) and all(urllib.parse.urlsplit(h).hostname == host for h in parsed.canonicals),
           "hreflang_count": len(parsed.hreflang), "hreflang_languages": sorted(set(parsed.hreflang))[:15],
           "robots_meta_present": bool(parsed.robots), "response_body_retained": False}
    print(f"{label}: HTTP {code} error={error_class or 'none'} issues={','.join(issues) or 'none_observed'}")
    return row


def main(targets, output_dir="."):
    targets = validate_targets(targets)  # Validate the entire batch before any request.
    if not targets:
        print("NOT_CONFIGURED: no approved targets; zero network requests")
        return []
    folder = Path(output_dir)
    folder.mkdir(parents=True, exist_ok=True)
    records = []
    for target in targets:
        record = {"contract": "mad4b.staging-external-public-smoke.v3", "site": target["origin"],
                  "site_id": target["id"], "scope": "configured_origin_public_https_only",
                  "mutation_performed": False, "read_only": True, "browser_runtime_executed": False,
                  "site_acceptance_certified": False, "authority_granted": False, "seo_publication_performed": False,
                  "observations": [fetch(label, path, target=target) for label, path in target["routes"]]}
        (folder / (target["id"] + "-staging-public-smoke.json")).write_text(json.dumps(record, indent=2) + "\n")
        records.append(record)
    print("EVIDENCE_ONLY: observations do not authorize Staging or Production")
    return records


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output-dir", default=".")
    parser.add_argument("--project-registry-readback", type=Path,
                        help="Offline projection of original admin-only V2 REST JSON; no probes")
    args = parser.parse_args()
    if args.project_registry_readback is not None:
        raw = args.project_registry_readback.read_bytes()
        if len(raw) > 2_000_000:
            raise SystemExit("Registry readback exceeds size limit")
        print(json.dumps(registry_operations_inventory(json.loads(raw)), indent=2))
        sys.exit(0)
    raw = (os.environ.get("MAD4B_STAGING_PUBLIC_PROBE_TARGETS_JSON") or "[]")
    if len(raw) > 16384:
        raise SystemExit("Target configuration exceeds size limit")
    sys.exit(probe_exit_status(main(json.loads(raw), args.output_dir)))
