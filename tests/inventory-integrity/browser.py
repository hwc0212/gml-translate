import pathlib,json,sys,re
from playwright.sync_api import sync_playwright
home='http://gml-integrity.test:8080';data=json.loads(pathlib.Path('/browser-auth.json').read_text());f=data['fixture'];out={'checks':[],'errors':[]};phase=sys.argv[1] if len(sys.argv)>1 else 'edit'
def check(ok,label):out['checks'].append({'pass':bool(ok),'label':label});assert ok,label
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 ctx=browser.new_context(viewport={'width':1440,'height':1000})
 ctx.route('**/*',lambda route:route.continue_() if route.request.url.startswith(home+'/') else route.abort())
 page=ctx.new_page();page.on('pageerror',lambda e:out['errors'].append(str(e)))
 base=home+'/wp-admin/admin.php?page=gml-translate'
 if phase=='edit':
  ctx.add_cookies(data['sessions']['admin']);page.goto(base+'&tab=translations',wait_until='networkidle')
  entries=page.locator('a').filter(has_text='unqueued assets / source unavailable')
  check(entries.count()==3 and all(el.inner_text().strip().startswith('36 ') for el in entries.all()),'Translations classifies 36 source-unavailable unqueued assets in each language')
  check('Start All Pending does not repair missing original text.' in page.locator('body').inner_text(),'idle and Start All cannot imply inventory repair')
  page.screenshot(path='/screens/integrity-translation-counts.png',full_page=True)
  page.goto(base+'&tab=failures&scope=source_unavailable',wait_until='networkidle')
  rows=page.locator('.gml-inventory-item');check(rows.count()==20 and '108 inventory-language items' in page.locator('body').inner_text(),'global read-only lookup exposes 108 references with a bounded page')
  check('cannot translate or queue' in rows.first.inner_text() and 'No translation queue entry' in rows.first.inner_text(),'unknown references are anomalies, not fabricated AI failures')
  check('edit_hash=' in rows.first.get_by_role('link',name='Review current inventory').get_attribute('href'),'inventory link focuses the exact hash instead of relying on Review pagination')
  page.screenshot(path='/screens/integrity-global-issues.png',full_page=True)
  review=base+'&tab=review&resource='+f['key']+'&lang=de'
  page.goto(review+'&edit_hash='+f['hash'],wait_until='networkidle');body=page.locator('body').inner_text()
  check('Source indexing policy: noindex or excluded.' in body and 'Inventory integrity: source text is unavailable' in body and 'Length measurement:' in body,'Review displays noindex, source integrity and length reasons independently')
  check('not an HTTP status' in body and page.locator('#gml-inventory-manual form').count()==0,'Private is explained and no manual hash translation is offered')
  page.screenshot(path='/screens/integrity-review-before.png',full_page=True)
  page.goto(base+'&tab=pages',wait_until='networkidle');form=page.locator('form.gml-workflow-form').filter(has=page.locator('input[name=operation][value=inventory]')).filter(has=page.locator('input[name=resource][value="'+f['key']+'"]'))
  check(form.count()==1,'current resource has one existing inventory-only action')
  form.locator('input[name=cache_effects]').check()
  with page.expect_response(lambda r:'/admin-ajax.php' in r.url and r.request.method=='POST') as pending:form.get_by_role('button',name='Refresh inventory only — all configured languages').click()
  result=pending.value.json();check(result.get('success') is True,'native inventory-only action succeeds')
  snap=result['data']['inventory_snapshot'];check(snap['resource_key']==f['key'] and all(x['unknown_source_lengths']==0 for x in snap['languages'].values()),'response describes the current post-operation source snapshot for all three languages')
  check(snap['source_indexable'] is False and all(not x['public_eligible'] and x['reason']=='resource_noindex' for x in snap['languages'].values()),'minimal AJAX bootstrap uses the same source noindex policy as the normal administrator view')
  check(snap['cache']['outbox_pending'] is True and snap['cache']['public_freshness']=='not_established_by_inventory_refresh','cache invalidation is acknowledged without claiming public freshness')
  page.locator('.gml-operation-snapshot').wait_for();check('not_established_by_inventory_refresh' in page.locator('.gml-operation-snapshot').inner_text(),'post-operation state is visible without a normal admin reload')
  page.screenshot(path='/screens/integrity-refresh-result.png',full_page=True)
  page.goto(review,wait_until='networkidle');page.get_by_role('link',name='Enter manual translation',exact=True).click();page.wait_for_load_state('networkidle');editor=page.locator('#gml-inventory-manual')
  check(f['source'] in editor.inner_text(),'explicit refresh restores real original text for manual review')
  editor.locator('textarea').fill('Manuell geprüfte synthetische Archivangabe.');editor.locator('input[name=gml_shared_confirmation]').check();editor.get_by_role('button',name='Save manual translation',exact=True).click();page.wait_for_load_state('networkidle')
  check('review_notice=manual_saved' in page.url and 'Manuell geprüfte synthetische Archivangabe.' in page.locator('body').inner_text(),'actual manual translation is saved without an AI action')
  check('noindex or excluded' in page.locator('body').inner_text(),'manual save leaves the source noindex policy visible')
  page.screenshot(path='/screens/integrity-manual-after.png',full_page=True)
 else:
  denied=ctx.request.get(base+'&tab=failures&scope=source_unavailable',max_redirects=0);check(denied.status in [302,401,403],'anonymous visitor cannot read administrator inventory diagnostics')
  sub=browser.new_context();sub.add_cookies(data['sessions']['subscriber']);denied=sub.request.get(base+'&tab=failures&scope=source_unavailable',max_redirects=0);check(denied.status==403,'ordinary subscriber cannot read global inventory diagnostics');sub.close()
  for lang in ['en','de','es','ru']:
   url=f['url'] if lang=='en' else home+'/'+lang+'/'+f['url'].split(home+'/',1)[1]
   response=page.goto(url,wait_until='networkidle');check(response.status==200,'native archive stays HTTP 200 for '+lang)
   robots=' '.join(page.locator('meta[name=robots]').evaluate_all('(els)=>els.map(el=>el.content)'))+' '+response.headers.get('x-robots-tag','')
   check('noindex' in robots.lower(),'SEOPress source noindex remains effective for '+lang)
   card=page.locator('.fixture-product-card');check(card.count()==1 and card.locator('img').count()==1 and card.locator('h2').inner_text() and 'synthetic-integrity-module' in card.locator('a').get_attribute('href'),'synthetic product card image/title/link remains present for '+lang)
   if lang=='de':check('Manuell geprüfte synthetische Archivangabe.' in page.locator('body').inner_text(),'German frontend reuses the saved manual original-bound translation');page.screenshot(path='/screens/integrity-front-de.png',full_page=True)
   if lang in ['es','ru']:check('Manuell geprüfte synthetische Archivangabe.' not in page.locator('body').inner_text(),'German manual text does not leak into '+lang)
 check(not out['errors'],'no browser JavaScript exception');ctx.close();browser.close()
print(json.dumps(out))
