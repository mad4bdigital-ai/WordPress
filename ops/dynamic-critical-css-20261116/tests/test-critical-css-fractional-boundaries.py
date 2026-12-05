import json,re,subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[3]
fixture=Path(__file__).with_name('test-public-critical-runtime.php').relative_to(root)
markup=json.loads(subprocess.check_output(['php',str(fixture),'--emit-boundary-markup'],cwd=root,text=True))
count=0;old_gaps=0
with sync_playwright() as pw:
 browser=pw.chromium.launch(headless=True)
 try:
  page=browser.new_page(viewport={'width':2600,'height':800})
  page.set_content('<iframe style="border:0;height:100px"></iframe>')
  frame=page.frames[1];element=page.locator('iframe')
  for key,html in markup.items():
   cap=int(key)
   critical=re.search(r'<style id="mad4b-public-critical-css-v1" media="([^"]+)"',html).group(1)
   full=re.search(r'<link id="mad4b-public-css-rest-v1"[^>]* media="([^"]+)"',html).group(1)
   for zoom in (1,1.25,1.5,2):
    for delta in (-1,-.5,0,.25,.5,.75,1):
     element.evaluate('(e,v)=>{e.style.width=v[0]+"px";e.style.zoom=v[1]}',[cap+delta,zoom])
     result=frame.evaluate('([c,f,o])=>({critical:matchMedia(c).matches,full:matchMedia(f).matches,old:matchMedia(o).matches})',[critical,full,f'(min-width:{cap+1}px)'])
     assert result['critical']!=result['full'],(cap,zoom,delta,result)
     old_gaps+=int(not result['critical'] and not result['old']);count+=1
   print(f'PASS {cap}px: 28 fractional/zoom checks')
  assert old_gaps>0,'fixture must expose original integer boundary gap'
  print(f'FRACTIONAL_BOUNDARIES: PASS {count}; old query pair gaps reproduced: {old_gaps}')
 finally:browser.close()
