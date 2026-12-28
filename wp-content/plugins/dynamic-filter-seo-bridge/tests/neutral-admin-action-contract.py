from pathlib import Path
import re
root=Path(__file__).resolve().parents[1]/'includes/Admin'
expected={'DynamicContentPage':3,'InventoryControlPage':1,'OperationalPage':2,'PublicationPage':3,'MediaLabPage':2}
for name,count in expected.items():
 s=(root/(name+'.php')).read_text()
 assert not re.search(r'name="action" value="etg_dfsb_',s),name
 actions=re.findall(r'name="action" value="(dfsb_[a-z_]+)"',s)
 assert len(actions)==count,(name,actions)
 for action in actions:
  assert 'admin_post_'+action in s
  assert ("checkActionNonce('etg_"+action+"'" in s) or ("checkActionNonce('"+action+"'" in s), (name, action)
  assert re.search(r"wp_(?:nonce_field|create_nonce)\('"+action+r"(?:'|:)",s)
print('DFSB_NEUTRAL_ADMIN_ACTION_CONTRACT: PASS (11 forms)')

publication=(root/'PublicationPage.php').read_text()
assert "$this->checkRow('Automatic SEO publication','auto_publish'" in publication
save=publication.split('public function saveStructuredProfile():void{',1)[1].split('private function jsonDownload',1)[0]
write=save.index("$pub['auto_publish']=isset($_POST['auto_publish'])")
for guard in ["current_user_can('manage_options')","checkActionNonce('etg_dfsb_save_structured_profile'","OptionMutationGate::acquire(Configuration::OPTION_NAME)","hash_equals($expectedRevision,$this->config->revision())","$this->config->enabled()"]:
 assert 0<=save.index(guard)<write,guard
assert save.index("update_option(Configuration::OPTION_NAME,$target,false)")>write
assert "get_option(Configuration::OPTION_NAME,array())!==$target" in save
print('DFSB_AUTOMATIC_PUBLICATION_ADMIN_BOUNDARY: PASS')
