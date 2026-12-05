from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[4]
FIXTURE=Path(__file__).with_name('test-native-search-popup-responsive.php').resolve().relative_to(ROOT)
CSS=subprocess.check_output(['php',str(FIXTURE),'--emit-css'],cwd=ROOT,text=True)
assert '@media (max-width:810px)' in CSS and '@media (max-width:1260px)' in CSS
def popup(name,search):
    widget='<div class="elementor-widget-jet-ajax-search" style="min-width:800px"><input aria-label="Search"><div class="jet-ajax-search__results-area" style="position:absolute;width:780px"><div class="jet-ajax-search__results-slide" style="height:900px"><div style="height:1000px">Results</div></div></div></div>' if search else '<div class="elementor-widget-form">Other form</div>'
    return f'<div class="elementor-popup-modal" id="{name}"><div class="dialog-widget-content" style="width:800px"><div class="dialog-message" style="width:800px"><div class="elementor e-con" style="min-width:800px">{widget}</div></div></div></div>'
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True)
    try:
        for width in (390,810,811,900,1260,1261,1440):
            page=browser.new_page(viewport={'width':width,'height':844})
            page.set_content(popup('unrelated',False)+'<div class="elementor-widget-jet-ajax-search" id="inline" style="min-width:800px">Inline search</div>')
            page.add_style_tag(content=CSS)
            # Simulate native Elementor lazy insertion, with arbitrary IDs.
            for name in ('popup-841','popup-987'):
                page.evaluate('(html)=>document.body.insertAdjacentHTML("beforeend",html)',popup(name,True))
                content=page.locator('#'+name+' .dialog-widget-content')
                results=page.locator('#'+name+' .jet-ajax-search__results-area')
                slide=page.locator('#'+name+' .jet-ajax-search__results-slide')
                if width<=810:
                    assert content.bounding_box()['width']<=width-24
                    assert results.evaluate('(e)=>getComputedStyle(e).position')=='relative'
                    assert results.bounding_box()['width']<=content.bounding_box()['width']
                    assert slide.bounding_box()['height']<=320
                    assert slide.evaluate('(e)=>getComputedStyle(e).overflowY')=='auto'
                elif width<=1260:
                    assert content.bounding_box()['width']<=width*.92
                    assert abs(content.evaluate('(e)=>parseFloat(getComputedStyle(e).maxWidth)')-width*.92)<1
                    assert results.evaluate('(e)=>getComputedStyle(e).position')=='absolute'
                else:
                    assert content.bounding_box()['width']==800
                    assert content.evaluate('(e)=>getComputedStyle(e).maxWidth')=='none'
                    assert results.evaluate('(e)=>getComputedStyle(e).position')=='absolute'
                assert page.locator('#unrelated .dialog-widget-content').bounding_box()['width']==800
                assert page.locator('#inline').evaluate('(e)=>getComputedStyle(e).minWidth')=='800px'
            print(f'PASS {width}px: two lazy popups; unrelated modal and inline search unaffected')
            page.close()
    finally:
        browser.close()
