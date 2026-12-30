"""Offline verification of the local.25 test evidence. No database/network calls."""
from pathlib import Path
import hashlib,json,zipfile,sys,re
assert __debug__,"Run without -O"
root=Path(__file__).resolve().parent
e=root/'evidence'
def data(name):return (e/name).read_text()
def obj(name):return json.loads(data(name))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def lines(name,k):return [json.loads(l[len(k)+1:])for l in data(name).splitlines() if l.startswith(k+' ')]
pkg=obj('package.json')
ver=pkg['plugin']; assert ver=='2.11.2-rc.23-local.25' and pkg['core']=='0.9.56'
assert pkg['verified_core_files']==53 and pkg['files']==101 and pkg['all_files_match']
assert pkg['archive_sha256']=='3b963dc959a2922ea3e6abffd390bb64910ebae44ba955355c2cb6543e3a7753'
zip_path=root/('gml-translate-'+ver+'.zip')
if len(sys.argv)>1:zip_path=Path(sys.argv[1]).resolve()
if zip_path.is_file():
 assert sha(zip_path)==pkg['archive_sha256']
 with zipfile.ZipFile(zip_path)as z:
  assert not z.testzip()
  assert {k:hashlib.sha256(z.read(k)).hexdigest() for k in z.namelist()if not k.endswith('/')}==obj('zip-files.json')
 print('Installer SHA-256 and 101 files verified')
else:
 assert len(sys.argv)==1
 print('Recorded evidence only. Supply the standalone installer path to verify the ZIP.')
assert obj('setup.json')['internal_network']
assert obj('runtime.json')['php_pass']==83 and len(data('js.log').splitlines())==4
assert all(obj('zip-files.json')[key]==value for key,value in obj('runtime.json')['files'].items())
assert len(obj('runtime.json')['files'])==8
assert all(x[0]==0 and x[2]==0 for x in obj('product.json').values()) and len(obj('product.json'))==40
print('8 runtime files, 83 PHP, 4 JS, 40 integration scripts')
db=obj('db.json')
assert db['done'] and db['scenarios'] and db['php_fatals']==0 and len(db['redirects'])==42
assert all(v['real_provider_transport']==0 and v['checks']>0 for v in db['redirects'])
assert sum('a skipped value cannot leak' in l for l in db['manual_examples'])==2
print(db['scenarios'][0], 'including 42 migration scenarios')
for nm,expect in [('before.log',86),('candidate.log',147)]:
 a=lines(nm,'EXTRACT');q=lines(nm,'CHECK');r=lines(nm,'RESULT')
 assert len(a)==len(q)==len(r)==8 and sum(x[1] for x in a)==25
 for src,m,out in zip(a,q,r):
  assert src[0]==m[0]==out[0] and len(src[2])==1
  assert m[1]==[out[2]] and m[2:]==[1,''] and out[1]==src[1] and out[3]=='complete'
 w=lines(nm,'WRITER')[0]
 assert w[:2]==[True,True] and w[-1]==[r[1][2]] and (w[2]==w[-1])==(nm=='candidate.log')
 assert lines(nm,'DONE')==[[expect,0,0]]
assert lines('before.log','RESULT')==lines('candidate.log','RESULT')
assert len(lines('keys.log','DELTA'))==12
for n,d,add,old in lines('keys.log','DELTA'):
 assert len(add)-len(old)==n+d and sum(x[1]=='data-caption'for x in add)==n
assert data('late.log').count('one on-demand lookup for two renders')==4
print('Manual write checks, actual four-language cross-process save, 25 synthetic caption positions')
before=obj('initial-lightbox.json');after=obj('gallery.json')
assert not before['errors'] and not after['errors'] and len(after['rows'])==len(before['rows'])==20
assert sum(not x[-1] for x in before['rows'])==8
for old,new in zip(before['rows'],after['rows']):
 assert old[:2]==new[:2] and old[4]==new[4]==new[2]==new[3]and new[-1]
 if not old[-1]:assert old[2]==old[3]==old[4].replace('&','&amp;')
print('WooCommerce PhotoSwipe, 8 prior mismatches, 20/20 final matches')
assert 'PASS 117' in data('edges.txt')
for nm,count in [('late.log',40),('keys.log',24),('boot.txt',4),('concurrency.txt',21),('boundaries.txt',26),('wctypes.txt',13),('mixed.txt',17),('published-multi.txt',52),('published-release.txt',14),('rotation.txt',109),('siblings.log',33)]:
 assert data(nm).count('PASS:')==count,(nm,count)
assert 'one winner and no overwrite' in data('concurrency.txt') and 'no automatic work' in data('published-release.txt')
checks=0
for phase in 'seed upgrade add review finish-a finish-b rollback'.split():
 browser=json.loads(data('browser-'+phase+'.txt').splitlines()[-1])
 assert not browser['pageErrors']
 checks+=browser['checks']
web={}
for phase in 'seed upgraded added edit manual complete-a first-finished complete-b safe rollback'.split():
 v=web[phase]=obj('web-'+phase+'.json')
 assert v['active'] and v['AI'] and v['queue']==v['http_after_boot']==0 and v['languages']==['es','de','ru','fr']
 assert v['original_guard_match'] and v['original_guard_digest']==web['seed']['guard_digest']
 assert v['baseline_digest']==web['seed']['baseline_digest'] and v['groups'][0]==web['seed']['groups'][0]
 assert v['zip_files_match']==101 and not v['technical_flag_blocked']
 assert not any(g['unregistered'] for g in v['groups'])
 if phase in ['seed','rollback']:
  assert v['version'].endswith('local.21') and v['zip_sha256']==web['seed']['zip_sha256']
 else:assert v['version']==ver and v['zip_sha256']==pkg['archive_sha256']
 assert v['shared_blocked']==(phase in ['edit','manual','complete-a','first-finished','complete-b'])
 assert [b['missing'] for b in v['groups'][1:]]=={'added':[0,0],'edit':[8,8],'manual':[7,8],'complete-a':[0,4],'first-finished':[4],'complete-b':[0]}.get(phase,[])
 if phase in ['safe','upgraded','rollback']:assert v['guard_digest']==web['seed']['guard_digest']
assert web['complete-b']['tm_digest']==web['safe']['tm_digest']==web['rollback']['tm_digest'] and web['rollback']['tm_count']==16
print('Browser checks',checks,'State checkpoints',len(web),'Original translations, guard, AI and queue preserved')
u=lines('upgrade24.log','UPGRADE')
assert [r[0].rsplit('.',1)[-1] for r in u]==['24','25','24','25']
assert len({tuple(row[1:])for row in u})==1
print('Two active guards and all four manual rows preserved across 24 / 25 / 24 / 25')
print('PASS')
