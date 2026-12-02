# Apvieno VTU (ATD GTFS) + 3117/5624 (sigulda.lv PDF) + skolēnu autobusus (geo.sigulda.lv)
# un izveido kopīgu pieturu sarakstu ar koordinātām kartei.
import json, math, re, unicodedata

import os
B = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'data') + os.sep
U = 'https://sigulda.lv/media/uploads/'

# ---------- GTFS pieturas ----------
gst = {}
for line in open(B + 'gtfs_stops.txt', encoding='utf-8').read().strip().split('\n'):
    i, n, ll = line.split('|'); la, lo = map(float, ll.split(','))
    gst[i] = (n, la, lo)

# ---------- pieturu klasteri (vienāds nosaukums, < 450 m) ----------
def key(n):
    n = re.sub(r'\s*\(.*?\)', '', n).strip().lower()
    n = n.replace('pagr.', 'pagrieziens').replace('ģimnāzija', 'ģimnāzija')
    return unicodedata.normalize('NFC', n)
def dist(a, b):
    dl = math.radians(b[0] - a[0]); dn = math.radians(b[1] - a[1]) * math.cos(math.radians(a[0]))
    return 6371000 * math.hypot(dl, dn)
clusters = []  # {id,name,lat,lng,pts,kinds:set}
def cluster(name, la, lo, kind):
    k = key(name)
    for c in clusters:
        if c['k'] == k and dist((c['lat'], c['lng']), (la, lo)) < 450:
            c['pts'].append((la, lo)); c['kinds'].add(kind)
            c['lat'] = sum(p[0] for p in c['pts']) / len(c['pts']); c['lng'] = sum(p[1] for p in c['pts']) / len(c['pts'])
            return c['id']
    cid = len(clusters)
    clusters.append({'id': cid, 'k': k, 'name': name, 'lat': la, 'lng': lo, 'pts': [(la, lo)], 'kinds': {kind}})
    return cid

# ---------- VTU no GTFS ----------
META = {
 '3111': ('Sigulda–Ķipari', 'city', 'Sigulda-Kipari-NR.3111.pdf'),
 '3112': ('Sigulda–Turaida–Krimulda', 'city', 'Sigulda-Turaida-Krimulda-NR.3112-1.pdf'),
 '3113': ('Sigulda–Kaķīškalns–Institūts–Sigulda', 'city', 'Sigulda-Kakiskalns-Instituts-Sigulda-NR.3113-1.pdf'),
 '3117': ('Sigulda–Saltavots–Pelītes–Sigulda', 'city', 'Sigulda-Saltavots-Pelites-Sigulda-NR.3117.pdf'),
 '5087': ('Sigulda–Jūdaži–More–Eglaine', 'parish', 'Sigulda-Judazi-More-Eglaine-NR.5087.pdf'),
 '5591': ('Sigulda–Mālpils', 'parish', 'Sigulda-Malpils-NR.5591.pdf'),
 '5607': ('Sigulda–Nurmiži', 'parish', 'Sigulda-Nurmizi-NR.5607-1.pdf'),
 '5610': ('Nītaure–Ķēči–More–Nītaure', 'parish', 'Nitaure-Keci-More-Nitaure-NR.5610.pdf'),
 '5612': ('Sigulda–Krimulda–Ragana–Rīga', 'regional', 'Sigulda-Krimulda-Ragana-Riga-NR.5612-1.pdf'),
 '5624': ('Stīveri–Skola–Sigulda–Stīveri', 'parish', 'Stiveri-Skola-Sigulda-Stiver-NR.5624.pdf'),
 '6251': ('Rīga–Ropaži–Tumšupe–Allaži–Sigulda', 'regional', 'Riga-Zakumuiza-Ropazi-Tumsupe-Allazi-Sigulda-NR.6251.pdf'),
 '6255': ('Rīga–Sigulda', 'regional', 'Riga-Sigulda-NR.6255.pdf'),
 '6261': ('Sigulda–Inciems–Ragana–Sigulda', 'parish', 'Sigulda-Inciems-Ragana-Sigulda-NR.6261.pdf'),
 '6321': ('Sigulda–Allažmuiža', 'parish', 'Sigulda-Allazmuiza-NR.6321.pdf'),
 '6645': ('Sigulda–Institūts–Jūdaži–Mednieki', 'parish', 'Sigulda-Instituts-Judazi-Mednieki-NR.6645.pdf'),
 '6876': ('Sigulda–Allaži–Mālpils', 'parish', 'Sigulda-Allazi-Malpils-NR.6876.pdf'),
 '7175': ('Limbaži–Lēdurga–Lode–Inciems–Sigulda', 'regional', 'Limbazi%E2%80%93Ledurga%E2%80%93Lode%E2%80%93Inciems%E2%80%93Sigulda-Nr.7175-22.pdf'),
}
def djb2(s):
    x = 5381
    for c in s: x = ((x * 33) ^ ord(c)) & 0xffffffff
    return '%08x' % x

# GTFS shapes (ceļu līnijas), sagatavotas ar Douglas-Peucker 12 m, Google polyline 1e5
SHAPES = {}
for line in open(B + 'gtfs_shapes.txt', encoding='utf-8'):
    if line.strip():
        n, h, poly = line.rstrip('\n').split('|', 2); SHAPES[(n, h)] = poly

def hm(m): return '%02d:%02d' % divmod(m, 60)
def tmin(t): h, m = t.split(':'); return int(h) * 60 + int(m)

routes = {}
cur = None
for line in open(B + 'gtfs_trips.txt', encoding='utf-8').read().strip().split('\n'):
    f = line.split('|')
    if f[0] == 'P':
        num = f[1].rstrip('*'); ids = f[4].split(',')
        r = routes.setdefault(num, {'pats': []})
        cur = {'ids': ids, 'trips': []}; r['pats'].append(cur)
    else:
        code, mask, frm, t0, dl = f
        m = [tmin(t0)]
        for d in dl.split(','): m.append(m[-1] + int(d))
        cur['trips'].append({'d': code, 'm': mask, 'from': frm, 't': [hm(x) for x in m]})

def far_name(ids):
    a = gst[ids[0]][1:]
    best = max(ids, key=lambda i: dist(a, gst[i][1:]))
    return gst[best][0]

def lcs_merge(master, seq):
    # apvieno divas pieturu secības (pēc sid), saglabājot abu kārtību
    n, m = len(master), len(seq)
    L = [[0] * (m + 1) for _ in range(n + 1)]
    for i in range(n - 1, -1, -1):
        for j in range(m - 1, -1, -1):
            L[i][j] = L[i + 1][j + 1] + 1 if master[i] == seq[j] else max(L[i + 1][j], L[i][j + 1])
    out, i, j = [], 0, 0
    while i < n and j < m:
        if master[i] == seq[j]: out.append(('b', i, j)); i += 1; j += 1
        elif L[i + 1][j] >= L[i][j + 1]: out.append(('m', i, None)); i += 1
        else: out.append(('s', None, j)); j += 1
    out += [('m', k, None) for k in range(i, n)] + [('s', None, k) for k in range(j, m)]
    return out

def lcs_len(a, b):
    L = [[0] * (len(b) + 1) for _ in range(len(a) + 1)]
    for i in range(len(a) - 1, -1, -1):
        for j in range(len(b) - 1, -1, -1):
            L[i][j] = L[i + 1][j + 1] + 1 if a[i] == b[j] else max(L[i + 1][j], L[i][j + 1])
    return L[0][0]

def dir_label(d):
    # Nelokam: "Pirmā → Pēdējā". Lokam: abās loka pusēs tālākā pietura no sākuma,
    # lai pretējie virzieni atšķirtos: "Siguldas AO → Laurenči → Institūts → Siguldas AO".
    names, coords = d['stops'], d['coords']
    if names[0] != names[-1]:
        return names[0] + ' → ' + names[-1]
    a = coords[0]; n = len(names)
    def far(lo, hi):
        idx = [i for i in range(lo, hi) if coords[i] and names[i] != names[0]]
        return max(idx, key=lambda i: dist(a, coords[i])) if idx else None
    i1, i2 = far(1, n // 2 + 1), far(n // 2, n - 1)
    pts = [names[i] for i in (i1, i2) if i is not None]
    if len(pts) == 2 and pts[0] == pts[1]: pts = pts[:1]
    return ' → '.join([names[0]] + pts + [names[-1]])

def group_patterns(dirs):
    # Vienā virzienā apvieno tikai patternus ar tiem pašiem galapunktiem un >= 60 % kopīgu pieturu tajā pašā secībā.
    # Pretēji loki (tās pašas pieturas pretējā secībā) paliek atsevišķi.
    groups = []
    for d in sorted(dirs, key=lambda d: len(d['sid'])):
        for g in groups:
            c = g[0]
            if c['sid'][0] == d['sid'][0] and c['sid'][-1] == d['sid'][-1] and lcs_len(c['sid'], d['sid']) >= 0.6 * min(len(c["sid"]), len(d["sid"])):
                g.append(d); break
        else:
            groups.append([d])
    return groups

def merge_dirs(dirs):
    res = []
    for ds in group_patterns(dirs):
        name = dir_label(ds[0])
        ds.sort(key=lambda d: -len(d['sid']))
        shp = []
        for d in ds:
            if d.get('shape') and d['shape'] not in shp: shp.append(d['shape'])
        M = {k: list(ds[0][k]) for k in ('stops', 'sid', 'coords')}
        trips = [dict(t) for t in ds[0]['trips']]
        for d in ds[1:]:
            al = lcs_merge(M['sid'], d['sid'])
            nm = {'stops': [], 'sid': [], 'coords': []}; mi_map = {}; dj_map = {}
            for kind, i, j in al:
                k = len(nm['sid'])
                src = (M, i) if kind != 's' else (d, j)
                for f in ('stops', 'sid', 'coords'): nm[f].append(src[0][f][src[1]])
                if i is not None: mi_map[i] = k
                if j is not None: dj_map[j] = k
            nt = []
            for t in trips:
                a = [None] * len(nm['sid'])
                for i, v in enumerate(t['t']): a[mi_map[i]] = v
                t['t'] = a; nt.append(t)
            for t in d['trips']:
                a = [None] * len(nm['sid'])
                for j, v in enumerate(t['t']): a[dj_map[j]] = v
                t = dict(t); t['t'] = a; nt.append(t)
            M, trips = nm, nt
        trips.sort(key=lambda t: next(x for x in t['t'] if x))
        o = {'name': name, 'stops': M['stops'], 'sid': M['sid'], 'coords': M['coords'], 'trips': trips}
        if shp: o['shapes'] = shp
        res.append(o)
    def first(d): return min(next(x for x in t['t'] if x) for t in d['trips'])
    res.sort(key=lambda d: (not d['name'].startswith('Siguldas AO'), first(d)))
    seen = {}
    for d in res:
        seen[d['name']] = seen.get(d['name'], 0) + 1
        if seen[d['name']] > 1: d['name'] += ' · %d. variants' % seen[d['name']]
    return res

PUBLIC = []
for num in ['3111', '3112', '3113', '5087', '5591', '5607', '5610', '5612', '6251', '6255', '6261', '6321', '6645', '6876', '7175']:
    name, cat, pdf = META[num]
    dirs = []
    for p in routes[num]['pats']:
        names = [gst[i][0] for i in p['ids']]
        sid = [cluster(gst[i][0], gst[i][1], gst[i][2], 'public') for i in p['ids']]
        coords = [[gst[i][1], gst[i][2]] for i in p['ids']]
        if names[0] == names[-1]:
            dn = names[0] + ' → ' + far_name(p['ids']) + ' → ' + names[-1]
        else:
            dn = names[0] + ' → ' + names[-1]
        dirs.append({'name': dn, 'stops': names, 'sid': sid, 'coords': coords, 'trips': sorted(p['trips'], key=lambda t: t['t'][0]),
                     'shape': SHAPES.get((num, djb2(','.join(p['ids']))))})
    dirs = merge_dirs(dirs)
    PUBLIC.append({'id': num, 'num': num, 'name': name, 'cat': cat, 'kind': 'public', 'pdf': U + pdf,
                   'src': 'ATD GTFS', 'note': 'Saraksts spēkā no 07.12.2026.', 'dirs': dirs})

# ---------- 3117 un 5624 no PDF (nav GTFS) - piesaista pieturas pēc nosaukuma ----------
by_key = {}
for i, (n, la, lo) in gst.items(): by_key.setdefault(key(n), []).append((n, la, lo))
school_stops = {}
for line in open(B + 'school_stops.txt', encoding='utf-8').read().strip().split('\n'):
    i, n, t, ll = line.split('|'); la, lo = map(float, ll.split(','))
    school_stops[i] = (n, int(t), la, lo)
    by_key.setdefault(key(n), []).append((n, la, lo))
def locate(names, anchor):
    out, prev = [], anchor
    for n in names:
        c = by_key.get(key(n), [])
        if not c: out.append(None); continue
        best = min(c, key=lambda x: dist(prev, x[1:])); out.append(best[1:]); prev = best[1:]
    return out
PDF_ROUTES = [
 ('3117', [('Rīta loks', ['Siguldas AO','Šokolāde','Ancīši','Saltavots','Pelītes','Institūta iela','1. pamatskola','Barona iela','Slimnīca','Siguldas AO'], '07:15 07:18 07:21 07:23 07:33 07:43 07:46 07:49 07:52 07:55'),
           ('Pēcpusdienas loks', ['Siguldas AO','Slimnīca','Barona iela','1. pamatskola','Institūta iela','Pelītes','Saltavots','Ancīši','Šokolāde','Siguldas AO'], '15:30 15:33 15:37 15:40 15:42 15:53 16:02 16:04 16:07 16:10')]),
 ('5624', [('Rīta loks', ['Stīveri','Pullēni','Tautas nams','Anšpēteri','Līvu ciems','Bērziņi','Skola','Stīveri'], '07:35 07:45 07:49 07:54 08:00 08:06 08:15 08:20')]),
]
for num, ds in PDF_ROUTES:
    name, cat, pdf = META[num]
    dirs = []
    for dn, names, times in ds:
        anchor = (57.1535, 24.8547) if num == '3117' else (57.1029, 24.8249)
        loc = locate(names, anchor)
        sid = [cluster(n, l[0], l[1], 'public') if l else None for n, l in zip(names, loc)]
        dirs.append({'name': dn, 'stops': names, 'sid': sid, 'coords': [list(l) if l else None for l in loc],
                     'trips': [{'d': 'S', 'm': '12345', 'from': '', 't': times.split()}]})
    PUBLIC.append({'id': num, 'num': num, 'name': name, 'cat': cat, 'kind': 'public', 'pdf': U + pdf, 'src': 'sigulda.lv PDF',
                   'note': 'Kursē 1.09.–31.05. skolas dienās. Šī maršruta nav ATD atvērtajos datos - laiki no sigulda.lv PDF.', 'dirs': dirs})
order = ['3111','3112','3113','3117','5087','5591','5607','5610','5612','5624','6251','6255','6261','6321','6645','6876','7175']
PUBLIC.sort(key=lambda r: order.index(r['num']))

# ---------- skolēnu autobusi ----------
SCHOOL = json.load(open(B + 'school_final.json', encoding='utf-8'))
for r in SCHOOL:
    for d in r['dirs']:
        d['sid'] = [cluster(n, c[0], c[1], 'school') if c else None for n, c in zip(d['stops'], d['coords'])]

STOPS = [{'id': c['id'], 'n': c['name'], 'la': round(c['lat'], 5), 'lo': round(c['lng'], 5), 'k': ''.join(sorted(k[0] for k in c['kinds']))} for c in clusters]
for r in PUBLIC + SCHOOL:
    for d in r['dirs']:
        d['coords'] = [[round(x, 5) for x in c] if c else None for c in d['coords']]

# ---------- ceļu līnijas maršrutiem bez GTFS shape (3117, 5624, daļa variantu, skolēnu autobusi) ----------
# data/route_shapes.txt: "maršruta_id#virziens|garums_m|polyline" - maršrutēts pa OSM ceļiem caur pieturu koordinātām (OSRM),
# vienkāršots ar Douglas-Peucker 12 m. Ražošanā šīs līnijas ģenerē Azure plānotājs, saglabājot maršrutu.
RS = {}
for line in open(B + 'route_shapes.txt', encoding='utf-8'):
    if line.strip():
        k, ln, poly = line.rstrip('\n').split('|', 2); RS[k] = poly
stat = {'gtfs': 0, 'osrm': 0, 'none': 0}
for r in PUBLIC + SCHOOL:
    for i, d in enumerate(r['dirs']):
        if d.get('shapes'): d['shp'] = 'gtfs'; stat['gtfs'] += 1
        elif r['id'] + '#' + str(i) in RS: d['shapes'] = [RS[r['id'] + '#' + str(i)]]; d['shp'] = 'osrm'; stat['osrm'] += 1
        else: stat['none'] += 1
print('shapes', stat)
json.dump({'public': PUBLIC, 'school': SCHOOL, 'stops': STOPS}, open(B + 'data.json', 'w', encoding='utf-8'), ensure_ascii=False, separators=(',', ':'))
print('public', len(PUBLIC), 'trips', sum(len(t['trips']) for r in PUBLIC for t in r['dirs']), '| school', len(SCHOOL), '| stops', len(STOPS))
for r in PUBLIC: print(r['num'], [d['name'] for d in r['dirs']])
print('unlocated:', [(r['num'], n) for r in PUBLIC for d in r['dirs'] for n, s in zip(d['stops'], d['sid']) if s is None])
import os; print('bytes', os.path.getsize(B + 'data.json'))
