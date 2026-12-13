"""Immutable historical source identity, independent of an ephemeral checkout."""
import hashlib
from pathlib import Path

# PR 814 exact head de85fdf39169737d17be8d2473ab4f53350d1ba2.
# Git blobs ec5f8cf2de05b27a6df39df8251a61222c6203f2 and
# 760d254d233fb8098aaf056acee0b59e95b6de08, independently read and hashed.
ORIGINAL_RELEASE={
    '421-mad4b-public-critical-css-coverage.php':
        'ae7936c7ad09b059375e1960d4c59144af0b4325933db34bcfa63c26e49233bb',
    '422-mad4b-public-critical-css-runtime.php':
        'b5ed9a9629e0a547bf42803b4810b492f73a748eaaad66b5dde6e1961c7713f4',
}
def verify_original_release(wp):
    wp=Path(wp)
    if wp.is_symlink() or (wp/'mu-plugins').is_symlink():
        raise ValueError('SOURCE_LIVE_NATIVE_COMPONENT_DRIFT:root')
    for name,expected in ORIGINAL_RELEASE.items():
        path=wp/'mu-plugins'/name
        if path.is_symlink() or not path.is_file() or hashlib.sha256(path.read_bytes()).hexdigest()!=expected:
            raise ValueError('SOURCE_LIVE_NATIVE_COMPONENT_DRIFT:'+name)
    return ORIGINAL_RELEASE['422-mad4b-public-critical-css-runtime.php']
