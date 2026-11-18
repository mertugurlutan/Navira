#!/usr/bin/env python3
"""Artius Transfer API duman testi (ek paket gerekmez).
Kullanım:  python3 scripts/smoke_test.py [http://localhost:8000]
Önce:      php artisan serve  ve  php artisan db:seed --class=DemoTenantSeeder
"""
import json
import sys
import urllib.error
import urllib.request
from datetime import datetime, timedelta, timezone

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000') + '/api/v1'
ok = fail = 0


def call(method, path, body=None, token=None):
    headers = {'Accept': 'application/json', 'Content-Type': 'application/json'}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(BASE + path, method=method, data=data, headers=headers)
    try:
        with urllib.request.urlopen(req) as r:
            return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e:
        raw = e.read()
        try:
            return e.code, json.loads(raw or b'{}')
        except ValueError:
            return e.code, {'raw': raw[:200].decode(errors='replace')}


def check(name, cond, detail=''):
    global ok, fail
    if cond:
        ok += 1
        print('  OK    ' + name)
    else:
        fail += 1
        print('  HATA  ' + name + ('  ->  ' + str(detail) if detail else ''))


def login(user, client='mobile', pw='demo1234'):
    return call('POST', '/auth/login', {'username': user, 'password': pw, 'client': client})


print('Giriş')
s, ops = login('operasyon@akdeniz')
check('operasyon@akdeniz girişi', s == 200 and 'token' in ops, (s, ops))
T = ops.get('token')
s, r = login('operasyon@akdeniz', pw='yanlis')
check('yanlış şifre reddedilir', s == 401 and r.get('code') == 'invalid_credentials', (s, r))
s, r = login('operasyon@yokfirma')
check('olmayan firma reddedilir', s == 401, (s, r))
s, r = login('emre@akdeniz', client='web')
check('şoför web istemcisinden giremez', s == 403 and r.get('code') == 'client_not_allowed', (s, r))
s, r = call('GET', '/jobs')
check('oturumsuz istek reddedilir', s == 401, (s, r))

print('İş oluşturma ve atama')
d = datetime.now(timezone(timedelta(hours=3))).strftime('%Y-%m-%d')
job = {
    'pickup_address': 'Antalya Havalimanı', 'pickup_lat': 36.8987, 'pickup_lng': 30.8005,
    'dropoff_address': 'Rixos Sungate, Kemer', 'dropoff_lat': 36.6519, 'dropoff_lng': 30.5647,
    'pickup_at': d + 'T12:00:00+03:00', 'deadline_at': d + 'T13:00:00+03:00',
    'customer_name': 'Test Müşteri', 'pax_count': 2, 'driver_id': 1,
}
s, r = call('POST', '/jobs', job, T)
check('iş oluşturulur ve atanır', s == 201 and r.get('data', {}).get('status') == 'assigned', (s, r))
jid = r.get('data', {}).get('id')
s, r = call('POST', '/jobs', {**job, 'deadline_at': d + 'T11:00:00+03:00'}, T)
check('bırakış saati alıştan önce olamaz', s == 422, (s, r))
s, r = call('GET', '/jobs', None, T)
check('operasyon işi listede görür', any(j['id'] == jid for j in r.get('data', [])), (s, r))

print('Şoför akışı')
s, emre = login('emre@akdeniz')
E = emre.get('token')
check('emre@akdeniz girişi', s == 200 and E, (s, emre))
s, r = call('GET', '/jobs', None, E)
check('şoför kendi işini görür', any(j['id'] == jid for j in r.get('data', [])), (s, r))
s, selim = login('selim@akdeniz')
s, r = call('POST', f'/jobs/{jid}/status', {'status': 'accepted'}, selim.get('token'))
check('başka şoför bu işe dokunamaz', s == 403, (s, r))
s, r = call('POST', f'/jobs/{jid}/status', {'status': 'completed'}, E)
check('geçersiz geçiş reddedilir (atandı -> tamamlandı)', s == 422 and r.get('code') == 'invalid_transition', (s, r))
for st in ['accepted', 'on_the_way', 'arrived', 'picked_up', 'completed']:
    s, r = call('POST', f'/jobs/{jid}/status', {'status': st, 'lat': 36.9, 'lng': 30.8}, E)
    check('şoför durumu: ' + st, s == 200 and r.get('data', {}).get('status') == st, (s, r))

print('Operasyon yetkisi')
s, r = call('POST', f'/jobs/{jid}/status', {'status': 'accepted'}, T)
check('operasyon sadece iptal edebilir', s == 422, (s, r))
s, r = call('POST', '/jobs', {**job, 'driver_id': None}, E)
check('şoför iş oluşturamaz', s == 403, (s, r))

print('Firma izolasyonu')
s, lara = login('operasyon@lara')
check('operasyon@lara girişi', s == 200 and lara.get('token'), (s, lara))
s, r = call('GET', '/jobs', None, lara.get('token'))
check('lara, akdeniz işlerini görmez', s == 200 and all(j['id'] != jid or j['customer_name'] != 'Test Müşteri' for j in r.get('data', [])), (s, r))
s, r = call('GET', '/me', None, lara.get('token'))
check('oturum doğru firmaya bağlı', r.get('tenant', {}).get('code') == 'lara', (s, r))

print(f'\nSonuç: {ok} başarılı, {fail} hatalı')
sys.exit(1 if fail else 0)
