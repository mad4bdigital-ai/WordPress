#!/usr/bin/python3
"""Stable MAD4B host CLI. Site selected from root-owned registry; environment
is resolved by native WordPress Site Profile, NOT by an environment CLI flag.
No dynamic eval, shell, SQL, production write grant, or arbitrary WP command."""
import json,os,re,subprocess,sys
from pathlib import Path
REGISTRY=Path('/etc/mad4b/cli-sites.json')
CONTRACT='mad4b.cli-host-registry.v1'
COMMANDS={
 ('status',):0,('operations',):0,
 ('context','inspect'):0,('context','check'):0,
 ('diagnostics','schema'):0,('diagnostics','runtime'):0,
 ('diagnostics','write'):0,('package','verify'):0,
 ('readiness','plan'):0,('readiness','run'):2,
}
def stop(code,message):
    print('mad4b: '+message,file=sys.stderr)
    return code
def main(argv):
    if os.geteuid()!=0:
        return stop(77,'VPS operator authorization required; do not run as a WordPress user.')
    # Installed diagnostic modules reside in a private root-owned directory.
    # The development checkout uses adjacent modules for isolated acceptance.
    if argv and argv[0] in ('execution-targets','external-identity'):
        import stat
        base=Path(__file__).resolve().parent
        modules=base/'mad4b-readonly-diagnostics'
        if modules.exists():
            try:
                for path in (modules,*(modules/n for n in ('resolver.py','read_timing.py','host_cli_identity.py'))):
                    st=path.lstat()
                    if st.st_uid!=0 or st.st_mode&0o077 or (not stat.S_ISDIR(st.st_mode) if path==modules else not stat.S_ISREG(st.st_mode)):
                        return stop(77,'Untrusted diagnostic module.')
                sys.path.insert(0,str(modules))
            except OSError:
                return stop(77,'Diagnostic module unavailable.')
        elif Path(__file__).name=='mad4b':
            return stop(78,'Installed diagnostic modules unavailable.')
    # New fixed diagnostic only. Existing command admission is unchanged.
    if argv and argv[0]=='execution-targets':
        if len(argv)!=1:return stop(64,'No arguments accepted.')
        from resolver import execution_targets,external_readback_sites,registry,safe_json,STATUS,EXTERNAL_EVIDENCE
        try:
            out=execution_targets(registry(),safe_json(STATUS))
            out=external_readback_sites(out,safe_json(EXTERNAL_EVIDENCE))
        except (OSError,ValueError,TypeError,KeyError):
            return stop(78,'Original target inventory unavailable.')
        print(json.dumps(out,sort_keys=True));return 0
    if argv and argv[0]=='external-identity':
        if len(argv)!=3:return stop(64,'Use external-identity COMPANY:ENVIRONMENT SITE_UUID.')
        from host_cli_identity import inspect_identity
        try:out=inspect_identity(argv[1],argv[2])
        except (OSError,ValueError,TypeError,KeyError,RuntimeError,subprocess.SubprocessError):
            return stop(69,'Original exact read-only identity verification failed.')
        print(json.dumps(out,sort_keys=True));return 0
    try:
        st=REGISTRY.stat()
        if st.st_uid!=0 or st.st_mode & 0o077:
            return stop(77,'Untrusted site registry permissions.')
        catalog=json.loads(REGISTRY.read_text())
        if catalog.get('contract')!=CONTRACT:
            return stop(78,'Unknown host registry contract.')
        if not isinstance(catalog.get('sites'),dict):
            return stop(78,'Invalid site registry.')
    except (OSError,ValueError) as e:
        return stop(78,'Site registry unavailable: '+str(e)[:100])
    site_id=catalog.get('default_site')
    if argv and argv[0] in ('--site','-s'):
        if len(argv)<2:return stop(64,'Missing --site value.')
        site_id=argv[1]
        argv=argv[2:]
    elif argv and argv[0].startswith('--site='):
        site_id=argv[0][7:];argv=argv[1:]
    site=catalog['sites'].get(site_id)
    if not isinstance(site,dict):
        return stop(64,'Unknown site alias (site selection never grants authority).')
    if not argv:
        return stop(64,'Use mad4b status, mad4b context inspect, mad4b operations, or mad4b readiness plan.')
    op=tuple(argv[:2]) if len(argv)>1 and argv[0] in ('context','diagnostics','package','readiness') else (argv[0],)
    if op not in COMMANDS:
        return stop(64,'Operation not in the bounded MAD4B CLI catalog.')
    extras=argv[len(op):]
    if not COMMANDS[op] and extras:return stop(64,'Unexpected arguments; no global WP flags are accepted.')
    if op==('readiness','run'):
        if len(extras)!=2 or len(set(x.split('=',1)[0] for x in extras))!=2:
            return stop(64,'Run requires exactly one --expected-plan and one --confirm.')
        fields={x.split('=',1)[0]:x.split('=',1)[1] for x in extras if '=' in x}
        if set(fields)!={'--expected-plan','--confirm'}:
            return stop(64,'Only --expected-plan and --confirm are supported.')
        if not re.fullmatch(r'[a-f0-9]{64}',fields['--expected-plan']):
            return stop(64,'Invalid SHA256 plan.')
        if fields['--confirm']!='RUN SCHEDULED READINESS SCAN':
            return stop(64,'Exact operation confirmation required.')
    container=site.get('container','')
    uuid=site.get('site_uuid','')
    origin=site.get('origin','')
    db=site.get('database','')
    wp_path=site.get('wp_path','')
    envs=site.get('allowed_write_environments',[])
    if not re.fullmatch(r'[a-zA-Z0-9_.-]{1,80}',container) \
       or not re.fullmatch(r'[a-f0-9-]{36}',uuid) \
       or not re.fullmatch(r'https://[a-zA-Z0-9.-]{1,200}',origin) \
       or not re.fullmatch(r'[a-zA-Z0-9_]{1,80}',db) \
       or wp_path!='/var/www/html' \
       or not isinstance(envs,list) \
       or any(x not in ('local','staging') for x in envs) \
       or site.get('production_write_authorized') is not False:
        return stop(78,'Malformed or unauthorized trust registry entry.')
    cmd=['docker','exec','--user','33:33',
         '--env','MAD4B_CLI_TARGET_SITE_UUID='+uuid,
         '--env','MAD4B_CLI_TARGET_ORIGIN='+origin,
         '--env','MAD4B_CLI_TARGET_DATABASE='+db,
         '--env','MAD4B_CLI_ALLOWED_WRITE_ENVIRONMENTS='+','.join(envs),
         container,'php','/usr/local/bin/wp',
         '--path='+wp_path,'--skip-themes','mad4b',*argv]
    try:
        return subprocess.run(cmd,check=False,timeout=240).returncode
    except (OSError,subprocess.TimeoutExpired) as e:
        return stop(69,'Authorized site runtime unavailable: '+str(e)[:160])
if __name__=='__main__':
    sys.exit(main(sys.argv[1:]))
