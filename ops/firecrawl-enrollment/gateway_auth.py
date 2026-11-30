"""Offline token-to-gateway authorization policy; not deployed to Nginx."""
import hashlib
import hmac
import re
import time

TOKEN_PATTERN = re.compile(r'^[A-Za-z0-9_-]{43}$')
ALLOWED_METHOD = 'POST'
ALLOWED_PATH = '/v1/scrape'

class GatewayAuthorizer:
    def __init__(self, db, clock=time.time):
        self.db, self.clock = db, clock

    def authorize(self, method, path, authorization):
        """Return installation ID or None. Never return or log raw bearer tokens."""
        if method != ALLOWED_METHOD or path != ALLOWED_PATH:
            return None
        if not isinstance(authorization, str) or not authorization.startswith('Bearer '):
            return None
        token = authorization[7:]
        if not TOKEN_PATTERN.fullmatch(token):
            return None
        digest = hashlib.sha256(token.encode('ascii')).hexdigest()
        row = self.db.execute('''SELECT c.enrollment_id,c.scope,c.expires_at,c.revoked_at,e.state
            FROM scoped_credentials c JOIN enrollments e ON e.id=c.enrollment_id
            WHERE c.token_hash=?''', (digest,)).fetchone()
        if not row or row[2] <= int(self.clock()) or row[3] is not None or row[4] != 'APPROVED':
            return None
        if not hmac.compare_digest(row[1], 'firecrawl.scrape'):
            return None
        return row[0]
