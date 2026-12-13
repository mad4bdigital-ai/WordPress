"""Configuration-driven exact original HTML evidence."""
import importlib.util,sys
from pathlib import Path
root=Path(sys.argv[1]).resolve()
def load(name):
    spec=importlib.util.spec_from_file_location(name,root/(name+'.py'))
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module);return module
m=load('public-css-manifest-observer')
v=load('public-template-variant-index')
d=load('public-route-live-css-drift')
assert v.HOSTS==d.HOSTS
count=0
def check(label,ok):
    global count
    assert ok,label
    count+=1;print('PASS',label)
for host,header in m.BYPASS_HEADERS.items():
    good={header:'BYPASS','Cache-Control':'private, no-store'}
    check(host+' exact bypass',m.original_proven_fresh(host,good))
    check(host+' cached response rejected',not m.original_proven_fresh(host,{**good,header:'HIT'}))
    check(host+' missing no-store rejected',not m.original_proven_fresh(host,{**good,'Cache-Control':'private'}))
    check(host+' misleading directive rejected',not m.original_proven_fresh(host,{**good,'Cache-Control':'x-no-store'}))
    check(host+' missing provider proof rejected',not m.original_proven_fresh(host,{'Cache-Control':'no-store'}))
check('foreign host rejected',not m.original_proven_fresh('foreign.invalid',{'X-Wayfa-Origin-Cache':'BYPASS','Cache-Control':'no-store'}))
m.BYPASS_HEADERS['fixture.invalid']='X-Fixture-Origin'
check('new configured provider proof requires no code change',m.original_proven_fresh('fixture.invalid',{'X-Fixture-Origin':'BYPASS','Cache-Control':'no-store'}))
print('PASS',count,'origin proof contracts')

# All configured companies use the same pre-release proof; fixtures only.
import tempfile,json
stability=load('public-source-stability-before-release')
with tempfile.TemporaryDirectory() as tmp:
    base=Path(tmp)
    for site,host,header,locale in [
        ('source','tours.dev.mad4b.com','X-MAD4B-Preset-Cache','de'),
        ('wayfa','wayfatours.com','X-Wayfa-Origin-Cache','es'),
        ('fixture','fixture.invalid','X-Fixture-Origin','fr')]:
        wp=base/site/'wp-content';(wp/'css').mkdir(parents=True)
        job=base/site/'job';job.mkdir()
        (wp/'css/a.css').write_text('.a{color:red}')
        stability.CONFIG[site]=(host,'fixture-php',wp,'staging')
        stability.queue.SITE_HOSTS[site]=host
        stability.observer.BYPASS_HEADERS[host]=header
        route={'type':'page','id':12,'language':locale,'path':'/'+locale+'/about/','route_key':'a'*64,'revision':1}
        catalog={'contract':stability.queue.CATALOG,'host':host,'wpml_languages':[locale],'default_language':locale,'routes':[route]}
        html='<html><head><link rel="stylesheet" href="/wp-content/css/a.css"></head><body class="elementor-12">Page</body></html>'
        manifest=stability.observer.ordered.inspect(html,host,wp)
        report={'contract':stability.observer.CONTRACT,'host':host,'path':route['path'],'route_key':route['route_key'],'language':locale,
                'css_source_proven':True,'original_html_sha256':stability.observer.ordered.sha(html.encode()),
                'manifest_sha256':manifest['manifest_sha256'],'market_country':'static','currency':'EUR'}
        (job/'source.html').write_text(html);(job/'multi-css-source-report.json').write_text(json.dumps(report))
        (job/'css-dependencies.json').write_text(json.dumps(manifest))
        headers={header:'BYPASS','Cache-Control':'private, no-store','X-MAD4B-Public-CCSS-Market':'static','X-MAD4B-Public-CCSS-Currency':'EUR'}
        def fetch(h,p):
            assert (h,p)==(host,route['path'])
            return html,headers
        result=stability.verify(catalog,route,wp,job,fetch=fetch)
        check(site+' exact configured locale and fresh origin admitted',result['site']==site and not result['wordpress_ack'])
        for label,changes in [('stale origin',{header:'HIT'}),('different currency',{'X-MAD4B-Public-CCSS-Currency':'USD'}),('false no-store',{'Cache-Control':'x-no-store'})]:
            try:stability.verify(catalog,route,wp,job,fetch=lambda h,p:(html,{**headers,**changes}))
            except ValueError:check(site+' '+label+' rejected',True)
            else:raise AssertionError(label)
        try:stability.verify(catalog,route,base/'other'/'wp-content',job,fetch=fetch)
        except ValueError:check(site+' wrong content root rejected',True)
        else:raise AssertionError('wrong root')
print('PASS',count,'configured source stability and origin proof contracts')
