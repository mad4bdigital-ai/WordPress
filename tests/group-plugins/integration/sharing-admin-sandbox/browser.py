"""Real WordPress admin acceptance; isolated origin only."""
import sys, pathlib, json
from urllib.parse import urlparse
import ipaddress
from playwright.sync_api import sync_playwright, expect
origin=sys.argv[1].rstrip('/')
u=urlparse(origin)
if u.scheme!='http' or u.username or u.password or u.path or u.query or u.fragment or not u.port or not u.hostname:
 raise ValueError('explicit isolated loopback HTTP origin required')
try:
 if not ipaddress.ip_address(u.hostname).is_loopback: raise ValueError('not loopback')
except ValueError as e:
 raise ValueError('isolated numeric loopback origin required') from e
rate=json.loads(pathlib.Path(sys.argv[2]).read_text().splitlines()[-1])['rate']
out=pathlib.Path(sys.argv[3]); errors=[];external=[]
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,args=['--no-sandbox'])
 ctx=browser.new_context(viewport={'width':1440,'height':1000})
 def route(r):
  if (urlparse(r.request.url).scheme,urlparse(r.request.url).netloc)==(u.scheme,u.netloc):r.continue_()
  else:external.append(r.request.url);r.abort()
 ctx.route('**/*',route)
 page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)))
 page.goto(origin+'/wp-login.php');assert page.url.startswith(origin+'/wp-login.php');page.locator('#user_login').fill('fixture-admin');page.locator('#user_pass').fill('Fixture-only-Admin-2026!');page.locator('#wp-submit').click()
 try:
  page.wait_for_url('**/wp-admin/**',wait_until='domcontentloaded',timeout=30000)
 except Exception as exc:
  # Preserve the real login failure instead of reporting only a navigation timeout.
  # Never include credentials, cookies, or full HTML in CI diagnostics.
  login_error=page.locator('#login_error').all_inner_texts()
  message={'current_path':urlparse(page.url).path,'login_error':login_error[:2],
           'http_status':page.locator('body').count()>0,'page_errors':errors[:3]}
  (out/'admin-login-failure.json').write_text(json.dumps(message,ensure_ascii=False))
  raise AssertionError('ISOLATED_WORDPRESS_LOGIN_FAILED: '+json.dumps(message,ensure_ascii=False)) from exc
 path=origin+'/wp-admin/tools.php?page=abk-sharing-simulator'
 page.goto(path);page.locator('.abk-sim h1').wait_for()
 assert page.locator('#menu-tools a').filter(has_text='Accommodation Sharing Simulator').count()==1
 print('PASS native admin menu')
 expect(page.locator('.abk-sim-results li')).to_have_count(20, timeout=15000)
 page.locator('.abk-sim-source a.button',has_text='Next').click()
 expect(page.locator('.abk-sim-results li')).to_have_count(3, timeout=15000)
 print('PASS actual query pagination')
 page.locator('#abk-search').fill('Fixture Shared Rate 01');page.locator('.abk-sim-search button').click()
 expect(page.locator('.abk-sim-results li')).to_have_count(1, timeout=15000)
 page.locator('.abk-sim-results a').click()
 expect(page.locator('[name=abk_rate]')).to_have_value(str(rate), timeout=15000)
 print('PASS search and native selection')
 page.locator('[name=abk_start]').last.fill('2027-08-15')
 page.locator('[name=abk_end]').last.fill('2027-08-18')
 page.locator('[data-abk-rate-form] button').click()
 page.locator('[data-abk-simulator]').wait_for()
 for width in (390,1440):
  page.set_viewport_size({'width':width,'height':1000})
  for n in (1,2,3):
   page.locator(f'input[name=abk_sim_travelers][value="{n}"]').check()
   expect(page.locator('[data-abk-value=total]')).to_have_text(f'${n*150:.2f}', timeout=15000)
   expect(page.locator('[data-abk-value=vacant]')).to_have_text(str(3-n), timeout=15000)
  page.screenshot(path=str(out/f'admin-simulator-{width}.png'),full_page=True)
  print('PASS native admin responsive',width)
 page.locator('[name=abk_end]').last.fill('2027-08-19');page.locator('[data-abk-rate-form] button').click()
 expect(page.locator('.abk-sim [role=alert]')).to_contain_text('stay_sailing_departure_unavailable_or_ambiguous', timeout=15000)
 expect(page.locator('[data-abk-simulator]')).to_have_count(0)
 print('PASS invalid sailing error')
 anon=browser.new_context();anon.route('**/*',route);a=anon.new_page();a.goto(path)
 assert '/wp-login.php' in a.url
 print('PASS anonymous admin access denied')
 browser.close()
assert not errors,errors
print('BROWSER_ERRORS',len(errors),'BLOCKED_EXTERNAL',len(external))
