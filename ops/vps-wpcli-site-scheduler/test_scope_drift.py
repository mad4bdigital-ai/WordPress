"""Regression tests for service scope snapshot integrity (no services run)."""
import importlib.util
import json
import os
from pathlib import Path
import tempfile
import unittest
from types import SimpleNamespace
from unittest.mock import patch

SCRIPT = Path(__file__).with_name('wpcli-site-scheduler.py')
SCOPES = Path(__file__).with_name('wpcli-service-scopes.json')
spec = importlib.util.spec_from_file_location('wpcli_site_scheduler', SCRIPT)
scheduler = importlib.util.module_from_spec(spec)
# Production still requires a root-owned, restricted scope file. In the
# hermetic test only, emulate its metadata for the checked-in fixture.
_original_lstat = Path.lstat
def _fixture_lstat(path):
    st = _original_lstat(path)
    if path == SCOPES or path == getattr(scheduler, 'SCOPE_CONFIG', None):
        return SimpleNamespace(st_uid=0, st_mode=(st.st_mode & ~0o777) | 0o600,
                               st_size=st.st_size)
    return st
with patch.dict(os.environ, {'MAD4B_WPCLI_SERVICE_SCOPES': str(SCOPES)}), \
     patch.object(Path, 'lstat', _fixture_lstat):
    spec.loader.exec_module(scheduler)


class ScopeDriftTests(unittest.TestCase):
    def test_changed_scope_rejected_before_dispatch(self):
        unit = 'mad4b-company-crossssh-wpcli-readiness'
        original = scheduler.SCOPE_CONFIG
        with tempfile.TemporaryDirectory() as folder:
            config = Path(folder) / 'scopes.json'
            def write(scopes):
                config.write_text(json.dumps({
                    'contract': 'mad4b.wpcli-service-scopes.v1',
                    'services': scopes,
                }))
                os.chmod(config, 0o600)
            try:
                scheduler.SCOPE_CONFIG = config
                write(scheduler.UNIT_SCOPE)
                with patch.object(Path, 'lstat', _fixture_lstat):
                    # Temporary fixture is not root-owned in CI; simulate only
                    # its metadata without relaxing the runtime validator.
                    self.assertEqual(scheduler.validated_scope(unit), 'cross-site:readiness')
                    changed = dict(scheduler.UNIT_SCOPE)
                    changed[unit] = 'tours-central:staging'
                    write(changed)
                    with self.assertRaisesRegex(RuntimeError, 'SERVICE_SCOPE_CONFIG_CHANGED_DURING_RUN'):
                        scheduler.validated_scope(unit)
            finally:
                scheduler.SCOPE_CONFIG = original


if __name__ == '__main__':
    unittest.main()
