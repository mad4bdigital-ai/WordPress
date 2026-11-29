"""Offline installation-key-bound, one-time credential claim. No public routes."""
import base64
import binascii
import hashlib
import secrets
import time
from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
from credentials import TOKEN_BYTES, TOKEN_LIFETIME

CLAIM_TTL = 180

class CredentialClaim:
    def __init__(self, db, clock=time.time):
        self.db, self.clock = db, clock
        db.execute('''CREATE TABLE IF NOT EXISTS credential_claims (
            enrollment_id TEXT PRIMARY KEY, challenge TEXT NOT NULL,
            expires_at INTEGER NOT NULL, consumed_at INTEGER)''')
        db.commit()

    def begin(self, enrollment_id):
        now = int(self.clock())
        with self.db:
            row = self.db.execute('SELECT state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
            if not row or row[0] != 'APPROVED':
                return None
            existing = self.db.execute('SELECT expires_at,consumed_at FROM credential_claims WHERE enrollment_id=?', (enrollment_id,)).fetchone()
            if existing and existing[1] is None and existing[0] > now:
                return None
            challenge = secrets.token_urlsafe(32)
            self.db.execute('''INSERT INTO credential_claims VALUES (?,?,?,NULL)
                ON CONFLICT(enrollment_id) DO UPDATE SET challenge=excluded.challenge,
                expires_at=excluded.expires_at,consumed_at=NULL''', (enrollment_id, challenge, now+CLAIM_TTL))
        return challenge

    def claim(self, enrollment_id, signature_b64):
        if not isinstance(signature_b64, str) or len(signature_b64) > 128:
            return None
        try:
            signature = base64.b64decode(signature_b64, validate=True)
        except (ValueError, TypeError, binascii.Error):
            return None
        if len(signature) != 64:
            return None
        now = int(self.clock())
        with self.db:
            row = self.db.execute('''SELECT e.public_key,e.state,c.challenge,c.expires_at,c.consumed_at
                FROM enrollments e JOIN credential_claims c ON c.enrollment_id=e.id
                WHERE e.id=?''', (enrollment_id,)).fetchone()
            if not row or row[1] != 'APPROVED' or row[3] <= now or row[4] is not None:
                return None
            payload = ('mad4b-credential-claim-v1:'+enrollment_id+':'+row[2]).encode()
            try:
                Ed25519PublicKey.from_public_bytes(row[0]).verify(signature, payload)
            except (InvalidSignature, ValueError):
                return None
            cursor = self.db.execute('''UPDATE credential_claims SET consumed_at=?
                WHERE enrollment_id=? AND consumed_at IS NULL AND expires_at>?''', (now,enrollment_id,now))
            if cursor.rowcount != 1:
                return None
            token = secrets.token_urlsafe(TOKEN_BYTES)
            self.db.execute('''INSERT INTO scoped_credentials
                (token_hash,enrollment_id,scope,issued_at,expires_at,revoked_at)
                VALUES (?,?,?,?,?,NULL)''',
                (hashlib.sha256(token.encode()).hexdigest(),enrollment_id,'firecrawl.scrape',now,now+TOKEN_LIFETIME))
            return token
