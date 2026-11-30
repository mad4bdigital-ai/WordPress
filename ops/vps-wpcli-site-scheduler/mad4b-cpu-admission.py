#!/usr/bin/env python3
"""Low-overhead host CPU budget and safe optional systemd service admission.
Does not execute privileged WP actions, modify grants, or kill running jobs.
"""
import json, os, pathlib, subprocess, sys, time, fcntl
ROOT=pathlib.Path('/run/mad4b-cpu-budget')
STATE=ROOT/'status.json'
ALLOW=pathlib.Path('/etc/mad4b/cpu-budget-optional-services.txt')
MAX_AGE=105
# 8 cores: at most half of host CPU for optional work at admission.
# Preserve at least 50% headroom plus load/steal/original-313 gates.
START_MAX=50.0
# Align only Native Contract's CPU start budget with the existing optional
# scheduler's 55% ceiling. Keep 45% headroom, existing per-service quota,
# all other resource limits and Original313 priority unchanged.
NATIVE_CONTRACT_START_MAX=55.0
NATIVE_CONTRACT_UNIT='mad4b-company-native-contract-reconcile.service'
LOAD_MAX=7.0
WPCLI_MAX=2
# >20% hypervisor steal means the VM is deprived of CPU time regardless of
# guest process utilization; background tasks must defer rather than compete.
STEAL_MAX=20.0

def cpu_line():
    parts=pathlib.Path('/proc/stat').read_text().splitlines()[0].split()
    nums=list(map(int,parts[1:9]))
    return nums
def cpu_percent(seconds=2.0):
    a=cpu_line()
    time.sleep(seconds)
    b=cpu_line()
    d=[max(0,y-x) for x,y in zip(a,b)]
    total=max(1,sum(d))
    # Do not mistake CPU steal time for application CPU utilization.
    # The hypervisor can steal most VM CPU time even with low guest load.
    own=d[0]+d[1]+d[2]+d[5]+d[6]
    return {'host_cpu_pct':round(100*own/total,2),
            'cpu_steal_pct':round(100*d[7]/total,2),
            'cpu_iowait_pct':round(100*d[4]/total,2),
            'cpu_idle_pct':round(100*d[3]/total,2)}
CENTRAL_CONTAINER='php-wkgtkzta35wkkgouwt6ruljc'

def central_php_container_id():
    # Fail closed when enrolled Central Staging identity cannot be read.
    cmd=['/usr/bin/docker','inspect','--format',
         '{{.Id}} {{index .Config.Labels "com.docker.compose.service"}} '
         '{{index .Config.Labels "coolify.environmentName"}} {{.State.Status}}',
         CENTRAL_CONTAINER]
    r=subprocess.run(cmd,capture_output=True,text=True,timeout=6)
    m=r.stdout.strip().split()
    if r.returncode or len(m)!=4 or len(m[0])!=64 or not all(x in '0123456789abcdef' for x in m[0]) or m[1:]!=['php','staging','running']:
        raise RuntimeError('CENTRAL_STAGING_PHP_BINDING_UNAVAILABLE')
    # Verify the enrolled Site Profile, not the historical database name.
    # A database label is not a reliable company identity after migrations.
    import importlib.util
    spec=importlib.util.spec_from_file_location('mad4b_site_scope',
        '/opt/mad4b-company-transport/stdio_scope.py')
    scope=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(scope)
    binding=scope.enrolled_central_binding(environment='staging')
    if binding.get('provider_locator') != CENTRAL_CONTAINER:
        raise RuntimeError('CENTRAL_REGISTRY_CONTAINER_MISMATCH')
    # Admission must not launch WP-CLI to count WP-CLI: doing so creates
    # self-amplifying probes and can exhaust the very slots being measured.
    # The root-owned registry and Docker identity are the bounded scope
    # inputs for counting; full live Site Profile checks belong to execution.
    if not binding.get('site_uuid') or not binding.get('canonical_origin'):
        raise RuntimeError('CENTRAL_REGISTRY_IDENTITY_INCOMPLETE')
    return m[0]

def is_wpcli_of_site(argv,cgroup,container_id):
    # NUL-delimited /proc argv, never shell-string parsing or docker-exec wrappers.
    if not argv or len(argv)<2 or not container_id:
        return False
    comm=pathlib.Path(os.fsdecode(argv[0])).name
    if not (comm.startswith('php') or comm in ('wp','wp-cli')):
        return False
    if not any(b'/usr/local/bin/wp' in arg or arg==b'wp' for arg in argv[1:]):
        return False
    return ('docker-'+container_id+'.scope') in cgroup

def wpcli_count():
    # Two-slot guard applies to the actual enrolled Central Staging PHP container,
    # not every independent company's WP-CLI across the VPS.
    try:
        container_id=central_php_container_id()
    except (OSError,ValueError,RuntimeError,subprocess.TimeoutExpired):
        return WPCLI_MAX  # Unknown scope is never a free WP-CLI slot.
    n=0
    for item in pathlib.Path('/proc').iterdir():
        if not item.name.isdigit():continue
        try:
            argv=(item/'cmdline').read_bytes().split(bytes([0]))
            cgroup=(item/'cgroup').read_text()
            if is_wpcli_of_site(argv,cgroup,container_id):n+=1
        except (PermissionError,FileNotFoundError,ProcessLookupError,OSError):
            pass
    return n


def active_optional():
    services=[x.strip() for x in ALLOW.read_text().splitlines() if x.strip()]
    r=subprocess.run(['systemctl','is-active',*services],capture_output=True,text=True,timeout=8)
    states=r.stdout.strip().splitlines()
    return [services[i] for i,val in enumerate(states) if val in ('active','activating') and i<len(services)]
def critical_pending():
    r=subprocess.run(['systemctl','is-active','mad4b-company-original-313-worker.service',
      'mad4b-native-late-reconcile.service'],capture_output=True,text=True,timeout=6)
    return 'active' in r.stdout.splitlines() or 'activating' in r.stdout.splitlines()
def sample():
    cpu=cpu_percent()
    try:
        psi=pathlib.Path('/proc/pressure/cpu').read_text().splitlines()[0].split()[1].split('=')[1]
        psi=round(float(psi),2)
    except (OSError,ValueError,IndexError):psi=None
    rec={'contract':'mad4b.host-cpu-budget.v1','sampled_epoch':int(time.time()),
         **cpu,'load_1m':round(os.getloadavg()[0],2),
         'cores':os.cpu_count(),'cpu_psi_some_avg10':psi,
         'wpcli_processes':wpcli_count(),'active_optional_services':active_optional()}
    ROOT.mkdir(mode=0o755,exist_ok=True)
    tmp=ROOT/'status.tmp'
    tmp.write_text(json.dumps(rec,sort_keys=True)+'\n')
    os.chmod(tmp,0o644);os.replace(tmp,STATE)
    print(json.dumps(rec,sort_keys=True))
def decision(record,unit,active=None,critical=False,now=None):
    if not isinstance(record,dict) or record.get('contract')!='mad4b.host-cpu-budget.v1':
        return False,'invalid_state'
    if (now or int(time.time()))-int(record.get('sampled_epoch',0))>MAX_AGE:
        return False,'stale_cpu_sample'
    if float(record.get('cpu_steal_pct',100))>=STEAL_MAX:return False,'hypervisor_cpu_steal_pressure'
    start_max=NATIVE_CONTRACT_START_MAX if unit==NATIVE_CONTRACT_UNIT else START_MAX
    if float(record.get('host_cpu_pct',100))>=start_max:return False,'cpu_headroom_insufficient'
    if float(record.get('load_1m',100))>=LOAD_MAX:return False,'host_runnable_pressure'
    if int(record.get('wpcli_processes',100))>=WPCLI_MAX:return False,'wpcli_slots_reserved'
    if critical:return False,'original_313_priority'
    if any(x!=unit for x in (active if active is not None else record.get('active_optional_services',[]))):
        return False,'another_optional_service_active'
    return True,'within_budget'
def selftest():
    now=1800000000
    base={'contract':'mad4b.host-cpu-budget.v1','sampled_epoch':now,'host_cpu_pct':35,
      'load_1m':3,'cpu_steal_pct':0,'wpcli_processes':0,'active_optional_services':[]}
    assert decision(base,'a.service',now=now)==(True,'within_budget')
    for updates,reason in [
      ({'host_cpu_pct':60},'cpu_headroom_insufficient'),
      ({'cpu_steal_pct':65},'hypervisor_cpu_steal_pressure'),
      ({'load_1m':9},'host_runnable_pressure'),
      ({'wpcli_processes':2},'wpcli_slots_reserved'),
      ({'sampled_epoch':now-200},'stale_cpu_sample')]:
        assert decision({**base,**updates},'a.service',now=now)[1]==reason
    assert decision(base,'a.service',active=['b.service'],now=now)[0] is False
    assert decision(base,'a.service',critical=True,now=now)[0] is False
    assert decision(base,'mad4b-company-child-evidence-refresh.service',active=[],now=now)[0] is True
    cid='a'*64
    assert is_wpcli_of_site([b'php',b'/usr/local/bin/wp',b'eval'], '0::/system.slice/docker-'+cid+'.scope',cid)
    assert not is_wpcli_of_site([b'php',b'/usr/local/bin/wp'], '0::/system.slice/docker-'+('b'*64)+'.scope',cid)
    assert not is_wpcli_of_site([b'docker',b'exec',b'/usr/local/bin/wp'], '0::/system.slice/docker-'+cid+'.scope',cid)
    assert decision({**base,'host_cpu_pct':49},'a.service',now=now)[0] is True
    assert decision({**base,'host_cpu_pct':50},'a.service',now=now)[0] is False
    for pct,expected in ((50,True),(54.99,True),(55,False),(82,False)):
        assert decision({**base,'host_cpu_pct':pct},NATIVE_CONTRACT_UNIT,now=now)[0] is expected
    assert decision({**base,'host_cpu_pct':52,'wpcli_processes':2},NATIVE_CONTRACT_UNIT,now=now)[1]=='wpcli_slots_reserved'
    assert decision({**base,'host_cpu_pct':52},NATIVE_CONTRACT_UNIT,critical=True,now=now)[1]=='original_313_priority'
    assert decision({**base,'host_cpu_pct':52},NATIVE_CONTRACT_UNIT,active=['b.service'],now=now)[1]=='another_optional_service_active'
    assert decision({**base,'host_cpu_pct':52,'cpu_steal_pct':20},NATIVE_CONTRACT_UNIT,now=now)[1]=='hypervisor_cpu_steal_pressure'
    assert decision({**base,'host_cpu_pct':52,'load_1m':7},NATIVE_CONTRACT_UNIT,now=now)[1]=='host_runnable_pressure'
    assert decision({**base,'host_cpu_pct':52,'sampled_epoch':now-106},NATIVE_CONTRACT_UNIT,now=now)[1]=='stale_cpu_sample'
    assert decision({**base,'host_cpu_pct':52},'other.service',now=now)[1]=='cpu_headroom_insufficient'
    print('PASS 13 ORIGINAL + 11 NATIVE CONTRACT CPU ADMISSION CASES')
def native_child_needs_priority():
    # Only verified root-owned original-source timestamps are eligible to
    # reorder two optional work streams. Never invent or extend a child proof.
    import datetime
    base=pathlib.Path('/opt/mad4b-company-provisioning/reports')
    native=base/'company-native-universal-readiness-current.json'
    parent=base/'company-reconcile-inventory-refresh-current.json'
    for f in (native,parent):
        if f.is_symlink() or not f.is_file() or f.stat().st_size>500000:
            return False
    a=json.loads(native.read_text());b=json.loads(parent.read_text())
    if a.get('contract')!='mad4b.company-native-universal-readiness.v1' or a.get('production_mutated') is not False or a.get('grants_issued') is not False or a.get('native_jobs_dispatched') is not False:
        return False
    if b.get('contract')!='mad4b.company-reconcile-inventory-refresh.v1' or b.get('writes_to_tenant') is not False:
        return False
    now=datetime.datetime.now(datetime.timezone.utc)
    child=datetime.datetime.fromisoformat(a['observed_utc'].replace('Z','+00:00'))
    full=datetime.datetime.fromisoformat(b['refreshed_utc'].replace('Z','+00:00'))
    if child.tzinfo is None or full.tzinfo is None:return False
    child_age=(now-child).total_seconds();full_age=(now-full).total_seconds()
    return 1200<child_age<86400 and -60<=full_age<=10800

def admit(unit):
    allowed={x.strip() for x in ALLOW.read_text().splitlines() if x.strip()}
    if unit not in allowed:
        print('SKIP not_allowlisted');return 1
    try:
        rec=json.loads(STATE.read_text())
        # Admission uses live WP-CLI count even if the bounded CPU sample is
        # up to 105s old; retain every original CPU/313/safety threshold.
        rec['wpcli_processes']=wpcli_count()
        active=active_optional()
        if unit=='mad4b-company-reconcile-inventory-refresh.service' and native_child_needs_priority():
            ok,reason=False,'priority_refresh_stale_original_native_child'
        else:
            # High-priority read-only child evidence is still limited by host
            # CPU, two real Central WPCLI slots, original 313 and the serial
            # scheduler. An unrelated optional service need not starve it.
            if unit=='mad4b-company-child-evidence-refresh.service':
                active=[x for x in active if x==unit]
            ok,reason=decision(rec,unit,active=active,critical=critical_pending())
    except (OSError,ValueError,subprocess.TimeoutExpired) as exc:
        ok,reason=False,'telemetry_unavailable'
    print(json.dumps({'event':'mad4b_cpu_budget_admission','service':unit,
                      'admitted':ok,'reason':reason},sort_keys=True),flush=True)
    return 0 if ok else 1

def admit_wait(unit, max_wait):
    # Only this original, read-only child refresh may wait for a quiet window.
    # It does not hold a WP-CLI slot, grant access, or bypass signed 313.
    if unit!='mad4b-company-child-evidence-refresh.service' or max_wait<5 or max_wait>55:
        print('SKIP_BOUNDED_WAIT_SCOPE_INVALID');return 2
    deadline=time.monotonic()+max_wait
    attempts=0
    while True:
        attempts+=1
        # Telemetry is refreshed periodically while waiting; stale telemetry
        # can never be converted into an admission.
        try:
            if attempts==1 or attempts%4==0:sample()
            decision_code=admit(unit)
        except (OSError,ValueError,subprocess.TimeoutExpired):decision_code=1
        if decision_code==0:
            print(json.dumps({'contract':'mad4b.host-cpu-budget.v1',
                'event':'ADMITTED_AFTER_BOUNDED_WAIT',
                'attempts':attempts,'slot_reserved':False,
                'original_313_bypass':False,'executor_mutated':False}),flush=True)
            return 0
        if time.monotonic()+4>=deadline:
            print(json.dumps({'contract':'mad4b.host-cpu-budget.v1',
                'event':'QUIET_WINDOW_NOT_AVAILABLE','attempts':attempts,
                'jobs_started':0,'retry':'NEXT_EXISTING_TIMER'}),flush=True)
            return 1
        time.sleep(4)

if __name__=='__main__':
    if len(sys.argv)==2 and sys.argv[1]=='sample':sample()
    elif len(sys.argv)==2 and sys.argv[1]=='selftest':selftest()
    elif len(sys.argv)==3 and sys.argv[1]=='admit':sys.exit(admit(sys.argv[2]))
    elif len(sys.argv)==4 and sys.argv[1]=='admit-wait':sys.exit(admit_wait(sys.argv[2],int(sys.argv[3])))
    else:sys.exit('usage: mad4b-cpu-admission.py sample|selftest|admit SERVICE|admit-wait SERVICE SECONDS')
