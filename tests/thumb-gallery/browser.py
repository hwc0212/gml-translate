"""Real native WooCommerce/FlexSlider: ordinary anonymous URLs, synthetic site only."""
import sys,json,pathlib,re
from playwright.sync_api import sync_playwright
phase=sys.argv[1] if len(sys.argv)>1 else 'candidate'
home='http://gml-thumb.test:8088';copy=json.loads(pathlib.Path('/plugin/tests/fixtures/wc-gallery-alt-translations.json').read_text());out={'phase':phase,'checks':[],'observations':[],'errors':[]}
def check(ok,label):
 out['checks'].append({'pass':bool(ok),'label':label})
 if not ok:raise AssertionError(label)
def sample(page):return page.evaluate('''() => {
 const parents=[...document.querySelectorAll('.woocommerce-product-gallery__image:not(.clone)')];
 const thumbs=[...document.querySelectorAll('.flex-control-thumbs img')];
 return {h1:document.querySelector('h1.product_title')?.textContent.trim(),lang:document.documentElement.lang,
 canonical:document.querySelector('head link[rel=canonical]')?.href,
 hreflang:[...document.querySelectorAll('head link[rel=alternate][hreflang]')].map(x=>[x.hreflang,x.href]),
 robots:[...document.querySelectorAll('head meta[name=robots]')].map(x=>x.content).join(','),
 big:parents.map(x=>x.querySelector('a > img')?.alt),data:parents.map(x=>x.getAttribute('data-thumb-alt')),
 thumbs:thumbs.map(x=>x.alt),visible:thumbs.map(x=>{let b=x.getBoundingClientRect(),s=getComputedStyle(x);return {width:b.width,height:b.height,display:s.display,decoded:x.complete&&x.naturalWidth>0};}),
 media:parents.map(x=>({thumb:x.getAttribute('data-thumb'),thumbSrcset:x.getAttribute('data-thumb-srcset'),thumbSizes:x.getAttribute('data-thumb-sizes'),href:x.querySelector('a')?.getAttribute('href'),src:x.querySelector('a > img')?.getAttribute('src'),srcset:x.querySelector('a > img')?.getAttribute('srcset')})),
 breadcrumbs:[...document.querySelectorAll('script[type="application/ld+json"]')].map(x=>{try{return JSON.parse(x.textContent)}catch{return null}}),
 layout:{viewport:innerWidth,content:document.documentElement.scrollWidth,gallery:document.querySelector('.woocommerce-product-gallery')?.getBoundingClientRect().width,galleryHeight:document.querySelector('.woocommerce-product-gallery')?.getBoundingClientRect().height,galleryOpacity:document.querySelector('.woocommerce-product-gallery')?getComputedStyle(document.querySelector('.woocommerce-product-gallery')).opacity:null}};
}''')
def ready(page):
 try: page.wait_for_function("document.querySelector('.woocommerce-product-gallery') && Number(getComputedStyle(document.querySelector('.woocommerce-product-gallery')).opacity)>=0.99 && document.querySelector('.woocommerce-product-gallery').getBoundingClientRect().height>0 && document.querySelectorAll('.flex-control-thumbs img').length===4 && [...document.querySelectorAll('.flex-control-thumbs img')].every(x=>x.complete&&x.naturalWidth>0&&x.getBoundingClientRect().width>0&&getComputedStyle(x).visibility==='visible')",timeout=20000)
 except Exception:
  out['initialization_failure']=page.evaluate("() => ({url:location.href,jquery:typeof jQuery,flex:typeof jQuery==='function'?typeof jQuery.fn.flexslider:null,params:typeof wc_single_product_params==='object'?wc_single_product_params:null,parents:document.querySelectorAll('.woocommerce-product-gallery__image').length,thumbs:document.querySelectorAll('.flex-control-thumbs img').length,images:[...document.querySelectorAll('.woocommerce-product-gallery img')].map(x=>({src:x.src,complete:x.complete,width:x.naturalWidth})),scripts:[...document.scripts].map(x=>x.src).filter(Boolean)})")
  print(json.dumps(out,ensure_ascii=False));raise
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 for width in ([1440] if phase=='baseline' else [1440,390]):
  ctx=browser.new_context(viewport={'width':width,'height':1000 if width>600 else 844});ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(home+'/') else r.abort());page=ctx.new_page();page.on('pageerror',lambda e:out['errors'].append(str(e)))
  for slug in (['primary'] if phase=='baseline' else ['primary','secondary']):
   reference=None
   for lang in ['en','es','de','ru']:
    url=home+('/' if lang=='en' else '/'+lang+'/')+'product/synthetic-gallery-'+slug+'/'
    for visit in (['initial'] if phase=='baseline' else ['first','repeat']):
     response=page.goto(url,wait_until='networkidle');check(response.status==200,f'{slug}/{lang}/{width}/{visit} normal URL is HTTP 200');ready(page);row=sample(page);row.update({'slug':slug,'language':lang,'width':width,'visit':visit,'cache':response.headers.get('x-litespeed-cache'),'gml_cache_observation':response.headers.get('x-gml-lab-cache')});out['observations'].append(row)
     expected=copy['source'] if lang=='en' else copy[lang]
     check(row['big']==expected,f'{slug}/{lang}/{width}/{visit} four big-image labels match by order')
     expected_thumb=copy['source'] if phase=='baseline' else expected
     check(row['data']==expected_thumb and row['thumbs']==expected_thumb,f'{slug}/{lang}/{width}/{visit} parent and four visible thumbnail labels match expected phase')
     check(len(row['visible'])==4 and all(x['decoded'] and x['width']>0 and x['display']!='none' for x in row['visible']),f'{slug}/{lang}/{width}/{visit} actual visible thumbnails decoded')
     check(row['canonical']==url and len(row['hreflang'])==5 and set(x[0] for x in row['hreflang'])=={'en','es','de','ru','x-default'} and 'noindex' not in row['robots'],f'{slug}/{lang}/{width}/{visit} canonical, five hreflang and index policy retained')
     check(row['layout']['content']<=row['layout']['viewport']+1,f'{slug}/{lang}/{width}/{visit} measured content fits viewport')
     if lang=='en' and reference is None:reference=row['media']
     check(row['media']==reference,f'{slug}/{lang}/{width}/{visit} original media URLs/srcset/data attributes unchanged across languages')
     if phase!='baseline' and visit=='repeat':check(row['cache']=='hit',f'{slug}/{lang}/{width} repeated ordinary URL is a public LS HIT')
    if phase=='baseline':
     if lang=='de':page.screenshot(path='/screens/gallery-before-de.png',full_page=True)
     continue
    page.locator('.flex-control-thumbs img').nth(2).click();page.wait_for_timeout(250)
    check(sample(page)['thumbs']==expected,f'{slug}/{lang}/{width} slide change preserves labels')
    check(page.evaluate("jQuery('.woocommerce-product-gallery').data('flexslider').currentSlide===2"),f'{slug}/{lang}/{width} native slider actually moved to image three')
    gallery=page.locator('.woocommerce-product-gallery');gallery.hover();page.wait_for_timeout(200)
    check(sample(page)['thumbs']==expected,f'{slug}/{lang}/{width} native zoom initialization preserves labels')
    check(page.evaluate("[...document.querySelectorAll('.woocommerce-product-gallery .zoomImg')].some(x=>x.complete&&x.naturalWidth>0)"),f'{slug}/{lang}/{width} native zoom image loaded')
    page.locator('.woocommerce-product-gallery__trigger').click();page.wait_for_selector('.pswp.pswp--open',state='visible',timeout=6000)
    page.keyboard.press('Escape');page.wait_for_function("!document.querySelector('.pswp--open')")
    check(sample(page)['thumbs']==expected,f'{slug}/{lang}/{width} lightbox open/close preserves labels')
    # Re-create a native product gallery from the same server-provided localized
    # markup and call WooCommerce's public initializer. No production patch.
    page.evaluate('''async () => {const html=await (await fetch(location.href,{credentials:'omit'})).text();const dom=new DOMParser().parseFromString(html,'text/html');const fresh=dom.querySelector('.woocommerce-product-gallery');const old=document.querySelector('.woocommerce-product-gallery');old.replaceWith(document.importNode(fresh,true));jQuery('.woocommerce-product-gallery').wc_product_gallery(wc_single_product_params);}''');ready(page)
    check(sample(page)['thumbs']==expected,f'{slug}/{lang}/{width} fresh container native reinitialization preserves labels')
    for i,media in enumerate(sample(page)['media']):
     r=ctx.request.get(media['href'],max_redirects=0);check(r.status==200 and 'image/jpeg' in r.headers.get('content-type',''),f'{slug}/{lang}/{width} original image {i+1} opens directly')
    if slug=='primary' and lang=='de':page.screenshot(path=f'/screens/gallery-after-de-{width}.png',full_page=True)
  ctx.close()
 check(not out['errors'],'no browser JavaScript exception');browser.close()
print(json.dumps(out,ensure_ascii=False))
