"""Offline Chromium acceptance of the native PHP-rendered simulator panel."""
import pathlib, sys
from playwright.sync_api import sync_playwright
root=pathlib.Path.cwd()
assets=root/'wp-content/plugins/accommodation-booking-core/assets'
log=pathlib.Path(sys.argv[1]).read_text()
panel=log.split('SIMULATOR_HTML_BEGIN\n',1)[1].split('\nSIMULATOR_HTML_END',1)[0]
markup='<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><main class="wrap abk-sim"><h1>Accommodation Sharing Simulator</h1>'+panel+'</main></body></html>'
errors=[]; requests=[]
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,args=['--no-sandbox'])
 for width in (320,768,1024,1440):
  page=browser.new_page(viewport={'width':width,'height':900})
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.route('**/*',lambda r:(requests.append(r.request.url),r.abort()))
  page.set_content(markup)
  page.add_style_tag(path=str(assets/'sharing-simulator.css'))
  page.add_script_tag(path=str(assets/'js/sharing-simulator.js'))
  val=lambda key:page.locator('[data-abk-value="'+key+'"]').inner_text()
  for n in (1,2,3,1):
   page.locator('input[name=abk_sim_travelers][value="'+str(n)+'"]').check()
   assert val('units')=='1' and val('perPlace')=='$150.00'
   assert val('vacant')==str(3-n) and val('potential')==f'${(3-n)*150:.2f}'
   assert val('total')==f'${n*150:.2f}'
   assert page.locator('.abk-sim-place.is-occupied').count()==n
   assert page.locator('.abk-sim-place').count()==3
  page.locator('input[value="1"]').focus()
  page.keyboard.press('ArrowRight')
  assert page.locator('input[value="2"]').is_checked() and val('total')=='$300.00'
  assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
  print('BROWSER_VIEWPORT_PASS',width,'instant amounts, seats, keyboard and no horizontal overflow')
  if len(sys.argv)>2 and width in (320,1440):
   page.screenshot(path=str(pathlib.Path(sys.argv[2])/f'sharing-simulator-{width}.png'),full_page=True)
  page.close()
 browser.close()
assert not errors and not requests,(errors,requests)
print('BROWSER_CONTRACT: PASS 4; zero page errors; zero external requests')
