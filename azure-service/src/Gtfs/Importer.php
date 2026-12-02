<?php
/**
 * ATD GTFS imports (Azure servisā).
 *
 * Plūsma: lejupielāde (tikai fiksēta ATD https adrese, bez pāradresācijām, ar izmēra ierobežojumu)
 * → ZIP nolasīšana straumē (bez izpakošanas uz diska) → Siguldas maršrutu atlase → reisu grupēšana
 * un virzienu apvienošana → ceļu līnijas no shapes.txt → rezultāts tiek saglabāts gtfs_snapshot tabulā.
 * Ja kāds solis neizdodas, iepriekšējais momentuzņēmums paliek spēkā.
 *
 * Algoritmi (virzienu apvienošana, klasifikācija) ir tie paši, kas tools/build_data.py un testos.
 */

declare(strict_types=1);

namespace SigTr\Gtfs;

use SigTr\Geo;

final class Importer {

	const SOURCE_URL    = 'https://www.atd.lv/sites/default/files/GTFS/gtfs-latvia-lv.zip';
	const MAX_ZIP       = 83886080;  // 80 MB.
	const MIN_ZIP       = 1048576;   // 1 MB.
	const MAX_ENTRY     = 52428800;  // 50 MB katram CSV (aizsardzība pret ZIP bumbu).
	const MAX_SHAPES    = 209715200; // 200 MB shapes.txt (lasa straumē, atmiņā tikai vajadzīgie punkti).
	const WINDOW_DAYS   = 120;
	const REPLACED_DAYS = 7;
	const CLUSTER_M     = 450;
	const SHAPE_TOL_M   = 12.0;
	/** Siguldas novada aptuvenās robežas: maršrutam jābūt vismaz vienai pieturai tajās. */
	const BBOX = array( 56.93, 24.45, 57.40, 25.35 );

	/** @var string[] Maršrutu numuri. */
	private $routes;
	/** @var array<int,array{0:string,1:string}> Skolēnu brīvdienas (Ymd). */
	private $holidays;
	/** @var array<string,array{name:string,cat:string,pdf:string}> */
	private $meta;
	/** @var array<string,array> */
	private $key_groups = array();
	/** @var string */
	private $source;

	/**
	 * @param string[] $routes   Maršrutu numuri.
	 * @param array    $holidays [[Ymd, Ymd], ...].
	 * @param array    $meta     Maršrutu nosaukumi/kategorijas/PDF pēc numura.
	 * @param string   $source   ZIP ceļš testiem; tukšs = lejupielādēt no ATD.
	 */
	public function __construct( array $routes, array $holidays, array $meta, string $source = '' ) {
		$this->routes   = $routes;
		$this->holidays = $holidays;
		$this->meta     = $meta;
		$this->source   = $source;
	}

	/**
	 * @return array{routes:array,stats:array,sha256:string}
	 */
	public function run(): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new \RuntimeException( 'Serverī nav PHP zip paplašinājuma.' );
		}
		$path = '' !== $this->source ? $this->source : $this->download();
		try {
			$sha    = (string) hash_file( 'sha256', $path );
			$routes = $this->build_public( $path );
		} finally {
			if ( '' === $this->source ) {
				@unlink( $path );
			}
		}
		$trips = 0;
		$dirs  = 0;
		$shp   = 0;
		foreach ( $routes as $r ) {
			foreach ( $r['dirs'] as $d ) {
				++$dirs;
				$trips += count( $d['trips'] );
				$shp   += empty( $d['shapes'] ) ? 0 : 1;
			}
		}
		if ( count( $routes ) < 10 || $trips < 80 ) {
			throw new \RuntimeException( 'Pārāk maz datu (' . count( $routes ) . ' maršruti, ' . $trips . ' reisi). Iepriekšējie dati saglabāti.' );
		}
		return array( 'routes' => $routes, 'sha256' => $sha, 'stats' => array( 'routes' => count( $routes ), 'dirs' => $dirs, 'trips' => $trips, 'dirs_with_shape' => $shp ) );
	}

	/** Lejupielādē GTFS ZIP pagaidu failā (curl, tikai https, bez pāradresācijām, ar izmēra limitu). */
	private function download(): string {
		$tmp = tempnam( sys_get_temp_dir(), 'gtfs' );
		if ( false === $tmp ) {
			throw new \RuntimeException( 'Neizdevās izveidot pagaidu failu.' );
		}
		$fh = fopen( $tmp, 'wb' );
		$ch = curl_init( self::SOURCE_URL );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_FILE            => $fh,
				CURLOPT_FOLLOWLOCATION  => false,
				CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
				CURLOPT_SSL_VERIFYPEER  => true,
				CURLOPT_SSL_VERIFYHOST  => 2,
				CURLOPT_CONNECTTIMEOUT  => 20,
				CURLOPT_TIMEOUT         => 300,
				CURLOPT_USERAGENT       => 'SiguldaTransports-Azure/1.0',
				CURLOPT_NOPROGRESS      => false,
				CURLOPT_XFERINFOFUNCTION => function ( $c, $dl_total, $dl_now ) {
					return $dl_now > self::MAX_ZIP ? 1 : 0; // Pārtrauc, ja pārsniegts limits.
				},
			)
		);
		$ok   = curl_exec( $ch );
		$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
		$err  = curl_error( $ch );
		curl_close( $ch );
		fclose( $fh );
		$size = (int) filesize( $tmp );
		if ( ! $ok || 200 !== $code || $size < self::MIN_ZIP || $size >= self::MAX_ZIP ) {
			@unlink( $tmp );
			throw new \RuntimeException( 'Lejupielāde neizdevās (HTTP ' . $code . ', ' . $size . ' B' . ( $err ? ', ' . $err : '' ) . ').' );
		}
		$f     = fopen( $tmp, 'rb' );
		$magic = fread( $f, 4 );
		fclose( $f );
		if ( "PK\x03\x04" !== $magic ) {
			@unlink( $tmp );
			throw new \RuntimeException( 'Lejupielādētais fails nav ZIP arhīvs.' );
		}
		return $tmp;
	}

	/**
	 * Nolasa vienu CSV failu no ZIP (tikai pēc precīza nosaukuma, bez izpakošanas uz diska).
	 *
	 * @param ZipArchive    $zip    Arhīvs.
	 * @param string        $name   Faila nosaukums.
	 * @param callable|null $filter Rindas filtrs (saņem asociatīvu masīvu).
	 * @return array<int,array<string,string>>
	 * @throws \RuntimeException Ja fails trūkst vai ir pārāk liels.
	 */
	private function read_csv( \ZipArchive $zip, $name, $filter = null, $limit = self::MAX_ENTRY ) {
		$st = $zip->statName( $name );
		if ( false === $st ) {
			throw new \RuntimeException( 'GTFS arhīvā trūkst ' . $name . '.' );
		}
		if ( $st['size'] > $limit ) {
			throw new \RuntimeException( $name . ' ir pārāk liels.' );
		}
		$stream = $zip->getStream( $name );
		if ( ! $stream ) {
			throw new \RuntimeException( 'Neizdevās nolasīt ' . $name . '.' );
		}
		$rows   = array();
		$header = null;
		$read   = 0;
		while ( ( $line = fgets( $stream ) ) !== false ) {
			$read += strlen( $line );
			if ( $read > $limit ) {
				throw new \RuntimeException( $name . ' pārsniedz atļauto apjomu.' );
			}
			$line = rtrim( $line, "\r\n" );
			if ( '' === $line ) {
				continue;
			}
			$cells = str_getcsv( $line, ',', '"', '' );
			if ( null === $header ) {
				$cells[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $cells[0] );
				$header   = array_map( 'trim', $cells );
				continue;
			}
			$row = array();
			foreach ( $header as $i => $h ) {
				$row[ $h ] = isset( $cells[ $i ] ) ? trim( (string) $cells[ $i ] ) : '';
			}
			if ( null === $filter || $filter( $row ) ) {
				$rows[] = $row;
			}
		}
		fclose( $stream );
		return $rows;
	}

	/**
	 * Sabiedriskā transporta maršruti no GTFS, ar ceļu līnijām.
	 */
	private function build_public( string $zip_path ): array {
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path, \ZipArchive::RDONLY ) ) {
			throw new \RuntimeException( 'Neizdevās atvērt GTFS arhīvu.' );
		}
		try {
			$wanted = array_flip( $this->routes );
			$routes = $this->read_csv( $zip, 'routes.txt', function ( $r ) use ( $wanted ) { return isset( $wanted[ $r['route_short_name'] ] ); } );
			$rid    = array();
			foreach ( $routes as $r ) {
				$rid[ $r['route_id'] ] = $r;
			}
			$trips = $this->read_csv( $zip, 'trips.txt', function ( $t ) use ( $rid ) { return isset( $rid[ $t['route_id'] ] ); } );
			$tid   = array();
			$svc   = array();
			$shid  = array();
			foreach ( $trips as $t ) {
				$tid[ $t['trip_id'] ]    = $t;
				$svc[ $t['service_id'] ] = true;
				if ( ! empty( $t['shape_id'] ) ) {
					$shid[ $t['shape_id'] ] = true;
				}
			}
			$st = array();
			foreach ( $this->read_csv( $zip, 'stop_times.txt', function ( $s ) use ( $tid ) { return isset( $tid[ $s['trip_id'] ] ); } ) as $s ) {
				$st[ $s['trip_id'] ][] = $s;
			}
			$need = array();
			foreach ( $st as $list ) {
				foreach ( $list as $s ) {
					$need[ $s['stop_id'] ] = true;
				}
			}
			$stops = array();
			foreach ( $this->read_csv( $zip, 'stops.txt', function ( $s ) use ( $need ) { return isset( $need[ $s['stop_id'] ] ); } ) as $s ) {
				$stops[ $s['stop_id'] ] = array( $s['stop_name'], (float) $s['stop_lat'], (float) $s['stop_lon'] );
			}
			$cal = array();
			foreach ( $this->read_csv( $zip, 'calendar.txt', function ( $c ) use ( $svc ) { return isset( $svc[ $c['service_id'] ] ); } ) as $c ) {
				$cal[ $c['service_id'] ] = $c;
			}
			$ex = array();
			foreach ( $this->read_csv( $zip, 'calendar_dates.txt', function ( $c ) use ( $svc ) { return isset( $svc[ $c['service_id'] ] ); } ) as $c ) {
				$ex[ $c['service_id'] ][ '1' === $c['exception_type'] ? 'add' : 'rem' ][ $c['date'] ] = true;
			}
			// Ceļu līnijas: shapes.txt ir liels (~100 MB), tāpēc lasa straumē un patur tikai vajadzīgos shape_id.
			$shape_pts = array();
			if ( $shid && false !== $zip->statName( 'shapes.txt' ) ) {
				foreach ( $this->read_csv( $zip, 'shapes.txt', function ( $s ) use ( $shid ) { return isset( $shid[ $s['shape_id'] ] ); }, self::MAX_SHAPES ) as $s ) {
					$shape_pts[ $s['shape_id'] ][ (int) $s['shape_pt_sequence'] ] = array( (float) $s['shape_pt_lat'], (float) $s['shape_pt_lon'] );
				}
			}
		} finally {
			$zip->close();
		}
		if ( ! $routes || ! $trips ) {
			throw new \RuntimeException( 'GTFS datos nav atrasts neviens no norādītajiem maršrutiem.' );
		}

		$tz      = new \DateTimeZone( 'Europe/Riga' );
		$soon    = (int) ( new \DateTimeImmutable( '+' . self::REPLACED_DAYS . ' days', $tz ) )->format( 'Ymd' );
		$window  = $this->window_dates();
		$classes = $this->classifier( $window );
		$rows    = array();
		foreach ( $trips as $t ) {
			$sid = $t['service_id'];
			if ( ! isset( $cal[ $sid ], $st[ $t['trip_id'] ] ) ) {
				continue;
			}
			$c      = $cal[ $sid ];
			$e      = isset( $ex[ $sid ] ) ? $ex[ $sid ] : array();
			$active = $this->active_dates( $c, $e, $window );
			if ( ! $active || (int) $c['end_date'] < $soon ) {
				continue;
			}
			$mask = '';
			foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $i => $dn ) {
				if ( isset( $c[ $dn ] ) && '1' === $c[ $dn ] ) {
					$mask .= (string) ( $i + 1 );
				}
			}
			if ( '' === $mask ) {
				continue;
			}
			$code = $classes( $mask, $active, $c, $e );
			$from = ( 'X' === $code && (int) $c['start_date'] > $soon ) ? $c['start_date'] : '';

			$list = $st[ $t['trip_id'] ];
			usort( $list, function ( $a, $b ) { return (int) $a['stop_sequence'] - (int) $b['stop_sequence']; } );
			$ids   = array();
			$times = array();
			foreach ( $list as $s ) {
				if ( ! isset( $stops[ $s['stop_id'] ] ) ) {
					continue 2;
				}
				$tm = '' !== $s['departure_time'] ? $s['departure_time'] : $s['arrival_time'];
				if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $tm, $m ) ) {
					continue 2;
				}
				$ids[]   = $s['stop_id'];
				$times[] = sprintf( '%02d:%s', (int) $m[1], $m[2] );
			}
			$route  = $rid[ $t['route_id'] ];
			$rows[] = array(
				'num'   => $route['route_short_name'],
				'key'   => $route['route_short_name'] . '|' . $route['agency_id'] . '|' . $t['direction_id'] . '|' . implode( ',', $ids ),
				'ids'   => $ids,
				'shape' => isset( $t['shape_id'] ) ? $t['shape_id'] : '',
				'trip'  => array( 'd' => $code, 'm' => $mask, 'from' => $from, 't' => $times ),
			);
		}
		usort( $rows, function ( $a, $b ) { return strcmp( $a['key'], $b['key'] ) ?: strcmp( $a['trip']['t'][0], $b['trip']['t'][0] ); } );

		$by = array();
		foreach ( $rows as $row ) {
			if ( ! $this->in_bbox_any( $row['ids'], $stops ) ) {
				continue;
			}
			$by[ $row['num'] ][ $row['key'] ]['ids']     = $row['ids'];
			$by[ $row['num'] ][ $row['key'] ]['trips'][] = $row['trip'];
			if ( '' !== $row['shape'] ) {
				$by[ $row['num'] ][ $row['key'] ]['shapes'][ $row['shape'] ] = true;
			}
		}

		$out = array();
		foreach ( $by as $num => $patterns ) {
			$num  = (string) $num;
			$m    = isset( $this->meta[ $num ] ) ? $this->meta[ $num ] : array( 'name' => 'Maršruts ' . $num, 'cat' => 'parish', 'pdf' => '' );
			$dirs = array();
			foreach ( $patterns as $p ) {
				$names  = array();
				$coords = array();
				foreach ( $p['ids'] as $i ) {
					$names[]  = $stops[ $i ][0];
					$coords[] = array( $stops[ $i ][1], $stops[ $i ][2] );
				}
				$dirs[] = array( 'name' => '', 'stops' => $names, 'coords' => $coords, 'trips' => $p['trips'], 'shape' => $this->pattern_shape( isset( $p['shapes'] ) ? array_keys( $p['shapes'] ) : array(), $shape_pts ) );
			}
			$out[] = array(
				'id'   => $num,
				'num'  => $num,
				'name' => $m['name'],
				'cat'  => $m['cat'],
				'kind' => 'public',
				'pdf'  => $m['pdf'],
				'src'  => 'ATD GTFS',
				'note' => '',
				'dirs' => $this->merge_dirs( $dirs ),
			);
		}
		return $out;
	}

	/** Patterna ceļa līnija: garākā (visvairāk punktu) no tā reisu shape_id, vienkāršota un kodēta. */
	private function pattern_shape( array $ids, array $shape_pts ): string {
		$best = null;
		foreach ( $ids as $id ) {
			if ( isset( $shape_pts[ $id ] ) && ( null === $best || count( $shape_pts[ $id ] ) > count( $best ) ) ) {
				$best = $shape_pts[ $id ];
			}
		}
		if ( ! $best || count( $best ) < 2 ) {
			return '';
		}
		ksort( $best );
		return Geo::encode( Geo::simplify( array_values( $best ), self::SHAPE_TOL_M ) );
	}

	/* ------------------------------------------------------------------ */
	/* Kalendārs                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Datumi (Ymd) no šodienas WINDOW_DAYS dienu garumā ar nedēļas dienu (1-7).
	 *
	 * @return array<string,int>
	 */
	private function window_dates() {
		$tz  = new \DateTimeZone( 'Europe/Riga' );
		$d   = new \DateTimeImmutable( 'today', $tz );
		$res = array();
		for ( $i = 0; $i <= self::WINDOW_DAYS; $i++ ) {
			$x                       = $d->modify( '+' . $i . ' days' );
			$res[ $x->format( 'Ymd' ) ] = (int) $x->format( 'N' );
		}
		return $res;
	}

	/**
	 * Servisa aktīvās dienas logā.
	 *
	 * @param array $c      calendar.txt rinda.
	 * @param array $e      Izņēmumi ['add'=>[], 'rem'=>[]].
	 * @param array $window Logs.
	 * @return string[]
	 */
	private function active_dates( $c, $e, $window ) {
		$days = array( 1 => 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
		$res  = array();
		foreach ( $window as $date => $dow ) {
			$on = $date >= $c['start_date'] && $date <= $c['end_date'] && '1' === $c[ $days[ $dow ] ];
			if ( isset( $e['add'][ $date ] ) ) {
				$on = true;
			}
			if ( isset( $e['rem'][ $date ] ) ) {
				$on = false;
			}
			if ( $on ) {
				$res[] = (string) $date;
			}
		}
		return $res;
	}

	/**
	 * Atgriež funkciju, kas klasificē servisu: X (parasts), S (tikai skolas dienās), H (tikai skolēnu brīvdienās).
	 * Ja administrators ir norādījis skolēnu brīvdienu periodus, klasifikācija notiek pēc tiem;
	 * citādi tiek izmantota piesardzīga heiristika pēc calendar_dates.
	 *
	 * @param array $window Logs.
	 * @return callable
	 */
	private function classifier( $window ) {
		$periods  = $this->holidays;
		$hol_days = array();
		$sch_days = array();
		foreach ( $window as $date => $dow ) {
			if ( $dow > 5 ) {
				continue;
			}
			$is_hol = false;
			foreach ( $periods as $p ) {
				if ( $date >= $p[0] && $date <= $p[1] ) {
					$is_hol = true;
					break;
				}
			}
			if ( $is_hol ) {
				$hol_days[ (string) $date ] = true;
			} else {
				$sch_days[ (string) $date ] = true;
			}
		}
		$use_periods = $periods && $hol_days && $sch_days;

		return function ( $mask, $active, $c, $e ) use ( $use_periods, $hol_days, $sch_days ) {
			if ( ! preg_match( '/[1-5]/', $mask ) ) {
				return 'X';
			}
			if ( $use_periods ) {
				$on_hol = false;
				$on_sch = false;
				foreach ( $active as $d ) {
					if ( isset( $hol_days[ $d ] ) ) {
						$on_hol = true;
					} elseif ( isset( $sch_days[ $d ] ) ) {
						$on_sch = true;
					}
				}
				if ( $on_sch && ! $on_hol ) {
					return 'S';
				}
				if ( $on_hol && ! $on_sch ) {
					return 'H';
				}
				return 'X';
			}
			// Heiristika bez brīvdienu kalendāra.
			$adds = isset( $e['add'] ) ? count( $e['add'] ) : 0;
			$span = ( strtotime( $c['end_date'] ) - strtotime( $c['start_date'] ) ) / 86400;
			if ( '12345' === $mask && $adds >= 20 ) {
				return 'S';
			}
			if ( '12345' === $mask && $adds > 0 && $span <= 31 ) {
				return 'H';
			}
			return 'X';
		};
	}

	/* ------------------------------------------------------------------ */
	/* Virzieni un pieturas                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Vai kāda pietura ir Siguldas novada robežās.
	 *
	 * @param string[] $ids   Pieturu ID.
	 * @param array    $stops Pieturas.
	 * @return bool
	 */
	private function in_bbox_any( $ids, $stops ) {
		foreach ( $ids as $i ) {
			$s = $stops[ $i ];
			if ( $s[1] >= self::BBOX[0] && $s[1] <= self::BBOX[2] && $s[2] >= self::BBOX[1] && $s[2] <= self::BBOX[3] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Virziena nosaukums. Nelokam: "Pirmā → Pēdējā". Lokam: abās loka pusēs tālākā pietura no sākuma,
	 * lai pretējie virzieni atšķirtos, piem. "Siguldas AO → Laurenči → Institūta iela → Siguldas AO".
	 *
	 * @param string[] $names  Nosaukumi.
	 * @param array    $coords Koordinātas.
	 * @return string
	 */
	private function dir_label( $names, $coords ) {
		$n     = count( $names );
		$first = $names[0];
		$last  = $names[ $n - 1 ];
		if ( $first !== $last ) {
			return $first . ' → ' . $last;
		}
		$far = function ( $lo, $hi ) use ( $names, $coords, $first ) {
			$best = null;
			$bd   = -1;
			for ( $i = $lo; $i < $hi; $i++ ) {
				if ( empty( $coords[ $i ] ) || $names[ $i ] === $first ) {
					continue;
				}
				$d = self::dist( $coords[0], $coords[ $i ] );
				if ( $d > $bd ) {
					$bd   = $d;
					$best = $i;
				}
			}
			return $best;
		};
		$pts = array();
		foreach ( array( $far( 1, intdiv( $n, 2 ) + 1 ), $far( intdiv( $n, 2 ), $n - 1 ) ) as $i ) {
			if ( null !== $i ) {
				$pts[] = $names[ $i ];
			}
		}
		if ( 2 === count( $pts ) && $pts[0] === $pts[1] ) {
			$pts = array( $pts[0] );
		}
		return implode( ' → ', array_merge( array( $first ), $pts, array( $last ) ) );
	}

	/**
	 * Grupē patternus virzienos: tie paši galapunkti un >= 60 % kopīgu pieturu tajā pašā secībā.
	 * Pretēji loki (tās pašas pieturas pretējā secībā) paliek atsevišķi.
	 *
	 * @param array $dirs Patterni.
	 * @return array<int,array>
	 */
	private function group_patterns( $dirs ) {
		usort( $dirs, function ( $a, $b ) { return count( $a['stops'] ) - count( $b['stops'] ); } );
		$groups = array();
		foreach ( $dirs as $d ) {
			$kd     = $this->keys( $d['stops'], $d['coords'] );
			$placed = false;
			foreach ( $groups as &$g ) {
				$kc = $this->keys( $g[0]['stops'], $g[0]['coords'] );
				if ( $kc[0] === $kd[0] && end( $kc ) === end( $kd )
					&& self::lcs_len( $kc, $kd ) >= 0.6 * min( count( $kc ), count( $kd ) ) ) {
					$g[]    = $d;
					$placed = true;
					break;
				}
			}
			unset( $g );
			if ( ! $placed ) {
				$groups[] = array( $d );
			}
		}
		return $groups;
	}

	/**
	 * LCS garums.
	 *
	 * @param string[] $a Secība.
	 * @param string[] $b Secība.
	 * @return int
	 */
	private static function lcs_len( $a, $b ) {
		$n = count( $a );
		$m = count( $b );
		$l = array_fill( 0, $n + 1, array_fill( 0, $m + 1, 0 ) );
		for ( $i = $n - 1; $i >= 0; $i-- ) {
			for ( $j = $m - 1; $j >= 0; $j-- ) {
				$l[ $i ][ $j ] = $a[ $i ] === $b[ $j ] ? $l[ $i + 1 ][ $j + 1 ] + 1 : max( $l[ $i + 1 ][ $j ], $l[ $i ][ $j + 1 ] );
			}
		}
		return $l[0][0];
	}

	/**
	 * Apvieno viena virziena patternus vienā pieturu secībā (LCS).
	 *
	 * @param array $dirs Virzieni.
	 * @return array
	 */
	private function merge_dirs( $dirs ) {
		$res = array();
		foreach ( $this->group_patterns( $dirs ) as $ds ) {
			$name = $this->dir_label( $ds[0]['stops'], $ds[0]['coords'] );
			usort( $ds, function ( $a, $b ) { return count( $b['stops'] ) - count( $a['stops'] ); } );
			$shapes = array();
			foreach ( $ds as $x ) {
				if ( ! empty( $x['shape'] ) && ! in_array( $x['shape'], $shapes, true ) ) {
					$shapes[] = $x['shape'];
				}
			}
			$m     = array( 'stops' => $ds[0]['stops'], 'coords' => $ds[0]['coords'] );
			$trips = $ds[0]['trips'];
			$n     = count( $ds );
			for ( $k = 1; $k < $n; $k++ ) {
				$d     = $ds[ $k ];
				$keysm = $this->keys( $m['stops'], $m['coords'] );
				$keysd = $this->keys( $d['stops'], $d['coords'] );
				$al    = self::lcs_align( $keysm, $keysd );
				$nm    = array( 'stops' => array(), 'coords' => array() );
				$mi    = array();
				$dj    = array();
				foreach ( $al as $a ) {
					list( $kind, $i, $j ) = $a;
					$idx = count( $nm['stops'] );
					if ( 's' === $kind ) {
						$nm['stops'][]  = $d['stops'][ $j ];
						$nm['coords'][] = $d['coords'][ $j ];
					} else {
						$nm['stops'][]  = $m['stops'][ $i ];
						$nm['coords'][] = $m['coords'][ $i ];
					}
					if ( null !== $i ) {
						$mi[ $i ] = $idx;
					}
					if ( null !== $j ) {
						$dj[ $j ] = $idx;
					}
				}
				$len = count( $nm['stops'] );
				$nt  = array();
				foreach ( $trips as $t ) {
					$a = array_fill( 0, $len, null );
					foreach ( $t['t'] as $i => $v ) {
						$a[ $mi[ $i ] ] = $v;
					}
					$t['t'] = $a;
					$nt[]   = $t;
				}
				foreach ( $d['trips'] as $t ) {
					$a = array_fill( 0, $len, null );
					foreach ( $t['t'] as $j => $v ) {
						$a[ $dj[ $j ] ] = $v;
					}
					$t['t'] = $a;
					$nt[]   = $t;
				}
				$m     = $nm;
				$trips = $nt;
			}
			usort( $trips, function ( $a, $b ) { return strcmp( self::first_time( $a ), self::first_time( $b ) ); } );
			$o = array( 'name' => $name, 'stops' => $m['stops'], 'coords' => $m['coords'], 'trips' => $trips );
			if ( $shapes ) {
				$o['shapes'] = array_slice( $shapes, 0, 8 );
				$o['shp']    = 'gtfs';
			}
			$res[] = $o;
		}
		usort(
			$res,
			function ( $a, $b ) {
				$sa = 0 === strpos( $a['name'], 'Siguldas AO' ) ? 0 : 1;
				$sb = 0 === strpos( $b['name'], 'Siguldas AO' ) ? 0 : 1;
				if ( $sa !== $sb ) {
					return $sa - $sb;
				}
				return strcmp( self::min_time( $a ), self::min_time( $b ) );
			}
		);
		$seen = array();
		foreach ( $res as &$d ) {
			$seen[ $d['name'] ] = isset( $seen[ $d['name'] ] ) ? $seen[ $d['name'] ] + 1 : 1;
			if ( $seen[ $d['name'] ] > 1 ) {
				$d['name'] .= ' · ' . $seen[ $d['name'] ] . '. variants';
			}
		}
		unset( $d );
		return $res;
	}

	/**
	 * Pieturu salīdzināšanas atslēgas: vienāda nosaukuma tuvas pieturas saņem vienu atslēgu.
	 *
	 * @param string[] $names  Nosaukumi.
	 * @param array    $coords Koordinātas.
	 * @return string[]
	 */
	private function keys( $names, $coords ) {
		$k = array();
		foreach ( $names as $i => $n ) {
			$c   = $coords[ $i ];
			$nn  = self::norm( $n );
			$key = $nn . '@?';
			if ( $c ) {
				// Vienāds nosaukums un < CLUSTER_M no grupas pirmās pieturas = viena pietura (piem., ceļa abas puses).
				if ( ! isset( $this->key_groups[ $nn ] ) ) {
					$this->key_groups[ $nn ] = array();
				}
				$found = null;
				foreach ( $this->key_groups[ $nn ] as $gi => $anchor ) {
					if ( self::dist( $anchor, $c ) < self::CLUSTER_M ) {
						$found = $gi;
						break;
					}
				}
				if ( null === $found ) {
					$this->key_groups[ $nn ][] = $c;
					$found                     = count( $this->key_groups[ $nn ] ) - 1;
				}
				$key = $nn . '@' . $found;
			}
			$k[] = $key;
		}
		return $k;
	}

	/**
	 * LCS izlīdzināšana.
	 *
	 * @param string[] $a Pirmā secība.
	 * @param string[] $b Otrā secība.
	 * @return array<int,array{0:string,1:?int,2:?int}>
	 */
	private static function lcs_align( $a, $b ) {
		$n = count( $a );
		$m = count( $b );
		$l = array_fill( 0, $n + 1, array_fill( 0, $m + 1, 0 ) );
		for ( $i = $n - 1; $i >= 0; $i-- ) {
			for ( $j = $m - 1; $j >= 0; $j-- ) {
				$l[ $i ][ $j ] = $a[ $i ] === $b[ $j ] ? $l[ $i + 1 ][ $j + 1 ] + 1 : max( $l[ $i + 1 ][ $j ], $l[ $i ][ $j + 1 ] );
			}
		}
		$out = array();
		$i   = 0;
		$j   = 0;
		while ( $i < $n && $j < $m ) {
			if ( $a[ $i ] === $b[ $j ] ) {
				$out[] = array( 'b', $i++, $j++ );
			} elseif ( $l[ $i + 1 ][ $j ] >= $l[ $i ][ $j + 1 ] ) {
				$out[] = array( 'm', $i++, null );
			} else {
				$out[] = array( 's', null, $j++ );
			}
		}
		for ( ; $i < $n; $i++ ) {
			$out[] = array( 'm', $i, null );
		}
		for ( ; $j < $m; $j++ ) {
			$out[] = array( 's', null, $j );
		}
		return $out;
	}

	/**
	 * Normalizēts pieturas nosaukums salīdzināšanai.
	 *
	 * @param string $n Nosaukums.
	 * @return string
	 */
	private static function norm( $n ) {
		$n = trim( (string) preg_replace( '/\s*\(.*?\)/u', '', $n ) );
		$n = mb_strtolower( $n, 'UTF-8' );
		$n = str_replace( 'pagr.', 'pagrieziens', $n );
		return class_exists( 'Normalizer' ) ? (string) \Normalizer::normalize( $n, \Normalizer::FORM_C ) : $n;
	}

	/**
	 * Attālums metros (vienkāršota formula, pietiekama < 50 km).
	 *
	 * @param array $a [lat, lng].
	 * @param array $b [lat, lng].
	 * @return float
	 */
	private static function dist( $a, $b ) {
		$dl = deg2rad( $b[0] - $a[0] );
		$dn = deg2rad( $b[1] - $a[1] ) * cos( deg2rad( $a[0] ) );
		return 6371000 * sqrt( $dl * $dl + $dn * $dn );
	}

	/**
	 * Pirmais laiks reisā.
	 *
	 * @param array $t Reiss.
	 * @return string
	 */
	private static function first_time( $t ) {
		foreach ( $t['t'] as $v ) {
			if ( $v ) {
				return $v;
			}
		}
		return '99:99';
	}

	/**
	 * Agrākais reiss virzienā.
	 *
	 * @param array $d Virziens.
	 * @return string
	 */
	private static function min_time( $d ) {
		$m = '99:99';
		foreach ( $d['trips'] as $t ) {
			$f = self::first_time( $t );
			if ( strcmp( $f, $m ) < 0 ) {
				$m = $f;
			}
		}
		return $m;
	}

}
