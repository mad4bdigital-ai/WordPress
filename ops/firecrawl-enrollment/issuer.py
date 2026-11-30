"""Offline enrollment state machine. No HTTP listener or credential issuance.

A successful signature proves possession of an installation key, NOT site ownership.
"""
import base64
import hashlib
import secrets
import sqlite3
import time
from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey

CHALLENGE_TTL = 300
CHALLENGE_RETRY_SECONDS = 30

def decode64(value):
    if not isinstance(value, str) or len(value) > 128:
        raise ValueError('invalid key or signature')
    raw = base64.b64decode(value, validate=True)
    return raw

class Issuer:
    def __init__(self, db, clock=time.time):
        self.db, self.clock = db, clock
        db.execute('''CREATE TABLE IF NOT EXISTS enrollments (
            id TEXT PRIMARY KEY, fingerprint TEXT NOT NULL UNIQUE,
            public_key BLOB NOT NULL, challenge TEXT NOT NULL,
            expires_at INTEGER NOT NULL, state TEXT NOT NULL,
            approved_at INTEGER)''')
        db.commit()

    def begin(self, public_key_b64):
        public_key = decode64(public_key_b64)
        if len(public_key) != 32:
            raise ValueError('invalid public key')
        Ed25519PublicKey.from_public_bytes(public_key)
        fingerprint = hashlib.sha256(public_key).hexdigest()
        challenge = secrets.token_urlsafe(32)
        now = int(self.clock())
        with self.db:
            row = self.db.execute('SELECT id,state FROM enrollments WHERE fingerprint=?', (fingerprint,)).fetchone()
            if row and row[1] in ('VERIFIED_PENDING_APPROVAL', 'APPROVED', 'REVOKED'):
                return {'id': row[0], 'state': row[1], 'challenge': None}
            if row:
                existing = self.db.execute('SELECT expires_at FROM enrollments WHERE id=?', (row[0],)).fetchone()
                if existing and existing[0] - now > CHALLENGE_TTL - CHALLENGE_RETRY_SECONDS:
                    return {'id': row[0], 'state': 'CHALLENGED', 'challenge': None}
            enrollment_id = row[0] if row else secrets.token_urlsafe(24)
            self.db.execute('''INSERT INTO enrollments (id,fingerprint,public_key,challenge,expires_at,state)
                VALUES (?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET
                challenge=excluded.challenge,expires_at=excluded.expires_at,state=excluded.state''',
                (enrollment_id, fingerprint, public_key, challenge, now + CHALLENGE_TTL, 'CHALLENGED'))
        return {'id': enrollment_id, 'state': 'CHALLENGED', 'challenge': challenge}

    def prove(self, enrollment_id, signature_b64):
        signature = decode64(signature_b64)
        if len(signature) != 64:
            return False
        with self.db:
            row = self.db.execute('SELECT public_key,challenge,expires_at,state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
            if not row or row[3] != 'CHALLENGED' or int(self.clock()) >= row[2]:
                return False
            try:
                Ed25519PublicKey.from_public_bytes(row[0]).verify(signature, ('mad4b-enroll-v1:'+enrollment_id+':'+row[1]).encode())
            except InvalidSignature:
                return False
            self.db.execute('UPDATE enrollments SET state=?,challenge=? WHERE id=? AND state=?',
                            ('VERIFIED_PENDING_APPROVAL', '', enrollment_id, 'CHALLENGED'))
            return True

    def status(self, enrollment_id):
        row = self.db.execute('SELECT state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
        return row[0] if row else 'UNKNOWN'

    def approve(self, enrollment_id, *, verified_site_control=False, authorized_reviewer=False):
        """Called only by a separately authenticated approval workflow."""
        if not (verified_site_control and authorized_reviewer):
            return False
        with self.db:
            cursor = self.db.execute('UPDATE enrollments SET state=?,approved_at=? WHERE id=? AND state=?',
                ('APPROVED', int(self.clock()), enrollment_id, 'VERIFIED_PENDING_APPROVAL'))
            return cursor.rowcount == 1

    def revoke(self, enrollment_id):
        """Revoke the installation and all issued credentials in one transaction."""
        with self.db:
            cursor = self.db.execute("UPDATE enrollments SET state='REVOKED' WHERE id=? AND state='APPROVED'", (enrollment_id,))
            if cursor.rowcount:
                exists = self.db.execute("SELECT 1 FROM sqlite_master WHERE type='table' AND name='scoped_credentials'").fetchone()
                if exists:
                    self.db.execute('UPDATE scoped_credentials SET revoked_at=? WHERE enrollment_id=? AND revoked_at IS NULL',
                                    (int(self.clock()), enrollment_id))
            return cursor.rowcount == 1
