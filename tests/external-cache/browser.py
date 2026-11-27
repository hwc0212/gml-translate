import json,pathlib
from playwright.sync_api import sync_playwright
home='http://gml-cache.test:8088'
sessions=json.loads(pathlib.Path('/browser-auth.json').read_text())
result={'checks':[],'errors':[],'scripts':[]}
def check(ok,label):
 result['checks'].append({'pass':bool(ok),'label':label})
 assert ok,label
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 for viewport in [{'width':1280,'height':1000},{'width':390,'height':844}]:
  context=browser.new_context(viewport=viewport);context.add_cookies(sessions['admin'])
  context.route('**/*',lambda route:route.continue_() if route.request.url.startswith(home+'/') or route.request.url.startswith('data:') else route.abort())
  page=context.new_page();page.on('pageerror',lambda e:result['errors'].append(str(e)))
  page.on('response',lambda r:result['scripts'].append({'url':r.url,'status':r.status}) if r.request.resource_type=='script' and (r.status>=400 or 'text/html' in r.headers.get('content-type','')) else None)
  response=page.goto(home+'/wp-admin/admin.php?page=gml-translate&tab=pages',wait_until='networkidle')
  check(response.status==200,'authorized status page loads')
  summary=page.locator('summary').filter(has_text='External cache: requests and public verification').first
  summary.click()
  check(page.get_by_text('Resources pending',exact=True).is_visible(),'pending count has visible label')
  check(page.get_by_text('Oldest recorded pending version',exact=True).is_visible(),'recorded age is presented without invented ETA')
  check('litespeed' in page.locator('details').first.inner_text().lower(),'available provider shown')
  check(page.locator('form[action*="admin-post.php"] input[name=cache_effects]').count()==1,'retry requires explicit cache-effect acknowledgement')
  if viewport['width']==1280:
   form=page.locator('form[action*="admin-post.php"]')
   nonce=form.locator('input[name=_wpnonce]').input_value()
   target=home+'/wp-admin/admin-post.php'
   missing=context.request.post(target,form={'action':'gml_cache_retry','resource_id':'1','cache_effects':'1'},max_redirects=0)
   check(missing.status==403,'missing nonce cannot retry')
   unchecked=context.request.post(target,form={'action':'gml_cache_retry','resource_id':'1','_wpnonce':nonce,'cache_effects':'0'},max_redirects=0)
   check(unchecked.status==400,'missing acknowledgement cannot retry')
   accepted=context.request.post(target,form={'action':'gml_cache_retry','resource_id':'1','_wpnonce':nonce,'cache_effects':'1'},max_redirects=0)
   check(accepted.status==302,'explicit cache-only retry accepted')
  page.screenshot(path='/screens/cache-admin-'+str(viewport['width'])+'.png',full_page=True)
  summary.locator('..').screenshot(path='/screens/cache-diagnostic-'+str(viewport['width'])+'.png')
  context.close()
 context=browser.new_context();context.add_cookies(sessions['subscriber'])
 response=context.request.post(home+'/wp-admin/admin-post.php',form={'action':'gml_cache_retry','resource_id':'1','cache_effects':'1'},max_redirects=0)
 check(response.status==403,'ordinary subscriber cannot retry')
 context.close()
 context=browser.new_context();page=context.new_page()
 response=page.goto(home+'/de/fixture-one/',wait_until='networkidle')
 check(response.status==200 and page.locator('meta[name=gml-cache-proof]').count()==1,'anonymous frontend has a cached render proof')
 page.screenshot(path='/screens/cache-front-de.png',full_page=True)
 context.close()
 check(not result['errors'],'no browser JavaScript exceptions')
 check(not result['scripts'],'loaded admin scripts have valid status and MIME type')
 browser.close()
print(json.dumps(result))
