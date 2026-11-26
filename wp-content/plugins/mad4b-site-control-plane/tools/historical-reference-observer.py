"""Read selected definition identities from a line-oriented MariaDB SQL dump.
No SQL execution, no post content or credentials emitted. Unsupported shapes fail closed.
"""
import argparse
import gzip
import hashlib
import json
import re

SCHEMAS = {
    'jet_post_types': ('id', 'slug', 'status', 'labels', 'args', 'meta_fields'),
    'jet_taxonomies': ('id', 'slug', 'object_type', 'status', 'labels', 'args', 'meta_fields'),
    'posts': ('ID', 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt', 'post_status', 'comment_status', 'ping_status', 'post_password', 'post_name', 'to_ping', 'pinged', 'post_modified', 'post_modified_gmt', 'post_content_filtered', 'post_parent', 'guid', 'menu_order', 'post_type', 'post_mime_type', 'comment_count'),
}
ESC = {'0':'\0','n':'\n','r':'\r','t':'\t','b':'\b','Z':'\x1a',"\\":"\\","'":"'","\"":"\""}
def parse_row(s):
    if not s.startswith('('):
        raise ValueError('unsupported row start')
    i = 1
    result = []
    while i < len(s):
        if s[i] == "'":
            i += 1
            chars = []
            while i < len(s):
                ch = s[i]
                i += 1
                if ch == "'":
                    break
                if ch == '\\':
                    if i >= len(s) or s[i] not in ESC:
                        raise ValueError('unsupported escape')
                    ch = ESC[s[i]]
                    i += 1
                chars.append(ch)
            else:
                raise ValueError('unterminated string')
            result.append(''.join(chars))
        else:
            m = re.match(r'(?:NULL|-?[0-9]+)', s[i:])
            if not m:
                raise ValueError('unsupported literal')
            result.append(None if m[0] == 'NULL' else m[0])
            i += len(m[0])
        if i >= len(s):
            raise ValueError('unterminated row')
        if s[i] == ')':
            if s[i+1:].strip() not in (',',';'):
                raise ValueError('multiple rows or unsupported terminator')
            return result
        if s[i] != ',':
            raise ValueError('invalid delimiter')
        i += 1
    raise ValueError('incomplete row')

def digest(v):
    return None if v is None else hashlib.sha256(v.encode('latin1')).hexdigest()

def observe(lines, prefix, ids, slugs, posts):
    if not re.fullmatch(r'[A-Za-z0-9_]+',prefix):
        raise ValueError('invalid prefix')
    tables = {prefix+k:k for k in SCHEMAS}
    schemas, counts, rows = {}, {}, []
    active = None
    schema = None
    for l in lines:
        m = re.match(r'CREATE TABLE `([A-Za-z0-9_]+)` \(',l)
        if m:
            schema = tables.get(m[1])
            if schema: schemas[schema] = []
            continue
        if schema:
            m = re.match(r'\s*`([A-Za-z0-9_]+)` ',l)
            if m: schemas[schema].append(m[1])
            if l.startswith(')'):
                if tuple(schemas[schema]) != SCHEMAS[schema]:
                    raise ValueError('schema mismatch '+schema)
                schema = None
            continue
        m = re.fullmatch(r'INSERT INTO `([A-Za-z0-9_]+)` VALUES\s*',l)
        if m:
            active = tables.get(m[1])
            if active:
                if active not in schemas: raise ValueError('missing schema')
                counts.setdefault(active,0)
            continue
        if not active: continue
        if not l.startswith('('): raise ValueError('unexpected row boundary')
        counts[active] += 1
        # Do not parse unrelated post content; the first column is the exact numeric key.
        if active == 'posts':
            m = re.match(r'\(([0-9]+),',l)
            if not m: raise ValueError('invalid post ID')
            selected = m[1] in posts
        else: selected = True
        if selected:
            vals = parse_row(l)
            if len(vals)!=len(SCHEMAS[active]): raise ValueError('column count')
            r=dict(zip(SCHEMAS[active],vals))
            if active=='posts':
                rows.append(dict(table=active,id=r['ID'],status=r['post_status'],post_type=r['post_type'],slug=r['post_name']))
            elif r['id'] in ids or r['slug'] in slugs:
                rows.append(dict(table=active,id=r['id'],status=r['status'],slug=r['slug'],labels_sha256=digest(r['labels']),args_sha256=digest(r['args']),fields_sha256=digest(r['meta_fields'])))
        if l.rstrip().endswith(';'): active=None
    if active: raise ValueError('truncated insert')
    if set(schemas)!=set(SCHEMAS): raise ValueError('required historical table absent')
    if set(schemas)!=set(SCHEMAS): raise ValueError('required historical table absent')
    return dict(contract='mad4b.historical-reference-observation.v1',table_row_counts=counts,observations=rows,authorizing=False)

def main():
    p=argparse.ArgumentParser()
    p.add_argument('dump')
    p.add_argument('--prefix',required=True)
    p.add_argument('--id',action='append',default=[])
    p.add_argument('--slug',action='append',default=[])
    p.add_argument('--post',action='append',default=[])
    a=p.parse_args()
    with gzip.open(a.dump,'rt',encoding='latin1',newline='') as f:
        result=observe(f,a.prefix,set(a.id),set(a.slug),set(a.post))
    print(json.dumps(result,ensure_ascii=True))
if __name__=='__main__':main()
