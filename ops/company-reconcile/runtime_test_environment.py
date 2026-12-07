#!/usr/bin/env python3
"""Bounded environment and import observations, not trusted runner attestation."""
import argparse
import ast
import hashlib
import importlib.metadata
import json
import os
from pathlib import Path
import platform
import re
import shutil
import stat
import sys
import sysconfig
from runtime_source_inventory import canonical_sha256, read_stable

def binary_digest(path):
    path=Path(path).resolve(strict=True)
    with os.fdopen(os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK),'rb') as stream:
        before=os.fstat(stream.fileno())
        if not stat.S_ISREG(before.st_mode) or before.st_size>128*1024*1024:
            raise ValueError('UNBOUNDED_EXECUTABLE')
        h=hashlib.sha256();size=0
        while chunk:=stream.read(1024*1024):
            size+=len(chunk)
            if size>before.st_size:raise ValueError('EXECUTABLE_CHANGED')
            h.update(chunk)
        after=os.fstat(stream.fileno())
    key=lambda s:(s.st_dev,s.st_ino,s.st_size,s.st_mtime_ns,s.st_ctime_ns)
    if size!=before.st_size or key(before)!=key(after) or key(after)!=key(path.stat(follow_symlinks=False)):
        raise ValueError('EXECUTABLE_CHANGED')
    return h.hexdigest()

def import_roots(data):
    result=set();relative=0
    for node in ast.walk(ast.parse(data)):
        if isinstance(node,ast.Import):result.update(x.name.split('.')[0] for x in node.names)
        elif isinstance(node,ast.ImportFrom):
            if node.level:relative+=1
            elif node.module:result.add(node.module.split('.')[0])
    return sorted(result),relative

def classify_imports(names,local,stdlib,providers):
    rows=[]
    for name in sorted(set(names)):
        possible=sorted(set(providers.get(name,[])))
        kinds=[]
        if name in local:kinds.append('local_source_candidate')
        if name in stdlib:kinds.append('stdlib_candidate')
        if possible:kinds.append('distribution_metadata_candidate')
        rows.append({'module':name,'state':kinds[0] if len(kinds)==1 else
                     'ambiguous_candidates' if kinds else 'unresolved',
                     'candidate_kinds':kinds,'distributions':possible,
                     'runtime_binding_verified':False})
    return rows

def observe_environment(root,files):
    root=Path(root).absolute()
    if not root.is_dir() or any(p.is_symlink() for p in [root,*root.parents]):
        raise ValueError('UNSAFE_SOURCE_ROOT')
    if not isinstance(files,list) or not files or len(set(files))!=len(files):
        raise ValueError('INVALID_INPUT_FILES')
    if any(not isinstance(n,str) or not re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*[.]py',n) for n in files):
        raise ValueError('INVALID_INPUT_FILE')
    local={p.stem for p in root.glob('*.py') if p.is_file() and not p.is_symlink()}
    names=set();relative=0;inputs={}
    for name in sorted(files):
        data=read_stable(root/name)
        inputs[name]=hashlib.sha256(data).hexdigest()
        imported,count=import_roots(data);names.update(imported);relative+=count
    metadata=importlib.metadata.packages_distributions()
    rows=classify_imports(names,local,sys.stdlib_module_names,metadata)
    distributions={}
    for name in sorted({d for r in rows for d in r['distributions']}):
        try:
            dist=importlib.metadata.distribution(name)
            record=dist.read_text('RECORD')
            distributions[name]={'version':dist.version,'record_metadata_sha256':None if record is None else hashlib.sha256(record.encode()).hexdigest(),
                                 'installed_bytes_verified':False}
        except (OSError,ValueError,importlib.metadata.PackageNotFoundError):
            distributions[name]={'state':'METADATA_UNOBSERVED','installed_bytes_verified':False}
    tools={'python':{'binary_sha256':binary_digest(sys.executable),'version':sys.version,
                    'implementation':sys.implementation.name,'cache_tag':sys.implementation.cache_tag,
                    'isolated':bool(sys.flags.isolated),'no_bytecode':bool(sys.flags.dont_write_bytecode)}}
    for name in ('php','wp','bash','sh'):
        found=shutil.which(name)
        if found is None:tools[name]={'state':'NOT_FOUND'}
        else:
            try:tools[name]={'state':'BINARY_OBSERVED','binary_sha256':binary_digest(found)}
            except (OSError,ValueError):tools[name]={'state':'BINARY_UNOBSERVED'}
    environment={'contract':'mad4b.observed-test-environment.v1','platform':platform.platform(),
                 'machine':platform.machine(),'python_platform':sysconfig.get_platform(),
                 'tools':tools,'import_candidates':rows,'distribution_metadata':distributions,
                 'relative_import_count':relative,'source_inputs':inputs,
                 'runtime_binding_verified':False,'environment_complete':False,
                 'runner_identity_authenticated':False,'result_reuse_authorized':False}
    return {'environment_observation':environment,'environment_observation_sha256':canonical_sha256(environment)}

def cgroup_v2_chain(membership,mountinfo):
    return cgroup_chain(membership,mountinfo,None)

def cgroup_chain(membership,mountinfo,controller):
    """Locate visible ancestors of the process cgroup, not the host root."""
    paths=[]
    for line in membership.splitlines():
        fields=line.split(':',2)
        if len(fields)!=3:continue
        hierarchy,controllers,path=fields
        if (controller is None and hierarchy=='0' and not controllers or
                controller is not None and controller in controllers.split(',')):
            paths.append(path)
    if len(paths)!=1:return [],False
    unescape=lambda value:re.sub(r'\\([0-7]{3})',lambda m:chr(int(m[1],8)),value)
    member=Path(paths[0])
    if not member.is_absolute() or '..' in member.parts:return [],False
    candidates=[]
    for line in mountinfo.splitlines():
        before,sep,after=line.partition(' - ')
        fields=before.split()
        tail=after.split()
        if not sep or len(tail)<3 or len(fields)<5:continue
        if controller is None and tail[0]!='cgroup2':continue
        if controller is not None and (tail[0]!='cgroup' or controller not in tail[2].split(',')):continue
        root=Path(unescape(fields[3]));mount=Path(unescape(fields[4]))
        if not root.is_absolute() or not mount.is_absolute() or '..' in (*root.parts,*mount.parts):continue
        if not member.is_relative_to(root):continue
        candidates.append((root,mount))
    if not candidates:return [],False
    root,mount=min(candidates,key=lambda pair:len(pair[0].parts))
    leaf=mount/member.relative_to(root)
    return [leaf,*[p for p in leaf.parents if p.is_relative_to(mount)]],root==Path('/')

def capacity_observation(read,affinity_cpu_count):
    """Read-only live metrics, separate from the stable environment digest."""
    errors=[]
    def sample(path):
        try:return read(str(path)).strip()
        except (OSError,ValueError):errors.append('UNOBSERVED:'+Path(path).name);return None
    mem=sample('/proc/meminfo')
    match=re.search(r'^MemAvailable:\s+(\d+)\s+kB$',mem or '',re.M)
    host_available=int(match[1])*1024 if match else None
    membership=sample('/proc/self/cgroup') or ''
    mounts=sample('/proc/self/mountinfo') or ''
    chain,root_visible=cgroup_v2_chain(membership,mounts)
    cpu_v1,cpu_v1_root=cgroup_chain(membership,mounts,'cpu')
    memory_v1,memory_v1_root=cgroup_chain(membership,mounts,'memory')
    quotas=[];headrooms=[];limits=[]
    for path in chain:
        cpu=sample(path/'cpu.max')
        if cpu is not None:
            parts=cpu.split()
            if len(parts)==2 and parts[1].isdigit() and int(parts[1])>0:
                if parts[0].isdigit() and int(parts[0])>0:quotas.append(int(parts[0])/int(parts[1]))
                elif parts[0]!='max':errors.append('INVALID_CPU_QUOTA')
            else:errors.append('INVALID_CPU_QUOTA')
        maximum=sample(path/'memory.max')
        current=sample(path/'memory.current')
        if maximum is not None and maximum!='max':
            if maximum.isdigit() and current is not None and current.isdigit():
                limits.append(int(maximum))
                headrooms.append(max(0,int(maximum)-int(current)))
            else:errors.append('INVALID_MEMORY_LIMIT_OR_USAGE')
    # v1 CPU and memory may be mounted independently or in a hybrid hierarchy.
    for path in cpu_v1:
        quota=sample(path/'cpu.cfs_quota_us')
        period=sample(path/'cpu.cfs_period_us')
        if quota=='-1':continue
        if quota is not None and period is not None and quota.isdigit() and period.isdigit() and int(quota)>0 and int(period)>0:
            quotas.append(int(quota)/int(period))
        else:errors.append('INVALID_OR_UNOBSERVED_V1_CPU_QUOTA')
    for path in memory_v1:
        maximum=sample(path/'memory.limit_in_bytes')
        current=sample(path/'memory.usage_in_bytes')
        if maximum is not None and current is not None and maximum.isdigit() and current.isdigit():
            # Linux v1 represents unlimited memory by a very large page-aligned
            # LONG_MAX value. Preserve it as unbounded, not a usable capacity.
            if int(maximum)<2**60:
                limits.append(int(maximum))
                headrooms.append(max(0,int(maximum)-int(current)))
        else:errors.append('INVALID_OR_UNOBSERVED_V1_MEMORY_LIMIT')
    if not chain:errors.append('CGROUP_V2_SCOPE_UNOBSERVED')
    if not chain and not cpu_v1:errors.append('CPU_CONTROLLER_SCOPE_UNOBSERVED')
    if not chain and not memory_v1:errors.append('MEMORY_CONTROLLER_SCOPE_UNOBSERVED')
    if (chain and not root_visible or cpu_v1 and not cpu_v1_root or memory_v1 and not memory_v1_root):
        errors.append('CGROUP_ANCESTORS_UNOBSERVED')
    if not chain and not cpu_v1 and not memory_v1:errors.append('CGROUP_ANCESTORS_UNOBSERVED')
    cpu_values=quotas+([affinity_cpu_count] if type(affinity_cpu_count) is int and affinity_cpu_count>0 else [])
    memory_values=headrooms+([host_available] if host_available is not None else [])
    return {'contract':'mad4b.observed-test-resource-capacity.v1',
            'affinity_cpu_count':affinity_cpu_count,'observed_cpu_quota_cores':min(quotas,default=None),
            'observed_cpu_ceiling_cores':min(cpu_values,default=None),
            'host_available_memory_bytes':host_available,
            'observed_memory_limit_bytes':min(limits,default=None),
            'observed_memory_headroom_bytes':min(memory_values,default=None),
            'visible_cgroup_levels':len(chain),'visible_v1_cpu_levels':len(cpu_v1),
            'visible_v1_memory_levels':len(memory_v1),'observation_gaps':sorted(set(errors)),
            'resource_capacity_verified':False,'parallelism_authorized':False,'authorizing':False}

def observe_capacity():
    try:affinity=len(os.sched_getaffinity(0))
    except (AttributeError,OSError):affinity=None
    return capacity_observation(lambda path:Path(path).read_text(),affinity)

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--runtime-root',type=Path,required=True)
    p.add_argument('--input',action='append',required=True)
    a=p.parse_args()
    result=observe_environment(a.runtime_root,a.input)
    result['resource_observation']=observe_capacity()
    print(json.dumps(result,sort_keys=True))
if __name__=='__main__':main()
