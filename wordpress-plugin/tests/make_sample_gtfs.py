# Izveido GTFS paraugarhīvu testiem no reālā ATD izvilkuma (data/gtfs_*.txt).
# Kalendāri ir sintētiski, bet atbilst ATD struktūrai: X/S/H servisi, viens "vecs" serviss, kas beidzas 06.12.,
# un viens svešs maršruts ārpus saraksta (jāignorē).
import csv, io, os, zipfile, datetime
HERE = os.path.dirname(os.path.abspath(__file__))
D = os.path.join(HERE, '..', '..', 'data')
OUT = os.path.join(HERE, 'sample-gtfs.zip')

stops = {}
for l in open(os.path.join(D, 'gtfs_stops.txt'), encoding='utf-8').read().strip().split('\n'):
    i, n, ll = l.split('|'); la, lo = ll.split(','); stops[i] = (n, la, lo)

routes, trips, st, cal, cdates = {}, [], [], [], []
def day(s): return datetime.date(int(s[:4]), int(s[4:6]), int(s[6:]))
def rng(a, b):
    d = day(a)
    while d <= day(b):
        yield d; d += datetime.timedelta(days=1)
HOL = [('20261221', '20270103'), ('20270308', '20270314')]
def is_hol(d): return any(day(a) <= d <= day(b) for a, b in HOL)

tid = 0; cur = None
for l in open(os.path.join(D, 'gtfs_trips.txt'), encoding='utf-8').read().strip().split('\n'):
    f = l.split('|')
    if f[0] == 'P':
        num = f[1].rstrip('*'); agency = '62' if f[1].endswith('*') else '22'
        rid = agency + num; routes[rid] = (agency, num); cur = (rid, f[2], f[4].split(','))
        continue
    code, mask, frm, t0, dl = f
    tid += 1; t = 'T%d' % tid; sid = 'S%d' % tid
    trips.append((cur[0], sid, t, cur[1] or '0'))
    h, m = map(int, t0.split(':')); mins = [h * 60 + m]
    for x in dl.split(','): mins.append(mins[-1] + int(x))
    for seq, (s, mm) in enumerate(zip(cur[2], mins)):
        tt = '%02d:%02d:00' % divmod(mm, 60); st.append((t, tt, tt, s, seq + 1))
    days = ['1' if str(i) in mask else '0' for i in range(1, 8)]
    if code == 'S':
        cal.append((sid, *days, '20270315', '20270531'))
        for d in rng('20261201', '20270314'):
            if d.isoweekday() <= 5 and not is_hol(d): cdates.append((sid, d.strftime('%Y%m%d'), '1'))
    elif code == 'H':
        cal.append((sid, *days, '20261221', '20261231'))
        for d in ['20270101', '20270308', '20270309', '20270310']: cdates.append((sid, d, '1'))
    else:
        cal.append((sid, *days, frm or '20261201', '20270601'))
# vecais serviss (beidzas 06.12.) - jāizslēdz
tid += 1; trips.append(('223113', 'OLD', 'TOLD', '0')); cal.append(('OLD', '1', '1', '1', '1', '1', '0', '0', '20261201', '20261206'))
for seq, s in enumerate(['12219', '371', '15507']): st.append(('TOLD', '05:%02d:00' % (seq * 3), '05:%02d:00' % (seq * 3), s, seq + 1))
# svešs maršruts - jāignorē
routes['999999'] = ('99', '9999'); trips.append(('999999', 'S1', 'TX', '0'))

def w(rows, header):
    b = io.StringIO(); c = csv.writer(b, lineterminator='\n'); c.writerow(header); c.writerows(rows); return b.getvalue()
with zipfile.ZipFile(OUT, 'w', zipfile.ZIP_DEFLATED) as z:
    # ATD galvenēs ir atstarpes un BOM - tās testējam arī
    z.writestr('routes.txt', '﻿' + w([(r, a, n, 'X', '', '3') for r, (a, n) in routes.items()], ['route_id', ' agency_id', ' route_short_name', ' route_long_name', ' route_desc', ' route_type']))
    z.writestr('trips.txt', w(trips, ['route_id', ' service_id', ' trip_id', ' direction_id']))
    z.writestr('stop_times.txt', w(st, ['trip_id', 'arrival_time', 'departure_time', 'stop_id', 'stop_sequence']))
    z.writestr('stops.txt', w([(i, n, la, lo) for i, (n, la, lo) in stops.items()], ['stop_id', 'stop_name', 'stop_lat', 'stop_lon']))
    z.writestr('calendar.txt', w(cal, ['service_id', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'start_date', 'end_date']))
    z.writestr('calendar_dates.txt', w(cdates, ['service_id', 'date', 'exception_type']))
    # shapes.txt netiek lasīts; aizpilda arhīvu līdz >1 MB (importētāja minimālā izmēra pārbaude)
    zi = zipfile.ZipInfo('shapes.txt'); zi.compress_type = zipfile.ZIP_STORED
    z.writestr(zi, 'shape_id,shape_pt_lat\n' + os.urandom(700000).hex())
print('trips', len(trips), 'zip', os.path.getsize(OUT))
