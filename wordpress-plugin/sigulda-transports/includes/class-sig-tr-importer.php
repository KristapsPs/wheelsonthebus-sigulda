<?php
/**
 * ATD GTFS imports → data.json.
 *
 * Plūsma: lejupielāde (tikai fiksēta ATD https adrese) → ZIP nolasīšana atmiņā (bez izpakošanas uz diska)
 * → Siguldas maršrutu atlase → reisu grupēšana un virzienu apvienošana → apvienošana ar manuālajiem
 * un skolēnu datiem → validācija → atomāra ierakstīšana uploads mapē.
 * Ja kāds solis neizdodas, iepriekšējais data.json paliek neskarts.
 *
 * @package Sigulda_Transports
 */

defined( 'ABSPATH' ) || exit;

/**
 * GTFS importētājs.
 */
final class Sig_Tr_Importer {

	const SOURCE_URL   = 'https://www.atd.lv/sites/default/files/GTFS/gtfs-latvia-lv.zip';
	const STATE_OPTION = 'sig_tr_state';
	const LOCK         = 'sig_tr_import_lock';
	const MAX_ZIP      = 83886080;  // 80 MB.
	const MIN_ZIP      = 1048576;   // 1 MB.
	const MAX_ENTRY    = 52428800;  // 50 MB katram nolasāmajam failam (aizsardzība pret ZIP bumbu).
	const WINDOW_DAYS  = 120;       // Reisi, kas kursē tuvāko 120 dienu laikā.
	const REPLACED_DAYS = 7;        // Servisi, kas beidzas ātrāk par 7 dienām, uzskatāmi par aizstātiem.
	const CLUSTER_M    = 450;       // Vienāda nosaukuma pieturas tuvāk par 450 m = viena kartes pietura.
	/** Siguldas novada aptuvenās robežas: maršrutam jābūt vismaz vienai pieturai tajās. */
	const BBOX = array( 56.93, 24.45, 57.40, 25.35 );

	/** @var array Kartes pieturu klasteri. */
	private $clusters = array();
	/** @var array<string,array> Pieturu grupas virzienu salīdzināšanai. */
	private $key_groups = array();
	/** @var array<string,int> */
	private $today;

	/**
	 * Palaiž importu ar slēdzeni. Atgriež rezultātu masīvu.
	 *
	 * @param string $trigger 'cron' vai 'manual'.
	 * @return array{ok:bool,message:string}
	 */
	public static function run( $trigger = 'cron' ) {
		if ( get_transient( self::LOCK ) ) {
			return array( 'ok' => false, 'message' => 'Imports jau notiek.' );
		}
		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
		$state = (array) get_option( self::STATE_OPTION, array() );
		$state['last_attempt'] = time();
		$state['last_trigger'] = 'manual' === $trigger ? 'manual' : 'cron';

		try {
			$imp    = new self();
			$result = $imp->import();
			$state['last_success'] = time();
			$state['last_error']   = '';
			$state['counts']       = $result;
			$out = array( 'ok' => true, 'message' => sprintf( 'Atjaunots: %d sabiedriskā transporta un %d skolēnu maršruti, %d reisi.', $result['public'], $result['school'], $result['trips'] ) );
		} catch ( Throwable $e ) {
			// Kļūdas teksts tiek glabāts bez ceļiem un tiek attēlots tikai administratoram (esc_html).
			$state['last_error'] = mb_substr( preg_replace( '#(/[^\s]+)+#', '[ceļš]', $e->getMessage() ), 0, 300 );
			$out = array( 'ok' => false, 'message' => 'Imports neizdevās: ' . $state['last_error'] );
		}
		update_option( self::STATE_OPTION, $state, false );
		delete_transient( self::LOCK );
		return $out;
	}

	/**
	 * Galvenais imports.
	 *
	 * @return array{public:int,school:int,trips:int,stops:int}
	 * @throws RuntimeException Ja kāds solis neizdodas.
	 */
	public function import() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException( 'Serverī nav PHP ZipArchive paplašinājuma.' );
		}
		$this->today = (int) wp_date( 'Ymd' );
		$zip_path    = $this->download();
		try {
			$public = $this->build_public( $zip_path );
		} finally {
			wp_delete_file( $zip_path );
		}

		$manual = $this->load_bundled( 'manual-routes.json' );
		$school = $this->load_bundled( 'school-routes.json' );

		// Klasterēšanas secība: GTFS → manuālie → skolēnu (tāda pati kā tools/build_data.py).
		foreach ( $public as &$r ) {
			foreach ( $r['dirs'] as &$d ) {
				$d['sid'] = $this->cluster_list( $d['stops'], $d['coords'], 'public' );
			}
		}
		unset( $r, $d );
		foreach ( array( &$manual, &$school ) as &$set ) {
			foreach ( $set as &$r ) {
				foreach ( $r['dirs'] as &$d ) {
					$d['sid'] = $this->cluster_list( $d['stops'], $d['coords'], 'school' === $r['kind'] ? 'school' : 'public' );
				}
			}
		}
		unset( $set, $r, $d );

		$all_public = array_merge( $public, $manual );
		$order      = Sig_Tr_Settings::route_numbers();
		usort(
			$all_public,
			function ( $a, $b ) use ( $order ) {
				$ia = array_search( $a['num'], $order, true );
				$ib = array_search( $b['num'], $order, true );
				$ia = false === $ia ? 999 : $ia;
				$ib = false === $ib ? 999 : $ib;
				return $ia === $ib ? strcmp( $a['num'], $b['num'] ) : $ia - $ib;
			}
		);

		$stops = array();
		foreach ( $this->clusters as $c ) {
			$k = array_keys( $c['kinds'] );
			sort( $k );
			$stops[] = array(
				'id' => $c['id'],
				'n'  => $c['name'],
				'la' => round( $c['lat'], 5 ),
				'lo' => round( $c['lng'], 5 ),
				'k'  => implode( '', array_map( function ( $x ) { return $x[0]; }, $k ) ),
			);
		}

		$data   = array( 'public' => $all_public, 'school' => $school, 'stops' => $stops );
		$counts = $this->validate( $data );
		$this->write( $data );
		return $counts;
	}

	/* ------------------------------------------------------------------ */
	/* Lejupielāde                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Lejupielādē GTFS ZIP pagaidu failā.
	 *
	 * @return string Pagaidu faila ceļš.
	 * @throws RuntimeException Kļūdas gadījumā.
	 */
	private function download() {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( 'sig-tr-gtfs' );
		if ( ! $tmp ) {
			throw new RuntimeException( 'Neizdevās izveidot pagaidu failu.' );
		}
		$res = wp_safe_remote_get(
			self::SOURCE_URL,
			array(
				'timeout'             => 180,
				'redirection'         => 0,          // Nekādas pāradresācijas: tikai fiksētā adrese.
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => self::MAX_ZIP,
				'sslverify'           => true,
				'reject_unsafe_urls'  => true,
				'user-agent'          => 'SiguldaTransports/' . SIG_TR_VERSION . '; ' . home_url( '/' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			wp_delete_file( $tmp );
			throw new RuntimeException( 'Lejupielāde neizdevās: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$size = (int) filesize( $tmp );
		if ( 200 !== $code ) {
			wp_delete_file( $tmp );
			throw new RuntimeException( 'ATD serveris atbildēja ar HTTP ' . $code . '.' );
		}
		if ( $size < self::MIN_ZIP || $size >= self::MAX_ZIP ) {
			wp_delete_file( $tmp );
			throw new RuntimeException( 'Neparedzēts faila izmērs (' . $size . ' B).' );
		}
		$fh    = fopen( $tmp, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$magic = $fh ? fread( $fh, 4 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		if ( "PK\x03\x04" !== $magic ) {
			wp_delete_file( $tmp );
			throw new RuntimeException( 'Lejupielādētais fails nav ZIP arhīvs.' );
		}
		return $tmp;
	}

	/* ------------------------------------------------------------------ */
	/* GTFS nolasīšana                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Nolasa vienu CSV failu no ZIP (tikai pēc precīza nosaukuma, bez izpakošanas uz diska).
	 *
	 * @param ZipArchive    $zip    Arhīvs.
	 * @param string        $name   Faila nosaukums.
	 * @param callable|null $filter Rindas filtrs (saņem asociatīvu masīvu).
	 * @return array<int,array<string,string>>
	 * @throws RuntimeException Ja fails trūkst vai ir pārāk liels.
	 */
	private function read_csv( ZipArchive $zip, $name, $filter = null ) {
		$st = $zip->statName( $name );
		if ( false === $st ) {
			throw new RuntimeException( 'GTFS arhīvā trūkst ' . $name . '.' );
		}
		if ( $st['size'] > self::MAX_ENTRY ) {
			throw new RuntimeException( $name . ' ir pārāk liels.' );
		}
		$stream = $zip->getStream( $name );
		if ( ! $stream ) {
			throw new RuntimeException( 'Neizdevās nolasīt ' . $name . '.' );
		}
		$rows   = array();
		$header = null;
		$read   = 0;
		while ( ( $line = fgets( $stream ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$read += strlen( $line );
			if ( $read > self::MAX_ENTRY ) {
				break;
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
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $rows;
	}

	/**
	 * Izveido sabiedriskā transporta maršrutus no GTFS.
	 *
	 * @param string $zip_path ZIP ceļš.
	 * @return array
	 * @throws RuntimeException Kļūdas gadījumā.
	 */
	private function build_public( $zip_path ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::RDONLY ) ) {
			throw new RuntimeException( 'Neizdevās atvērt GTFS arhīvu.' );
		}
		try {
			$wanted = array_flip( Sig_Tr_Settings::route_numbers() );
			$routes = $this->read_csv( $zip, 'routes.txt', function ( $r ) use ( $wanted ) { return isset( $wanted[ $r['route_short_name'] ] ); } );
			$rid    = array();
			foreach ( $routes as $r ) {
				$rid[ $r['route_id'] ] = $r;
			}
			$trips = $this->read_csv( $zip, 'trips.txt', function ( $t ) use ( $rid ) { return isset( $rid[ $t['route_id'] ] ); } );
			$tid   = array();
			$svc   = array();
			foreach ( $trips as $t ) {
				$tid[ $t['trip_id'] ]    = $t;
				$svc[ $t['service_id'] ] = true;
			}
			$st = array();
			foreach ( $this->read_csv( $zip, 'stop_times.txt', function ( $s ) use ( $tid ) { return isset( $tid[ $s['trip_id'] ] ); } ) as $s ) {
				$st[ $s['trip_id'] ][] = $s;
			}
			$need  = array();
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
		} finally {
			$zip->close();
		}
		if ( ! $routes || ! $trips ) {
			throw new RuntimeException( 'GTFS datos nav atrasts neviens no norādītajiem maršrutiem.' );
		}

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
			if ( ! $active || (int) $c['end_date'] < (int) wp_date( 'Ymd', strtotime( '+' . self::REPLACED_DAYS . ' days' ) ) ) {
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
			$soon = (int) wp_date( 'Ymd', strtotime( '+' . self::REPLACED_DAYS . ' days' ) );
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
				'num'  => $route['route_short_name'],
				'key'  => $route['route_short_name'] . '|' . $route['agency_id'] . '|' . $t['direction_id'] . '|' . implode( ',', $ids ),
				'ids'  => $ids,
				'trip' => array( 'd' => $code, 'm' => $mask, 'from' => $from, 't' => $times ),
			);
		}
		usort( $rows, function ( $a, $b ) { return strcmp( $a['key'], $b['key'] ) ?: strcmp( $a['trip']['t'][0], $b['trip']['t'][0] ); } );

		// Patterni pēc maršruta.
		$by = array();
		foreach ( $rows as $row ) {
			if ( ! $this->in_bbox_any( $row['ids'], $stops ) ) {
				continue;
			}
			$by[ $row['num'] ][ $row['key'] ]['ids']     = $row['ids'];
			$by[ $row['num'] ][ $row['key'] ]['trips'][] = $row['trip'];
		}

		$meta = $this->load_bundled( 'route-meta.json', true );
		$out  = array();
		foreach ( $by as $num => $patterns ) {
			$num  = (string) $num;
			$m    = isset( $meta[ $num ] ) ? $meta[ $num ] : array( 'name' => 'Maršruts ' . $num, 'cat' => 'parish', 'pdf' => '' );
			$dirs = array();
			foreach ( $patterns as $p ) {
				$names  = array();
				$coords = array();
				foreach ( $p['ids'] as $i ) {
					$names[]  = $stops[ $i ][0];
					$coords[] = array( $stops[ $i ][1], $stops[ $i ][2] );
				}
				$dirs[] = array( 'name' => '', 'stops' => $names, 'coords' => $coords, 'trips' => $p['trips'] );
			}
			$out[] = array(
				'id'    => $num,
				'num'   => $num,
				'name'  => $m['name'],
				'cat'   => $m['cat'],
				'kind'  => 'public',
				'pdf'   => $m['pdf'],
				'src'   => 'ATD GTFS',
				'note'  => '',
				'dirs'  => $this->merge_dirs( $dirs ),
			);
		}
		return $out;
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
		$tz  = wp_timezone();
		$d   = new DateTimeImmutable( 'today', $tz );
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
		$periods  = Sig_Tr_Settings::holiday_periods();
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
			$span = ( strtotime( $c['end_date'] ) - strtotime( $c['start_date'] ) ) / DAY_IN_SECONDS;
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
			$res[] = array( 'name' => $name, 'stops' => $m['stops'], 'coords' => $m['coords'], 'trips' => $trips );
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
	 * Kartes pieturu klasteri secībai.
	 *
	 * @param string[] $names  Nosaukumi.
	 * @param array    $coords Koordinātas vai null.
	 * @param string   $kind   public|school.
	 * @return array<int,int|null>
	 */
	private function cluster_list( $names, $coords, $kind ) {
		$res = array();
		foreach ( $names as $i => $n ) {
			$c     = isset( $coords[ $i ] ) ? $coords[ $i ] : null;
			$res[] = $c ? $this->cluster( (string) $n, (float) $c[0], (float) $c[1], $kind ) : null;
		}
		return $res;
	}

	/**
	 * Atrod vai izveido klasteri.
	 *
	 * @param string $name Nosaukums.
	 * @param float  $lat  Platums.
	 * @param float  $lng  Garums.
	 * @param string $kind Veids.
	 * @return int
	 */
	private function cluster( $name, $lat, $lng, $kind ) {
		$k = self::norm( $name );
		foreach ( $this->clusters as &$c ) {
			if ( $c['k'] === $k && self::dist( array( $c['lat'], $c['lng'] ), array( $lat, $lng ) ) < self::CLUSTER_M ) {
				$c['pts'][]          = array( $lat, $lng );
				$c['kinds'][ $kind ] = true;
				$sa                  = 0;
				$so                  = 0;
				foreach ( $c['pts'] as $p ) {
					$sa += $p[0];
					$so += $p[1];
				}
				$c['lat'] = $sa / count( $c['pts'] );
				$c['lng'] = $so / count( $c['pts'] );
				return $c['id'];
			}
		}
		unset( $c );
		$id               = count( $this->clusters );
		$this->clusters[] = array( 'id' => $id, 'k' => $k, 'name' => $name, 'lat' => $lat, 'lng' => $lng, 'pts' => array( array( $lat, $lng ) ), 'kinds' => array( $kind => true ) );
		return $id;
	}

	/* ------------------------------------------------------------------ */
	/* Palīgfunkcijas                                                      */
	/* ------------------------------------------------------------------ */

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
		return class_exists( 'Normalizer' ) ? (string) Normalizer::normalize( $n, Normalizer::FORM_C ) : $n;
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

	/**
	 * Nolasa spraudņa iebūvēto JSON (manuālie maršruti, skolēnu dati, metadati).
	 *
	 * @param string $file   Faila nosaukums mapē data/.
	 * @param bool   $is_map Vai sagaidāms 'routes' objekts (nevis saraksts).
	 * @return array
	 * @throws RuntimeException Ja fails ir bojāts.
	 */
	private function load_bundled( $file, $is_map = false ) {
		$path = SIG_TR_DIR . 'data/' . basename( $file );
		$json = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $json ) || ! isset( $json['routes'] ) || ! is_array( $json['routes'] ) ) {
			throw new RuntimeException( 'Bojāts datu fails ' . basename( $file ) . '.' );
		}
		return $json['routes'];
	}

	/**
	 * Struktūras un apjoma pārbaude pirms ierakstīšanas.
	 *
	 * @param array $data Dati.
	 * @return array{public:int,school:int,trips:int,stops:int}
	 * @throws RuntimeException Ja dati izskatās nepareizi.
	 */
	private function validate( $data ) {
		$trips = 0;
		foreach ( array_merge( $data['public'], $data['school'] ) as $r ) {
			foreach ( $r['dirs'] as $d ) {
				$n = count( $d['stops'] );
				if ( count( $d['coords'] ) !== $n || count( $d['sid'] ) !== $n ) {
					throw new RuntimeException( 'Nesakrīt pieturu masīvu garumi maršrutā ' . $r['num'] . '.' );
				}
				foreach ( $d['trips'] as $t ) {
					if ( count( $t['t'] ) !== $n ) {
						throw new RuntimeException( 'Nesakrīt reisa laiku skaits maršrutā ' . $r['num'] . '.' );
					}
					foreach ( $t['t'] as $v ) {
						if ( null !== $v && ! preg_match( '/^([01]\d|2[0-9]):([0-5]\d|--)$/', $v ) ) {
							throw new RuntimeException( 'Nederīgs laiks maršrutā ' . $r['num'] . '.' );
						}
					}
					++$trips;
				}
			}
		}
		$pub = count( $data['public'] );
		// Aizsardzība: ja GTFS pēkšņi atgriež ļoti maz datu, nepārraksta labos datus.
		if ( $pub < 10 || $trips < 80 ) {
			throw new RuntimeException( 'Pārāk maz datu (' . $pub . ' maršruti, ' . $trips . ' reisi). Iepriekšējie dati saglabāti.' );
		}
		return array( 'public' => $pub, 'school' => count( $data['school'] ), 'trips' => $trips, 'stops' => count( $data['stops'] ) );
	}

	/**
	 * Atomāra ierakstīšana: pagaidu fails + rename.
	 *
	 * @param array $data Dati.
	 * @throws RuntimeException Ierakstīšanas kļūdas gadījumā.
	 */
	private function write( $data ) {
		$loc = Sigulda_Transports::data_location();
		if ( ! wp_mkdir_p( $loc['dir'] ) ) {
			throw new RuntimeException( 'Neizdevās izveidot datu mapi.' );
		}
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! $json ) {
			throw new RuntimeException( 'Neizdevās izveidot JSON.' );
		}
		$tmp = $loc['file'] . '.tmp-' . wp_generate_password( 8, false );
		if ( false === file_put_contents( $tmp, $json, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			throw new RuntimeException( 'Neizdevās ierakstīt datus.' );
		}
		@chmod( $tmp, 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		if ( ! rename( $tmp, $loc['file'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp );
			throw new RuntimeException( 'Neizdevās aizstāt datu failu.' );
		}
	}
}
