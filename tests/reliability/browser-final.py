from playwright.sync_api import sync_playwright
import pathlib,json,hashlib
home='http://gml-reliability.test:8088';cookies=json.loads(pathlib.Path('/browser-auth.json').read_text());out={'checks':[],'errors':[],'cache_headers':{}}
def check(value,label):out['checks'].append({'pass':bool(value),'label':label});assert value,label
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 ctx=browser.new_context(viewport={'width':1440,'height':1000});ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(home+'/') else r.abort());page=ctx.new_page();page.on('pageerror',lambda e:out['errors'].append(str(e)));svgs=[]
 for lang in ['en','de','fr','es','it','ru']:
  url=home+('/' if lang=='en' else '/'+lang+'/');response=page.goto(url,wait_until='networkidle')
  out['cache_headers'][lang]=response.headers.get('x-litespeed-cache')
  check(response.status==200,'normal anonymous '+lang+' language URL returns HTTP 200')
  check(page.locator('head > title').count()==1 and page.locator('svg title').count()==5 and page.locator('title').count()==6,'document and SVG titles remain separate in '+lang)
  check(page.locator('head > meta[name=gml-cache-proof]').count()==1 and page.locator('head > link[rel=canonical]').get_attribute('href')==url,'one proof and the self canonical are present in '+lang)
  svgs.append(page.locator('svg.fixture-symbols').evaluate('(el)=>el.outerHTML'))
  if lang=='de':check('DE Revised synthetic home body.' in page.locator('main').inner_text(),'updated German manual translation is visible');page.screenshot(path='/screens/reliability-front-de.png',full_page=True)
 check(len(set(svgs))==1,'SVG DOM is identical across all six languages')
 ctx.add_cookies(cookies);page.goto(home+'/wp-admin/admin.php?page=gml-translate&tab=pages',wait_until='networkidle');page.get_by_text('External cache: requests and public verification',exact=True).click();body=page.locator('body').inner_text()
 check('Resources pending' in body and page.locator('dt').filter(has_text='Resources pending').locator('xpath=following-sibling::dd[1]').inner_text().strip()=='0','administrator observes zero pending resources')
 check('Last error observation (may be historical)' in body,'previous failed observations remain clearly historical')
 check('litespeed' in body and 'verified' in body,'adapter and verified observation are visible')
 page.screenshot(path='/screens/reliability-admin-drained.png',full_page=True)
 check(not out['errors'],'no browser JavaScript exception');ctx.close();browser.close()
print(json.dumps(out))
