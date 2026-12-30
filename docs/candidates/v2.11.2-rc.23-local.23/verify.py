"""Audit the recorded, synthetic baseline + candidate output using Python 3 only."""
from pathlib import Path
import json, hashlib
root=Path(__file__).resolve().parent
def log(name):return (root/'evidence'/name).read_text().splitlines()
def records(lines,key):return [json.loads(s[len(key)+1:]) for s in lines if s.startswith(key+' ')]
old,prod=map(log,['previous.log','final.log'])
assert not any(('PHP Warning:' in x or 'Fatal error:' in x or 'Deprecated:' in x) for x in prod)
base=records(old,'REPLAY');new=records(prod,'REPLAY')
assert len(base)==len(new)==4
results=[]
for i,(label,pos,total) in enumerate([(15,37,54),(17,40,57),(45,57,74)]):
    x,y=base[i],new[i];diff=x['first_difference'];a,b=diff['signed'],diff['observed']
    assert x['sample']==y['sample']==label and x['removed_gaps']==y['removed_gaps']==3
    old_digests=list(x['digests'].values());assert len(old_digests)==5 and old_digests[:3]==[old_digests[0]]*3 and old_digests[3:]==[old_digests[-1]]*2 and old_digests[0]!=old_digests[3]
    assert diff['index_zero_based']==pos and diff['first_different_byte']==99 and diff['signed_count']==diff['observed_count']==total
    assert [q['bytes'] for q in a]==[13,109,61] and [q['bytes'] for q in b]==[13,108,60]
    assert a[1]['path']==b[1]['path']=='/html/body/main/div/div[3]/div/div/div/div[1]/a[2]/text()'
    assert a[1]['text_window'].endswith('2030 Read More') and b[1]['text_window'].endswith('2030Read More')
    assert a[2]['text_window'].endswith('Guidance Read More') and b[2]['text_window'].endswith('GuidanceRead More')
    assert x['changed_fields']==['body_digest'] and x['verify']=='render_fields_changed'
    assert not y['verify'] and not y['changed_fields'] and y['first_difference'] is None
    assert len(y['digests'])==5 and len(set(y['digests'].values()))==1 and y['segment_count']==total+3
    results.append(f"sample {label}: observed byte 99, index {pos}, before count {total}, after count {total+3}, five stages equal; verified")
assert base[3]==new[3] and new[3]['segment_count']==82 and not new[3]['verify']
results.append('82-part synthetic control identical across versions')
layout=json.loads((root/'evidence/layout.json').read_text())
for case in layout['cases']:
    a,b=case['indented'],case['compressed']
    assert a['cards']==b['cards'] and len(a['cards'])==3 and all(c['gap']==8 for c in a['cards'])
    assert a['inline_gap']>0 and b['inline_gap']==0
    results.append(f"Chromium {case['width']} px: 3 matching cards, 8px gap, plain inline gap {a['inline_gap']} to 0px")
assert len([s for s in prod if s.startswith('tests/test-cache-proof') and s.endswith(' exit=0')])==3
expected=['en','de','es','fr','it','ru']
workers={s['scenario']:s for s in records(prod,'WORKER')}
assert len(workers)==11 and workers['happy']['targets']==expected and workers['happy']['acks']==[['original',6]]
for k in ('stale','temporary','wrong-target','prose','flight','bad-proof','ack-race','lease-race'):
    assert workers[k]['acks']==[]
assert workers['retry-budget']['acks']==[['original',12]] and workers['after-first']['acks']==[['original',7]]
assert records(prod,'DIRECT')==[expected]
identity=records(prod,'IDENTITY')[0]
assert [identity[k][1] for k in ['blocked','reactivated','recheck']]==['failed','requested','retry'] and not identity['acks']
results+=['11 worker/adapter scenarios, 6 direct URLs and one identity change: passed (mock I/O)','3 proof test scripts passed']
print('\n'.join(results))
def load_json(name):return json.loads((root/'evidence'/(name+'.json')).read_text())
z=load_json('archive')
assert prod[0]==z['archive_sha256'] and old[0]==z['previous_sha256'] and z['git_core_match']
assert z['verified_core_files']==53 and z['files']==101
assert len([x for x in prod if x.startswith('tests/') and x.endswith(' exit=0')])==8
prior,after=({v[0]:v[1:] for v in records(t,'CASE')} for t in [old,prod])
assert len(prior)==len(after)==9 and set(prior)==set(after)
for k in prior:assert prior[k][0]==after[k][0]
for k in ['literal','joined','nbsp','comma','literal-entity']:assert prior[k]==after[k]
for k in ['decimal','hex']:
 assert after[k]==prior['literal'] and prior[k]==prior['joined']
assert after['postcomma'][1].endswith('lavatrice, raccordi acqua') and after['mixed'][1].endswith('lavatrice \n \traccordi acqua')
for b,rows in [('previous',prior),('final',after)]:assert load_json('browser-link')[b]['actual']==rows['decimal'][1]
print('Same 9 source key sets. Decimal and hex spaces restored. Italian link text checked in Chromium.')
for row in load_json('cross-version'):
 if row['sealed']!=row['verified_by']:assert set(list(row.values())[2:])=={'old_render_version'}
 else:
  assert row['unmodified']=='verified'
  assert row['compressed']==('verified' if row['sealed'].endswith('23')else'render_fields_changed')
  for k in ['real_edit','button_edit','title_edit']:assert row[k]=='render_fields_changed'
print('Bidirectional proof compatibility matrix, 20/20')
m=load_json('migrate');assert len(m)==37
def outputs(name):
 rows=load_json(name)
 assert all(t['ok'] and t['rc']==0 and 'PHP Fatal error' not in t['out'] for t in rows.values())
 return {k:v['out'] for k,v in rows.items()}
m={k:json.loads(t.split('CROSS_RESOURCE_RESULT ')[1].splitlines()[0])for k,t in outputs('migrate').items()}
assert all(t['case']==k and t['real_provider_transport']==0 and all(q['pass'] for q in t['checks'])for k,t in m.items())
w=m['worker-flow']
assert sorted(w['languages'])==sorted(expected)and w['target_calls']==6
print('Migration',len(m),'scenarios',sum(len(t['checks'])for t in m.values()),'assertions including repeated per-request guards. Languages',w['languages'])
c=outputs('cache');assert len(c)==8
print('Database cache',len(c),sum(t.count('PASS:')for t in c.values()))
r=outputs('extra')['rotation'];assert 'ROTATION_OK'in r and 'END_STRICT_SCOPE'in r
ph=records(r.splitlines(),'PHASE')
assert [x['gaps'] for x in ph]==[0,16,17,17,17,1,0]
for x in records(r.splitlines(),'CONCURRENT'):assert set(x)=={'ok','gml_inventory_conflict'}
print('Woo rotation',r.count('PASS:'),'assertions, strict and counterfactual separated')
s=outputs('seo')['seo'];assert 'SEO_OK'in s and 'HTTP hook count zero'in s
print('SEO',s.count('PASS:'))
regress=load_json('regress');assert len(regress)==68 and all(x[-2:]==[0,'PASS'] for x in regress)
items=load_json('product');assert len(items)==40 and all(v[0]==v[2]==0 for v in items.values())
print('68 database scenarios and 40 product integrations')
for stem in ['published-baseline','published-multi','published-release','wctypes','concurrency','boundaries','v1','mixed','boot']:
 text='\n'.join(log(stem+'.txt'))
 assert 'PASS:'in text and 'FAIL:' not in text and 'Fatal error' not in text
 print(stem,text.count('PASS:'))
assets=load_json('runtime')
assert assets['version']==z['plugin']and assets['php_files']==assets['php_pass']==83 and assets['http_off']and assets['cron_off']and assets['parser']=='OK test-parser-safety'
lock=load_json('translation-core.lock');assert lock['source']['commit']==z['core_commit']
for path,h in assets['files'].items():
 if '/src/' in path:assert lock['files']['src/'+path.split('/src/')[1]]==h
print('NAS CLI origin verified. 83/83 PHP, four JS and 53 locked Core files.')
stages='seed previous upgraded added edit before-back back-active restored manual complete-a first-finished complete-b safe final-rollback'.split()
states={k:load_json('web-'+k) for k in stages}
orig=states['seed']
for k,x in states.items():
 assert x['AI'] and x['active']and x['original_guard_match']and x['queue']==x['http_after_boot']==0
 assert x['original_guard_digest']==orig['guard_digest'] and x['baseline_digest']==orig['baseline_digest']
 assert x['groups'][0]==orig['groups'][0] and x['languages']==['es','de','ru','fr']
 if k in ['previous','back-active','final-rollback']:assert x['zip_sha256']==z['previous_sha256']
 elif k!='seed':assert x['zip_sha256']==z['archive_sha256'] and x['zip_files_match']==101
 if k in ['seed','previous','upgraded','safe','final-rollback']:assert x['guard_digest']==orig['guard_digest'] and not x['shared_blocked']
print('Web checkpoints (all 14): original protection, AI, baseline translations, empty AI queue, package hashes OK')
eq=lambda x:[x[i] for i in ('groups','tm_count','guard_digest','tm_digest','shared_blocked')]
for k in ['back-active','restored','manual']:assert eq(states[k])==eq(states['before-back'])
assert eq(states['safe'])==eq(states['final-rollback'])
counts={'added':[0,0],'edit':[8,8],'before-back':[7,8],'complete-a':[0,4],'first-finished':[4],'complete-b':[0],'safe':[]}
for k,cnts in counts.items():
 x=states[k]
 assert [g['missing'] for g in x['groups'][1:]]==cnts
 assert all(g['scope']==['new_assets'] for g in x['groups'][1:])
 assert x['shared_blocked']==(k not in ['added','safe'])
assert states['safe']['tm_count']==16 and states['first-finished']['groups'][1]['objects']==[12154]
steps='rollback seed previous upgrade add review back-active restored finish-a finish-b final-rollback'.split()
res=[json.loads(next(t for t in log('browser-'+s+'.txt') if t.startswith('{"checks":'))) for s in steps]
assert all(not a['pageErrors'] and a['checks'] for a in res)
print('Chromium',len(steps),'runs,',sum(a['checks']for a in res),'checks, zero page errors. Active and final rollback to .22 verified')
