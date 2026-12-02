<?php
declare(strict_types=1);

namespace SigTr;

/** Ģeometrijas palīgfunkcijas: attālums, Google polyline (1e5), Douglas-Peucker vienkāršošana. */
final class Geo
{
    /** Attālums metros (vienkāršota formula, pietiekama < 100 km). */
    public static function dist(array $a, array $b): float
    {
        $dl = deg2rad($b[0] - $a[0]);
        $dn = deg2rad($b[1] - $a[1]) * cos(deg2rad(($a[0] + $b[0]) / 2));
        return 6371000 * sqrt($dl * $dl + $dn * $dn);
    }

    /** @param array<int,array{0:float,1:float}> $pts */
    public static function encode(array $pts): string
    {
        $out = '';
        $pa = 0;
        $pb = 0;
        foreach ($pts as $p) {
            $a = (int) round($p[0] * 1e5);
            $b = (int) round($p[1] * 1e5);
            foreach ([$a - $pa, $b - $pb] as $v) {
                $v = $v < 0 ? ~($v << 1) : ($v << 1);
                while ($v >= 0x20) {
                    $out .= chr((0x20 | ($v & 0x1f)) + 63);
                    $v >>= 5;
                }
                $out .= chr($v + 63);
            }
            $pa = $a;
            $pb = $b;
        }
        return $out;
    }

    /** @return array<int,array{0:float,1:float}> */
    public static function decode(string $s): array
    {
        $pts = [];
        $i = 0;
        $la = 0;
        $lo = 0;
        $n = strlen($s);
        while ($i < $n) {
            foreach ([0, 1] as $k) {
                $sh = 0;
                $r = 0;
                do {
                    if ($i >= $n) {
                        throw new \InvalidArgumentException('Bojāta polyline virkne.');
                    }
                    $b = ord($s[$i++]) - 63;
                    $r |= ($b & 0x1f) << $sh;
                    $sh += 5;
                } while ($b >= 0x20);
                $v = ($r & 1) ? ~($r >> 1) : ($r >> 1);
                if ($k === 0) {
                    $la += $v;
                } else {
                    $lo += $v;
                }
            }
            $pts[] = [$la / 1e5, $lo / 1e5];
        }
        return $pts;
    }

    /** Vai virkne ir derīga polyline (tikai ASCII 63-126 un dekodējama). */
    public static function validPolyline(string $s): bool
    {
        if ($s === '' || strlen($s) > 80000 || !preg_match('/^[\x3f-\x7e]+$/', $s)) {
            return false;
        }
        try {
            $p = self::decode($s);
        } catch (\InvalidArgumentException $e) {
            return false;
        }
        foreach ($p as $q) {
            if (abs($q[0]) > 90 || abs($q[1]) > 180) {
                return false;
            }
        }
        return count($p) >= 2;
    }

    /** Douglas-Peucker (metros). */
    public static function simplify(array $pts, float $tol = 12.0): array
    {
        $n = count($pts);
        if ($n < 3) {
            return $pts;
        }
        $keep = array_fill(0, $n, false);
        $keep[0] = $keep[$n - 1] = true;
        $st = [[0, $n - 1]];
        while ($st) {
            [$a, $b] = array_pop($st);
            $A = $pts[$a];
            $B = $pts[$b];
            $k = cos(deg2rad($A[0]));
            $bx = ($B[1] - $A[1]) * 111320 * $k;
            $by = ($B[0] - $A[0]) * 111320;
            $l2 = $bx * $bx + $by * $by;
            $dm = 0.0;
            $di = -1;
            for ($i = $a + 1; $i < $b; $i++) {
                $px = ($pts[$i][1] - $A[1]) * 111320 * $k;
                $py = ($pts[$i][0] - $A[0]) * 111320;
                $t = $l2 > 0 ? max(0, min(1, ($px * $bx + $py * $by) / $l2)) : 0;
                $d = hypot($px - $t * $bx, $py - $t * $by);
                if ($d > $dm) {
                    $dm = $d;
                    $di = $i;
                }
            }
            if ($di >= 0 && $dm > $tol) {
                $keep[$di] = true;
                $st[] = [$a, $di];
                $st[] = [$di, $b];
            }
        }
        $out = [];
        foreach ($pts as $i => $p) {
            if ($keep[$i]) {
                $out[] = $p;
            }
        }
        return $out;
    }
}
