"""Offline site-control evidence validation, without untrusted network fetching.

Network fetching must be implemented by a separately hardened transport that pins
public DNS answers and rejects redirects/rebinding and private destinations.
"""
import hashlib
import hmac
import ipaddress
import re
from urllib.parse import urlsplit

DOMAIN_LABEL = re.compile(r'^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$')


def canonical_origin(origin):
    if not isinstance(origin, str) or len(origin) > 253 or origin != origin.strip():
        raise ValueError('invalid origin')
    parsed = urlsplit(origin)
    if (parsed.scheme != 'https' or not parsed.hostname or parsed.username is not None
            or parsed.password is not None or parsed.port is not None or parsed.path not in ('', '/')
            or parsed.query or parsed.fragment or parsed.hostname.endswith('.')):
        raise ValueError('invalid origin')
    host = parsed.hostname
    if host != host.encode('ascii', errors='strict').decode('ascii'):
        raise ValueError('invalid host')
    try:
        ipaddress.ip_address(host)
        raise ValueError('ip literal not allowed')
    except ValueError as exc:
        if str(exc) == 'ip literal not allowed':
            raise
    labels = host.split('.')
    if len(labels) < 2 or not all(DOMAIN_LABEL.fullmatch(label) for label in labels):
        raise ValueError('invalid hostname')
    if labels[-1] in ('localhost', 'local', 'internal', 'test', 'invalid', 'example'):
        raise ValueError('reserved hostname')
    return 'https://' + host


def evidence_path(enrollment_id):
    if not isinstance(enrollment_id, str) or not re.fullmatch(r'[A-Za-z0-9_-]{16,64}', enrollment_id):
        raise ValueError('invalid enrollment id')
    return '/.well-known/mad4b-enrollment/' + enrollment_id


def evidence_value(enrollment_id, public_key):
    if not isinstance(public_key, bytes) or len(public_key) != 32:
        raise ValueError('invalid public key')
    return 'mad4b-site-control-v1:' + enrollment_id + ':' + hashlib.sha256(public_key).hexdigest()


def verify_evidence(enrollment_id, public_key, content):
    """Compare bytes fetched by a trusted, DNS-pinned transport (not provided here)."""
    if not isinstance(content, bytes) or len(content) > 256:
        return False
    expected = evidence_value(enrollment_id, public_key).encode('ascii')
    return hmac.compare_digest(content.rstrip(b'\n'), expected)
