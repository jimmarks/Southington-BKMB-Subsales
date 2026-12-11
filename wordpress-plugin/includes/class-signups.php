<?php
/**
 * Signup/Campaign functionality for Subsales Management Plugin
 * 
 * Handles:
 * - Signup registration page at /signup/ endpoint
 * - Campaign management REST endpoints
 * - Team roster and driver assignment
 * - User signup tracking and management
 * 
 * @package Subsales_Management
 * @since 2.2.1.133
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Subsales_Signups {
    
    /**
     * Initialize the signup functionality
     */
    public static function init() {
        // Register hooks for signup page serving
        add_action( 'wp', array( __CLASS__, 'catch_signup_404' ), 1 );
        add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ), 1 );
        
        // Register REST API endpoints
        add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
    }
    
    /**
     * Add rewrite rules for /signup endpoint
     */
    public static function add_rewrite_rules() {
        add_rewrite_rule( '^signup(/(.*))?$', 'index.php?subsales_signup=1', 'top' );
        add_rewrite_tag( '%subsales_signup%', '([^&]+)' );
    }
    
    /**
     * Catch signup 404s at wp hook (earlier than template_redirect)
     */
    public static function catch_signup_404() {
        $req_path = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
        
        if ( $req_path === 'signup' || strpos( $req_path, 'signup/' ) === 0 ) {
            // Mark as not 404
            global $wp_query;
            $wp_query->is_404 = false;
            status_header( 200 );
            self::serve_signup_page();
            exit;
        }
    }
    
    /**
     * Serve the signup registration page at /signup/ endpoint
     */
    public static function serve_signup_page() {
        // Call the existing function in the main plugin file
        // The HTML is still in subsales-management.php for now
        if ( function_exists( 'subsales_serve_signup_page' ) ) {
            subsales_serve_signup_page();
        }
    }
    
    /**
     * Register REST API endpoints
     */
    public static function register_rest_routes() {
        // Signup settings
        register_rest_route( 'order-manager/v1', '/signup/settings', array(
            'methods' => 'GET',
            'callback' => array( __CLASS__, 'rest_signup_settings' ),
            'permission_callback' => '__return_true',
        ));
        
        // Submit signup
        register_rest_route( 'order-manager/v1', '/signup', array(
            'methods' => 'POST',
            'callback' => array( __CLASS__, 'rest_submit_signup' ),
            'permission_callback' => '__return_true',
        ));
        
        // Get user's signups
        // GET as well as POST: the mini-registration page calls
        // /my-signups?phone=... and only POST was ever registered, so that page
        // always reported "No registrations found". The handler already reads the
        // phone from either the query string or the body.
        register_rest_route( 'order-manager/v1', '/my-signups', array(
            'methods' => 'GET, POST',
            'callback' => array( __CLASS__, 'rest_get_my_signups' ),
            'permission_callback' => '__return_true',
        ));
        
        // Update signup (team switch)
        register_rest_route( 'order-manager/v1', '/my-signups/(?P<id>\d+)', array(
            'methods' => 'PUT',
            'callback' => array( __CLASS__, 'rest_update_signup' ),
            'permission_callback' => '__return_true',
        ));
        
        // Delete signup
        register_rest_route( 'order-manager/v1', '/my-signups/(?P<id>\d+)', array(
            'methods' => 'DELETE',
            'callback' => array( __CLASS__, 'rest_delete_signup' ),
            'permission_callback' => '__return_true',
        ));
        
        // Get team roster
        register_rest_route( 'order-manager/v1', '/team-roster', array(
            'methods' => 'GET',
            'callback' => array( __CLASS__, 'rest_get_team_roster' ),
            'permission_callback' => '__return_true',
        ));
        
        // Update team driver
        register_rest_route( 'order-manager/v1', '/team-driver', array(
            'methods' => 'PUT',
            'callback' => array( __CLASS__, 'rest_update_team_driver' ),
            'permission_callback' => '__return_true',
        ));
        
        // NOTE: GET /campaigns is registered in class-rest-api.php against
        // subsales_rest_get_campaigns(). This class used to register the same
        // route a second time; whichever loaded last silently won. The version
        // here selected columns that do not exist on ss_campaigns (name/date
        // rather than campaign_name/campaign_date), so if load order had ever
        // flipped, the seller app's sale-day list would have broken outright.
        // Removed - there is one GET /campaigns and it lives in class-rest-api.php.

        // Create campaign
        register_rest_route( 'order-manager/v1', '/campaigns', array(
            'methods' => 'POST',
            'callback' => array( __CLASS__, 'rest_create_campaign' ),
            // manage_options, not is_user_logged_in: a sale day is admin
            // configuration. The Subscriber account on this site passed the old
            // check, which would have let it create and remove sale days.
            'permission_callback' => function () { return current_user_can( 'manage_options' ); },
        ));
        
        // Delete campaign
        register_rest_route( 'order-manager/v1', '/campaigns/(?P<id>\d+)', array(
            'methods' => 'DELETE',
            'callback' => array( __CLASS__, 'rest_delete_campaign' ),
            'permission_callback' => function () { return current_user_can( 'manage_options' ); },
        ));
    }
    
    /**
     * GET /signup/settings - Get signup configuration
     */
    public static function rest_signup_settings( $request ) {
        // Identity first. The roster already knows who these kids are, so asking
        // them to pick a team before saying who they are meant we could not show
        // what they had already signed up for, and their name was typed rather
        // than matched. 'legacy' is the old team-first order, kept for anyone
        // who has deliberately set it.
        $mode = get_option( 'subsales_signup_mode', 'user' );
        $admin_email = get_option( 'subsales_admin_email', get_option( 'admin_email' ) );
        
        return rest_ensure_response( array(
            'mode' => $mode,
            'admin_email' => $admin_email,
            'signups_open'   => Subsales_Season_Setup::signups_open(),
            'close_label'    => Subsales_Season_Setup::signup_close_label(),
            'closed_message' => Subsales_Season_Setup::signups_closed_message(),
        ) );
    }
    
    /**
     * POST /signup - Submit new signup
     */
    public static function rest_submit_signup( $request ) {
        // Closed for new days: routes are planned weeks ahead from who has
        // signed up. Checked here, not only on the page, so a sign-up form left
        // open on a phone cannot slip a day in after the cutoff. Switching team
        // and dropping a day go through /my-signups and stay open.
        if ( ! Subsales_Season_Setup::signups_open() ) {
            return new WP_Error( 'signups_closed', Subsales_Season_Setup::signups_closed_message(), array( 'status' => 403 ) );
        }

        $body = $request->get_json_params();

        // Delegate to the canonical signup writer (shared with driver signup).
        $result = Subsales_Database::register_member_signups( array(
            'name'         => isset( $body['name'] ) ? $body['name'] : '',
            'phone'        => isset( $body['phone'] ) ? $body['phone'] : '',
            'team_name'    => isset( $body['team_name'] ) ? $body['team_name'] : '',
            'campaign_ids' => isset( $body['campaign_ids'] ) ? $body['campaign_ids'] : array(),
            'is_driver'    => false,
        ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // "Signup completed" with new_signups 0 was logged nine times on
        // 2026-09-24 while a seller could not sign up at all. Nothing created is
        // not a completed signup - say so at a level someone will notice.
        $nothing = ( intval( $result['signups_created'] ) === 0 );
        subsales_log( $nothing ? 'WARNING' : 'INFO', 'signup',
            $nothing ? 'Signup created nothing - every day was skipped' : 'Signup completed',
            array(
                'user_id'     => $result['user_id'],
                'team_id'     => $result['team_id'],
                'new_signups' => $result['signups_created'],
                'skipped'     => $result['skipped'],
            ) );

        return rest_ensure_response( array(
            'success'         => true,
            'user_id'         => $result['user_id'],
            'team_id'         => $result['team_id'],
            'signups_created' => $result['signups_created'],
            'skipped'         => $result['skipped'],
        ) );
    }
    
    /**
     * POST /my-signups - Get user's signups by phone
     */
    public static function rest_get_my_signups( $request ) {
        // Accept phone from either POST body or GET query for backward compatibility
        $phone = $request->get_param( 'phone' );
        if ( empty( $phone ) ) {
            $body = $request->get_json_params();
            $phone = isset( $body['phone'] ) ? $body['phone'] : '';
        }

        $phone = preg_replace( '/\D/', '', $phone );

        if ( empty( $phone ) ) {
            return new WP_Error( 'missing_phone', 'Phone number is required', array( 'status' => 400 ) );
        }

        $name = $request->get_param( 'name' );
        if ( empty( $name ) ) {
            $body = $request->get_json_params();
            $name = isset( $body['name'] ) ? $body['name'] : '';
        }

        // Canonical reader (uses real campaign_name/campaign_date columns)
        $lookup = Subsales_Database::get_member_signups_by_phone( $phone );

        // A phone number alone no longer returns a child's name and sale days:
        // the name has to go with it, checked the way the driver page checks
        // it. A miss looks exactly like "no sign-ups", so it can't be used to
        // test whether a number is on file.
        if ( ! $lookup['user'] || ! Subsales_Driver_Signup::name_matches( (string) $name, $lookup['user']['name'] ) ) {
            return rest_ensure_response( array() );
        }

        // The token that lets this page switch or drop THIS child's days.
        $response = rest_ensure_response( $lookup['signups'] );
        $response->header( 'X-Signup-Token', self::issue_edit_token( $lookup['user']['id'] ) );
        return $response;
    }

    /* Switching team and dropping a day used to take only the sign-up's
       number, which counts up from 1 - anyone could move or cancel any
       child's day. Now the look-up above (name + phone) hands the page a
       token for that child, good for two hours, and a change must carry it
       and be for one of that child's own sign-ups. */

    const EDIT_TOKEN_HOURS = 2;

    private static function edit_token_key() {
        return wp_salt( 'auth' ) . '|subsales-signup-edit';
    }

    public static function issue_edit_token( $member_id ) {
        $body = intval( $member_id ) . '.' . ( time() + self::EDIT_TOKEN_HOURS * HOUR_IN_SECONDS );
        return $body . '.' . hash_hmac( 'sha256', $body, self::edit_token_key() );
    }

    /** Member id the token was issued to, or 0. */
    public static function read_edit_token( $token ) {
        $p = explode( '.', (string) $token );
        if ( count( $p ) !== 3 || intval( $p[1] ) < time() ) {
            return 0;
        }
        return hash_equals( hash_hmac( 'sha256', $p[0] . '.' . $p[1], self::edit_token_key() ), $p[2] ) ? intval( $p[0] ) : 0;
    }

    /** The sign-up must exist and belong to the child the token was issued to. */
    private static function check_edit( $request ) {
        global $wpdb;
        $member = self::read_edit_token( $request->get_header( 'X-Signup-Token' ) );
        if ( ! $member ) {
            return new WP_Error( 'look_up_again', 'Please look yourself up again (name and phone), then try that again.', array( 'status' => 401 ) );
        }
        $owner = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT user_id FROM {$wpdb->prefix}ss_signups WHERE id = %d", intval( $request->get_param( 'id' ) )
        ) );
        if ( $owner !== $member ) {
            return new WP_Error( 'not_yours', 'That sign-up isn\'t one of yours.', array( 'status' => 403 ) );
        }
        return true;
    }
    
    /**
     * PUT /my-signups/{id} - Update signup (team switch)
     */
    public static function rest_update_signup( $request ) {
        $ok = self::check_edit( $request );
        if ( is_wp_error( $ok ) ) {
            return $ok;
        }
        $body    = $request->get_json_params();
        $team_id = isset( $body['team_id'] ) ? intval( $body['team_id'] ) : 0;
        $result  = self::change_team(
            intval( $request->get_param( 'id' ) ),
            $team_id,
            isset( $body['team_name'] ) ? $body['team_name'] : ''
        );
        return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
    }

    /**
     * Move one active signup to another team on the same day, with everything
     * that has to happen around it: the season check, the one-team-per-day
     * rule, the persistent roster, and the driver who signed up through this
     * seller (carry_driver_along). The admin screens call this too, so an
     * admin moving a seller gets the same behaviour as the seller doing it.
     *
     * @return array|WP_Error { success, team_name, driver: null|'moved'|'unassigned' }
     */
    public static function change_team( $signup_id, $team_id, $team_name = '' ) {
        global $wpdb;

        $signup_id = intval( $signup_id );
        $team_id   = intval( $team_id );

        $signups_table = $wpdb->prefix . 'ss_signups';
        $teams_table   = $wpdb->prefix . 'ss_teams';

        // Takes a team_id now. The Details modal offers the same picker the
        // sign-up page uses, which only lists teams that already exist this
        // season, so a switch can no longer stand up "Team Bajas" beside
        // "Team Baja" off a typo nobody sees. A team_name is still accepted
        // and resolved the same way sign-up resolves it, for anything older
        // still posting one.
        if ( ! $team_id && $team_name !== '' ) {
            $team = Subsales_Database::get_or_create_team( sanitize_text_field( $team_name ) );
            if ( ! $team || empty( $team['id'] ) ) {
                return new WP_Error( 'team_failed', 'Could not set up that team. Please try again.', array( 'status' => 500 ) );
            }
            $team_id = intval( $team['id'] );
        }

        if ( ! $team_id ) {
            return new WP_Error( 'missing_team', 'A team is required.', array( 'status' => 400 ) );
        }

        // Season-scoped, like get_or_create_team() - an id from last season
        // must not be switchable onto this season's sale day.
        $season_id = Subsales_Database::current_season_id();
        $new_team_name = $wpdb->get_var( $wpdb->prepare(
            "SELECT name FROM {$teams_table} WHERE id = %d AND season_id = %d",
            $team_id, $season_id
        ) );
        if ( ! $new_team_name ) {
            return new WP_Error( 'invalid_team', 'Team not found.', array( 'status' => 404 ) );
        }

        $signup = $wpdb->get_row( $wpdb->prepare(
            "SELECT user_id, campaign_id, team_id FROM {$signups_table} WHERE id = %d AND status = 'active'",
            $signup_id
        ), ARRAY_A );
        if ( ! $signup ) {
            return new WP_Error( 'not_found', 'Registration not found.', array( 'status' => 404 ) );
        }

        if ( intval( $signup['team_id'] ) === $team_id ) {
            return array( 'success' => true, 'team_name' => $new_team_name, 'driver' => null );
        }

        // register_member_signups() refuses to put the same person on the same
        // day twice; this did not, so switching onto a team they already had
        // that day left two active rows for one sale - two roster entries, two
        // places to look for their orders.
        $duplicate = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$signups_table}
              WHERE user_id = %d AND campaign_id = %d AND team_id = %d
                AND id != %d AND status = 'active'",
            $signup['user_id'], $signup['campaign_id'], $team_id, $signup_id
        ) );
        if ( $duplicate ) {
            return new WP_Error(
                'already_on_team',
                'You are already signed up with that team for this day.',
                array( 'status' => 409 )
            );
        }

        // Also links the persistent roster (ss_user_teams), which the switch
        // used to skip, and survives the UNIQUE (user, team, day) key.
        $old_team_id = intval( $signup['team_id'] );
        $moved = Subsales_Database::move_signup_to_team( $signup_id, $team_id );
        if ( is_wp_error( $moved ) ) {
            return $moved;
        }

        $driver = self::carry_driver_along( intval( $signup['user_id'] ), $old_team_id, $team_id, intval( $signup['campaign_id'] ), $new_team_name );

        return array(
            'success'   => true,
            'team_name' => $new_team_name,
            'driver'    => $driver,   // null | 'moved' | 'unassigned'
        );
    }

    /**
     * Take the drivers linked to this child off one team+day, and tell them.
     * @return string|null 'removed' when a driver was taken off.
     */
    private static function release_linked_drivers( $child_id, $team_id, $campaign_id ) {
        global $wpdb;
        $t = $wpdb->prefix . 'ss_signups';
        $drivers = $wpdb->get_results( $wpdb->prepare(
            "SELECT s.id, s.user_id, m.name FROM {$t} s
               JOIN {$wpdb->prefix}ss_team_members m ON m.id = s.user_id
              WHERE s.driver_for_user_id = %d AND s.team_id = %d AND s.campaign_id = %d
                AND s.is_driver = 1 AND s.status = 'active'",
            $child_id, $team_id, $campaign_id
        ), ARRAY_A );
        if ( ! $drivers ) {
            return null;
        }

        $child = (string) $wpdb->get_var( $wpdb->prepare(
            "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", $child_id
        ) );
        $day = Subsales_Driver_Signup::day_label( $campaign_id );

        foreach ( $drivers as $d ) {
            $wpdb->update( $t, array( 'status' => 'cancelled' ), array( 'id' => intval( $d['id'] ) ), array( '%s' ), array( '%d' ) );
            Subsales_Database::clear_team_campaign_driver( $team_id, $campaign_id, $d['name'] );
            Subsales_Driver_Signup::email_driver( intval( $d['user_id'] ),
                'Your child is no longer selling that day - you are no longer driving',
                "Hi {$d['name']},\n\n"
                . "Your child ({$child}) is no longer signed up for {$day}, so you are no longer assigned as a driver for that day.\n\n"
                . "Thank you for offering to drive.\n"
            );
            subsales_log( 'INFO', 'signup', 'Driver followed child off a day', array(
                'driver_id' => intval( $d['user_id'] ), 'child_id' => $child_id,
                'team_id' => $team_id, 'campaign_id' => $campaign_id,
            ) );
        }
        return 'removed';
    }

    /**
     * A driver who signed up through this child drives WITH this child: they
     * are a pair representing the team. When the child switches teams:
     *   - the new team has no driver  -> the driver moves too  (email B)
     *   - the new team has a driver   -> that driver stays; this one is taken
     *                                    off the day             (email C)
     * The old team is left without a driver either way - its Details panel
     * already says "Driver missing" with the sign-up link.
     *
     * Drivers with no recorded child (signed up before 3.73.0, or made by an
     * admin) are not touched and stay with the team, as before.
     *
     * Never fails the child's switch: it has already happened.
     */
    private static function carry_driver_along( $child_id, $old_team_id, $new_team_id, $campaign_id, $new_team_name ) {
        global $wpdb;
        $t = $wpdb->prefix . 'ss_signups';

        $drivers = $wpdb->get_results( $wpdb->prepare(
            "SELECT s.id, s.user_id, m.name FROM {$t} s
               JOIN {$wpdb->prefix}ss_team_members m ON m.id = s.user_id
              WHERE s.driver_for_user_id = %d AND s.team_id = %d AND s.campaign_id = %d
                AND s.is_driver = 1 AND s.status = 'active'",
            $child_id, $old_team_id, $campaign_id
        ), ARRAY_A );
        if ( ! $drivers ) {
            return null;
        }

        $child = (string) $wpdb->get_var( $wpdb->prepare(
            "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", $child_id
        ) );
        $day = Subsales_Driver_Signup::day_label( $campaign_id );
        $outcome = null;

        foreach ( $drivers as $d ) {
            Subsales_Database::clear_team_campaign_driver( $old_team_id, $campaign_id, $d['name'] );

            $has_driver = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$t} WHERE team_id = %d AND campaign_id = %d AND is_driver = 1 AND status = 'active' LIMIT 1",
                $new_team_id, $campaign_id
            ) );

            if ( ! $has_driver ) {
                $moved = Subsales_Database::move_signup_to_team( intval( $d['id'] ), $new_team_id );
                if ( is_wp_error( $moved ) ) {
                    // Logged inside move_signup_to_team. Leave them where they
                    // were rather than cancel a driver on a failed write.
                    continue;
                }
                Subsales_Database::upsert_team_campaign_driver( $new_team_id, $campaign_id, $d['name'] );
                Subsales_Driver_Signup::email_driver( intval( $d['user_id'] ),
                    'Your child changed teams - you are still driving',
                    "Hi {$d['name']},\n\n"
                    . "Your child ({$child}) has moved teams and you have been updated to drive for {$new_team_name} on {$day}.\n\n"
                    . "Nothing else to do. If you can no longer drive, take yourself off at " . home_url( '/driver-signup/' ) . ".\n"
                );
                $outcome = 'moved';
            } else {
                $wpdb->update( $t, array( 'status' => 'cancelled' ), array( 'id' => intval( $d['id'] ) ), array( '%s' ), array( '%d' ) );
                Subsales_Driver_Signup::email_driver( intval( $d['user_id'] ),
                    'Your child changed teams - you are no longer driving that day',
                    "Hi {$d['name']},\n\n"
                    . "Your child ({$child}) has moved teams, but that team already has a driver, you are no longer assigned as a driver for {$day}.\n\n"
                    . "Thank you for offering to drive.\n"
                );
                $outcome = 'unassigned';
            }

            subsales_log( 'INFO', 'signup', 'Driver followed child on team switch', array(
                'driver_id' => intval( $d['user_id'] ), 'child_id' => $child_id, 'campaign_id' => $campaign_id,
                'from_team' => $old_team_id, 'to_team' => $new_team_id, 'outcome' => $outcome,
            ) );
        }

        return $outcome;
    }
    
    /**
     * DELETE /my-signups/{id} - Delete signup
     */
    public static function rest_delete_signup( $request ) {
        $ok = self::check_edit( $request );
        if ( is_wp_error( $ok ) ) {
            return $ok;
        }
        return rest_ensure_response( self::cancel_signup( intval( $request->get_param( 'id' ) ) ) );
    }

    /**
     * Take one signup off its day. Shared by the seller's own page and the
     * admin screens so both take the linked driver off with them.
     *
     * @return array { success, driver: null|'removed' }
     */
    public static function cancel_signup( $signup_id ) {
        global $wpdb;

        $signup_id     = intval( $signup_id );
        $signups_table = $wpdb->prefix . 'ss_signups';

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT user_id, team_id, campaign_id, is_driver FROM {$signups_table} WHERE id = %d AND status = 'active'",
            $signup_id
        ), ARRAY_A );

        $wpdb->update(
            $signups_table,
            array( 'status' => 'cancelled' ),
            array( 'id' => $signup_id ),
            array( '%s' ),
            array( '%d' )
        );

        // The driver who signed up through this child comes off the day with
        // them - they drive as a pair. The team is left with no driver, which
        // its Details panel says; a new parent signs up so the admin knows
        // who is actually driving.
        $driver = null;
        if ( $row && ! intval( $row['is_driver'] ) ) {
            $driver = self::release_linked_drivers( intval( $row['user_id'] ), intval( $row['team_id'] ), intval( $row['campaign_id'] ) );
        }

        return array( 'success' => true, 'driver' => $driver );
    }

    /**
     * GET /team-roster - Get team roster for a campaign
     */
    public static function rest_get_team_roster( $request ) {
        global $wpdb;

        $team_id = intval( $request->get_param( 'team_id' ) );
        $campaign_id = intval( $request->get_param( 'campaign_id' ) );

        if ( empty( $team_id ) || empty( $campaign_id ) ) {
            return new WP_Error( 'missing_params', 'Team ID and Campaign ID are required', array( 'status' => 400 ) );
        }

        // Canonical roster: members excludes the driver (single source of truth)
        $roster  = Subsales_Database::get_campaign_team_roster( $team_id, $campaign_id );
        $members = array_map( function( $m ) {
            return array( 'user_id' => $m['id'], 'name' => $m['name'], 'phone' => $m['phone'] );
        }, $roster['members'] );

        // Driver metadata (who/when) still lives on ss_team_campaigns
        $team_campaigns_table = $wpdb->prefix . 'ss_team_campaigns';
        $driver_info = $wpdb->get_row( $wpdb->prepare(
            "SELECT driver_name, driver_updated_by, driver_updated_at
             FROM {$team_campaigns_table}
             WHERE team_id = %d AND campaign_id = %d",
            $team_id,
            $campaign_id
        ), ARRAY_A );

        // Prefer the live driver from signups; fall back to the recorded name
        $driver_name = $roster['driver'] ? $roster['driver']['name'] : ( $driver_info ? $driver_info['driver_name'] : '' );

        // A name typed into the old note box is NOT a driver. Both used to come
        // back as driver_name, so a team that had only written a name down
        // looked exactly like a team with a parent actually registered - and the
        // screen that says "Driver Missing" is how a kid finds out they need to
        // chase one. Say which it is.
        $registered = ! empty( $roster['driver'] );

        return rest_ensure_response( array(
            'members'           => $members,
            'driver_name'       => $driver_name,
            'driver_registered' => $registered,
            'driver_signup_url' => home_url( '/driver-signup/' ),
            'driver_updated_by' => $driver_info ? $driver_info['driver_updated_by'] : '',
            'driver_updated_at' => $driver_info ? $driver_info['driver_updated_at'] : '',
        ) );
    }
    
    /**
     * PUT /team-driver - Update team driver
     */
    public static function rest_update_team_driver( $request ) {
        global $wpdb;
        
        $body = $request->get_json_params();
        $team_id = isset( $body['team_id'] ) ? intval( $body['team_id'] ) : 0;
        $campaign_id = isset( $body['campaign_id'] ) ? intval( $body['campaign_id'] ) : 0;
        $driver_name = isset( $body['driver_name'] ) ? sanitize_text_field( $body['driver_name'] ) : '';
        $updated_by = isset( $body['updated_by'] ) ? sanitize_text_field( $body['updated_by'] ) : '';
        
        if ( empty( $team_id ) || empty( $campaign_id ) ) {
            return new WP_Error( 'missing_params', 'Team ID and Campaign ID are required', array( 'status' => 400 ) );
        }
        
        $team_campaigns_table = $wpdb->prefix . 'ss_team_campaigns';
        
        // Check if record exists
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$team_campaigns_table} WHERE team_id = %d AND campaign_id = %d",
            $team_id,
            $campaign_id
        ) );
        
        if ( $exists ) {
            // Update existing record
            $wpdb->update(
                $team_campaigns_table,
                array(
                    'driver_name' => $driver_name,
                    'driver_updated_by' => $updated_by,
                    'driver_updated_at' => current_time( 'mysql' )
                ),
                array( 'team_id' => $team_id, 'campaign_id' => $campaign_id ),
                array( '%s', '%s', '%s' ),
                array( '%d', '%d' )
            );
        } else {
            // Insert new record
            $wpdb->insert(
                $team_campaigns_table,
                array(
                    'team_id' => $team_id,
                    'campaign_id' => $campaign_id,
                    'driver_name' => $driver_name,
                    'driver_updated_by' => $updated_by,
                    'driver_updated_at' => current_time( 'mysql' )
                ),
                array( '%d', '%d', '%s', '%s', '%s' )
            );
        }
        
        subsales_log( 'INFO', 'signup', 'Driver updated', array(
            'team_id' => $team_id,
            'campaign_id' => $campaign_id,
            'driver_name' => $driver_name,
            'updated_by' => $updated_by
        ) );
        
        return rest_ensure_response( array(
            'success' => true,
            'message' => 'Driver updated successfully'
        ) );
    }
    
    
    /**
     * POST /campaigns - Create new campaign
     */
    public static function rest_create_campaign( $request ) {
        $body = $request->get_json_params();
        $name = isset( $body['name'] ) ? sanitize_text_field( $body['name'] ) : '';
        $date = isset( $body['date'] ) ? sanitize_text_field( $body['date'] ) : '';

        if ( empty( $date ) ) {
            return new WP_Error( 'missing_date', 'Date is required', array( 'status' => 400 ) );
        }

        // Without this an unparseable date reached a DATE NOT NULL column, was
        // silently stored as 0000-00-00, and the endpoint still answered success.
        $parts = explode( '-', $date );
        if ( 3 !== count( $parts ) || ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
            return new WP_Error( 'invalid_date', 'Date must be a real calendar date in YYYY-MM-DD form.', array( 'status' => 400 ) );
        }

        // This used to insert columns named name/date. The real ones are
        // campaign_name/campaign_date, so every insert failed silently and the
        // endpoint still reported success. save_campaign() writes the correct
        // columns and stamps season_id.
        $campaign_id = Subsales_Database::save_campaign( array(
            'campaign_name' => $name,
            'campaign_date' => $date,
            'status'        => 'active',
        ) );

        if ( ! $campaign_id ) {
            return new WP_Error( 'create_failed', 'Could not create the sale day.', array( 'status' => 500 ) );
        }

        return rest_ensure_response( array(
            'success' => true,
            'id'      => intval( $campaign_id ),
        ) );
    }
    
    /**
     * DELETE /campaigns/{id} - Delete campaign
     */
    public static function rest_delete_campaign( $request ) {
        $campaign_id = intval( $request->get_param( 'id' ) );

        // This used to write status = 'deleted', which is not a member of the
        // column's enum ('active','inactive','completed') - MySQL coerced it to
        // '' and the sale day stayed visible. delete_campaign() does the real
        // removal and refuses when signups or orders still depend on it.
        $result = Subsales_Database::delete_campaign( $campaign_id );

        if ( true !== $result ) {
            return new WP_Error(
                'delete_blocked',
                is_string( $result ) ? $result : 'Could not delete the sale day.',
                array( 'status' => 409 )
            );
        }

        return rest_ensure_response( array( 'success' => true ) );
    }
}
