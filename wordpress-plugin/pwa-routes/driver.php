<?php
/**
 * Driver's map (prototype). Served at /driver-map/ by Subsales_Routes.
 * ?sheet=1 renders the black-and-white printable sheet for the same team-day.
 *
 * @package Subsales_Management
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$base  = SUBSALES_PLUGIN_URL . 'pwa-routes/';
$v     = SUBSALES_VERSION . '-' . filemtime( SUBSALES_PLUGIN_PATH . 'pwa-routes/driver.js' );
$sheet = ! empty( $_GET['sheet'] );
header( 'X-Robots-Tag: noindex, nofollow' );
// OpenStreetMap refuses map tiles to browsers that send no Referer ("Access
// blocked"), so send our origin - never the path, and the preview token
// lives in the #hash, which is never sent at all.
header( 'Referrer-Policy: strict-origin-when-cross-origin' );
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0f2a4a">
<title><?php echo $sheet ? 'Sales map sheet' : 'BKMB Driver Map'; ?></title>
<link rel="stylesheet" href="<?php echo esc_url( $base . 'vendor/leaflet/leaflet.css' ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $base . 'driver.css?v=' . $v ); ?>">
</head>
<body class="<?php echo $sheet ? 'sheet' : 'drv'; ?>">
<div id="app" aria-live="polite"></div>
<script>
window.SSD = <?php echo wp_json_encode( array(
	'api'   => esc_url_raw( rest_url( 'order-manager/v1/routes/driver/' ) ),
	'sheet' => $sheet,
	'proto' => ! Subsales_Routes::enabled(),
) ); ?>;
</script>
<script src="<?php echo esc_url( $base . 'vendor/leaflet/leaflet.js' ); ?>"></script>
<script src="<?php echo esc_url( $base . 'driver.js?v=' . $v ); ?>"></script>
</body>
</html>
