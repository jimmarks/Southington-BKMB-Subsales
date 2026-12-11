<?php
/**
 * Driver hand-off: the parent driving a team today passes the day to another
 * adult mid-sale. The new person becomes a second driver for that team-day,
 * and the first driver stays on the record (both can open the money view).
 *
 * Also: a small signed app token, issued at sign-in to the sales app. Every
 * other sales-app call still identifies the user by X-User-ID alone; the
 * hand-off, which adds a person with access to a team's money and children's
 * names, does not trust that on its own.
 *
 * @package Subsales_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Subsales_App_Token {

	const DAYS = 14; // long enough to cover a sale weekend and offline sync

	private static function key() {
		return wp_salt( 'auth' ) . '|subsales-app';
	}

	public static function issue( $member_id ) {
		$exp  = time() + self::DAYS * DAY_IN_SECONDS;
		$body = intval( $member_id ) . '.' . $exp;
		return $body . '.' . hash_hmac( 'sha256', $body, self::key() );
	}

	/** True when $token was issued to $member_id and has not expired. */
	public static function verify( $token, $member_id ) {
		$p = explode( '.', (string) $token );
		if ( count( $p ) !== 3 || intval( $p[0] ) !== intval( $member_id ) || intval( $p[1] ) < time() ) {
			return false;
		}
		return hash_equals( hash_hmac( 'sha256', $p[0] . '.' . $p[1], self::key() ), $p[2] );
	}
}

class Subsales_Driver_Handoff {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route( 'order-manager/v1', '/driver/handoff', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_status' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_handoff' ), 'permission_callback' => '__return_true' ),
		) );
	}

	/**
	 * Who is calling, and which of today's team-days they drive. Checks the
	 * signed token, not just the X-User-ID header.
	 */
	private static function caller_today( $request ) {
		global $wpdb;
		$user_id = intval( $request->get_header( 'X-User-ID' ) );
		$team_id = intval( $request->get_header( 'X-Team-ID' ) );
		$token   = (string) $request->get_header( 'X-App-Token' );
		if ( ! $user_id || ! $team_id ) {
			return new WP_Error( 'signed_out', 'Please sign in again.', array( 'status' => 401 ) );
		}
		if ( ! Subsales_App_Token::verify( $token, $user_id ) ) {
			return new WP_Error( 'old_sign_in', 'Please sign out and sign back in, then try the hand-off again.', array( 'status' => 401 ) );
		}
		$campaign_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT s.campaign_id FROM {$wpdb->prefix}ss_signups s
			   JOIN {$wpdb->prefix}ss_campaigns c ON c.id = s.campaign_id
			  WHERE s.user_id = %d AND s.team_id = %d AND s.is_driver = 1 AND s.status = 'active' AND c.campaign_date = %s
			  LIMIT 1",
			$user_id, $team_id, current_time( 'Y-m-d' )
		) );
		if ( ! $campaign_id ) {
			return new WP_Error( 'not_driving', 'You can only hand off on a day you are driving this team.', array( 'status' => 403 ) );
		}
		return array( 'user_id' => $user_id, 'team_id' => $team_id, 'campaign_id' => $campaign_id );
	}

	public static function drivers_for( $team_id, $campaign_id ) {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare(
			"SELECT m.name FROM {$wpdb->prefix}ss_signups s JOIN {$wpdb->prefix}ss_team_members m ON m.id = s.user_id
			  WHERE s.team_id = %d AND s.campaign_id = %d AND s.is_driver = 1 AND s.status = 'active' ORDER BY s.id",
			$team_id, $campaign_id
		) );
	}

	public static function rest_status( $request ) {
		$me = self::caller_today( $request );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		return rest_ensure_response( array( 'drivers' => self::drivers_for( $me['team_id'], $me['campaign_id'] ) ) );
	}

	public static function rest_handoff( $request ) {
		$me = self::caller_today( $request );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$res = self::add_driver( $me['team_id'], $me['campaign_id'], $request->get_param( 'name' ), $request->get_param( 'phone' ), $me['user_id'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Add a second driver to a team-day. Used by the hand-off and by admins.
	 * Never removes the existing driver.
	 *
	 * @param int    $by_user_id  Member handing off (0 = an admin).
	 */
	public static function add_driver( $team_id, $campaign_id, $name, $phone, $by_user_id = 0, $by_label = '' ) {
		global $wpdb;
		$name  = trim( sanitize_text_field( (string) $name ) );
		$phone = preg_replace( '/\D/', '', (string) $phone );
		if ( strlen( $phone ) === 11 && $phone[0] === '1' ) {
			$phone = substr( $phone, 1 );
		}
		if ( strlen( $name ) < 2 || strpos( $name, ' ' ) === false ) {
			return new WP_Error( 'name', 'Enter the new driver\'s first and last name.', array( 'status' => 400 ) );
		}
		if ( strlen( $phone ) !== 10 ) {
			return new WP_Error( 'phone', 'Enter the new driver\'s 10-digit phone number.', array( 'status' => 400 ) );
		}
		$members = $wpdb->prefix . 'ss_team_members';
		if ( $by_user_id && $phone === (string) $wpdb->get_var( $wpdb->prepare( "SELECT phone FROM {$members} WHERE id = %d", $by_user_id ) ) ) {
			return new WP_Error( 'same', 'That is your own phone number. Enter the new driver\'s.', array( 'status' => 400 ) );
		}
		// A phone already on file must go with the same person. Without this,
		// typing someone else's number would rename them and make them a driver.
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, name FROM {$members} WHERE phone = %s", $phone ), ARRAY_A );
		if ( $existing && ! Subsales_Driver_Signup::name_matches( $name, $existing['name'] ) ) {
			return new WP_Error( 'phone_taken', 'That phone number is already registered under a different name. Check the number, or ask an admin.', array( 'status' => 409 ) );
		}
		$member_id = $existing ? intval( $existing['id'] ) : Subsales_Database::get_or_create_driver_by_phone( $name, $phone );
		if ( is_wp_error( $member_id ) ) {
			return $member_id;
		}
		if ( ! $member_id ) {
			return new WP_Error( 'failed', 'Could not add the driver. Try again.', array( 'status' => 500 ) );
		}
		if ( $existing ) {
			// Same check get_or_create makes: a child selling this season can't drive.
			$sells = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}ss_signups sg JOIN {$wpdb->prefix}ss_teams t ON t.id = sg.team_id
				  WHERE sg.user_id = %d AND sg.is_driver = 0 AND sg.status = 'active' AND t.season_id = %d",
				$member_id, intval( Subsales_Database::current_season_id() )
			) );
			if ( $sells ) {
				return new WP_Error( 'phone_is_a_seller', 'That phone number belongs to a seller this season. Enter the adult\'s own phone number.', array( 'status' => 409 ) );
			}
			$wpdb->update( $members, array( 'status' => 'active' ), array( 'id' => $member_id ) );
		}

		Subsales_Database::link_member_to_team( $member_id, $team_id );
		$signups = $wpdb->prefix . 'ss_signups';
		$row = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$signups} WHERE user_id = %d AND team_id = %d AND campaign_id = %d", $member_id, $team_id, $campaign_id ) );
		if ( $row ) {
			$wpdb->update( $signups, array( 'is_driver' => 1, 'status' => 'active' ), array( 'id' => $row ) );
		} else {
			$wpdb->insert( $signups, array(
				'user_id' => $member_id, 'team_id' => $team_id, 'campaign_id' => $campaign_id,
				'is_driver' => 1, 'driver_for_user_id' => null, 'status' => 'active', 'created_at' => current_time( 'mysql' ),
			) );
		}

		$from = $by_user_id ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$members} WHERE id = %d", $by_user_id ) ) : $by_label;
		$wpdb->update( $wpdb->prefix . 'ss_team_campaigns',
			array( 'driver_name' => $name, 'driver_updated_by' => 'Hand-off from ' . $from, 'driver_updated_at' => current_time( 'mysql' ) ),
			array( 'team_id' => $team_id, 'campaign_id' => $campaign_id ) );

		subsales_log( 'INFO', 'driver', 'Driver hand-off', array(
			'team_id' => $team_id, 'campaign_id' => $campaign_id, 'new_member_id' => $member_id, 'from' => $from,
		) );

		return array( 'success' => true, 'drivers' => self::drivers_for( $team_id, $campaign_id ) );
	}
}
