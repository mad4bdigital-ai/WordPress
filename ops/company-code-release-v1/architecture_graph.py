"""Evidence graph: placement and declared ownership remain independent."""
import json
from collections import defaultdict

DOMAINS={'add_action':'hook','do_action':'hook','add_filter':'filter','apply_filters':'filter','get_option':'option','update_option':'option','delete_option':'option','add_shortcode':'shortcode','register_rest_route':'rest_namespace','register_post_type':'post_type','register_taxonomy':'taxonomy','wp_schedule_event':'cron_timestamp'}

def build_graph(inventory, catalog):
    nodes, edges, findings = {}, [], []
    declarations=defaultdict(set)
    def node(kind, key):
        identity=kind+':'+key
        nodes[identity]={'id':identity,'kind':kind,'key':key}
        return identity
    def edge(source, target, relation, **evidence):
        edges.append({'source':source,'target':target,'relation':relation,'evidence':evidence})
    for component in catalog['components']:
        owner=node('release_component',component['id'])
        for path in component['files']:
            declarations[path].add(owner)
            edge(owner,node('source_file',path),'DECLARES_RELEASE_MEMBERSHIP')
    for file in inventory['files']:
        path=file['path']; source=node('source_file',path)
        edge(node('placement',file['placement']),source,'CONTAINS',blob=file['blob'])
        for index, observation in enumerate(file['observations']):
            domain=DOMAINS.get(observation['operation'])
            if not domain or observation['literal'] is None or domain=='cron_timestamp':
                findings.append({'classification':'UNRESOLVED_OWNERSHIP','path':path,'observation':observation}); continue
            target=node(domain,observation['literal'])
            edge(source,target,observation['edge'],blob=file['blob'],line=observation['line'],operation=observation['operation'],observation_index=index,confidence='LEXICAL_ONLY')
        if len(declarations[path])>1:
            findings.append({'classification':'OVERLAPPING_RELEASE_MEMBERSHIP','path':path,'components':sorted(declarations[path])})
    return {'contract':'mad4b.architecture.evidence-graph.v1','source_commit':inventory['source_commit'],'nodes':sorted(nodes.values(),key=lambda n:n['id']),'edges':edges,'findings':findings,'coverage_gaps':inventory['gaps'],'ownership_certified':False,'transfer_authorized':False}
