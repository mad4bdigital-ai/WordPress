"""Isolated browser test of native date coverage response ordering."""
from pathlib import Path
from playwright.sync_api import sync_playwright

ASSET=Path(__file__).resolve().parents[1]/"legacy-mu-tree/woo-lab-assets/rate-dates-adapter.js"
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True)
    try:
        page=browser.new_page()
        page.set_default_timeout(5000)
        page.route("https://fixture.invalid/**",lambda route:route.fulfill(status=200,content_type="text/html",body="<html></html>"))
        page.goto("https://fixture.invalid/page")
        page.set_content('<select name="season"><option value="1">One</option><option value="2">Two</option></select><div class="jet-date-range"><input class="jet-date-range__from"><input class="jet-date-range__to"></div>')
        page.evaluate("""() => {
            window.ETGLabRateDates={tourId:11,endpoint:'https://fixture.invalid/coverage'};
            window.pending=[];window.ready=[];window.handlers={};
            document.addEventListener('etg:rate-dates-ready',e=>ready.push(e.detail));
            window.fetch=(url)=>new Promise((resolve,reject)=>pending.push({resolve,reject,url:String(url)}));
            window.deliver=(i,dates)=>pending[i].resolve({ok:true,json:async()=>({dates})});
            const wrap=nodes=>({
                length:nodes.length,
                filter(fn){return wrap(nodes.filter(el=>fn.call(el)));},
                closest(sel){return wrap(nodes.map(el=>el.closest(sel)).filter(Boolean));},
                first(){return wrap(nodes.slice(0,1));},
                val(){return nodes[0]?.value||'';},
                each(fn){nodes.forEach(el=>fn.call(el));return this;},
                find(sel){return wrap(nodes.flatMap(el=>[...el.querySelectorAll(sel)]));},
                hasClass(){return false;},
                attr(){return this;},
                is(other){return nodes[0]===other.firstNode;},
                firstNode:nodes[0],
                on(event,...args){handlers[event]=args.at(-1);return this;}
            });
            window.jQuery=arg=>{
                if(typeof arg==='function'){arg();return;}
                return wrap(typeof arg==='string'?[...document.querySelectorAll(arg)]:[arg]);
            };
            window.jQuery.fn={datepicker(){}};
            window.changeSeason=value=>{const el=document.querySelector('select');el.value=value;handlers.change.call(el);};
        }""")
        page.add_script_tag(path=str(ASSET))
        page.wait_for_function("pending.length===1")
        page.evaluate("changeSeason('2')")
        page.wait_for_function("pending.length===2")
        page.evaluate("deliver(1,['2027-08-15'])")
        page.wait_for_function("ready.length===1")
        page.evaluate("pending[0].reject(Error('late obsolete failure'))")
        page.wait_for_timeout(100)
        page.evaluate("changeSeason('2')")
        page.wait_for_timeout(150)
        assert page.evaluate("pending.length")==2,"obsolete failure invalidated current completed coverage"
        print("PASS obsolete failure does not invalidate completed coverage")
        page.evaluate("changeSeason('1')")
        page.wait_for_function("pending.length===3")
        page.evaluate("pending[2].reject(Error('current request failed'))")
        page.wait_for_timeout(100)
        page.evaluate("changeSeason('1')")
        page.wait_for_function("pending.length===4")
        page.evaluate("deliver(3,['2027-08-16'])")
        page.wait_for_function("ready.length===2")
        assert page.evaluate("ready[1].season")=="1"
        print("PASS current failed coverage can be retried")
    finally:
        browser.close()
