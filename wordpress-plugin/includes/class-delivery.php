<?php
/**
 * Subsales Delivery Management
 * 
 * Handles delivery manifest generation, QR codes, and route optimization.
 * Isolates delivery functionality from core plugin to prevent bugs from
 * affecting critical operations.
 *
 * @package Subsales_Management
 * @since 2.2.1.230
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Subsales_Delivery {
    
    /**
     * Initialize the delivery class
     */
    public static function init() {
        // Hook must be registered during WordPress 'init' or later
        add_action( 'init', array( __CLASS__, 'register_hooks' ) );
    }
    
    /**
     * Register admin_post hooks
     * 
     * @since 2.2.1.234
     */
    public static function register_hooks() {
        add_action( 'admin_post_subsales_generate_delivery_pdf', array( __CLASS__, 'handle_generate_manifest' ) );
        add_action( 'wp', array( __CLASS__, 'serve_short_link' ), 1 );
    }

    /**
     * Short links for the manifest QR codes: /r/CODE -> Google Maps directions.
     *
     * The old QR codes held a whole Google Maps URL with ten full addresses,
     * which made a dense square printers and phone cameras could not read.
     * A short code keeps the QR small and simple. Kept 120 days.
     */
    public static function short_link( $url ) {
        $code = strtoupper( substr( base_convert( substr( md5( $url ), 0, 12 ), 16, 36 ), 0, 7 ) );
        set_transient( 'ss_r_' . $code, $url, 120 * DAY_IN_SECONDS );
        return home_url( '/r/' . $code );
    }

    public static function serve_short_link() {
        $path = trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
        if ( ! preg_match( '#^r/([A-Z0-9]{4,10})$#i', $path, $m ) ) {
            return;
        }
        $url = get_transient( 'ss_r_' . strtoupper( $m[1] ) );
        if ( ! $url || 0 !== strpos( $url, 'https://www.google.com/maps/' ) ) {
            return; // a normal 404
        }
        nocache_headers();
        wp_redirect( $url, 302 );
        exit;
    }

    /** Google Maps directions from wherever the phone is, through these stops in order. */
    private static function directions_url( $stops ) {
        $pts = array();
        foreach ( $stops as $o ) {
            $pts[] = round( $o['lat'], 6 ) . ',' . round( $o['lng'], 6 );
        }
        // Empty first segment = "your location". Coordinates, not text: they are
        // the point this manifest was routed on, so Maps can't re-guess them.
        return 'https://www.google.com/maps/dir//' . implode( '/', $pts );
    }

    /** Address as printed: the typed address, with the unit beside it. */
    private static function stop_address( $o ) {
        $a = trim( (string) $o['address'] );
        return '' !== trim( (string) ( $o['unit'] ?? '' ) ) ? $a . ' — Unit ' . trim( $o['unit'] ) : $a;
    }
    
    /**
     * Handle delivery manifest generation form submission
     * 
     * @since 2.2.1.230
     */
    public static function handle_generate_manifest() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions' );
        }
        
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'subsales_generate_delivery' ) ) {
            wp_die( 'Invalid nonce' );
        }

        // Increase execution time for geocoding operations
        @set_time_limit( 300 ); // 5 minutes
        @ini_set( 'max_execution_time', '300' );

        global $wpdb;
        $table = $wpdb->prefix . 'ss_orders';

        $delivery_date = isset( $_POST['delivery_date'] ) ? sanitize_text_field( $_POST['delivery_date'] ) : '';
        $start_address = isset( $_POST['start_address'] ) ? sanitize_text_field( $_POST['start_address'] ) : '';
        
        if ( empty( $start_address ) ) {
            wp_die( 'Starting address (depot) is required' );
        }
        
        update_option( 'order_sync_delivery_start_address', $start_address );

        // Geocode starting address
        $start_coords = self::geocode_address( $start_address );
        if ( ! $start_coords ) {
            wp_die( 'Could not find the starting address. Check the address, and the Google Maps API key in Settings.' );
        }

        // Which season. Defaults to the current one; an earlier season can be
        // picked to rehearse against real data.
        $season_id = isset( $_POST['season_id'] ) ? intval( $_POST['season_id'] ) : 0;
        if ( ! $season_id ) {
            $season_id = intval( Subsales_Database::current_season_id() );
        }
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE deleted = 0 AND season_id = %d ORDER BY id ASC",
            $season_id
        ), ARRAY_A );

        if ( empty( $rows ) ) {
            $msg = rawurlencode( 'No orders found for that season.' );
            wp_safe_redirect( admin_url( 'admin.php?page=subsales-delivery&subsales_delivery_result=' . $msg ) );
            exit;
        }

        subsales_log( 'INFO', 'delivery', 'Generating manifests for ' . count( $rows ) . ' total orders' );

        $configured_products = order_sync_get_products_config();

        // Shared with the Distribution Breakdown screen, so what an admin checks
        // there is exactly what prints here.
        $parsed_orders = self::parse_orders_for_delivery( $rows, $configured_products );
        $dist          = self::distribute_orders( $parsed_orders );

        $team_names = $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}ss_teams", OBJECT_K );

        $by_individual = array();
        foreach ( $dist['by_member'] as $member_id => $orders ) {
            $name  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", $member_id ) );
            $teams = array();
            foreach ( $orders as $o ) {
                if ( $o['team_id'] && isset( $team_names[ $o['team_id'] ] ) ) {
                    $teams[ $team_names[ $o['team_id'] ]->name ] = true;
                }
            }
            $by_individual[ $member_id ] = array(
                'individual_id'   => $member_id,
                'individual_name' => '' !== $name ? $name : "Member {$member_id}",
                'teams'           => implode( ', ', array_keys( $teams ) ),
                'orders'          => self::combine_stops( $orders ),
            );
        }
        // Team, then name: the order they are handed out in.
        uasort( $by_individual, function( $a, $b ) {
            return strcasecmp( $a['teams'] . '|' . $a['individual_name'], $b['teams'] . '|' . $b['individual_name'] );
        } );

        // Anything the address book could not place exactly goes to Google -
        // and is only accepted if Google found the actual house.
        foreach ( $by_individual as &$group ) {
            foreach ( $group['orders'] as &$order ) {
                if ( null !== $order['lat'] ) {
                    continue;
                }
                $why = self::locate_precisely( $order['address'], $coords );
                if ( $coords ) {
                    $order['lat'] = $coords['lat'];
                    $order['lng'] = $coords['lng'];
                } else {
                    $order['geocode_failed'] = true;
                    $order['geocode_error']  = $why;
                }
            }
            unset( $order );
            $group['orders'] = self::optimize_route( $group['orders'], $start_coords );
        }
        unset( $group );

        $combined_html = '';
        if ( ! empty( $dist['unassigned'] ) ) {
            $combined_html .= self::unassigned_page( $dist['unassigned'], $delivery_date );
        }
        foreach ( $by_individual as $group ) {
            $combined_html .= '<div class="manifest-section">' . self::generate_combined_manifest_html(
                $group['orders'], $group['individual_name'], $start_address, $delivery_date, $configured_products, array(), $group['teams']
            ) . '</div>';
        }

        header( 'Content-Type: text/html; charset=UTF-8' );
        echo self::generate_combined_manifest_wrapper( $combined_html, $delivery_date );
        exit;
    }

    /**
     * One stop per house, and per unit. Two orders to the same address and the
     * same unit are one stop; different units of one building stay separate.
     */
    public static function combine_stops( $orders ) {
        $by = array();
        foreach ( $orders as $o ) {
            $key = strtolower( preg_replace( '/\s+/', ' ', trim( $o['address'] ) ) ) . '|' . strtolower( trim( (string) $o['unit'] ) );
            if ( ! isset( $by[ $key ] ) ) {
                $o['customer'] = array( $o['customer'] );
                $o['phone']    = array( $o['phone'] );
                $o['notes']    = '' !== $o['notes'] ? array( $o['notes'] ) : array();
                $o['order_ids'] = array( $o['order_id'] );
                $by[ $key ] = $o;
                continue;
            }
            $s = &$by[ $key ];
            $s['order_ids'][] = $o['order_id'];
            foreach ( array( 'customer', 'phone' ) as $f ) {
                if ( '' !== $o[ $f ] && ! in_array( $o[ $f ], $s[ $f ], true ) ) { $s[ $f ][] = $o[ $f ]; }
            }
            if ( '' !== $o['notes'] && ! in_array( $o['notes'], $s['notes'], true ) ) { $s['notes'][] = $o['notes']; }
            foreach ( $o['products'] as $pid => $p ) {
                if ( isset( $s['products'][ $pid ] ) ) { $s['products'][ $pid ]['qty'] += $p['qty']; } else { $s['products'][ $pid ] = $p; }
            }
            unset( $s );
        }
        $out = array();
        foreach ( $by as $s ) {
            $s['customer'] = implode( ' & ', array_filter( $s['customer'] ) );
            $s['phone']    = implode( ' / ', array_filter( $s['phone'] ) );
            $s['notes']    = implode( ' | ', $s['notes'] );
            $out[] = $s;
        }
        return $out;
    }

    /**
     * Google, but only when it found the actual house. A typo like "Easteood
     * Dr" comes back as the middle of town - routing to that sends a kid
     * somewhere nobody ordered. Returns '' on success, else why not.
     */
    private static function locate_precisely( $address, &$coords ) {
        $coords = null;
        if ( '' === trim( (string) $address ) ) {
            return 'No address on the order';
        }
        $g = self::geocode_address( $address );
        if ( ! $g ) {
            return 'Address could not be found';
        }
        if ( ! in_array( $g['location_type'], array( 'ROOFTOP', 'RANGE_INTERPOLATED' ), true ) ) {
            return 'Only the street or town could be found - check the house number and spelling';
        }
        $coords = $g;
        return '';
    }

    /** Orders no manifest got. On paper, so nothing lives only on a screen. */
    private static function unassigned_page( $unassigned, $delivery_date ) {
        $h  = '<div class="manifest-section"><div class="manifest-page unassigned">';
        $h .= '<div class="page-header"><div class="seller-name">Not on any manifest</div>' . self::date_line( $delivery_date ) . '</div>';
        $h .= '<h1>Orders not on any manifest (' . count( $unassigned ) . ')</h1>';
        $h .= '<p class="unassigned-note">These could not be given to a seller. Place each one with a seller (or fix the order) and print again.</p>';
        $h .= '<table class="unassigned-table"><thead><tr><th>Why</th><th>Customer</th><th>Address</th><th>Items</th><th>Order</th></tr></thead><tbody>';
        foreach ( $unassigned as $u ) {
            $o = $u['order'];
            $items = array();
            foreach ( $o['products'] as $p ) { $items[] = intval( $p['qty'] ) . ' ' . $p['name']; }
            $h .= '<tr><td>' . esc_html( $u['reason'] ) . '</td><td>' . esc_html( $o['customer'] ) . '</td><td>' . esc_html( self::stop_address( $o ) )
                . '</td><td>' . esc_html( implode( ', ', $items ) ) . '</td><td>' . esc_html( $o['order_id'] ) . '</td></tr>';
        }
        $h .= '</tbody></table></div></div>';
        return $h;
    }

    private static function date_line( $delivery_date ) {
        return '' !== $delivery_date ? '<div class="page-date">Delivery ' . esc_html( date( 'D, M j, Y', strtotime( $delivery_date ) ) ) . '</div>' : '';
    }

    /**
     * Generate combined manifest HTML (packing list + delivery stops)
     * 
     * @param array $orders Optimized orders for individual
     * @param string $individual_name Seller name
     * @param string $start_address Depot address
     * @param string $delivery_date Display date
     * @param array $configured_products Product configuration
     * @param array $all_routes Routes with QR code URLs (not currently used)
     * @return string HTML output
     * @since 2.2.1.230
     */
    public static function generate_combined_manifest_html( $orders, $individual_name, $start_address, $delivery_date, $configured_products, $all_routes, $teams = '' ) {
        // Totals from the orders themselves, so a product removed from the
        // config mid-season still counts.
        $product_totals = array();
        $grand_total    = 0;
        foreach ( $orders as $order ) {
            foreach ( $order['products'] as $pid => $data ) {
                if ( ! isset( $product_totals[ $pid ] ) ) { $product_totals[ $pid ] = array( 'name' => $data['name'], 'qty' => 0 ); }
                $product_totals[ $pid ]['qty'] += $data['qty'];
                $grand_total += $data['qty'];
            }
        }

        $head = '<div class="page-header"><div class="seller-name">' . esc_html( $individual_name ) . '</div>'
            . ( '' !== $teams ? '<div class="page-team">' . esc_html( $teams ) . '</div>' : '' )
            . self::date_line( $delivery_date ) . '</div>';

        $packing = '<div class="manifest-page packing-list">' . $head . '<h1>Packing List</h1><table class="packing-table">'
            . '<thead><tr><th>Product</th><th style="width:150px;text-align:center;">Quantity</th></tr></thead><tbody>';
        foreach ( $product_totals as $data ) {
            $packing .= '<tr><td>' . esc_html( $data['name'] ) . '</td><td style="text-align:center;">' . intval( $data['qty'] ) . '</td></tr>';
        }
        $packing .= '<tr class="total-row"><td><strong>TOTAL ITEMS</strong></td><td style="text-align:center;"><strong>' . $grand_total . '</strong></td></tr></tbody></table>'
            . '<p class="packing-stops">' . count( $orders ) . ' ' . ( 1 === count( $orders ) ? 'stop' : 'stops' ) . '</p></div>';

        $html = $packing . $packing; // two copies: one for the cooler, one to check against

        $bad = array();
        $good = array();
        foreach ( $orders as $order ) {
            if ( ! empty( $order['geocode_failed'] ) || empty( $order['address'] ) || ! self::is_address_deliverable( $order['address'] ) ) {
                $order['failure_message'] = ! empty( $order['geocode_error'] ) ? $order['geocode_error'] : 'Invalid or incomplete address';
                $bad[] = $order;
            } else {
                $good[] = $order;
            }
        }
        $total = count( $orders );
        $n = 1;

        $html .= '<div class="manifest-page">' . $head . '<h1>Delivery Stops</h1>';

        if ( $bad ) {
            $html .= '<div class="bad-address-warning"><h2>ADDRESS PROBLEMS — SORT THESE OUT BEFORE YOU LEAVE</h2>'
                . '<p>' . count( $bad ) . ' ' . ( 1 === count( $bad ) ? 'order' : 'orders' ) . ' could not be found on the map. Call the customer, or ask an admin.</p></div>';
            foreach ( $bad as $order ) {
                $html .= self::stop_html( $order, $n++, $total, $order['failure_message'] );
            }
        }

        // QR codes: one per leg of up to 9 stops, printed at the head of the leg.
        foreach ( $good as $i => $order ) {
            if ( 0 === $i % 9 ) {
                $leg  = array_slice( $good, $i, 9 );
                $from = $n;
                $to   = $n + count( $leg ) - 1;
                $link = self::short_link( self::directions_url( $leg ) );
                $qr   = self::generate_qr_data_uri( $link, 300 );
                $html .= '<div class="leg">'
                    . ( $qr ? '<img class="leg-qr" src="' . esc_attr( $qr ) . '" alt="">' : '' )
                    . '<div><div class="leg-title">Stops ' . $from . ( $to > $from ? '–' . $to : '' ) . '</div>'
                    . '<div class="leg-help">Scan for turn-by-turn directions through these stops, starting from where you are.</div>'
                    . '<div class="leg-link">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', $link ) ) . '</div></div></div>';
            }
            $html .= self::stop_html( $order, $n++, $total, '' );
        }

        $html .= '</div>';
        return $html;
    }

    private static function stop_html( $order, $n, $total, $problem ) {
        $h = '<div class="delivery-stop' . ( $problem ? ' bad-address-stop' : '' ) . '">';
        if ( $problem ) {
            $h .= '<div class="problem">' . esc_html( $problem ) . '</div>';
        }
        $h .= '<div class="stop-header"><div class="stop-number">Stop ' . $n . ' of ' . $total . '</div>';
        if ( '' !== (string) $order['phone'] ) {
            $h .= '<div class="stop-info"><strong>Phone:</strong> ' . esc_html( $order['phone'] ) . '</div>';
        }
        $h .= '</div>';
        if ( '' !== (string) $order['customer'] ) {
            $h .= '<div class="stop-info"><strong>Name:</strong> ' . esc_html( $order['customer'] ) . '</div>';
        }
        $h .= '<div class="address"><strong>Address:</strong> ' . esc_html( self::stop_address( $order ) ) . '</div>';
        if ( '' !== (string) ( $order['notes'] ?? '' ) ) {
            $h .= '<div class="notes"><strong>Notes:</strong> ' . esc_html( $order['notes'] ) . '</div>';
        }
        $h .= '<div class="products-horizontal"><table><thead><tr><th>Products:</th>';
        foreach ( $order['products'] as $data ) {
            $h .= '<th>' . esc_html( $data['name'] ) . '</th>';
        }
        $h .= '</tr></thead><tbody><tr><td><strong>Quantity:</strong></td>';
        foreach ( $order['products'] as $data ) {
            $h .= '<td>' . intval( $data['qty'] ) . '</td>';
        }
        $h .= '</tr></tbody></table></div></div>';
        return $h;
    }

    /**
     * Generate QR code page for routes
     * 
     * @param array $all_routes Array of route data with URLs
     * @param string $delivery_date Display date
     * @param string $individual_name Seller name for footer
     * @return string HTML for QR page
     * @since 2.2.1.230
     */
    public static function generate_route_qr_page( $all_routes, $delivery_date, $individual_name = '' ) {
        $display_date = ! empty( $delivery_date ) ? date( 'm/d/Y', strtotime( $delivery_date ) ) : date( 'm/d/Y' );
        
        $html = '<div class="qr-page">';
        $html .= '<h1>Delivery Routes - Scan to Navigate</h1>';
        $html .= '<p style="font-size:18px;margin-bottom:30px;">Scan QR codes with your phone to open route in Google Maps</p>';
        
        foreach ( $all_routes as $route ) {
            $qr_svg = self::generate_qr_code( $route['url'], 1000 );
            if ( ! empty( $qr_svg ) ) {
                $html .= '<div class="qr-container">';
                $html .= '<h2>' . htmlspecialchars( $route['individual'], ENT_QUOTES, 'UTF-8' );
                if ( isset( $route['route_number'] ) ) {
                    $html .= ' - Route ' . $route['route_number'];
                }
                $html .= '</h2>';
                $html .= $qr_svg;
                $html .= '</div>';
            }
        }
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Generate QR code for URL
     * 
     * @param string $url URL to encode
     * @param int $size QR code size in pixels
     * @return string SVG data as string, or empty on failure
     * @since 2.2.1.230
     */
    public static function generate_qr_code( $url, $size = 1000 ) {
        $data_uri = self::generate_qr_data_uri( $url, $size );
        if ( empty( $data_uri ) ) {
            return '';
        }
        return '<img src="' . $data_uri . '" alt="QR Code" />';
    }

    /**
     * Generate QR code for URL and return the raw data URI (no <img> wrapper).
     *
     * Extracted from generate_qr_code() so callers that need the bare data
     * URI (e.g. JSON API responses) don't have to strip an <img> tag back out.
     *
     * @param string $url URL to encode
     * @param int $size QR code size in pixels
     * @return string Data URI string, or empty string on failure
     */
    public static function generate_qr_data_uri( $url, $size = 600 ) {
        // Check if endroid QR code library is available
        if ( ! class_exists( 'Endroid\QrCode\QrCode' ) ) {
            subsales_log( 'ERROR', 'delivery', 'QR code library not loaded' );
            return '';
        }

        try {
            // For long URLs (like Google Maps directions), use lower error correction
            // This creates a less dense, more scannable QR code
            $qrCode = \Endroid\QrCode\QrCode::create( $url )
                ->setSize( $size )
                ->setMargin( 20 )
                ->setErrorCorrectionLevel( new \Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelLow() );

            $writer = new \Endroid\QrCode\Writer\PngWriter();
            $result = $writer->write( $qrCode );

            // Return as base64 data URI
            return $result->getDataUri();
        } catch ( Exception $e ) {
            subsales_log( 'ERROR', 'delivery', 'QR code generation failed: ' . $e->getMessage() );
            return '';
        }
    }
    
    /**
     * Generate manifest CSS styles
     * 
     * Centralized CSS generation to avoid duplication
     * 
     * @return string CSS styles for manifest pages
     * @since 2.2.1.247
     */
    private static function get_manifest_css() {
        $css = '';
        $css .= 'body { font-family: Arial, sans-serif; margin: 0; padding: 0; }';
        $css .= '.print-instructions { background: #fff3cd; border: 2px solid #ffc107; padding: 20px; margin: 20px; border-radius: 8px; }';
        $css .= '.print-instructions h2 { margin-top: 0; color: #856404; }';
        $css .= '.print-instructions ul { margin: 10px 0; padding-left: 20px; }';
        $css .= '.print-instructions li { margin: 8px 0; color: #856404; }';
        $css .= '.manifest-section { position: relative; }';
        $css .= '.manifest-page { page-break-after: always; padding: 30px 40px 20px 40px; position: relative; box-sizing: border-box; }';
        $css .= 'h1 { font-size: 28px; margin: 0 0 15px 0; border-bottom: 3px solid #333; padding-bottom: 8px; }';
        $css .= '.packing-list table { width: 100%; border-collapse: collapse; margin-top: 15px; }';
        $css .= '.packing-list th, .packing-list td { border: 1px solid #ccc; padding: 10px; text-align: left; font-size: 22pt; }';
        $css .= '.packing-list th { background: #f5f5f5; font-weight: bold; }';
        $css .= '.packing-list .total-row { background: #e0e0e0; font-weight: bold; }';
        $css .= '.depot { font-size: 18px; margin: 8px 0; }';
        $css .= '.delivery-stop { margin: 12px 0; padding: 12px; border-bottom: 2px solid #333; page-break-inside: avoid; }';
        $css .= '.bad-address-stop { border: 3px solid #dc3545 !important; background: #fff3cd !important; padding: 15px !important; }';
        $css .= '.bad-address-warning { margin: 20px 0; page-break-inside: avoid; }';
        $css .= '.stop-header { display: flex; justify-content: space-between; margin-bottom: 6px; }';
        $css .= '.stop-number { font-size: 18px; font-weight: bold; }';
        $css .= '.stop-info { font-size: 16px; margin: 4px 0; }';
        $css .= '.address { font-size: 16px; margin: 4px 0; }';
        $css .= '.products-horizontal { margin-top: 8px; }';
        $css .= '.products-horizontal table { width: 100%; border-collapse: collapse; }';
        $css .= '.products-horizontal th { background: #f0f0f0; padding: 6px; text-align: center; font-size: 14px; border: 1px solid #ccc; }';
        $css .= '.products-horizontal td { padding: 6px; text-align: center; font-size: 14px; border: 1px solid #ccc; }';
        // Name/team/date float beside the heading instead of sitting on top of it.
        $css .= '.page-header { float: right; margin: 0 0 8px 16px; font-size: 18px; font-weight: bold; color: #333; text-align: right; }';
        $css .= '.manifest-page > h1 { overflow: hidden; }';
        $css .= '.packing-table, .bad-address-warning, .leg, .delivery-stop, .unassigned-note, .unassigned-table { clear: both; }';
        $css .= '.page-team, .page-date { font-size: 13px; font-weight: normal; }';
        $css .= '.packing-stops { font-size: 18px; margin-top: 12px; }';
        $css .= '.notes { font-size: 15px; margin: 4px 0; padding: 4px 6px; border-left: 4px solid #333; background: #f5f5f5; }';
        $css .= '.bad-address-warning { border: 3px solid #000; padding: 10px; margin: 10px 0 16px; text-align: center; }';
        $css .= '.bad-address-warning h2 { margin: 0 0 6px; font-size: 18px; }';
        $css .= '.problem { font-weight: bold; margin-bottom: 6px; }';
        $css .= '.leg { display: flex; gap: 14px; align-items: center; border: 2px solid #000; padding: 8px 12px; margin: 16px 0 6px; page-break-inside: avoid; page-break-after: avoid; }';
        $css .= '.leg-qr { width: 1.3in; height: 1.3in; image-rendering: pixelated; }';
        $css .= '.leg-title { font-size: 20px; font-weight: bold; }';
        $css .= '.leg-help { font-size: 13px; }';
        $css .= '.leg-link { font-size: 12px; font-family: monospace; margin-top: 4px; }';
        $css .= '.unassigned-note { font-size: 15px; }';
        $css .= '.unassigned-table { width: 100%; border-collapse: collapse; font-size: 12px; }';
        $css .= '.unassigned-table th, .unassigned-table td { border: 1px solid #999; padding: 4px 6px; text-align: left; vertical-align: top; }';
        $css .= '.seller-name { text-align: right; }';
        $css .= '.qr-page { text-align: center; padding: 20px; page-break-after: always; }';
        $css .= '.qr-container { display: inline-block; width: 45%; margin: 10px 2%; vertical-align: top; text-align: center; page-break-inside: avoid; }';
        $css .= '.qr-container h2 { font-size: 16px; margin-bottom: 10px; }';
        $css .= '.qr-container img { width: 300px; height: 300px; display: block; margin: 0 auto; }';
        $css .= '.route-label { font-size: 24px; font-weight: bold; margin: 20px 0; }';
        $css .= '@media print {';
        $css .= '  @page { size: letter; margin: 0.4in 0.5in 0.5in 0.5in; @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 10px Arial, sans-serif; } }';
        $css .= '  .manifest-section { page-break-after: always; }';
        $css .= '  .manifest-section:last-child { page-break-after: auto; }';
        $css .= '  body { margin: 0; padding: 0; }';
        $css .= '  .print-instructions { display: none; }';
        $css .= '  .manifest-page { page-break-after: always; padding: 20px 30px 10px 30px; margin: 0; }';
        $css .= '  .manifest-section:last-child .manifest-page:last-child { page-break-after: auto; }';
        $css .= '  .delivery-stop { page-break-inside: avoid; margin: 10px 0; }';
        $css .= '  .qr-container { page-break-inside: avoid; }';
        $css .= '}';
        return $css;
    }
    
    /**
     * Generate HTML wrapper for combined manifests
     * 
     * Wraps multiple individual manifests into a single printable HTML document
     * 
     * @param string $body_content Combined body content from all manifests
     * @param string $delivery_date Delivery date for title
     * @return string Complete HTML document
     * @since 2.2.1.236
     */
    public static function generate_combined_manifest_wrapper( $body_content, $delivery_date ) {
        $display_date = ! empty( $delivery_date ) ? esc_html( $delivery_date ) : date( 'Y-m-d' );
        
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8">';
        $html .= '<title>Combined Delivery Manifests - ' . $display_date . '</title>';
        $html .= '<style>' . self::get_manifest_css() . '</style>';
        $html .= '</head><body>';
        $html .= '<div class="print-instructions">';
        $html .= '<h2>📄 Print Instructions</h2>';
        $html .= '<ul>';
        $html .= '<li>This document contains delivery manifests for all team members.</li>';
        $html .= '<li>Page breaks separate each seller\'s complete manifest.</li>';
        $html .= '<li>Use your browser\'s Print function (Ctrl+P / Cmd+P) or "Save as PDF" to print.</li>';
        $html .= '<li>This instruction box will not appear on the printed document.</li>';
        $html .= '</ul>';
        $html .= '</div>';
        $html .= $body_content;
        $html .= '</body></html>';
        
        return $html;
    }
    
    /**
     * Optimize delivery route using nearest-neighbor algorithm
     * 
     * @param array $orders Array of orders with lat/lng
     * @param array $start_coords Starting coordinates ['lat' => x, 'lng' => y]
     * @return array Optimized order array
     * @since 2.2.1.230
     */
    /**
     * Optimize route using Google Directions API with fallback to greedy algorithm
     * 
     * Uses driving distances instead of straight-line for better real-world routes.
     * For large routes (>23 stops), chunks into optimal segments.
     * 
     * @param array $orders Orders to optimize
     * @param array $start_coords Starting coordinates ['lat' => x, 'lng' => y]
     * @return array Optimized orders in optimal delivery sequence
     * @since 2.4.53
     */
    /**
     * Parse raw order rows into the shape the manifest and the breakdown share.
     *
     * @param array $rows                Rows from ss_orders.
     * @param array $configured_products Product config.
     * @return array
     */
    public static function parse_orders_for_delivery( $rows, $configured_products ) {
        $parsed_orders = array();

            // Step 1: Parse all orders into standardized format
            $parsed_orders = array();
            foreach ( $rows as $r ) {
                $od = json_decode( $r['order_data'], true );
                if ( ! is_array( $od ) ) continue;

                // Parse order details
                $address = ! empty( $r['address'] ) ? $r['address'] : ( ! empty( $od['address'] ) ? $od['address'] : '' );
            
                // Coordinates come from the shared resolver, which canonicalises
                // suffixes and falls back to doorstep GPS. The exact-match SQL that
                // used to live here missed every "52 pine Holw Dr" and "43 W Ridge
                // Rd", and those orders were then dumped on whoever entered them.
                $resolved = Subsales_Address_Helper::resolve_delivery_point( $r );
                $lat = $resolved['lat'];
                $lng = $resolved['lng'];

                if ( null === $lat && 'donation' !== $resolved['source'] ) {
                    // Logged, not echoed. This used to write an HTML comment straight
                    // into the response, which lands in the middle of the generated
                    // manifest - and on the no-orders path, ahead of a redirect.
                    subsales_log( 'WARNING', 'delivery', "No location for order {$r['order_id']}: {$address}" );
                }

                $order_entry = array(
                    'id' => $r['id'],
                    'order_id' => $r['order_id'],
                    'team_id' => ! empty( $r['team_id'] ) ? intval( $r['team_id'] ) : 0,
                    'entered_by_id' => ! empty( $od['entered_by_id'] ) ? intval( $od['entered_by_id'] ) : ( ! empty( $r['user_id'] ) ? intval( $r['user_id'] ) : 0 ),
                    'created_at' => $r['created_at'],
                    // created_at is UTC; the sale day is a local date. An order
                    // taken after 7pm would otherwise land on the next day.
                    'order_date' => get_date_from_gmt( $r['created_at'], 'Y-m-d' ),
                    'unit' => trim( (string) ( $od['unit'] ?? ( $od['unitFloorApt'] ?? '' ) ) ),
                    'notes' => trim( preg_replace( '/\s+/', ' ', (string) ( $od['notes'] ?? '' ) ) ),
                    'found_in_db' => ( $lat !== null && $lng !== null ), // Track if address was found in database
                    'address' => $address,
                    'customer' => ! empty( $od['customer'] ) ? $od['customer'] : '',
                    'phone' => ! empty( $od['cellNumber'] ) ? $od['cellNumber'] : '',
                    'lat' => $lat,
                    'lng' => $lng,
                    'products' => array()
                );

                // Handle products
                if ( isset( $od['products'] ) && is_array( $od['products'] ) ) {
                    foreach ( $od['products'] as $product ) {
                        if ( isset( $product['id'] ) && isset( $product['qty'] ) ) {
                            $pid = $product['id'];
                            $qty = intval( $product['qty'] );
                            if ( $qty > 0 ) {
                                // The order carries the item's name as it was when
                                // it was sold, so a product removed from the
                                // config since then still prints properly instead
                                // of falling back to a raw id like "turkey".
                                // Current config wins while the product exists, so
                                // a rename shows through on this season's runs.
                                $pname = ( isset( $product['name'] ) && '' !== trim( (string) $product['name'] ) )
                                    ? $product['name']
                                    : $pid;
                                foreach ( $configured_products as $pconf ) {
                                    if ( isset( $pconf['id'] ) && $pconf['id'] === $pid ) {
                                        $pname = $pconf['name'];
                                        break;
                                    }
                                }
                                $order_entry['products'][ $pid ] = array( 'name' => $pname, 'qty' => $qty );
                            }
                        }
                    }
                } else {
                    foreach ( $configured_products as $pconf ) {
                        if ( ! isset( $pconf['id'] ) ) continue;
                        $pid = $pconf['id'];
                        $qty = isset( $od[ $pid ] ) ? intval( $od[ $pid ] ) : 0;
                        if ( $qty > 0 ) {
                            $order_entry['products'][ $pid ] = array( 'name' => $pconf['name'], 'qty' => $qty );
                        }
                    }
                }

                // Skip donation-only orders (no physical products to deliver)
                if ( empty( $order_entry['products'] ) ) {
                    subsales_log( 'INFO', 'delivery', "Skipping donation-only order #{$r['order_id']} (no products to deliver)" );
                    continue;
                }

                $parsed_orders[] = $order_entry;
            }

            subsales_log( 'INFO', 'delivery', 'Parsed ' . count( $parsed_orders ) . ' orders with products' );

        return $parsed_orders;
    }

    /**
     * Divide orders across the members who worked each team-day.
     *
     * For each sale day, for each team, that day's orders are divided across the
     * members signed up for that team that day; then individual orders are
     * appended to whoever entered them.
     *
     * @param array $parsed_orders From parse_orders_for_delivery().
     * @return array {
     *   @type array $by_member  member_id => orders
     *   @type array $groups     per team-day stats, for the breakdown screen
     *   @type array $unassigned orders that could not be placed, with a reason
     * }
     */
    public static function distribute_orders( $parsed_orders ) {
        global $wpdb;

        $groups_out = array();
        $unassigned = array();

            // Step 2: split team orders from individual orders.
            //
            // Only the entry mode decides this. A team order whose address we cannot
            // locate is still a team order - the previous code reassigned those to
            // whoever entered them, which quietly moved someone else's sale onto one
            // kid's manifest because of a typo.
            $team_groups       = array();
            $individual_orders = array();

            foreach ( $parsed_orders as $order ) {
                if ( $order['team_id'] > 0 ) {
                    $key = $order['order_date'] . '_' . $order['team_id'];
                    if ( ! isset( $team_groups[ $key ] ) ) {
                        $team_groups[ $key ] = array(
                            'date'    => $order['order_date'],
                            'team_id' => $order['team_id'],
                            'orders'  => array(),
                        );
                    }
                    $team_groups[ $key ]['orders'][] = $order;
                } else {
                    $individual_orders[] = $order;
                }
            }

            ksort( $team_groups );
            subsales_log( 'INFO', 'delivery', 'Separated into ' . count( $team_groups ) . ' team/day groups and ' . count( $individual_orders ) . ' individual orders' );

            // Step 3: for each sale day, for each team, divide that day's orders
            // evenly across the members who signed up for that team that day.
            //
            // Each day/team group is split on its own. Carrying a running total
            // across days would mean a member who sold a lot on day 1 receives
            // almost nothing on day 2, which is not an even division of day 2.
            $member_orders = array();

            foreach ( $team_groups as $group ) {
                $campaign_id = $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}ss_campaigns WHERE campaign_date = %s",
                    $group['date']
                ) );

                if ( ! $campaign_id ) {
                    subsales_log( 'WARNING', 'delivery', "No campaign for {$group['date']}, skipping " . count( $group['orders'] ) . ' orders' );
                    foreach ( $group['orders'] as $o ) {
                        $unassigned[] = array( 'order' => $o, 'reason' => 'No sale day on file for ' . $group['date'] );
                    }
                    continue;
                }

                // Drivers are excluded: they sign up to drive on the day, not to
                // take a share of the deliveries. get_campaign_team_members()
                // drops the driver by default and already filters to active signups.
                $roster     = Subsales_Database::get_campaign_team_members( $group['team_id'], $campaign_id );
                $member_ids = array_map( 'intval', wp_list_pluck( $roster, 'id' ) );
                $names      = wp_list_pluck( $roster, 'name', 'id' );
                sort( $member_ids );

                if ( empty( $member_ids ) ) {
                    subsales_log( 'WARNING', 'delivery', "No sellers for campaign {$campaign_id} team {$group['team_id']}, skipping " . count( $group['orders'] ) . ' orders' );
                    foreach ( $group['orders'] as $o ) {
                        $unassigned[] = array( 'order' => $o, 'reason' => 'Nobody signed up to sell for this team that day' );
                    }
                    continue;
                }

                // Deal round-robin over the sorted roster. Even, and the same every
                // run - a printed manifest has to survive being regenerated.
                $orders = $group['orders'];
                usort( $orders, function ( $a, $b ) {
                    return strcmp( (string) $a['order_id'], (string) $b['order_id'] );
                } );

                $per_member = array_fill_keys( $member_ids, 0 );
                foreach ( $orders as $i => $order ) {
                    $member_id = $member_ids[ $i % count( $member_ids ) ];
                    $member_orders[ $member_id ][] = $order;
                    $per_member[ $member_id ]++;
                }

                $groups_out[] = array(
                    'date'       => $group['date'],
                    'team_id'    => $group['team_id'],
                    'orders'     => count( $orders ),
                    'members'    => $member_ids,
                    'names'      => $names,
                    'per_member' => $per_member,
                    'even_share' => count( $orders ) / count( $member_ids ),
                );

                subsales_log( 'INFO', 'delivery', sprintf(
                    'Divided %d orders across %d sellers for %s team %d',
                    count( $orders ), count( $member_ids ), $group['date'], $group['team_id']
                ) );
            }

            // Step 4: append each individual order to whoever entered it, on top of
            // whatever they already picked up from the team days.
            foreach ( $individual_orders as $order ) {
                $member_id = $order['entered_by_id'];
                if ( $member_id > 0 ) {
                    $member_orders[ $member_id ][] = $order;
                } else {
                    subsales_log( 'WARNING', 'delivery', "Order {$order['order_id']} has no entered_by_id, skipping" );
                    $unassigned[] = array( 'order' => $order, 'reason' => 'Individual order with nobody recorded as having entered it' );
                }
            }

            subsales_log( 'INFO', 'delivery', 'Final distribution: ' . count( $member_orders ) . ' members with orders' );


        return array(
            'by_member'  => $member_orders,
            'groups'     => $groups_out,
            'unassigned' => $unassigned,
        );
    }

    public static function optimize_route( $orders, $start_coords ) {
        if ( empty( $orders ) ) return array();

        // Separate orders with/without coordinates
        $orders_with_coords = array();
        $orders_without_coords = array();
        
        foreach ( $orders as $order ) {
            if ( $order['lat'] !== null && $order['lng'] !== null ) {
                $orders_with_coords[] = $order;
            } else {
                $orders_without_coords[] = $order;
            }
        }
        
        if ( empty( $orders_with_coords ) ) {
            // No coordinates to optimize - return as-is
            return array_merge( $orders_with_coords, $orders_without_coords );
        }

        // One nearest-neighbour pass over the whole list, from the start address
        // on the Delivery Manifest page.
        //
        // This used to hand ordering to the Google Directions API, which caps at
        // 23 waypoints - so anything longer was array_chunk()ed into blocks of 23
        // by position in the array and each block ordered separately. Those
        // blocks were whatever order the orders happened to be assigned in, not
        // anything geographic, so a long route was optimised within arbitrary
        // groups and never as a route. The turn-by-turn the API returns was
        // never rendered; only the ordering was ever used.
        $optimized = self::optimize_route_greedy( $orders_with_coords, $start_coords );

        subsales_log( 'INFO', 'delivery', sprintf(
            'Routed %d stops by nearest turn from %s',
            count( $orders_with_coords ),
            $start_coords['lat'] . ',' . $start_coords['lng']
        ) );

        // Stops we could not locate still belong on the manifest - they go last,
        // so the driver has them in hand without them steering the route.
        return array_merge( $optimized, $orders_without_coords );
    }

    private static function optimize_route_greedy( $orders, $start_coords ) {
        if ( empty( $orders ) ) return array();

        $optimized = array();
        $remaining = $orders;
        $current_lat = $start_coords['lat'];
        $current_lng = $start_coords['lng'];

        while ( ! empty( $remaining ) ) {
            $nearest_idx = null;
            $nearest_dist = PHP_FLOAT_MAX;

            foreach ( $remaining as $idx => $order ) {
                $dist = self::haversine_distance( $current_lat, $current_lng, $order['lat'], $order['lng'] );
                
                if ( $dist < $nearest_dist ) {
                    $nearest_dist = $dist;
                    $nearest_idx = $idx;
                }
            }

            if ( $nearest_idx !== null ) {
                $optimized[] = $remaining[ $nearest_idx ];
                $current_lat = $remaining[ $nearest_idx ]['lat'];
                $current_lng = $remaining[ $nearest_idx ]['lng'];
                unset( $remaining[ $nearest_idx ] );
                $remaining = array_values( $remaining ); // Re-index
            } else {
                break;
            }
        }

        return $optimized;
    }
    
    /**
     * Parse a full address string into structured components for database matching
     * 
     * @param string $address Full address string (e.g., "123 Main St, Southington, CT 06489")
     * @return array|false Array with keys: house_number, street, city, state, zip, or false on failure
     * @since 2.4.20
     */
    public static function parse_address( $address ) {
        if ( empty( $address ) ) {
            return false;
        }
        
        // Normalize whitespace
        $address = trim( preg_replace( '/\s+/', ' ', $address ) );
        
        // Extract ZIP code (5 digits, possibly with -4 extension)
        $zip = '';
        if ( preg_match( '/\b(\d{5})(?:-\d{4})?\b/', $address, $zip_matches ) ) {
            $zip = $zip_matches[1];
            // Remove ZIP from address for further parsing
            $address = str_replace( $zip_matches[0], '', $address );
        }
        
        // Extract state - ONLY match valid US state codes (not street types like RD, DR, ST, etc.)
        // Common states for this area: CT, MA, NY, RI, etc.
        // Match state ONLY after a comma (after city name) to avoid matching street types like "JEANETTE CT"
        $state = '';
        $valid_states = 'AL|AK|AZ|AR|CA|CO|CT|DE|FL|GA|HI|ID|IL|IN|IA|KS|KY|LA|ME|MD|MA|MI|MN|MS|MO|MT|NE|NV|NH|NJ|NM|NY|NC|ND|OH|OK|OR|PA|RI|SC|SD|TN|TX|UT|VT|VA|WA|WV|WI|WY|DC';
        if ( preg_match( '/,\s*(' . $valid_states . ')\b/', $address, $state_matches ) ) {
            $state = $state_matches[1];
            // Remove only the first match (state after city), not all occurrences (preserves street types)
            $address = preg_replace( '/,\s*' . preg_quote($state, '/') . '\b/', '', $address, 1 );
        }
        
        // Remove country if present (English, Spanish, Italian variants)
        // USA, U.S.A., US, United States, EE. UU. (Spanish), Stati Uniti (Italian)
        // Remove with flexible boundaries to handle commas and spaces
        // Not anchored to the end of the string any more. It used to be, and
        // anything after the country - a unit typed into the wrong box, say -
        // meant the country was never stripped: the street field then swallowed
        // the city and the city came out as "USA".
        // Lookahead, not \b. Two of these variants end in a full stop - Google
        // returns "EE. UU." for a Spanish-locale phone and "Stati Uniti" for an
        // Italian one, and both are in the live data - and \b cannot match after
        // a "." at the end of a string, so those stopped being stripped.
        $address = preg_replace( '/[,\s]+(USA|U\.?S\.?A\.?|United\s+States|EE\.\s*UU\.|Stati\s+Uniti|US)(?=[\s,]|$)/i', ', ', $address );
        
        // Clean up multiple commas and extra spaces after removals
        $address = preg_replace( '/,\s*,+/', ',', $address ); // Replace ,, with single ,
        $address = preg_replace( '/,\s*$/', '', $address );    // Remove trailing comma
        $address = preg_replace( '/^\s*,/', '', $address );    // Remove leading comma
        $address = preg_replace( '/\s+/', ' ', $address );     // Normalize spaces
        $address = trim( $address );
        
        // Split remaining address by commas
        $parts = array_map( 'trim', explode( ',', $address ) );
        $parts = array_filter( $parts ); // Remove empty parts
        $parts = array_values( $parts );  // Re-index
        
        // City is typically the last part before state/zip
        $city = '';
        if ( count( $parts ) >= 2 ) {
            $city = array_pop( $parts );
            
            // Remove trailing junk words/numbers that sometimes appear in user data
            // Examples: "Southington 95", "Plantsville none", "Bristol early"
            // Keep only the actual city name (first word/phrase before trailing junk)
            $city = preg_replace( '/\s+(none|early|\d+|unit|apt|#).*$/i', '', $city );
            $city = trim( $city );
        } elseif ( count( $parts ) === 1 ) {
            // Sometimes city is omitted, default to Southington
            $city = 'Southington';
        }
        
        // Street address is what remains
        $street_address = implode( ', ', $parts );
        
        // Extract house number and optional hyphenated unit (e.g., "150-6H BURRITT ST")
        // Also handle standard formats: "150 Main St", "150A Main St", "119Rockwood Dr"
        $house_number = '';
        $unit = '';
        $street = $street_address;
        
        // First, try hyphenated unit format: "150-6H"
        if ( preg_match( '/^(\d+)-([A-Za-z0-9]+)\s+(.+)$/i', $street_address, $matches ) ) {
            $house_number = $matches[1];
            $unit = $matches[2]; // Capture unit from hyphenated format
            $street = $matches[3];
        }
        // Otherwise, standard format with optional suffix letter: "150A" or "150"
        elseif ( preg_match( '/^(\d+[A-Za-z]?)\s*(.+)$/', $street_address, $matches ) ) {
            $house_number = $matches[1];
            $street = $matches[2];
        }
        
        // Clean up duplicate trailing unit numbers (e.g., "150-6H BURRITT ST, ... 6H" → remove trailing "6H")
        // This happens when data entry includes unit in both street number and at end
        if ( ! empty( $unit ) ) {
            // Remove trailing occurrences of the unit number (standalone or after comma/space)
            $street = preg_replace( '/[,\s]+' . preg_quote( $unit, '/' ) . '\s*$/i', '', $street );
        }
        
        // Check for explicit unit keywords (Apt, Unit, #, etc.)
        // IMPORTANT: Require whitespace/punctuation before unit to avoid matching "ste" in "Steeplechase"
        // Only do this if we didn't already find a unit from hyphenated format
        if ( empty( $unit ) && preg_match( '/\b(?:apt|unit|#|suite|ste)[\s\.]+([A-Za-z0-9\-]+)/i', $street, $unit_matches ) ) {
            $unit = $unit_matches[1];
            // Remove unit from street
            $street = preg_replace( '/\b(?:apt|unit|#|suite|ste)[\s\.]+[A-Za-z0-9\-]+/i', '', $street );
            $street = trim( $street );
        }
        
        // Remove trailing duplicate house numbers or junk words
        // Examples: "ROCKWOOD DR 119", "BLUE HILLS DR early", "WINDING RIDGE."
        if ( ! empty( $house_number ) ) {
            // Remove house number if it appears at end of street
            $street = preg_replace( '/\s+' . preg_quote( $house_number, '/' ) . '\s*$/i', '', $street );
        }
        // Remove trailing periods, common junk words, or bare numbers
        $street = preg_replace( '/\s+(none|early|\d+|house|b)\s*\.?\s*$/i', '', $street );
        $street = preg_replace( '/\.\s*$/i', '', $street ); // Remove trailing period
        $street = trim( $street );
        
        // Normalize street types to match database abbreviations
        // Database uses: ST, RD, DR, LN, AV, CIR, CT, BLVD, WAY, PL, TER, PKWY
        $street_types = array(
            'STREET|ST\.?' => 'ST',
            'ROAD|RD\.?' => 'RD',
            'DRIVE|DR\.?' => 'DR',
            'LANE|LN\.?' => 'LN',
            'AVENUE|AVE\.?' => 'AV',
            'CIRCLE|CIR\.?' => 'CIR',
            'COURT|CT\.?' => 'CT',
            'BOULEVARD|BLVD\.?' => 'BLVD',
            'WAY' => 'WAY',
            'PLACE|PL\.?' => 'PL',
            'TERRACE|TER\.?' => 'TER',
            'PARKWAY|PKWY\.?' => 'PKWY'
        );
        
        foreach ( $street_types as $pattern => $abbr ) {
            // Match word boundary before the type to avoid matching middle of words
            // Use capturing group to ensure proper alternation grouping
            if ( preg_match( '/\b(' . $pattern . ')\b$/i', $street, $type_match ) ) {
                // Replace the matched type with standard abbreviation
                // Use capturing group in replacement regex to ensure correct matching
                $street = preg_replace( '/\b(' . $pattern . ')\b$/i', $abbr, $street );
                break; // Only normalize once
            }
        }
        
        return array(
            'house_number' => $house_number,
            'street' => trim( $street ),
            'unit' => $unit,
            'city' => $city,
            'state' => $state,
            'zip' => $zip
        );
    }
    
    /**
     * Validate if an address is deliverable (has minimum required components)
     * 
     * @param string $address Full address string
     * @return bool True if address appears deliverable, false otherwise
     * @since 2.4.21
     */
    public static function is_address_deliverable( $address ) {
        if ( empty( $address ) ) {
            return false;
        }
        
        // Check for minimum length (too short = probably garbage)
        if ( strlen( trim( $address ) ) < 10 ) {
            return false;
        }
        
        // Parse the address
        $parsed = self::parse_address( $address );
        if ( ! $parsed ) {
            return false;
        }
        
        // Require house number and street for delivery
        // City defaults to Southington, ZIP is optional (all orders from same town)
        if ( empty( $parsed['house_number'] ) ) {
            return false;
        }
        
        if ( empty( $parsed['street'] ) || strlen( $parsed['street'] ) < 3 ) {
            return false;
        }
        
        // ZIP is optional - all orders are from Southington, CT
        // If ZIP is present, validate it's 5 digits, but don't require it
        if ( ! empty( $parsed['zip'] ) && ! preg_match( '/^\d{5}$/', $parsed['zip'] ) ) {
            return false; // Invalid ZIP format if present
        }
        
        // Check for obvious junk (too many special characters, no letters, etc.)
        $letter_count = preg_match_all( '/[a-zA-Z]/', $parsed['street'] );
        if ( $letter_count < 3 ) {
            return false; // Street name should have at least 3 letters
        }
        
        return true;
    }
    
    /**
     * Calculate distance between two lat/lng points using Haversine formula
     * 
     * @param float $lat1 Starting latitude
     * @param float $lon1 Starting longitude
     * @param float $lat2 Ending latitude
     * @param float $lon2 Ending longitude
     * @return float Distance in kilometers
     * @since 2.2.1.230
     */
    public static function haversine_distance( $lat1, $lon1, $lat2, $lon2 ) {
        $earth_radius = 6371; // km

        $dLat = deg2rad( $lat2 - $lat1 );
        $dLon = deg2rad( $lon2 - $lon1 );

        $a = sin( $dLat / 2 ) * sin( $dLat / 2 ) +
             cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) *
             sin( $dLon / 2 ) * sin( $dLon / 2 );

        $c = 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) );

        return $earth_radius * $c;
    }
    
    /**
     * Geocode address using Google Maps API
     * 
     * @param string $address Address to geocode
     * @return array|false Array with 'lat' and 'lng' keys, or false on failure
     * @since 2.2.1.230
     */
    /**
     * Geocode address using Google Maps API with geographic validation
     * 
     * Returns coordinates, formatted address, and location quality metrics.
     * Validates coordinates are within reasonable range (Connecticut area).
     * 
     * @param string $address Address to geocode
     * @param bool $strict_validation If true, reject coordinates outside Connecticut bounds
     * @return array|false Array with lat, lng, formatted_address, location_type, or false on failure
     * @since 2.4.55
     */
    /**
     * Ask Google what is at a set of coordinates.
     *
     * Point-in-polygon settles the ZIP for parcels we imported, but it returns
     * nothing for a rooftop that falls in a gap between ZCTA polygons - and a
     * condo complex or a boundary edge lands there routinely. Google's
     * structured postal_code is an authority answering the question, which is
     * a different thing from us picking the nearest ZIP and hoping.
     *
     * Results are cached in the same table as forward lookups, keyed "@lat,lng",
     * so re-running a bulk pass costs nothing.
     *
     * @param float $lat Latitude
     * @param float $lng Longitude
     * @return array|false zip/city/street/house_number/formatted_address, or false
     * @since 3.29.0
     */
    public static function reverse_geocode( $lat, $lng ) {
        global $wpdb;

        if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
            return false;
        }

        $cache_table = $wpdb->prefix . 'order_sync_geocodes';
        $key         = sprintf( '@%.6f,%.6f', floatval( $lat ), floatval( $lng ) );

        $cached = $wpdb->get_var( $wpdb->prepare(
            "SELECT formatted_address FROM {$cache_table} WHERE address = %s AND status = 'reverse' LIMIT 1",
            $key
        ) );
        if ( $cached ) {
            $decoded = json_decode( $cached, true );
            if ( is_array( $decoded ) ) {
                return $decoded;
            }
        }

        $api_key = get_option( 'order_sync_google_maps_api_key', '' );
        if ( empty( $api_key ) ) {
            subsales_log( 'ERROR', 'address', 'Google Maps API key not configured' );
            return false;
        }

        $url = 'https://maps.googleapis.com/maps/api/geocode/json?latlng=' . rawurlencode( $lat . ',' . $lng )
             . '&result_type=street_address|premise|subpremise&key=' . $api_key;

        $response = wp_remote_get( $url, array( 'timeout' => 10 ) );
        if ( is_wp_error( $response ) ) {
            subsales_log( 'ERROR', 'address', 'Reverse geocode failed: ' . $response->get_error_message() );
            return false;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $data['results'][0]['address_components'] ) ) {
            return false;
        }

        $out = array(
            'zip'               => '',
            'city'              => '',
            'street'            => '',
            'house_number'      => '',
            'formatted_address' => isset( $data['results'][0]['formatted_address'] ) ? $data['results'][0]['formatted_address'] : '',
        );

        foreach ( $data['results'][0]['address_components'] as $component ) {
            $types = isset( $component['types'] ) ? (array) $component['types'] : array();
            if ( in_array( 'postal_code', $types, true ) ) {
                $out['zip'] = preg_replace( '/[^0-9]/', '', $component['short_name'] );
            } elseif ( in_array( 'locality', $types, true ) ) {
                $out['city'] = $component['long_name'];
            } elseif ( in_array( 'route', $types, true ) ) {
                $out['street'] = $component['long_name'];
            } elseif ( in_array( 'street_number', $types, true ) ) {
                $out['house_number'] = $component['long_name'];
            }
        }

        if ( 5 !== strlen( $out['zip'] ) ) {
            return false;
        }

        $wpdb->insert( $cache_table, array(
            'address_hash'       => hash( 'sha256', $key ),
            'address_normalized' => $key,
            'address'            => $key,
            'lat'                => floatval( $lat ),
            'lng'                => floatval( $lng ),
            'formatted_address'  => wp_json_encode( $out ),
            'location_type'      => 'REVERSE',
            'status'             => 'reverse',
            'created_at'         => current_time( 'mysql' ),
            'updated_at'         => current_time( 'mysql' ),
        ) );

        return $out;
    }

    public static function geocode_address( $address, $strict_validation = true ) {
        global $wpdb;
        
        // Check cache first
        $cache_table = $wpdb->prefix . 'order_sync_geocodes';
        $address_normalized = strtolower( trim( $address ) );
        
        $cached = $wpdb->get_row( $wpdb->prepare(
            "SELECT lat, lng, formatted_address, location_type FROM {$cache_table} WHERE LOWER(TRIM(address)) = %s LIMIT 1",
            $address_normalized
        ), ARRAY_A );
        
        if ( $cached && ! empty( $cached['lat'] ) && ! empty( $cached['lng'] ) ) {
            return array(
                'lat' => floatval( $cached['lat'] ),
                'lng' => floatval( $cached['lng'] ),
                'formatted_address' => ! empty( $cached['formatted_address'] ) ? $cached['formatted_address'] : null,
                'location_type' => ! empty( $cached['location_type'] ) ? $cached['location_type'] : 'APPROXIMATE'
            );
        }
        
        // Not in cache - geocode via API
        $api_key = get_option( 'order_sync_google_maps_api_key', '' );
        
        if ( empty( $api_key ) ) {
            subsales_log( 'ERROR', 'delivery', 'Google Maps API key not configured' );
            return false;
        }
        
        // Add components=country:US to bias results to United States
        $url = 'https://maps.googleapis.com/maps/api/geocode/json?address=' . urlencode( $address ) . '&components=country:US&key=' . $api_key;
        
        $response = wp_remote_get( $url, array( 'timeout' => 10 ) );
        
        if ( is_wp_error( $response ) ) {
            subsales_log( 'ERROR', 'delivery', 'Geocoding request failed: ' . $response->get_error_message() );
            return false;
        }
        
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );
        
        if ( empty( $data['results'][0]['geometry']['location'] ) ) {
            subsales_log( 'WARNING', 'delivery', 'Geocoding returned no results for address: ' . $address );
            return false;
        }
        
        $result = $data['results'][0];
        $lat = floatval( $result['geometry']['location']['lat'] );
        $lng = floatval( $result['geometry']['location']['lng'] );
        $formatted_address = ! empty( $result['formatted_address'] ) ? $result['formatted_address'] : '';
        $location_type = ! empty( $result['geometry']['location_type'] ) ? $result['geometry']['location_type'] : 'APPROXIMATE';
        
        // Geographic validation: Check if coordinates are within Connecticut bounds
        // CT bounds: roughly 40.95°N to 42.05°N, -73.75°W to -71.78°W
        // Expand slightly to include border areas
        $ct_lat_min = 40.8;
        $ct_lat_max = 42.2;
        $ct_lng_min = -73.9;
        $ct_lng_max = -71.6;
        
        $is_in_ct_area = ( $lat >= $ct_lat_min && $lat <= $ct_lat_max && $lng >= $ct_lng_min && $lng <= $ct_lng_max );
        
        if ( $strict_validation && ! $is_in_ct_area ) {
            subsales_log( 
                'WARNING', 
                'delivery', 
                sprintf( 
                    'Geocoding returned coordinates outside Connecticut area for "%s": lat=%f, lng=%f (formatted: %s)',
                    $address,
                    $lat,
                    $lng,
                    $formatted_address
                )
            );
            return false;
        }
        
        $coords = array(
            'lat' => $lat,
            'lng' => $lng,
            'formatted_address' => $formatted_address,
            'location_type' => $location_type
        );
        
        // Cache the result (check if table has formatted_address column)
        $column_check = $wpdb->get_var(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
             WHERE TABLE_SCHEMA = DATABASE() 
             AND TABLE_NAME = '{$cache_table}' 
             AND COLUMN_NAME = 'formatted_address'"
        );
        
        if ( $column_check ) {
            // New schema with formatted_address
            // address_hash is NOT NULL UNIQUE: without it every insert after
            // the first failed, so nothing was ever cached.
            $wpdb->replace(
                $cache_table,
                array(
                    'address_hash'       => md5( $address_normalized ),
                    'address_normalized' => $address_normalized,
                    'address' => $address,
                    'lat' => $coords['lat'],
                    'lng' => $coords['lng'],
                    'formatted_address' => $formatted_address,
                    'location_type' => $location_type,
                    'created_at' => current_time( 'mysql' )
                ),
                array( '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s' )
            );
        } else {
            // Legacy schema without formatted_address
            $wpdb->insert(
                $cache_table,
                array(
                    'address' => $address,
                    'lat' => $coords['lat'],
                    'lng' => $coords['lng'],
                    'created_at' => current_time( 'mysql' )
                ),
                array( '%s', '%f', '%f', '%s' )
            );
        }
        
        return $coords;
    }
}
