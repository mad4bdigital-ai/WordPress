"""Verify offline Ed25519 reviewer assertions against pinned administrative keys.

Trusted keys must be installed by the operator; clients cannot register them.
"""
import base64
import json
import time
from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey

class ReviewerAuthority:
    def __init__(self, db, trusted_keys, clock=time.time):
        self.db, self.clock = db, clock
        self.keys = {key_id: Ed25519PublicKey.from_public_bytes(key) for key_id, key in trusted_keys.items()}
        db.execute('''CREATE TABLE IF NOT EXISTS reviewer_assertions (
            nonce TEXT PRIMARY KEY, enrollment_id TEXT NOT NULL, used_at INTEGER NOT NULL)''')
        db.commit()

    def verify(self, assertion, signature_b64, enrollment_id, origin):
        """Validate signed authority before network access; do not consume nonce."""
        if not isinstance(assertion, dict) or set(assertion) != {'key_id','enrollment_id','origin','expires_at','nonce'}:
            return None
        key_id = assertion['key_id']
        nonce = assertion['nonce']
        expires = assertion['expires_at']
        if (not isinstance(key_id,str) or key_id not in self.keys or
                not isinstance(nonce,str) or not 16 <= len(nonce) <= 96 or
                not isinstance(expires,int) or isinstance(expires,bool) or
                not int(self.clock()) < expires <= int(self.clock())+300 or
                assertion['enrollment_id'] != enrollment_id or assertion['origin'] != origin):
            return None
        try:
            signature = base64.b64decode(signature_b64,validate=True)
            payload = b'mad4b-reviewer-approval-v1:' + json.dumps(assertion,sort_keys=True,separators=(',',':')).encode()
            self.keys[key_id].verify(signature,payload)
        except (ValueError,TypeError,InvalidSignature):
            return None
        return key_id

    def verify_and_consume(self, assertion, signature_b64, enrollment_id, origin):
        """Consume within caller transaction; never commit or swallow DB failures."""
        key_id = self.verify(assertion, signature_b64, enrollment_id, origin)
        if key_id is None:
            return None
        cursor = self.db.execute('INSERT OR IGNORE INTO reviewer_assertions VALUES (?,?,?)',
                                 (assertion['nonce'], enrollment_id, int(self.clock())))
        return key_id if cursor.rowcount == 1 else None
