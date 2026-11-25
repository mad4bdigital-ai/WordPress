"""Synthetic lifecycle acceptance model. No production interfaces or authority."""
from enum import Enum, auto

# These graphs model the observed dependency problem, not a runtime policy.
LEGACY = {
    "owner_enrollment": {"issuer_qualification"},
    "issuer_qualification": {"release_review"},
    "release_review": {"owner_enrollment"},
}
PROPOSED = {
    "independent_issuer_review": set(),
    "bootstrap_release_review": {"independent_issuer_review"},
    "owner_registration": {"bootstrap_release_review", "independent_issuer_review"},
    "runtime_release_review": {"owner_registration"},
    "guard_transition_review": {"runtime_release_review", "independent_issuer_review"},
}

def unresolved(graph):
    """Return unresolved dependency nodes, including cycles and unknown inputs."""
    remaining = {k:set(v) for k,v in graph.items()}
    while remaining:
        ready = {k for k,v in remaining.items() if not v}
        if not ready:
            break
        remaining = {k:v-ready for k,v in remaining.items() if k not in ready}
    return tuple(sorted(remaining))

class Stage(Enum):
    LEGACY_HOLD = auto()
    ISSUER_REVIEWED = auto()
    BOOTSTRAP_REHEARSED = auto()
    OWNER_REHEARSED = auto()
    RUNTIME_REHEARSED = auto()

class Fixture(Enum):
    INDEPENDENT_REVIEW = auto()
    BOOTSTRAP_ACCEPTANCE = auto()
    OWNER_ACCEPTANCE = auto()
    RUNTIME_ACCEPTANCE = auto()
    FAILED_ACCEPTANCE = auto()

class Rehearsal:
    """Test-only state progression; fixtures cannot be translated into real proofs."""
    def __init__(self):
        self.stage = Stage.LEGACY_HOLD

    def observe(self, event):
        transitions = {
            (Stage.LEGACY_HOLD, Fixture.INDEPENDENT_REVIEW): Stage.ISSUER_REVIEWED,
            (Stage.ISSUER_REVIEWED, Fixture.BOOTSTRAP_ACCEPTANCE): Stage.BOOTSTRAP_REHEARSED,
            (Stage.BOOTSTRAP_REHEARSED, Fixture.OWNER_ACCEPTANCE): Stage.OWNER_REHEARSED,
            (Stage.OWNER_REHEARSED, Fixture.RUNTIME_ACCEPTANCE): Stage.RUNTIME_REHEARSED,
        }
        if not isinstance(event, Fixture):
            raise ValueError("fixture_only")
        if event is Fixture.FAILED_ACCEPTANCE:
            self.stage = Stage.LEGACY_HOLD
        elif (self.stage, event) in transitions:
            self.stage = transitions[self.stage,event]
        else:
            raise ValueError("out_of_order_fixture")
        return self.report()

    def report(self):
        return {"fixture_stage":self.stage.name, "simulation_only":True,
                "owner_registered":False, "authority_conferred":False,
                "guard_changed":False, "release_approved":False,
                "live_mutation":False}
