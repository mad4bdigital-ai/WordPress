from pathlib import Path
import json

root=Path(__file__).resolve().parents[1]
files={
 "authorization":(root/"includes/class-mad4b-scp-authorization.php").read_text(encoding="utf-8"),
 "durable":(root/"includes/class-mad4b-scp-durable-execution.php").read_text(encoding="utf-8"),
 "remote":(root/"includes/class-mad4b-scp-remote-operation-parity.php").read_text(encoding="utf-8"),
}
required={
 "authorization":["MAD4B_SCP_Authorization_Target_Fingerprint::fingerprint","class-mad4b-scp-authorization-target-fingerprint.php"],
 "durable":["MAD4B_SCP_Durable_DB_Boundary::restore_epoch_preflight","MAD4B_SCP_Durable_DB_Boundary::commit_owned_transaction","class-mad4b-scp-durable-db-boundary.php"],
 "remote":["MAD4B_SCP_Managed_Skills_Lease::refresh","MAD4B_SCP_Managed_Skills_Lease::acquire","MAD4B_SCP_Managed_Skills_Lease::release","class-mad4b-scp-managed-skills-lease.php"],
}
for name,markers in required.items():
 for marker in markers:
  if marker not in files[name]:
   raise SystemExit("MAINTAINABILITY_DELEGATION_MISSING:"+name+":"+marker)
if "canonicalize_target_value" in files["authorization"]:
 raise SystemExit("AUTHORIZATION_TARGET_CANONICALIZATION_REABSORBED")
if "private static function compare_and_swap_option" in files["remote"]:
 raise SystemExit("REMOTE_SKILLS_LEASE_CAS_REABSORBED")
policy=json.loads((root/"config/architecture-maintainability-policy.json").read_text(encoding="utf-8"))
facades=policy["size_budgets"]["legacy_facades"]
limits={
 "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-remote-operation-parity.php":2200,
 "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-durable-execution.php":1100,
 "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-authorization.php":950,
}
for path,limit in limits.items():
 if int(facades.get(path,10**9))>limit:
  raise SystemExit("MAINTAINABILITY_RATCHET_NOT_TIGHTENED:"+path)

# Plugin activation/deactivation must remain a narrow governed facade;
# mutation policy, optimistic state and readback live in the domain executor.
abilities=(root/"includes/class-mad4b-scp-abilities.php").read_text(encoding="utf-8")
plugin_service_path=root/"includes/class-mad4b-scp-plugin-ability-service.php"
if not plugin_service_path.is_file():
 raise SystemExit("PLUGIN_ABILITY_SERVICE_MISSING")
plugin_service=plugin_service_path.read_text(encoding="utf-8")
for marker in ("class-mad4b-scp-plugin-ability-service.php", "MAD4B_SCP_Plugin_Ability_Service::plugin_activate", "MAD4B_SCP_Plugin_Ability_Service::plugin_deactivate"):
 if marker not in abilities:
  raise SystemExit("PLUGIN_LIFECYCLE_FACADE_DELEGATION_MISSING:"+marker)
for marker in ("MAD4B_SCP_Plugin_Lifecycle::mutation_preflight", "MAD4B_SCP_Plugin_Lifecycle::verify_state", "MAD4B_SCP_Policy::plugin_lifecycle_allowed", "MAD4B_SCP_Policy::plugin_lifecycle_protected", "MAD4B_SCP_Audit::record"):
 if marker not in plugin_service:
  raise SystemExit("PLUGIN_LIFECYCLE_SERVICE_GUARD_MISSING:"+marker)
if "private function plugin_site_active" in abilities or "activate_plugin( $plugin" in abilities or "deactivate_plugins( $plugin" in abilities:
 raise SystemExit("PLUGIN_LIFECYCLE_MUTATOR_REABSORBED")
if int(facades.get("wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-abilities.php",10**9))>1650:
 raise SystemExit("PLUGIN_LIFECYCLE_FACADE_RATCHET_NOT_TIGHTENED")

# Filesystem write/patch callback ABI remains stable while mutating logic is isolated.
filesystem_abilities=(root/"includes/class-mad4b-scp-filesystem-mutation-service.php").read_text(encoding="utf-8")
for method in ("filesystem_write", "filesystem_patch"):
 if f"MAD4B_SCP_Filesystem_Mutation_Service::{method}" not in abilities:
  raise SystemExit("FILESYSTEM_FACADE_DELEGATION_MISSING:"+method)
for expected in ("MAD4B_SCP_Policy::resolve_path", "MAD4B_SCP_Policy::can_mutate_file", "hash_equals(", "prepare_backup_root(", "rename( $temp, $path )", "MAD4B_SCP_Audit::record"):
 if expected not in filesystem_abilities:
  raise SystemExit("FILESYSTEM_MUTATION_GUARD_MISSING:"+expected)
if "private function atomic_write" in abilities:
 raise SystemExit("FILESYSTEM_ATOMIC_WRITE_REABSORBED")

# Keep pure authorization result interpretation in the decision graph while
# preserving the original public Authorization callback ABI.
decision_graph=(root/"includes/class-mad4b-scp-authorization-decision-graph.php").read_text(encoding="utf-8")
if "MAD4B_SCP_Authorization_Decision_Graph::permission_result( $result )" not in files["authorization"]:
 raise SystemExit("AUTHORIZATION_PERMISSION_RESULT_DELEGATION_MISSING")
for marker in ("public static function permission_result(", "is_wp_error( $result )", "'preflight_allowed'"):
 if marker not in decision_graph:
  raise SystemExit("AUTHORIZATION_DECISION_GRAPH_TRUTH_MISSING:"+marker)

# Preserve exact existing registry implementation, not a new admission decision.
import hashlib
import subprocess
registry_path="wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-resource-registry.php"
predecessor=subprocess.check_output(["git","show","07f06b2efd41e1ef4f519effd8077f17ee13c8ab:"+registry_path],cwd=root.parents[2])
assert hashlib.sha1(b"blob "+str(len(predecessor)).encode()+b"\x00"+predecessor).hexdigest()=="e960217373534fe9cec815a5480ccfdf2212b8b2", "RESOURCE_REGISTRY_PREDECESSOR_BLOB_MISMATCH"
original=predecessor.decode("utf-8")
start="\t/** Observe already registered row-store objects."
end="\tprivate static function observe() {"
guard="if ( ! defined( 'ABSPATH' ) ) { exit; }\n"
cls="final class MAD4B_SCP_Resource_Registry {\n"
req="require_once __DIR__ . '/trait-mad4b-scp-resource-provider-observation.php';\n"
use="\tuse MAD4B_SCP_Resource_Provider_Observation_Trait;\n"
header="<?php\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n\n/** Native provider discovery and passive storage/effect observation. */\ntrait MAD4B_SCP_Resource_Provider_Observation_Trait {\n"
# Preserve the original extraction AND reconcile the separately observed successor
# changes. The successor is immutable Git evidence, not the candidate file.
successor_bytes=subprocess.check_output(["git","show","71bff964a73627e763af7c8cc459df4213c26e47:"+registry_path],cwd=root.parents[2])
assert hashlib.sha1(b"blob "+str(len(successor_bytes)).encode()+b"\x00"+successor_bytes).hexdigest()=="5e1a902689c7b275e4569f5273034799c05bee99", "RESOURCE_REGISTRY_SUCCESSOR_BLOB_MISMATCH"
successor=successor_bytes.decode("utf-8")
inv_req="require_once __DIR__ . '/trait-mad4b-scp-resource-registry-inventory.php';\n"
inv_use="\tuse MAD4B_SCP_Resource_Registry_Inventory_Trait;\n"
inv_header="<?php\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n\n/** Native registry discovery, bounded inventory and independent readback. */\ntrait MAD4B_SCP_Resource_Registry_Inventory_Trait {\n"
def without_reviewed_successor_regions(source):
 # Only the four explicitly reviewed regions may differ from the old extraction.
 cache="\t/** Source-reviewed advisory projection for the exact custom metadata owner."
 if cache in source:
  source=source[:source.index(cache)]+source[source.index("\t/** Recheck an exact previously observed preimage",source.index(cache)):]
 a=source.index("    public static function observe_scalar_writer_requirements(")
 b=source.index("    /** Resolve an existing custom cache intent",a)
 source=source[:a]+source[b:]
 return source[:source.index("\tpublic static function inventory( array $input ) {")]

def check_resource_extraction(facade, trait, inventory):
 assert all(original.count(anchor)==1 for anchor in (start,end,guard,cls))
 block=original[original.index(start):original.index(end)]
 assert trait==header+block+"}\n", "RESOURCE_PROVIDER_OBSERVATION_BYTE_DRIFT"
 expected=original.replace(block,"",1).replace(guard,guard+req,1).replace(cls,cls+use,1)
 assert without_reviewed_successor_regions(expected)==without_reviewed_successor_regions(successor), "RESOURCE_REGISTRY_UNREVIEWED_SUCCESSOR_DRIFT"
 assert successor.count(end)==1 and successor.endswith("}\n")
 inventory_block=successor[successor.index(end):-2]
 expected_facade=successor.replace(inventory_block,"",1).replace(req,req+inv_req,1).replace(use,use+inv_use,1)
 assert facade==expected_facade, "RESOURCE_REGISTRY_FACADE_BYTE_DRIFT"
 assert inventory==inv_header+inventory_block+"}\n", "RESOURCE_REGISTRY_INVENTORY_BYTE_DRIFT"
 assert max(len(facade.splitlines()),len(trait.splitlines()),len(inventory.splitlines()))<=int(policy["size_budgets"]["new_php_domain_service_max_lines"])
registry=(root/"includes/class-mad4b-scp-resource-registry.php").read_text(encoding="utf-8")
observation=(root/"includes/trait-mad4b-scp-resource-provider-observation.php").read_text(encoding="utf-8")
inventory=(root/"includes/trait-mad4b-scp-resource-registry-inventory.php").read_text(encoding="utf-8")
check_resource_extraction(registry,observation,inventory)
for bad_facade,bad_trait,bad_inventory in (
 (registry.replace(req,""),observation,inventory),
 (registry.replace(inv_use,""),observation,inventory),
 (registry,observation+"\n",inventory),
 (registry,observation.replace("'authorizing'=>false","'authorizing'=>true",1),inventory),
 (registry,observation,inventory+"\n"),
 (registry,observation,inventory.replace("'write_qualified' => false","'write_qualified' => true",1)),
):
 assert (bad_facade,bad_trait,bad_inventory)!=(registry,observation,inventory)
 try:
  check_resource_extraction(bad_facade,bad_trait,bad_inventory)
 except AssertionError:
  continue
 raise AssertionError("RESOURCE_REGISTRY_MUTATION_NOT_DETECTED")
print("RESOURCE_REGISTRY_PROVIDER_OBSERVATION_AND_INVENTORY_BYTE_PARITY: PASS")

print("mad4b.maintainability-domain-service-decomposition.v1: PASS")
