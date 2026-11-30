"""Loopback-only enrollment API prototype; no approval or credential issuance routes."""
import json
import time
from collections import deque
import sqlite3
from http.server import BaseHTTPRequestHandler, HTTPServer
from urllib.parse import urlsplit
from issuer import Issuer
from credentials import CredentialStore
from credential_claim import CredentialClaim

MAX_BODY = 1024
MAX_REQUESTS_PER_WINDOW = 30
WINDOW_SECONDS = 60

class BoundedRequestGate:
    """Process-local admission bound; deployment still requires edge rate limits."""
    def __init__(self, clock=time.monotonic):
        self.clock = clock
        self.events = deque()

    def allow(self):
        now = self.clock()
        while self.events and now - self.events[0] >= WINDOW_SECONDS:
            self.events.popleft()
        if len(self.events) >= MAX_REQUESTS_PER_WINDOW:
            return False
        self.events.append(now)
        return True


class EnrollmentHandler(BaseHTTPRequestHandler):
    issuer = None
    request_gate = None
    claims = None

    def log_message(self, format, *args):
        pass  # Never log enrollment payloads or signatures.

    def reply(self, status, data):
        body = json.dumps(data, separators=(',', ':')).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Cache-Control', 'no-store')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_POST(self):
        parsed = urlsplit(self.path)
        path = parsed.path
        if parsed.query or parsed.fragment:
            return self.reply(400, {'error':'invalid_path'})
        parts = path.split('/')
        action = parts[4] if len(parts) == 5 and parts[:3] == ['', 'v1', 'consumer-enrollments'] and parts[3] else None
        if path != '/v1/consumer-enrollments' and action not in ('prove', 'credential-challenge', 'credential-claim'):
            return self.reply(404, {'error':'not_found'})
        if not self.request_gate.allow():
            return self.reply(429, {'error':'rate_limited'})
        try:
            size = int(self.headers.get('Content-Length', '-1'))
            if not 0 < size <= MAX_BODY:
                return self.reply(413, {'error':'invalid_body_size'})
            payload = json.loads(self.rfile.read(size))
            if not isinstance(payload, dict):
                return self.reply(400, {'error':'invalid_payload'})
            if path == '/v1/consumer-enrollments':
                if set(payload) != {'public_key'}:
                    return self.reply(400, {'error':'invalid_payload'})
                result = self.issuer.begin(payload['public_key'])
                return self.reply(202, result)
            if action in ('credential-challenge', 'credential-claim'):
                if self.claims is None:
                    return self.reply(404, {'error':'not_found'})
                if action == 'credential-challenge':
                    if payload:
                        return self.reply(400, {'error':'invalid_payload'})
                    challenge = self.claims.begin(parts[3])
                    return self.reply(202, {'challenge':challenge}) if challenge else self.reply(403, {'error':'claim_unavailable'})
                if set(payload) != {'signature'}:
                    return self.reply(400, {'error':'invalid_payload'})
                token = self.claims.claim(parts[3], payload['signature'])
                return self.reply(200, {'access_token':token,'token_type':'Bearer','expires_in':86400}) if token else self.reply(403, {'error':'claim_rejected'})
            if action != 'prove' or set(payload) != {'signature'}:
                return self.reply(400, {'error':'invalid_payload'})
            ok = self.issuer.prove(parts[3], payload['signature'])
            return self.reply(202 if ok else 403, {'state':'VERIFIED_PENDING_APPROVAL'} if ok else {'error':'proof_rejected'})
        except (ValueError, TypeError, UnicodeDecodeError, json.JSONDecodeError):
            return self.reply(400, {'error':'invalid_payload'})

    def do_GET(self):
        return self.reply(404, {'error':'not_found'})


def make_server(db_path, port=0, *, enable_credential_claim=False):
    # Prototype server handles one request at a time; connection may be used by its serving thread.
    db = sqlite3.connect(db_path, check_same_thread=False)
    issuer = Issuer(db)
    claims = None
    if enable_credential_claim:
        CredentialStore(db)
        claims = CredentialClaim(db)
    handler = type('BoundEnrollmentHandler', (EnrollmentHandler,), {'issuer': issuer, 'request_gate': BoundedRequestGate(), 'claims': claims})
    return HTTPServer(('127.0.0.1', port), handler), db

if __name__ == '__main__':
    raise SystemExit('Prototype only: import make_server() in a local test; do not expose a public listener.')
