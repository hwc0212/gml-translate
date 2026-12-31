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
  if lang=='de':check('DE Revised synthetic home body.' in page.locator('main').inner_text(),'updated German manual translation is visible');page.screenshot(path='/screens/svg-front-de.png',full_page=True)
 check(len(set(svgs))==1,'SVG DOM is identical across all six languages')
 ctx.add_cookies(cookies);page.goto(home+'/wp-admin/admin.php?page=gml-translate&tab=translations',wait_until='networkidle')
 page.locator('.gml-open-editor[data-lang="de"]').first.click()
 search=page.locator('#gml-editor-search');search.fill('Company');page.wait_for_timeout(700)
 tr=page.locator('#gml-editor-body tr[data-id]').first;tr.wait_for()
 check(tr.locator('td').first.inner_text()=='Company','the editor selects the shared Company asset')
 tr.locator('.gml-edit-btn').click();tr.locator('.gml-impact-confirm').wait_for()
 check(tr.locator('.gml-save-btn').is_disabled(),'save stays disabled before explicit shared-impact confirmation')
 check(tr.locator('.gml-impact li').count()>=2 and 'role:front_page:' in tr.locator('.gml-impact').inner_text() and 'post:page:' in tr.locator('.gml-impact').inner_text(),'impact preview lists both page references and the shared home alias')
 check('cache outbox' in tr.locator('.gml-impact').inner_text(),'preview states readiness and cache side effects')
 page.screenshot(path='/screens/shared-impact-preview.png',full_page=True)
 tr.locator('.gml-cancel-btn').click();check(tr.locator('.gml-impact').count()==0,'cancel removes the preview without saving')
 tr.locator('.gml-edit-btn').click();tr.locator('.gml-impact-confirm').wait_for();tr.locator('.gml-tgt-input').fill('DE Reviewed company label');tr.locator('.gml-impact-confirm').check()
 check(tr.locator('.gml-save-btn').is_enabled(),'confirmation enables the current shared edit')
 tr.locator('.gml-save-btn').click();page.wait_for_function("document.querySelector('.gml-tgt-text').textContent === 'DE Reviewed company label'")
 check(tr.locator('.gml-tgt-text').inner_text()=='DE Reviewed company label','actual browser save stores the reviewed manual text')
 page.locator('#gml-editor-close').click();page.reload(wait_until='networkidle');page.locator('.gml-open-editor[data-lang="de"]').first.click();page.locator('#gml-editor-search').fill('Company');page.wait_for_timeout(700)
 tr=page.locator('#gml-editor-body tr[data-id]').first;tr.wait_for();check(tr.locator('.gml-tgt-text').inner_text()=='DE Reviewed company label','saved manual edit survives admin reload')
 tr.locator('.gml-del-btn').click();tr.locator('.gml-impact-confirm').wait_for()
 check(tr.locator('.gml-del-btn').is_disabled(),'delete also requires its own shared-impact confirmation')
 tr.locator('.gml-cancel-btn').click();check(tr.locator('.gml-tgt-text').inner_text()=='DE Reviewed company label','cancelled delete preserves the manual translation')
 check(not out['errors'],'no browser JavaScript exception');ctx.close();browser.close()
print(json.dumps(out))
