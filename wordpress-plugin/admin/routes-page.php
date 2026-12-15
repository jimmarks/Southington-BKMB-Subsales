<?php
/**
 * Sales Maps (prototype) - big-screen admin tool.
 *
 * @package Subsales_Management
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$v    = SUBSALES_VERSION . '-' . filemtime( SUBSALES_PLUGIN_PATH . 'pwa-routes/admin.js' );
$base = SUBSALES_PLUGIN_URL . 'pwa-routes/';
?>
<link rel="stylesheet" href="<?php echo esc_url( $base . 'vendor/leaflet/leaflet.css' ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $base . 'routes.css?v=' . $v ); ?>">
<div class="wrap ssr-wrap">
	<div class="ssr-head">
		<h1>Sales Maps <span class="ssr-proto">Prototype — not released</span></h1>
		<div class="ssr-head-controls">
			<label>Plan <select id="ssr-plan"></select></label>
			<button type="button" class="button" id="ssr-new">New plan…</button>
		</div>
	</div>
	<div class="ssr-body">
		<div id="ssr-map" class="ssr-map" aria-label="Map of Southington"></div>
		<div class="ssr-col">
		<form class="ssr-search" id="ssr-search" role="search">
			<label for="ssr-street" class="screen-reader-text">Find a street</label>
			<input type="search" id="ssr-street" list="ssr-streets" placeholder="Find a street…" autocomplete="off">
			<datalist id="ssr-streets"></datalist>
			<button type="submit" class="button">Find</button>
			<select id="ssr-past" aria-label="Show houses that bought in a season" title="Show every house that bought in that season, as a dot">
				<option value="">Past sales: off</option>
				<?php global $wpdb; foreach ( $wpdb->get_results( "SELECT id, label FROM {$wpdb->prefix}ss_seasons ORDER BY id DESC", ARRAY_A ) as $sea ) : ?>
					<option value="<?php echo esc_attr( $sea['id'] ); ?>">Sales <?php echo esc_html( $sea['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</form>
		<aside class="ssr-side">
			<nav class="ssr-tabs" role="tablist">
				<button type="button" data-tab="overview" class="on">Overview</button>
				<button type="button" data-tab="maps">Maps</button>
				<button type="button" data-tab="nosale">No-sale <span id="ssr-queue" class="ssr-count" hidden></span></button>
				<button type="button" data-tab="handout">Hand out</button>
			</nav>
			<section class="ssr-pane" data-pane="overview"></section>
			<section class="ssr-pane" data-pane="maps" hidden></section>
			<section class="ssr-pane" data-pane="nosale" hidden></section>
			<section class="ssr-pane" data-pane="handout" hidden></section>
			<section class="ssr-pane ssr-detail" id="ssr-detail" hidden></section>
		</aside>
		</div>
	</div>
	<p class="ssr-credit">Road data © OpenStreetMap contributors (ODbL). Houses: town parcel addresses.</p>
</div>
<script>
window.SSR = <?php echo wp_json_encode( array(
	'api'     => esc_url_raw( rest_url( 'order-manager/v1/routes/' ) ),
	'nonce'   => wp_create_nonce( 'wp_rest' ),
	'driver'  => home_url( '/driver-map/' ),
	'enabled' => Subsales_Routes::enabled(),
) ); ?>;
</script>
<script src="<?php echo esc_url( $base . 'vendor/leaflet/leaflet.js' ); ?>"></script>
<script src="<?php echo esc_url( $base . 'vendor/qrcode.js' ); ?>"></script>
<script src="<?php echo esc_url( $base . 'admin.js?v=' . $v ); ?>"></script>
