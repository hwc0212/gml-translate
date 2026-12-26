import pathlib,json,sys,re
from playwright.sync_api import sync_playwright
home='http://gml-source.test:8080';data=json.loads(pathlib.Path('/browser-auth.json').read_text());fixture=data['fixture'];result={'checks':[],'errors':[]}
def check(ok,label):
 result['checks'].append({'pass':bool(ok),'label':label});assert ok,label
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 if (sys.argv[1] if len(sys.argv)>1 else 'edit')=='edit':
  ctx=browser.new_context(viewport={'width':1280,'height':1000});ctx.add_cookies(data['sessions']['admin'])
  ctx.route('**/*',lambda route:route.continue_() if route.request.url.startswith(home+'/') else route.abort())
  page=ctx.new_page();page.on('pageerror',lambda error:result['errors'].append(str(error)))
  base=home+'/wp-admin/admin.php?page=gml-translate'
  response=page.goto(base+'&tab=failures&resource='+str(fixture['resource_id'])+'&language=de',wait_until='networkidle')
  check(response.status==200,'Needs Attention loads for the selected current resource')
  rows=page.locator('.gml-inventory-item');check(rows.count()==1 and 'New manual source detail.' in rows.inner_text(),'manifest-only source is visible independently of queue rows')
  check('No translation queue entry' in rows.inner_text(),'UI explicitly identifies that this is not a failed AI job')
  page.screenshot(path='/screens/inventory-attention.png',full_page=True)
  review=base+'&tab=review&resource='+fixture['resource_key']+'&lang=de'
  page.goto(review,wait_until='networkidle');page.get_by_role('link',name='Enter manual translation',exact=True).click();page.wait_for_load_state('networkidle')
  editor=page.locator('#gml-inventory-manual');check(editor.locator('li').count()==2,'manual editor exposes both shared resource snapshots')
  check('New manual source detail.' in editor.inner_text(),'manual form uses the exact retained source, not its hash')
  editor.screenshot(path='/screens/inventory-manual-before.png')
  form=editor.locator('form');values={el.get_attribute('name'):el.input_value() for el in form.locator('input[type=hidden]').all()}
  values['gml_manual_text']='Neue manuell bestätigte Angabe.'
  denied=ctx.request.post(page.url,form={k:v for k,v in values.items() if k!='gml_resource_review_nonce'},max_redirects=0)
  check(denied.status==403,'missing native nonce cannot save a manual translation')
  missing=ctx.request.post(page.url,form=values,max_redirects=0)
  check(missing.status==302 and 'gml_inventory_confirmation' in missing.headers.get('location',''),'shared/cache confirmation is required before saving')
  bad=dict(values,gml_shared_confirmation='1',gml_inventory_snapshot='0'*64)
  stale=ctx.request.post(page.url,form=bad,max_redirects=0)
  check(stale.status==302 and 'gml_inventory_conflict' in stale.headers.get('location',''),'stale source token does not save')
  sub=browser.new_context();sub.add_cookies(data['sessions']['subscriber']);denied=sub.request.post(page.url,form=dict(values,gml_shared_confirmation='1'),max_redirects=0)
  check(denied.status>=400,'ordinary subscriber cannot submit a manual inventory write');sub.close()
  form.locator('textarea').fill(values['gml_manual_text']);form.locator('input[name=gml_shared_confirmation]').check()
  form.get_by_role('button',name='Save manual translation',exact=True).click();page.wait_for_load_state('networkidle')
  check('review_notice=manual_saved' in page.url and 'Manual translation saved.' in page.locator('body').inner_text(),'native form saves one actual manual translation')
  check('Neue manuell bestätigte Angabe.' in page.locator('body').inner_text(),'Review displays the saved manual text')
  old=ctx.request.post(review,form=dict(values,gml_shared_confirmation='1',gml_manual_text='Unapproved replacement attempt'),max_redirects=0)
  check(old.status==302 and 'gml_inventory_conflict' in old.headers.get('location',''),'repeated or stale submit cannot replace a saved manual translation')
  page.screenshot(path='/screens/inventory-review-after.png',full_page=True)
  for width in [1280,390]:
   page.set_viewport_size({'width':width,'height':900})
   page.goto(base+'&tab=review&resource='+fixture['legacy_key']+'&lang=de&edit_hash='+fixture['legacy_hash'],wait_until='networkidle')
   check('Source unavailable' in page.locator('body').inner_text() and fixture['legacy_hash'] in page.locator('body').inner_text(),'unknown source is explained and identified at viewport '+str(width))
   check(page.locator('#gml-inventory-manual form').count()==0,'no guessed manual entry is offered for a hash-only source')
   page.screenshot(path='/screens/inventory-unknown-'+str(width)+'.png',full_page=True)
  ctx.close()
 else:
  ctx=browser.new_context(viewport={'width':1280,'height':900});page=ctx.new_page();page.on('pageerror',lambda error:result['errors'].append(str(error)))
  response=page.goto(home+'/de/native-source/',wait_until='networkidle')
  check(response.status==200 and '/de/native-source/' in page.url,'anonymous German language route remains a real page')
  check(page.locator('html').get_attribute('lang').lower().startswith('de'),'frontend HTML language is German')
  body=page.locator('body').inner_text();check('Neue manuell bestätigte Angabe.' in body and 'DE Confirmed synthetic motor detail.' in body,'frontend reuses the new and previously protected manual translations')
  robots=' '.join(page.locator('meta[name=robots]').evaluate_all('(els)=>els.map(el=>el.content)'))
  check('noindex' not in robots and 'noindex' not in response.headers.get('x-robots-tag',''),'normal readiness recalculation permits the now-complete German page')
  check(page.locator('link[rel=canonical]').get_attribute('href')==home+'/de/native-source/','translated canonical remains self-referential')
  page.screenshot(path='/screens/inventory-front-de.png',full_page=True)
  page.goto(home+'/fr/native-source/',wait_until='networkidle');check('Neue manuell bestätigte Angabe.' not in page.locator('body').inner_text(),'manual German text never leaks into French')
  ctx.close()
 check(not result['errors'],'browser has no JavaScript exceptions');browser.close()
print(json.dumps(result))
