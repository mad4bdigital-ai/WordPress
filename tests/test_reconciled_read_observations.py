"""Isolated observation fixtures: no live reports, jobs or network."""
import datetime as dt
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
ROOT=Path(__file__).resolve().parents[1]
def load(name,path):
    s=importlib.util.spec_from_file_location(name,ROOT/path)
    m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
cmp=load('release_comparison','tools/plugin_release_comparison.py')
overlay=load('overlay','ops/central-execution-coordinator/company-reconcile/company-reconcile-original312-313-overlay.py')
class ReviewTests(unittest.TestCase):
    def test_tree_comparison(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);a=root/'source';b=root/'target'
            for p in (a,b):
                p.mkdir();(p/'plugin.php').write_text('<?php\n/*\nVersion: 1.0\n*/')
                (p/'file.txt').write_text('a')
            row=cmp.compare(a,b,'plugin.php')
            self.assertEqual(row['state'],'CONTENT_MATCH')
            self.assertFalse(row['installation_authorized'])
            self.assertFalse(row['release_certified'])
            (b/'file.txt').write_text('b');(a/'source.txt').write_text('source')
            (b/'target.txt').write_text('target')
            row=cmp.compare(a,b,'plugin.php')
            self.assertEqual(row['changed_files'],['file.txt'])
            self.assertEqual(row['source_only_files'],['source.txt'])
            self.assertEqual(row['target_only_files'],['target.txt'])
            (b/'link').symlink_to(b/'file.txt')
            with self.assertRaisesRegex(ValueError,'symlink'):cmp.compare(a,b,'plugin.php')
    def test_negative_read_identity_projection(self):
        now=dt.datetime(2026,11,25,tzinfo=dt.timezone.utc)
        uuid='11111111-1111-4111-8111-111111111111'
        row=dict(company_code='fixture',environment='production',
            state='CENTRAL_SSH_NATIVE_IDENTITY_AND_OWNER_VERIFIED_WRITE_GRANT_MISSING',
            next_action='ORIGINAL_SIGNED_JOB_SCOPED_305_312_313_REQUIRED',
            mutated=False,original_grant_present=False,authenticated_pinned_ssh_read=True,
            wordpress_origin_environment_verified=True,site_profile_audit_ready=True,
            production_environment_assignment_state='active',
            production_environment_owner_operations_authorized=True,
            central_site_uuid=uuid,remote_site_uuid=uuid,production_environment_assignment_uuid=uuid)
        doc=dict(contract='mad4b.company-native-external-enrollment-doctor.v1',
            central_origin='https://tours.dev.mad4b.com',read_only=True,no_new_site_profiles=True,
            new_grants_issued=0,transports_activated=0,tenant_write_executed=False,
            original_312_ready_inferred=False,remote_ssh_authentication_is_not_original_328_proof=True,
            observed_utc=now.isoformat(),remote_sites=[row],remote_site_count=1)
        with tempfile.TemporaryDirectory() as td:
            p=Path(td)/'report.json'
            p.write_text(json.dumps(doc));p.chmod(0o600)
            result=overlay.remote_enrollment_projection(now=now,source=p)
            self.assertFalse(result['sites'][('fixture','production')]['write_authorized_by_diagnostic'])
            self.assertTrue(result['no_governed_write_inferred'])
            stale=overlay.remote_enrollment_projection(now=now+dt.timedelta(hours=2),source=p)
            self.assertFalse(stale['fresh'])
            for key,value in [('original_grant_present',True),('environment','staging'),
                             ('production_environment_assignment_uuid','22222222-2222-4222-8222-222222222222')]:
                doc['remote_sites']=[dict(row,**{key:value})];p.write_text(json.dumps(doc))
                with self.assertRaisesRegex(RuntimeError,'READONLY_IDENTITY_SCOPE_INVALID'):
                    overlay.remote_enrollment_projection(now=now,source=p)
if __name__=='__main__':unittest.main()
