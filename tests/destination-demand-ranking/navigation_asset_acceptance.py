"""URL acceptance for immutable navigation, independent of browser tooling."""
from urllib.parse import urlsplit


def classify_asset_url(url, filename):
    if not isinstance(url, str) or not url:
        return None
    try:
        parts = urlsplit(url)
    except ValueError:
        return None
    if parts.scheme not in ('', 'http', 'https') or parts.query or parts.fragment:
        return None
    if parts.path.endswith('/plugins/mad4b-platform/assets/navigation-lazy-listings/' + filename):
        return 'native'
    if parts.path.endswith('/mu-plugins/mad4b-navigation-lazy-listings/' + filename):
        return 'legacy'
    return None


def accepts_asset_url(url, filename, allow_legacy=False):
    owner = classify_asset_url(url, filename)
    return owner == 'native' or (allow_legacy and owner == 'legacy')
