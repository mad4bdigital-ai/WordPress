import assert from "node:assert/strict";
import { resolveSiteBrowserAdapter as resolve, assertSiteBindingUnchanged, assertSitePlanBound, assertSiteResultBound } from "./site-adapter-resolver.mjs";
const etg = { provider_contract:"etg.dfsb.browser-acceptance-provider.v2",driver_id:"etg-dfsb",evidence_contract:"etg.dfsb.browser-acceptance-evidence.v1" };
const royal = { provider_contract:"demo.royal-provider.v1",driver_id:"demo-royal",evidence_contract:"demo.royal-evidence.v1" };
const provider = (id,driver,slug,profile) => ({provider_id:id,contract:driver.provider_contract,
  descriptor:{provider_id:id,contract:driver.provider_contract,read_only:true,authorizing:false,
    recognition:{source_plugins:[slug]}},
  capabilities:{provider_id:id,provider_contract:driver.provider_contract,read_only:true,authorizing:false,default_profile_id:profile}});
const match=(id,slug)=>({provider_id:id,source_plugins:[slug],matched_plugins:1,recognized:true,certified:false,authorizing:false});
const example=(where="etg")=>{
 const other=where!=="etg", origin=other?"https://staging.allroyalegypt.com":"https://staging.egypttourgates.com";
 const slug=other?"royal-plugin":"etg-dynamic-filter-seo-bridge",driver=other?royal:etg,id=other?"royal-provider":"etg-dfsb";
 return {contract:"mad4b.browser-acceptance-capabilities.v1",site_origin:origin,read_only:true,authorizing:false,
 provider_count:1,providers:[provider(id,driver,slug,other?"site.v1":"tours")],
 site_discovery:{contract:"mad4b.site-capability-discovery.v1",origin,read_only:true,authorizing:false,
 discovery_complete:true,certification_issued:false,snapshot_sha256:"f".repeat(64),
 plugins:[slug,"unmapped-plugin"],
 plugin_versions:[{slug,basename:slug+"/main.php",version:"1.0.0"},
 {slug:"unmapped-plugin",basename:"unmapped-plugin/main.php",version:"1.0.0"}],
 plugin_versions_complete:true,theme_version_complete:true,
 theme:{stylesheet:"test-theme",version:"1.0.0",parent_stylesheet:"",parent_version:""},
 post_types:["post","page","tour"],taxonomies:["category","tour_type"],unmapped_plugins:["unmapped-plugin"],provider_matches:[match(id,slug)]},
 operator_preference:{contract:"mad4b.browser-operator-preference.v1",read_only:true,authorizing:false,
 preference_valid:true,configuration_revision:"a".repeat(32),executor:"auto",profile_id:"",site_provider_id:"",
 credential_verified:false,external_runner_connected:false,site_provider_registered_by_preference:false}};
};
const options={approvedDrivers:[etg,royal]};
const etgResult=resolve(example(),options);
assert.equal(etgResult.siteProviderId,"etg-dfsb");
assert.equal(etgResult.profileId,"tours");
assert.equal(etgResult.externallyCertified,false);
assert.deepEqual(etgResult.unmappedPlugins,["unmapped-plugin"]);
const nested=example();
nested.site_origin="https://staging.egypttourgates.com/travel";
nested.site_discovery.origin=nested.site_origin;
assert.equal(resolve(nested,options).siteOrigin,nested.site_origin);
const royalResult=resolve(example("royal"),options);
assert.equal(royalResult.siteProviderId,"royal-provider");
assert.equal(royalResult.profileId,"site.v1");
assert.throws(()=>resolve(example("royal"),{approvedDrivers:[etg]}),/site_browser_external_driver_not_approved/);
const unknown=example();unknown.providers=[];unknown.provider_count=0;unknown.site_discovery.provider_matches=[];
unknown.site_discovery.unmapped_plugins = unknown.site_discovery.plugins.slice();
assert.throws(()=>resolve(unknown,options),/site_browser_site_adapter_missing/);
const badTheme=example();badTheme.site_discovery.theme_version_complete=false;
assert.throws(()=>resolve(badTheme,options),/site_browser_discovery_invalid_or_incomplete/);
const unknownParent=example();unknownParent.site_discovery.theme.parent_stylesheet="parent-theme";
assert.throws(()=>resolve(unknownParent,options),/site_browser_discovery_invalid_or_incomplete/);
const missingVersion=example();missingVersion.site_discovery.plugin_versions_complete=false;
assert.throws(()=>resolve(missingVersion,options),/site_browser_discovery_invalid_or_incomplete/);
const badVersion=example();badVersion.site_discovery.plugin_versions[0].version="";
assert.throws(()=>resolve(badVersion,options),/site_browser_discovery_invalid_or_incomplete/);
const traversal=example();traversal.site_discovery.plugin_versions[0].basename="../main.php";
assert.throws(()=>resolve(traversal,options),/site_browser_discovery_invalid_or_incomplete/);
const changed=example();changed.site_discovery.snapshot_sha256="b".repeat(64);
assert.throws(()=>assertSiteBindingUnchanged(etgResult,resolve(changed,options)),/site_browser_binding_changed:discoverySha256/);
const misleading=example();
misleading.site_discovery.plugin_versions[0].basename="elsewhere/main.php";
assert.throws(()=>resolve(misleading,options),/site_browser_discovery_invalid_or_incomplete/);
const malformedType=example();malformedType.site_discovery.post_types.push({evil:"cpt"});
assert.throws(()=>resolve(malformedType,options),/site_browser_discovery_invalid_or_incomplete/);
const missingMatch=example();missingMatch.site_discovery.provider_matches=[];
assert.throws(()=>resolve(missingMatch,options),/site_browser_discovery_match_incomplete/);
const duplicateMatch=example();duplicateMatch.site_discovery.provider_matches.push(
  {...duplicateMatch.site_discovery.provider_matches[0]});
assert.throws(()=>resolve(duplicateMatch,options),/site_browser_discovery_match_invalid/);
const fakeUnmapped=example();fakeUnmapped.site_discovery.unmapped_plugins=[];
assert.throws(()=>resolve(fakeUnmapped,options),/site_browser_unmapped_plugin_projection_invalid/);
const fake=example();fake.site_discovery.provider_matches[0].matched_plugins=0;
assert.throws(()=>resolve(fake,options),/site_browser_discovery_match_invalid/);
fake.site_discovery.provider_matches[0].matched_plugins=1;fake.site_discovery.certification_issued=true;
assert.throws(()=>resolve(fake,options),/site_browser_discovery_invalid_or_incomplete/);
const mismatched=example();
mismatched.providers[0].descriptor.recognition.source_plugins=["unmapped-plugin"];
assert.throws(()=>resolve(mismatched,options),/site_browser_provider_recognition_mismatch/);
const duplicated=example();duplicated.providers.push(provider("another",royal,"royal-plugin","v1"));
duplicated.provider_count=2;duplicated.site_discovery.plugins.push("royal-plugin");
duplicated.site_discovery.plugin_versions.push({slug:"royal-plugin",basename:"royal-plugin/main.php",version:"1.0.0"});duplicated.site_discovery.provider_matches.push(match("another","royal-plugin"));
assert.throws(()=>resolve(duplicated,options),/site_browser_site_adapter_ambiguous/);
duplicated.operator_preference.site_provider_id="etg-dfsb";
assert.equal(resolve(duplicated,options).siteProviderId,"etg-dfsb");
const generic = {
  provider_contract:"mad4b.capability-browser-provider.v1",
  driver_id:"mad4b-declarative-capabilities",
  evidence_contract:"mad4b.capability-browser-evidence.v1"
};
const mixed=example();
mixed.providers.push(provider("mad4b-native-public",generic,"mad4b-site-control-plane","public-canonical"));
mixed.provider_count=2;
mixed.site_discovery.plugins.push("mad4b-site-control-plane");
mixed.site_discovery.plugin_versions.push({slug:"mad4b-site-control-plane",
  basename:"mad4b-site-control-plane/main.php",version:"1.0.0"});
mixed.site_discovery.provider_matches.push(match("mad4b-native-public","mad4b-site-control-plane"));
mixed.providers[1].descriptor.selection_role="supplemental";
const mixedOptions={approvedDrivers:[etg,royal,generic]};
assert.equal(resolve(mixed,mixedOptions).siteProviderId,"etg-dfsb");
const savedGeneric=structuredClone(mixed);
savedGeneric.operator_preference.profile_id="public-canonical";
assert.equal(resolve(savedGeneric,mixedOptions).siteProviderId,"mad4b-native-public");
const genericOnly=structuredClone(mixed);
genericOnly.providers=genericOnly.providers.slice(1);
genericOnly.provider_count=1;
genericOnly.site_discovery.provider_matches=genericOnly.site_discovery.provider_matches.slice(1);
genericOnly.site_discovery.unmapped_plugins=["etg-dynamic-filter-seo-bridge","unmapped-plugin"];
assert.equal(resolve(genericOnly,mixedOptions).siteProviderId,"mad4b-native-public");
// Oracle selection must bind BOTH signed site claim and review-owned driver
// manifest. Presence of a booking form or ETG plugin cannot grant booking.
const scopedEtg={...etg,approved_oracles:["browser.ajax_round_trip"]};
const scopedGeneric={...generic,approved_oracles:["browser.canonical_path"]};
const scopedOptions={approvedDrivers:[scopedEtg,scopedGeneric]};
const scoped=structuredClone(mixed);
scoped.providers[0].capabilities.capabilities=["browser.ajax_round_trip"];
scoped.providers[1].capabilities.capabilities=["browser.canonical_path"];
const selectedAjax=resolve(scoped,{...scopedOptions,requestedOracles:["browser.ajax_round_trip"]});
assert.equal(selectedAjax.siteProviderId,"etg-dfsb");
assert.deepEqual(selectedAjax.requestedOracles,["browser.ajax_round_trip"]);
assert.equal(selectedAjax.oracleScopeCertified,false);
const selectedCanonical=resolve(scoped,{...scopedOptions,requestedOracles:["browser.canonical_path"]});
assert.equal(selectedCanonical.siteProviderId,"mad4b-native-public");
assert.throws(()=>resolve(scoped,{...scopedOptions,requestedOracles:["booking.quote"]}),
  /site_browser_requested_oracle_not_approved/);
assert.throws(()=>resolve(scoped,{...scopedOptions,
  requestedOracles:["browser.ajax_round_trip","booking.quote"]}),
  /site_browser_requested_oracle_not_approved/);
assert.throws(()=>resolve(scoped,{...scopedOptions,
  requestedOracles:["browser.canonical_path","browser.canonical_path"]}),
  /site_browser_requested_oracles_invalid/);
const forgedOracle=structuredClone(scoped);
forgedOracle.providers[1].capabilities.capabilities.push("booking.quote");
assert.throws(()=>resolve(forgedOracle,{...scopedOptions,requestedOracles:["booking.quote"]}),
  /site_browser_requested_oracle_not_approved/);
const maliciousSavedPreference=structuredClone(scoped);
maliciousSavedPreference.operator_preference.site_provider_id="mad4b-native-public";
assert.throws(()=>resolve(maliciousSavedPreference,{...scopedOptions,
  requestedOracles:["browser.ajax_round_trip"]}),
  /site_browser_selected_provider_oracle_scope_unapproved/);
const unsignedOraclePlan={contract:"mad4b.browser-acceptance-plan.v1",
  state:"ready",origin:selectedAjax.siteOrigin+"/",
  provider_id:selectedAjax.siteProviderId,provider_contract:selectedAjax.siteProviderContract,
  profile_id:selectedAjax.profileId,suite:"browser_runtime",read_only:true,authorizing:false,
  plan_digest:"f".repeat(64),plan_signature:"a".repeat(64),
  cases:[{case_id:"a"}]};
assert.throws(()=>assertSitePlanBound(selectedAjax,unsignedOraclePlan),
  /site_browser_plan_binding_mismatch/);
assertSitePlanBound(selectedAjax,{...unsignedOraclePlan,
  required_oracles:["browser.ajax_round_trip"]});
const differentRequest=resolve(scoped,{...scopedOptions,requestedOracles:[]});
assert.throws(()=>assertSiteBindingUnchanged(selectedAjax,differentRequest),
  /site_browser_binding_changed:requestedOracles/);
const invalidRole=structuredClone(mixed);
invalidRole.providers[1].descriptor.selection_role="force-primary";
assert.throws(()=>resolve(invalidRole,mixedOptions),/site_browser_provider_registry_invalid/);
assert.equal(resolve(mixed,{...mixedOptions,requestedProfile:"public-canonical"}).siteProviderId,
  "mad4b-native-public");
assert.equal(resolve(mixed,{...mixedOptions,requestedProfile:"tours"}).siteProviderId,
  "etg-dfsb");
assert.throws(()=>resolve(mixed,{...mixedOptions,requestedProfile:"unrelated"}),
  /site_browser_site_adapter_profile_unmatched/);
// Generic capability observation also works when the site has no plugin
// mapped to it: recognition is native WordPress post_type=page, not a driver
// for the site's brand or a guessed extension.
const postTypeOnly=example("royal");
postTypeOnly.providers=[provider("mad4b-native-public",generic,"not-installed","public-canonical")];
postTypeOnly.providers[0].descriptor.selection_role="supplemental";
postTypeOnly.providers[0].descriptor.recognition={
  source_post_types:["page"],source_plugins:[],source_taxonomies:[]
};
postTypeOnly.provider_count=1;
postTypeOnly.site_discovery.provider_matches=[{
  provider_id:"mad4b-native-public",source_plugins:[],
  source_post_types:["page"],source_taxonomies:[],
  matched_plugins:0,matched_post_types:1,matched_taxonomies:0,
  recognized:true,certified:false,authorizing:false
}];
postTypeOnly.site_discovery.unmapped_plugins=postTypeOnly.site_discovery.plugins.slice();
assert.equal(resolve(postTypeOnly,{approvedDrivers:[generic]}).siteProviderId,"mad4b-native-public");
const cpt = example("royal");
cpt.providers[0].descriptor.recognition = {
  source_plugins:[],source_post_types:["tour"],source_taxonomies:["tour_type"]
};
cpt.site_discovery.plugins = [];
cpt.site_discovery.plugin_versions = [];
cpt.site_discovery.unmapped_plugins = [];
cpt.site_discovery.provider_matches = [{
  provider_id:"royal-provider",source_plugins:[],source_post_types:["tour"],
  source_taxonomies:["tour_type"],matched_plugins:0,matched_post_types:1,matched_taxonomies:1,
  recognized:true,certified:false,authorizing:false
}];
assert.equal(resolve(cpt,options).siteProviderId,"royal-provider");
const badPreference=example();delete badPreference.operator_preference.configuration_revision;
assert.throws(()=>resolve(badPreference,options),/site_browser_operator_preference_invalid/);
const plan={contract:"mad4b.browser-acceptance-plan.v1",state:"ready",origin:etgResult.siteOrigin+"/",
 provider_id:etgResult.siteProviderId,provider_contract:etgResult.siteProviderContract,
 profile_id:etgResult.profileId,suite:"browser_runtime",read_only:true,authorizing:false,
 plan_digest:"f".repeat(64),plan_signature:"a".repeat(64),cases:[{case_id:"case-a"}]};
assertSitePlanBound(etgResult,plan);
const genericSelection=resolve(mixed,{...mixedOptions,requestedProfile:"public-canonical"});
const nativePlan={...plan,origin:genericSelection.siteOrigin+"/",
 provider_id:genericSelection.siteProviderId,
 provider_contract:genericSelection.siteProviderContract,
 profile_id:genericSelection.profileId,
 source_snapshot_sha256:genericSelection.discoverySha256,
 configuration_revision:genericSelection.configurationRevision};
assertSitePlanBound(genericSelection,nativePlan);
assert.throws(()=>assertSitePlanBound(genericSelection,{
 ...nativePlan,source_snapshot_sha256:"e".repeat(64)
}),/site_browser_plan_binding_mismatch/);
assert.throws(()=>assertSitePlanBound(genericSelection,{
 ...nativePlan,configuration_revision:"0".repeat(32)
}),/site_browser_plan_binding_mismatch/);
assert.throws(()=>assertSitePlanBound(etgResult,{...plan,origin:"https://another.example"}),/site_browser_plan_binding_mismatch/);
const result={contract:"mad4b.browser-acceptance-result.v1",provider_id:plan.provider_id,
 provider_contract:plan.provider_contract,profile_id:plan.profile_id,suite:plan.suite,
 plan_digest:plan.plan_digest,read_only:true,authorizing:false};
assertSiteResultBound(plan,{...result,
  release_ready:false,globally_unique_consumption_proven:false});
assert.throws(()=>assertSiteResultBound(plan,{...result,provider_id:"other"}),
  /site_browser_result_binding_mismatch/);
for(const forged of [
  {...result,release_ready:true,globally_unique_consumption_proven:false},
  {...result,release_ready:false,globally_unique_consumption_proven:true}
]) assert.throws(()=>assertSiteResultBound(plan,forged),/site_browser_result_binding_mismatch/);
const observedPass={...result,verdict:"PASS",
  release_ready:false,globally_unique_consumption_proven:false,receipt_authorizing:false,
  evidence_digest:"1".repeat(64),receipt_signature:"2".repeat(64),
  verification:{browser_runtime_parity_verified:true,verified_through:"live_browser_runtime"}};
assertSiteResultBound(plan,observedPass);
for(const forged of [
  {...observedPass,receipt_signature:"tampered"},
  {...observedPass,evidence_digest:""},
  {...observedPass,receipt_authorizing:true},
  {...observedPass,verification:{...observedPass.verification,verified_through:"inferred"}}
]) assert.throws(()=>assertSiteResultBound(plan,forged),
  /site_browser_(pass_observation_receipt_invalid|result_binding_mismatch)/);
console.log("MAD4B_SITE_ADAPTER_RESOLVER: PASS");

// All environments share the configured target binding. Production may only
// use the reviewed passive declarative driver; neither a mismatched origin
// nor a different MCP resource can receive the configured bearer.
const { assertConfiguredBrowserTarget } = await import("./site-adapter-resolver.mjs");
for (const environment of ["local", "development", "staging", "production"]) {
  const siteOrigin = "https://" + environment + ".example.org";
  const target = { resource: siteOrigin + "/wp-json/mcp/mad4b-chatgpt", siteOrigin, environment };
  assert.equal(assertConfiguredBrowserTarget(target), true);
  assert.equal(assertConfiguredBrowserTarget({ ...target, selection: { siteOrigin, siteProviderContract: "mad4b.capability-browser-provider.v1" } }), true);
  assert.throws(() => assertConfiguredBrowserTarget({ ...target, resource: "https://foreign.example.org/wp-json/mcp/mad4b-chatgpt" }), /target_resource_mismatch/);
  assert.throws(() => assertConfiguredBrowserTarget({ ...target, selection: { siteOrigin: "https://foreign.example.org" } }), /target_origin_mismatch/);
  if (environment === "production")
    assert.throws(() => assertConfiguredBrowserTarget({ ...target, selection: { siteOrigin, siteProviderContract: "etg.dfsb.browser-acceptance-provider.v2" } }), /production_passive_driver_required/);
}
console.log("ENVIRONMENT_BROWSER_TARGET: PASS");
