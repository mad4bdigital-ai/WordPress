#!/usr/bin/env python3
"""Hash-pinned atomic MU->native batch with boot/HTTP verification and rollback."""
import argparse
import hashlib
import json
import os
import shutil
import subprocess
import sys
import time
from pathlib import Path

FILES = ('411-mad4b-direct-menu-link-contract.php','417-mad4b-destination-empty-guards.php','420-mad4b-favourites-no-autoadd.php','421-mad4b-favourites-element-cache-isolation.php','439-mad4b-elementor-anchor-observer-coalesce.php','mad4b-country-aware-home-headings.php','mad4b-destination-context-cache-isolation.php','mad4b-public-legal-pages.php')
BLOCKED = ('__DIR__','__FILE__','WPMU_PLUGIN_DIR','require_once','include_once','register_rest_route','tours.dev.mad4b.com')

def run(cmd, timeout=75):
    """Retry only transient WP-CLI admission contention, never PHP failures."""
    for attempt in range(5):
        r=subprocess.run(cmd,text=True,capture_output=True,timeout=timeout)
        if r.returncode == 0:
            return r.stdout
        if 'STAGING_WPCLI_BUSY' not in r.stderr or attempt == 4:
            raise RuntimeError(f'{cmd[0]} failed: {r.stderr[-1400:]} {r.stdout[-300:]}')
        time.sleep(3 * (attempt + 1))
    raise RuntimeError('WP-CLI retries exhausted')

def check_readable_in_php(names):
    """Validate PHP runtime visibility before modifying the plugin entrypoint."""
    base='/var/www/html/wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/'
    for name in names:
        code="$p=" + repr(base + name) + "; if (!is_file($p) || !is_readable($p)) {fwrite(STDERR, 'NATIVE_FILE_UNREADABLE: '.$p); exit(41);}"
        run(['docker','exec','-u','www-data','php-wkgtkzta35wkkgouwt6ruljc','php','-r',code])

def execute(root, source, quarantine, apply, filenames=FILES):
    mu=root/'mu-plugins'; native=root/'plugins/mad4b-platform'; src=source/'wp-content/plugins/mad4b-platform'; target=native/'modules/presentation/mu-batch'; entry=native/'mad4b-platform.php'; src_entry=src/'mad4b-platform.php'
    manifest=[]
    for name in filenames:
        original=mu/name
        if not original.is_file():raise RuntimeError('MU source missing: '+name)
        payload=original.read_bytes();body=payload.decode('utf-8')
        if any(x in body for x in BLOCKED):raise RuntimeError('Blocked dependency: '+name)
        if not (('add_action(' in body) or ('add_filter(' in body)):raise RuntimeError('Missing hook: '+name)
        if (target/name).exists():raise RuntimeError('Native collision: '+name)
        manifest.append({'name':name,'sha256':hashlib.sha256(payload).hexdigest(),'bytes':len(payload)})
    if not apply:return {'state':'dry_run','files':manifest}
    quarantine.mkdir(parents=True,exist_ok=False)
    entry_backup=quarantine/'platform-entry-before.php';shutil.copy2(entry,entry_backup)
    moved=[];created=[];source_created=[];source_backup=src_entry.read_bytes()
    try:
        additions='\n// Hash-qualified native presentation migration batch.\n'+''.join("require_once __DIR__.'/modules/presentation/mu-batch/"+name+"';\n" for name in filenames)
        for item in manifest:
            name=item['name'];dest=target/name;dest.write_bytes((mu/name).read_bytes());os.chmod(dest,0o644);created.append(dest)
            srcdest=src/'modules/presentation/mu-batch'/name;srcdest.parent.mkdir(parents=True,exist_ok=True);srcdest.write_bytes(dest.read_bytes());os.chmod(srcdest,0o644);source_created.append(srcdest)
        run(['docker','exec','php-wkgtkzta35wkkgouwt6ruljc','php','-l','/var/www/html/wp-content/plugins/mad4b-platform/mad4b-platform.php'])
        for dest in created:run(['docker','exec','php-wkgtkzta35wkkgouwt6ruljc','php','-l','/var/www/html/wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/'+dest.name])
        check_readable_in_php([dest.name for dest in created])
        with entry.open('a') as fp:fp.write(additions)
        with src_entry.open('a') as fp:fp.write(additions)
        # Lint the actual modified bootstrap, not only its previous version.
        run(['docker','exec','php-wkgtkzta35wkkgouwt6ruljc','php','-l','/var/www/html/wp-content/plugins/mad4b-platform/mad4b-platform.php'])
        for item in manifest:
            name=item['name'];dest=quarantine/name;shutil.move(str(mu/name),str(dest));moved.append((dest,mu/name))
        boot=run(['docker','exec','php-wkgtkzta35wkkgouwt6ruljc','wp','--path=/var/www/html','eval','echo "BATCH_BOOT_PASS\\n";','--skip-themes'],90)
        if 'BATCH_BOOT_PASS' not in boot:raise RuntimeError('Missing boot marker')
        checks={}
        for locale in ('','es/','ar/'):
            status=run(['curl','-LsS','-o','/dev/null','-w','%{http_code}','--max-time','20','https://tours.dev.mad4b.com/'+locale],35).strip()
            checks[locale or 'en']=status
            if status!='200':raise RuntimeError('HTTP parity failed '+locale+' '+status)
        return {'state':'applied','files':manifest,'http':checks,'boot':'PASS','quarantine':str(quarantine)}
    except Exception:
        shutil.copy2(entry_backup,entry)
        for previous,original in reversed(moved):shutil.move(str(previous),str(original))
        for dest in created:dest.unlink(missing_ok=True)
        src_entry.write_bytes(source_backup)
        for dest in source_created:dest.unlink(missing_ok=True)
        # Source tree files are left for review, but native runtime is fully restored.
        raise

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--wp-content',type=Path,required=True);p.add_argument('--source',type=Path,required=True);p.add_argument('--quarantine',type=Path,required=True);p.add_argument('--apply',action='store_true');p.add_argument('--files',nargs='+',default=list(FILES));a=p.parse_args()
    if len(set(a.files))!=len(a.files) or not 1<=len(a.files)<=20 or any('/' in f or not f.endswith('.php') for f in a.files):raise SystemExit('INVALID_FILE_SELECTION')
    try:print(json.dumps(execute(a.wp_content,a.source,a.quarantine,a.apply,a.files),indent=2))
    except Exception as e:print('BATCH_FAILED_ROLLED_BACK:',e,file=sys.stderr);sys.exit(1)
