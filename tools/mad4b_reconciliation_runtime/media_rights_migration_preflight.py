#!/usr/bin/env python3
"""Fail-closed read-only migration preflight; never fabricate JetEngine CCT schema."""
import json,pathlib,importlib.util,subprocess,shlex
R=pathlib.Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs')
discovery=json.loads((R/'wordpress-dynamic-storage-discovery-20261201.json').read_text())
sp=importlib.util.spec_from_file_location('transport','/opt/mad4b-company-transport/registry-remote-v1/registry_remote.py');t=importlib.util.module_from_spec(sp);sp.loader.exec_module(t)
b,h,_,_=t.ssh_base('hosting-2:staging');root=t.TARGETS['hosting-2:staging']['root']
php='''global $wpdb;$table=$wpdb->prefix."jet_cct_media_rights";$exists=(bool)$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$table));$manager=class_exists("Jet_Engine\\\\Modules\\\\Custom_Content_Types\\\\Module",false)?\\Jet_Engine\\Modules\\Custom_Content_Types\\Module::instance()->manager:null;$type=$manager?$manager->get_content_types("media_rights"):false;echo "CCT_PREFLIGHT:".wp_json_encode(["table_exists"=>$exists,"cct_registered"=>(bool)$type,"shortcode_registered"=>shortcode_exists("mad4b_media_credits")]);'''
z=subprocess.run(b+[h,'wp --path='+shlex.quote(root)+' eval '+shlex.quote(php)],capture_output=True,text=True,timeout=100)
line=next((q.split('CCT_PREFLIGHT:',1)[1] for q in z.stdout.splitlines() if 'CCT_PREFLIGHT:' in q),None)
if z.returncode or line is None:raise RuntimeError(z.stdout[-1500:]+z.stderr[-500:])
state=json.loads(line)
source_present='jet_cct_media_rights' in discovery['source_only_tables']
required=['source CREATE TABLE definition','source JetEngine CCT definition and fields','source CCT rows','attachment source-to-target mapping']
result={'source_table_discovered':source_present,'target':state,'migration_ready':False,'blocked_by':required if source_present and (not state['table_exists'] or not state['cct_registered']) else [],'mutation_performed':False}
(R/'media-rights-migration-preflight-20261201.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
