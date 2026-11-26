"""Resolve central staging PHP runtime by its exact WordPress mount.

Never infer target from a stale container name, a label alone, or a PHP process.
This resolver grants no authority; every caller still verifies WordPress identity.
"""
import json
import re
import subprocess

SITE_ROOT = '/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy'
WP_DEST = '/var/www/html'
NAME = re.compile(r'^/php-[a-z0-9]+$')


def select_php(inspections):
    matches = []
    for item in inspections:
        if not isinstance(item, dict):
            continue
        state = item.get('State') or {}
        image = (item.get('Config') or {}).get('Image', '')
        name = item.get('Name', '')
        if not (NAME.fullmatch(name) and image.startswith('mad4b-wordpress-php:')
                and state.get('Running') is True
                and (state.get('Health') or {}).get('Status') == 'healthy'):
            continue
        mounts = item.get('Mounts') or []
        for mount in mounts:
            if (mount.get('Type') == 'bind' and mount.get('Source') == SITE_ROOT
                    and mount.get('Destination') == WP_DEST and mount.get('RW') is True):
                matches.append(name[1:])
                break
    if len(matches) != 1:
        raise RuntimeError('CENTRAL_STAGING_PHP_MOUNT_NOT_UNIQUE_OR_HEALTHY')
    return matches[0]


def resolve_container():
    listed = subprocess.run(['docker', 'ps', '--quiet'], capture_output=True,
                            text=True, check=True, timeout=8)
    ids = [x for x in listed.stdout.splitlines() if x]
    if not ids:
        raise RuntimeError('NO_RUNNING_DOCKER_CONTAINERS')
    inspected = subprocess.run(['docker', 'inspect', *ids], capture_output=True,
                               text=True, check=True, timeout=12)
    return select_php(json.loads(inspected.stdout))


if __name__ == '__main__':
    print(resolve_container())
