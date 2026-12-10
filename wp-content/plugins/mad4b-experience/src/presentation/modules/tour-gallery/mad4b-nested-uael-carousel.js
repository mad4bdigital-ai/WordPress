(function($, window, document){
    'use strict';
    if (!$ || !$.fn) return;
    var pending = new WeakSet();
    var observed = new WeakSet();
    var observer = typeof window.IntersectionObserver==='function' ? new window.IntersectionObserver(function(entries){
        entries.forEach(function(entry){
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target); observed.delete(entry.target); initialize(entry.target);
        });
    },{rootMargin:'300px 0px'}) : null;
    var selector = '.elementor-widget-uael-image-gallery .uael-img-carousel-wrap';
    function initialize(node){
        if (!node.isConnected || !$.fn.slick || !node.getClientRects().length || pending.has(node)) return;
        var $node=$(node);
        if ($node.hasClass('slick-initialized')) return;
        if (observer) {
            var rect=node.getBoundingClientRect();
            if (rect.top>window.innerHeight+300 || rect.bottom< -300) {
                if (!observed.has(node)) {observed.add(node);observer.observe(node);}
                return;
            }
        }
        var options;
        try { options=JSON.parse(node.getAttribute('data-image_carousel') || 'null'); } catch(e){ return; }
        if (!options || typeof options!=='object' || Array.isArray(options)) return;
        pending.add(node);
        function ready(){
            pending.delete(node);
            if (!node.isConnected || !node.getClientRects().length || $node.hasClass('slick-initialized')) return;
            $node.slick(options);
        }
        // Let UAEL's normal callbacks and native image readiness run first.
        if (typeof $node.imagesLoaded==='function') $node.imagesLoaded(function(){window.requestAnimationFrame(ready);});
        else window.requestAnimationFrame(ready);
    }
    function scan(){ document.querySelectorAll(selector).forEach(initialize); }
    function afterNative(){window.requestAnimationFrame(scan);}
    if (document.readyState==='complete') afterNative();
    else window.addEventListener('load',afterNative,{once:true});
    $(document).on('elementor/popup/show',afterNative);
})(window.jQuery,window,document);
