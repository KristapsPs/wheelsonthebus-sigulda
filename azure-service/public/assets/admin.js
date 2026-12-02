/* Siguldas transporta plānotājs. Bez innerHTML ar datiem: viss tiek veidots ar createElement/textContent. */
(function () {
  'use strict';
  var CSRF = document.body.getAttribute('data-csrf') || '';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function h(tag, attrs, kids) {
    var el = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      var v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k === 'text') el.textContent = v;
      else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
      else if (k === 'value') el.value = v;
      else if (k === 'checked') el.checked = !!v;
      else el.setAttribute(k, v === true ? '' : v);
    });
    (kids || []).forEach(function (c) { if (c) el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return el;
  }
  function readJson(id) { var el = document.getElementById(id); try { return el ? JSON.parse(el.textContent) : null; } catch (e) { return null; } }
  function post(url, body) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); });
  }
  function decodePoly(s) {
    var pts = [], i = 0, la = 0, lo = 0;
    while (i < s.length) {
      for (var k = 0; k < 2; k++) { var sh = 0, r = 0, b; do { b = s.charCodeAt(i++) - 63; r |= (b & 31) << sh; sh += 5; } while (b >= 32 && i < s.length); var v = (r & 1) ? ~(r >> 1) : (r >> 1); if (k) lo += v; else la += v; }
      pts.push([la / 1e5, lo / 1e5]);
    }
    return pts;
  }
  var TILE = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', ATTR = '© OpenStreetMap';

  $$('form.js-confirm').forEach(function (f) { f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); }); });
  $$('.js-autosubmit').forEach(function (i) { i.addEventListener('change', function () { if (i.files.length) i.form.submit(); }); });

  /* ======================= Maršruta redaktors ======================= */
  var form = $('#route-form');
  if (form) {
    var R = readJson('route-data') || {};
    var LIB = readJson('stops-data') || [];
    var BY = {}; LIB.forEach(function (s) { BY[s.id] = s; });
    var MAPS = !!$('#tpl-maps').innerHTML.trim();
    R.dirs = (R.dirs || []).map(function (d) {
      return { name: d.name || '', shape: d.shape || '', shape_src: d.shape_src || '', stops: (d.stops || []).map(function (s) { return typeof s === 'object' ? s.id : s; }), trips: (d.trips || []).map(function (t) { return { days: t.days || 'S', mask: t.mask || '12345', label: t.label || '', times: (t.times || []).slice() }; }) };
    });
    if (!R.dirs.length) R.dirs.push({ name: '', shape: '', shape_src: '', stops: [], trips: [] });
    var cur = 0, map = null, mapLayer = null;

    $$('[data-f]', form).forEach(function (el) {
      var k = el.getAttribute('data-f'), v = R[k];
      if (el.type === 'checkbox') el.checked = !!+v; else el.value = v === null || v === undefined ? '' : v;
    });

    var dl = h('datalist', { id: 'stop-options' }, LIB.map(function (s) { return h('option', { value: s.name + (s.area ? ' · ' + s.area : '') + ' #' + s.id }); }));
    form.appendChild(dl);
    function stopLabel(id) { var s = BY[id]; return s ? s.name + (s.area ? ' · ' + s.area : '') + ' #' + s.id : '#' + id + ' (nav atrasta)'; }
    function parseStop(v) { var m = /#(\d+)\s*$/.exec(v || ''); return m && BY[+m[1]] ? +m[1] : null; }
    var DAYN = ['P', 'O', 'T', 'C', 'Pk', 'S', 'Sv'];

    function renderTabs() {
      var tabs = $('#dir-tabs'); tabs.textContent = '';
      R.dirs.forEach(function (d, i) {
        tabs.appendChild(h('button', { type: 'button', role: 'tab', 'aria-selected': i === cur ? 'true' : 'false', class: 'tab' + (i === cur ? ' is-active' : ''), text: (i + 1) + '. ' + (d.name || 'virziens'), onclick: function () { cur = i; render(); } }));
      });
    }
    function shift(t, mins) {
      if (!t) return t;
      var m = /^(\d{2}):(\d{2}|--)$/.exec(t); if (!m) return t;
      if (m[2] === '--') { var hh = (+m[1] + Math.round(mins / 60) + 24) % 24; return String(hh).padStart(2, '0') + ':--'; }
      var x = (+m[1] * 60 + +m[2] + mins + 1440) % 1440;
      return String(Math.floor(x / 60)).padStart(2, '0') + ':' + String(x % 60).padStart(2, '0');
    }
    function render() {
      renderTabs();
      var d = R.dirs[cur], p = $('#dir-panel'); p.textContent = '';
      var n = d.stops.length;
      d.trips.forEach(function (t) { while (t.times.length < n) t.times.push(null); t.times.length = n; });

      p.appendChild(h('div', { class: 'grid' }, [
        h('label', { class: 'wide' }, ['Virziena nosaukums ', h('input', { value: d.name, maxlength: 200, placeholder: 'tukšs = pirmā → pēdējā pietura', oninput: function () { d.name = this.value; renderTabs(); } })]),
        h('div', { class: 'actions' }, [
          h('button', { type: 'button', class: 'btn', text: 'Izveidot pretējo virzienu', onclick: function () {
            R.dirs.push({ name: '', shape: '', shape_src: '', stops: d.stops.slice().reverse(), trips: [] }); cur = R.dirs.length - 1; render();
          } }),
          R.dirs.length > 1 ? h('button', { type: 'button', class: 'btn danger', text: 'Dzēst virzienu', onclick: function () {
            if (window.confirm('Dzēst šo virzienu ar visiem reisiem?')) { R.dirs.splice(cur, 1); cur = 0; render(); }
          } }) : null
        ])
      ]));

      // Reisu tabula: rindas = pieturas, kolonnas = reisi.
      var thead = h('thead'), tbody = h('tbody');
      var r1 = h('tr', {}, [h('th', { class: 'stopcol', text: 'Pietura' })]);
      var r2 = h('tr', {}, [h('th', { class: 'stopcol muted small', text: 'Dienas' })]);
      var r3 = h('tr', {}, [h('th', { class: 'stopcol muted small', text: 'Nedēļas dienas' })]);
      var r4 = h('tr', {}, [h('th', { class: 'stopcol muted small', text: 'Piezīme' })]);
      d.trips.forEach(function (t, ti) {
        r1.appendChild(h('th', {}, [h('span', { text: 'Reiss ' + (ti + 1) }), ' ',
          h('button', { type: 'button', class: 'mini', title: 'Dublēt ar nobīdi', text: '⧉', onclick: function () {
            var mins = parseInt(window.prompt('Nobīde minūtēs (piem., 60 vai -30):', '60'), 10); if (isNaN(mins)) return;
            d.trips.splice(ti + 1, 0, { days: t.days, mask: t.mask, label: t.label, times: t.times.map(function (v) { return shift(v, mins); }) }); render();
          } }),
          h('button', { type: 'button', class: 'mini danger', title: 'Dzēst reisu', text: '×', onclick: function () { if (window.confirm('Dzēst reisu ' + (ti + 1) + '?')) { d.trips.splice(ti, 1); render(); } } })]));
        r2.appendChild(h('th', {}, [h('select', { 'aria-label': 'Dienu veids', onchange: function () { t.days = this.value; } }, [
          h('option', { value: 'S', text: 'Skolas dienās', selected: t.days === 'S' }), h('option', { value: 'X', text: 'Vienmēr', selected: t.days === 'X' }), h('option', { value: 'H', text: 'Brīvdienās', selected: t.days === 'H' })])]));
        r3.appendChild(h('th', { class: 'mask' }, DAYN.map(function (lbl, di) {
          var dn = String(di + 1);
          return h('label', { title: lbl }, [h('input', { type: 'checkbox', checked: t.mask.indexOf(dn) >= 0, onchange: function () {
            var s = t.mask.split('').filter(function (x) { return x !== dn; }); if (this.checked) s.push(dn); t.mask = s.sort().join('');
          } }), lbl]);
        })));
        r4.appendChild(h('th', {}, [h('input', { value: t.label, maxlength: 30, class: 'short', placeholder: 'Pr–Pk', oninput: function () { t.label = this.value; } })]));
      });
      r1.appendChild(h('th', {}, [h('button', { type: 'button', class: 'btn small', text: '+ Reiss', onclick: function () { d.trips.push({ days: 'S', mask: '12345', label: '', times: new Array(n).fill(null) }); render(); } })]));
      [r1, r2, r3, r4].forEach(function (r) { thead.appendChild(r); });

      d.stops.forEach(function (sid, si) {
        var s = BY[sid];
        var row = h('tr', { class: s && s.lat === null ? 'missing' : '' }, [h('td', { class: 'stopcol' }, [
          h('span', { class: 'idx', text: String(si + 1) }),
          h('input', { class: 'stopname', list: 'stop-options', value: stopLabel(sid), 'aria-label': 'Pietura ' + (si + 1), onchange: function () {
            var id = parseStop(this.value); if (id) { d.stops[si] = id; render(); } else { this.setCustomValidity('Izvēlieties pieturu no saraksta vai izveidojiet to sadaļā Pieturas.'); this.reportValidity(); }
          } }),
          h('button', { type: 'button', class: 'mini', title: 'Uz augšu', text: '↑', disabled: si === 0, onclick: function () { mv(si, -1); } }),
          h('button', { type: 'button', class: 'mini', title: 'Uz leju', text: '↓', disabled: si === n - 1, onclick: function () { mv(si, 1); } }),
          h('button', { type: 'button', class: 'mini danger', title: 'Noņemt', text: '×', onclick: function () { d.stops.splice(si, 1); d.trips.forEach(function (t) { t.times.splice(si, 1); }); render(); } }),
          s && s.lat === null ? h('span', { class: 'tag warn', title: 'Pieturai nav koordinātu - tā neparādīsies kartē', text: 'nav koord.' }) : null
        ])]);
        d.trips.forEach(function (t) {
          row.appendChild(h('td', {}, [h('input', { class: 'time', value: t.times[si] || '', placeholder: '--:--', maxlength: 5, inputmode: 'numeric', 'aria-label': 'Laiks', oninput: function () {
            t.times[si] = this.value.trim() || null;
            this.classList.toggle('bad', !!this.value.trim() && !/^([01]\d|2[0-3])[:.]([0-5]\d|--)$/.test(this.value.trim()));
          } })]));
        });
        tbody.appendChild(row);
      });
      function mv(i, dlt) {
        var j = i + dlt; var a = d.stops[i]; d.stops[i] = d.stops[j]; d.stops[j] = a;
        d.trips.forEach(function (t) { var x = t.times[i]; t.times[i] = t.times[j]; t.times[j] = x; }); render();
      }
      var add = h('input', { list: 'stop-options', placeholder: '+ pievienot pieturu (sāciet rakstīt nosaukumu)', class: 'stopname', onchange: function () {
        var id = parseStop(this.value); if (!id) return; d.stops.push(id); d.trips.forEach(function (t) { t.times.push(null); }); render();
        var el = $('#dir-panel .add-stop'); if (el) el.focus();
      } });
      add.classList.add('add-stop');
      tbody.appendChild(h('tr', {}, [h('td', { class: 'stopcol' }, [add])]));
      p.appendChild(h('div', { class: 'tt-wrap' }, [h('table', { class: 'tt' }, [thead, tbody])]));
      p.appendChild(h('p', { class: 'muted small', text: 'Laiki formātā HH:MM. Aptuvenam laikam (PDF "ap. 7") - HH:--. Tukša šūna = reiss pieturā neapstājas.' }));

      // Ceļa līnija.
      var status = h('span', { class: 'tag ' + (d.shape ? 'ok' : 'warn'), text: d.shape ? 'Ceļa līnija ir (' + (d.shape_src || 'manuāli') + ', ' + decodePoly(d.shape).length + ' punkti)' : 'Nav ceļa līnijas - kartē būs taisni nogriežņi' });
      var ta = h('textarea', { rows: 2, placeholder: 'Ielīmēt Google polyline virkni (neobligāti)', value: '', oninput: function () { d.shape = this.value.trim(); d.shape_src = d.shape ? 'manual' : ''; drawPreview(); } });
      p.appendChild(h('fieldset', { class: 'shape' }, [h('legend', { text: 'Ceļa līnija kartē' }), status, ' ',
        h('button', { type: 'button', class: 'btn', text: 'Ģenerēt pa ceļiem (Azure Maps)', disabled: !MAPS, title: MAPS ? '' : 'Azure Maps nav konfigurēts', onclick: function () {
          var pts = d.stops.map(function (id) { return BY[id]; }).filter(function (s) { return s && s.lat !== null; }).map(function (s) { return [s.lat, s.lng]; });
          if (pts.length < 2) { window.alert('Vajadzīgas vismaz 2 pieturas ar koordinātām.'); return; }
          var btn = this; btn.disabled = true; btn.textContent = 'Ģenerē...';
          post('/admin/routes/shape', { points: pts }).then(function (r) {
            if (r.ok) { d.shape = r.j.shape; d.shape_src = 'azuremaps'; render(); }
            else { window.alert(r.j.error ? r.j.error.message : 'Kļūda'); btn.disabled = false; btn.textContent = 'Ģenerēt pa ceļiem (Azure Maps)'; }
          }).catch(function () { window.alert('Savienojuma kļūda'); btn.disabled = false; });
        } }), ' ',
        d.shape ? h('button', { type: 'button', class: 'btn', text: 'Noņemt līniju', onclick: function () { d.shape = ''; d.shape_src = ''; render(); } }) : null,
        ta, h('div', { id: 'route-map', class: 'map small' })]));
      drawPreview();
    }
    function drawPreview() {
      if (!window.L) { window.addEventListener('load', drawPreview, { once: true }); return; }
      var el = document.getElementById('route-map'); if (!el) return;
      if (map) { map.remove(); map = null; }
      map = L.map(el, { scrollWheelZoom: false }); L.tileLayer(TILE, { maxZoom: 18, attribution: ATTR }).addTo(map);
      var d = R.dirs[cur], pts = [];
      d.stops.forEach(function (id, i) { var s = BY[id]; if (s && s.lat !== null) { pts.push([s.lat, s.lng]); L.circleMarker([s.lat, s.lng], { radius: 6, color: '#1f6f64', weight: 3, fillColor: '#fff', fillOpacity: 1 }).bindTooltip((i + 1) + '. ' + s.name).addTo(map); } });
      var line = null;
      try { line = d.shape ? decodePoly(d.shape) : null; } catch (e) { line = null; }
      if (line && line.length > 1) L.polyline(line, { color: '#1f6f64', weight: 4 }).addTo(map);
      else if (pts.length > 1) L.polyline(pts, { color: '#1f6f64', weight: 2, dashArray: '6 6' }).addTo(map);
      var all = (line || []).concat(pts);
      if (all.length) map.fitBounds(L.latLngBounds(all), { padding: [20, 20] }); else map.setView([57.153, 24.855], 10);
    }
    $('#add-dir').addEventListener('click', function () { R.dirs.push({ name: '', shape: '', shape_src: '', stops: [], trips: [] }); cur = R.dirs.length - 1; render(); });
    form.addEventListener('submit', function () {
      var out = { dirs: R.dirs };
      $$('[data-f]', form).forEach(function (el) { out[el.getAttribute('data-f')] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; });
      out.code = R.code || '';
      $('#payload').value = JSON.stringify(out);
    });
    render();
  }

  /* ======================= Pieturas ======================= */
  var table = $('#stop-table');
  if (table) {
    var picked = null, smap = null, pin = null;
    $('#stop-filter').addEventListener('input', function () {
      var q = this.value.toLowerCase();
      $$('tbody tr', table).forEach(function (tr) { tr.hidden = q && tr.querySelector('[data-k=name]').value.toLowerCase().indexOf(q) < 0; });
    });
    function initMap() {
      if (!window.L) { window.addEventListener('load', initMap, { once: true }); return; }
      smap = L.map('stop-map').setView([57.15, 24.85], 10); L.tileLayer(TILE, { maxZoom: 19, attribution: ATTR }).addTo(smap);
      (readJson('stops-data') || []).forEach(function (s) { if (s.lat !== null) L.circleMarker([s.lat, s.lng], { radius: 4, color: '#463229', weight: 2, fillColor: '#fff', fillOpacity: 1 }).bindTooltip(s.name).addTo(smap); });
      smap.on('click', function (e) {
        if (!picked) { $('#map-hint').textContent = 'Vispirms izvēlieties pieturu tabulā (poga "Kartē").'; return; }
        picked.querySelector('[data-k=lat]').value = e.latlng.lat.toFixed(5);
        picked.querySelector('[data-k=lng]').value = e.latlng.lng.toFixed(5);
        if (pin) pin.remove(); pin = L.circleMarker(e.latlng, { radius: 9, color: '#f36613', weight: 4, fillColor: '#fff', fillOpacity: 1 }).addTo(smap);
        $('#map-hint').textContent = 'Koordinātas iestatītas. Nospiediet "Saglabāt" pieturas rindā.';
      });
    }
    initMap();
    table.addEventListener('click', function (e) {
      var tr = e.target.closest('tr'); if (!tr) return;
      if (e.target.closest('.js-pick')) {
        $$('tr.picked', table).forEach(function (x) { x.classList.remove('picked'); });
        picked = tr; tr.classList.add('picked');
        var la = parseFloat(tr.querySelector('[data-k=lat]').value), lo = parseFloat(tr.querySelector('[data-k=lng]').value);
        if (smap) { if (pin) { pin.remove(); pin = null; } if (!isNaN(la) && !isNaN(lo)) { pin = L.circleMarker([la, lo], { radius: 9, color: '#f36613', weight: 4, fillColor: '#fff', fillOpacity: 1 }).addTo(smap); smap.setView([la, lo], 15); } }
        $('#map-hint').textContent = 'Izvēlēta: ' + tr.querySelector('[data-k=name]').value + '. Klikšķiniet kartē pieturas vietā.';
      }
      if (e.target.closest('.js-save-stop')) {
        var body = { id: +tr.getAttribute('data-id') };
        $$('[data-k]', tr).forEach(function (i) { body[i.getAttribute('data-k')] = i.value; });
        var btn = e.target; btn.disabled = true;
        post('/admin/stops/save', body).then(function (r) {
          btn.disabled = false;
          if (r.ok) { btn.textContent = 'Saglabāts ✓'; tr.classList.toggle('missing', !body.lat || !body.lng); setTimeout(function () { btn.textContent = 'Saglabāt'; }, 1500); }
          else window.alert((r.j.errors || [r.j.error && r.j.error.message]).join('\n'));
        }).catch(function () { btn.disabled = false; window.alert('Savienojuma kļūda'); });
      }
    });
  }
})();
