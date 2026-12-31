import json,pathlib
from playwright.sync_api import sync_playwright
home='http://gml-manual.test:8080';data=json.loads(pathlib.Path('/ui/auth.json').read_text());out={'checks':[],'errors':[]}
def check(ok,label):
 out['checks'].append({'pass':bool(ok),'label':label})
 if not ok:raise AssertionError(label)
with sync_playwright() as p:
 b=p.chromium.launch(executable_path='/browser/chrome/chrome',headless=True,args=['--no-sandbox','--disable-dev-shm-usage']);c=b.new_context(viewport={'width':1440,'height':1050});c.route('**/*',lambda r:r.continue_() if r.request.url.startswith(home+'/') else r.abort());c.add_cookies(data['cookies']);page=c.new_page();page.on('pageerror',lambda e:out['errors'].append(str(e)))
 page.goto(home+'/wp-admin/admin.php?page=gml-translate&tab=manual');page.wait_for_load_state('networkidle');gaps=page.locator('.gml-manual-gaps').inner_text();check(all(l+': 1' in gaps for l in ['de','es','ru']) and 'fr: 1' not in gaps,'published FR-only new source explicitly shows three language gaps');check(data['french'] in page.locator('.wrap').inner_text(),'prepared French stays exact and read-only after source publication')
 form=page.locator('form').filter(has=page.locator('[name="manual_action"][value="finish"]'));form.locator('[name=finish_word]').fill('FINISH');form.locator('[name=manual_confirmation]').check();form.get_by_role('button',name='Check completeness and finish protection').click();page.wait_for_load_state('networkidle');check('gml_manual_incomplete' in page.locator('.wrap').inner_text() and page.get_by_role('heading',name='Protection active',exact=True).is_visible(),'browser Finish refuses to release live missing languages');page.screenshot(path='/screens/live-three-language-gaps.png',full_page=True)
 page.reload();page.wait_for_load_state('networkidle');check(data['french'] in page.locator('.wrap').inner_text() and page.locator('textarea[name^="manual_text"]').count()==3,'failed Finish preserves French and missing language inputs');check(not out['errors'],'live-gap browser has no JavaScript exceptions');b.close()
print(json.dumps(out,ensure_ascii=False))
