"""DNS-pinned HTTPS site proof fetcher. Not connected to the public issuer."""
import http.client
import ipaddress
import socket
import ssl
from site_control import canonical_origin, evidence_path, verify_evidence

MAX_EVIDENCE_BYTES = 256


def public_addresses(hostname, resolver=socket.getaddrinfo):
    answers = resolver(hostname, 443, type=socket.SOCK_STREAM)
    addresses = sorted({answer[4][0] for answer in answers})
    if not addresses or len(addresses) > 16:
        raise ValueError('invalid dns answer count')
    for address in addresses:
        ip = ipaddress.ip_address(address)
        if not ip.is_global:
            raise ValueError('non-public dns answer')
    return addresses


class PinnedHTTPSConnection(http.client.HTTPSConnection):
    def __init__(self, hostname, address, timeout=4, context=None):
        super().__init__(hostname, port=443, timeout=timeout, context=context or ssl.create_default_context())
        self.pinned_address = address

    def connect(self):
        # Connect directly to validated IP, but validate TLS identity against original hostname.
        raw = socket.create_connection((self.pinned_address, 443), timeout=self.timeout)
        try:
            self.sock = self._context.wrap_socket(raw, server_hostname=self.host)
        except BaseException:
            raw.close()
            raise


def fetch_site_evidence(origin, enrollment_id, public_key, *, resolver=socket.getaddrinfo, connection_factory=PinnedHTTPSConnection):
    hostname = canonical_origin(origin).split('://', 1)[1]
    addresses = public_addresses(hostname, resolver)
    connection = connection_factory(hostname, addresses[0])
    try:
        connection.request('GET', evidence_path(enrollment_id), headers={
            'Host': hostname, 'Accept': 'text/plain', 'Connection': 'close', 'User-Agent': 'MAD4B-Enrollment-Verifier/1'
        })
        response = connection.getresponse()
        # Redirects are never followed. Only exact 200 proof responses are accepted.
        if response.status != 200:
            return False
        if response.getheader('Content-Encoding') not in (None, 'identity'):
            return False
        length = response.getheader('Content-Length')
        if length is not None and (not length.isdigit() or int(length) > MAX_EVIDENCE_BYTES):
            return False
        content = response.read(MAX_EVIDENCE_BYTES + 1)
        return verify_evidence(enrollment_id, public_key, content)
    finally:
        connection.close()
