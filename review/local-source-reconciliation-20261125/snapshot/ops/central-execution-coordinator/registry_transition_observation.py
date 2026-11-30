"""Advisory exact-byte comparison only. Never changes a pin, signer or HOLD."""
import hashlib,json,os,stat
from pathlib import Path
D=Path('/opt/mad4b/operations/execution-preflight')
H=Path('/opt/mad4b-company-transport/native-313-independent')
E=H/'dynamic-operation-registry-v1/enrolled'
HOLD=H/'host-source-v1/original305-readiness-ambiguous-write-HOLD.json'
EXPECTED='b3746d97f1440ecf69fdcb5a9b33042a4fcf1349122ea93420bd5002f43d3b12'
R=Path('/opt/mad4b-company-provisioning/reports')
BASE=R/'host-v85-firstparty-anchor-registry-20261118/ACTIVE-ROOT-REGISTRY-INDEX.BEFORE-v85.json'
MID=R/'host-v87-original306-claim-schema-20261118/live-rollback/index.json'

def read(path):
    with os.fdopen(os.open(path,os.O_RDONLY|os.O_NOFOLLOW),'rb') as f:
        s=os.fstat(f.fileno())
        if not stat.S_ISREG(s.st_mode) or s.st_uid!=0 or s.st_mode&0o022 or not 0<s.st_size<=1048576:raise ValueError('untrusted observation file')
        data=f.read(1048577)
    if len(data)!=s.st_size:raise ValueError('observation file changed')
    return json.loads(data),hashlib.sha256(data).hexdigest()

def classify(evidence,baseline,intermediate,current,hold):
    state='REGISTRY_TRANSITION_EVIDENCE_UNVERIFIED'
    if (evidence.get('contract')=='mad4b.original305.registry-transition-incident-evidence.v1' and evidence.get('authorizing') is False and evidence.get('release_authorized') is False and evidence.get('original_v8_index',{}).get('sha256')==baseline==EXPECTED and evidence.get('v85_index',{}).get('sha256')==intermediate and evidence.get('v87_index',{}).get('sha256')==current and evidence.get('hold_sha256')==hold and evidence.get('original_manifest_digests_preserved') is True and evidence.get('current_manifest_digests_verified')==6):
        state='DOCUMENTED_REGISTRY_TRANSITION_AWAITING_INDEPENDENT_REVIEW'
    return {'state':state,'registry_sha256':current,'hold_sha256':hold,'historical_evidence_only':True,'automatic_retry_allowed':False,'authorization_conferred':False,'next_action':'ORIGINAL_FIRSTPARTY_HOLD_INCIDENT_REVIEW' if state.startswith('DOCUMENTED_') else 'REVIEW_CURRENT_EXACT_TRANSITION_EVIDENCE'}

def observe(reader=read):
    try:
        evidence,_=reader(D/'ORIGINAL305-REGISTRY-TRANSITION-REVIEW-20261124.json');_,baseline=reader(BASE);_,intermediate=reader(MID);index,current=reader(E/'index.json');_,hold=reader(HOLD)
        rows=index['providers'];names=set()
        for row in rows:
            rel=row['manifest'];p=Path(rel)
            if p.is_absolute() or '..' in p.parts or rel in names:raise ValueError('invalid manifest path')
            names.add(rel)
            if reader(E/p)[1]!=row['sha256']:raise ValueError('manifest changed')
        if len(rows)!=6 or reader(E/'index.json')[1]!=current or reader(HOLD)[1]!=hold:raise ValueError('transition changed during read')
        return classify(evidence,baseline,intermediate,current,hold)
    except (OSError,ValueError,TypeError,KeyError,AttributeError):
        return {'state':'REGISTRY_TRANSITION_EVIDENCE_UNAVAILABLE','historical_evidence_only':True,'automatic_retry_allowed':False,'authorization_conferred':False,'next_action':'REVIEW_CURRENT_EXACT_TRANSITION_EVIDENCE'}
