"""Read-only standing entitlement validation; never renew an Owner grant.

Call only with the original verifier, trusted registered keys and independent
high-water reader. A failed read is not proof of revocation or absence.
"""
from __future__ import annotations
import time

def verify_with_refresh(*, capability, binding, owner_public, highwater_public,
                        read_highwater, verify, denied_type, production_receipt=None,
                        clock=time.time):
    """Re-read proof once on temporary failure, never retry a denied mutation."""
    for attempt in (1, 2):
        try:
            proof = read_highwater(binding, capability)
        except (OSError, TimeoutError):
            proof = None
        if proof is None:
            state = 'HIGHWATER_UNAVAILABLE'
        else:
            now = int(clock())
            try:
                status = verify(capability, proof, binding, owner_public,
                                highwater_public, now=now,
                                production_receipt=production_receipt)
                return {'state':'STANDING_ENTITLEMENT_VERIFIED', 'attempts':attempt,
                        'standing_capability_verified':True,
                        'entitlement_expires_epoch':None,
                        'specific_write_authorized':False, 'owner_renewal_performed':False,
                        'verification':status}
            except denied_type as exc:
                # The original verifier checks both signatures and exact scope
                # before reporting this combined revocation/freshness error.
                if str(exc) != 'STANDING_WRITE_REVOKED_OR_STALE':
                    raise
                observed = proof.get('observed_epoch')
                if proof.get('state') != 'ACTIVE':
                    return {'state':'HIGHWATER_NOT_ACTIVE', 'attempts':attempt,
                            'standing_capability_verified':False,
                            'specific_write_authorized':False,
                            'owner_renewal_performed':False}
                if type(observed) is not int or observed > now + 5:
                    raise
                if observed >= now - 30:
                    raise
                state = 'HIGHWATER_STALE'
        # Only retry a read, not an issuer or an operation.
    return {'state':state, 'attempts':2, 'standing_capability_verified':False,
            'current_entitlement_state':'UNKNOWN', 'specific_write_authorized':False,
            'owner_renewal_performed':False}
