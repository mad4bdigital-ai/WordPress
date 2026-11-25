"""Offline evidence consistency review, not backup creation or restoration."""
import hashlib,re
from compare import digest
from database_schema_preimage import baseline_index

HASH=re.compile(r'[a-f0-9]{64}')

def hash_string(value):
    return isinstance(value,str) and HASH.fullmatch(value) is not None

def review(baseline,preimage,identity,manifest,artifact_sha256):
    expected=baseline_index(baseline,identity)
    if (preimage.get('contract')!='mad4b.database.schema-preimage-review.v1'
        or preimage.get('baseline_sha256')!=digest(baseline)
        or preimage.get('read_only') is not True or preimage.get('authorizing') is not False
        or preimage.get('mutation_performed') is not False
        or any(preimage.get('target_'+k)!=identity.get(k) for k in ('site_uuid','origin','environment'))):
        raise ValueError('PREIMAGE_BINDING_INVALID')
    if (manifest.get('contract')!='mad4b.database.backup-evidence.v1'
        or manifest.get('authorizing') is not False
        or manifest.get('preimage_sha256')!=digest(preimage)
        or any(manifest.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
        or not hash_string(manifest.get('database_identity_sha256'))):
        raise ValueError('BACKUP_EVIDENCE_BINDING_INVALID')
    if not hash_string(artifact_sha256) or manifest.get('artifact_sha256')!=artifact_sha256:
        raise ValueError('BACKUP_ARTIFACT_DIGEST_MISMATCH')
    rows=preimage.get('tables',[])
    index={x['table']:x for x in rows}
    if len(index)!=len(rows) or not set(expected)<=set(index):
        raise ValueError('PREIMAGE_TABLE_SET_INVALID')
    tables=manifest.get('tables')
    if not isinstance(tables,dict) or not tables:
        raise ValueError('BACKUP_SCOPE_REQUIRED')
    for name,sha in tables.items():
        row=index.get(name,{})
        if (name not in expected or expected[name] is None or not hash_string(sha)
            or sha!=expected[name] or row.get('baseline_target_sha256')!=sha
            or row.get('current_target_sha256')!=sha
            or row.get('state')!='OBSERVED_PREIMAGE_MATCH'):
            raise ValueError('BACKUP_TABLE_PREIMAGE_MISMATCH')
    return {'contract':'mad4b.database.backup-consistency-review.v1',
            'state':'DECLARED_SCOPE_AND_DIGESTS_CONSISTENT',
            'target_site_uuid':identity['site_uuid'],'target_origin':identity['origin'],
            'target_environment':identity['environment'],'manifest_sha256':digest(manifest),
            'baseline_sha256':digest(baseline),'preimage_sha256':digest(preimage),
            'declared_database_identity_sha256':manifest['database_identity_sha256'],
            'observed_artifact_sha256':artifact_sha256,'declared_table_count':len(tables),
            'database_identity_independently_verified':False,
            'backup_origin_verified':False,'backup_contents_verified':False,
            'restore_verified':False,'atomic_cas_verified':False,
            'migration_eligible':False,'authorizing':False,'mutation_performed':False}

def bytes_sha256(data):
    return hashlib.sha256(data).hexdigest()
