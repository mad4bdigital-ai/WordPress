"""Advisory capacity and budget review; never reserves a worker or opens a fence."""
from compare import digest

def positive_int(n):
    return type(n) is int and n>0

def nonnegative_int(n):
    return type(n) is int and n>=0

def review(plan,impact,capacity,storage,scenario=None):
    if (plan.get('contract')!='mad4b.database.transactional-backup-plan.v1'
        or impact.get('contract')!='mad4b.database.instance-impact-review.v1'
        or plan.get('authorizing') is not False or impact.get('authorizing') is not False
        or plan.get('execution_authorized') is not False
        or any(plan.get(k)!=impact.get(v) for k,v in (
            ('target','target'),('target_sha256','native_target_sha256'),('snapshot_sha256','snapshot_sha256')))):
        raise ValueError('BACKUP_CAPACITY_CONTEXT_MISMATCH')
    if (capacity.get('contract')!='mad4b.hub.adaptive-concurrency.v1'
        or capacity.get('global_scope')!='site_all_batches_all_executors'
        or capacity.get('never_preempts_running_tasks') is not True
        or not nonnegative_int(capacity.get('effective'))
        or not positive_int(capacity.get('maximum'))
        or capacity['effective']>capacity['maximum']):
        raise ValueError('ORIGINAL_CAPACITY_OBSERVATION_INVALID')
    if (storage.get('contract')!='mad4b.database.storage-observation.v1'
        or storage.get('authorizing') is not False
        or not positive_int(storage.get('total_bytes'))
        or not nonnegative_int(storage.get('available_bytes'))
        or storage['available_bytes']>storage['total_bytes']
        or not nonnegative_int(storage.get('available_inodes'))
        or not positive_int(storage.get('observed_epoch'))):
        raise ValueError('STORAGE_OBSERVATION_INVALID')
    scope=impact['scopes']['TARGET']
    data,index=scope.get('data_bytes_estimate'),scope.get('index_bytes_estimate')
    if not nonnegative_int(data) or not nonnegative_int(index):
        raise ValueError('STORAGE_ESTIMATE_INVALID')
    # Whole target estimate, even for a selected subset. Neither a dump-size
    # bound nor evidence of the destination filesystem for a future restore.
    total=data+index
    model=None
    if scenario is not None:
        # Explicit hypothetical or separately measured inputs, not invented
        # defaults; the model itself does not independently validate provenance.
        required={'estimated_dump_bytes','estimated_restore_bytes','capture_bytes_per_second',
                  'coordination_seconds','reserve_bytes','maximum_hold_seconds'}
        if type(scenario) is not dict or set(scenario)!=required or any(
            not nonnegative_int(scenario[k]) for k in required) or any(
            not positive_int(scenario[k]) for k in ('estimated_dump_bytes','capture_bytes_per_second','maximum_hold_seconds')):
            raise ValueError('CAPACITY_SCENARIO_INVALID')
        # Integer ceil; avoid float overflow and rounding errors.
        rate=scenario['capture_bytes_per_second']
        seconds=(scenario['estimated_dump_bytes']+rate-1)//rate+scenario['coordination_seconds']
        required_bytes=scenario['estimated_dump_bytes']+scenario['estimated_restore_bytes']+scenario['reserve_bytes']
        model={'scenario_sha256':digest(scenario),'estimated_hold_seconds':seconds,
               'declared_maximum_hold_seconds':scenario['maximum_hold_seconds'],
               'proposed_hold_budget_seconds':plan['hold_budget_seconds'],
               'fits_declared_hold_limit':seconds<=scenario['maximum_hold_seconds'],
               'fits_proposed_plan_budget':seconds<=plan['hold_budget_seconds'],
               'estimated_combined_storage_bytes':required_bytes,
               'fits_observed_filesystem':required_bytes<=storage['available_bytes'],
               'input_measurements_independently_verified':False}
    active=capacity.get('observed_active_tasks')
    observed_headroom=max(0,capacity['effective']-active) if nonnegative_int(active) else None
    state=('DEFERRED_ORIGINAL_CAPACITY_ZERO' if capacity['effective']==0 else
           'DEFERRED_OBSERVED_CAPACITY_OCCUPIED' if observed_headroom==0 else
           'DEFERRED_NO_STORAGE_HEADROOM' if storage['available_bytes']==0 or storage['available_inodes']==0 else
           'MEASUREMENT_REQUIRED' if model is None else
           'SCENARIO_EXCEEDS_DECLARED_BUDGET' if not all(model[k] for k in
               ('fits_declared_hold_limit','fits_proposed_plan_budget','fits_observed_filesystem')) else
           'SCENARIO_FITS_NOT_ADMISSION')
    return {'contract':'mad4b.database.backup-capacity-review.v1','state':state,
            'plan_sha256':digest(plan),'impact_sha256':digest(impact),'capacity_sha256':digest(capacity),
            'storage_sha256':digest(storage),'original_effective_concurrency':capacity['effective'],
            'observed_active_tasks':active if nonnegative_int(active) else None,
            'observed_worker_headroom':observed_headroom,'target_data_bytes_estimate':data,
            'target_index_bytes_estimate':index,'target_storage_bytes_estimate':total,
            'observed_available_bytes':storage['available_bytes'],'observed_available_inodes':storage['available_inodes'],
            'scenario':model,'actual_capture_duration_verified':False,'destination_capacity_verified':False,
            'hold_budget_qualified':False,'worker_reserved':False,'execution_admitted':False,
            'authorizing':False,'mutation_performed':False}
