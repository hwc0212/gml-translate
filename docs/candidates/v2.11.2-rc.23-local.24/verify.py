"""Audit the recorded, synthetic baseline + candidate output using Python 3 only."""
from pathlib import Path
import json, hashlib
root=Path(__file__).resolve().parent
def log(name):return (root/'evidence'/name).read_text().splitlines()
def records(lines,key):return [json.loads(s[len(key)+1:]) for s in lines if s.startswith(key+' ')]
old,prod=map(log,['previous.log','final.log']);core=prod
assert not any(('PHP Warning:' in x or 'Fatal error:' in x or 'Deprecated:' in x) for x in core+prod)
base=records(old,'REPLAY');new=records(core,'REPLAY')
assert new==records(prod,'REPLAY') and len(base)==len(new)==4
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
    assert len(y['digests'])==5 and len(set(y['digests'].values()))==1 and y['segment_count']==total+6
    results.append(f"sample {label}: observed byte 99, index {pos}, before count {total}, after count {total+6}, five stages equal; verified")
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
z=load_json('package')
assert prod[0]==z['archive_sha256'] and z['all_files_match']
assert z['verified_core_files']==53 and z['files']==101
assert len([x for x in prod if x.startswith('tests/') and x.endswith(' exit=0')])==8
prior,after=({v[0]:v[1:] for v in records(t,'CASE')} for t in [old,prod])
assert len(prior)==len(after)==9 and set(prior)==set(after)
for k in prior:assert prior[k][0]==after[k][0]
for k in ['literal','joined','nbsp','comma','literal-entity']:assert prior[k]==after[k]
for k in ['decimal','hex']:
 assert after[k]==prior['literal'] and prior[k]==prior['joined']
assert after['postcomma'][1].endswith('lavatrice, raccordi acqua') and after['mixed'][1].endswith('lavatrice \n \traccordi acqua')
assert load_json('browser-link')['final']['actual']==after['decimal'][1]
assert load_json('browser-link')['local23']['actual'].endswith('lavatrice water connections')
print('Same 9 source key sets. Decimal and hex spaces restored. Italian link text checked in Chromium.')
for row in load_json('cross-version'):
 if row['sealed']!=row['verified_by']:assert set(list(row.values())[2:])=={'old_render_version'}
 else:
  assert row['unmodified']=='verified'
  assert row['compressed']==('verified' if row['sealed'].endswith(('23','24'))else'render_fields_changed')
  for k in ['real_edit','button_edit','title_edit']:assert row[k]=='render_fields_changed'
assert len(load_json("cross-version"))==9
print('Bidirectional proof compatibility matrix, 45/45')
m=load_json('migrate');assert len(m)==42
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
assert len(log('javascript.txt'))==4
def card_data(name):
 rows=(root/'evidence'/(name+'-card.txt')).read_text()
 return [dict(json.loads(x) for x in part.splitlines() if x)for part in rows.replace('previous ','').split('final ')]
c22,c23=card_data('before')
c22b,c24=card_data('after')
assert c22==c22b
assert all(c['normal']=='accepted' and c['title only']=='render_fields_changed' for c in [c22,c23,c24])
assert c22['compressed']=='render_fields_changed' and c23['compressed']==c24['compressed']=='accepted'
for k in ['replaced links','removed link with break']:
 assert c23[k]=='accepted' and c22[k]==c24[k]=='render_fields_changed'
assert c22['changed both href']==c23['changed both href']=='accepted' and c24['changed both href']=='render_fields_changed'
for k in ['local22','before','after']:
 lines=log(k+'-check.txt')
 guards={row[0]:row[1:] for row in records(lines,'GUARD')}
 assert guards['absent']==['absent',False,''] and guards['broken']==['gml_manual_state',True,' AND 1=0']
 assert guards['blank']==guards['broken' if k=='after' else 'absent']
 gaps={row[0]:row[1:] for row in records(lines,'GAP')}
 for edge in ['semi','formfeed','carriage','new','ntab','mixed']:
  assert ('Traduit' in gaps[edge][1])==(k=='after')
 if k=='after':
  for edge,sym in [('new','\n'),('ntab','\t'),('mixed','\t\r\n'),('formfeed','\f'),('carriage','\r'),('semi',' ')]:
   assert gaps[edge][1]=='Link'+sym+'Traduit'+sym+'End'
print('Card loss, break, changed targets, named/numbered separators, missing/blank/invalid registry controls verified')
modes={'repeat':'robots_policy_mismatch','invalid':'public_not_html','multiple':'public_not_html','good':'verified','conflict':'public_not_html'}
for case,expected_result in modes.items():
 key='header-'+case
 assert load_json('before-header')[key]['ok']==(case=='good')
 results=[row.split()[-1] for row in outputs('migrate')[key].splitlines() if row.startswith('OBSERVED ')]
 assert results and set(results)=={expected_result},(key,results)
print('5 transport controls verified across baseline and candidate')
s=log('siblings.txt')
assert len(records(s,'LANG'))==2
for mode,b,a,urls in records(s,'LANG'):
 assert b==['en','de','es','fr']and a==b+['ru']
 assert set(urls)=={('/'if l=='en'else'/'+l+'/')+'product/synthetic-'+mode+'/'for l in a}
assert s.count('PASS: absent adapter keeps new plan unconfirmed')==2
print('Sibling refresh',sum(t.startswith('PASS:')for t in s),'checks')
for n in [1,3]:
 h=load_json('head-'+str(n));assert h['sha']==load_json('pr-'+str(n))['sha'] and not h['merged'] and h['state']=='open'
assert len(load_json('check-3'))==6 and all(x['conclusion']=='success' for x in load_json('check-3'))
assert set(outputs('headersdb'))==set('header-'+k for k in modes)
assert log('local23.log')[0]=='1d3d4f66d0d67d9a7f487fb6043d8d2bc9d8aeab0e24fc8e31ff65d169f16ad4'
assert log('previous.log')[0]=='cfce99677402ac41528fd04922279dc8ce83ea2f6f1b06a63b59133a08098f3a'
assert all(t['verify']=='' and len(set(t['digests'].values()))==1 for t in records(log('local23.log'),'REPLAY'))
assert all(t['rc']==0 and t['ok'] for t in load_json('headersdb').values())
print('Added database fixtures and PR baseline checks passed')
