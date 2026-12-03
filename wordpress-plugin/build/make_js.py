# Pārveido prototipa src/app.js par spraudņa assets/sigulda-transports.js
# (datu ielāde ar fetch, konfigurācija no data-config, bez prototipa rāmja un izlases).
import os
HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, '..', '..', 'src', 'app.js')
OUT = os.path.join(HERE, '..', 'sigulda-transports', 'assets', 'sigulda-transports.js')
s = open(SRC, encoding='utf-8').read()

def R(o, n):
    global s
    assert o in s, o[:80]
    s = s.replace(o, n, 1)

R("""(function () {
  'use strict';
  var D = /*DATA*/{};
  var root = document.getElementById('sigulda-transport-app');
  if (!root) return;
""", """/*!
 * Sigulda Transports - sabiedriskā transporta un skolēnu autobusu modulis.
 * Drošība: dati DOM tiek ievietoti tikai caur esc() vai textContent; nav dinamiskas koda izpildes;
 * konfigurācija tiek nolasīta no data-config atribūta (nav inline skriptu, CSP draudzīgs).
 */
(function () {
  'use strict';
  var root = document.getElementById('sigulda-transport-app');
  if (!root) return;
  var CFG = {};
  try { CFG = JSON.parse(root.getAttribute('data-config') || '{}'); } catch (e) { CFG = {}; }
  // Datu URL atļauts tikai no tās pašas izcelsmes (uploads mape).
  var dataUrl = null;
  try { dataUrl = new URL(CFG.dataUrl, window.location.href); } catch (e) { dataUrl = null; }
  if (!dataUrl || dataUrl.origin !== window.location.origin) { showLoadError(); return; }
  fetch(dataUrl.href, { credentials: 'same-origin', cache: 'no-cache' })
    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(function (D) {
      if (!D || !Array.isArray(D.public) || !Array.isArray(D.school) || !Array.isArray(D.stops)) throw new Error('format');
      start(D);
    })
    .catch(showLoadError);

  function showLoadError() {
    var box = document.createElement('div');
    box.className = 'sig-tr-notice is-amber';
    box.setAttribute('role', 'alert');
    box.textContent = 'Kustības sarakstu šobrīd neizdevās ielādēt. Lūdzu, izmantojiet 1188.lv vai zvaniet 80700030.';
    var w = root.querySelector('.sig-tr-wrap');
    if (w) w.insertBefore(box, w.firstChild);
  }
  // Atļauj tikai https saites (piem., PDF); citādi atgriež tukšu virkni.
  function safeUrl(u) { try { var x = new URL(u); return x.protocol === 'https:' ? x.href : ''; } catch (e) { return ''; } }

  // Stingra datu validācija: katram laukam atļautais formāts; viss pārējais tiek atmests.
  var TIME_RE = /^([01]\\d|2[0-9]):([0-5]\\d|--)$/, MASK_RE = /^[1-7]{1,7}$/, DATE_RE = /^\\d{8}$/;
  function str(v, max) { return typeof v === 'string' ? v.slice(0, max || 200) : ''; }
  function num(v) { return typeof v === 'number' && isFinite(v) ? v : null; }
  function coord(c) { return Array.isArray(c) && num(c[0]) !== null && num(c[1]) !== null && Math.abs(c[0]) <= 90 && Math.abs(c[1]) <= 180 ? [c[0], c[1]] : null; }
  function cleanRoute(r) {
    if (!r || typeof r !== 'object' || !Array.isArray(r.dirs)) return null;
    return {
      id: str(r.id, 60), num: str(r.num, 20), name: str(r.name), kind: r.kind === 'school' ? 'school' : 'public',
      cat: ['city', 'parish', 'regional', 'school'].indexOf(r.cat) >= 0 ? r.cat : 'parish',
      area: str(r.area, 60), school: str(r.school, 120), pdf: safeUrl(r.pdf), src: str(r.src, 60), note: str(r.note, 400),
      dirs: r.dirs.filter(function (d) { return d && Array.isArray(d.stops) && Array.isArray(d.trips); }).map(function (d) {
        var n = Math.min(d.stops.length, 200);
        return {
          name: str(d.name), stops: d.stops.slice(0, n).map(function (x) { return str(x, 120); }),
          sid: (Array.isArray(d.sid) ? d.sid : []).slice(0, n).map(function (x) { return Number.isInteger(x) ? x : null; }),
          coords: (Array.isArray(d.coords) ? d.coords : []).slice(0, n).map(coord),
          // Ceļu līnijas: Google polyline virknes, tikai ASCII 63-126 (tās nekad neievieto DOM)
          shapes: (Array.isArray(d.shapes) ? d.shapes : []).slice(0, 8).filter(function (x) { return typeof x === 'string' && /^[\x3f-\x7e]{2,80000}$/.test(x); }),
          trips: d.trips.slice(0, 500).filter(function (t) { return t && Array.isArray(t.t); }).map(function (t) {
            return {
              d: ['X', 'S', 'H'].indexOf(t.d) >= 0 ? t.d : 'X', m: MASK_RE.test(t.m) ? t.m : '1234567',
              from: DATE_RE.test(t.from || '') ? t.from : '', lbl: str(t.lbl, 30), p: t.p === true,
              t: t.t.slice(0, n).map(function (v) { return TIME_RE.test(v) ? v : null; })
            };
          }).filter(function (t) { return t.t.some(Boolean); })
        };
      }).filter(function (d) { return d.trips.length; })
    };
  }
  function cleanData(D) {
    return {
      public: D.public.map(cleanRoute).filter(Boolean).filter(function (r) { return r.dirs.length; }),
      school: D.school.map(cleanRoute).filter(Boolean).filter(function (r) { return r.dirs.length; }),
      stops: D.stops.filter(function (s) { return s && Number.isInteger(s.id); }).map(function (s) {
        return { id: s.id, n: str(s.n, 120), la: num(s.la) || 0, lo: num(s.lo) || 0, k: /^[ps]{1,2}$/.test(s.k) ? s.k : 'p' };
      }),
      // Skolēnu brīvdienu periodi (YYYY-MM-DD), lai noteiktu šodienas dienas veidu
      meta: { holidays: (D.meta && Array.isArray(D.meta.holidays) ? D.meta.holidays : []).slice(0, 20).filter(function (h) {
        return Array.isArray(h) && /^\\d{4}-\\d{2}-\\d{2}$/.test(h[0]) && /^\\d{4}-\\d{2}-\\d{2}$/.test(h[1]);
      }).map(function (h) { return [h[0], h[1]]; }) }
    };
  }

  function start(D) {
    D = cleanData(D);
""")
s = s.rstrip()
assert s.endswith('})();')
s = s[:-len('})();')] + '  }\n})();\n'

R("""' <a href="' + r.pdf + '" target="_blank" rel="noopener noreferrer" style="color:var(--sig-orange);font-weight:600;text-decoration:none;">' +""",
  """(safeUrl(r.pdf) ? ' <a href="' + esc(safeUrl(r.pdf)) + '" target="_blank" rel="noopener noreferrer" style="color:var(--sig-orange);font-weight:600;text-decoration:none;">' +""")
R("""(r.pdf.indexOf('geo.') >= 0 ? 'Autobusi reāllaikā (geo.sigulda.lv) ↗' : 'Oficiālais saraksts PDF ↗') + '</a>';""",
  """(r.pdf.indexOf('geo.') >= 0 ? 'Autobusi reāllaikā (geo.sigulda.lv) ↗' : 'Oficiālais saraksts PDF ↗') + '</a>' : '');""")
s = s.replace("""data-route="' + r.id + '\"""", """data-route="' + esc(r.id) + '\"""")
s = s.replace("""data-open="' + x.r.id + '|' + x.di + '\"""", """data-open="' + esc(x.r.id) + '|' + x.di + '\"""")
s = s.replace("""data-trip="' + x.i + '\"""", """data-trip="' + (+x.i) + '\"""")

R("""    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18, className: 'sig-tr-tiles', attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'
    }).addTo(map);""",
  """    var tileUrl = /^https:\\/\\/[^\\s"'<>]+$/.test(CFG.tileUrl || '') ? CFG.tileUrl : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    L.tileLayer(tileUrl, { maxZoom: 18, className: 'sig-tr-tiles', attribution: esc(CFG.tileAttribution || '© OpenStreetMap') }).addTo(map);""")

R("""  var WALK_URL = '';""", """  var WALK_URL = /^https:\\/\\/[a-z0-9.-]+(:\\d{2,5})?\\/api\\/v1\\/walk$/i.test(CFG.walkUrl || '') ? CFG.walkUrl : '';""")

# izlases (favorites) atliekas
i = s.index("  var favs = [];"); j = s.index("  var now = new Date();"); s = s[:i] + s[j:]
i = s.index("  function toggleFav(id) {"); j = s.index("  function isMobileLayout()"); s = s[:i] + s[j:]
R("""    var f = e.target.closest('[data-fav]');
    if (f) { e.stopPropagation(); toggleFav(f.getAttribute('data-fav')); return; }
""", "")
R("""nx = nextDeparture(r), sch = isSchoolRoute(r), fav = favs.indexOf(r.id) >= 0;""", """nx = nextDeparture(r), sch = isSchoolRoute(r);""")

# prototipa rāmis
i = s.index("  // ---------- Prototipa rāmis ----------"); j = s.index("  $('sig-tr-mode-count-public')")
s = s[:i] + """  var jump = document.querySelector('[data-sig-tr-jump="school"]');
  if (jump) jump.addEventListener('click', function (e) { e.preventDefault(); setMode('school'); $('sig-tr-sidebar-col').scrollIntoView({ behavior: 'smooth' }); });

""" + s[j:]
R("""  if (window.L) initMap(); else window.addEventListener('load', initMap);""",
  """  if (window.L) initMap(); else $('sig-tr-map').textContent = 'Karti neizdevās ielādēt.';""")

for bad in ['eval(', 'new Function', 'favs', 'document.write', '.innerHTML = location', 'r.pdf + \'"']:
    assert bad not in s, bad
open(OUT, 'w', encoding='utf-8').write(s)
print('ok', len(s))
