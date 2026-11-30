"""Regression tests for service scope snapshot integrity (no services run)."""
import importlib.util
import json
import os
from pathlib import Path
import tempfile
import unittest

SCRIPT = Path(__file__).with_name('wpcli-site-scheduler.py')
spec = importlib.util.spec_from_file_location('wpcli_site_scheduler', SCRIPT)
scheduler = importlib.util.module_from_spec(spec)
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
