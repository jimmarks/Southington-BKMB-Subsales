<?php
/**
 * Dev copy of the sales app at /portal-dev/ - for trying the driver's Route
 * screen inside the real app without touching /portal/.
 *
 * It is the same sales app (same app.js, same server, same data) with three
 * differences, all made in the page this file serves:
 *  - no service worker, so it never caches or interferes with /portal/;
 *  - sign-in goes to a dev endpoint that only lets in the Sales Maps testers,
 *    and offers them the teams they drive TODAY in any season (the real
 *    sign-in only offers the current season);
 *  - the Route screen (pwa-routes/route.js) is added to the driver view.
 *
 * Orders entered here are real orders. It's for drivers trying the map.
 *
 * @package Subsales_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Subsales_Dev_Portal {

	const SLUG = 'portal-dev';

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'catch_request' ), 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		// The dev app can run against a practice season (option
		// subsales_dev_season) instead of the live one, so trying things
		// never touches this season's teams, orders or totals. Only for
		// requests from the dev page, signed in as a Sales Maps tester.
		if ( ! empty( $_SERVER['HTTP_X_SUBSALES_DEV'] ) && get_option( 'subsales_dev_season' )
			&& Subsales_Routes::is_tester( intval( $_SERVER['HTTP_X_USER_ID'] ?? 0 ) ) ) {
			add_filter( 'pre_option_subsales_current_season_id', function() { return intval( get_option( 'subsales_dev_season' ) ); } );
		}
	}

	public static function register_routes() {
		register_rest_route( 'order-manager/v1', '/routes/dev-login', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_login' ), 'permission_callback' => '__return_true',
		) );
	}

	/** Same answer shape as /auth/login, for testers only. */
	public static function rest_login( $request ) {
		global $wpdb;
		$data  = (array) $request->get_json_params();
		$name  = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$phone = preg_replace( '/\D/', '', (string) ( $data['phone'] ?? '' ) );
		$m = strlen( $phone ) === 10 ? $wpdb->get_row( $wpdb->prepare( "SELECT id, name, email, phone FROM {$wpdb->prefix}ss_team_members WHERE phone = %s", $phone ), ARRAY_A ) : null;
		if ( ! $m || ! Subsales_Driver_Signup::name_matches( $name, $m['name'] ) || ! Subsales_Routes::is_tester( $m['id'] ) ) {
			return new WP_REST_Response( array( 'success' => false, 'message' => 'This dev app is only open to the people listed under Sales Maps -> Try it on your phone.' ), 403 );
		}
		$drive = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT s.team_id FROM {$wpdb->prefix}ss_signups s JOIN {$wpdb->prefix}ss_campaigns c ON c.id = s.campaign_id
			  WHERE s.user_id = %d AND s.is_driver = 1 AND s.status = 'active' AND c.campaign_date = %s",
			$m['id'], current_time( 'Y-m-d' )
		) ) );
		if ( ! $drive ) {
			return new WP_REST_Response( array( 'success' => false, 'message' => 'You are not signed up to drive a team today, so there is nothing to show here.' ), 403 );
		}
		$teams = $wpdb->get_results( 'SELECT id, name, access_code FROM ' . $wpdb->prefix . 'ss_teams WHERE id IN (' . implode( ',', $drive ) . ')', ARRAY_A );
		$want  = intval( $data['team_id'] ?? 0 );
		$sel   = null;
		foreach ( $teams as $t ) {
			if ( intval( $t['id'] ) === $want ) { $sel = $t; }
		}
		return new WP_REST_Response( array(
			'success' => true, 'mode' => 'user',
			'user' => array( 'id' => $m['id'], 'name' => $m['name'], 'email' => $m['email'], 'phone' => $m['phone'], 'driver_team_ids' => $drive ),
			'teams' => $teams, 'selected_team' => $sel, 'message' => 'Dev login',
		), 200 );
	}

	public static function catch_request() {
		$path = trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
		if ( $path !== self::SLUG && $path !== self::SLUG . '/index.html' ) {
			return;
		}
		$file = SUBSALES_PLUGIN_PATH . 'pwa/index.html';
		if ( ! file_exists( $file ) ) {
			return;
		}
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );

		$header_image_id = intval( get_option( 'subsales_header_image', 0 ) );
		$settings = array(
			'apiBase'                => esc_url_raw( rest_url( 'order-manager/v1' ) ),
			'pluginBase'             => SUBSALES_PLUGIN_URL . 'pwa/',
			'portalBase'             => esc_url_raw( home_url( '/' . self::SLUG . '/' ) ),
			'googleMapsApiKey'       => get_option( 'order_sync_google_maps_api_key', '' ),
			'brandName'              => get_option( 'subsales_branding', 'Subsales' ) . ' (dev)',
			'brandingImage'          => $header_image_id ? wp_get_attachment_url( $header_image_id ) : '',
			'assetVersion'           => SUBSALES_VERSION,
			'digitalPaymentsEnabled' => (bool) get_option( 'subsales_digital_payments_enabled', false ),
			'products'               => order_sync_get_products_config(),
		);
		$ver    = '?v=' . rawurlencode( SUBSALES_VERSION );
		$rv     = '?v=' . rawurlencode( SUBSALES_VERSION . '-' . filemtime( SUBSALES_PLUGIN_PATH . 'pwa-routes/route.js' ) );
		$routes = SUBSALES_PLUGIN_URL . 'pwa-routes/';
		$before = '<script>'
			// No service worker here: nothing cached, nothing that could touch /portal/.
			. "if('serviceWorker' in navigator){navigator.serviceWorker.register=function(){return Promise.reject(new Error('dev: no service worker'));};}"
			// Sign-in goes to the testers-only dev endpoint.
			. "(function(){var f=window.fetch;window.fetch=function(u,o){if(typeof u==='string'&&/\\/auth\\/login(\\?|$)/.test(u)){u=u.replace(/\\/auth\\/login/,'/routes/dev-login');}if(typeof u==='string'&&(u.charAt(0)==='/'||u.indexOf(location.origin)===0)){o=o||{};var h=new Headers(o.headers||{});h.set('X-Subsales-Dev','1');o.headers=h;}return f.call(this,u,o);};})();"
			. 'window.SUBSALES_PWA_CONFIG = ' . wp_json_encode( $settings ) . ';'
			. 'window.SSR_ROUTE = ' . wp_json_encode( array( 'api' => esc_url_raw( rest_url( 'order-manager/v1/routes/driver/' ) ) ) ) . ';'
			. '</script>';
		$after = '<link rel="stylesheet" href="' . esc_url( $routes . 'vendor/leaflet/leaflet.css' ) . '">'
			. '<link rel="stylesheet" href="' . esc_url( $routes . 'route.css' . $rv ) . '">'
			. '<script src="' . esc_url( $routes . 'vendor/leaflet/leaflet.js' ) . '"></script>'
			. '<script src="' . esc_url( $routes . 'route.js' . $rv ) . '"></script>';

		$html = file_get_contents( $file );
		$html = str_replace( 'href="styles.css"', 'href="' . esc_url( $settings['pluginBase'] . 'styles.css' ) . $ver . '"', $html );
		$html = str_replace( '<script src="app.js"></script>',
			$before . "\n<script src=\"" . esc_url( $settings['pluginBase'] . 'app.js' ) . $ver . "\"></script>\n" . $after, $html );
		$html = str_replace( '<body', '<body data-dev="1"', $html );

		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo $html;
		exit;
	}
}
