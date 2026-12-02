"""Saraksts ar pieturām, kurām nav koordinātu (nav ATD reģistrā / ģeoportālā).
Izvade: data/pieturas_bez_koordinatam.csv (UTF-8 ar BOM, atdalītājs ';' - atveras Excel LV lokalizācijā)."""
import json, csv, os
B = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'data')
D = json.load(open(os.path.join(B, 'data.json'), encoding='utf-8'))
rows = {}
for r in D['public'] + D['school']:
    lbl = (r.get('area', '') + ' ' + r['num']).strip() if r['kind'] == 'school' else 'Nr. ' + r['num']
    for d in r['dirs']:
        for i, (n, c) in enumerate(zip(d['stops'], d['coords'])):
            if c: continue
            prev = next((d['stops'][j] for j in range(i - 1, -1, -1) if d['coords'][j]), '')
            nxt = next((d['stops'][j] for j in range(i + 1, len(d['stops'])) if d['coords'][j]), '')
            times = sorted({t['t'][i] for t in d['trips'] if t['t'][i]})
            k = (n, r.get('area', '') or 'Sabiedriskais transports')
            e = rows.setdefault(k, {'routes': [], 'times': set(), 'ctx': set()})
            if lbl not in e['routes']: e['routes'].append(lbl)
            e['times'].update(times)
            e['ctx'].add((prev + ' → ' if prev else '') + '[' + n + ']' + (' → ' + nxt if nxt else ''))
out = os.path.join(B, 'pieturas_bez_koordinatam.csv')
with open(out, 'w', encoding='utf-8-sig', newline='') as f:
    w = csv.writer(f, delimiter=';')
    w.writerow(['Nr', 'Pieturas nosaukums', 'Teritorija', 'Maršruti', 'Laiki', 'Atrašanās maršrutā (iepriekšējā → [pietura] → nākamā)',
                'Platums (lat, piem. 57.15351)', 'Garums (lng, piem. 24.85465)', 'Piezīmes'])
    for n, (k, e) in enumerate(sorted(rows.items(), key=lambda x: (x[0][1], x[0][0])), 1):
        w.writerow([n, k[0], k[1], ', '.join(e['routes']), ', '.join(sorted(e['times'])), ' | '.join(sorted(e['ctx'])), '', '', ''])
print(out, len(rows))
