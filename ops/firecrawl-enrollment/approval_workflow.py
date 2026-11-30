"""Fail-closed local approval orchestration; no public HTTP endpoint."""
import hashlib
import sqlite3
import time
from https_verifier import fetch_site_evidence
from site_control import canonical_origin

class ApprovalWorkflow:
    def __init__(self, issuer, *, verifier=fetch_site_evidence, reviewer_authority=None, clock=time.time):
        self.issuer, self.verifier, self.clock = issuer, verifier, clock
        self.reviewer_authority = reviewer_authority
        self.db = issuer.db
        self.db.execute('''CREATE TABLE IF NOT EXISTS enrollment_approvals (
            enrollment_id TEXT PRIMARY KEY, origin TEXT NOT NULL,
            reviewer_fingerprint TEXT NOT NULL, evidence_verified_at INTEGER NOT NULL,
            approved_at INTEGER NOT NULL)''')
        self.db.commit()

    def approve(self, enrollment_id, origin, *, reviewer_identity=None, reviewer_authenticated=False):
        # Identity must come from a trusted internal administrative session, never request JSON.
        if not reviewer_authenticated or not isinstance(reviewer_identity, str) or not reviewer_identity.strip():
            raise PermissionError('authenticated reviewer required')
        origin = canonical_origin(origin)
        row = self.db.execute('SELECT public_key,state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
        if not row or row[1] != 'VERIFIED_PENDING_APPROVAL':
            return False
        if not self.verifier(origin, enrollment_id, row[0]):
            return False
        return self._commit_approval(enrollment_id, origin, reviewer_identity)

    def _commit_approval(self, enrollment_id, origin, reviewer_identity):
        now = int(self.clock())
        reviewer_fingerprint = hashlib.sha256(reviewer_identity.encode()).hexdigest()
        with self.db:
            current = self.db.execute('SELECT state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
            if not current or current[0] != 'VERIFIED_PENDING_APPROVAL':
                return False
            self.db.execute('''INSERT INTO enrollment_approvals
                (enrollment_id,origin,reviewer_fingerprint,evidence_verified_at,approved_at)
                VALUES (?,?,?,?,?)''', (enrollment_id,origin,reviewer_fingerprint,now,now))
            self.db.execute('UPDATE enrollments SET state=?,approved_at=? WHERE id=? AND state=?',
                            ('APPROVED',now,enrollment_id,'VERIFIED_PENDING_APPROVAL'))
        return True

    def approve_signed(self, enrollment_id, origin, assertion, signature):
        """Require a pinned reviewer key and a single-use signed assertion."""
        if self.reviewer_authority is None:
            raise PermissionError('reviewer authority not configured')
        origin = canonical_origin(origin)
        row = self.db.execute('SELECT public_key,state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
        if not row or row[1] != 'VERIFIED_PENDING_APPROVAL':
            return False
        # Reject forged or expired reviewer assertions before outbound HTTPS access.
        if self.reviewer_authority.verify(assertion, signature, enrollment_id, origin) is None:
            return False
        # Do not consume a reviewer assertion before the independent site check succeeds.
        if not self.verifier(origin, enrollment_id, row[0]):
            return False
        # One outer transaction; nested contexts must not commit the nonce early.
        try:
            with self.db:
                current = self.db.execute('SELECT state FROM enrollments WHERE id=?', (enrollment_id,)).fetchone()
                if not current or current[0] != 'VERIFIED_PENDING_APPROVAL':
                    return False
                reviewer = self.reviewer_authority.verify_and_consume(assertion, signature, enrollment_id, origin)
                if reviewer is None:
                    return False
                now = int(self.clock())
                fingerprint = hashlib.sha256(reviewer.encode()).hexdigest()
                self.db.execute('INSERT INTO enrollment_approvals (enrollment_id,origin,reviewer_fingerprint,evidence_verified_at,approved_at) VALUES (?,?,?,?,?)', (enrollment_id,origin,fingerprint,now,now))
                cursor = self.db.execute('UPDATE enrollments SET state=?,approved_at=? WHERE id=? AND state=?', ('APPROVED',now,enrollment_id,'VERIFIED_PENDING_APPROVAL'))
                if cursor.rowcount != 1:
                    raise sqlite3.IntegrityError('enrollment state changed')
                return True
        except sqlite3.IntegrityError:
            return False

    def approved_origin(self, enrollment_id):
        row = self.db.execute('''SELECT a.origin FROM enrollment_approvals a
            JOIN enrollments e ON e.id=a.enrollment_id
            WHERE a.enrollment_id=? AND e.state='APPROVED' ''', (enrollment_id,)).fetchone()
        return row[0] if row else None
