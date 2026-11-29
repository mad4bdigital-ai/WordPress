"""Offline scoped credential lifecycle. Not wired to production Gateway."""
import hashlib
import hmac
import secrets
import time

TOKEN_BYTES = 32
TOKEN_LIFETIME = 86400

class CredentialStore:
    def __init__(self, db, clock=time.time):
        self.db, self.clock = db, clock
        self.db.execute('''CREATE TABLE IF NOT EXISTS scoped_credentials (
            token_hash TEXT PRIMARY KEY, enrollment_id TEXT NOT NULL,
            scope TEXT NOT NULL, issued_at INTEGER NOT NULL,
            expires_at INTEGER NOT NULL, revoked_at INTEGER)''')
        self.db.commit()

    def issue(self, enrollment_id, scope='firecrawl.scrape'):
        if scope != 'firecrawl.scrape':
            raise ValueError('unsupported scope')
        now = int(self.clock())
        token = secrets.token_urlsafe(TOKEN_BYTES)
        digest = hashlib.sha256(token.encode()).hexdigest()
        with self.db:
            row = self.db.execute('SELECT state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
            if not row or row[0] != 'APPROVED':
                raise PermissionError('installation not approved')
            self.db.execute('''INSERT INTO scoped_credentials
                (token_hash,enrollment_id,scope,issued_at,expires_at,revoked_at)
                VALUES (?,?,?,?,?,NULL)''', (digest, enrollment_id, scope, now, now+TOKEN_LIFETIME))
        return token

    def check(self, token, enrollment_id, scope='firecrawl.scrape'):
        if not isinstance(token, str) or len(token) != 43:
            return False
        digest = hashlib.sha256(token.encode()).hexdigest()
        row = self.db.execute('''SELECT c.enrollment_id,c.scope,c.expires_at,c.revoked_at,e.state
            FROM scoped_credentials c JOIN enrollments e ON c.enrollment_id=e.id
            WHERE c.token_hash=?''', (digest,)).fetchone()
        return bool(row and hmac.compare_digest(row[0], enrollment_id) and
                    hmac.compare_digest(row[1], scope) and row[2] > int(self.clock()) and
                    row[3] is None and row[4] == 'APPROVED')

    def revoke(self, enrollment_id):
        with self.db:
            cursor = self.db.execute('''UPDATE scoped_credentials SET revoked_at=?
                WHERE enrollment_id=? AND revoked_at IS NULL''', (int(self.clock()), enrollment_id))
        return cursor.rowcount

    def rotate(self, enrollment_id):
        """Replace credentials atomically; rollback revocation on insertion failure."""
        now = int(self.clock())
        token = secrets.token_urlsafe(TOKEN_BYTES)
        digest = hashlib.sha256(token.encode()).hexdigest()
        with self.db:
            row = self.db.execute('SELECT state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
            if not row or row[0] != 'APPROVED':
                raise PermissionError('installation not approved')
            self.db.execute('UPDATE scoped_credentials SET revoked_at=? WHERE enrollment_id=? AND revoked_at IS NULL', (now, enrollment_id))
            self.db.execute('INSERT INTO scoped_credentials (token_hash,enrollment_id,scope,issued_at,expires_at,revoked_at) VALUES (?,?,?,?,?,NULL)', (digest,enrollment_id,'firecrawl.scrape',now,now+TOKEN_LIFETIME))
        return token
