from pathlib import Path
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
ASSET=ROOT/'src/presentation/assets/mad4b-mobile-scroll-action-viewport-v2.js'
assert ASSET.read_bytes()==(ASSET.parent/'mad4b-mobile-scroll-action.js').read_bytes()
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True)
    try:
        page=browser.new_page(viewport={'width':390,'height':844})
        page.set_content('''<body class="post-type-archive-tours-and-activities">
        <section id="original"><div class="elementor-element-650c69" style="width:300px;height:70px"><button id="cta">Original</button></div><span id="after">After</span></section></body>''')
        page.add_style_tag(content=(ASSET.parent/'mad4b-mobile-scroll-action.css').read_text())
        page.evaluate("window.originalNode=document.querySelector('.elementor-element-650c69')")
        page.evaluate("window.MAD4BMobileDockResponsive={mobile_max:810}")
        page.add_script_tag(path=str(ASSET))
        page.evaluate("window.MAD4BMobileDockResponsive={mobile_max:810}")
        page.add_script_tag(path=str(ASSET))
        page.wait_for_function("document.querySelectorAll('.mad4b-mobile-dock-host').length===1")
        assert page.evaluate("originalNode.parentNode.classList.contains('mad4b-mobile-dock-host')")
        print('PASS single portal and original DOM identity')
        for _ in range(3):
            page.set_viewport_size({'width':1200,'height':900})
            page.wait_for_function("!document.querySelector('.mad4b-mobile-dock-host')")
            assert page.evaluate("originalNode.parentNode.id==='original' && originalNode.nextElementSibling.id==='after'")
            assert page.evaluate("Array.from(document.querySelector('#original').childNodes).filter(n=>n.nodeType===8).length===0")
            page.set_viewport_size({'width':390,'height':844})
            page.wait_for_function("document.querySelectorAll('.mad4b-mobile-dock-host').length===1")
            assert page.evaluate("Array.from(document.querySelector('#original').childNodes).filter(n=>n.nodeType===8).length===1")
        print('PASS repeated mobile/desktop transitions restore original slot without accumulating markers')
        page.evaluate("document.body.insertAdjacentHTML('beforeend','<button id=menu-toggle-101 aria-expanded=true>Menu</button>')")
        assert page.locator('.mad4b-mobile-dock-host').evaluate("(el)=>getComputedStyle(el).visibility")== 'hidden'
        print('PASS expanded navigation suppresses dock')
        page.evaluate("document.querySelector('#menu-toggle-101').setAttribute('aria-expanded','false')")
        assert page.locator('.mad4b-mobile-dock-host').evaluate("(el)=>getComputedStyle(el).visibility")== 'visible'
        print('PASS closing navigation restores dock')
        page.close()
        page=browser.new_page(viewport={'width':390,'height':844})
        page.set_content('''<body class="post-type-archive-tours-and-activities"><section id="origin" class="elementor elementor-91234"><div class="mad4b-archive-dock elementor-element-ab123" style="height:70px"><button>Native CTA</button></div></section><div class="elementor-element-650c69">Old unrelated element</div></body>''')
        page.add_style_tag(content=(ASSET.parent/'mad4b-mobile-scroll-action.css').read_text())
        page.evaluate("window.MAD4BMobileDockResponsive={mobile_max:810}")
        page.add_script_tag(path=str(ASSET))
        page.wait_for_function("document.querySelector('.mad4b-mobile-dock-host.elementor-91234 > .mad4b-archive-dock')")
        assert page.locator('.elementor-element-650c69').evaluate("(e)=>getComputedStyle(e).position")!='fixed'
        print('PASS explicit semantic binding wins and original Elementor scope is retained')
        page.evaluate("document.querySelector('#origin').insertAdjacentHTML('beforeend','<div class=mad4b-archive-dock id=ambiguous>Ambiguous</div>');document.dispatchEvent(new Event('dfsb/ajax-presentation-updated'))")
        page.wait_for_function("!document.querySelector('.mad4b-mobile-dock-host')")
        assert not page.locator('body').evaluate("(e)=>e.classList.contains('mad4b-archive-dock-active')")
        print('PASS ambiguous semantic targets do not mount or reserve space')
        page.evaluate("document.querySelector('#ambiguous').remove();document.dispatchEvent(new Event('dfsb/ajax-presentation-updated'))")
        page.wait_for_function("document.querySelector('.mad4b-mobile-dock-host > .mad4b-archive-dock')")
        page.evaluate("document.querySelector('#origin').remove();document.body.insertAdjacentHTML('beforeend','<section id=newOrigin class=\"elementor elementor-34567\"><div class=mad4b-archive-dock id=newDock style=height:60px>Replacement</div></section>');document.dispatchEvent(new Event('dfsb/ajax-presentation-updated'))")
        page.wait_for_function("document.querySelector('.mad4b-mobile-dock-host.elementor-34567 > #newDock')")
        assert page.locator('.mad4b-mobile-dock-host').count()==1
        print('PASS AJAX replacement recovers exact new dock, not detached old DOM')
        page.set_viewport_size({'width':1200,'height':900})
        page.wait_for_function("document.querySelector('#newOrigin > #newDock')")
        page.close()
        page=browser.new_page(viewport={'width':390,'height':844})
        page.set_content('<body class="post-type-archive-tours-and-activities"><div>Unbound</div></body>')
        page.add_style_tag(content=(ASSET.parent/'mad4b-mobile-scroll-action.css').read_text())
        page.evaluate("window.MAD4BMobileDockResponsive={mobile_max:810}")
        page.add_script_tag(path=str(ASSET))
        page.wait_for_timeout(150)
        assert page.locator('.mad4b-mobile-dock-host').count()==0
        assert not page.locator('body').evaluate("(e)=>e.classList.contains('mad4b-archive-dock-active')")
        print('PASS missing binding leaves native page unchanged')
        page.close()
        page=browser.new_page(viewport={'width':810,'height':844})
        page.set_content('<body class="post-type-archive-tours-and-activities"><section id="origin"><div class="mad4b-archive-dock" style="height:70px">CTA</div></section></body>')
        page.add_style_tag(content=(ASSET.parent/'mad4b-mobile-scroll-action.css').read_text())
        page.add_script_tag(path=str(ASSET))
        assert page.locator('.mad4b-mobile-dock-host').count()==0
        page.evaluate("window.MAD4BMobileDockResponsive={mobile_max:810}")
        page.add_script_tag(path=str(ASSET))
        page.wait_for_function("document.querySelector('.mad4b-mobile-dock-host')")
        assert page.locator('.mad4b-mobile-dock-host').evaluate('(e)=>getComputedStyle(e).position')=='fixed'
        print('PASS custom inclusive boundary applies dock CSS and JS together')
        page.set_viewport_size({'width':811,'height':844})
        page.wait_for_function("!document.querySelector('.mad4b-mobile-dock-host')")
        assert not page.locator('body').evaluate("(e)=>e.classList.contains('mad4b-archive-dock-active')")
        print('PASS custom boundary plus one restores original native layout')

    finally:
        browser.close()
