import json,pathlib
from playwright.sync_api import sync_playwright
home='http://gml-notice.test:8088';auth=json.loads(pathlib.Path('/browser-auth.json').read_text());out={'checks':[],'errors':[]}
def check(ok,label):out['checks'].append({'pass':bool(ok),'label':label});assert ok,label
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 ctx=browser.new_context(viewport={'width':1440,'height':1050});ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(home+'/') else r.abort());ctx.add_cookies(auth['cookies']);page=ctx.new_page();page.on('pageerror',lambda e:out['errors'].append(str(e)))
 base=home+'/wp-admin/admin.php?page=gml-translate';term=auth['terms'][0]
 page.goto(home+'/wp-admin/term.php?taxonomy=product_tag&tag_ID='+str(term)+'&post_type=product',wait_until='networkidle')
 page.screenshot(path='/screens/inherited-seopress.png',full_page=True)
 field=page.locator('#seopress_robots_index_meta');assert field.count(),page.url+' '+page.locator('body').inner_text()[:2200];check(field.is_checked() and field.is_disabled(),'SEOPress inherited taxonomy noindex is checked and locked without a term override');page.screenshot(path='/screens/inherited-seopress.png',full_page=True)
 for lang in ['de','es','ru']:
  page.goto(base+'&tab=review&resource=term:product_tag:'+str(term)+'&lang='+lang,wait_until='networkidle');body=page.locator('body').inner_text()
  check('Source indexing policy: noindex or excluded.' in body and 'indexable under the current resource checks' not in body,'GML Review respects inherited noindex for '+lang)
 page.goto(base+'&tab=pages',wait_until='networkidle');key='term:product_tag:'+str(term)
 form=page.locator('form.gml-workflow-form').filter(has=page.locator('input[name=operation][value=inventory]')).filter(has=page.locator('input[name=resource][value="'+key+'"]'))
 check(form.count()==1 and form.locator('input[name=cache_effects]').get_attribute('required') is not None,'inventory refresh still requires acknowledgement of existing cache effects')
 form.locator('input[name=cache_effects]').check()
 with page.expect_response(lambda r:'/admin-ajax.php' in r.url and r.request.method=='POST') as pending:form.get_by_role('button',name='Refresh inventory only — all configured languages').click()
 result=pending.value.json();snapshot=result.get('data',{}).get('inventory_snapshot',{})
 check(result.get('success') is True and snapshot.get('source_indexable') is False and all(not s['public_eligible'] and s['reason']=='resource_noindex' for s in snapshot.get('languages',{}).values()),'minimal inventory AJAX also reads inherited noindex for all configured languages')
 check(snapshot['cache']['public_freshness']=='not_established_by_inventory_refresh','inventory refresh does not claim external freshness or zero cache effects')
 page.goto(base+'&tab=review&resource='+key+'&lang=ru',wait_until='networkidle')
 page.screenshot(path='/screens/inherited-gml-review.png',full_page=True)
 notice=page.locator('.gml-cache-request-summary');check(notice.count()==1,'GML shows one request summary for the batch');check('4 URL requests submitted; 1 submissions failed' in notice.inner_text(),'summary distinguishes successful submissions and injected submission failure')
 check('notice-warning' in notice.get_attribute('class'),'submission failures retain a visible warning');notice.locator('summary').click();check(notice.locator('li').count()==5 and 'not public-cache verification' in notice.inner_text(),'expandable details retain all five URL observations and verification limits');page.screenshot(path='/screens/cache-request-summary.png',full_page=True)
 result=ctx.request.post(home+'/wp-admin/admin-ajax.php',form={'action':'gml_notice_test','_ajax_nonce':auth['nonce']});check(result.status==200 and result.json()['success'],'isolated authenticated fixture emits unrelated native notices')
 page.goto(home+'/wp-admin/plugins.php',wait_until='networkidle');body=page.locator('body').inner_text();check('Synthetic unrelated warning remains visible.' in body and 'Synthetic unrelated error remains visible.' in body,'unrelated LiteSpeed warnings and errors remain visible');check('Purge url /unrelated-manual/' in body,'unrelated manual URL purge still produces its native success notice');check(page.locator('.gml-cache-request-summary').count()==0,'GML summary does not repeat across unrelated admin pages');page.screenshot(path='/screens/unrelated-notices-preserved.png',full_page=True)
 anon=browser.new_context();anon.route('**/*',lambda r:r.continue_() if r.request.url.startswith(home+'/') else r.abort());front=anon.new_page();front.on('pageerror',lambda e:out['errors'].append(str(e)))
 for lang in ['en','de','es','ru']:
  response=front.goto(home+('/' if lang=='en' else '/'+lang+'/')+'product-tag/notice-a/',wait_until='networkidle');robots=' '.join(front.locator('meta[name=robots]').evaluate_all('(els)=>els.map(el=>el.content)'))+' '+response.headers.get('x-robots-tag','')
  check(response.status==200 and 'noindex' in robots.lower(),'normal anonymous '+lang+' page remains accessible and noindex')
  check(front.locator('link[rel=alternate][hreflang]').count()==0,'source noindex is respected by '+lang+' hreflang output')
 check(not out['errors'],'no browser JavaScript exception');anon.close();ctx.close();browser.close()
print(json.dumps(out))
