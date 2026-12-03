/*!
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
  var TIME_RE = /^([01]\d|2[0-9]):([0-5]\d|--)$/, MASK_RE = /^[1-7]{1,7}$/, DATE_RE = /^\d{8}$/;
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
          shapes: (Array.isArray(d.shapes) ? d.shapes : []).slice(0, 8).filter(function (x) { return typeof x === 'string' && /^[?-~]{2,80000}$/.test(x); }),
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
        return Array.isArray(h) && /^\d{4}-\d{2}-\d{2}$/.test(h[0]) && /^\d{4}-\d{2}-\d{2}$/.test(h[1]);
      }).map(function (h) { return [h[0], h[1]]; }) }
    };
  }

  function start(D) {
    D = cleanData(D);
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var norm = function (s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  var ex = function (t) { return !!t && t.indexOf('-') < 0; };
  var toMin = function (t) { var p = t.split(':'); return +p[0] * 60 + (ex(t) ? +p[1] : 0); };
  var firstT = function (tr) { for (var i = 0; i < tr.t.length; i++) if (ex(tr.t[i])) return tr.t[i]; return '00:00'; };
  var lastT = function (tr) { for (var i = tr.t.length - 1; i >= 0; i--) if (ex(tr.t[i])) return tr.t[i]; return '00:00'; };

  var PUBLIC = D.public, SCHOOL = D.school, ROUTES = PUBLIC.concat(SCHOOL);
  var STOP = {}; D.stops.forEach(function (s) { STOP[s.id] = s; });
  var AREAS = SCHOOL.reduce(function (a, r) { if (a.indexOf(r.area) < 0) a.push(r.area); return a; }, []);
  var CAT_LABEL = { city: 'Pilsēta', parish: 'Pagasti', regional: 'Rīga un reģions' };
  var MASK = { '234': 'Ot, Tr, Ce', '4': 'Ceturtdienās', '1234567': 'Katru dienu', '123456': 'Pr–Se', '12345': 'Pr–Pk', '1234': 'Pr–Ce', '1345': 'Pr, Tr–Pk', '67': 'S, Sv', '6': 'Sestdienās', '7': 'Svētdienās', '2': 'Otrdienās' };
  var COLORS = { public: '#f36613', school: '#1f6f64' };

  function dayLabel(t) {
    if (t.d === 'S') return 'Skolas dienās' + (t.lbl && t.lbl !== 'Pr–Pk' ? ' (' + t.lbl + ')' : '');
    if (t.d === 'H') return 'Skolēnu brīvdienās';
    var l = MASK[t.m] || t.m;
    if (t.from) l += ', no ' + t.from.slice(6, 8) + '.' + t.from.slice(4, 6) + '.';
    return l;
  }
  function dayShort(t) {
    if (t.d === 'S') return t.lbl && t.lbl !== 'Pr–Pk' ? t.lbl : 'Skolas d.';
    if (t.d === 'H') return 'Sk. brīvd.';
    return (MASK[t.m] || t.m) + (t.from ? '*' : '');
  }

  var now = new Date();
  var S = {
    mode: 'public', area: 'all', day: 'all', cat: 'vtu', q: '', from: '', to: '',
    ref: String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0'),
    route: null, dir: 0, trip: -1, view: 'timeline', layer: 'selected',
    live: true, autoEarly: false
  };
  var hhmm = function (d) { return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); };
  // Skolēnu brīvdienu periodi no datiem (meta.holidays: [["2026-12-22","2027-01-03"], ...]); ja nav - tikai darba diena / brīvdiena.
  var HOL = (D.meta && Array.isArray(D.meta.holidays)) ? D.meta.holidays : [];
  function todayType() {
    var d = new Date(), wd = d.getDay();
    if (wd === 0 || wd === 6) return 'weekend';
    var iso = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    return HOL.some(function (h) { return iso >= h[0] && iso <= h[1]; }) ? 'holiday' : 'weekday';
  }
  // Atsauces laiks: "tagad" (seko pulkstenim) vai lietotāja izvēlēts laiks (nemainās automātiski).
  // Laiks "tagad" attiecas tikai uz konkrētu dienas veidu: pagājušie reisi tiek pelēkoti un "nākamie" izcelti
  // tikai tad, ja izvēlēts dienas veids (nevis "Visas dienas") un laiks nav automātiskais 05:00 citai dienai.
  function marks() { return S.day !== 'all' && !S.autoEarly; }
  function setRef(t, live, early) {
    S.ref = t; S.live = !!live; S.autoEarly = !!early; S.trip = -1;
    var inp = $('sig-tr-time'); if (inp && inp.value !== t) inp.value = t;
    var nb = $('sig-tr-now'); if (nb) nb.classList.toggle('is-active', S.live);
  }

  function dayOk(t) {
    if (S.day === 'weekday') return t.d !== 'H' && /[1-5]/.test(t.m);
    if (S.day === 'weekend') return /[67]/.test(t.m);
    if (S.day === 'holiday') return t.d !== 'S' && /[1-5]/.test(t.m);
    return true;
  }
  function abOnDir(dir) {
    if (!S.from || !S.to) return null;
    var a = dir.stops.indexOf(S.from);
    if (a < 0) return null;
    var b = dir.stops.indexOf(S.to, a + 1);
    return b < 0 ? null : [a, b];
  }
  function isSchoolRoute(r) { return r.kind === 'school' || r.dirs.every(function (d) { return d.trips.every(function (t) { return t.d !== 'X'; }); }); }
  function commonMatch(r) {
    if (!r.dirs.some(function (d) { return d.trips.some(dayOk); })) return false;
    if (S.q) {
      var hay = norm(r.num + ' ' + r.name + ' ' + (r.area || '') + ' ' + (r.school || '') + ' ' + r.dirs.map(function (d) { return d.stops.join(' '); }).join(' '));
      if (hay.indexOf(norm(S.q)) < 0) return false;
    }
    if (S.from && S.to) { if (!r.dirs.some(abOnDir)) return false; }
    else if (S.from || S.to) {
      var st = S.from || S.to;
      if (!r.dirs.some(function (d) { return d.stops.indexOf(st) >= 0; })) return false;
    }
    return true;
  }
  function routeMatches(r) {
    if (r.kind !== S.mode) return false;
    if (S.mode === 'school') return (S.area === 'all' || r.area === S.area) && commonMatch(r);
    if (['city', 'parish', 'regional'].indexOf(S.cat) >= 0 && r.cat !== S.cat) return false;
    if (S.cat === 'school' && !r.dirs.some(function (d) { return d.trips.some(function (t) { return t.d === 'S'; }); })) return false;
    return commonMatch(r);
  }
  function nextDeparture(r) {
    var ref = toMin(S.ref), best = null;
    r.dirs.forEach(function (d) {
      var ab = abOnDir(d);
      if (S.from && S.to && !ab) return;
      d.trips.forEach(function (t) {
        if (!dayOk(t)) return;
        var tt = ab ? t.t[ab[0]] : firstT(t);
        if (!ex(tt)) return;
        var m = toMin(tt);
        if (m >= ref && (!best || m < best.m)) best = { m: m, t: tt };
      });
    });
    return best;
  }
  function byId(id) { return ROUTES.filter(function (r) { return r.id === id; })[0]; }
  function curRoute() { return byId(S.route); }

  // ---------- Pieturu izvēlnes ----------
  function fillStops() {
    var set = {};
    ROUTES.forEach(function (r) { if (r.kind !== S.mode) return; r.dirs.forEach(function (d) { d.stops.forEach(function (s) { set[s] = 1; }); }); });
    var opts = Object.keys(set).sort(function (a, b) { return a.localeCompare(b, 'lv'); })
      .map(function (n) { return '<option value="' + esc(n) + '">' + esc(n) + '</option>'; }).join('');
    $('sig-tr-from').innerHTML = '<option value="">Izvēlieties pieturu</option>' + opts;
    $('sig-tr-to').innerHTML = '<option value="">Izvēlieties pieturu</option>' + opts;
    $('sig-tr-from').value = S.from; $('sig-tr-to').value = S.to;
  }

  // ---------- Maršrutu saraksts ----------
  function renderList() {
    var list = ROUTES.filter(routeMatches);
    $('sig-tr-route-count').textContent = list.length + (list.length === 1 ? ' maršruts' : ' maršruti');
    if (!list.length) {
      $('sig-tr-route-list').innerHTML = '<div style="padding:14px;font-size:13px;color:var(--sig-muted);">Neviens maršruts neatbilst filtriem.</div>';
      return list;
    }
    $('sig-tr-route-list').innerHTML = list.map(function (r) {
      var nx = nextDeparture(r), sch = isSchoolRoute(r);
      var badge = r.kind === 'school' ? esc(r.area) : (sch ? 'Skolas reisi' : CAT_LABEL[r.cat]);
      var sub = r.kind === 'school' && r.school ? '<div style="font-size:12px;color:var(--sig-muted);margin:-2px 0 7px;">Skola: ' + esc(r.school) + '</div>' : '';
      var tag = nx
        ? '<span class="sig-tr-next-tag is-live">● ' + nx.t + (S.from && S.to ? ' no ' + esc(S.from) : '') + '</span>'
        : '<span class="sig-tr-next-tag is-muted">Pēc ' + S.ref + ' vairs nav reisu</span>';
      return '<div class="sig-tr-route-card' + (sch ? ' is-school' : '') + (S.route === r.id ? ' is-selected' : '') + '" data-route="' + esc(r.id) + '" role="button" tabindex="0">' +
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">' +
        '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;"><span class="sig-tr-num' + (sch ? ' is-school' : '') + '">' + esc(r.num) + '</span>' +
        '<span class="sig-tr-day-badge">' + badge + '</span></div>' +
        '</div>' +
        '<div style="font-size:13.5px;font-weight:700;margin:6px 0 6px;line-height:1.35;">' + esc(r.name) + '</div>' + sub + tag + '</div>';
    }).join('');
    return list;
  }

  // ---------- Kustības saraksta panelis ----------
  function visibleTrips(dir) { return dir.trips.map(function (t, i) { return { t: t, i: i }; }).filter(function (x) { return dayOk(x.t); }); }

  function renderPanel() {
    var r = curRoute();
    if (!r) return;
    var sch = isSchoolRoute(r);
    var num = $('sig-tr-active-num');
    num.textContent = r.kind === 'school' ? r.area + (r.num !== '–' ? ' Nr. ' + r.num : '') : 'Nr. ' + r.num;
    num.style.background = num.style.borderColor = sch ? 'var(--sig-school)' : 'var(--sig-orange)';
    $('sig-tr-active-carrier').textContent = r.kind === 'school' ? 'Pašvaldības skolēnu autobuss' + (r.school ? ' · ' + r.school : '') : 'SIA “VTU Valmiera” · ' + r.src;
    $('sig-tr-active-title').textContent = r.name;
    $('sig-tr-active-desc').innerHTML = esc(r.note) + (safeUrl(r.pdf) ? ' <a href="' + esc(safeUrl(r.pdf)) + '" target="_blank" rel="noopener noreferrer" style="color:var(--sig-orange);font-weight:600;text-decoration:none;">' +
      (r.pdf.indexOf('geo.') >= 0 ? 'Autobusi reāllaikā (geo.sigulda.lv) ↗' : 'Oficiālais saraksts PDF ↗') + '</a>' : '');

    var partial = r.dirs.some(function (d) { return d.trips.some(function (t) { return t.p; }); });
    var notice = $('sig-tr-route-notice');
    if (partial) {
      notice.style.display = 'block'; notice.className = 'sig-tr-notice is-amber';
      notice.innerHTML = '<strong>Aptuveni laiki:</strong> daļai pieturu avotā norādīta tikai stunda (piem., 15:--) vai laiks nav norādīts. Pie mājām autobuss brauc pēc vajadzības, tāpēc precīzs laiks var atšķirties.';
    } else notice.style.display = 'none';

    if (S.dir >= r.dirs.length) S.dir = 0;
    $('sig-tr-dir-tabs').innerHTML = r.dirs.length < 2 ? '' : r.dirs.map(function (d, i) {
      return '<button type="button" class="sig-tr-dir-btn' + (i === S.dir ? ' is-active' : '') + '" data-dir="' + i + '">' +
        '<span style="color:var(--sig-orange);">' + (d.stops[0] === d.stops[d.stops.length - 1] ? '↺' : '→') + '</span>' +
        '<span>' + esc(d.name) + '<br><span style="font-weight:500;color:var(--sig-muted);font-size:11.5px;">' + d.trips.length + (d.trips.length === 1 ? ' reiss' : ' reisi') + ' · ' + d.stops.length + ' pieturas</span></span></button>';
    }).join('');

    var dir = r.dirs[S.dir], vt = visibleTrips(dir), ab = abOnDir(dir);
    var pill = $('sig-tr-ab-pill');
    if (ab) { pill.style.display = 'inline-block'; pill.textContent = S.from + ' → ' + S.to; } else pill.style.display = 'none';

    if (!vt.length) {
      $('sig-tr-chips').innerHTML = '<div style="font-size:13px;color:var(--sig-muted);">Izvēlētajā dienu režīmā šajā virzienā reisu nav.</div>';
      $('sig-tr-trip-meta').innerHTML = ''; $('sig-tr-timeline-rows').innerHTML = '';
      renderMatrix(dir, vt, ab); drawMap(); return;
    }
    var refM = toMin(S.ref);
    if (!vt.some(function (x) { return x.i === S.trip; })) {
      var nx = marks() ? vt.filter(function (x) { var tt = ab ? x.t.t[ab[0]] : firstT(x.t); return tt && toMin(tt) >= refM; })[0] : null;
      S.trip = (nx || vt[0]).i;
    }
    $('sig-tr-chips').innerHTML = vt.map(function (x) {
      var tt = ab ? x.t.t[ab[0]] : firstT(x.t);
      var past = marks() && tt && toMin(tt) < refM;
      return '<button type="button" class="sig-tr-chip' + (x.i === S.trip ? ' is-selected' : '') + (past && x.i !== S.trip ? ' is-dim' : '') + '" data-trip="' + (+x.i) + '">' +
        '<div class="sig-tr-chip-time">' + (tt || '—') + '</div><div class="sig-tr-chip-sub">' + esc(dayShort(x.t)) + '</div></button>';
    }).join('');

    var trip = dir.trips[S.trip], first = firstT(trip), last = lastT(trip);
    var lastAny = trip.t.filter(Boolean).slice(-1)[0] || last;
    var abTxt = ab && ex(trip.t[ab[0]]) && ex(trip.t[ab[1]]) ? ' · Posmā: <strong>' + trip.t[ab[0]] + '–' + trip.t[ab[1]] + '</strong> (' + (toMin(trip.t[ab[1]]) - toMin(trip.t[ab[0]])) + ' min)' : '';
    $('sig-tr-trip-meta').innerHTML = '<span><strong>' + esc(dayLabel(trip)) + '</strong> · ' + first + '–' + lastAny + (lastAny === last && toMin(last) > toMin(first) ? ' (' + (toMin(last) - toMin(first)) + ' min)' : '') + abTxt + '</span>' +
      '<span>Avots: ' + esc(r.src) + '</span>';

    var hasGap = false;
    $('sig-tr-timeline-rows').innerHTML = dir.stops.map(function (s, i) {
      var t = trip.t[i];
      if (!t) hasGap = true;
      var cls = 'sig-tr-stop-row';
      if (i === 0 || i === dir.stops.length - 1) cls += ' is-terminal';
      if (sch) cls += ' is-school';
      if (ab) { if (i === ab[0] || i === ab[1]) cls += ' is-ab-end'; else if (i > ab[0] && i < ab[1]) cls += ' is-ab-mid'; }
      if (!t && !trip.p) cls += ' is-skipped';
      var onMap = dir.coords[i] ? '<button type="button" class="sig-tr-maplink" data-map-stop="' + i + '">Kartē ›</button>' : '';
      return '<div class="' + cls + '" data-stop="' + esc(s) + '" title="Klikšķiniet, lai izvēlētos kā sākuma vai galapunktu">' +
        '<span class="sig-tr-stop-time"' + (t && !ex(t) ? ' style="color:var(--sig-muted);"' : '') + '>' + (t || (trip.p ? '··' : '—')) + '</span>' +
        '<span class="sig-tr-rail"><span class="sig-tr-rail-line"></span><span class="sig-tr-rail-dot"></span></span>' +
        '<span style="font-size:13.5px;font-weight:' + (i === 0 || i === dir.stops.length - 1 ? 700 : 500) + ';">' + esc(s) +
        (s === S.from ? ' <span class="sig-tr-ab-tag">No</span>' : s === S.to ? ' <span class="sig-tr-ab-tag">Uz</span>' : '') + '</span>' + onMap + '</div>';
    }).join('') + (hasGap ? '<div style="font-size:11.5px;color:var(--sig-muted);margin-top:6px;">' + (trip.p ? '·· laiks avotā nav norādīts · 15:-- aptuvens laiks (tikai stunda)' : '— šis reiss pieturā neapstājas') + '</div>' : '');

    renderMatrix(dir, vt, ab);
    drawMap();
  }

  function renderMatrix(dir, vt, ab) {
    if (!vt.length) { $('sig-tr-matrix-container').innerHTML = ''; return; }
    var head = '<tr><th>Pietura</th>' + vt.map(function (x) {
      return '<th data-trip="' + (+x.i) + '" style="cursor:pointer;' + (x.i === S.trip ? 'color:var(--sig-orange);' : '') + '">' + firstT(x.t) +
        '<div style="font-size:10.5px;font-weight:600;color:var(--sig-muted);">' + esc(dayShort(x.t)) + '</div></th>';
    }).join('') + '</tr>';
    var body = dir.stops.map(function (s, i) {
      var hl = ab && (i === ab[0] || i === ab[1]) ? ' style="background:var(--sig-orange-soft);font-weight:700;"' : '';
      return '<tr data-stop="' + esc(s) + '"><td' + hl + '>' + esc(s) + '</td>' + vt.map(function (x) {
        var t = x.t.t[i];
        return '<td style="' + (x.i === S.trip ? 'font-weight:700;' : '') + (ex(t) ? '' : 'color:#a89a8f;') + '">' + (t || (x.t.p ? '··' : '—')) + '</td>';
      }).join('') + '</tr>';
    }).join('');
    $('sig-tr-matrix-container').innerHTML = '<table class="sig-tr-matrix"><thead>' + head + '</thead><tbody>' + body + '</tbody></table>';
  }

  function renderAB() {
    var box = $('sig-tr-ab-summary');
    if (!(S.from && S.to)) { box.classList.remove('is-visible'); return; }
    var hits = [];
    ROUTES.forEach(function (r) {
      if (r.kind !== S.mode) return;
      r.dirs.forEach(function (d) {
        var ab = abOnDir(d); if (!ab) return;
        d.trips.forEach(function (t) {
          if (!dayOk(t) || !ex(t.t[ab[0]]) || !t.t[ab[1]]) return;
          if (toMin(t.t[ab[0]]) >= toMin(S.ref)) hits.push({ r: r, a: t.t[ab[0]], b: t.t[ab[1]] });
        });
      });
    });
    hits.sort(function (x, y) { return toMin(x.a) - toMin(y.a); });
    box.classList.add('is-visible');
    $('sig-tr-ab-text').innerHTML = '<strong>' + esc(S.from) + ' → ' + esc(S.to) + '</strong> · ' + (hits.length
      ? 'tuvākie reisi pēc ' + S.ref + ': ' + hits.slice(0, 3).map(function (h) { return '<strong>' + h.a + '</strong>–' + h.b + ' (Nr. ' + esc(h.r.num) + ')'; }).join(', ')
      : 'pēc ' + S.ref + ' šajā režīmā tiešu reisu nav.');
  }

  function renderContext() {
    var dl = { all: 'Visas dienas', weekday: 'Darba dienas', weekend: 'Brīvdienas', holiday: 'Skolēnu brīvdienas' }[S.day];
    $('sig-tr-context-label').textContent = dl + ' · ' + (S.day === 'all' ? 'visi reisi' : S.autoEarly ? 'visi dienas reisi' : (S.live ? 'tagad, plkst. ' : 'no plkst. ') + S.ref);
    $('sig-tr-holiday-alert').classList.toggle('is-visible', S.day === 'holiday');
    $('sig-tr-clear-search').classList.toggle('is-visible', !!S.q);
  }

  function render() {
    renderContext();
    var list = renderList();
    if (list.length && !list.some(function (r) { return r.id === S.route; })) { S.route = list[0].id; S.dir = 0; S.trip = -1; renderList(); }
    if (S.from && S.to) {
      var r = curRoute();
      if (r && !abOnDir(r.dirs[S.dir] || r.dirs[0])) { var di = r.dirs.findIndex(abOnDir); if (di >= 0) { S.dir = di; S.trip = -1; } }
    }
    renderPanel();
    renderAB();
  }

  // ---------- Karte ----------
  var map = null, netLayer, routeLayer, markers = {};
  function initMap() {
    if (!window.L) { $('sig-tr-map').innerHTML = '<div class="sig-tr-map-fallback">Karti neizdevās ielādēt.</div>'; return; }
    map = L.map('sig-tr-map', { scrollWheelZoom: false, zoomControl: true, attributionControl: true }).setView([57.153, 24.855], 11);
    var tileUrl = /^https:\/\/[^\s"'<>]+$/.test(CFG.tileUrl || '') ? CFG.tileUrl : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    L.tileLayer(tileUrl, { maxZoom: 18, className: 'sig-tr-tiles', attribution: esc(CFG.tileAttribution || '© OpenStreetMap') }).addTo(map);
    netLayer = L.layerGroup().addTo(map);
    routeLayer = L.layerGroup().addTo(map);
    // Kad lietotājs sāk tuvināt vai pārvietot karti, instrukcija saraujas vienā rindā, lai neaizsedz karti.
    map.on('zoomstart movestart', function () { var g = $('sig-tr-pick-guide'); if (g && picking && g.dataset.ready) g.classList.add('is-compact'); });
    map.on('click', function (e) {
      if (!picking) return;
      stopPick();
      showNear([e.latlng.lat, e.latlng.lng], 0, 'map');
    });
    map.on('popupopen', function (e) {
      var el = e.popup.getElement(); if (!el) return;
      el.querySelectorAll('[data-open]').forEach(function (b) {
        b.addEventListener('click', function () { var p = b.getAttribute('data-open').split('|'); openRoute(p[0], +p[1]); map.closePopup(); });
      });
    });
    drawMap(true);
  }

  function stopRoutes(sid) {
    var out = [];
    ROUTES.forEach(function (r) {
      r.dirs.forEach(function (d, di) {
        if (!d.sid) return;
        var idx = []; d.sid.forEach(function (x, i) { if (x === sid) idx.push(i); });
        if (!idx.length) return;
        var times = [], arr = [];
        d.trips.forEach(function (t) {
          if (!dayOk(t)) return;
          idx.forEach(function (i) { if (!ex(t.t[i])) return; if (i < d.stops.length - 1) times.push(t.t[i]); else arr.push(t.t[i]); });
        });
        times.sort(); arr.sort();
        out.push({ r: r, di: di, d: d, times: times, arr: arr, end: !times.length && arr.length > 0 });
      });
    });
    return out;
  }

  // Laiki pieturas logā: šodienas režīmā agrākie pelēki, nākamie 3 treknrakstā; citām dienām - visi laiki.
  function popupTimes(x, ref) {
    var list = x.end ? x.arr : x.times, pre = x.end ? 'Galapunkts · pienāk: ' : '';
    if (!list.length) return 'Izvēlētajās dienās nekursē';
    var cap = function (a) { return a.length > 12 ? a.slice(0, 12).join(', ') + ' …' : a.join(', '); };
    if (!marks()) return pre + (x.end ? '' : 'Laiki: ') + cap(list);
    var past = list.filter(function (t) { return toMin(t) < ref; }), fut = list.filter(function (t) { return toMin(t) >= ref; });
    var out = past.length ? '<span class="sig-tr-pop-past">Agrāk: ' + cap(past.slice(-4)) + '</span><br>' : '';
    if (!fut.length) return out + pre + 'Pēc ' + S.ref + ' vairs nav';
    return out + pre + (x.end ? '' : 'Nākamie: ') + '<strong>' + fut.slice(0, 3).join(', ') + '</strong>' + (fut.length > 3 ? ', ' + cap(fut.slice(3)) : '');
  }
  function popupHtml(sid) {
    var st = STOP[sid], rows = stopRoutes(sid), ref = toMin(S.ref);
    var html = '<div class="sig-tr-pop"><div class="sig-tr-pop-title">' + esc(st.n) + '</div>';
    ['public', 'school'].forEach(function (k) {
      var g = rows.filter(function (x) { return x.r.kind === k; });
      if (!g.length) return;
      html += '<div class="sig-tr-pop-group">' + (k === 'public' ? 'Sabiedriskais transports' : 'Skolēnu autobusi') + '</div>';
      g.forEach(function (x) {
        var line = popupTimes(x, ref);
        var label = x.r.kind === 'school' ? x.r.area + ' ' + (x.r.num !== '–' ? x.r.num : '') : x.r.num;
        html += '<div class="sig-tr-pop-row"><span class="sig-tr-num' + (k === 'school' ? ' is-school' : '') + '">' + esc(label) + '</span>' +
          '<span class="sig-tr-pop-dir">' + esc(x.d.name) + '<br><span class="sig-tr-pop-times">' +
          line + '</span></span>' +
          '<button type="button" class="sig-tr-popup-btn" data-open="' + esc(x.r.id) + '|' + x.di + '">Atvērt</button></div>';
      });
    });
    return html + '</div>';
  }

  function stopMarker(sid, latlng, opts) {
    var m = L.circleMarker(latlng, opts);
    m.bindPopup(function () { return popupHtml(sid); }, { maxWidth: 300, minWidth: 240, autoPanPadding: [20, 20] });
    m.bindTooltip(esc(STOP[sid].n), { direction: 'top', offset: [0, -6] });
    markers[sid] = m;
    return m;
  }

  // Google polyline (1e5) dekodēšana; ceļu līnijas no GTFS shapes vai maršrutēšanas
  var polyCache = {};
  function decodePoly(str) {
    if (polyCache[str]) return polyCache[str];
    var pts = [], i = 0, la = 0, lo = 0;
    while (i < str.length) {
      for (var k = 0; k < 2; k++) {
        var sh = 0, r = 0, b;
        do { b = str.charCodeAt(i++) - 63; r |= (b & 31) << sh; sh += 5; } while (b >= 32 && i < str.length);
        var v = (r & 1) ? ~(r >> 1) : (r >> 1);
        if (k === 0) la += v; else lo += v;
      }
      pts.push([la / 1e5, lo / 1e5]);
    }
    return (polyCache[str] = pts);
  }
  function dirLines(d) {
    if (d.shapes && d.shapes.length) return d.shapes.map(decodePoly);
    var pts = d.coords.filter(Boolean);
    return pts.length > 1 ? [pts] : [];
  }
  function drawMap(fit) {
    if (!map) return;
    netLayer.clearLayers(); routeLayer.clearLayers(); markers = {};
    var color = COLORS[S.mode];
    if (S.layer === 'all') {
      ROUTES.forEach(function (r) {
        if (r.kind !== S.mode || !routeMatches(r)) return;
        r.dirs.forEach(function (d) {
          dirLines(d).forEach(function (pts) { L.polyline(pts, { color: color, weight: 2.5, opacity: 0.35 }).addTo(netLayer); });
        });
      });
      var seen = {};
      ROUTES.forEach(function (r) {
        if (r.kind !== S.mode || !routeMatches(r)) return;
        r.dirs.forEach(function (d) { d.sid.forEach(function (sid) { if (sid == null || seen[sid]) return; seen[sid] = 1;
          var st = STOP[sid]; stopMarker(sid, [st.la, st.lo], { radius: 5, color: color, weight: 2.5, fillColor: '#fff', fillOpacity: 1 }).addTo(netLayer); }); });
      });
    }
    var r = curRoute();
    if (r) {
      var d = r.dirs[S.dir] || r.dirs[0], rc = COLORS[r.kind];
      var pts = d.coords.filter(Boolean), lines = dirLines(d);
      lines.forEach(function (l) { L.polyline(l, { color: '#ffffff', weight: 8, opacity: 0.9 }).addTo(routeLayer); });
      lines.forEach(function (l) { L.polyline(l, { color: rc, weight: 4.5, opacity: 0.95 }).addTo(routeLayer); });
      var trip = d.trips[S.trip] || d.trips[0];
      d.sid.forEach(function (sid, i) {
        if (sid == null || !d.coords[i]) return;
        var term = i === 0 || i === d.sid.length - 1, skipped = trip && !trip.t[i] && !trip.p;
        stopMarker(sid, d.coords[i], { radius: term ? 8 : 6, color: rc, weight: 3, fillColor: term ? rc : '#fff', fillOpacity: skipped ? 0.4 : 1, opacity: skipped ? 0.5 : 1 }).addTo(routeLayer);
      });
      if (fit !== false && S.layer === 'selected' && pts.length) fitRoute();
    }
    if (S.layer === 'all' && fit) {
      var b = []; netLayer.eachLayer(function (l) { if (l.getLatLng) b.push(l.getLatLng()); });
      if (b.length) map.fitBounds(L.latLngBounds(b), { padding: [24, 24] });
    }
    $('sig-tr-map-caption').textContent = r ? (S.layer === 'all' ? 'Visu ' + (S.mode === 'school' ? 'skolēnu autobusu' : 'sabiedriskā transporta') + ' maršrutu tīkls · izcelts: ' : 'Maršruts: ') +
      (r.kind === 'school' ? r.area + ' ' + r.num : 'Nr. ' + r.num) + ' · ' + (r.dirs[S.dir] || r.dirs[0]).name : '';
  }
  function fitRoute(animate) {
    var r = curRoute(); if (!map || !r) return;
    var pts = (r.dirs[S.dir] || r.dirs[0]).coords.filter(Boolean);
    if (!pts.length) return;
    var b = L.latLngBounds(pts);
    if (animate) {
      if (map.getBounds().contains(b) && map.getZoom() >= map.getBoundsZoom(b, false, L.point(56, 56)) - 1) { toast('Maršruts jau ir redzams viss'); return; }
      map.flyToBounds(b, { padding: [28, 28], maxZoom: 15, duration: 0.7 });
    } else map.fitBounds(b, { padding: [28, 28], maxZoom: 15 });
  }
  function focusStop(i) {
    var r = curRoute(); if (!map || !r) return;
    var d = r.dirs[S.dir], sid = d.sid[i];
    if (isMobileLayout()) setMob('map');
    $('sig-tr-map-panel').scrollIntoView({ behavior: 'smooth', block: 'center' });
    setTimeout(function () {
      map.invalidateSize();
      map.setView(d.coords[i], 15);
      if (markers[sid]) markers[sid].openPopup();
    }, 350);
  }
  function openRoute(id, di) {
    var r = byId(id); if (!r) return;
    if (r.kind !== S.mode) setMode(r.kind, true);
    if (!routeMatches(r)) { S.q = ''; $('sig-tr-search').value = ''; S.area = 'all'; S.cat = 'vtu'; syncPills(); }
    S.route = id; S.dir = di || 0; S.trip = -1;
    render();
    if (isMobileLayout()) setMob('schedule');
    $('sig-tr-schedule-panel').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ---------- Notikumi ----------
  var toastT;
  function toast(msg) {
    var t = $('sig-tr-toast'); t.textContent = msg; t.classList.add('is-visible');
    clearTimeout(toastT); toastT = setTimeout(function () { t.classList.remove('is-visible'); }, 2400);
  }
  function isMobileLayout() { return window.matchMedia('(max-width: 960px)').matches || !!document.querySelector('.is-mobile-frame'); }

  $('sig-tr-route-list').addEventListener('click', function (e) {
    var c = e.target.closest('[data-route]');
    if (c) {
      S.route = c.getAttribute('data-route'); S.dir = 0; S.trip = -1; render();
      if (isMobileLayout()) $('sig-tr-schedule-panel').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
  $('sig-tr-route-list').addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('[data-route]')) e.target.click(); });
  $('sig-tr-dir-tabs').addEventListener('click', function (e) { var b = e.target.closest('[data-dir]'); if (!b) return; S.dir = +b.getAttribute('data-dir'); S.trip = -1; renderPanel(); });
  function pickTrip(e) { var b = e.target.closest('[data-trip]'); if (!b) return; S.trip = +b.getAttribute('data-trip'); renderPanel(); }
  $('sig-tr-chips').addEventListener('click', pickTrip);
  $('sig-tr-matrix-container').addEventListener('click', function (e) {
    if (e.target.closest('th[data-trip]')) return pickTrip(e);
    var row = e.target.closest('tr[data-stop]'); if (row) pickStop(row.getAttribute('data-stop'));
  });
  function pickStop(s) {
    if (!S.from || (S.from && S.to)) { S.from = s; S.to = ''; toast('Sākuma pietura: ' + s); }
    else if (s !== S.from) { S.to = s; toast('Galapunkts: ' + s); }
    $('sig-tr-from').value = S.from; $('sig-tr-to').value = S.to; S.trip = -1; render();
  }
  $('sig-tr-timeline-rows').addEventListener('click', function (e) {
    var m = e.target.closest('[data-map-stop]'); if (m) { e.stopPropagation(); focusStop(+m.getAttribute('data-map-stop')); return; }
    var r = e.target.closest('[data-stop]'); if (r) pickStop(r.getAttribute('data-stop'));
  });

  $('sig-tr-from').addEventListener('change', function () { S.from = this.value; S.trip = -1; render(); });
  $('sig-tr-to').addEventListener('change', function () { S.to = this.value; S.trip = -1; render(); });
  $('sig-tr-swap').addEventListener('click', function () { var t = S.from; S.from = S.to; S.to = t; $('sig-tr-from').value = S.from; $('sig-tr-to').value = S.to; S.trip = -1; render(); });
  function clearAB() { S.from = S.to = ''; $('sig-tr-from').value = ''; $('sig-tr-to').value = ''; S.trip = -1; render(); }
  $('sig-tr-ab-clear').addEventListener('click', clearAB);
  function syncPills() {
    root.querySelectorAll('.sig-tr-day-pill').forEach(function (b) { b.classList.toggle('is-active', b.dataset.day === S.day); });
    root.querySelectorAll('#sig-tr-cat-bar .sig-tr-cat-pill').forEach(function (b) { b.classList.toggle('is-active', b.dataset.cat === S.cat); });
    renderAreas();
  }
  $('sig-tr-reset').addEventListener('click', function () { S.q = ''; $('sig-tr-search').value = ''; S.day = todayType(); setRef(hhmm(new Date()), true); S.cat = 'vtu'; S.area = 'all'; syncPills(); clearAB(); drawMap(true); });
  $('sig-tr-search').addEventListener('input', function () { S.q = this.value.trim(); render(); });
  $('sig-tr-clear-search').addEventListener('click', function () { S.q = ''; $('sig-tr-search').value = ''; render(); });

  root.querySelectorAll('.sig-tr-day-pill').forEach(function (b) {
    b.addEventListener('click', function () {
      S.day = b.dataset.day; S.trip = -1;
      // Ja izvēlēts dienas veids, kas nav šodiena, laiku neņem no pulksteņa, bet rāda no dienas sākuma.
      var other = S.day !== 'all' && S.day !== todayType();
      if (other && S.live) setRef('05:00', false, true);
      else if (!other && S.autoEarly) setRef(hhmm(new Date()), true);
      syncPills(); render();
    });
  });
  root.querySelectorAll('#sig-tr-cat-bar .sig-tr-cat-pill').forEach(function (b) {
    b.addEventListener('click', function () { S.cat = b.dataset.cat; syncPills(); render(); });
  });
  var timeInp = $('sig-tr-time');
  if (timeInp) {
    timeInp.value = S.ref;
    timeInp.addEventListener('change', function () { if (/^([01]\d|2[0-3]):[0-5]\d$/.test(this.value)) { setRef(this.value, false); render(); } });
  }
  var nowBtn = $('sig-tr-now');
  if (nowBtn) nowBtn.addEventListener('click', function () { setRef(hhmm(new Date()), true); render(); });
  root.querySelectorAll('.sig-tr-seg-btn[data-view]').forEach(function (b) {
    b.addEventListener('click', function () {
      S.view = b.dataset.view;
      root.querySelectorAll('.sig-tr-seg-btn[data-view]').forEach(function (x) { x.classList.toggle('is-active', x === b); });
      $('sig-tr-timeline-block').style.display = S.view === 'timeline' ? '' : 'none';
      $('sig-tr-matrix-block').style.display = S.view === 'matrix' ? '' : 'none';
    });
  });
  root.querySelectorAll('.sig-tr-seg-btn[data-layer]').forEach(function (b) {
    b.addEventListener('click', function () {
      S.layer = b.dataset.layer;
      root.querySelectorAll('.sig-tr-seg-btn[data-layer]').forEach(function (x) { x.classList.toggle('is-active', x === b); });
      drawMap(true);
    });
  });
  
  // ---------- Mana atrašanās vieta: tuvākās pieturas (koordinātas paliek pārlūkā, uz serveri netiek sūtītas) ----------
  var meLayer = null;
  function distM(a, b) {
    var k = Math.cos((a[0] + b[0]) / 2 * Math.PI / 180);
    return Math.sqrt(Math.pow((a[0] - b[0]) * 111320, 2) + Math.pow((a[1] - b[1]) * 111320 * k, 2));
  }
  function nextAt(sid) {
    var ref = toMin(S.ref), out = [];
    stopRoutes(sid).forEach(function (x) {
      var t = x.times.filter(function (v) { return !marks() || toMin(v) >= ref; })[0];
      if (t) out.push({ t: t, r: x.r, di: x.di });
    });
    return out.sort(function (a, b) { return toMin(a.t) - toMin(b.t); }).slice(0, 3);
  }
  function locate() {
    var btn = $('sig-tr-locate'), box = $('sig-tr-near');
    if (!navigator.geolocation) { locFallback('Šī pārlūkprogramma nenosaka atrašanās vietu.'); return; }
    btn.disabled = true; btn.setAttribute('aria-busy', 'true');
    navigator.geolocation.getCurrentPosition(function (p) {
      btn.disabled = false; btn.removeAttribute('aria-busy');
      showNear([p.coords.latitude, p.coords.longitude], Math.min(p.coords.accuracy || 0, 2000), 'gps');
    }, function (err) {
      btn.disabled = false; btn.removeAttribute('aria-busy');
      locFallback(err && err.code === 1 ? 'Pārlūks neļauj noteikt atrašanās vietu.' : 'Atrašanās vietu neizdevās noteikt.');
    }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
  }
  // Ja ģeolokācija liegta vai nav pieejama: norādīt vietu kartē vai izvēlēties pieturu sarakstā.
  var picking = false;
  function locFallback(msg) {
    var box = $('sig-tr-near');
    box.innerHTML = '<div class="sig-tr-near-head"><strong>' + esc(msg) + '</strong><button type="button" class="sig-tr-near-close" data-near-close aria-label="Aizvērt">×</button></div>' +
      '<p class="sig-tr-near-note" style="margin:0 0 10px;">Norādiet, kur atrodaties, un parādīsim tuvākās pieturas:</p>' +
      '<div class="sig-tr-near-act"><button type="button" class="sig-tr-btn-outline" data-near-pick>Norādīt vietu kartē</button><button type="button" class="sig-tr-btn-outline" data-near-list>Izvēlēties pieturu sarakstā</button></div>' +
      '<p class="sig-tr-near-note">Lai atļautu automātisku noteikšanu: pārlūka iestatījumos atļaujiet šai vietnei piekļuvi atrašanās vietai (iPhone: Iestatījumi → Privātums → Atrašanās vietas pakalpojumi → Safari vietnes).</p>';
    box.hidden = false;
  }
  // Norādīšana kartē: virs kartes instrukcija ar soļiem un "Atcelt".
  function pickGuide(show) {
    var box = root.querySelector('.sig-tr-map-box'), g = $('sig-tr-pick-guide');
    if (box) box.classList.toggle('is-picking-box', !!show);
    if (!show) { if (g) g.remove(); return; }
    if (g || !box) return;
    g = document.createElement('div');
    g.id = 'sig-tr-pick-guide'; g.className = 'sig-tr-pick-guide'; g.setAttribute('role', 'status');
    g.innerHTML = '<div class="sig-tr-pick-title">Norādiet, kur atrodaties</div>' +
      '<ol class="sig-tr-pick-steps">' +
      '<li>Pietuviniet karti savai apkaimei: ar <strong>+</strong> pogu vai ar diviem pirkstiem.</li>' +
      '<li>Pieskarieties kartē vietai, kur esat (mājām, ielai vai krustojumam).</li>' +
      '<li>Zem kartes parādīsies tuvākās pieturas un nākamie reisi.</li></ol>' +
      '<div class="sig-tr-pick-short">Pieskarieties vietai, kur esat</div>' +
      '<button type="button" class="sig-tr-pick-cancel" data-pick-cancel>Atcelt</button>';
    box.style.position = 'relative';
    box.appendChild(g);
    g.querySelector('[data-pick-cancel]').addEventListener('click', stopPick);
  }
  function stopPick() {
    picking = false;
    $('sig-tr-map').classList.remove('is-picking');
    pickGuide(false);
  }
  function startPick() {
    if (!map) return;
    picking = true;
    if (isMobileLayout()) setMob('map');
    $('sig-tr-map').classList.add('is-picking');
    $('sig-tr-near').hidden = true;
    map.closePopup();
    pickGuide(true);
    if (meLayer) { meLayer.remove(); meLayer = null; }
    if (walkLayer) { walkLayer.remove(); walkLayer = null; }
    map.setView([57.153, 24.855], 12);
    map.getContainer().scrollIntoView({ behavior: 'smooth', block: 'center' });
    setTimeout(function () { var g = $('sig-tr-pick-guide'); if (g) g.dataset.ready = '1'; }, 800);
  }
  document.addEventListener('keydown', function (e) { if (picking && e.key === 'Escape') stopPick(); });
  // Ceļš kājām līdz pieturai: zila raustīta līnija (taisnē). Ceļu tīkla maršrutam vajadzīgs kājāmgājēju
  // maršrutēšanas serviss (sk. README) - tad šeit tiek zīmēta tā atgrieztā līnija.
  var lastMe = null, walkLayer = null, walkReq = 0;
  // Kājāmgājēja ceļa API (pašvaldības Azure, /api/v1/walk). Prototipā nav - tad paliek taisna līnija.
  var WALK_URL = /^https:\/\/[a-z0-9.-]+(:\d{2,5})?\/api\/v1\/walk$/i.test(CFG.walkUrl || '') ? CFG.walkUrl : '';
  function walkLabel(name, d, min, straight) {
    return 'Līdz pieturai „' + esc(name) + '” ~' + (d < 1000 ? Math.round(d / 10) * 10 + ' m' : (d / 1000).toFixed(1).replace('.', ',') + ' km') +
      (straight ? ' taisnē' : ' pa ielām') + ' · ~' + Math.max(1, min) + ' min kājām';
  }
  function setWalkNote(roads) {
    var n = root.querySelector('.sig-tr-near-walk-text');
    if (n) n.textContent = roads ? 'Zilā līnija kartē - kājāmgājēja ceļš pa ielām līdz izceltajai pieturai' : 'Zilā līnija kartē - virziens līdz izceltajai pieturai (taisnē, nevis pa ielām)';
  }
  function walkTo(sid) {
    if (!map || !lastMe || !STOP[sid]) return;
    var st = [STOP[sid].la, STOP[sid].lo], d = distM(lastMe, st), me = lastMe, req = ++walkReq;
    function draw(line, label, dashed) {
      if (walkLayer) walkLayer.remove();
      walkLayer = L.layerGroup([
        L.polyline(line, { color: '#ffffff', weight: 8, opacity: 0.9, interactive: false }),
        L.polyline(line, { color: '#2563eb', weight: dashed ? 4 : 5, opacity: 0.95, dashArray: dashed ? '2 9' : null, lineCap: 'round' }).bindTooltip(label, { sticky: true })
      ]).addTo(map);
    }
    // Uzreiz - taisna raustīta līnija; ja ir ceļa API, to aizstāj ar ceļu pa ielām.
    draw([me, st], walkLabel(STOP[sid].n, d, Math.round(d * 1.3 / 80), true), true);
    setWalkNote(false);
    if (WALK_URL && d <= 3000 && window.fetch) {
      var ctl = window.AbortController ? new AbortController() : null;
      var to = setTimeout(function () { if (ctl) ctl.abort(); }, 8000);
      var q = 'from=' + me[0].toFixed(5) + ',' + me[1].toFixed(5) + '&to=' + st[0].toFixed(5) + ',' + st[1].toFixed(5);
      fetch(WALK_URL + '?' + q, { mode: 'cors', credentials: 'omit', cache: 'no-store', signal: ctl ? ctl.signal : undefined })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) {
          clearTimeout(to);
          if (!j || req !== walkReq || lastMe !== me) return; // vēlāks pieprasījums vai vieta mainīta
          if (typeof j.shape !== 'string' || !/^[\x3f-\x7e]{2,20000}$/.test(j.shape)) return;
          var line = decodePoly(j.shape);
          if (line.length < 2) return;
          var dm = +j.distance_m > 0 ? +j.distance_m : d, mins = +j.duration_s > 0 ? Math.round(+j.duration_s / 60) : Math.round(dm / 80);
          draw([me].concat(line, [st]), walkLabel(STOP[sid].n, dm, mins, false), false);
          setWalkNote(true);
          var li = root.querySelector('#sig-tr-near li.is-walk .sig-tr-near-dist');
          if (li) li.textContent = (dm < 1000 ? Math.round(dm / 10) * 10 + ' m' : (dm / 1000).toFixed(1).replace('.', ',') + ' km') + ' pa ielām · ~' + Math.max(1, mins) + ' min kājām';
        })
        .catch(function () { clearTimeout(to); });
    }
    root.querySelectorAll('#sig-tr-near li').forEach(function (li) { var b = li.querySelector('[data-near-map]'); li.classList.toggle('is-walk', !!b && +b.getAttribute('data-near-map') === sid); });
  }
  function showNear(me, acc, how) {
    var box = $('sig-tr-near');
      var key = S.mode === 'school' ? 's' : 'p';
      var near = D.stops.filter(function (st) { return st.k.indexOf(key) >= 0 && stopRoutes(st.id).length; })
        .map(function (st) { return { st: st, d: distM(me, [st.la, st.lo]) }; })
        .sort(function (a, b) { return a.d - b.d; }).slice(0, 5);
      if (!near.length) { toast('Tuvumā pieturas netika atrastas'); return; }
      var far = near[0].d > 5000;
      box.innerHTML = '<div class="sig-tr-near-head"><strong>Tuvākās pieturas</strong>' + (far ? ' <span class="sig-tr-near-warn">jūs atrodaties tālu no maršrutu tīkla</span>' : '') +
        '<button type="button" class="sig-tr-near-pickagain" data-near-pick>' + (how === 'map' ? 'Mainīt vietu' : 'Norādīt kartē') + '</button>' +
        '<button type="button" class="sig-tr-near-close" data-near-close aria-label="Aizvērt">×</button></div><ol class="sig-tr-near-list">' +
        near.map(function (x) {
          var n = nextAt(x.st.id), walk = Math.max(1, Math.round(x.d * 1.3 / 80));
          var dtxt = x.d < 1000 ? Math.round(x.d / 10) * 10 + ' m' : (x.d / 1000).toFixed(1).replace('.', ',') + ' km';
          return '<li><div class="sig-tr-near-row"><span class="sig-tr-near-name">' + esc(x.st.n) + '</span><span class="sig-tr-near-dist">' + dtxt + (x.d < 3000 ? ' · ~' + walk + ' min kājām' : '') + '</span></div>' +
            '<div class="sig-tr-near-next">' + (n.length ? n.map(function (y) {
              return '<button type="button" class="sig-tr-near-trip" data-open="' + esc(y.r.id) + '|' + y.di + '"><strong>' + y.t + '</strong> ' + (y.r.kind === 'school' ? esc(y.r.area + ' ' + y.r.num) : 'Nr. ' + esc(y.r.num)) + '</button>';
            }).join('') : '<span class="sig-tr-near-none">' + (marks() ? 'pēc ' + S.ref + ' reisu nav' : 'izvēlētajās dienās reisu nav') + '</span>') + '</div>' +
            '<div class="sig-tr-near-act"><button type="button" data-near-map="' + x.st.id + '">Ceļš kartē ›</button><button type="button" data-near-from="' + esc(x.st.n) + '">Braukt no šejienes</button></div></li>';
        }).join('') + '</ol><div class="sig-tr-near-walk"><svg width="26" height="6" aria-hidden="true"><line x1="2" y1="3" x2="24" y2="3" stroke="#2563eb" stroke-width="4" stroke-dasharray="2 6" stroke-linecap="round"/></svg><span class="sig-tr-near-walk-text">Zilā līnija kartē - virziens līdz izceltajai pieturai (taisnē, nevis pa ielām)</span></div><p class="sig-tr-near-note">' + (WALK_URL ? 'Atrašanās vieta tiek nosūtīta pašvaldības serverim tikai ceļa līdz pieturai aprēķinam un netiek saglabāta.' : 'Atrašanās vieta tiek izmantota tikai jūsu pārlūkprogrammā un netiek nosūtīta vai saglabāta.') + '</p>';
      box.hidden = false;
      if (map) {
        if (meLayer) meLayer.remove();
        meLayer = L.layerGroup([
          L.circle(me, { radius: acc || 1, color: '#2563eb', weight: acc ? 1 : 0, fillOpacity: acc ? 0.08 : 0, interactive: false }),
          L.circleMarker(me, { radius: 7, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1 }).bindTooltip('Jūs esat šeit')
        ]).addTo(map);
        lastMe = me;
        walkTo(near[0].st.id);
        if (isMobileLayout()) setMob('map');
        map.fitBounds(L.latLngBounds([me].concat(near.slice(0, 3).map(function (x) { return [x.st.la, x.st.lo]; }))), { padding: [40, 40], maxZoom: 16 });
      }
      box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  function showStopOnMap(sid) {
    if (!map || !STOP[sid]) return;
    if (!markers[sid]) {
      S.layer = 'all';
      root.querySelectorAll('.sig-tr-seg-btn[data-layer]').forEach(function (x) { x.classList.toggle('is-active', x.dataset.layer === 'all'); });
      drawMap(false);
    }
    map.setView([STOP[sid].la, STOP[sid].lo], 16);
    if (markers[sid]) markers[sid].openPopup();
  }
  var locBtn = $('sig-tr-locate');
  if (locBtn) locBtn.addEventListener('click', locate);
  var nearBox = $('sig-tr-near');
  if (nearBox) nearBox.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-near-pick]'))) { startPick(); return; }
    if ((b = e.target.closest('[data-near-list]'))) { nearBox.hidden = true; if (isMobileLayout()) setMob('list'); var sel = $('sig-tr-from'); sel.scrollIntoView({ behavior: 'smooth', block: 'center' }); sel.focus(); return; }
    if ((b = e.target.closest('[data-near-close]'))) { nearBox.hidden = true; if (meLayer) { meLayer.remove(); meLayer = null; } if (walkLayer) { walkLayer.remove(); walkLayer = null; } lastMe = null; return; }
    if ((b = e.target.closest('[data-near-map]'))) { var sid = +b.getAttribute('data-near-map'); walkTo(sid); showStopOnMap(sid); if (lastMe && map) map.fitBounds(L.latLngBounds([lastMe, [STOP[sid].la, STOP[sid].lo]]), { padding: [50, 50], maxZoom: 17 }); return; }
    if ((b = e.target.closest('[data-open]'))) { var p = b.getAttribute('data-open').split('|'); openRoute(p[0], +p[1]); return; }
    if ((b = e.target.closest('[data-near-from]'))) {
      var n = b.getAttribute('data-near-from'), sel = $('sig-tr-from');
      if (Array.prototype.some.call(sel.options, function (o) { return o.value === n; })) { S.from = n; sel.value = n; S.trip = -1; render(); sel.scrollIntoView({ behavior: 'smooth', block: 'center' }); toast('Izvēlēta pietura: ' + n); }
    }
  });

  function setMob(v) {
    root.querySelectorAll('.sig-tr-mob-tab').forEach(function (x) { x.classList.toggle('is-active', x.dataset.mobView === v); });
    $('sig-tr-sidebar-col').classList.toggle('sig-tr-mob-hidden', v === 'map');
    $('sig-tr-schedule-panel').classList.toggle('sig-tr-mob-hidden', v === 'map');
    $('sig-tr-map-panel').classList.toggle('sig-tr-mob-hidden', v !== 'map');
    if (v === 'map' && map) setTimeout(function () { map.invalidateSize(); fitRoute(); }, 60);
  }
  root.querySelectorAll('.sig-tr-mob-tab').forEach(function (b) { b.addEventListener('click', function () { setMob(b.dataset.mobView); }); });

  function renderAreas() {
    $('sig-tr-area-bar').innerHTML = ['all'].concat(AREAS).map(function (a) {
      var n = SCHOOL.filter(function (r) { return a === 'all' || r.area === a; }).length;
      return '<button type="button" class="sig-tr-cat-pill' + (S.area === a ? ' is-active' : '') + '" data-area="' + esc(a) + '">' + (a === 'all' ? 'Visi' : esc(a)) + ' (' + n + ')</button>';
    }).join('');
  }
  $('sig-tr-area-bar').addEventListener('click', function (e) {
    var b = e.target.closest('[data-area]'); if (!b) return; S.area = b.getAttribute('data-area'); S.route = null; renderAreas(); render(); drawMap(true);
  });
  function setMode(m, keep) {
    S.mode = m; S.area = 'all';
    if (!keep) { S.route = null; S.from = S.to = ''; }
    root.querySelectorAll('.sig-tr-mode-btn').forEach(function (x) { x.classList.toggle('is-active', x.dataset.mode === m); });
    $('sig-tr-area-bar').style.display = m === 'school' ? 'flex' : 'none';
    $('sig-tr-cat-bar').style.display = m === 'school' ? 'none' : 'flex';
    $('sig-tr-list-title').textContent = m === 'school' ? 'Skolēnu autobusu maršruti' : 'Sabiedriskā transporta maršruti';
    renderAreas(); fillStops();
    if (!keep) { render(); drawMap(true); }
  }
  root.querySelectorAll('.sig-tr-mode-btn').forEach(function (b) { b.addEventListener('click', function () { setMode(b.dataset.mode); }); });

  $('sig-tr-print').addEventListener('click', function () { try { window.print(); } catch (e) { toast('Drukāšana šeit nav pieejama'); } });

  var jump = document.querySelector('[data-sig-tr-jump="school"]');
  if (jump) jump.addEventListener('click', function (e) { e.preventDefault(); setMode('school'); $('sig-tr-sidebar-col').scrollIntoView({ behavior: 'smooth' }); });

  $('sig-tr-mode-count-public').textContent = PUBLIC.length;
  $('sig-tr-mode-count-school').textContent = SCHOOL.length;
  setMode('public');
  setMob('schedule');
  setInterval(function () {
    var d = new Date(), r = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    if (S.live && r !== S.ref) { S.ref = r; var inp = $('sig-tr-time'); if (inp) inp.value = r; renderContext(); renderList(); renderAB(); }
  }, 30000);
  if (window.L) initMap(); else $('sig-tr-map').textContent = 'Karti neizdevās ielādēt.';
  }
})();
