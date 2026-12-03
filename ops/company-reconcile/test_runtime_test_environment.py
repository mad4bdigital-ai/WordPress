import hashlib,tempfile,unittest
from pathlib import Path
from runtime_test_environment import binary_digest,import_roots,classify_imports,observe_environment,cgroup_v2_chain,capacity_observation,observe_capacity
from runtime_source_inventory import canonical_sha256

class EnvironmentTests(unittest.TestCase):
    def test_import_syntax_no_execution(self):
        self.assertEqual(import_roots(b'import os, json as j\nfrom foo.bar import baz\nfrom . import thing\nraise RuntimeError()'),(['foo','json','os'],1))
    def test_ambiguous_import_not_bound(self):
        rows=classify_imports(['json','local','missing','vendor'],{'json','local'},{'json'},{'vendor':['vendor-dist']})
        self.assertEqual([r['state'] for r in rows],['ambiguous_candidates','local_source_candidate','unresolved','distribution_metadata_candidate'])
        self.assertTrue(all(not r['runtime_binding_verified'] for r in rows))
    def test_binary_hash(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d)/'binary';p.write_bytes(b'fixture')
            self.assertEqual(binary_digest(p),hashlib.sha256(b'fixture').hexdigest())
    def test_environment_scope_and_digest(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d);(p/'test_fixture.py').write_text('import json\n')
            r=observe_environment(p,['test_fixture.py']);env=r['environment_observation']
            self.assertEqual(r['environment_observation_sha256'],canonical_sha256(env))
            self.assertFalse(env['environment_complete'])
            self.assertFalse(env['runner_identity_authenticated'])
            self.assertFalse(env['result_reuse_authorized'])
    def test_path_and_duplicate_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            for files in (['../test.py'],['test.py','test.py']):
                with self.assertRaises(ValueError):observe_environment(d,files)


    def test_cgroup_ancestor_limits(self):
        files={'/proc/meminfo':'MemAvailable: 8192 kB',
               '/proc/self/cgroup':'0::/team/worker',
               '/proc/self/mountinfo':'1 2 0:1 / /cg rw - cgroup2 cgroup rw'}
        for path,cpu,limit,used in [('/cg/team/worker','max 100000','max','100'),
                                   ('/cg/team','150000 100000','4096','3000'),
                                   ('/cg','400000 100000','8192','5000')]:
            files[path+'/cpu.max']=cpu;files[path+'/memory.max']=limit;files[path+'/memory.current']=used
        r=capacity_observation(files.__getitem__,8)
        self.assertEqual(r['observed_cpu_ceiling_cores'],1.5)
        self.assertEqual(r['observed_memory_headroom_bytes'],1096)
        self.assertEqual(r['visible_cgroup_levels'],3)
        self.assertFalse(r['parallelism_authorized'])

    def test_nonroot_mount_scope_is_partial(self):
        chain,complete=cgroup_v2_chain('0::/team/worker','1 2 0:1 /team /cg rw - cgroup2 cgroup rw')
        self.assertEqual(chain,[Path('/cg/worker'),Path('/cg')])
        self.assertFalse(complete)

    def test_unobserved_resources_do_not_invent_capacity(self):
        def missing(path):raise FileNotFoundError(path)
        r=capacity_observation(missing,None)
        self.assertIsNone(r['observed_cpu_ceiling_cores'])
        self.assertIsNone(r['observed_memory_headroom_bytes'])
        self.assertIn('CGROUP_V2_SCOPE_UNOBSERVED',r['observation_gaps'])

    def test_live_observation_non_authorizing(self):
        r=observe_capacity()
        self.assertFalse(r['resource_capacity_verified'])
        self.assertFalse(r['parallelism_authorized'])

    def test_v1_separate_controller_ancestry(self):
        files={'/proc/meminfo':'MemAvailable: 8192 kB',
               '/proc/self/cgroup':'3:cpu,cpuacct:/team/worker\n4:memory:/team/worker',
               '/proc/self/mountinfo':'1 2 0:1 / /cpu rw - cgroup cgroup rw,cpu,cpuacct\n2 3 0:2 / /mem rw - cgroup cgroup rw,memory'}
        for path,quota,limit,used in [('team/worker','-1',str(2**63-4096),'100'),
                                      ('team','150000','4096','3000'),
                                      ('','400000','8192','5000')]:
            cpu=Path('/cpu')/path;mem=Path('/mem')/path
            files[str(cpu/'cpu.cfs_quota_us')]=quota
            files[str(cpu/'cpu.cfs_period_us')]='100000'
            files[str(mem/'memory.limit_in_bytes')]=limit
            files[str(mem/'memory.usage_in_bytes')]=used
        r=capacity_observation(files.__getitem__,8)
        self.assertEqual(r['observed_cpu_ceiling_cores'],1.5)
        self.assertEqual(r['observed_memory_headroom_bytes'],1096)
        self.assertEqual(r['visible_v1_cpu_levels'],3)
        self.assertEqual(r['visible_v1_memory_levels'],3)
        self.assertFalse(r['parallelism_authorized'])

    def test_v1_missing_controller_does_not_invent_quota(self):
        files={'/proc/meminfo':'MemAvailable: 8192 kB',
               '/proc/self/cgroup':'3:cpu:/worker',
               '/proc/self/mountinfo':'1 2 0:1 /worker /cpu rw - cgroup cgroup rw,cpu',
               '/cpu/cpu.cfs_quota_us':'50000','/cpu/cpu.cfs_period_us':'100000'}
        def read(path):
            if path not in files:raise FileNotFoundError(path)
            return files[path]
        r=capacity_observation(read,8)
        self.assertEqual(r['observed_cpu_ceiling_cores'],0.5)
        self.assertIsNone(r['observed_memory_limit_bytes'])
        self.assertIn('MEMORY_CONTROLLER_SCOPE_UNOBSERVED',r['observation_gaps'])
        self.assertIn('CGROUP_ANCESTORS_UNOBSERVED',r['observation_gaps'])
