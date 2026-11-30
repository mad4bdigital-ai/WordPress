"""Offline browser acceptance of native rendered occupancy calendar."""
import pathlib,sys
from playwright.sync_api import sync_playwright
assets=pathlib.Path.cwd()/'wp-content/plugins/accommodation-booking-core/assets'
panel=pathlib.Path(sys.argv[1]).read_text().split('CALENDAR_HTML_BEGIN\n',1)[1].split('\nCALENDAR_HTML_END',1)[0]
errors=[]
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,args=['--no-sandbox'])
 for width in (320,768,1024,1440):
  page=browser.new_page(viewport={'width':width,'height':900})
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.set_content('<!doctype html><html><meta name="viewport" content="width=device-width,initial-scale=1"><body>'+panel+'</body></html>')
  page.add_style_tag(path=str(assets/'sharing-simulator.css'))
  assert page.locator('tbody tr').count()==2
  assert page.locator('[data-calendar-state=out_of_service]').count()==3
  assert page.locator('[data-calendar-state=no_recorded_claim]').count()==3
  assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
  page.locator('.abk-calendar-scroll').focus()
  assert page.locator('.abk-calendar-scroll').evaluate('el=>el===document.activeElement')
  assert page.locator('thead th').count()==4
  print('PASS calendar native table, contained scroll and keyboard focus',width)
  page.close()
 browser.close()
assert not errors,errors
print('BROWSER_CONTRACT: PASS 4')
