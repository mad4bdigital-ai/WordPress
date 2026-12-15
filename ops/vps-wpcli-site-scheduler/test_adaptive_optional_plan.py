import unittest
from adaptive_optional_plan import plan


def resource(cpu=8, mem=1000, io=1000):
    return dict(cpu_cores=cpu,memory_bytes=mem,io_bytes_per_sec=io)


def snapshot(**kw):
    return dict(available=resource(),foreground_reserve=resource(1,100,100),
                observed_at=100,valid_until=120,health_verified=True,
                critical_pending=False,held_exclusive_keys=[],**kw)


def task(i, cost=None, **kw):
    t=dict(id=str(i),due=90,retry_after=0,optional_verified=True,pending=False,
           exclusive_keys=[],measured_cost=cost or resource(.2,10,10),cost_verified=True)
    t.update(kw)
    return t


class AdaptivePlanTests(unittest.TestCase):
    def runplan(self, tasks, **kw):
        s=snapshot();s.update(kw);return plan(s,tasks,now=110)

    def test_no_fixed_concurrency_ceiling(self):
        self.assertEqual(len(self.runplan([task(i) for i in range(25)])['planned']),25)

    def test_heavy_tasks_are_weighted(self):
        self.assertEqual(len(self.runplan([task(i,resource(4,10,10)) for i in range(4)])['planned']),1)

    def test_scales_to_host_capacity(self):
        tasks=[task(i,resource(1,10,10)) for i in range(20)]
        self.assertEqual(len(self.runplan(tasks,available=resource(4))['planned']),3)
        self.assertEqual(len(self.runplan(tasks,available=resource(16))['planned']),15)

    def test_memory_and_io_independent(self):
        self.assertEqual(len(self.runplan([task(i,resource(.1,500,1)) for i in range(3)])['planned']),1)
        self.assertEqual(len(self.runplan([task(i,resource(.1,1,500)) for i in range(3)])['planned']),1)

    def test_foreground_reserve(self):
        self.assertEqual(self.runplan([task(1)],foreground_reserve=resource())['planned'],[])

    def test_health_priority_and_freshness(self):
        for kwargs in ({'health_verified':False},{'critical_pending':True},
                       {'critical_pending':None},{'valid_until':110},{'observed_at':111}):
            self.assertEqual(self.runplan([task(1)],**kwargs)['planned'],[])

    def test_exclusive_keys_not_count(self):
        t=[task(1,exclusive_keys=['site-a']),task(2,exclusive_keys=['site-a']),
           task(3,exclusive_keys=['site-b'])]
        self.assertEqual(self.runplan(t)['planned'],['1','3'])
        self.assertEqual(self.runplan(t,held_exclusive_keys=['site-a'])['planned'],['3'])

    def test_due_retry_and_pending_unchanged(self):
        t=[task(1,due=111),task(2,retry_after=112),task(3,pending=True),task(4)]
        self.assertEqual(self.runplan(t)['planned'],['4'])

    def test_oldest_due_first(self):
        t=[task(1,resource(5,10,10),due=90),task(2,resource(5,10,10),due=80)]
        self.assertEqual(self.runplan(t)['planned'],['2'])

    def test_unknown_cost_and_owner_fail_closed(self):
        t=[task(1,cost_verified=False),task(2,optional_verified=False),
           task(3,measured_cost={'cpu_cores':0}),task(4)]
        self.assertEqual(self.runplan(t)['planned'],['4'])

    def test_malformed_resource_data(self):
        for bad in (resource(float('nan')),resource(-1),resource(True),{}):
            self.assertEqual(self.runplan([task(1)],available=bad)['planned'],[])

    def test_duplicate_task_identity_rejected(self):
        with self.assertRaises(ValueError):self.runplan([task(1),task(1)])

    def test_never_authorizes(self):
        self.assertIs(self.runplan([task(1)])['dispatch_authorized'],False)


if __name__=='__main__':unittest.main()
