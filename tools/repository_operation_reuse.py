"""Connect repository evidence to the original runtime; never dispatch mutations."""
import re
from repository_evidence_ledger import validate, digest, observations

NAMESPACE = 'repository_qualification_plan.v1'
CONTEXT_FIELDS = frozenset(('source_sha256', 'target_sha256', 'dependencies_sha256',
                           'provider_sha256', 'policy_sha256', 'executor_sha256'))


def retain_plan(store, plan):
    validate(plan)
    key = plan['plan_sha256']
    source, target = 'git:' + plan['base'], 'git:' + plan['head']
    previous = store.retrieve(NAMESPACE, key, source, target)
    if previous is None:
        store.store(NAMESPACE, key, source, target, plan)
    elif validate(previous['data']) != plan:
        raise ValueError('REPOSITORY_PLAN_IDENTITY_CONFLICT')
    saved = store.retrieve(NAMESPACE, key, source, target)
    if saved is None or validate(saved['data']) != plan:
        raise ValueError('REPOSITORY_PLAN_READBACK_MISMATCH')
    return {'contract': 'mad4b.repository-runtime-evidence-handoff.v1',
            'plan_sha256': key, 'base': plan['base'], 'head': plan['head'],
            'component_observations': observations(plan),
            'state': 'RETAINED' if previous is None else 'ALREADY_RETAINED',
            'historical_only': True, 'store_freshness_expired': saved['stale'],
            'site_operation_completed': False, 'authorizing': False}


def review_operation(store, registry, *, source, target, entity, operation,
                     executor, context, desired_target_sha256, readback=None):
    """Fresh operator-bound native readback is required; equality is advisory."""
    def valid_sha(value):
        return isinstance(value, str) and re.fullmatch('[a-f0-9]{64}', value)
    if (not isinstance(context, dict) or set(context) != CONTEXT_FIELDS
            or not all(valid_sha(v) for v in context.values())
            or not valid_sha(desired_target_sha256)
            or any(not isinstance(v, str) or not v.strip()
                   for v in (source, target, entity, operation, executor))
            or source.rstrip('/') == target.rstrip('/')):
        raise ValueError('OPERATION_REUSE_CONTEXT_INVALID')
    context = dict(context)
    identity = dict(source=source, target=target, entity=entity,
                    operation=operation, executor=executor)
    prior = store.review_reconciliation(source, target, entity, context)
    qualification = registry.review_qualification(target, operation, executor, context)
    result = {'contract': 'mad4b.dynamic-operation-reuse-review.v1', **identity,
              'context_sha256': digest(context), 'desired_target_sha256': desired_target_sha256,
              'historical_state': prior['state'], 'qualification_state': qualification['state'],
              'state': 'CURRENT_READBACK_REQUIRED', 'readback_observed': False,
              'write_proposed': None, 'skip_write': False, 'execution_authorized': False,
              'execution_reuse_authorized': False, 'write_admitted': False,
              'closure_verified': False}
    if prior['state'] == 'INDEPENDENT_READBACK_REQUIRED':
        result['state'] = 'RECOVERY_REQUIRED_BEFORE_REPLAY'
        return result
    if readback is None:
        return result
    observed = readback()
    if (not isinstance(observed, dict)
            or any(observed.get(k) != v for k, v in identity.items())
            or observed.get('context') != context
            or observed.get('observed_target_sha256') != context['target_sha256']
            or observed.get('mutation_performed') is not False):
        result['state'] = 'READBACK_CONTEXT_CHANGED_OR_UNVERIFIED'
        return result
    result['readback_observed'] = True
    result['readback_sha256'] = digest(observed)
    if context['target_sha256'] == desired_target_sha256:
        result.update(state='CURRENT_PARITY_NO_WRITE_PROPOSED', write_proposed=False)
    else:
        result.update(state='CURRENT_DRIFT_PLAN_REQUIRED' if qualification['state'] == 'QUALIFICATION_CANDIDATE'
                      else 'REQUALIFICATION_REQUIRED', write_proposed=True)
    return result
