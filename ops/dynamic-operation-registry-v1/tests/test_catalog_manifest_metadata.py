import unittest
import catalog_observation as c
import registry as r
class CatalogMetadata(unittest.TestCase):
    def test_typed_manifest_projected_without_execution(self):
        m={'provider':'fixture','version':1,'operation_id':r.BACKUP_OPERATION,
           'resource_kind':'database_backup','target_scope':'database','source_family':r.DATABASE_FAMILY,
           'plan_contract':r.BACKUP_PLAN,'command':{'format':r.DATABASE_FORMAT},'execution_enabled':False}
        idx=type('Fixture',(),{'manifests':{r.BACKUP_OPERATION:m}})()
        doc=c.observe(idx);row=doc['operations'][0]['manifest_metadata']
        self.assertEqual(row['manifest_sha256'],r.sha(r.canonical(m)))
        self.assertEqual(row['command_format'],r.DATABASE_FORMAT)
        self.assertFalse(row['execution_enabled'])
        self.assertFalse(doc['authorizing'])
        self.assertFalse(doc['execution_performed'])
    def test_legacy_unknown_is_not_enabled(self):
        m={'provider':'fixture','version':1}
        idx=type('Fixture',(),{'manifests':{'fixture.operation':m}})()
        row=c.observe(idx)['operations'][0]['manifest_metadata']
        self.assertIsNone(row['execution_enabled'])
        self.assertIsNone(row['target_scope'])
        self.assertIsNone(row['command_format'])
    def test_catalog_does_not_invent_missing_operations(self):
        idx=type('Fixture',(),{'manifests':{}})()
        self.assertEqual(c.observe(idx)['operations'],[])
