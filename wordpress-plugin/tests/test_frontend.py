# Moduļa tests pārlūkā (Playwright): normāli dati + ļaunprātīgi dati (XSS mēģinājumi).
# Palaišana: python3 tests/test_frontend.py  (izmanto Leaflet aizstājēju tests/stubL.js)
import json, os, re, threading, http.server, functools, shutil, tempfile
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
PLUG = os.path.join(HERE, '..', 'sigulda-transports')
work = tempfile.mkdtemp()
tpl = open(os.path.join(PLUG, 'templates', 'module.php'), encoding='utf-8').read()
tpl = tpl[tpl.index('?>') + 2:]

def page(data_name, cfg_extra=None):
    cfg = {'dataUrl': '/' + data_name, 'tileUrl': 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'tileAttribution': '© OpenStreetMap'}
    cfg.update(cfg_extra or {})
    from html import escape
    body = tpl.replace('<?php echo esc_attr( $sig_tr_config ); ?>', escape(json.dumps(cfg), quote=True)).replace('<?php echo esc_html( $sig_tr_updated ); ?>', '01.12.2026')
    return ('<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="/sigulda-transports.css">' + body +
            '<script src="/stubL.js"></script><script src="/sigulda-transports.js"></script>')

shutil.copy(os.path.join(PLUG, 'assets', 'sigulda-transports.css'), work)
shutil.copy(os.path.join(PLUG, 'assets', 'sigulda-transports.js'), work)
shutil.copy(os.path.join(HERE, 'stubL.js'), work)
shutil.copy(os.path.join(PLUG, 'data', 'data.json'), work)

# Ļaunprātīgi dati
D = json.load(open(os.path.join(PLUG, 'data', 'data.json'), encoding='utf-8'))
X = '<img src=x onerror="window.__pwned=1">'
r = D['public'][0]
r['name'] = X; r['note'] = X; r['num'] = '1"><script>window.__pwned=1</script>'; r['id'] = 'a" onclick="window.__pwned=1'
r['pdf'] = 'javascript:window.__pwned=1'
d = r['dirs'][0]; d['name'] = X; d['stops'][0] = X
d['trips'][0]['t'][0] = '<b onmouseover=window.__pwned=1>07:00</b>'; d['trips'][0]['m'] = '<svg/onload=window.__pwned=1>'
d['trips'][0]['lbl'] = X
D['school'][0]['area'] = X; D['school'][0]['school'] = X
D['stops'][0]['n'] = X
json.dump(D, open(os.path.join(work, 'evil.json'), 'w', encoding='utf-8'))

open(os.path.join(work, 'ok.html'), 'w', encoding='utf-8').write(page('data.json'))
open(os.path.join(work, 'evil.html'), 'w', encoding='utf-8').write(page('evil.json'))
open(os.path.join(work, 'xorigin.html'), 'w', encoding='utf-8').write(page('data.json', {'dataUrl': 'https://evil.example/data.json'}))
open(os.path.join(work, 'badtile.html'), 'w', encoding='utf-8').write(page('data.json', {'tileUrl': 'javascript:alert(1)'}))
open(os.path.join(work, 'walk.html'), 'w', encoding='utf-8').write(page('data.json', {'walkUrl': 'https://sigtr-api.example.lv/api/v1/walk'}))
open(os.path.join(work, 'badwalk.html'), 'w', encoding='utf-8').write(page('data.json', {'walkUrl': 'https://evil.example/steal?x='}))

srv = http.server.ThreadingHTTPServer(('127.0.0.1', 0), functools.partial(type('Q', (http.server.SimpleHTTPRequestHandler,), {'log_message': lambda *a: None}), directory=work))
threading.Thread(target=srv.serve_forever, daemon=True).start()
base = 'http://127.0.0.1:%d/' % srv.server_address[1]
fail = 0
def check(c, m):
    global fail
    print(('  OK   ' if c else '  FAIL ') + m); fail += 0 if c else 1

with sync_playwright() as p:
    b = p.chromium.launch()
    for name, w in [('desktop', 1366), ('mobile', 375)]:
        pg = b.new_page(viewport={'width': w, 'height': 900}); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(base + 'ok.html'); pg.wait_for_timeout(600)
        print(name)
        check(pg.inner_text('#sig-tr-mode-count-public') == '17' and pg.inner_text('#sig-tr-mode-count-school') == '39', 'dati ielādēti (17 + 39)')
        pg.click('.sig-tr-mode-btn[data-mode=school]'); pg.wait_for_timeout(100)
        check('maršruti' in pg.inner_text('#sig-tr-route-count'), 'skolēnu režīms')
        sw = pg.evaluate('document.documentElement.scrollWidth'); check(sw <= w, 'nav horizontālas ritināšanas (%d px)' % sw)
        check(not errs, 'JS kļūdas: %s' % errs)
        pg.close()

    pg = b.new_page(); errs = []; dialogs = []
    pg.on('pageerror', lambda e: errs.append(str(e))); pg.on('dialog', lambda d: (dialogs.append(d.message), d.dismiss()))
    pg.goto(base + 'evil.html'); pg.wait_for_timeout(600)
    print('XSS dati')
    pg.click('.sig-tr-route-card >> nth=0'); pg.wait_for_timeout(100)
    pg.click('.sig-tr-seg-btn[data-view=matrix]'); pg.wait_for_timeout(100)
    pg.hover('#sig-tr-matrix-container'); pg.click('.sig-tr-mode-btn[data-mode=school]'); pg.wait_for_timeout(100)
    pg.click('.sig-tr-seg-btn[data-view=timeline]'); pg.click('.sig-tr-route-card >> nth=0'); pg.click('[data-map-stop] >> nth=0'); pg.wait_for_timeout(600)
    pg.click('.sig-tr-mode-btn[data-mode=public]'); pg.click('.sig-tr-route-card >> nth=0'); pg.wait_for_timeout(100)
    pg.evaluate("document.querySelectorAll('[data-map-stop]')[0] && document.querySelectorAll('[data-map-stop]')[0].click()"); pg.wait_for_timeout(600)
    pg.wait_for_timeout(300)
    check(not pg.evaluate('window.__pwned'), 'ļaunprātīgais kods netika izpildīts')
    check(pg.evaluate("document.querySelectorAll('#sigulda-transport-app img[src=x], #sigulda-transport-app script:not([src]), #sigulda-transport-app svg [onload]').length") == 0, 'nav ievietoti img/script/svg elementi')
    check(pg.evaluate("[...document.querySelectorAll('#sigulda-transport-app a')].every(a => !/^javascript:/i.test(a.getAttribute('href')||''))"), 'nav javascript: saišu')
    check(pg.evaluate("[...document.querySelectorAll('#sigulda-transport-app *')].every(e => ![...e.attributes].some(a => a.name.startsWith('on')))"), 'nav on* atribūtu')
    check(not dialogs and not errs, 'nav dialogu/kļūdu: %s %s' % (dialogs, errs))

    pg = b.new_page(); reqs = []
    pg.on('request', lambda r: reqs.append(r.url))
    pg.goto(base + 'xorigin.html'); pg.wait_for_timeout(500)
    print('Citas izcelsmes datu URL')
    check(not any('evil.example' in u for u in reqs), 'pieprasījums uz svešu domēnu netika veikts')
    check('neizdevās ielādēt' in pg.inner_text('#sigulda-transport-app'), 'parādīts kļūdas paziņojums')

    pg = b.new_page()
    pg.goto(base + 'badtile.html'); pg.wait_for_timeout(500)
    print('Nedrošs flīžu URL')
    check(pg.evaluate("window.__lastTile || ''").startswith('https://tile.openstreetmap.org/'), 'javascript: flīžu URL aizstāts ar noklusējumu')

    print('Kājāmgājēja ceļš')
    GEO = "navigator.geolocation.getCurrentPosition=(s,e)=>s({coords:{latitude:57.155,longitude:24.858,accuracy:20}});"
    for name, body, expect in [('walk.html', '{"shape":"_}~{I_ctvC??","distance_m":312,"duration_s":251}', 'ielām'),
                               ('walk.html', '{"shape":"<img src=x>","distance_m":1}', 'taisnē'),
                               ('badwalk.html', None, 'taisnē')]:
        ctx = b.new_context(); pg = ctx.new_page(); reqs = []; lines = []
        pg.add_init_script(GEO)
        pg.on('request', lambda r: reqs.append(r.url))
        if body:
            pg.route('https://sigtr-api.example.lv/**', lambda r, *_a, body=body: r.fulfill(status=200, content_type='application/json', headers={'Access-Control-Allow-Origin': '*'}, body=body))
        pg.goto(base + name); pg.wait_for_timeout(400)
        pg.click('#sig-tr-locate'); pg.wait_for_timeout(500)
        note = pg.inner_text('.sig-tr-near-walk')
        wreq = [u for u in reqs if '/api/v1/walk' in u or 'evil.example' in u]
        if name == 'badwalk.html':
            check(not wreq and expect in note, 'nederīgs walkUrl netiek izmantots (pieprasījuma nav, taisna līnija)')
        elif expect == 'ielām':
            check(len(wreq) == 1 and 'from=57.15500,24.85800' in wreq[0] and 'ielām' in note, 'ceļš pa ielām no API: pieprasījums ar koordinātām, uzraksts "pa ielām"')
            check('pašvaldības serverim' in pg.inner_text('#sig-tr-near'), 'lietotājs informēts, ka vieta tiek nosūtīta serverim')
        else:
            check('taisnē' in note and pg.locator('#sigulda-transport-app img[src=x]').count() == 0, 'bojāta API atbilde ignorēta, paliek taisna līnija')
        ctx.close()
    b.close()
srv.shutdown(); shutil.rmtree(work)
print('\nVisi testi izdevās.' if not fail else '\nNEIZDEVĀS: %d' % fail)
raise SystemExit(1 if fail else 0)
