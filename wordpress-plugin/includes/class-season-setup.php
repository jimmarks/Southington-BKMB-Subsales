<?php
/**
 * Season Setup wizard - server side.
 *
 * Backs admin/partials/season-setup.php: renders each wizard step on demand
 * (so nothing expensive runs when the Settings page merely loads) and performs
 * each step's action.
 *
 * @package Subsales_Management
 * @since 3.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Subsales_Season_Setup' ) ) :

class Subsales_Season_Setup {

    /** Nonce action used by every wizard AJAX call. */
    const NONCE = 'subsales_season_setup';

    /** Option holding { time, user } of the last completed step. */
    const LAST_RUN_OPTION = 'subsales_season_setup_last_run';

    const TOTAL_STEPS = 8;

    public static function init() {
        add_action( 'wp_ajax_subsales_season_setup_step', array( __CLASS__, 'ajax_step' ) );
        add_action( 'wp_ajax_subsales_season_setup_save', array( __CLASS__, 'ajax_save' ) );
    }

    public static function step_labels() {
        return array(
            1 => 'Start the season',
            2 => 'Sales days',
            3 => 'Sellers',
            4 => 'Pricing',
            5 => 'Sales mode',
            6 => 'Admin contact',
            7 => 'Open sales',
        );
    }

    /**
     * Display form for a stored 10-digit number. One place, so the receipt, the
     * seller's lock message and the wizard preview can never disagree.
     *
     * @param string $digits 10 digits, or anything else (returned unchanged).
     * @return string
     */
    public static function format_phone( $digits ) {
        $digits = preg_replace( '/\\D/', '', (string) $digits );
        if ( 10 !== strlen( $digits ) ) {
            return (string) $digits;
        }
        return sprintf( '%s-%s-%s', substr( $digits, 0, 3 ), substr( $digits, 3, 3 ), substr( $digits, 6 ) );
    }

    /* ---------------------------------------------------------------- state */

    /**
     * Everything the wizard reports as "live status". One call, so a step can
     * show the numbers that matter without each step re-querying.
     *
     * @return array
     */
    public static function status() {
        global $wpdb;

        $season_id = Subsales_Database::current_season_id();
        $season    = null;
        foreach ( Subsales_Database::get_seasons() as $row ) {
            if ( intval( $row['id'] ) === $season_id ) {
                $season = $row;
                break;
            }
        }

        $counts = $season_id
            ? Subsales_Database::get_season_counts( $season_id )
            : array( 'teams' => 0, 'campaigns' => 0, 'members' => 0 );

        $products = (array) order_sync_get_products_config();
        $visible  = 0;
        foreach ( $products as $p ) {
            if ( ! empty( $p['visible'] ) ) {
                $visible++;
            }
        }

        // The roster is who exists as a seller, which is what step 3 lists and
        // edits. It is not the same number as $counts['members'], which counts
        // people already assigned to a team in this season - that is zero until
        // the kids start signing up, and reporting it as "people on the roster"
        // read as though the roster had been wiped.
        $parents      = self::parent_ids();
        $roster_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}ss_team_members WHERE status = 'active'"
            . ( $parents ? ' AND id NOT IN (' . implode( ',', $parents ) . ')' : '' )
        );

        $addresses_table = $wpdb->prefix . 'ss_addresses';
        $address_count   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$addresses_table}" );

        $last_generated = '';
        if ( function_exists( 'subsales_get_generation_logs' ) ) {
            $logs = subsales_get_generation_logs( 1 );
            if ( ! empty( $logs[0]['timestamp'] ) ) {
                $last_generated = $logs[0]['timestamp'];
            }
        }

        return array(
            'season_id'        => $season_id,
            'season_label'     => $season ? $season['label'] : '',
            'season_created'   => $season && ! empty( $season['created_at'] ) ? $season['created_at'] : '',
            'sales_days'       => intval( $counts['campaigns'] ),
            'teams'            => intval( $counts['teams'] ),
            'members'          => intval( $counts['members'] ),
            'roster'           => $roster_count,
            'products_total'   => count( $products ),
            'products_visible' => $visible,
            'sales_mode'       => get_option( 'subsales_sales_mode', 'legacy' ),
            'addresses'        => $address_count,
            'last_generated'   => $last_generated,
            'sales_enabled'    => intval( get_option( 'subsales_sales_enabled', 1 ) ),
        );
    }

    /**
     * "Last run: <date> by <user>", or '' when the wizard has never been used.
     */
    public static function last_run_text() {
        $last = get_option( self::LAST_RUN_OPTION, array() );
        if ( empty( $last['time'] ) ) {
            return '';
        }
        $when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), intval( $last['time'] ) );
        $who = isset( $last['user'] ) ? $last['user'] : '';
        return $who ? sprintf( '%s by %s', $when, $who ) : $when;
    }

    private static function touch_last_run() {
        $user = wp_get_current_user();
        update_option( self::LAST_RUN_OPTION, array(
            'time' => time(),
            'user' => $user && $user->display_name ? $user->display_name : 'someone',
        ) );
    }

    /**
     * Normalise a typed phone number to 10 digits, or '' if it cannot be.
     *
     * The phone IS the login credential - a seller signs in with their name and
     * this number - so "860-555-1234", "(860) 555 1234" and "18605551234" all
     * have to land on the same stored value or the child cannot get in.
     */
    public static function normalise_phone( $raw ) {
        $digits = preg_replace( '/\D/', '', (string) $raw );
        if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
            $digits = substr( $digits, 1 );
        }
        return 10 === strlen( $digits ) ? $digits : '';
    }

    /**
     * Parse pasted or uploaded student rows: name, phone, email.
     *
     * Accepts what a spreadsheet actually puts on the clipboard - tab separated
     * - as well as comma separated, and ignores a header row if one came along.
     *
     * @param string $text
     * @return array {
     *   @type array $rows     [name, phone, email]
     *   @type array $problems Human-readable, one per bad line.
     * }
     */
    public static function parse_student_rows( $text ) {
        $rows     = array();
        $problems = array();
        $seen     = array();
        $lines    = preg_split( '/\r\n|\r|\n/', (string) $text );

        foreach ( $lines as $index => $line ) {
            if ( '' === trim( $line ) ) {
                continue;
            }

            // A tab means it came off a spreadsheet; otherwise treat commas as
            // the separator. str_getcsv handles quoted names containing commas.
            $cells = ( false !== strpos( $line, "\t" ) )
                ? explode( "\t", $line )
                : str_getcsv( $line );
            $cells = array_map( 'trim', $cells );

            $name  = isset( $cells[0] ) ? sanitize_text_field( $cells[0] ) : '';
            $phone = isset( $cells[1] ) ? $cells[1] : '';
            $email_raw = isset( $cells[2] ) ? $cells[2] : '';
            $email     = sanitize_email( $email_raw );

            // Skip a header row rather than importing a student called "name".
            if ( 0 === strcasecmp( $name, 'name' ) ) {
                continue;
            }
            if ( '' === $name ) {
                $problems[] = sprintf( 'Line %d: no name.', $index + 1 );
                continue;
            }

            $digits = self::normalise_phone( $phone );
            if ( '' === $digits ) {
                $problems[] = sprintf( '%s: "%s" is not a 10-digit phone number. They will not be able to sign in without one.', $name, $phone );
                continue;
            }
            if ( isset( $seen[ $digits ] ) ) {
                $problems[] = sprintf( '%s and %s were both given the number %s. Each seller needs their own.', $seen[ $digits ], $name, self::format_phone( $digits ) );
                continue;
            }
            // Test the raw cell: sanitize_email() blanks anything invalid, so
            // checking the sanitised value would drop a typo'd address in
            // silence instead of telling the admin about it.
            if ( '' !== trim( $email_raw ) && ! is_email( $email ) ) {
                $problems[] = sprintf( '%s: "%s" is not a valid email address, so it was left blank.', $name, $email_raw );
                $email      = '';
            }

            $seen[ $digits ] = $name;
            $rows[]          = array( 'name' => $name, 'phone' => $digits, 'email' => $email );
        }

        return array( 'rows' => $rows, 'problems' => $problems );
    }

    /**
     * Work out what saving would do, without doing any of it.
     *
     * Students are not season-scoped, so a new season is a reconciliation of the
     * people already on file - who is back, who has left, who is new - rather
     * than a re-import of everybody.
     *
     * @param string $paste   Pasted/uploaded rows.
     * @param array  $keep_ids Ids of existing students staying on.
     * @return array
     */
    /**
     * Ids of parents: people whose most recent sign-up was to drive. Kids and
     * parents share ss_team_members, and the seller sheet and step 3 are about
     * kids. "Most recent", not "only ever", because test accounts and grown-up
     * former sellers have old seller rows. Someone with no sign-ups at all
     * counts as a seller (a roster kid who has not picked a team yet).
     */
    public static function parent_ids() {
        global $wpdb;
        $t = $wpdb->prefix . 'ss_signups';
        return array_map( 'intval', (array) $wpdb->get_col(
            "SELECT s.user_id FROM {$t} s
               JOIN ( SELECT user_id, MAX(id) mid FROM {$t} GROUP BY user_id ) x ON x.mid = s.id
              WHERE s.is_driver = 1"
        ) );
    }

    public static function preview_students( $paste, $keep_ids ) {
        global $wpdb;

        $parsed   = self::parse_student_rows( $paste );
        $problems = $parsed['problems'];
        $keep_ids = array_map( 'intval', (array) $keep_ids );

        $everyone = $wpdb->get_results(
            "SELECT id, name, phone, email, status FROM {$wpdb->prefix}ss_team_members ORDER BY name ASC",
            ARRAY_A
        );
        // Parents are matched against (so a pasted row can't create a second
        // person on a parent's phone) but never listed, kept or retired here.
        $parents  = array_flip( self::parent_ids() );
        $existing = array_values( array_filter( $everyone, function ( $p ) use ( $parents ) {
            return ! isset( $parents[ intval( $p['id'] ) ] );
        } ) );

        // Matched on phone, because that is what a seller signs in with. A
        // changed number reads as a new person this season - agreed with the
        // admin rather than guessing at a name or email match.
        $by_phone = array();
        foreach ( $everyone as $person ) {
            $digits = self::normalise_phone( $person['phone'] );
            if ( '' !== $digits ) {
                $by_phone[ $digits ] = $person;
            }
        }

        $new = array();
        $updated = array();
        foreach ( $parsed['rows'] as $row ) {
            if ( isset( $by_phone[ $row['phone'] ] ) && isset( $parents[ intval( $by_phone[ $row['phone'] ]['id'] ) ] ) ) {
                $problems[] = sprintf( '%s: %s is a parent\'s phone (%s, who drives). Use the seller\'s own number. This row was left out.',
                    $row['name'], self::format_phone( $row['phone'] ), $by_phone[ $row['phone'] ]['name'] );
                continue;
            }
            if ( isset( $by_phone[ $row['phone'] ] ) ) {
                $match = $by_phone[ $row['phone'] ];
                $changes = array();
                if ( 0 !== strcasecmp( $match['name'], $row['name'] ) ) {
                    $changes[] = 'name';
                }
                if ( '' !== $row['email'] && 0 !== strcasecmp( (string) $match['email'], $row['email'] ) ) {
                    $changes[] = 'email';
                }
                if ( $changes ) {
                    $updated[] = array( 'id' => intval( $match['id'] ), 'was' => $match, 'now' => $row, 'changes' => $changes );
                }
                continue;
            }
            $new[] = $row;
        }

        $returning = array();
        $leaving   = array();
        foreach ( $existing as $person ) {
            if ( in_array( intval( $person['id'] ), $keep_ids, true ) ) {
                $returning[] = $person;
            } else {
                $leaving[] = $person;
            }
        }

        return array(
            'existing'  => $existing,
            'returning' => $returning,
            'leaving'   => $leaving,
            'new'       => $new,
            'updated'   => $updated,
            'problems'  => $problems,
            // Active only, to agree with the roster count in the banner above it.
            // Counting departed sellers here made the two numbers disagree by
            // exactly the people the roster had deliberately left out.
            'missing_email' => count( array_filter( $existing, function ( $p ) {
                return '' === trim( (string) $p['email'] ) && 'active' === $p['status'];
            } ) ),
        );
    }

    /**
     * Apply a previewed reconciliation.
     *
     * Nobody is ever deleted - a student who has left is marked inactive, so
     * last season's orders, points and manifests still resolve to a name.
     *
     * @return array Counts actually applied.
     */
    public static function save_students( $paste, $keep_ids ) {
        global $wpdb;
        $table   = $wpdb->prefix . 'ss_team_members';
        $preview = self::preview_students( $paste, $keep_ids );

        $counts = array( 'returning' => 0, 'left' => 0, 'added' => 0, 'updated' => 0 );

        foreach ( $preview['returning'] as $person ) {
            if ( 'active' !== $person['status'] ) {
                $wpdb->update( $table, array( 'status' => 'active' ), array( 'id' => intval( $person['id'] ) ), array( '%s' ), array( '%d' ) );
            }
            $counts['returning']++;
        }

        foreach ( $preview['leaving'] as $person ) {
            if ( 'inactive' !== $person['status'] ) {
                $wpdb->update( $table, array( 'status' => 'inactive' ), array( 'id' => intval( $person['id'] ) ), array( '%s' ), array( '%d' ) );
            }
            $counts['left']++;
        }

        foreach ( $preview['updated'] as $change ) {
            $wpdb->update(
                $table,
                array( 'name' => $change['now']['name'], 'email' => $change['now']['email'] ),
                array( 'id' => $change['id'] ),
                array( '%s', '%s' ),
                array( '%d' )
            );
            $counts['updated']++;
        }

        foreach ( $preview['new'] as $row ) {
            $wpdb->insert(
                $table,
                array(
                    'name'   => $row['name'],
                    'phone'  => $row['phone'],
                    'email'  => $row['email'],
                    'status' => 'active',
                ),
                array( '%s', '%s', '%s', '%s' )
            );
            $counts['added']++;
        }

        subsales_log( 'INFO', 'system', 'Student roster reconciled', $counts );
        return $counts;
    }

    /* ------------------------------------------------------ sign-up window */

    const SIGNUP_WINDOW_OPTION = 'subsales_signup_window';

    /**
     * This season's sign-up window: a scheduled close time plus an optional
     * manual override. Kept per season, so a new season starts open with no
     * deadline rather than inheriting last year's.
     *
     * @return array { close_at: 'Y-m-d H:i' site time or '', manual: ''|'closed'|'open' }
     */
    public static function signup_window( $season_id = null ) {
        $season_id = intval( null === $season_id ? Subsales_Database::current_season_id() : $season_id );
        $all       = get_option( self::SIGNUP_WINDOW_OPTION, array() );
        $w         = ( is_array( $all ) && isset( $all[ $season_id ] ) && is_array( $all[ $season_id ] ) ) ? $all[ $season_id ] : array();
        return array(
            'close_at' => isset( $w['close_at'] ) ? (string) $w['close_at'] : '',
            'manual'   => isset( $w['manual'] ) && in_array( $w['manual'], array( 'closed', 'open' ), true ) ? $w['manual'] : '',
        );
    }

    public static function save_signup_window( $close_at, $manual ) {
        $season_id = intval( Subsales_Database::current_season_id() );
        $all       = get_option( self::SIGNUP_WINDOW_OPTION, array() );
        $all       = is_array( $all ) ? $all : array();
        $all[ $season_id ] = array( 'close_at' => (string) $close_at, 'manual' => (string) $manual );
        update_option( self::SIGNUP_WINDOW_OPTION, $all, false );
        subsales_log( 'INFO', 'signup', 'Sign-up window changed', array( 'season_id' => $season_id ) + $all[ $season_id ] );
    }

    /** The close time as a real timestamp, or 0 when none is set. */
    public static function signup_close_ts( $window = null ) {
        $w = $window ? $window : self::signup_window();
        if ( '' === $w['close_at'] ) {
            return 0;
        }
        $dt = DateTime::createFromFormat( 'Y-m-d H:i', $w['close_at'], wp_timezone() );
        return $dt ? $dt->getTimestamp() : 0;
    }

    /**
     * Can a kid add a NEW sale day right now? A manual switch wins; otherwise
     * the scheduled time decides. Changes to days already signed up for -
     * switching team, dropping a day - are allowed either way: routes are
     * planned from the days people have, and those changes do not add to them.
     */
    public static function signups_open() {
        $w = self::signup_window();
        if ( 'closed' === $w['manual'] ) {
            return false;
        }
        if ( 'open' === $w['manual'] ) {
            return true;
        }
        $ts = self::signup_close_ts( $w );
        return ! $ts || time() < $ts;
    }

    /** "Friday, January 2 at 9:00 PM" for the close time, or ''. */
    public static function signup_close_label() {
        $ts = self::signup_close_ts();
        return $ts ? wp_date( 'l, F j \a\t g:i A', $ts ) : '';
    }

    /** What the kids' page and the API say once sign-ups are closed. */
    public static function signups_closed_message() {
        return 'Sign-ups for new days are closed. You can still look up your days to switch teams or drop a day. To add a day, contact the sub sale admin.';
    }

    /* -------------------------------------------------------------- actions */

    /**
     * Save the product/pricing rows out of a $_POST-shaped array.
     *
     * Shared by admin/partials/products-editor.php (plain Settings POST) and by
     * the wizard's AJAX save, so the parsing rules live in exactly one place.
     *
     * @param array $post
     * @return int Number of products stored.
     */
    public static function save_products( $post ) {
        if ( empty( $post['product_name'] ) || ! is_array( $post['product_name'] ) ) {
            return 0;
        }

        $names    = $post['product_name'];
        $prices   = isset( $post['product_price'] ) && is_array( $post['product_price'] ) ? $post['product_price'] : array();
        $visibles = isset( $post['product_visible'] ) && is_array( $post['product_visible'] ) ? $post['product_visible'] : array();
        $ids      = isset( $post['product_id'] ) && is_array( $post['product_id'] ) ? $post['product_id'] : array();

        $products = array();
        $count    = 0;
        for ( $i = 0; $i < count( $names ) && $count < 10; $i++ ) {
            $name = sanitize_text_field( $names[ $i ] );
            if ( '' === $name ) {
                continue;
            }
            $price_raw = isset( $prices[ $i ] ) ? $prices[ $i ] : '0';
            $price     = round( floatval( preg_replace( '/[^0-9.\-]/', '', $price_raw ) ), 2 );

            $id = isset( $ids[ $i ] ) ? sanitize_title( $ids[ $i ] ) : sanitize_title( $name );
            if ( '' === $id ) {
                $id = 'p' . time() . $i;
            }
            $base_id = $id;
            $suffix  = 1;
            while ( in_array( $id, array_column( $products, 'id' ), true ) ) {
                $id = $base_id . '-' . $suffix;
                $suffix++;
            }

            $visible = in_array( (string) $i, $visibles, true )
                || in_array( $id, $visibles, true )
                || ( isset( $visibles[ $i ] ) && $visibles[ $i ] );

            $products[] = array(
                'id'      => $id,
                'name'    => $name,
                'price'   => number_format( $price, 2, '.', '' ),
                'visible' => $visible ? 1 : 0,
            );
            $count++;
        }

        update_option( 'order_sync_products', wp_json_encode( $products ) );
        return count( $products );
    }

    /**
     * Step 2: make this season's sale days match the list the admin submitted.
     *
     * Adds the dates that aren't there yet and removes the ones taken off the
     * list - but only when nothing is hanging off them. Never cascades.
     *
     * @param array $posted Raw Y-m-d strings from the form.
     * @param int   $step
     * @return string Message for the wizard footer.
     */
    private static function save_sales_days( $posted, $step ) {
        $season_id = Subsales_Database::current_season_id();
        if ( ! $season_id ) {
            self::fail( 'Start the season in step 1 first - sale days are filed under a season.', $step );
        }

        // The date field is <input type="date">, so this is Y-m-d or it's junk.
        $wanted = array();
        foreach ( $posted as $raw ) {
            $date = sanitize_text_field( $raw );
            $dt   = DateTime::createFromFormat( '!Y-m-d', $date );
            if ( $dt && $dt->format( 'Y-m-d' ) === $date ) {
                $wanted[ $date ] = true;
            }
        }

        // Current season only - the same date can belong to another season.
        $existing = array();
        foreach ( Subsales_Database::get_campaigns( 'all' ) as $campaign ) {
            $existing[ $campaign['campaign_date'] ] = $campaign;
        }

        $added = 0;
        foreach ( array_keys( $wanted ) as $date ) {
            if ( isset( $existing[ $date ] ) ) {
                continue;
            }
            if ( Subsales_Database::save_campaign( array( 'campaign_date' => $date ) ) ) {
                $added++;
            }
        }

        $removed = 0;
        $kept    = array();
        foreach ( $existing as $date => $campaign ) {
            if ( isset( $wanted[ $date ] ) ) {
                continue;
            }
            // delete_campaign() is the only guard now - it refuses while signups,
            // drivers or payments point at the day and hands back the reason, so
            // the wizard and the Sales Days tab can't drift apart.
            $result = Subsales_Database::delete_campaign( intval( $campaign['id'] ) );
            if ( true === $result ) {
                $removed++;
                continue;
            }
            $kept[] = self::sale_day_label( $date ) . ' - ' . $result;
        }

        $message = sprintf( '%d sale day(s) added, %d removed.', $added, $removed );

        if ( $kept ) {
            self::touch_last_run();
            self::fail( $message . ' These could not be removed: ' . implode( ' ', $kept ), $step );
        }

        return $message;
    }

    /** "Mon Feb 15, 2027" - noon keeps the timezone shift out of it. */
    private static function sale_day_label( $date ) {
        return wp_date( 'D M j, Y', strtotime( $date . ' 12:00:00' ) );
    }

    /* ----------------------------------------------------------- rendering */

    /**
     * @param int   $step
     * @param array $args Extra variables made available to the step template.
     * @return string
     */
    public static function render_step( $step, $args = array() ) {
        $step   = max( 1, min( self::TOTAL_STEPS, intval( $step ) ) );
        $status = self::status();
        ob_start();
        include SUBSALES_PLUGIN_PATH . 'admin/partials/season-setup-steps.php';
        return ob_get_clean();
    }

    /* ---------------------------------------------------------------- ajax */

    private static function guard() {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'You do not have permission to do that.' ), 403 );
        }
    }

    public static function ajax_step() {
        self::guard();
        $step = isset( $_POST['step'] ) ? intval( $_POST['step'] ) : 1;
        wp_send_json_success( array( 'step' => $step, 'html' => self::render_step( $step ) ) );
    }

    public static function ajax_save() {
        self::guard();

        $op   = isset( $_POST['op'] ) ? sanitize_key( $_POST['op'] ) : '';
        $step = isset( $_POST['step'] ) ? intval( $_POST['step'] ) : 1;
        $args = array();

        switch ( $op ) {

            case 'season':
                $label  = isset( $_POST['season_label'] ) ? sanitize_text_field( wp_unslash( $_POST['season_label'] ) ) : '';
                $result = Subsales_Database::start_new_season( $label );
                if ( is_wp_error( $result ) ) {
                    self::fail( $result->get_error_message(), $step );
                }
                $message = sprintf(
                    'Season "%s" started. %d team(s) from last season were retired. Nothing was deleted.',
                    $label,
                    intval( $result['teams_deactivated'] )
                );
                break;

            case 'admin_contact':
                // Stored as 10 digits; formatting is a display decision, and the
                // SMS receipt and the PWA lock message each present it their own way.
                $raw    = isset( $_POST['admin_contact_phone'] ) ? wp_unslash( $_POST['admin_contact_phone'] ) : '';
                $digits = preg_replace( '/\\D/', '', (string) $raw );

                if ( '' === $digits ) {
                    update_option( 'subsales_admin_contact_phone', '', false );
                    $message = 'Cleared the admin contact number. Receipts and the seller message will fall back to "the subsales administrator".';
                    break;
                }
                // Accept 1-860-555-1234 the way the init wizard already does,
                // rather than rejecting a number the admin typed correctly.
                if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
                    $digits = substr( $digits, 1 );
                }
                if ( 10 !== strlen( $digits ) ) {
                    self::fail( 'Please enter a 10-digit US phone number.', $step );
                }
                update_option( 'subsales_admin_contact_phone', $digits, false );
                $message = 'Saved. Customers will see ' . Subsales_Season_Setup::format_phone( $digits ) . ' on their receipt.';
                break;

            case 'sales_days':
                $message = self::save_sales_days( isset( $_POST['dates'] ) ? (array) wp_unslash( $_POST['dates'] ) : array(), $step );
                break;

            case 'students_preview':
            case 'students_confirm':
                $paste = isset( $_POST['student_paste'] ) ? wp_unslash( $_POST['student_paste'] ) : '';

                // An uploaded file is just another way of supplying the same
                // rows, so it is flattened to tab-separated lines and joins the
                // pasted ones rather than taking a separate path through the
                // parser - one set of validation rules either way.
                if ( ! empty( $_FILES['student_file']['tmp_name'] ) && UPLOAD_ERR_OK === $_FILES['student_file']['error'] ) {
                    $sheet_rows = Subsales_Sheet::read_rows(
                        $_FILES['student_file']['tmp_name'],
                        isset( $_FILES['student_file']['name'] ) ? sanitize_file_name( $_FILES['student_file']['name'] ) : ''
                    );

                    if ( is_wp_error( $sheet_rows ) ) {
                        self::fail( $sheet_rows->get_error_message(), $step );
                    }

                    $lines = array();
                    foreach ( $sheet_rows as $sheet_row ) {
                        // Only the first three columns matter, and a stray tab
                        // or newline inside a cell would otherwise split a row.
                        $cells = array_slice( array_values( (array) $sheet_row ), 0, 3 );
                        $cells = array_map( function ( $cell ) {
                            return trim( str_replace( array( "\t", "\r", "\n" ), ' ', (string) $cell ) );
                        }, $cells );
                        $lines[] = implode( "\t", $cells );
                    }
                    $paste = trim( $paste . "\n" . implode( "\n", $lines ) );
                }

                $keep = isset( $_POST['keep'] ) ? (array) wp_unslash( $_POST['keep'] ) : array();

                if ( 'students_preview' === $op ) {
                    $preview = self::preview_students( $paste, $keep );
                    $args['students_preview'] = $preview;
                    $args['students_paste']   = $paste;
                    $message = sprintf(
                        '%d staying, %d leaving, %d new, %d to update. Nothing saved yet - check it, then confirm.',
                        count( $preview['returning'] ),
                        count( $preview['leaving'] ),
                        count( $preview['new'] ),
                        count( $preview['updated'] )
                    );
                    break;
                }

                $counts  = self::save_students( $paste, $keep );
                $message = sprintf(
                    'Roster saved: %d staying, %d marked as left, %d added, %d updated. Nobody was deleted.',
                    $counts['returning'],
                    $counts['left'],
                    $counts['added'],
                    $counts['updated']
                );
                break;

            case 'products':
                $saved   = self::save_products( $_POST );
                $message = sprintf( '%d product(s) saved.', $saved );
                break;

            case 'mode':
                $mode = isset( $_POST['sales_mode'] ) && 'user' === $_POST['sales_mode'] ? 'user' : 'legacy';
                update_option( 'subsales_sales_mode', $mode );
                $message = 'user' === $mode
                    ? 'Sales mode set to Individual - each seller works on their own.'
                    : 'Sales mode set to Teams - sellers go out as a team.';
                break;

            case 'sales':
                $enabled = ! empty( $_POST['sales_enabled'] ) ? 1 : 0;
                update_option( 'subsales_sales_enabled', $enabled );
                $message = $enabled ? 'Sales are OPEN. Sellers can take orders now.' : 'Sales are CLOSED.';
                break;

            default:
                self::fail( 'Unknown action.', $step );
        }

        self::touch_last_run();

        wp_send_json_success( array(
            'step'    => $step,
            'message' => $message,
            'html'    => self::render_step( $step, $args ),
        ) );
    }

    private static function fail( $message, $step ) {
        wp_send_json_error( array(
            'message' => $message,
            'step'    => $step,
            'html'    => self::render_step( $step ),
        ) );
    }
}

Subsales_Season_Setup::init();

endif;
