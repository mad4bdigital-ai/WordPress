"""Select affected policy checks for independent reinspection."""
from graphlib import TopologicalSorter


def schedule(checks, dependencies, fingerprints, previous=None):
    names = [row['check'] for row in checks]
    known = set(names)
    if len(names) != len(known) or set(dependencies) - known:
        raise ValueError('INVALID_CHECK_REGISTRY')
    graph = {}
    for name in names:
        parents = dependencies.get(name, [])
        if not isinstance(parents, list) or set(parents) - known:
            raise ValueError('UNKNOWN_CHECK_DEPENDENCY')
        graph[name] = parents
    order = list(TopologicalSorter(graph).static_order())
    changed = set()
    for name in order:
        fingerprint = fingerprints.get(name)
        if previous is None or (fingerprint and previous.get(name) != fingerprint):
            changed.add(name)
        if changed.intersection(graph[name]):
            changed.add(name)
    return [name for name in order if name in changed]
