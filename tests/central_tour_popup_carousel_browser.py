#!/usr/bin/env python3
"""Live, read-only mobile/desktop presentation journey for Central Staging."""
import json
from playwright.sync_api import sync_playwright

URL='https://tours.dev.mad4b.com/tours-and-activities/nile-cruise-luxor-to-aswan-5-days/'
results=[]
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True,args=['--no-sandbox'])
    for width,height in [(390,844),(1440,900)]:
        page=browser.new_page(viewport={'width':width,'height':height},is_mobile=False)
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        response=page.goto(URL,wait_until='domcontentloaded',timeout=40000)
        page.wait_for_timeout(1800)
        gallery=page.locator('.mad4b-extra-cards-carousel')
        gallery_count=gallery.count()
        carousel_snapshot=gallery.first.evaluate('''el => ({
          originalCards: el.querySelectorAll('.jet-listing-grid__item:not(.slick-cloned)').length,
          syntheticClones: el.querySelectorAll('.slick-cloned').length,
          sliderNodes: el.querySelectorAll('.slick-slider').length
        })''') if gallery_count else None
        trigger=page.locator('a[href*="elementor-action"]').filter(has_text='All Photos').first
        trigger_present=trigger.count()>0
        popup_open=False
        if trigger_present:
            trigger.click(timeout=15000)
            page.wait_for_timeout(1400)
            popup_open=page.locator('.elementor-popup-modal:visible,.dialog-widget:visible').count()>0
        item={'viewport':width,'http':response.status if response else None,'gallery_count':gallery_count,'carousel':carousel_snapshot,'popup_trigger':trigger_present,'popup_open':popup_open,'page_errors':errors[:5]}
        item['pass']=item['http']==200 and gallery_count>0 and trigger_present and popup_open
        results.append(item)
        page.close()
    browser.close()
print(json.dumps({'pass':all(x['pass'] for x in results),'results':results},ensure_ascii=False))
raise SystemExit(0 if all(x['pass'] for x in results) else 1)
