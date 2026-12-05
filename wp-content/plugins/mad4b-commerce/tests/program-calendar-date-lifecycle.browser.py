"""Browser-only program calendar date lifecycle; simulated responses, no live data."""
from pathlib import Path
from playwright.sync_api import sync_playwright

ASSET=Path(__file__).resolve().parents[1]/"legacy-mu-tree/woo-lab-assets/program-calendar-clients.js"
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True)
    try:
        page=browser.new_page()
        errors=[]
        page.on("pageerror",lambda error:errors.append(str(error)))
        page.set_content('<form class="jet-form-builder"><input name="tour_departial_date_time"></form>')
        page.evaluate("""() => {
            window.SharedProgramCalendarConfig={tourId:11,endpoint:'https://fixture.invalid/calendar',decisionEndpoint:'https://fixture.invalid/decision'};
            window.pending=[];window.decisions=[];
            document.addEventListener('shared-product-jetform-date-decision',e=>decisions.push(e.detail.status));
            window.fetch=(url)=>{
                if(new URL(url).pathname==='/calendar')return Promise.resolve({ok:true,json:async()=>({program_calendar:{status:'unconfigured'}})});
                return new Promise(resolve=>pending.push(resolve));
            };
            window.deliver=(i,status)=>pending[i]({ok:true,json:async()=>({booking_eligibility:{status}})});
            window.changeDate=value=>{const field=document.querySelector('input');field.value=value;field.dispatchEvent(new Event('change',{bubbles:true}));};
        }""")
        page.add_script_tag(path=str(ASSET))
        field=page.locator('input')
        page.evaluate("changeDate('2027-08-15')")
        page.wait_for_function("pending.length===1")
        assert field.get_attribute("data-program-eligibility")=="checking"
        page.evaluate("changeDate('')")
        assert field.get_attribute("data-program-eligibility")=="unknown"
        page.evaluate("deliver(0,'eligible')")
        page.wait_for_timeout(100)
        assert field.get_attribute("data-program-eligibility")=="unknown","late decision restored eligibility after clearing date"
        assert page.evaluate("decisions") == []
        print("PASS cleared date invalidates pending decision")
        page.evaluate("changeDate('2027-08-16');changeDate('2027-08-17')")
        page.wait_for_function("pending.length===3")
        page.evaluate("deliver(2,'ineligible')")
        page.wait_for_function("decisions.length===1")
        page.evaluate("deliver(1,'eligible')")
        page.wait_for_timeout(100)
        assert field.get_attribute("data-program-eligibility")=="ineligible"
        assert page.evaluate("decisions")==["ineligible"]
        print("PASS superseded response cannot change current date")
        page.evaluate("changeDate('2027-08-18')")
        page.wait_for_function("pending.length===4")
        field.evaluate("(el)=>el.remove()")
        page.evaluate("deliver(3,'eligible')")
        page.wait_for_timeout(100)
        assert page.evaluate("decisions")==["ineligible"]
        assert errors==[],errors
        print("PASS removed field cannot emit decision")
    finally:
        browser.close()
