import json,pathlib
from playwright.sync_api import sync_playwright
home='http://gml-cpt.test:8080';result={'pages':[],'transitions':[],'errors':[],'checks':0,'bad_scripts':[]}
def check(ok,label):
 result['checks']+=1
 assert ok,label
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 for viewport in [{'width':1280,'height':900},{'width':390,'height':844}]:
  context=browser.new_context(viewport=viewport)
  context.route('**/*',lambda route:route.continue_() if route.request.url.startswith(home+'/') or route.request.url.startswith('data:') else route.abort())
  page=context.new_page();page.on('pageerror',lambda e:result['errors'].append(str(e)+' '+str(e.stack)))
  page.on('response',lambda response:result['bad_scripts'].append({'url':response.url,'status':response.status,'content_type':response.headers.get('content-type','')}) if response.request.resource_type=='script' and (response.status>=400 or 'text/html' in response.headers.get('content-type','')) else None)
  for path in ['/de/product/test-draft-a/','/de/blog/','/de/product/test-published/','/de/product-category/equipment/page/2/']:
   response=page.goto(home+path,wait_until='networkidle');text=page.locator('main').inner_text();bad='test-draft-a' in path
   row={'viewport':viewport,'path':path,'status':response.status,'main':text,'canonical':page.locator('link[rel=canonical]').evaluate_all('(a)=>a.map(x=>x.href)'),'robots':page.locator('meta[name=robots]').evaluate_all('(a)=>a.map(x=>x.content)'),'switcher':page.locator('a.gml-lang-button').evaluate_all('(a)=>a.map(x=>({lang:x.hreflang,url:x.href}))'),'overflow':page.evaluate('document.documentElement.scrollWidth>innerWidth')}
   check(response.status==(404 if bad else 200),'native status')
   check('SECRET' not in text,'no draft disclosure')
   check(not row['overflow'],'basic responsive fixture overflow '+path+' width='+str(viewport['width']))
   check(page.locator('a.test-inquiry').count()==1,'inquiry link '+path+' count='+str(page.locator('a.test-inquiry').count()))
   if bad:
    check('Synthetic engineering blog' not in text,'not-found is not blog')
    check(not row['canonical'] and not row['switcher'],'404 advertises no false canonical or language set')
    check(any('noindex' in x for x in row['robots']),'native 404 robots')
   else:
    check(len(row['switcher'])==4,'valid resource retains four language links')
    if 'page/2' in path:
     check(any('noindex' in x for x in row['robots']) and not row['canonical'],'existing archive pagination SEO suppression')
    elif 'test-published' in path:
     check(row['canonical']==[home+path],'published canonical')
   for raw in page.locator('script[type="application/ld+json"]').all_text_contents():json.loads(raw);result['checks']+=1
   result['pages'].append(row)
   if bad:page.screenshot(path='/screens/draft-'+str(viewport['width'])+'.png',full_page=True)
  page.goto(home+'/de/product/test-published/',wait_until='networkidle')
  buttons=page.locator('a.gml-lang-button').evaluate_all('(a)=>a.map(x=>({lang:x.hreflang,url:x.href}))')
  for button in buttons:
   response=page.goto(button['url'],wait_until='domcontentloaded');expected=home+('' if button['lang']=='en' else '/'+button['lang'])+'/product/test-published/'
   check(page.url==expected and response.status==200,'published language navigation preserves resource')
   result['transitions'].append({'target':button['lang'],'url':page.url,'status':response.status})
  context.close()
 check(not result['errors'],'browser JS exceptions: '+repr(result['errors'])+' bad scripts: '+repr(result['bad_scripts']))
 browser.close()
print(json.dumps(result))
