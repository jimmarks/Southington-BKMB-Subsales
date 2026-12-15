<?php
/**
 * Sales maps - PROTOTYPE. Not released; off unless the prototype flag is on.
 *
 * Models the paper process the band already runs: a season is a fixed set of
 * numbered maps (areas bounded by major roads, each about one team-day of
 * houses). Each sale day, maps - or what is left of one - go to that day's
 * teams. A driver marks streets done as the team works them; a street marked
 * done is closed for the season. Admins and drivers can mark streets, parts of
 * streets, single houses or drawn areas as no-sale.
 *
 * Road data: OpenStreetMap (ODbL), loaded from a Geofabrik extract into
 * uploads/subsales-routes/roads.json. The public Overpass service has banned
 * this server, so the extract is the only route in.
 *
 * Houses: the 17,048 parcel addresses already in ss_addresses.
 *
 * @package Subsales_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Subsales_Routes {

	const FLAG            = 'subsales_routes_prototype';
	const DB_VERSION      = '0.1.5';
	const TARGET_OPTION   = 'subsales_routes_target';
	const PER_KID_OPTION  = 'subsales_routes_per_kid';
	const DEFAULT_TARGET  = 450; // median houses per team-day, 2026 season order GPS
	const DEFAULT_PER_KID = 145; // median houses per kid per day, same source
	const TOKEN_HOURS     = 16;

	/** Roads that bound neighbourhoods, and that kids do not walk by default. */
	const MAJOR = array( 'motorway', 'motorway_link', 'trunk', 'trunk_link', 'primary', 'primary_link',
		'secondary', 'secondary_link', 'tertiary', 'tertiary_link' );

	const REASONS = array(
		'no_solicit'   => 'No soliciting',
		'dont_walk'    => 'Don\'t walk (no sidewalk)',
		'construction' => 'Construction',
		'private'      => 'Private / gated',
		'unsafe'       => 'Unsafe',
		'other'        => 'Other',
	);

	public static function enabled() {
		return (bool) get_option( self::FLAG, 0 );
	}

	/** Members allowed to sign in to the driver map while it is still off. */
	public static function testers() {
		return array_map( 'intval', (array) get_option( 'subsales_routes_testers', array() ) );
	}

	public static function is_tester( $member_id ) {
		return $member_id && in_array( intval( $member_id ), self::testers(), true );
	}

	/** The team-day testers see when they aren't really driving today: "campaign:team". */
	public static function demo_day() {
		return (string) get_option( 'subsales_routes_demo', '' );
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'ensure_tables' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 30 );
		add_action( 'wp', array( __CLASS__, 'catch_driver_page' ), 1 );
		add_action( 'subsales_routes_purge_pings', array( __CLASS__, 'purge_pings' ) );
		if ( ! wp_next_scheduled( 'subsales_routes_purge_pings' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'subsales_routes_purge_pings' );
		}
	}

	/** Driver locations are for the sale day only. Anything before today goes. */
	public static function purge_pings() {
		global $wpdb;
		$start = ( new DateTime( current_time( 'Y-m-d' ) . ' 00:00:00', wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'pings' ) . ' WHERE created_at < %s', $start ) );
	}

	private static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'ss_route_' . $name;
	}

	// ------------------------------------------------------------------
	// Tables
	// ------------------------------------------------------------------

	public static function ensure_tables() {
		if ( get_option( 'subsales_routes_db' ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta( "CREATE TABLE " . self::t( 'plans' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			season_id mediumint(9) NOT NULL,
			label varchar(100) NOT NULL DEFAULT '',
			target smallint(6) NOT NULL DEFAULT 450,
			status varchar(20) NOT NULL DEFAULT 'draft',
			generated_at datetime DEFAULT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY season_id (season_id)
		) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'maps' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			number smallint(6) NOT NULL,
			outline longtext,
			tint tinyint(4) NOT NULL DEFAULT 0,
			lat decimal(10,7) DEFAULT NULL,
			lng decimal(10,7) DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY plan_id (plan_id)
		) $c;" );

		// The walkable unit: one street's houses inside one map (a long street
		// that crosses maps is one piece per map, with its house-number range).
		dbDelta( "CREATE TABLE " . self::t( 'pieces' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			map_id bigint(20) unsigned NOT NULL,
			street_key varchar(120) NOT NULL,
			name varchar(150) NOT NULL,
			min_no int(11) DEFAULT NULL,
			max_no int(11) DEFAULT NULL,
			houses int(11) NOT NULL DEFAULT 0,
			major tinyint(1) NOT NULL DEFAULT 0,
			geom longtext,
			lat decimal(10,7) DEFAULT NULL,
			lng decimal(10,7) DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY plan_map (plan_id, map_id),
			KEY street_key (street_key)
		) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'houses' ) . " (
			plan_id bigint(20) unsigned NOT NULL,
			address_id bigint(20) unsigned NOT NULL,
			piece_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (plan_id, address_id),
			KEY piece_id (piece_id)
		) $c;" );

		// Latest row per piece is its state. Done = closed for the season.
		dbDelta( "CREATE TABLE " . self::t( 'marks' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			piece_id bigint(20) unsigned NOT NULL,
			campaign_id bigint(20) unsigned DEFAULT NULL,
			team_id bigint(20) unsigned DEFAULT NULL,
			status varchar(10) NOT NULL,
			note varchar(255) NOT NULL DEFAULT '',
			by_name varchar(150) NOT NULL DEFAULT '',
			by_kind varchar(10) NOT NULL DEFAULT 'admin',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY plan_piece (plan_id, piece_id)
		) $c;" );

		// No-sale: admin entries are active; driver flags and OpenStreetMap
		// private-road hints arrive as suggestions until an admin decides.
		dbDelta( "CREATE TABLE " . self::t( 'nosale' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(10) NOT NULL,
			street_key varchar(120) NOT NULL DEFAULT '',
			name varchar(150) NOT NULL DEFAULT '',
			from_no int(11) DEFAULT NULL,
			to_no int(11) DEFAULT NULL,
			address_id bigint(20) unsigned DEFAULT NULL,
			area longtext,
			near longtext,
			whole tinyint(1) NOT NULL DEFAULT 0,
			reason varchar(20) NOT NULL DEFAULT 'no_solicit',
			scope varchar(10) NOT NULL DEFAULT 'permanent',
			season_id mediumint(9) DEFAULT NULL,
			source varchar(10) NOT NULL DEFAULT 'admin',
			status varchar(10) NOT NULL DEFAULT 'active',
			note varchar(255) NOT NULL DEFAULT '',
			created_by varchar(150) NOT NULL DEFAULT '',
			decided_by varchar(150) NOT NULL DEFAULT '',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			decided_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY street_key (street_key)
		) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'handout' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			campaign_id bigint(20) unsigned NOT NULL,
			team_id bigint(20) unsigned NOT NULL,
			map_id bigint(20) unsigned NOT NULL,
			seq smallint(6) NOT NULL DEFAULT 1,
			status varchar(10) NOT NULL DEFAULT 'active',
			source varchar(10) NOT NULL DEFAULT 'admin',
			reason varchar(20) NOT NULL DEFAULT '',
			note varchar(255) NOT NULL DEFAULT '',
			changed_at datetime DEFAULT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY one_map_per_team_day (campaign_id, team_id, map_id),
			KEY plan_id (plan_id)
		) $c;" );

		// Where drivers are. Kept for the sale day only - see purge_pings().
		dbDelta( "CREATE TABLE " . self::t( 'pings' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL,
			team_id bigint(20) unsigned NOT NULL,
			member_id bigint(20) unsigned NOT NULL DEFAULT 0,
			lat decimal(10,7) NOT NULL,
			lng decimal(10,7) NOT NULL,
			accuracy smallint(6) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY day_team (campaign_id, team_id, created_at)
		) $c;" );

		update_option( 'subsales_routes_db', self::DB_VERSION, false );
	}

	// ------------------------------------------------------------------
	// Street names: parcel says "WINTERWOOD RD", OpenStreetMap "Winterwood Road"
	// ------------------------------------------------------------------

	public static function street_key( $name ) {
		static $abbr = array(
			'ROAD' => 'RD', 'STREET' => 'ST', 'AVENUE' => 'AVE', 'DRIVE' => 'DR', 'LANE' => 'LN',
			'COURT' => 'CT', 'CIRCLE' => 'CIR', 'PLACE' => 'PL', 'TERRACE' => 'TER', 'BOULEVARD' => 'BLVD',
			'PARKWAY' => 'PKWY', 'HIGHWAY' => 'HWY', 'TURNPIKE' => 'TPKE', 'EXTENSION' => 'EXT', 'TRAIL' => 'TRL',
			'SQUARE' => 'SQ', 'HEIGHTS' => 'HTS', 'CROSSING' => 'XING', 'POINT' => 'PT', 'RIDGE' => 'RDG',
			'NORTH' => 'N', 'SOUTH' => 'S', 'EAST' => 'E', 'WEST' => 'W', 'SAINT' => 'ST', 'MOUNT' => 'MT',
			'CROSS' => 'XING', 'AV' => 'AVE', 'TERR' => 'TER', 'RIDGE' => 'RDG', 'EXTN' => 'EXT',
		);
		$s = strtoupper( remove_accents( (string) $name ) );
		$s = preg_replace( '/\([^)]*\)/', ' ', $s ); // parcel suffixes like "(TP)"
		$s = preg_replace( '/^\d+\s+/', '', $s );        // "90 APPLE GATE" - a complex number, not part of the name
		$s = preg_replace( '/[^A-Z0-9 ]+/', ' ', $s );
		$out = array();
		foreach ( preg_split( '/\s+/', trim( $s ) ) as $w ) {
			if ( $w === '' ) {
				continue;
			}
			$out[] = isset( $abbr[ $w ] ) ? $abbr[ $w ] : $w;
		}
		return implode( ' ', $out );
	}

	const SUFFIXES = array( 'RD', 'ST', 'AVE', 'DR', 'LN', 'CT', 'CIR', 'PL', 'TER', 'BLVD', 'PKWY', 'HWY', 'TPKE', 'EXT',
		'TRL', 'SQ', 'HTS', 'XING', 'PT', 'RDG', 'WAY', 'PATH', 'RUN', 'ROW', 'WALK', 'LOOP', 'HL', 'HILL' );

	/**
	 * Looser forms of a key, tried in order when the exact one misses:
	 * spaces removed ("POND VIEW" / "PONDVIEW"), then the suffix dropped
	 * ("HIGH TOWER RD" / "High Tower Drive").
	 */
	public static function key_variants( $key ) {
		$v     = array( $key, str_replace( ' ', '', $key ) );
		$words = explode( ' ', $key );
		if ( count( $words ) > 1 && in_array( end( $words ), self::SUFFIXES, true ) ) {
			array_pop( $words );
			$v[] = 'BASE:' . str_replace( ' ', '', implode( ' ', $words ) );
		}
		return array_values( array_unique( $v ) );
	}

	// ------------------------------------------------------------------
	// Geometry helpers (metres, good enough at one town's scale)
	// ------------------------------------------------------------------

	private static function m_per_deg_lng( $lat ) {
		return 111320 * cos( deg2rad( $lat ) );
	}

	/** Distance in metres from point to segment, all in lng/lat. */
	private static function seg_dist( $px, $py, $ax, $ay, $bx, $by ) {
		$kx = self::m_per_deg_lng( $py );
		$ky = 110540;
		$px *= $kx; $ax *= $kx; $bx *= $kx;
		$py *= $ky; $ay *= $ky; $by *= $ky;
		$dx = $bx - $ax;
		$dy = $by - $ay;
		$l  = $dx * $dx + $dy * $dy;
		$t  = $l > 0 ? max( 0, min( 1, ( ( $px - $ax ) * $dx + ( $py - $ay ) * $dy ) / $l ) ) : 0;
		$cx = $ax + $t * $dx - $px;
		$cy = $ay + $t * $dy - $py;
		return sqrt( $cx * $cx + $cy * $cy );
	}

	public static function point_in_poly( $x, $y, $poly ) {
		$in = false;
		$n  = count( $poly );
		for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
			$xi = $poly[ $i ][0]; $yi = $poly[ $i ][1];
			$xj = $poly[ $j ][0]; $yj = $poly[ $j ][1];
			if ( ( ( $yi > $y ) !== ( $yj > $y ) ) && ( $x < ( $xj - $xi ) * ( $y - $yi ) / ( ( $yj - $yi ) ?: 1e-12 ) + $xi ) ) {
				$in = ! $in;
			}
		}
		return $in;
	}

	private static function hull( $pts ) {
		usort( $pts, function( $a, $b ) { return $a[0] == $b[0] ? $a[1] <=> $b[1] : $a[0] <=> $b[0]; } );
		if ( count( $pts ) < 3 ) {
			return $pts;
		}
		$cr = function( $o, $a, $b ) { return ( $a[0] - $o[0] ) * ( $b[1] - $o[1] ) - ( $a[1] - $o[1] ) * ( $b[0] - $o[0] ); };
		$lo = array();
		foreach ( $pts as $p ) {
			while ( count( $lo ) >= 2 && $cr( $lo[ count( $lo ) - 2 ], $lo[ count( $lo ) - 1 ], $p ) <= 0 ) { array_pop( $lo ); }
			$lo[] = $p;
		}
		$up = array();
		foreach ( array_reverse( $pts ) as $p ) {
			while ( count( $up ) >= 2 && $cr( $up[ count( $up ) - 2 ], $up[ count( $up ) - 1 ], $p ) <= 0 ) { array_pop( $up ); }
			$up[] = $p;
		}
		array_pop( $lo );
		array_pop( $up );
		return array_merge( $lo, $up );
	}

	/**
	 * Map boundaries that never overlap and follow the boundary roads.
	 *
	 * The town is laid out as a grid of ~20 m squares. Every walkable house
	 * claims its square for its map, then all maps grow outward at the same
	 * pace, one square at a time, until they meet another map or reach about
	 * 240 m from the nearest house. Squares a don't-walk road runs through can
	 * be claimed but not crossed - so where two maps sit either side of a
	 * main road, the edge between them is the road itself. The claimed
	 * squares are then traced into outlines, simplified and smoothed.
	 *
	 * Returns per group index: rings (list of [lng,lat] rings - the outer edge
	 * plus any holes or detached parts), a tint (neighbouring maps differ) and
	 * a label point inside the map.
	 */
	private static function jigsaw( $groups, $units, $houses, $ways ) {
		$seeds = array();
		$minx = INF; $maxx = -INF; $miny = INF; $maxy = -INF;
		foreach ( $groups as $gi => $g ) {
			foreach ( $g as $ui ) {
				if ( $units[ $ui ]['major'] ) { continue; } // don't-walk houses don't shape the maps
				foreach ( $units[ $ui ]['houses'] as $hi ) {
					$x = (float) $houses[ $hi ]['lng'];
					$y = (float) $houses[ $hi ]['lat'];
					$seeds[] = array( $x, $y, $gi );
					$minx = min( $minx, $x ); $maxx = max( $maxx, $x ); $miny = min( $miny, $y ); $maxy = max( $maxy, $y );
				}
			}
		}
		if ( ! $seeds ) {
			return array( 'rings' => array(), 'tint' => array(), 'label' => array() );
		}
		$cell = 20; // metres
		$dy   = $cell / 110540;
		$dx   = $cell / self::m_per_deg_lng( ( $miny + $maxy ) / 2 );
		$reach = 12; // squares: ~240 m
		$x0 = $minx - ( $reach + 2 ) * $dx;
		$y0 = $miny - ( $reach + 2 ) * $dy;
		$W  = (int) ceil( ( $maxx - $x0 ) / $dx ) + $reach + 3;
		$H  = (int) ceil( ( $maxy - $y0 ) / $dy ) + $reach + 3;
		$N  = $W * $H;

		// Don't-walk roads become walls.
		$wall = new SplFixedArray( $N );
		foreach ( $ways as $w ) {
			if ( ! $w['major'] || $w['sidewalk'] ) { continue; }
			for ( $k = 1, $n = count( $w['pts'] ); $k < $n; $k++ ) {
				$a = $w['pts'][ $k - 1 ];
				$b = $w['pts'][ $k ];
				$len   = sqrt( pow( ( $b[0] - $a[0] ) / $dx, 2 ) + pow( ( $b[1] - $a[1] ) / $dy, 2 ) );
				$steps = max( 1, (int) ceil( $len * 2 ) );
				for ( $t = 0; $t <= $steps; $t++ ) {
					$cx = (int) floor( ( $a[0] + ( $b[0] - $a[0] ) * $t / $steps - $x0 ) / $dx );
					$cy = (int) floor( ( $a[1] + ( $b[1] - $a[1] ) * $t / $steps - $y0 ) / $dy );
					if ( $cx >= 0 && $cy >= 0 && $cx < $W && $cy < $H ) { $wall[ $cy * $W + $cx ] = true; }
				}
			}
		}

		// Grow every map outward together.
		$own  = new SplFixedArray( $N );
		$dist = new SplFixedArray( $N );
		$q = array();
		foreach ( $seeds as $sd ) {
			$c = (int) floor( ( $sd[1] - $y0 ) / $dy ) * $W + (int) floor( ( $sd[0] - $x0 ) / $dx );
			if ( $own[ $c ] === null ) { $own[ $c ] = $sd[2]; $dist[ $c ] = 0; $q[] = $c; }
		}
		for ( $h = 0; $h < count( $q ); $h++ ) {
			$c = $q[ $h ];
			if ( $dist[ $c ] >= $reach ) { continue; }
			if ( $wall[ $c ] && $dist[ $c ] > 0 ) { continue; } // claimed, but not crossed
			$cx = $c % $W;
			$nb = array();
			if ( $cx > 0 ) { $nb[] = $c - 1; }
			if ( $cx < $W - 1 ) { $nb[] = $c + 1; }
			if ( $c >= $W ) { $nb[] = $c - $W; }
			if ( $c < $N - $W ) { $nb[] = $c + $W; }
			foreach ( $nb as $n2 ) {
				if ( $own[ $n2 ] !== null ) { continue; }
				$own[ $n2 ] = $own[ $c ];
				$dist[ $n2 ] = $dist[ $c ] + 1;
				$q[] = $n2;
			}
		}
		unset( $q, $dist, $wall );

		// Trace each map's edge: every side of a square whose neighbour is
		// another map (or nobody), walked with the map on the left.
		$edges = array(); // gi => [ startVertex => [endVertex, ...] ]
		$adj   = array();
		$VW    = $W + 1;
		$sum   = array();
		$v     = function( $x, $y ) use ( $VW ) { return $y * $VW + $x; };
		for ( $c = 0; $c < $N; $c++ ) {
			$m = $own[ $c ];
			if ( $m === null ) { continue; }
			$cx = $c % $W;
			$cy = intdiv( $c, $W );
			$sum[ $m ][0] = ( $sum[ $m ][0] ?? 0 ) + $cx;
			$sum[ $m ][1] = ( $sum[ $m ][1] ?? 0 ) + $cy;
			$sum[ $m ][2] = ( $sum[ $m ][2] ?? 0 ) + 1;
			$o = $cy > 0 ? $own[ $c - $W ] : null;          // below (south)
			if ( $o !== $m ) { $edges[ $m ][ $v( $cx, $cy ) ][] = $v( $cx + 1, $cy ); if ( $o !== null ) { $adj[ $m ][ $o ] = true; } }
			$o = $cx < $W - 1 ? $own[ $c + 1 ] : null;      // east
			if ( $o !== $m ) { $edges[ $m ][ $v( $cx + 1, $cy ) ][] = $v( $cx + 1, $cy + 1 ); if ( $o !== null ) { $adj[ $m ][ $o ] = true; } }
			$o = $cy < $H - 1 ? $own[ $c + $W ] : null;     // north
			if ( $o !== $m ) { $edges[ $m ][ $v( $cx + 1, $cy + 1 ) ][] = $v( $cx, $cy + 1 ); if ( $o !== null ) { $adj[ $m ][ $o ] = true; } }
			$o = $cx > 0 ? $own[ $c - 1 ] : null;           // west
			if ( $o !== $m ) { $edges[ $m ][ $v( $cx, $cy + 1 ) ][] = $v( $cx, $cy ); if ( $o !== null ) { $adj[ $m ][ $o ] = true; } }
		}

		$rings = array();
		foreach ( $edges as $m => $E ) {
			$out = array();
			foreach ( array_keys( $E ) as $start ) {
				while ( ! empty( $E[ $start ] ) ) {
					$ring = array();
					$cur  = $start;
					$guard = 0;
					do {
						$ring[] = $cur;
						$next = array_pop( $E[ $cur ] );
						if ( empty( $E[ $cur ] ) ) { unset( $E[ $cur ] ); }
						$cur = $next;
					} while ( $cur !== $start && isset( $E[ $cur ] ) && ++$guard < 200000 );
					if ( count( $ring ) < 8 ) { continue; } // specks
					$pts = array();
					foreach ( $ring as $vv ) { $pts[] = array( $vv % $VW, intdiv( $vv, $VW ) ); }
					// Drop tiny holes and islands (under ~6 squares).
					$area = 0;
					for ( $i = 0, $n = count( $pts ), $j = $n - 1; $i < $n; $j = $i++ ) { $area += ( $pts[ $j ][0] * $pts[ $i ][1] - $pts[ $i ][0] * $pts[ $j ][1] ); }
					if ( abs( $area ) / 2 < 6 ) { continue; }
					$pts = self::chaikin( self::simplify( $pts, 0.9 ) );
					$ll  = array();
					foreach ( $pts as $pp ) { $ll[] = array( round( $x0 + $pp[0] * $dx, 6 ), round( $y0 + $pp[1] * $dy, 6 ) ); }
					$out[] = $ll;
				}
			}
			$rings[ $m ] = $out;
		}

		// Label: the map's own square nearest the middle of its squares.
		$label = array();
		foreach ( $sum as $m => $sm ) {
			$mx = $sm[0] / $sm[2];
			$my = $sm[1] / $sm[2];
			$best = null; $bd = INF;
			$r = 0;
			while ( $best === null && $r < 200 ) {
				for ( $yy = (int) $my - $r; $yy <= (int) $my + $r; $yy++ ) {
					for ( $xx = (int) $mx - $r; $xx <= (int) $mx + $r; $xx++ ) {
						if ( $xx < 0 || $yy < 0 || $xx >= $W || $yy >= $H || $own[ $yy * $W + $xx ] !== $m ) { continue; }
						$d = ( $xx - $mx ) * ( $xx - $mx ) + ( $yy - $my ) * ( $yy - $my );
						if ( $d < $bd ) { $bd = $d; $best = array( $xx, $yy ); }
					}
				}
				$r += 3;
			}
			if ( $best ) { $label[ $m ] = array( round( $x0 + ( $best[0] + 0.5 ) * $dx, 6 ), round( $y0 + ( $best[1] + 0.5 ) * $dy, 6 ) ); }
		}

		// Tints: neighbouring maps never share one.
		$tint = array();
		$keys = array_keys( $groups );
		usort( $keys, function( $a, $b ) use ( $adj ) { return count( $adj[ $b ] ?? array() ) <=> count( $adj[ $a ] ?? array() ); } );
		foreach ( $keys as $m ) {
			$used = array();
			foreach ( array_keys( $adj[ $m ] ?? array() ) as $o ) { if ( isset( $tint[ $o ] ) ) { $used[ $tint[ $o ] ] = true; } }
			for ( $c = 0; isset( $used[ $c ] ); $c++ ) {}
			$tint[ $m ] = $c;
		}

		return array( 'rings' => $rings, 'tint' => $tint, 'label' => $label );
	}

	/** Douglas-Peucker on a closed ring of grid points. */
	private static function simplify( $pts, $tol ) {
		$n = count( $pts );
		if ( $n < 5 ) { return $pts; }
		$keep = array_fill( 0, $n, false );
		$keep[0] = true;
		$far = 0; $fd = -1;
		for ( $i = 1; $i < $n; $i++ ) {
			$d = pow( $pts[ $i ][0] - $pts[0][0], 2 ) + pow( $pts[ $i ][1] - $pts[0][1], 2 );
			if ( $d > $fd ) { $fd = $d; $far = $i; }
		}
		$keep[ $far ] = true;
		$stack = array( array( 0, $far ), array( $far, $n ) );
		while ( $stack ) {
			list( $a, $b ) = array_pop( $stack );
			$B = $pts[ $b % $n ];
			$A = $pts[ $a ];
			$best = -1; $bi = -1;
			$len = sqrt( pow( $B[0] - $A[0], 2 ) + pow( $B[1] - $A[1], 2 ) ) ?: 1e-9;
			for ( $i = $a + 1; $i < $b; $i++ ) {
				$d = abs( ( $B[0] - $A[0] ) * ( $A[1] - $pts[ $i ][1] ) - ( $A[0] - $pts[ $i ][0] ) * ( $B[1] - $A[1] ) ) / $len;
				if ( $d > $best ) { $best = $d; $bi = $i; }
			}
			if ( $best > $tol ) {
				$keep[ $bi ] = true;
				$stack[] = array( $a, $bi );
				$stack[] = array( $bi, $b );
			}
		}
		$out = array();
		foreach ( $pts as $i => $p ) { if ( $keep[ $i ] ) { $out[] = $p; } }
		return $out;
	}

	/** One round of corner-cutting so the outline reads as a drawn line, not stairs. */
	private static function chaikin( $pts ) {
		$n = count( $pts );
		if ( $n < 4 ) { return $pts; }
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$a = $pts[ $i ];
			$b = $pts[ ( $i + 1 ) % $n ];
			$out[] = array( 0.75 * $a[0] + 0.25 * $b[0], 0.75 * $a[1] + 0.25 * $b[1] );
			$out[] = array( 0.25 * $a[0] + 0.75 * $b[0], 0.25 * $a[1] + 0.75 * $b[1] );
		}
		return $out;
	}

	/** Push a hull out by roughly $m metres so houses on the edge sit inside it. */
	private static function pad( $hull, $m ) {
		if ( count( $hull ) < 3 ) {
			return $hull;
		}
		$cx = array_sum( array_column( $hull, 0 ) ) / count( $hull );
		$cy = array_sum( array_column( $hull, 1 ) ) / count( $hull );
		$out = array();
		foreach ( $hull as $p ) {
			$dx = ( $p[0] - $cx ) * self::m_per_deg_lng( $cy );
			$dy = ( $p[1] - $cy ) * 110540;
			$d  = sqrt( $dx * $dx + $dy * $dy ) ?: 1;
			$f  = ( $d + $m ) / $d;
			$out[] = array( round( $cx + ( $p[0] - $cx ) * $f, 6 ), round( $cy + ( $p[1] - $cy ) * $f, 6 ) );
		}
		return $out;
	}

	// ------------------------------------------------------------------
	// Road data
	// ------------------------------------------------------------------

	public static function roads_file() {
		$u = wp_upload_dir();
		return trailingslashit( $u['basedir'] ) . 'subsales-routes/roads.json';
	}

	private static function load_roads() {
		$f = self::roads_file();
		if ( ! file_exists( $f ) ) {
			return new WP_Error( 'no_roads', 'Road data is missing (uploads/subsales-routes/roads.json).' );
		}
		$d = json_decode( file_get_contents( $f ), true );
		return is_array( $d ) && ! empty( $d['ways'] ) ? $d : new WP_Error( 'bad_roads', 'Road data could not be read.' );
	}

	// ------------------------------------------------------------------
	// The generator
	// ------------------------------------------------------------------

	/**
	 * Draw the season's maps.
	 *
	 * 1. Every house goes to its street (by name, nearest stretch of it).
	 * 2. Neighbourhoods are the groups of local streets that connect without
	 *    crossing a major road - so major roads become the edges, as they are
	 *    on the paper maps. Houses on major roads are kept but marked don't-walk.
	 * 3. Neighbourhoods are split or merged toward the target size.
	 * 4. Maps are numbered in rows, north to south.
	 *
	 * Wipes and redraws the plan's maps; marks and handouts for that plan go
	 * with them, so a plan in use should be copied, not regenerated.
	 */
	public static function generate( $plan_id ) {
		global $wpdb;
		@set_time_limit( 300 );
		$plan = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'plans' ) . ' WHERE id = %d', $plan_id ), ARRAY_A );
		if ( ! $plan ) {
			return new WP_Error( 'no_plan', 'Plan not found.' );
		}
		$roads = self::load_roads();
		if ( is_wp_error( $roads ) ) {
			return $roads;
		}
		$target = max( 100, intval( $plan['target'] ) );

		// --- roads: classify, key, connect -------------------------------
		$ways      = array();
		$by_key    = array();
		$major_nd  = array();
		$node_ways = array();
		foreach ( $roads['ways'] as $w ) {
			$i       = count( $ways );
			$major   = in_array( $w['hw'], self::MAJOR, true );
			$walkish = in_array( strtolower( (string) $w['sidewalk'] ), array( 'both', 'yes', 'left', 'right', 'separate' ), true );
			$key     = self::street_key( $w['name'] );
			$ways[]  = array( 'name' => $w['name'], 'key' => $key, 'major' => $major, 'sidewalk' => $walkish,
				'pts' => $w['pts'], 'nodes' => $w['nodes'], 'access' => $w['access'] );
			if ( $key !== '' ) {
				foreach ( self::key_variants( $key ) as $kv ) { $by_key[ $kv ][] = $i; }
			}
			foreach ( $w['nodes'] as $nd ) {
				if ( $major ) {
					$major_nd[ $nd ] = true;
				} else {
					$node_ways[ $nd ][] = $i;
				}
			}
		}

		// Union local streets that meet away from a major road.
		$parent = array_keys( $ways );
		$find   = function( $x ) use ( &$parent ) {
			while ( $parent[ $x ] !== $x ) { $parent[ $x ] = $parent[ $parent[ $x ] ]; $x = $parent[ $x ]; }
			return $x;
		};
		foreach ( $node_ways as $nd => $list ) {
			if ( isset( $major_nd[ $nd ] ) || count( $list ) < 2 ) {
				continue;
			}
			$r0 = $find( $list[0] );
			foreach ( $list as $wi ) {
				$r = $find( $wi );
				if ( $r !== $r0 ) { $parent[ $r ] = $r0; }
			}
		}

		// Spatial grid of segments, ~250 m cells, for nearest-street lookups.
		$cell = 0.003;
		$grid = array();
		foreach ( $ways as $i => $w ) {
			for ( $k = 1, $n = count( $w['pts'] ); $k < $n; $k++ ) {
				$a = $w['pts'][ $k - 1 ];
				$b = $w['pts'][ $k ];
				$gx = (int) floor( ( ( $a[0] + $b[0] ) / 2 ) / $cell );
				$gy = (int) floor( ( ( $a[1] + $b[1] ) / 2 ) / $cell );
				$grid[ $gx . ':' . $gy ][] = array( $i, $a[0], $a[1], $b[0], $b[1] );
			}
		}
		$nearest = function( $x, $y, $only = null, $max = 120 ) use ( $grid, $cell, $ways ) {
			$gx = (int) floor( $x / $cell );
			$gy = (int) floor( $y / $cell );
			$best = array( -1, INF );
			for ( $i = -1; $i <= 1; $i++ ) {
				for ( $j = -1; $j <= 1; $j++ ) {
					foreach ( $grid[ ( $gx + $i ) . ':' . ( $gy + $j ) ] ?? array() as $s ) {
						if ( $only !== null && ! isset( $only[ $s[0] ] ) ) { continue; }
						$d = self::seg_dist( $x, $y, $s[1], $s[2], $s[3], $s[4] );
						if ( $d < $best[1] ) { $best = array( $s[0], $d ); }
					}
				}
			}
			return $best[1] <= $max ? $best : array( -1, INF );
		};
		$local_set = array();
		foreach ( $ways as $i => $w ) {
			if ( ! $w['major'] ) { $local_set[ $i ] = true; }
		}

		// --- houses -> street ---------------------------------------------
		$houses = $wpdb->get_results(
			"SELECT id, house_number, street, lat, lng FROM {$wpdb->prefix}ss_addresses
			  WHERE lat IS NOT NULL AND lat <> 0 AND zip IN ('06489','06479','06444','06467')",
			ARRAY_A
		);
		$h_way = array();
		$unmatched = 0;
		foreach ( $houses as $hi => $h ) {
			$x   = (float) $h['lng'];
			$y   = (float) $h['lat'];
			$key = self::street_key( $h['street'] );
			$wi  = -1;
			foreach ( self::key_variants( $key ) as $kv ) {
				if ( ! isset( $by_key[ $kv ] ) ) { continue; }
				// Nearest stretch of the street with this name.
				list( $wi ) = $nearest( $x, $y, array_fill_keys( $by_key[ $kv ], true ), 600 );
				if ( $wi >= 0 ) { break; }
			}
			if ( $wi < 0 ) {
				list( $wi ) = $nearest( $x, $y, null, 150 );
				$unmatched++;
			}
			$h_way[ $hi ] = $wi;
		}

		// --- neighbourhoods -------------------------------------------------
		// A house on a major road joins the nearest local neighbourhood, so it
		// sits inside some map, but is marked don't-walk.
		$nb = array(); // root => ['houses'=>[hi...]]
		foreach ( $houses as $hi => $h ) {
			$wi = $h_way[ $hi ];
			if ( $wi < 0 ) { continue; }
			if ( $ways[ $wi ]['major'] ) {
				list( $lw ) = $nearest( (float) $h['lng'], (float) $h['lat'], $local_set, 400 );
				$root = $lw >= 0 ? $find( $lw ) : 'major-' . $wi;
			} else {
				$root = $find( $wi );
			}
			$nb[ $root ][] = $hi;
		}

		// Units to size: one street within one neighbourhood.
		$units = array(); // list of ['nb'=>root,'key','name','houses'=>[hi],'walk'=>n,'major'=>bool,'x','y']
		foreach ( $nb as $root => $list ) {
			$by_street = array();
			foreach ( $list as $hi ) {
				$wi = $h_way[ $hi ];
				$k  = $ways[ $wi ]['key'] !== '' ? $ways[ $wi ]['key'] : self::street_key( $houses[ $hi ]['street'] );
				$by_street[ $k ][] = $hi;
			}
			foreach ( $by_street as $k => $his ) {
				$wi0   = $h_way[ $his[0] ];
				$major = $ways[ $wi0 ]['major'] && ! $ways[ $wi0 ]['sidewalk'];
				$xs = array(); $ys = array();
				foreach ( $his as $hi ) { $xs[] = (float) $houses[ $hi ]['lng']; $ys[] = (float) $houses[ $hi ]['lat']; }
				$snap = array();
				foreach ( $his as $hi ) { $snap[ $h_way[ $hi ] ] = true; }
				$units[] = array( 'nb' => $root, 'key' => $k, 'ways' => array_keys( $snap ), 'name' => $ways[ $wi0 ]['name'] ?: ucwords( strtolower( $houses[ $his[0] ]['street'] ) ),
					'houses' => $his, 'walk' => $major ? 0 : count( $his ), 'major' => $major,
					'x' => array_sum( $xs ) / count( $xs ), 'y' => array_sum( $ys ) / count( $ys ) );
			}
		}

		// Split a street that alone is far bigger than a map, by house number.
		$split = array();
		foreach ( $units as $u ) {
			if ( $u['walk'] <= $target * 1.35 ) { $split[] = $u; continue; }
			usort( $u['houses'], function( $a, $b ) use ( $houses ) { return intval( $houses[ $a ]['house_number'] ) <=> intval( $houses[ $b ]['house_number'] ); } );
			foreach ( array_chunk( $u['houses'], $target ) as $chunk ) {
				$xs = array(); $ys = array();
				foreach ( $chunk as $hi ) { $xs[] = (float) $houses[ $hi ]['lng']; $ys[] = (float) $houses[ $hi ]['lat']; }
				$split[] = array_merge( $u, array( 'houses' => $chunk, 'walk' => count( $chunk ),
					'x' => array_sum( $xs ) / count( $xs ), 'y' => array_sum( $ys ) / count( $ys ) ) );
			}
		}
		$units = $split;

		// Group units into maps, neighbourhood by neighbourhood.
		$by_nb = array();
		foreach ( $units as $ui => $u ) { $by_nb[ $u['nb'] ][] = $ui; }
		$groups = array(); // [unit indexes]
		foreach ( $by_nb as $root => $uis ) {
			$walk = 0;
			foreach ( $uis as $ui ) { $walk += $units[ $ui ]['walk']; }
			if ( $walk <= $target * 1.35 ) { $groups[] = $uis; continue; }
			// Too big: sweep along the longer axis and cut into ~target chunks,
			// so each map is a contiguous slice rather than scattered streets.
			$xs = array_column( array_intersect_key( $units, array_flip( $uis ) ), 'x' );
			$ys = array_column( array_intersect_key( $units, array_flip( $uis ) ), 'y' );
			$wide = ( max( $xs ) - min( $xs ) ) * 0.75 > ( max( $ys ) - min( $ys ) );
			usort( $uis, function( $a, $b ) use ( $units, $wide ) {
				return $wide ? $units[ $a ]['x'] <=> $units[ $b ]['x'] : $units[ $b ]['y'] <=> $units[ $a ]['y'];
			} );
			$n_maps = max( 2, (int) round( $walk / $target ) );
			$per    = $walk / $n_maps;
			$cur = array(); $acc = 0;
			foreach ( $uis as $ui ) {
				$cur[] = $ui;
				$acc  += $units[ $ui ]['walk'];
				if ( $acc >= $per && count( $groups ) < PHP_INT_MAX ) { $groups[] = $cur; $cur = array(); $acc = 0; }
			}
			if ( $cur ) {
				if ( $acc < $per * 0.4 && $groups ) { $groups[ count( $groups ) - 1 ] = array_merge( $groups[ count( $groups ) - 1 ], $cur ); }
				else { $groups[] = $cur; }
			}
		}

		// Merge small groups into their nearest neighbour while it stays near size.
		$gstat = function( $g ) use ( $units ) {
			$w = 0; $x = 0; $y = 0; $n = 0;
			foreach ( $g as $ui ) { $w += $units[ $ui ]['walk']; $c = max( 1, count( $units[ $ui ]['houses'] ) ); $x += $units[ $ui ]['x'] * $c; $y += $units[ $ui ]['y'] * $c; $n += $c; }
			return array( $w, $n ? $x / $n : 0, $n ? $y / $n : 0 );
		};
		$changed = true;
		while ( $changed ) {
			$changed = false;
			$stats = array_map( $gstat, $groups );
			foreach ( $groups as $gi => $g ) {
				if ( $stats[ $gi ][0] >= $target * 0.7 ) { continue; }
				$best = -1; $bd = INF;
				foreach ( $groups as $gj => $h ) {
					if ( $gj === $gi || $stats[ $gj ][0] + $stats[ $gi ][0] > $target * 1.3 ) { continue; }
					$dx = ( $stats[ $gi ][1] - $stats[ $gj ][1] ) * self::m_per_deg_lng( $stats[ $gi ][2] );
					$dy = ( $stats[ $gi ][2] - $stats[ $gj ][2] ) * 110540;
					$d  = sqrt( $dx * $dx + $dy * $dy );
					if ( $d < $bd && $d < 2500 ) { $bd = $d; $best = $gj; }
				}
				if ( $best >= 0 ) {
					$groups[ $best ] = array_merge( $groups[ $best ], $g );
					unset( $groups[ $gi ] );
					$groups  = array_values( $groups );
					$changed = true;
					break;
				}
			}
		}

		// Number in rows, north to south, west to east.
		$stats = array_map( $gstat, $groups );
		$order = array_keys( $groups );
		$band  = 0.012;
		usort( $order, function( $a, $b ) use ( $stats, $band ) {
			$ra = (int) floor( -$stats[ $a ][2] / $band );
			$rb = (int) floor( -$stats[ $b ][2] / $band );
			return $ra === $rb ? $stats[ $a ][1] <=> $stats[ $b ][1] : $ra <=> $rb;
		} );

		// --- boundaries: maps fit together like puzzle pieces ------------------
		$jig = self::jigsaw( $groups, $units, $houses, $ways );

		// --- write -----------------------------------------------------------
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'maps' ) . ' WHERE plan_id = %d', $plan_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'pieces' ) . ' WHERE plan_id = %d', $plan_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'houses' ) . ' WHERE plan_id = %d', $plan_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'marks' ) . ' WHERE plan_id = %d', $plan_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'handout' ) . ' WHERE plan_id = %d', $plan_id ) );

		$num = 0;
		foreach ( $order as $gi ) {
			$num++;
			$pts = array();
			foreach ( $groups[ $gi ] as $ui ) {
				foreach ( $units[ $ui ]['houses'] as $hi ) { $pts[] = array( (float) $houses[ $hi ]['lng'], (float) $houses[ $hi ]['lat'] ); }
			}
			$wpdb->insert( self::t( 'maps' ), array(
				'plan_id' => $plan_id, 'number' => $num,
				'outline' => wp_json_encode( ! empty( $jig['rings'][ $gi ] ) ? $jig['rings'][ $gi ] : array( self::pad( self::hull( $pts ), 25 ) ) ),
				'tint' => $jig['tint'][ $gi ] ?? 0,
				'lat' => $jig['label'][ $gi ][1] ?? $stats[ $gi ][2], 'lng' => $jig['label'][ $gi ][0] ?? $stats[ $gi ][1],
			) );
			$map_id = (int) $wpdb->insert_id;

			foreach ( $groups[ $gi ] as $ui ) {
				$u   = $units[ $ui ];
				$nos = array();
				foreach ( $u['houses'] as $hi ) { $n = intval( $houses[ $hi ]['house_number'] ); if ( $n > 0 ) { $nos[] = $n; } }
				// The street's line: only the stretches of road that run past
				// this piece's houses, so a long road doesn't draw across
				// someone else's map.
				$cand = array();
				foreach ( $u['ways'] as $wi ) { $cand[ $wi ] = true; }
				if ( isset( $by_key[ $u['key'] ] ) ) {
					foreach ( $by_key[ $u['key'] ] as $wi ) { $cand[ $wi ] = true; }
				}
				$hp = array();
				$step = max( 1, (int) floor( count( $u['houses'] ) / 150 ) );
				for ( $k = 0, $nh = count( $u['houses'] ); $k < $nh; $k += $step ) {
					$hh = $houses[ $u['houses'][ $k ] ];
					$hp[] = array( (float) $hh['lng'] * self::m_per_deg_lng( (float) $hh['lat'] ), (float) $hh['lat'] * 110540 );
				}
				$lines = array();
				foreach ( array_keys( $cand ) as $wi ) {
					$run = array();
					// Densify to ~20 m steps: OSM puts few points on a straight
					// road, and a point-only test would drop whole streets.
					$dense = array();
					$wp    = $ways[ $wi ]['pts'];
					for ( $k = 0, $nw = count( $wp ); $k < $nw; $k++ ) {
						if ( $k > 0 ) {
							$a  = $wp[ $k - 1 ];
							$b  = $wp[ $k ];
							$dx = ( $b[0] - $a[0] ) * self::m_per_deg_lng( $a[1] );
							$dy = ( $b[1] - $a[1] ) * 110540;
							$n  = (int) floor( sqrt( $dx * $dx + $dy * $dy ) / 20 );
							for ( $j = 1; $j < $n; $j++ ) {
								$dense[] = array( round( $a[0] + ( $b[0] - $a[0] ) * $j / $n, 6 ), round( $a[1] + ( $b[1] - $a[1] ) * $j / $n, 6 ) );
							}
						}
						$dense[] = $wp[ $k ];
					}
					foreach ( $dense as $pt ) {
						$px = $pt[0] * self::m_per_deg_lng( $pt[1] );
						$py = $pt[1] * 110540;
						$near = false;
						foreach ( $hp as $q ) {
							if ( abs( $q[0] - $px ) < 110 && abs( $q[1] - $py ) < 110 ) { $near = true; break; }
						}
						if ( $near ) {
							$run[] = $pt;
						} else {
							if ( count( $run ) >= 2 ) { $lines[] = $run; }
							$run = array();
						}
					}
					if ( count( $run ) >= 2 ) { $lines[] = $run; }
				}
				$wpdb->insert( self::t( 'pieces' ), array(
					'plan_id' => $plan_id, 'map_id' => $map_id, 'street_key' => $u['key'], 'name' => $u['name'],
					'min_no' => $nos ? min( $nos ) : null, 'max_no' => $nos ? max( $nos ) : null,
					'houses' => count( $u['houses'] ), 'major' => $u['major'] ? 1 : 0,
					'geom' => wp_json_encode( $lines ), 'lat' => $u['y'], 'lng' => $u['x'],
				) );
				$piece_id = (int) $wpdb->insert_id;
				$vals = array();
				foreach ( $u['houses'] as $hi ) { $vals[] = $wpdb->prepare( '(%d,%d,%d)', $plan_id, $houses[ $hi ]['id'], $piece_id ); }
				foreach ( array_chunk( $vals, 500 ) as $c ) {
					$wpdb->query( 'INSERT INTO ' . self::t( 'houses' ) . ' (plan_id, address_id, piece_id) VALUES ' . implode( ',', $c ) );
				}
			}
		}

		$wpdb->update( self::t( 'plans' ), array( 'generated_at' => current_time( 'mysql', true ) ), array( 'id' => $plan_id ) );
		self::suggest_private_roads( $roads, $ways );

		return array( 'maps' => $num, 'houses' => count( $houses ), 'unmatched_name' => $unmatched );
	}

	/**
	 * OpenStreetMap marks private roads and gates. Those usually mean a condo
	 * association or private community, so they are offered as no-sale
	 * suggestions - never closed without an admin saying so.
	 */
	private static function suggest_private_roads( $roads, $ways ) {
		global $wpdb;
		$t    = self::t( 'nosale' );
		$priv = array();
		foreach ( $ways as $w ) {
			if ( $w['key'] !== '' && in_array( $w['access'], array( 'private', 'no' ), true ) ) {
				$priv[ $w['key'] ]['name']   = $w['name'];
				$priv[ $w['key'] ]['near'][] = $w['pts'];
			}
		}
		foreach ( $priv as $key => $p ) {
			$near   = wp_json_encode( $p['near'] );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE source = 'osm' AND street_key = %s", $key ) );
			if ( $exists ) {
				$wpdb->update( $t, array( 'near' => $near ), array( 'id' => $exists ) ); // pin older rows to the private stretch
				continue;
			}
			$has_houses = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::t( 'pieces' ) . ' WHERE street_key = %s LIMIT 1', $key ) );
			if ( ! $has_houses ) { continue; }
			$wpdb->insert( $t, array(
				'kind' => 'street', 'street_key' => $key, 'name' => $p['name'], 'near' => $near, 'reason' => 'private',
				'source' => 'osm', 'status' => 'suggested', 'note' => 'OpenStreetMap marks this road private.',
				'created_by' => 'OpenStreetMap',
			) );
		}
	}

	/** Re-pin OpenStreetMap suggestions to their private stretch, from the road data. */
	public static function backfill_osm_near() {
		$roads = self::load_roads();
		if ( is_wp_error( $roads ) ) {
			return $roads;
		}
		$ways = array();
		foreach ( $roads['ways'] as $w ) {
			$ways[] = array( 'key' => self::street_key( $w['name'] ), 'name' => $w['name'], 'access' => $w['access'], 'pts' => $w['pts'] );
		}
		self::suggest_private_roads( $roads, $ways );
		return true;
	}

	/**
	 * Is this house on the stretch a street rule means? A rule with no line
	 * covers every street of that name; one with a line ("near") only houses
	 * within ~400 m of it (parcel points can sit back from the road) - so closing the private Eastview Road (a park)
	 * leaves the public one, 5 km away, open.
	 */
	private static function near_rule( $rule, $lng, $lat ) {
		if ( empty( $rule['near'] ) ) {
			return true;
		}
		static $cache = array();
		if ( ! isset( $cache[ $rule['id'] ] ) ) {
			$cache[ $rule['id'] ] = json_decode( $rule['near'], true ) ?: array();
		}
		foreach ( $cache[ $rule['id'] ] as $line ) {
			for ( $i = 1, $n = count( $line ); $i < $n; $i++ ) {
				if ( self::seg_dist( $lng, $lat, $line[ $i - 1 ][0], $line[ $i - 1 ][1], $line[ $i ][0], $line[ $i ][1] ) < 400 ) {
					return true;
				}
			}
			if ( 1 === count( $line ) && self::seg_dist( $lng, $lat, $line[0][0], $line[0][1], $line[0][0], $line[0][1] ) < 400 ) {
				return true;
			}
		}
		return false;
	}

	// ------------------------------------------------------------------
	// Reading a plan
	// ------------------------------------------------------------------

	/** Active no-sale rules that apply this season. */
	private static function active_nosale( $season_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . self::t( 'nosale' ) . " WHERE status = 'active' AND ( scope = 'permanent' OR season_id = %d )",
			$season_id
		), ARRAY_A );
	}

	/**
	 * Walkable houses per piece: houses on it, less don't-walk, less houses an
	 * active no-sale rule covers. Computed live so a new rule changes counts
	 * everywhere at once.
	 */
	public static function piece_counts( $plan ) {
		global $wpdb;
		$rules  = self::active_nosale( intval( $plan['season_id'] ) );
		$pieces = $wpdb->get_results( $wpdb->prepare( 'SELECT id, street_key, houses, major FROM ' . self::t( 'pieces' ) . ' WHERE plan_id = %d', $plan['id'] ), OBJECT_K );
		$out    = array();
		foreach ( $pieces as $id => $p ) {
			$out[ $id ] = array( 'walk' => $p->major ? 0 : intval( $p->houses ), 'blocked' => 0, 'reasons' => array(), 'skip' => array(), 'rules' => array() );
		}
		if ( ! $rules ) {
			return $out;
		}
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT h.piece_id, h.address_id, a.house_number, a.lat, a.lng, p.street_key, p.major
			   FROM ' . self::t( 'houses' ) . ' h
			   JOIN ' . self::t( 'pieces' ) . " p ON p.id = h.piece_id
			   JOIN {$wpdb->prefix}ss_addresses a ON a.id = h.address_id
			  WHERE h.plan_id = %d",
			$plan['id']
		), ARRAY_A );
		$areas = array();
		foreach ( $rules as $r ) {
			if ( $r['kind'] === 'area' ) { $areas[] = array( $r, json_decode( $r['area'], true ) ); }
		}
		// "Whole street" covers every house on every stretch of that street -
		// decided per stretch, not per house, so a house set far back from the
		// road is still on it. A same-named street across town (two Eastview
		// Roads) is a different street and isn't joined in.
		$whole = array();
		foreach ( $rules as $r ) {
			if ( 'street' !== $r['kind'] || empty( $r['whole'] ) ) { continue; }
			$near = json_decode( (string) $r['near'], true ) ?: array();
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, geom FROM ' . self::t( 'pieces' ) . ' WHERE plan_id = %d AND street_key = %s',
				$plan['id'], $r['street_key'] ), ARRAY_A ) as $pc ) {
				if ( ! $near || self::lines_touch( $near, json_decode( $pc['geom'], true ) ?: array(), 800 ) ) {
					$whole[ intval( $pc['id'] ) ] = $r;
				}
			}
		}
		foreach ( $rows as $h ) {
			if ( $h['major'] ) { continue; }
			$n   = intval( $h['house_number'] );
			$hit = $whole[ intval( $h['piece_id'] ) ] ?? null;
			foreach ( ( $hit ? array() : $rules ) as $r ) {
				if ( $r['kind'] === 'house' && intval( $r['address_id'] ) === intval( $h['address_id'] ) ) { $hit = $r; break; }
				if ( $r['kind'] === 'street' && empty( $r['whole'] ) && $r['street_key'] === $h['street_key'] && self::near_rule( $r, (float) $h['lng'], (float) $h['lat'] ) ) { $hit = $r; break; }
				if ( $r['kind'] === 'range' && $r['street_key'] === $h['street_key'] && $n >= intval( $r['from_no'] ) && $n <= intval( $r['to_no'] ) && self::near_rule( $r, (float) $h['lng'], (float) $h['lat'] ) ) { $hit = $r; break; }
			}
			if ( ! $hit ) {
				foreach ( $areas as $a ) {
					if ( is_array( $a[1] ) && self::point_in_poly( (float) $h['lng'], (float) $h['lat'], $a[1] ) ) { $hit = $a[0]; break; }
				}
			}
			if ( $hit ) {
				$pid = intval( $h['piece_id'] );
				$out[ $pid ]['walk']--;
				$out[ $pid ]['blocked']++;
				$out[ $pid ]['reasons'][ $hit['reason'] ] = true;
				$out[ $pid ]['rules'][ intval( $hit['id'] ) ] = true;
				if ( $n > 0 ) { $out[ $pid ]['skip'][] = $n; }
			}
		}
		foreach ( $out as &$o ) {
			$o['reasons'] = array_keys( $o['reasons'] );
			$o['rules']   = array_keys( $o['rules'] );
			sort( $o['skip'] );
			$o['skip'] = array_slice( $o['skip'], 0, 30 );
		}
		return $out;
	}

	/** Outlines are stored as a list of rings; older plans hold one bare ring. */
	private static function rings_of( $o ) {
		if ( ! is_array( $o ) || ! $o ) { return array(); }
		return is_numeric( $o[0][0] ?? null ) ? array( $o ) : $o;
	}

	/** Latest mark per piece. */
	private static function piece_marks( $plan_id, $piece_ids = null ) {
		global $wpdb;
		$t   = self::t( 'marks' );
		$sql = $wpdb->prepare( "SELECT m.* FROM {$t} m JOIN ( SELECT piece_id, MAX(id) mid FROM {$t} WHERE plan_id = %d GROUP BY piece_id ) x ON x.mid = m.id", $plan_id );
		$out = array();
		foreach ( $wpdb->get_results( $sql, ARRAY_A ) as $m ) {
			if ( $piece_ids === null || isset( $piece_ids[ $m['piece_id'] ] ) ) { $out[ intval( $m['piece_id'] ) ] = $m; }
		}
		return $out;
	}

	private static function team_names() {
		global $wpdb;
		return $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}ss_teams", OBJECT_K );
	}

	/**
	 * Everything the admin map needs in one response.
	 */
	public static function plan_data( $plan_id, $map_ids = null ) {
		global $wpdb;
		$plan = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'plans' ) . ' WHERE id = %d', $plan_id ), ARRAY_A );
		if ( ! $plan ) {
			return new WP_Error( 'no_plan', 'Plan not found.', array( 'status' => 404 ) );
		}
		$counts = self::piece_counts( $plan );
		$marks  = self::piece_marks( $plan_id );
		$teams  = self::team_names();

		$where  = $map_ids ? ' AND map_id IN (' . implode( ',', array_map( 'intval', $map_ids ) ) . ')' : '';
		$pieces = array();
		$maps   = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'maps' ) . ' WHERE plan_id = %d' . ( $map_ids ? ' AND id IN (' . implode( ',', array_map( 'intval', $map_ids ) ) . ')' : '' ) . ' ORDER BY number', $plan_id ), ARRAY_A ) as $m ) {
			$maps[ intval( $m['id'] ) ] = array( 'id' => intval( $m['id'] ), 'number' => intval( $m['number'] ),
				'outline' => self::rings_of( json_decode( $m['outline'], true ) ), 'tint' => intval( $m['tint'] ?? 0 ),
				'lat' => (float) $m['lat'], 'lng' => (float) $m['lng'],
				'walk' => 0, 'left' => 0, 'streets' => 0, 'houses' => 0 );
		}
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'pieces' ) . ' WHERE plan_id = %d' . $where, $plan_id ), ARRAY_A ) as $p ) {
			$id  = intval( $p['id'] );
			$c   = $counts[ $id ] ?? array( 'walk' => 0, 'blocked' => 0, 'reasons' => array(), 'skip' => array(), 'rules' => array() );
			$mk  = $marks[ $id ] ?? null;
			$st  = $mk ? $mk['status'] : 'open';
			$pieces[] = array(
				'id' => $id, 'map_id' => intval( $p['map_id'] ), 'name' => $p['name'], 'key' => $p['street_key'],
				'min' => $p['min_no'] !== null ? intval( $p['min_no'] ) : null, 'max' => $p['max_no'] !== null ? intval( $p['max_no'] ) : null,
				'houses' => intval( $p['houses'] ), 'walk' => $c['walk'], 'blocked' => $c['blocked'], 'reasons' => $c['reasons'], 'skip' => $c['skip'], 'rules' => $c['rules'],
				'major' => (bool) $p['major'], 'lines' => json_decode( $p['geom'], true ) ?: array(),
				'status' => $st, 'note' => $mk ? $mk['note'] : '', 'by' => $mk ? $mk['by_name'] : '',
				'team' => $mk && $mk['team_id'] && isset( $teams[ $mk['team_id'] ] ) ? $teams[ $mk['team_id'] ]->name : '',
			);
			$mid = intval( $p['map_id'] );
			if ( isset( $maps[ $mid ] ) ) {
				$maps[ $mid ]['walk']   += $c['walk'];
				$maps[ $mid ]['houses'] += intval( $p['houses'] );
				$maps[ $mid ]['streets']++;
				if ( $st !== 'done' ) { $maps[ $mid ]['left'] += $st === 'part' ? (int) round( $c['walk'] / 2 ) : $c['walk']; }
			}
		}
		return array( 'plan' => $plan, 'maps' => array_values( $maps ), 'pieces' => $pieces );
	}

	// ------------------------------------------------------------------
	// Capacity and handout
	// ------------------------------------------------------------------

	/** Team-days for the plan's season: who sells on which day, and how many kids. */
	public static function team_days( $season_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id campaign_id, c.campaign_date, s.team_id, t.name team, COUNT(*) kids
			   FROM {$wpdb->prefix}ss_signups s
			   JOIN {$wpdb->prefix}ss_campaigns c ON c.id = s.campaign_id
			   JOIN {$wpdb->prefix}ss_teams t ON t.id = s.team_id
			  WHERE c.season_id = %d AND s.is_driver = 0 AND s.status = 'active'
			  GROUP BY c.id, s.team_id ORDER BY c.campaign_date, kids DESC",
			$season_id
		), ARRAY_A );
	}

	public static function capacity( $plan_id ) {
		$data = self::plan_data( $plan_id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$supply = 0;
		foreach ( $data['maps'] as $m ) { $supply += $m['walk']; }
		$per_kid = intval( get_option( self::PER_KID_OPTION, self::DEFAULT_PER_KID ) );
		$days    = array();
		$demand  = 0;
		foreach ( self::team_days( intval( $data['plan']['season_id'] ) ) as $td ) {
			$need = intval( $td['kids'] ) * $per_kid;
			$demand += $need;
			$d = $td['campaign_date'];
			if ( ! isset( $days[ $d ] ) ) { $days[ $d ] = array( 'date' => $d, 'teams' => 0, 'kids' => 0, 'need' => 0 ); }
			$days[ $d ]['teams']++;
			$days[ $d ]['kids'] += intval( $td['kids'] );
			$days[ $d ]['need'] += $need;
		}
		return array( 'walkable' => $supply, 'demand' => $demand, 'per_kid' => $per_kid,
			'maps' => count( $data['maps'] ), 'days' => array_values( $days ),
			'shortfall' => max( 0, $demand - $supply ) );
	}

	/**
	 * Suggest a sale day's handout: biggest teams first, each wanting about
	 * per-kid x kids houses, taken from the maps with the most left. A map can
	 * be shared; a team can take more than one. In a squeeze every team's share
	 * shrinks in proportion so nobody goes home with nothing.
	 */
	public static function suggest_handout( $plan_id, $campaign_id ) {
		global $wpdb;
		$data = self::plan_data( $plan_id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$teams = array_values( array_filter( self::team_days( intval( $data['plan']['season_id'] ) ), function( $td ) use ( $campaign_id ) {
			return intval( $td['campaign_id'] ) === intval( $campaign_id );
		} ) );
		$per_kid = intval( get_option( self::PER_KID_OPTION, self::DEFAULT_PER_KID ) );

		// Maps already handed out on an earlier day for this plan count as in
		// use: what is left on them still counts, so they come back round.
		$left = array();
		foreach ( $data['maps'] as $m ) {
			if ( $m['left'] > 0 ) { $left[ $m['id'] ] = $m['left']; }
		}
		$need_total = 0;
		foreach ( $teams as $td ) { $need_total += intval( $td['kids'] ) * $per_kid; }
		$supply = array_sum( $left );
		$scale  = ( $need_total > 0 && $supply < $need_total ) ? $supply / $need_total : 1;

		$numbers = array();
		$where   = array();
		foreach ( $data['maps'] as $m ) { $numbers[ $m['id'] ] = $m['number']; $where[ $m['id'] ] = array( $m['lng'], $m['lat'] ); }
		$dist = function( $a, $b ) use ( $where ) {
			$dx = ( $where[ $a ][0] - $where[ $b ][0] ) * 83000;
			$dy = ( $where[ $a ][1] - $where[ $b ][1] ) * 111000;
			return sqrt( $dx * $dx + $dy * $dy );
		};
		$out = array();
		foreach ( $teams as $td ) {
			$full = (int) round( intval( $td['kids'] ) * $per_kid * $scale );
			$want = $full;
			$got  = array();
			$home = null;
			while ( $want > 0 ) {
				// First map: the one with the most left. After that: the
				// nearest map with something left, so a team's area is together.
				$pick = null;
				foreach ( $left as $mid => $n ) {
					if ( $n <= 0 ) { continue; }
					if ( $pick === null ) { $pick = $mid; continue; }
					$better = $home === null ? $n > $left[ $pick ] : $dist( $home, $mid ) < $dist( $home, $pick );
					if ( $better ) { $pick = $mid; }
				}
				if ( $pick === null ) { break; }
				// Don't hand over a sliver: a second map only for a real chunk.
				if ( $home !== null && $want < 80 ) { break; }
				$n = $left[ $pick ];
				// Take the whole map when it is only a little more than needed.
				$take = $n <= $want * 1.25 ? $n : $want;
				$got[] = array( 'map_id' => $pick, 'number' => $numbers[ $pick ], 'houses' => $take, 'shared' => $take < $n );
				$left[ $pick ] -= $take;
				$want -= $take;
				if ( $home === null ) { $home = $pick; }
			}
			$out[] = array( 'team_id' => intval( $td['team_id'] ), 'team' => $td['team'], 'kids' => intval( $td['kids'] ),
				'target' => $full, 'maps' => $got );
		}
		return array( 'campaign_id' => intval( $campaign_id ), 'scaled' => $scale < 1, 'scale' => round( $scale, 2 ), 'teams' => $out );
	}

	public static function save_handout( $plan_id, $campaign_id, $rows ) {
		global $wpdb;
		$t = self::t( 'handout' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE plan_id = %d AND campaign_id = %d", $plan_id, $campaign_id ) );
		foreach ( (array) $rows as $r ) {
			$seq = 0;
			foreach ( (array) ( $r['maps'] ?? array() ) as $mid ) {
				$seq++;
				$wpdb->insert( $t, array( 'plan_id' => $plan_id, 'campaign_id' => $campaign_id, 'team_id' => intval( $r['team_id'] ),
					'map_id' => intval( $mid ), 'seq' => $seq, 'status' => $seq === 1 ? 'active' : 'queued' ) );
			}
		}
		return true;
	}

	/** team_id => [map ids] in order. $status null = every map not handed back. */
	public static function handout_for( $plan_id, $campaign_id, $status = null ) {
		global $wpdb;
		$out = array();
		foreach ( self::handout_rows( $plan_id, $campaign_id ) as $r ) {
			if ( $r['status'] === 'released' || ( $status && $r['status'] !== $status ) ) { continue; }
			$out[ intval( $r['team_id'] ) ][] = intval( $r['map_id'] );
		}
		return $out;
	}

	public static function handout_rows( $plan_id, $campaign_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT h.*, m.number FROM ' . self::t( 'handout' ) . ' h JOIN ' . self::t( 'maps' ) . ' m ON m.id = h.map_id
			  WHERE h.plan_id = %d AND h.campaign_id = %d ORDER BY h.team_id, h.seq, h.id',
			$plan_id, $campaign_id
		), ARRAY_A );
	}

	/**
	 * Maps nobody has today, with something left on them, nearest first to
	 * the team's current area.
	 */
	public static function open_maps_near( $plan_id, $campaign_id, $near_map_ids, $limit = 3, $team_id = 0 ) {
		global $wpdb;
		$data  = self::plan_data( $plan_id );
		$taken = array();
		foreach ( self::handout_rows( $plan_id, $campaign_id ) as $r ) {
			// Held by someone, or already handed back by this team today.
			if ( $r['status'] !== 'released' || intval( $r['team_id'] ) === intval( $team_id ) ) { $taken[ intval( $r['map_id'] ) ] = true; }
		}
		$from = array();
		foreach ( $data['maps'] as $m ) {
			if ( in_array( $m['id'], $near_map_ids, true ) ) { $from[] = array( $m['lng'], $m['lat'] ); }
		}
		$out = array();
		foreach ( $data['maps'] as $m ) {
			if ( isset( $taken[ $m['id'] ] ) || $m['left'] < 40 ) { continue; }
			$d = INF;
			foreach ( $from as $f ) {
				$dx = ( $m['lng'] - $f[0] ) * 83000;
				$dy = ( $m['lat'] - $f[1] ) * 111000;
				$d  = min( $d, sqrt( $dx * $dx + $dy * $dy ) );
			}
			$out[] = array( 'map_id' => $m['id'], 'number' => $m['number'], 'left' => $m['left'], 'km' => is_finite( $d ) ? round( $d / 1000, 1 ) : null );
		}
		usort( $out, function( $a, $b ) { return ( $a['km'] ?? 99 ) <=> ( $b['km'] ?? 99 ); } );
		return array_slice( $out, 0, $limit );
	}

	// ------------------------------------------------------------------
	// Marks and no-sale
	// ------------------------------------------------------------------

	public static function mark( $plan_id, $piece_id, $status, $note, $who, $kind, $campaign_id = null, $team_id = null ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'done', 'part', 'open' ), true ) ) {
			return new WP_Error( 'bad_status', 'Status must be done, part or open.', array( 'status' => 400 ) );
		}
		$wpdb->insert( self::t( 'marks' ), array(
			'plan_id' => $plan_id, 'piece_id' => $piece_id, 'campaign_id' => $campaign_id, 'team_id' => $team_id,
			'status' => $status, 'note' => mb_substr( sanitize_text_field( $note ), 0, 255 ),
			'by_name' => $who, 'by_kind' => $kind,
		) );
		return true;
	}

	public static function add_nosale( $row, $who, $source = 'admin' ) {
		global $wpdb;
		$kind = in_array( $row['kind'] ?? '', array( 'street', 'range', 'house', 'area' ), true ) ? $row['kind'] : '';
		if ( ! $kind ) {
			return new WP_Error( 'bad_kind', 'Choose a street, part of a street, a house or an area.', array( 'status' => 400 ) );
		}
		$reason = isset( self::REASONS[ $row['reason'] ?? '' ] ) ? $row['reason'] : 'other';
		$scope  = ( $row['scope'] ?? '' ) === 'season' ? 'season' : 'permanent';
		$data   = array(
			'kind' => $kind, 'reason' => $reason, 'scope' => $scope,
			'season_id' => $scope === 'season' ? intval( Subsales_Database::current_season_id() ) : null,
			'source' => $source, 'status' => $source === 'admin' ? 'active' : 'suggested',
			'note' => mb_substr( sanitize_text_field( $row['note'] ?? '' ), 0, 255 ), 'created_by' => $who,
		);
		if ( in_array( $kind, array( 'street', 'range' ), true ) ) {
			if ( ! empty( $row['piece_id'] ) ) {
				$lines = self::stretch_lines( intval( $row['piece_id'] ), ! empty( $row['whole'] ) );
				if ( $lines ) { $data['near'] = wp_json_encode( $lines ); }
			}
			$data['whole'] = ! empty( $row['whole'] ) ? 1 : 0;
			$data['name']       = sanitize_text_field( $row['name'] ?? '' );
			$data['street_key'] = self::street_key( $data['name'] );
			if ( $data['street_key'] === '' ) {
				return new WP_Error( 'no_street', 'Which street?', array( 'status' => 400 ) );
			}
		}
		if ( $kind === 'range' ) {
			$data['from_no'] = intval( $row['from_no'] ?? 0 );
			$data['to_no']   = intval( $row['to_no'] ?? 0 );
			if ( $data['to_no'] < $data['from_no'] ) { list( $data['from_no'], $data['to_no'] ) = array( $data['to_no'], $data['from_no'] ); }
		}
		if ( $kind === 'house' ) {
			$data['address_id'] = intval( $row['address_id'] ?? 0 );
		}
		if ( $kind === 'area' ) {
			$poly = array();
			foreach ( (array) ( $row['area'] ?? array() ) as $p ) {
				if ( is_array( $p ) && count( $p ) === 2 ) { $poly[] = array( round( (float) $p[0], 6 ), round( (float) $p[1], 6 ) ); }
			}
			if ( count( $poly ) < 3 ) {
				return new WP_Error( 'bad_area', 'Draw at least three points.', array( 'status' => 400 ) );
			}
			$data['area'] = wp_json_encode( $poly );
		}
		$wpdb->insert( self::t( 'nosale' ), $data );
		$id = intval( $wpdb->insert_id );
		if ( 'active' === $data['status'] ) {
			self::resolve_covered( $id );
		}
		return $id;
	}

	/**
	 * Once an admin has decided a street, a still-waiting suggestion for the
	 * same street (an OpenStreetMap hint, a driver's report) is answered too -
	 * it shouldn't sit in "Waiting for a decision" asking the same question.
	 * Same street = same name and the same stretch (not a same-named street
	 * across town).
	 */
	public static function resolve_covered( $rule_id ) {
		global $wpdb;
		$t    = self::t( 'nosale' );
		$rule = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $rule_id ), ARRAY_A );
		if ( ! $rule || 'active' !== $rule['status'] || '' === (string) $rule['street_key'] ) {
			return;
		}
		$near = json_decode( (string) $rule['near'], true ) ?: array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, near FROM {$t} WHERE status = 'suggested' AND street_key = %s AND id <> %d",
			$rule['street_key'], $rule_id ), ARRAY_A ) as $s ) {
			$other = json_decode( (string) $s['near'], true ) ?: array();
			if ( ! $near || ! $other || self::lines_touch( $near, $other, 800 ) ) {
				$wpdb->update( $t, array( 'status' => 'dismissed', 'decided_by' => 'Already decided (entry #' . $rule_id . ')',
					'decided_at' => current_time( 'mysql', true ) ), array( 'id' => $s['id'] ) );
			}
		}
	}

	/**
	 * The line(s) a street rule covers. One stretch, or the whole street: every
	 * stretch of the same name that joins up with it (gaps under ~800 m, chained),
	 * so all of Queen St is covered but a same-named street across town isn't.
	 */
	/** Do two sets of lines come within $m metres of each other (point to point)? */
	public static function lines_touch( $a, $b, $m ) {
		foreach ( (array) $a as $la ) { foreach ( (array) $la as $p ) { foreach ( (array) $b as $lb ) { foreach ( (array) $lb as $q ) {
			if ( abs( $p[0] - $q[0] ) * 83000 < $m && abs( $p[1] - $q[1] ) * 111000 < $m ) { return true; }
		} } } }
		return false;
	}

	private static function stretch_lines( $piece_id, $whole ) {
		global $wpdb;
		$t     = self::t( 'pieces' );
		$piece = $wpdb->get_row( $wpdb->prepare( "SELECT plan_id, street_key, geom FROM {$t} WHERE id = %d", $piece_id ), ARRAY_A );
		if ( ! $piece ) {
			return array();
		}
		$lines = json_decode( $piece['geom'], true ) ?: array();
		if ( ! $whole ) {
			return $lines;
		}
		$rest = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, geom FROM {$t} WHERE plan_id = %d AND street_key = %s AND id <> %d",
			$piece['plan_id'], $piece['street_key'], $piece_id ), ARRAY_A ) as $r ) {
			$rest[ $r['id'] ] = json_decode( $r['geom'], true ) ?: array();
		}
		$touches = function( $a, $b ) { return Subsales_Routes::lines_touch( $a, $b, 800 ); };
		do {
			$grew = false;
			foreach ( $rest as $id => $g ) {
				if ( $touches( $lines, $g ) ) {
					$lines = array_merge( $lines, $g );
					unset( $rest[ $id ] );
					$grew = true;
				}
			}
		} while ( $grew );
		return $lines;
	}

	public static function decide_nosale( $id, $decision, $who, $from_no = 0, $to_no = 0 ) {
		global $wpdb;
		$map = array(
			'season'    => array( 'status' => 'active', 'scope' => 'season', 'season_id' => intval( Subsales_Database::current_season_id() ) ),
			'permanent' => array( 'status' => 'active', 'scope' => 'permanent', 'season_id' => null ),
			'dismiss'   => array( 'status' => 'dismissed' ),
			// Undo: back into the queue to be decided again.
			'review'    => array( 'status' => 'suggested', 'scope' => 'permanent', 'season_id' => null ),
		);
		if ( ! isset( $map[ $decision ] ) ) {
			return new WP_Error( 'bad_decision', 'Close for this season, close for good, or dismiss.', array( 'status' => 400 ) );
		}
		// Closing only part of a reported street: it becomes a house-number range.
		if ( 'dismiss' !== $decision && $from_no > 0 ) {
			$map[ $decision ] += array( 'kind' => 'range', 'from_no' => min( $from_no, $to_no ), 'to_no' => max( $from_no, $to_no ) );
		}
		$wpdb->update( self::t( 'nosale' ), $map[ $decision ] + array( 'decided_by' => $who, 'decided_at' => current_time( 'mysql', true ) ), array( 'id' => intval( $id ) ) );
		self::resolve_covered( intval( $id ) );
		return true;
	}

	public static function nosale_list() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'nosale' ) . ' ORDER BY status DESC, id DESC', ARRAY_A );
	}

	// ------------------------------------------------------------------
	// Drivers: sign in with their own name and phone, the same check the
	// driver sign-up's "manage your days" uses.
	// ------------------------------------------------------------------

	private static function token_secret() {
		return wp_salt( 'auth' ) . '|subsales-routes';
	}

	public static function issue_token( $member_id, $preview = '' ) {
		$exp  = time() + self::TOKEN_HOURS * 3600;
		$body = $member_id . '.' . $exp . '.' . $preview;
		return base64_encode( $body ) . '.' . hash_hmac( 'sha256', $body, self::token_secret() );
	}

	public static function read_token( $token ) {
		$parts = explode( '.', (string) $token );
		if ( count( $parts ) !== 2 ) { return null; }
		$body = base64_decode( $parts[0], true );
		if ( ! $body || ! hash_equals( hash_hmac( 'sha256', $body, self::token_secret() ), $parts[1] ) ) { return null; }
		list( $mid, $exp, $preview ) = array_pad( explode( '.', $body, 3 ), 3, '' );
		if ( intval( $exp ) < time() ) { return null; }
		return array( 'member_id' => intval( $mid ), 'preview' => $preview );
	}

	/** The plan in use for a season: the newest one. */
	public static function plan_for_season( $season_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'plans' ) . ' WHERE season_id = %d ORDER BY id DESC LIMIT 1', $season_id ), ARRAY_A );
	}

	/**
	 * A driver's team-days and the maps handed to them. Normally today's, from
	 * their own driving sign-ups. In preview ('campaign:team') an admin sees
	 * exactly what that team's driver would.
	 */
	public static function driver_today( $who ) {
		global $wpdb;
		$plan = null;
		$rows = array();
		if ( $who['preview'] !== '' ) {
			list( $cid, $tid ) = array_map( 'intval', explode( ':', $who['preview'] ) );
			$season = (int) $wpdb->get_var( $wpdb->prepare( "SELECT season_id FROM {$wpdb->prefix}ss_campaigns WHERE id = %d", $cid ) );
			$plan   = self::plan_for_season( $season );
			$rows   = array( array( 'campaign_id' => $cid, 'team_id' => $tid ) );
		} else {
			$rows   = $wpdb->get_results( $wpdb->prepare(
				"SELECT s.campaign_id, s.team_id, c.season_id FROM {$wpdb->prefix}ss_signups s
				   JOIN {$wpdb->prefix}ss_campaigns c ON c.id = s.campaign_id
				  WHERE s.user_id = %d AND s.is_driver = 1 AND s.status = 'active' AND c.campaign_date = %s",
				$who['member_id'], current_time( 'Y-m-d' )
			), ARRAY_A );
			$plan = $rows ? self::plan_for_season( intval( $rows[0]['season_id'] ) ) : null;
			if ( ( ! $rows || ! $plan ) && self::is_tester( $who['member_id'] ) && self::demo_day() !== '' ) {
				list( $cid, $tid ) = array_map( 'intval', explode( ':', self::demo_day() ) );
				$season = (int) $wpdb->get_var( $wpdb->prepare( "SELECT season_id FROM {$wpdb->prefix}ss_campaigns WHERE id = %d", $cid ) );
				$plan   = self::plan_for_season( $season );
				$rows   = array( array( 'campaign_id' => $cid, 'team_id' => $tid ) );
				$demo   = true;
			}
		}
		if ( ! $plan ) {
			return array( 'plan_id' => 0, 'days' => array(), 'message' => $rows ? 'No sales maps have been made for this season yet.' : 'You are not signed up to drive today.' );
		}
		$teams = self::team_names();
		$days  = array();
		foreach ( $rows as $r ) {
			$cid  = intval( $r['campaign_id'] );
			$tid  = intval( $r['team_id'] );
			$maps = self::handout_for( $plan['id'], $cid, 'active' )[ $tid ] ?? array();
			$next = array();
			foreach ( self::handout_rows( $plan['id'], $cid ) as $hr ) {
				if ( intval( $hr['team_id'] ) === $tid && $hr['status'] === 'queued' ) {
					$next[] = array( 'map_id' => intval( $hr['map_id'] ), 'number' => intval( $hr['number'] ) );
				}
			}
			$date = $wpdb->get_var( $wpdb->prepare( "SELECT campaign_date FROM {$wpdb->prefix}ss_campaigns WHERE id = %d", $cid ) );
			$data = $maps ? self::plan_data( $plan['id'], $maps ) : array( 'maps' => array(), 'pieces' => array() );
			foreach ( $data['pieces'] as &$p ) { unset( $p['by'] ); } // who marked it is admin business
			unset( $p );
			$days[] = array( 'campaign_id' => $cid, 'team_id' => $tid, 'team' => isset( $teams[ $tid ] ) ? $teams[ $tid ]->name : '',
				'date' => $date, 'maps' => $data['maps'], 'pieces' => $data['pieces'], 'next' => $next );
		}
		return array( 'plan_id' => intval( $plan['id'] ), 'days' => $days, 'reasons' => self::REASONS,
			'preview' => $who['preview'] !== '', 'demo' => ! empty( $demo ), 'driver' => $who['preview'] !== '' ? 'Admin preview' : self::driver_name( $who ),
			'message' => $days ? '' : 'You are not driving today, or your team has no map yet.' );
	}

	// ------------------------------------------------------------------
	// REST
	// ------------------------------------------------------------------

	public static function register_routes() {
		$ns    = 'order-manager/v1';
		$admin = function() { return current_user_can( 'manage_options' ); };
		$on    = function() { return Subsales_Routes::enabled(); };
		$drv   = function( $r ) {
			if ( Subsales_Routes::enabled() ) { return true; }
			$who = Subsales_Routes::read_token( $r->get_header( 'X-Driver-Token' ) ?: $r->get_param( 'token' ) );
			return $who && ( $who['preview'] !== '' || Subsales_Routes::is_tester( $who['member_id'] ) );
		};

		register_rest_route( $ns, '/routes/plans', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_plans' ), 'permission_callback' => $admin ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_plan_create' ), 'permission_callback' => $admin ),
		) );
		register_rest_route( $ns, '/routes/plans/(?P<id>\d+)', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_plan' ), 'permission_callback' => $admin,
		) );
		register_rest_route( $ns, '/routes/plans/(?P<id>\d+)/generate', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_generate' ), 'permission_callback' => $admin,
		) );
		register_rest_route( $ns, '/routes/plans/(?P<id>\d+)/handout', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_handout' ), 'permission_callback' => $admin ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_handout_save' ), 'permission_callback' => $admin ),
		) );
		register_rest_route( $ns, '/routes/past-sales', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_past_sales' ), 'permission_callback' => $admin,
		) );
		register_rest_route( $ns, '/routes/plans/(?P<id>\d+)/actual', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_actual' ), 'permission_callback' => $admin,
		) );
		register_rest_route( $ns, '/routes/pieces/(?P<id>\d+)', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_piece' ), 'permission_callback' => $admin,
		) );
		register_rest_route( $ns, '/routes/nosale', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_nosale_list' ), 'permission_callback' => $admin ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_nosale_add' ), 'permission_callback' => $admin ),
		) );
		register_rest_route( $ns, '/routes/nosale/(?P<id>\d+)', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_nosale_decide' ), 'permission_callback' => $admin,
		) );
		register_rest_route( $ns, '/routes/preview-token', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_preview_token' ), 'permission_callback' => $admin,
		) );

		// Driver side: off entirely unless the prototype is switched on. The
		// sign-in rides the existing login rate limit in Caddy.
		register_rest_route( $ns, '/routes/driver/login', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_driver_login' ), 'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/routes/demo', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_demo' ), 'permission_callback' => $admin ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_demo_save' ), 'permission_callback' => $admin ),
		) );
		register_rest_route( $ns, '/routes/driver/today', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_driver_today' ), 'permission_callback' => $drv,
		) );
		register_rest_route( $ns, '/routes/driver/mark', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_driver_mark' ), 'permission_callback' => $drv,
		) );
		register_rest_route( $ns, '/routes/driver/release', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_driver_release' ), 'permission_callback' => $drv,
		) );
		register_rest_route( $ns, '/routes/driver/take', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_driver_take' ), 'permission_callback' => $drv,
		) );
		register_rest_route( $ns, '/routes/driver/ping', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_driver_ping' ), 'permission_callback' => $drv,
		) );
		register_rest_route( $ns, '/routes/plans/(?P<id>\d+)/drivers', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_where_drivers' ), 'permission_callback' => $admin,
		) );
		register_rest_route( $ns, '/routes/driver/flag', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_driver_flag' ), 'permission_callback' => $drv,
		) );
	}

	private static function admin_name() {
		return wp_get_current_user()->display_name;
	}

	public static function rest_plans() {
		global $wpdb;
		$plans = $wpdb->get_results( 'SELECT p.*, s.label season FROM ' . self::t( 'plans' ) . " p LEFT JOIN {$wpdb->prefix}ss_seasons s ON s.id = p.season_id ORDER BY p.id DESC", ARRAY_A );
		$seasons = $wpdb->get_results( "SELECT id, label FROM {$wpdb->prefix}ss_seasons ORDER BY id DESC", ARRAY_A );
		return rest_ensure_response( array( 'plans' => $plans, 'seasons' => $seasons, 'reasons' => self::REASONS,
			'target' => intval( get_option( self::TARGET_OPTION, self::DEFAULT_TARGET ) ) ) );
	}

	public static function rest_plan_create( $r ) {
		global $wpdb;
		$season = intval( $r->get_param( 'season_id' ) );
		$target = max( 100, intval( $r->get_param( 'target' ) ?: get_option( self::TARGET_OPTION, self::DEFAULT_TARGET ) ) );
		$label  = sanitize_text_field( $r->get_param( 'label' ) ?: 'Maps' );
		$wpdb->insert( self::t( 'plans' ), array( 'season_id' => $season, 'label' => $label, 'target' => $target ) );
		$id  = intval( $wpdb->insert_id );
		$res = self::generate( $id );
		return is_wp_error( $res ) ? $res : rest_ensure_response( array( 'id' => $id ) + $res );
	}

	public static function rest_plan( $r ) {
		$id   = intval( $r['id'] );
		$data = self::plan_data( $id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data['capacity'] = self::capacity( $id );
		$data['days']     = array();
		global $wpdb;
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, campaign_date FROM {$wpdb->prefix}ss_campaigns WHERE season_id = %d ORDER BY campaign_date", $data['plan']['season_id'] ), ARRAY_A ) as $c ) {
			$data['days'][] = array( 'id' => intval( $c['id'] ), 'date' => $c['campaign_date'] );
		}
		return rest_ensure_response( $data );
	}

	public static function rest_generate( $r ) {
		global $wpdb;
		$id = intval( $r['id'] );
		if ( $r->get_param( 'target' ) ) {
			$wpdb->update( self::t( 'plans' ), array( 'target' => max( 100, intval( $r->get_param( 'target' ) ) ) ), array( 'id' => $id ) );
		}
		$res = self::generate( $id );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	public static function rest_handout( $r ) {
		$id  = intval( $r['id'] );
		$cid = intval( $r->get_param( 'campaign_id' ) );
		$s   = self::suggest_handout( $id, $cid );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$s['saved'] = self::handout_for( $id, $cid );
		$s['rows']  = array_map( function( $hr ) {
			return array( 'team_id' => intval( $hr['team_id'] ), 'number' => intval( $hr['number'] ), 'status' => $hr['status'],
				'source' => $hr['source'], 'reason' => $hr['reason'], 'note' => $hr['note'] );
		}, self::handout_rows( $id, $cid ) );
		return rest_ensure_response( $s );
	}

	/**
	 * Where teams really sold on a day: order GPS points by team. Admin only,
	 * no addresses or names - it is there to compare the drafted maps against.
	 */
	/**
	 * Every house that bought in a season, as dots - from the address typed on
	 * the order (matched in the town list), so a dot is the customer's house,
	 * not where the seller stood. Admin only; no names or addresses sent.
	 */
	public static function rest_past_sales( $r ) {
		global $wpdb;
		$season = intval( $r->get_param( 'season_id' ) );
		$rows   = $wpdb->get_results( $wpdb->prepare(
			"SELECT address, order_data FROM {$wpdb->prefix}ss_orders WHERE deleted = 0 AND season_id = %d", $season ), ARRAY_A );
		$pts = array();
		$seen = array();
		$missed = 0;
		foreach ( $rows as $o ) {
			$res = Subsales_Address_Helper::resolve_delivery_point( $o );
			if ( 'donation' === $res['source'] ) { continue; }
			if ( null === $res['lat'] ) { $missed++; continue; }
			$k = round( $res['lat'], 5 ) . ',' . round( $res['lng'], 5 );
			if ( isset( $seen[ $k ] ) ) { $pts[ $seen[ $k ] ][2]++; continue; }
			$seen[ $k ] = count( $pts );
			$pts[] = array( round( $res['lat'], 5 ), round( $res['lng'], 5 ), 1 );
		}
		return rest_ensure_response( array( 'points' => $pts, 'orders' => count( $rows ), 'not_placed' => $missed ) );
	}

	public static function rest_actual( $r ) {
		global $wpdb;
		$cid  = intval( $r->get_param( 'campaign_id' ) );
		$c    = $wpdb->get_row( $wpdb->prepare( "SELECT campaign_date, season_id FROM {$wpdb->prefix}ss_campaigns WHERE id = %d", $cid ), ARRAY_A );
		if ( ! $c ) {
			return rest_ensure_response( array( 'points' => array() ) );
		}
		$tz    = wp_timezone();
		$start = ( new DateTime( $c['campaign_date'] . ' 00:00:00', $tz ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$end   = ( new DateTime( $c['campaign_date'] . ' 23:59:59', $tz ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT o.team_id, o.order_data, t.name FROM {$wpdb->prefix}ss_orders o LEFT JOIN {$wpdb->prefix}ss_teams t ON t.id = o.team_id
			  WHERE o.deleted = 0 AND o.season_id = %d AND o.created_at BETWEEN %s AND %s",
			$c['season_id'], $start, $end
		), ARRAY_A );
		$pts = array();
		foreach ( $rows as $o ) {
			$d = json_decode( $o['order_data'], true );
			$g = $d['geo'] ?? null;
			if ( is_array( $g ) && ! empty( $g['latitude'] ) && ( $g['accuracy'] ?? 999 ) < 150 ) {
				$pts[] = array( round( (float) $g['latitude'], 5 ), round( (float) $g['longitude'], 5 ), intval( $o['team_id'] ), (string) $o['name'] );
			}
		}
		return rest_ensure_response( array( 'points' => $pts ) );
	}

	public static function rest_handout_save( $r ) {
		self::save_handout( intval( $r['id'] ), intval( $r->get_param( 'campaign_id' ) ), (array) $r->get_param( 'teams' ) );
		return rest_ensure_response( array( 'success' => true ) );
	}

	/** Admin: mark a street, or move it to another map. */
	public static function rest_piece( $r ) {
		global $wpdb;
		$id    = intval( $r['id'] );
		$piece = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'pieces' ) . ' WHERE id = %d', $id ), ARRAY_A );
		if ( ! $piece ) {
			return new WP_Error( 'not_found', 'Street not found.', array( 'status' => 404 ) );
		}
		if ( null !== $r->get_param( 'walkable' ) ) {
			// Flip a road between walk / don't walk for this plan.
			$wpdb->update( self::t( 'pieces' ), array( 'major' => $r->get_param( 'walkable' ) ? 0 : 1 ), array( 'id' => $id ) );
		}
		if ( $r->get_param( 'map_id' ) ) {
			$wpdb->update( self::t( 'pieces' ), array( 'map_id' => intval( $r->get_param( 'map_id' ) ) ), array( 'id' => $id ) );
		}
		if ( $r->get_param( 'status' ) ) {
			$res = self::mark( intval( $piece['plan_id'] ), $id, $r->get_param( 'status' ), (string) $r->get_param( 'note' ), self::admin_name(), 'admin',
				$r->get_param( 'campaign_id' ) ? intval( $r->get_param( 'campaign_id' ) ) : null, $r->get_param( 'team_id' ) ? intval( $r->get_param( 'team_id' ) ) : null );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		return rest_ensure_response( array( 'success' => true ) );
	}

	public static function rest_nosale_list() {
		return rest_ensure_response( array( 'rules' => self::nosale_list(), 'reasons' => self::REASONS ) );
	}

	public static function rest_nosale_add( $r ) {
		$res = self::add_nosale( (array) $r->get_json_params(), self::admin_name(), 'admin' );
		return is_wp_error( $res ) ? $res : rest_ensure_response( array( 'id' => $res ) );
	}

	public static function rest_nosale_decide( $r ) {
		$res = self::decide_nosale( intval( $r['id'] ), (string) $r->get_param( 'decision' ), self::admin_name(),
			intval( $r->get_param( 'from_no' ) ), intval( $r->get_param( 'to_no' ) ) ?: intval( $r->get_param( 'from_no' ) ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( array( 'success' => true ) );
	}

	/** Who may try the driver map, and which team-day they see. */
	public static function rest_demo() {
		global $wpdb;
		$ids  = self::testers();
		$list = $ids ? $wpdb->get_results( 'SELECT id, name FROM ' . $wpdb->prefix . 'ss_team_members WHERE id IN (' . implode( ',', $ids ) . ')', ARRAY_A ) : array();
		$demo = self::demo_day();
		$label = '';
		if ( $demo !== '' ) {
			list( $cid, $tid ) = array_map( 'intval', explode( ':', $demo ) );
			$date  = $wpdb->get_var( $wpdb->prepare( "SELECT campaign_date FROM {$wpdb->prefix}ss_campaigns WHERE id = %d", $cid ) );
			$team  = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_teams WHERE id = %d", $tid ) );
			$label = trim( $team . ' — ' . $date, ' —' );
		}
		return rest_ensure_response( array( 'testers' => $list, 'demo' => $demo, 'demo_label' => $label, 'url' => home_url( '/driver-map/' ), 'enabled' => self::enabled() ) );
	}

	public static function rest_demo_save( $r ) {
		global $wpdb;
		$ids = self::testers();
		if ( $r->get_param( 'remove' ) ) {
			$ids = array_values( array_diff( $ids, array( intval( $r->get_param( 'remove' ) ) ) ) );
		}
		if ( $r->get_param( 'phone' ) ) {
			$phone = preg_replace( '/\D/', '', (string) $r->get_param( 'phone' ) );
			$m = $wpdb->get_row( $wpdb->prepare( "SELECT id, name FROM {$wpdb->prefix}ss_team_members WHERE phone = %s", $phone ), ARRAY_A );
			if ( ! $m || ! Subsales_Driver_Signup::name_matches( (string) $r->get_param( 'name' ), $m['name'] ) ) {
				return new WP_Error( 'not_found', 'No one with that name and phone number is in the system.', array( 'status' => 404 ) );
			}
			$ids[] = intval( $m['id'] );
		}
		update_option( 'subsales_routes_testers', array_values( array_unique( $ids ) ), false );
		if ( $r->get_param( 'campaign_id' ) && $r->get_param( 'team_id' ) ) {
			update_option( 'subsales_routes_demo', intval( $r->get_param( 'campaign_id' ) ) . ':' . intval( $r->get_param( 'team_id' ) ), false );
		}
		return self::rest_demo();
	}

	/** A token that shows the driver screen for one team-day, for admins. */
	public static function rest_preview_token( $r ) {
		$cid = intval( $r->get_param( 'campaign_id' ) );
		$tid = intval( $r->get_param( 'team_id' ) );
		return rest_ensure_response( array( 'token' => self::issue_token( 0, $cid . ':' . $tid ),
			'url' => home_url( '/driver-map/' ) ) );
	}

	public static function rest_driver_login( $r ) {
		global $wpdb;
		$name  = sanitize_text_field( (string) $r->get_param( 'name' ) );
		$phone = preg_replace( '/\D/', '', (string) $r->get_param( 'phone' ) );
		$m     = strlen( $phone ) === 10 ? $wpdb->get_row( $wpdb->prepare( "SELECT id, name FROM {$wpdb->prefix}ss_team_members WHERE phone = %s", $phone ), ARRAY_A ) : null;
		// Same real name check as the driver sign-up, and one answer for every miss.
		if ( ! $m || ! Subsales_Driver_Signup::name_matches( $name, $m['name'] ) ) {
			return new WP_Error( 'not_found', 'We could not find a driver with that name and phone number.', array( 'status' => 404 ) );
		}
		// Until the map is switched on, only the people an admin listed can sign in.
		if ( ! self::enabled() && ! self::is_tester( $m['id'] ) ) {
			return new WP_Error( 'not_found', 'We could not find a driver with that name and phone number.', array( 'status' => 404 ) );
		}
		$drives = self::is_tester( $m['id'] ) ? 1 : (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}ss_signups WHERE user_id = %d AND is_driver = 1 AND status = 'active'", $m['id'] ) );
		if ( ! $drives ) {
			return new WP_Error( 'not_found', 'We could not find a driver with that name and phone number.', array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'token' => self::issue_token( intval( $m['id'] ) ), 'name' => $m['name'] ) );
	}

	private static function who( $r ) {
		$who = self::read_token( $r->get_header( 'X-Driver-Token' ) ?: $r->get_param( 'token' ) );
		return $who ? $who : new WP_Error( 'signed_out', 'Please sign in again.', array( 'status' => 401 ) );
	}

	public static function rest_driver_today( $r ) {
		$who = self::who( $r );
		return is_wp_error( $who ) ? $who : rest_ensure_response( self::driver_today( $who ) );
	}

	/** May this driver touch this street? Only on a map handed to their team that day. */
	private static function driver_owns_piece( $who, $piece_id, &$ctx ) {
		$today = self::driver_today( $who );
		foreach ( $today['days'] as $d ) {
			foreach ( $d['pieces'] as $p ) {
				if ( intval( $p['id'] ) === intval( $piece_id ) ) {
					$ctx = array( 'plan_id' => $today['plan_id'], 'campaign_id' => $d['campaign_id'], 'team_id' => $d['team_id'], 'piece' => $p );
					return true;
				}
			}
		}
		return false;
	}

	private static function driver_name( $who ) {
		global $wpdb;
		if ( $who['preview'] !== '' ) {
			return 'Admin preview';
		}
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", $who['member_id'] ) );
	}

	public static function rest_driver_mark( $r ) {
		$who = self::who( $r );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$ctx = null;
		if ( ! self::driver_owns_piece( $who, intval( $r->get_param( 'piece_id' ) ), $ctx ) ) {
			return new WP_Error( 'not_yours', 'That street is not on your team\'s map today.', array( 'status' => 403 ) );
		}
		$res = self::mark( $ctx['plan_id'], intval( $r->get_param( 'piece_id' ) ), (string) $r->get_param( 'status' ), (string) $r->get_param( 'note' ),
			self::driver_name( $who ), 'driver', $ctx['campaign_id'], $ctx['team_id'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( array( 'success' => true ) );
	}

	/** The team-day this token's driver is working (the first, if several). */
	private static function driver_day( $who, $campaign_id = 0 ) {
		$today = self::driver_today( $who );
		foreach ( $today['days'] as $d ) {
			if ( ! $campaign_id || intval( $d['campaign_id'] ) === intval( $campaign_id ) ) {
				return array( $today['plan_id'], $d );
			}
		}
		return array( 0, null );
	}

	/**
	 * "We're done with this map" or "This map doesn't work". The map is
	 * handed back; the next one lined up opens. With none lined up, the
	 * driver is offered the nearest open maps to take.
	 */
	public static function rest_driver_release( $r ) {
		global $wpdb;
		$who = self::who( $r );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		list( $plan_id, $day ) = self::driver_day( $who, intval( $r->get_param( 'campaign_id' ) ) );
		$map_id = intval( $r->get_param( 'map_id' ) );
		if ( ! $day || ! in_array( $map_id, array_column( $day['maps'], 'id' ), true ) ) {
			return new WP_Error( 'not_yours', 'That map is not open for your team today.', array( 'status' => 403 ) );
		}
		$reason = in_array( $r->get_param( 'reason' ), array( 'done', 'doesnt_work' ), true ) ? $r->get_param( 'reason' ) : 'done';
		$t = self::t( 'handout' );
		$wpdb->update( $t, array( 'status' => 'released', 'reason' => $reason, 'note' => mb_substr( sanitize_text_field( (string) $r->get_param( 'note' ) ), 0, 255 ),
			'changed_at' => current_time( 'mysql', true ) ),
			array( 'plan_id' => $plan_id, 'campaign_id' => $day['campaign_id'], 'team_id' => $day['team_id'], 'map_id' => $map_id ) );
		$next = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$t} WHERE plan_id = %d AND campaign_id = %d AND team_id = %d AND status = 'queued' ORDER BY seq, id LIMIT 1",
			$plan_id, $day['campaign_id'], $day['team_id'] ), ARRAY_A );
		if ( $next ) {
			$wpdb->update( $t, array( 'status' => 'active', 'changed_at' => current_time( 'mysql', true ) ), array( 'id' => $next['id'] ) );
			return rest_ensure_response( array( 'opened' => true ) );
		}
		$still = array_values( array_diff( array_column( $day['maps'], 'id' ), array( $map_id ) ) );
		return rest_ensure_response( array( 'opened' => false, 'still_open' => count( $still ),
			'choices' => self::open_maps_near( $plan_id, $day['campaign_id'], $still ?: array( $map_id ), 3, $day['team_id'] ) ) );
	}

	/** The nearest open maps, for a driver with nothing lined up. */
	public static function rest_driver_take( $r ) {
		global $wpdb;
		$who = self::who( $r );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		list( $plan_id, $day ) = self::driver_day( $who, intval( $r->get_param( 'campaign_id' ) ) );
		if ( ! $day ) {
			return new WP_Error( 'no_day', 'You are not driving today.', array( 'status' => 403 ) );
		}
		$map_id = intval( $r->get_param( 'map_id' ) );
		if ( ! $map_id ) {
			// Just asking what's near.
			$near = array_column( $day['maps'], 'id' );
			if ( ! $near ) {
				foreach ( self::handout_rows( $plan_id, $day['campaign_id'] ) as $hr ) {
					if ( intval( $hr['team_id'] ) === intval( $day['team_id'] ) ) { $near[] = intval( $hr['map_id'] ); }
				}
			}
			return rest_ensure_response( array( 'choices' => self::open_maps_near( $plan_id, $day['campaign_id'], $near, 3, $day['team_id'] ) ) );
		}
		$t = self::t( 'handout' );
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT team_id FROM {$t} WHERE plan_id = %d AND campaign_id = %d AND map_id = %d AND status <> 'released' LIMIT 1",
			$plan_id, $day['campaign_id'], $map_id ) );
		if ( $held ) {
			return new WP_Error( 'taken', 'Another team just took that map. Pick another.', array( 'status' => 409 ) );
		}
		$seq = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(seq) FROM {$t} WHERE plan_id = %d AND campaign_id = %d AND team_id = %d",
			$plan_id, $day['campaign_id'], $day['team_id'] ) );
		$wpdb->replace( $t, array( 'plan_id' => $plan_id, 'campaign_id' => $day['campaign_id'], 'team_id' => $day['team_id'], 'map_id' => $map_id,
			'seq' => $seq, 'status' => 'active', 'source' => 'driver', 'changed_at' => current_time( 'mysql', true ) ) );
		// Two teams tapping the same map at once: the first one keeps it.
		$first = $wpdb->get_var( $wpdb->prepare( "SELECT team_id FROM {$t} WHERE plan_id = %d AND campaign_id = %d AND map_id = %d AND status <> 'released' ORDER BY id LIMIT 1",
			$plan_id, $day['campaign_id'], $map_id ) );
		if ( intval( $first ) !== intval( $day['team_id'] ) ) {
			$wpdb->delete( $t, array( 'plan_id' => $plan_id, 'campaign_id' => $day['campaign_id'], 'team_id' => $day['team_id'], 'map_id' => $map_id ) );
			return new WP_Error( 'taken', 'Another team just took that map. Pick another.', array( 'status' => 409 ) );
		}
		return rest_ensure_response( array( 'success' => true ) );
	}

	/** Where the driver is, while the map is open on their phone. */
	public static function rest_driver_ping( $r ) {
		global $wpdb;
		$who = self::who( $r );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		list( , $day ) = self::driver_day( $who );
		$lat = (float) $r->get_param( 'lat' );
		$lng = (float) $r->get_param( 'lng' );
		if ( ! $day || ! $lat || ! $lng || abs( $lat ) > 90 || abs( $lng ) > 180 ) {
			return rest_ensure_response( array( 'stored' => false ) );
		}
		$wpdb->insert( self::t( 'pings' ), array(
			'campaign_id' => $day['campaign_id'], 'team_id' => $day['team_id'], 'member_id' => intval( $who['member_id'] ),
			'lat' => round( $lat, 6 ), 'lng' => round( $lng, 6 ), 'accuracy' => min( 9999, (int) $r->get_param( 'accuracy' ) ),
			'created_at' => current_time( 'mysql', true ),
		) );
		return rest_ensure_response( array( 'stored' => true ) );
	}

	/**
	 * Admin: each team's latest known position today. From the driver map,
	 * and from the sales app's own heartbeat when a driver has that open.
	 */
	public static function rest_where_drivers( $r ) {
		global $wpdb;
		$cid  = intval( $r->get_param( 'campaign_id' ) );
		$since = ( new DateTime( current_time( 'Y-m-d' ) . ' 00:00:00', wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$teams = self::team_names();
		$best  = array();
		foreach ( $wpdb->get_results( $wpdb->prepare(
			'SELECT p.team_id, p.lat, p.lng, p.accuracy, p.created_at FROM ' . self::t( 'pings' ) . ' p
			  JOIN ( SELECT team_id, MAX(id) mid FROM ' . self::t( 'pings' ) . ' WHERE campaign_id = %d AND created_at >= %s GROUP BY team_id ) x ON x.mid = p.id',
			$cid, $since ), ARRAY_A ) as $p ) {
			$best[ intval( $p['team_id'] ) ] = array( 'lat' => (float) $p['lat'], 'lng' => (float) $p['lng'], 'acc' => intval( $p['accuracy'] ), 'at' => $p['created_at'], 'src' => 'map' );
		}
		// Sales app: heartbeats from sessions signed in as a driver of that team today.
		foreach ( $wpdb->get_results( $wpdb->prepare(
			"SELECT s.team_id, hb.gps_latitude lat, hb.gps_longitude lng, hb.gps_accuracy acc, hb.heartbeat_at at
			   FROM {$wpdb->prefix}ss_signups s
			   JOIN {$wpdb->prefix}ss_pwa_sessions ps ON ps.user_id = s.user_id AND ps.team_id = s.team_id
			   JOIN {$wpdb->prefix}ss_pwa_heartbeats hb ON hb.session_id = ps.session_id
			  WHERE s.campaign_id = %d AND s.is_driver = 1 AND s.status = 'active'
			    AND hb.heartbeat_at >= %s AND hb.gps_latitude IS NOT NULL
			  ORDER BY hb.heartbeat_at",
			$cid, $since ), ARRAY_A ) as $p ) {
			$tid = intval( $p['team_id'] );
			if ( ! isset( $best[ $tid ] ) || strcmp( $p['at'], $best[ $tid ]['at'] ) > 0 ) {
				$best[ $tid ] = array( 'lat' => (float) $p['lat'], 'lng' => (float) $p['lng'], 'acc' => intval( $p['acc'] ), 'at' => $p['at'], 'src' => 'sales app' );
			}
		}
		$out = array();
		foreach ( $best as $tid => $b ) {
			$out[] = $b + array( 'team_id' => $tid, 'team' => isset( $teams[ $tid ] ) ? $teams[ $tid ]->name : '',
				'mins' => max( 0, (int) round( ( time() - strtotime( $b['at'] . ' UTC' ) ) / 60 ) ) );
		}
		return rest_ensure_response( array( 'drivers' => $out ) );
	}

	/** A driver's report: construction, no soliciting, unsafe. An admin decides. */
	public static function rest_driver_flag( $r ) {
		$who = self::who( $r );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$ctx = null;
		if ( ! self::driver_owns_piece( $who, intval( $r->get_param( 'piece_id' ) ), $ctx ) ) {
			return new WP_Error( 'not_yours', 'That street is not on your team\'s map today.', array( 'status' => 403 ) );
		}
		$res = self::add_nosale( array( 'kind' => 'street', 'name' => $ctx['piece']['name'], 'piece_id' => $ctx['piece']['id'], 'reason' => (string) $r->get_param( 'reason' ),
			'note' => (string) $r->get_param( 'note' ) ), self::driver_name( $who ), 'driver' );
		return is_wp_error( $res ) ? $res : rest_ensure_response( array( 'success' => true ) );
	}

	// ------------------------------------------------------------------
	// Screens
	// ------------------------------------------------------------------

	public static function admin_menu() {
		add_submenu_page( 'subsales-management', 'Sales Maps (prototype)', 'Sales Maps (prototype)', 'manage_options',
			'subsales-routes', array( __CLASS__, 'render_admin' ) );
		add_submenu_page( 'subsales-management', 'Sales History', 'Sales History', 'manage_options',
			'subsales-sales-history', function() { include SUBSALES_PLUGIN_PATH . 'admin/sales-history-page.php'; } );
	}

	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		include SUBSALES_PLUGIN_PATH . 'admin/routes-page.php';
	}

	public static function catch_driver_page() {
		$path = trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
		if ( $path !== 'driver-map' ) {
			return;
		}
		// The page itself holds no data - every call behind it is gated - so it
		// loads for anyone. That lets an admin's preview link (token in the
		// #hash) open on a phone that isn't signed in. Real driver sign-in
		// still refuses until the prototype is switched on.
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		nocache_headers();
		include SUBSALES_PLUGIN_PATH . 'pwa-routes/driver.php';
		exit;
	}
}
