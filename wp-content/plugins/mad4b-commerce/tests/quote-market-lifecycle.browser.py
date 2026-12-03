"""Isolated Fluent Form quote market lifecycle; no live requests or transactions."""
from pathlib import Path
import sys
from playwright.sync_api import sync_playwright

ASSET=Path(__file__).resolve().parents[1]/"legacy-mu-tree/shared-product-core/assets/presentation-fluent-quote-v1.js"
if len(sys.argv)==2: ASSET=Path(sys.argv[1]).resolve()
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True)
    try:
        page=browser.new_page()
        page.set_default_timeout(5000)
        page.route("https://fixture.invalid/**",lambda route:route.fulfill(status=200,content_type="text/html",body="<html></html>"))
        page.goto("https://fixture.invalid/tour")
        page.set_content('<body class="single-tours-and-activities"><form class="fluent_form_6"><input name="datetime" value="2027-08-15"><input name="no_of_adults" value="2"><input name="no_of_children" value="0"><input name="no_of_infants" value="0"></form></body>')
        page.evaluate("""() => {
            window.SharedPresentationFluentConfigV1={scope:'tour_single_booking',tourId:11,formScopeSelector:'form.fluent_form_6',quoteEndpoint:'https://fixture.invalid/quote',pricingEntryEffectiveMode:'direct_per_person'};
            window.SharedPresentationSelectionV1={getSnapshot:()=>({selectedRateId:null,extras:[],rates:[],transports:[]})};
            window.pending=[];window.verified=0;
            document.addEventListener('mad4b-form6-price-verified',()=>verified++);
            window.fetch=(url,options)=>new Promise(resolve=>pending.push({resolve,url,options}));
            window.deliver=(i,amount,currency)=>pending[i].resolve({ok:true,json:async()=>({status:'price_preview_only',total:amount,currency})});
        }""")
        page.add_script_tag(path=str(ASSET))
        page.wait_for_function("pending.length===1")
        page.evaluate("""() => {
            window.dispatchEvent(new Event('visitor-market:changed'));
            deliver(0,999,'USD');
        }""")
        page.wait_for_timeout(100)
        assert page.evaluate("verified") == 0,"old market response emitted verified event"
        assert not page.locator('.shared-price-amount').count(),"old market quote rendered"
        page.wait_for_function("pending.length===2")
        page.evaluate("deliver(1,120,'EUR')")
        page.wait_for_selector('.shared-price-amount')
        assert page.evaluate("verified")==1
        assert "120" in page.locator('.shared-price-amount').inner_text()
        print("PASS previous-market response rejected and new market rendered")
        page.evaluate("window.dispatchEvent(new Event('visitor-market:changed'))")
        assert not page.locator('.shared-price-amount').count(),"settled old price remains visible"
        page.wait_for_function("pending.length===3")
        page.evaluate("deliver(2,130,'EUR')")
        page.wait_for_selector('.shared-price-amount')
        assert "130" in page.locator('.shared-price-amount').inner_text()
        print("PASS settled estimate invalidated synchronously")
    finally:
        browser.close()
