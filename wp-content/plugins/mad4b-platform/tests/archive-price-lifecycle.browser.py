"""Archive minimum-price lifecycle against an isolated browser DOM."""
from pathlib import Path
from playwright.sync_api import sync_playwright

ASSET=Path(__file__).resolve().parents[1]/"legacy-mu-tree/assets/mad4b-archive-compact-price-context-v2.js"
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True)
    try:
        page=browser.new_page()
        page.set_default_timeout(5000)
        page.route("https://fixture.invalid/**",lambda route:route.fulfill(status=200,content_type="text/html",body="<html></html>"))
        page.goto("https://fixture.invalid/archive")
        page.evaluate("""() => {
            window.pending=[];
            window.JetSmartFilters={filterGroups:{'jet-engine/tours_query_archive':{currentQuery:{destination:'cairo'}}}};
            window.fetch=url=>new Promise(resolve=>pending.push({resolve,url:String(url)}));
            window.deliver=(i,amount)=>pending[i].resolve({ok:true,json:async()=>({status:'available',currency:'USD',amount,label:'Start from'})});
            window.mountPrice=()=>{document.body.innerHTML='<div class="elementor-widget-text-editor"><div class="elementor-widget-container"><span class="mad4b-archive-price-value">0 USD</span></div></div>';};
        }""")
        page.add_script_tag(path=str(ASSET))
        page.wait_for_timeout(400)
        assert page.evaluate("pending.length")==0
        page.evaluate("mountPrice();history.replaceState({},'')")
        page.wait_for_function("pending.length===1",timeout=3000)
        page.evaluate("deliver(0,'100')")
        page.wait_for_function("document.querySelector('.mad4b-archive-price-value').textContent==='Start from USD 100'")
        print("PASS late-mounted native widget receives price")
        page.evaluate("mountPrice();history.replaceState({},'')")
        page.wait_for_function("pending.length===2",timeout=3000)
        page.evaluate("deliver(1,'100')")
        page.wait_for_function("document.querySelector('.mad4b-archive-price-value').textContent==='Start from USD 100'")
        print("PASS replaced widget refreshes unchanged query")
        page.evaluate("history.replaceState({},'')")
        page.wait_for_timeout(400)
        assert page.evaluate("pending.length")==2
        print("PASS unchanged widget and query reuse price")
        page.evaluate("JetSmartFilters.filterGroups['jet-engine/tours_query_archive'].currentQuery={destination:'luxor'};history.replaceState({},'')")
        page.wait_for_function("pending.length===3")
        page.evaluate("JetSmartFilters.filterGroups['jet-engine/tours_query_archive'].currentQuery={destination:'aswan'};deliver(2,'999');history.replaceState({},'')")
        page.wait_for_function("pending.length===4")
        assert page.locator('.mad4b-archive-price-value').is_hidden()
        assert '999' not in page.locator('.mad4b-archive-price-value').text_content()
        page.evaluate("deliver(3,'200')")
        page.wait_for_function("document.querySelector('.mad4b-archive-price-value').textContent==='Start from USD 200'")
        print("PASS obsolete filter response cannot publish stale amount")

    finally:
        browser.close()
