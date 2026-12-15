<?php
/**
 * Sales History - every house that bought, season by season, on one map.
 *
 * @package Subsales_Management
 */
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}
global $wpdb;
$base    = SUBSALES_PLUGIN_URL . 'pwa-routes/';
$v       = SUBSALES_VERSION . '-' . filemtime( SUBSALES_PLUGIN_PATH . 'pwa-routes/history.js' );
$seasons = $wpdb->get_results(
	"SELECT s.id, s.label, COUNT(o.id) orders FROM {$wpdb->prefix}ss_seasons s
	   LEFT JOIN {$wpdb->prefix}ss_orders o ON o.season_id = s.id AND o.deleted = 0
	  GROUP BY s.id ORDER BY s.id DESC",
	ARRAY_A
);
?>
<link rel="stylesheet" href="<?php echo esc_url( $base . 'vendor/leaflet/leaflet.css' ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $base . 'routes.css?v=' . $v ); ?>">
<div class="wrap ssr-wrap">
	<div class="ssr-head"><h1>Sales History</h1></div>
	<div class="ssr-body">
		<div id="ssh-map" class="ssr-map" aria-label="Map of houses that bought"></div>
		<aside class="ssr-side"><section class="ssr-pane">
			<p class="ssr-muted">Every house that bought, placed from the address on the order. Tick seasons to compare them.</p>
			<ul class="ssh-seasons" id="ssh-seasons"></ul>
			<label class="ssr-chk"><input type="checkbox" id="ssh-repeat"> Only houses that bought in more than one ticked season</label>
			<div id="ssh-stats" class="ssr-muted"></div>
			<p class="ssr-muted">No names or addresses are shown here - just where buyers are.</p>
		</section></aside>
	</div>
</div>
<script>
window.SSH = <?php echo wp_json_encode( array(
	'api'     => esc_url_raw( rest_url( 'order-manager/v1/routes/past-sales' ) ),
	'nonce'   => wp_create_nonce( 'wp_rest' ),
	'seasons' => array_map( function( $s ) { return array( 'id' => intval( $s['id'] ), 'label' => $s['label'], 'orders' => intval( $s['orders'] ) ); }, $seasons ),
) ); ?>;
</script>
<script src="<?php echo esc_url( $base . 'vendor/leaflet/leaflet.js' ); ?>"></script>
<script src="<?php echo esc_url( $base . 'history.js?v=' . $v ); ?>"></script>
