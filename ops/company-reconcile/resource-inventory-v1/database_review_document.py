"""Private chunked review documents; no authority, dispatch or executable payloads."""
import base64,hashlib,json,re
from pathlib import Path
from compare import digest
from database_historical_backup import read_receipt
from database_schema_checkpoint import save

ROOT='mad4b.database.review-document.v1'
CHUNK='mad4b.database.review-document-chunk.v1'
KINDS={'mad4b.database.schema-batch-plan.v1',
       'mad4b.database.schema-batch-progress-review.v1',
       'mad4b.database.schema-review-checkpoint.v1'}
SIZE=24*1024
HASH=re.compile('[a-f0-9]{64}')

def require_document(value):
    if (not isinstance(value,dict) or value.get('contract') not in KINDS
        or value.get('authorizing') is not False or value.get('mutation_performed') is not False):
        raise ValueError('NONAUTHORIZING_REVIEW_DOCUMENT_REQUIRED')

def write(directory,value):
    require_document(value)
    data=json.dumps(value,sort_keys=True,ensure_ascii=False,separators=(',',':')).encode()
    tail=None;count=(len(data)+SIZE-1)//SIZE
    for i in range(count-1,-1,-1):
        node={'contract':CHUNK,'index':i,'next_sha256':tail,
              'data_b64':base64.b64encode(data[i*SIZE:(i+1)*SIZE]).decode('ascii')}
        tail=save(directory,node).stem
    return save(directory,{'contract':ROOT,'document_contract':value['contract'],
        'document_sha256':hashlib.sha256(data).hexdigest(),'document_bytes':len(data),
        'chunk_count':count,'first_sha256':tail,'authorizing':False,'mutation_performed':False})

def read(path):
    root=read_receipt(path)
    if (root.get('contract')!=ROOT or root.get('document_contract') not in KINDS
        or root.get('authorizing') is not False or root.get('mutation_performed') is not False
        or not HASH.fullmatch(path.stem) or digest(root)!=path.stem
        or type(root.get('document_bytes')) is not int or root['document_bytes']<1
        or type(root.get('chunk_count')) is not int
        or root['chunk_count']!=(root['document_bytes']+SIZE-1)//SIZE):
        raise ValueError('REVIEW_DOCUMENT_ROOT_INVALID')
    key=root.get('first_sha256');data=bytearray()
    for i in range(root['chunk_count']):
        if not isinstance(key,str) or not HASH.fullmatch(key):raise ValueError('REVIEW_CHUNK_LINK_INVALID')
        node=read_receipt(path.parent/(key+'.json'))
        if (set(node)!={'contract','index','next_sha256','data_b64'} or node.get('contract')!=CHUNK
            or node.get('index')!=i or digest(node)!=key):
            raise ValueError('REVIEW_CHUNK_INVALID')
        blob=base64.b64decode(node['data_b64'],validate=True)
        expected=min(SIZE,root['document_bytes']-len(data))
        if len(blob)!=expected:raise ValueError('REVIEW_CHUNK_LENGTH_INVALID')
        data.extend(blob);key=node['next_sha256']
    if key is not None or len(data)!=root['document_bytes'] or hashlib.sha256(data).hexdigest()!=root['document_sha256']:
        raise ValueError('REVIEW_DOCUMENT_DIGEST_MISMATCH')
    result=json.loads(data)
    require_document(result)
    if result['contract']!=root['document_contract']:raise ValueError('REVIEW_DOCUMENT_KIND_MISMATCH')
    return result
