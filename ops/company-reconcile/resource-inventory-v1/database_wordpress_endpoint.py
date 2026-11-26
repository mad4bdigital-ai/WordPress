"""Fixed metadata probe: select the schema by WordPress' effective endpoint.
The database name and credentials stay inside the original DB container.
No raw SQL supplied by callers, no tenant rows, no cross-scope discovery.
"""
import re
import subprocess

HASH=re.compile(r'[a-f0-9]{64}')
# Only the already-resolved container is queried. The lookup returns at most
# one matching schema name to a private local shell, never to the caller.
# Do not use the container's default MARIADB_DATABASE as a fallback.
PROBE=r'''
set -eu
export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
query="SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SHA2(CONCAT_WS(CHAR(31), SCHEMA_NAME, @@hostname, @@port, @@version),256) = '$1';"
name=$(mariadb --no-defaults -uroot --batch --skip-column-names --raw -e "$query")
case "$name" in
    ''|*[!a-zA-Z0-9_.$-]*) exit 20;;
esac
exec mariadb --no-defaults -uroot --database="$name" --batch --skip-column-names --raw -e 'START TRANSACTION READ ONLY; SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256); COMMIT;'
'''

def verify_selected_endpoint(target,wp):
    container=target.get('database_container_id')
    endpoint=wp.get('endpoint_sha256')
    if (not isinstance(container,str) or not HASH.fullmatch(container)
        or not isinstance(endpoint,str) or not HASH.fullmatch(endpoint)):
        raise ValueError('WORDPRESS_SELECTED_ENDPOINT_INVALID')
    p=subprocess.run(['/usr/bin/docker','exec',container,'/bin/sh','-c',
                      PROBE,'wordpress-selected-endpoint',endpoint],
                     capture_output=True,timeout=15,check=False)
    if p.returncode!=0 or p.stdout!=(endpoint+'\n').encode('ascii'):
        raise ValueError('WORDPRESS_SELECTED_ENDPOINT_NOT_VERIFIED')
    return {'endpoint_sha256':endpoint,'source':'wordpress_effective_connection',
            'native_schema_selection_verified':True,'read_only':True,
            'authorizing':False,'mutation_performed':False}
