"""Offline Chromium checks for the native PHP-rendered transfer preview."""
import pathlib,sys
from playwright.sync_api import sync_playwright
root=pathlib.Path.cwd();assets=root/'wp-content/plugins/accommodation-booking-core/assets'
panel=pathlib.Path(sys.argv[1]).read_text().split('TRANSFER_HTML_BEGIN\n',1)[1].split('\nTRANSFER_HTML_END',1)[0]
errors=[];requests=[]
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,args=['--no-sandbox'])
 for width in (320,768,1024,1440):
  page=browser.new_page(viewport={'width':width,'height':900})
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.route('**/*',lambda r:(requests.append(r.request.url),r.abort()))
  page.set_content('<!doctype html><html><meta name="viewport" content="width=device-width,initial-scale=1"><body>'+panel+'</body></html>')
  page.add_style_tag(path=str(assets/'sharing-simulator.css'));page.add_script_tag(path=str(assets/'js/sharing-simulator.js'))
  req=page.locator('[data-transfer-request]');target=page.locator('[data-transfer-target]')
  cards=page.locator('[data-transfer-groups] article')
  assert req.locator('option').count()==2
  req.select_option('901')
  assert target.locator('option[value="cccccccccccc"]').evaluate('o=>o.disabled')
  target.select_option('bbbbbbbbbbbb')
  page.locator('[data-transfer-move]').click()
  assert '1 / 3 occupied' in cards.nth(0).inner_text()
  assert '2 / 3 occupied' in cards.nth(1).inner_text()
  assert 'Request #901' in cards.nth(1).inner_text()
  assert req.locator('option[value="902"]').count()==0
  assert 'No changes saved' in page.locator('[data-transfer-status]').inner_text()
  page.locator('[data-transfer-reset]').click()
  assert '2 / 3 occupied' in cards.nth(0).inner_text()
  assert '1 / 3 occupied' in cards.nth(1).inner_text()
  assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
  print('PASS transfer and reset',width)
  page.close()
 browser.close()
assert not errors and not requests,(errors,requests)
print('BROWSER_CONTRACT: PASS 4')
