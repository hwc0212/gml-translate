from pathlib import Path
import json
root=Path(__file__).resolve().parent
load=lambda name:json.loads((root/(name+'.json')).read_text())
for key in ['red14','red15']:
 r=load(key)
 assert r['install']['detector_mode']=='0644'and r['status']['admin_loaded'] and not r['status']['auto']
 assert r['healthy']['valid_heartbeat']and r['restored']['valid_heartbeat']
 for k in ['missing','empty','missing_front','empty_front']:
  assert r[k]['http']==500 and all(r[k][f]for f in ['detector_fatal','line247','wp_hook','wp72_hook'])
 assert r['locked']['require_failure'] and r['locked']['http']==500
s=load('green16')
assert s['match'] and s['install']['active']
for case in ['off','enabled','missing','empty','locked','invalid','restored']:
 a=s[case]
 fail=case in ['missing','empty','locked','invalid']
 redirect=case in ['enabled','restored']
 assert a['admin']['ai'] and a['admin']['admin_sitemap'] and not a['admin']['admin_loaded']
 assert a['admin']['warning']==fail and not a['guest']['warning']
 assert a['ajax']['http']==200 and a['ajax']['valid_heartbeat']
 assert a['home']['http']==(302 if redirect else 200)
 assert a['home']['redirect_de']==a['home']['pref_cookie']==redirect
 assert not any(a[n]['leaked'] or a[n]['fatal'] for n in ['home','ajax'])
d=load('direct')
assert d['prior']['version'].endswith('.14') and d['gap']['line247'] and d['gap']['wp72_hook']
assert d['upgrade']['version'].endswith('.16') and d['missing_admin']['warning'] and not d['end_admin']['warning']
assert d['after_enabled']['redirect_de'] and all(d[k]['valid_heartbeat'] and d[k]['http']==200 for k in ['after','missing_after_upgrade','missing_disabled','end'])
t=load('product')
assert t['verify'][0]==0 and t['lint'][0]==0 and len(t['suite'])==39 and all(v[0]==0 for v in t['suite'].values())
a=load('packages')
assert a['14']['zero_mode']==101 and not a['14']['package_check'] and a['15']['package_check'] and a['16']['package_check']
print('OK 14/15 reproduction, 16 native installation, 7 request states, direct upgrade, 39 integration scripts and lint')
