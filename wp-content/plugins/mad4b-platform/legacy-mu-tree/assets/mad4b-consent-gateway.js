(function(w,d){
  "use strict";
  var gate=w.MAD4BConsent,root=d.getElementById("mad4b-consent-root");
  if(!gate||!root)return;
  var banner=d.getElementById("mad4b-consent-banner");
  var options=d.getElementById("mad4b-consent-categories");
  var a=root.querySelector('[data-mad4b-consent="a"]');
  var m=root.querySelector('[data-mad4b-consent="m"]');
  var save=root.querySelector('[data-mad4b-choice="save"]');
  var customize=root.querySelector('[data-mad4b-choice="customize"]');
  var previousFocus=null;
  // Respect consent priority without globally changing Elementor stacking order.
  // Only fixed sticky elements physically intersecting the visible banner are muted.
  var obscured=new Set(),moved=new Map(),pending=false;
  function restoreSticky(el){
    var state=moved.get(el);
    if(state){
      if(state.value)el.style.setProperty("bottom",state.value,state.priority);
      else el.style.removeProperty("bottom");
      moved.delete(el);
    }
    el.classList.remove("mad4b-consent-obscured-sticky");
  }
  function reconcileSticky(){
    pending=false;
    var open=!banner.hidden&&w.getComputedStyle(banner).display!=="none";
    var bounds=open?banner.getBoundingClientRect():null;
    var next=new Set();
    if(bounds&&bounds.width>0&&bounds.height>0){
      d.querySelectorAll(".elementor-sticky--active").forEach(function(el){
        var state=moved.get(el),style=w.getComputedStyle(el);
        if(style.position!=="fixed"||(!state&&style.bottom!=="0px")||
           !el.querySelector('button,a[href],input[type="submit"]'))return;
        var r=el.getBoundingClientRect();
        // Recover original geometry before testing; moving must not oscillate.
        var originalBottom=r.bottom+(state?state.shift:0);
        var originalTop=r.top+(state?state.shift:0);
        if(r.right<=bounds.left||r.left>=bounds.right||
           originalBottom<=bounds.top||originalTop>=bounds.bottom)return;
        next.add(el);
        var shift=Math.ceil(originalBottom-bounds.top+8);
        var headerBottom=80;
        d.querySelectorAll("header").forEach(function(header){
          var h=header.getBoundingClientRect();
          if(h.top<w.innerHeight&&h.bottom>0)headerBottom=Math.max(headerBottom,h.bottom);
        });
        if(shift>0&&originalTop-shift>=headerBottom+8){
          if(!state){state={value:el.style.getPropertyValue("bottom"),priority:el.style.getPropertyPriority("bottom"),shift:0};moved.set(el,state);}
          if(state.shift!==shift){state.shift=shift;el.style.setProperty("bottom",shift+"px","important");}
          el.classList.remove("mad4b-consent-obscured-sticky");
        }else{
          if(state)restoreSticky(el);
          el.classList.add("mad4b-consent-obscured-sticky");
        }
      });
    }
    obscured.forEach(function(el){if(!next.has(el))restoreSticky(el);});
    moved.forEach(function(state,el){if(!next.has(el))restoreSticky(el);});
    obscured=next;
  }
  function scheduleSticky(){if(pending)return;pending=true;w.requestAnimationFrame(reconcileSticky);}
  w.addEventListener("scroll",scheduleSticky,{passive:true});
  w.addEventListener("resize",scheduleSticky,{passive:true});
  // Elementor may activate sticky after the consent footer script has run.
  if(w.MutationObserver){
    var stickyObserver=new w.MutationObserver(function(changes){
      if(banner.hidden)return;
      if(changes.some(function(change){
        var el=change.target;
        if(!el.classList||!el.classList.contains("elementor-sticky"))return false;
        if(change.attributeName==="style")return true;
        // Ignore our own class toggle; Elementor's active-state change is relevant.
        var wasActive=(change.oldValue||"").split(/\s+/).indexOf("elementor-sticky--active")!==-1;
        return wasActive!==el.classList.contains("elementor-sticky--active");
      }))scheduleSticky();
    });
    stickyObserver.observe(d.documentElement,{subtree:true,attributes:true,attributeOldValue:true,attributeFilter:["class","style"]});
  }
  function show(){
    var current=gate.choice();
    previousFocus=d.activeElement;
    a.checked=current?current.a:false;
    m.checked=current?current.m:false;
    options.hidden=true;
    save.hidden=true;
    customize.hidden=false;
    banner.hidden=false;
    root.classList.add("mad4b-consent-open");
    scheduleSticky();
    // Accept is the primary, initially focused action; no tags run until a click.
    var target=banner.querySelector('[data-mad4b-choice="accept"]');
    if(target)target.focus({preventScroll:true});
  }
  function close(){
    banner.hidden=true;
    root.classList.remove("mad4b-consent-open");
    scheduleSticky();
    if(previousFocus&&typeof previousFocus.focus==="function")previousFocus.focus({preventScroll:true});
  }
  function choose(analytics,marketing){gate.choose(analytics,marketing);close();}
  d.addEventListener("click",function(event){
    var link=event.target.closest("[data-mad4b-open-consent]");
    if(!link)return;
    event.preventDefault();
    show();
  });
  d.addEventListener("mad4b:openconsent",show);
  root.addEventListener("click",function(event){
    var btn=event.target.closest("[data-mad4b-choice]");
    if(!btn)return;
    switch(btn.getAttribute("data-mad4b-choice")){
      case "accept": choose(true,true);break;
      case "reject": choose(false,false);break;
      case "customize":
        options.hidden=false;save.hidden=false;customize.hidden=true;a.focus({preventScroll:true});break;
      case "save": choose(a.checked,m.checked);break;
    }
  });
  if(!gate.hasChoice()||(w.MAD4BConsentConfig||{}).preview)show();
  scheduleSticky();
})(window,document);
