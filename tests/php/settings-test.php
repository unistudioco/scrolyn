<?php
/**
 * Settings tests (Settings schema and cleaning, Rest\SettingsController,
 * SiteMotion reading the saved values): run by tests/php/run.sh inside the dev
 * site's WordPress. Never shipped (/tests is in .distignore).
 *
 *   - schema(): every default, every type, the Pro filter cannot break it;
 *   - clean(): clamps, bad types, explicit booleans, unknown keys;
 *   - the route: 401 signed out, 403 for a subscriber, 200 for an admin, bad
 *     values are a 400 that stores nothing, unknown keys are ignored;
 *   - save then get, on -> off -> on for every boolean;
 *   - SiteMotion sees what was saved;
 *   - the admin kit: where it is registered, what enqueue_styles() enqueues.
 *
 * @package Scrolyn
 */

use Scrolyn\Settings;
use Scrolyn\Site\SiteMotion;

defined( 'ABSPATH' ) || exit;

$GLOBALS['scrolyn_failed'] = 0;
$GLOBALS['scrolyn_ran']    = 0;

/**
 * Check two values are the same (as JSON).
 *
 * @param mixed  $actual   Got.
 * @param mixed  $expected Wanted.
 * @param string $what     What it is.
 */
function scrolyn_set_eq( $actual, $expected, string $what ): void {
	++$GLOBALS['scrolyn_ran'];

	$a = wp_json_encode( $actual );
	$e = wp_json_encode( $expected );

	if ( $a !== $e ) {
		++$GLOBALS['scrolyn_failed'];
		echo "  FAIL  $what: expected $e, got $a\n";
	}
}

/**
 * Send a request to the settings route as the current user.
 *
 * @param string               $method GET, POST or PUT.
 * @param array<string, mixed> $body   JSON body.
 * @return WP_REST_Response
 */
function scrolyn_set_request( string $method, array $body = array() ): WP_REST_Response {
	rest_get_server(); // Fires rest_api_init.

	$request = new WP_REST_Request( $method, '/scrolyn/v1/settings' );

	if ( $body ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
	}

	return scrolyn_set_response( rest_do_request( $request ) );
}

/**
 * An error response is still a response.
 *
 * @param WP_REST_Response|WP_Error $response What rest_do_request returned.
 * @return WP_REST_Response
 */
function scrolyn_set_response( $response ): WP_REST_Response {
	return $response instanceof WP_REST_Response ? $response : rest_ensure_response( $response );
}

$original_option = get_option( Settings::OPTION, null );
$original_user   = get_current_user_id();
delete_option( Settings::OPTION );

$admin_id = wp_insert_user(
	array(
		'user_login' => 'scrolyn_settings_admin',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'scrolyn-settings-admin@example.invalid',
		'role'       => 'administrator',
	)
);
$sub_id   = wp_insert_user(
	array(
		'user_login' => 'scrolyn_settings_sub',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'scrolyn-settings-sub@example.invalid',
		'role'       => 'subscriber',
	)
);

// Schema and defaults.
scrolyn_set_eq(
	Settings::defaults(),
	array(
		'delete_data'           => false,
		'smooth_scroll'         => false,
		'smooth_scroll_speed'   => 5,
		'smooth_anchors'        => false,
		'smooth_anchors_offset' => '',
	),
	'defaults: smooth anchors off (D-34), speed 5, offset unset, nothing deleted'
);
scrolyn_set_eq( Settings::all(), Settings::defaults(), 'nothing saved: all() is the defaults' );
scrolyn_set_eq( Settings::get( 'nope' ), null, 'get(): an unknown key is null' );

// The Pro filter adds rows and cannot break free ones.
add_filter(
	'scrolyn_settings_schema',
	static function ( $schema ) {
		$schema['pro_cursor']          = array(
			'type'    => 'bool',
			'default' => true,
		);
		$schema['pro_broken']          = array( 'type' => 'bool' );
		$schema['pro_weird']           = array(
			'type'    => 'text',
			'default' => '',
		);
		$schema['smooth_scroll']       = array(
			'type'    => 'int',
			'min'     => 0,
			'max'     => 1,
			'default' => 0,
		);
		$schema['smooth_scroll_speed'] = array(
			'type'    => 'int',
			'min'     => 1,
			'max'     => 6,
			'default' => 5,
		);
		return $schema;
	}
);
$keys = array_keys( Settings::schema() );
scrolyn_set_eq( in_array( 'pro_cursor', $keys, true ), true, 'filter: a valid Pro row is added' );
scrolyn_set_eq( in_array( 'pro_broken', $keys, true ) || in_array( 'pro_weird', $keys, true ), false, 'filter: rows without a default or with an unknown type are left out' );
scrolyn_set_eq( Settings::schema()['smooth_scroll']['type'], 'bool', 'filter: a free setting keeps its type' );
scrolyn_set_eq( Settings::clean( 'smooth_scroll_speed', 10 ), 6, 'filter: a free row may narrow its limits' );
remove_all_filters( 'scrolyn_settings_schema' );

// Cleaning.
scrolyn_set_eq( Settings::clean( 'smooth_scroll_speed', 99 ), 10, 'speed above range clamps to 10' );
scrolyn_set_eq( Settings::clean( 'smooth_scroll_speed', -4 ), 1, 'speed below range clamps to 1' );
scrolyn_set_eq( Settings::clean( 'smooth_scroll_speed', '7' ), 7, 'speed from a numeric string' );
scrolyn_set_eq( Settings::clean( 'smooth_scroll_speed', 3.9 ), 3, 'speed from a float truncates' );
scrolyn_set_eq( is_wp_error( Settings::clean( 'smooth_scroll_speed', 'fast' ) ), true, 'speed: text is an error' );
scrolyn_set_eq( is_wp_error( Settings::clean( 'smooth_scroll_speed', true ) ), true, 'speed: a boolean is an error' );
scrolyn_set_eq( is_wp_error( Settings::clean( 'smooth_scroll_speed', array( 1 ) ) ), true, 'speed: an array is an error' );
scrolyn_set_eq( Settings::clean( 'smooth_anchors_offset', '' ), '', 'offset: "" means measure the header' );
scrolyn_set_eq( Settings::clean( 'smooth_anchors_offset', null ), '', 'offset: null means measure the header' );
scrolyn_set_eq( Settings::clean( 'smooth_anchors_offset', 9000 ), 400, 'offset above range clamps to 400' );
scrolyn_set_eq( Settings::clean( 'smooth_anchors_offset', -5 ), 0, 'offset below range clamps to 0' );
scrolyn_set_eq( Settings::clean( 'smooth_anchors_offset', '80' ), 80, 'offset from a numeric string' );
scrolyn_set_eq( is_wp_error( Settings::clean( 'smooth_anchors_offset', 'high' ) ), true, 'offset: text is an error' );

foreach ( array( 'smooth_scroll', 'smooth_anchors', 'delete_data' ) as $key ) {
	scrolyn_set_eq( array( Settings::clean( $key, true ), Settings::clean( $key, false ) ), array( true, false ), "$key: true and false" );
	scrolyn_set_eq( array( Settings::clean( $key, 1 ), Settings::clean( $key, 0 ), Settings::clean( $key, '1' ), Settings::clean( $key, '0' ) ), array( true, false, true, false ), "$key: 1 and 0" );
	scrolyn_set_eq( array( Settings::clean( $key, 'true' ), Settings::clean( $key, 'false' ) ), array( true, false ), "$key: 'true' and 'false'" );
	scrolyn_set_eq( is_wp_error( Settings::clean( $key, '' ) ) && is_wp_error( Settings::clean( $key, null ) ) && is_wp_error( Settings::clean( $key, 'maybe' ) ) && is_wp_error( Settings::clean( $key, 2 ) ), true, "$key: nothing is guessed (empty, null, text, 2 are errors)" );
}

scrolyn_set_eq( is_wp_error( Settings::clean( 'nope', 1 ) ), true, 'clean(): an unknown key is an error' );

// Stored junk falls back to the default.
update_option(
	Settings::OPTION,
	array(
		'smooth_scroll'       => 'banana',
		'smooth_scroll_speed' => 'x',
		'unknown'             => 1,
	)
);
scrolyn_set_eq( Settings::all(), Settings::defaults(), 'invalid stored values and unknown keys: all() is the defaults' );
delete_option( Settings::OPTION );

// The route.
wp_set_current_user( 0 );
scrolyn_set_eq( scrolyn_set_request( 'GET' )->get_status(), 401, 'GET signed out: 401' );
scrolyn_set_eq( scrolyn_set_request( 'POST', array( 'smooth_scroll' => true ) )->get_status(), 401, 'POST signed out: 401' );

wp_set_current_user( $sub_id );
scrolyn_set_eq( scrolyn_set_request( 'GET' )->get_status(), 403, 'GET subscriber: 403' );
scrolyn_set_eq( scrolyn_set_request( 'POST', array( 'smooth_scroll' => true ) )->get_status(), 403, 'POST subscriber: 403' );
scrolyn_set_eq( get_option( Settings::OPTION, null ), null, 'subscriber: nothing stored' );

wp_set_current_user( $admin_id );
$response = scrolyn_set_request( 'GET' );
scrolyn_set_eq( $response->get_status(), 200, 'GET admin: 200' );
scrolyn_set_eq( $response->get_data(), Settings::defaults(), 'GET admin: the defaults' );

// A bad value is a 400 and stores nothing, even next to good ones.
$response = scrolyn_set_request(
	'POST',
	array(
		'smooth_scroll'       => true,
		'smooth_scroll_speed' => 'fast',
	)
);
scrolyn_set_eq( $response->get_status(), 400, 'POST bad number: 400' );
scrolyn_set_eq( get_option( Settings::OPTION, null ), null, 'POST bad number: nothing stored' );
scrolyn_set_eq( scrolyn_set_request( 'POST', array( 'smooth_scroll' => 'maybe' ) )->get_status(), 400, 'POST bad boolean: 400' );
scrolyn_set_eq( scrolyn_set_request( 'POST', array( 'smooth_scroll' => '' ) )->get_status(), 400, 'POST empty boolean: 400 (never read as off)' );
scrolyn_set_eq( scrolyn_set_request( 'POST' )->get_status(), 400, 'POST with nothing: 400' );
scrolyn_set_eq( scrolyn_set_request( 'POST', array( 'unknown' => 1 ) )->get_status(), 400, 'POST with only unknown keys: 400, ignored' );

// Clamps and unknown keys over the route; PUT works like POST.
$response = scrolyn_set_request(
	'PUT',
	array(
		'smooth_scroll_speed'   => 99,
		'smooth_anchors_offset' => 5000,
		'unknown'               => 'x',
	)
);
scrolyn_set_eq( $response->get_status(), 200, 'PUT admin: 200' );
scrolyn_set_eq( array( $response->get_data()['smooth_scroll_speed'], $response->get_data()['smooth_anchors_offset'] ), array( 10, 400 ), 'PUT: values clamped' );
scrolyn_set_eq( array_key_exists( 'unknown', $response->get_data() ), false, 'PUT: unknown key not returned' );
scrolyn_set_eq( array_key_exists( 'unknown', (array) get_option( Settings::OPTION, array() ) ), false, 'PUT: unknown key not stored' );
scrolyn_set_eq( scrolyn_set_request( 'POST', array( 'smooth_anchors_offset' => '' ) )->get_data()['smooth_anchors_offset'], '', 'POST "" clears the offset' );

// Keys not sent keep their value.
scrolyn_set_request( 'POST', array( 'smooth_scroll' => true ) );
scrolyn_set_request( 'POST', array( 'smooth_anchors' => true ) );
scrolyn_set_eq( array( Settings::get( 'smooth_scroll' ), Settings::get( 'smooth_anchors' ), Settings::get( 'smooth_scroll_speed' ) ), array( true, true, 10 ), 'a partial save leaves the other settings alone' );

// On -> off -> on for every boolean, save then get.
foreach ( array( 'smooth_scroll', 'smooth_anchors', 'delete_data' ) as $key ) {
	foreach ( array( true, false, true ) as $state ) {
		$saved = scrolyn_set_request( 'POST', array( $key => $state ) );
		$got   = scrolyn_set_request( 'GET' );
		scrolyn_set_eq( array( $saved->get_data()[ $key ], $got->get_data()[ $key ], Settings::get( $key ), ( (array) get_option( Settings::OPTION ) )[ $key ] ), array( $state, $state, $state, $state ), "$key round trip " . ( $state ? 'on' : 'off' ) );
	}
}

// The full object, as the screen sends it.
$full     = array(
	'delete_data'           => false,
	'smooth_scroll'         => false,
	'smooth_scroll_speed'   => 3,
	'smooth_anchors'        => false,
	'smooth_anchors_offset' => 72,
);
$response = scrolyn_set_request( 'POST', $full );
scrolyn_set_eq( $response->get_data(), $full, 'the full object saves and comes back as sent' );

// The save hook.
$seen = null;
add_action(
	'scrolyn_settings_saved',
	static function ( $after, $before ) use ( &$seen ) {
		$seen = array( $after['smooth_scroll'], $before['smooth_scroll'] );
	},
	10,
	2
);
scrolyn_set_request( 'POST', array( 'smooth_scroll' => true ) );
scrolyn_set_eq( $seen, array( true, false ), 'scrolyn_settings_saved: after and before' );
remove_all_actions( 'scrolyn_settings_saved' );

// SiteMotion sees the saved values.
scrolyn_set_request( 'POST', $full );
$config = SiteMotion::config( array() );
scrolyn_set_eq( array( $config['smoothScroll'], $config['smoothScrollLerp'], array_key_exists( 'anchors', $config ) ), array( false, '0.06', false ), 'SiteMotion: smooth scroll off, speed 3 = lerp 0.06, anchors off' );

scrolyn_set_request(
	'POST',
	array(
		'smooth_scroll'         => true,
		'smooth_scroll_speed'   => 10,
		'smooth_anchors'        => true,
		'smooth_anchors_offset' => 72,
	)
);
$config = SiteMotion::config( array() );
scrolyn_set_eq( array( $config['smoothScroll'], $config['smoothScrollLerp'], $config['anchors'] ), array( true, '0.2', array( 'enabled' => true, 'offset' => 72 ) ), 'SiteMotion: smooth scroll on, speed 10 = lerp 0.2, anchors at 72' );

scrolyn_set_request( 'POST', array( 'smooth_anchors_offset' => '' ) );
scrolyn_set_eq( SiteMotion::config( array() )['anchors'], array( 'enabled' => true, 'offset' => null ), 'SiteMotion: no offset measures the header' );

// The screen's boot data and body class.
$boot = \Scrolyn\Admin\SettingsPage::boot_data();
scrolyn_set_eq( array( $boot['settings'] === Settings::all(), $boot['defaults'] === Settings::defaults(), str_ends_with( $boot['restUrl'], 'scrolyn/v1/' ), '' !== $boot['nonce'] ), array( true, true, true, true ), 'boot data: settings, defaults, route, nonce' );
scrolyn_set_eq( \Scrolyn\Admin\SettingsPage::body_class( 'x' ), 'x', 'body class: unchanged off the screen' );

// The admin kit (N-06): Scrolyn Pro's pages under the Scrolyn menu build on it.
$kit_handle = \Scrolyn\Admin\SettingsPage::KIT;
scrolyn_set_eq( $kit_handle, 'scrolyn-admin-kit', 'kit: the handle Pro depends on' );
$kit_registered = static fn(): bool => wp_script_is( $kit_handle, 'registered' );
$kit_reset      = static function () use ( $kit_handle ): void {
	wp_dequeue_style( $kit_handle );
	wp_deregister_style( $kit_handle );
	wp_dequeue_script( $kit_handle );
	wp_deregister_script( $kit_handle );
	wp_dequeue_script( 'scrolyn-admin' );
	wp_deregister_script( 'scrolyn-admin' );
};
$hooks_before  = $GLOBALS['admin_page_hooks'] ?? null;
$page_hook_ref = new ReflectionProperty( \Scrolyn\Admin\SettingsPage::class, 'hook' );
$hook_before   = $page_hook_ref->getValue();
$kit_reset();

// The menu's own hook-suffix prefix is read from WordPress (it follows the menu title).
$GLOBALS['admin_page_hooks']['scrolyn'] = 'scrolyn';
$page_hook_ref->setValue( null, 'toplevel_page_scrolyn' );
foreach ( array( 'toplevel_page_scrolyn', 'scrolyn_page_scrolyn-pro-licence' ) as $suffix ) {
	\Scrolyn\Admin\SettingsPage::register_kit_for_menu( $suffix );
	scrolyn_set_eq( $kit_registered(), true, "kit: registered on $suffix" );
	$kit_reset();
}
foreach ( array( 'index.php', 'plugins.php', 'toplevel_page_novawork', 'scrolyn-extra_page_x', 'edit.php' ) as $suffix ) {
	\Scrolyn\Admin\SettingsPage::register_kit_for_menu( $suffix );
	scrolyn_set_eq( $kit_registered(), false, "kit: not registered on $suffix" );
}
$GLOBALS['admin_page_hooks']['scrolyn'] = 'renamed';
\Scrolyn\Admin\SettingsPage::register_kit_for_menu( 'renamed_page_scrolyn-pro-licence' );
scrolyn_set_eq( $kit_registered(), true, 'kit: registered under a renamed menu title' );
$kit_reset();
\Scrolyn\Admin\SettingsPage::register_kit_for_menu( 'scrolyn_page_scrolyn-pro-licence' );
scrolyn_set_eq( $kit_registered(), false, 'kit: the old title no longer matches a renamed menu' );
$GLOBALS['admin_page_hooks']['scrolyn'] = 'scrolyn';

// What is registered: the kit's own bundle, WordPress's i18n only, an ES module.
\Scrolyn\Admin\SettingsPage::register_kit_for_menu( 'scrolyn_page_x' );
$kit_script = wp_scripts()->registered[ $kit_handle ] ?? null;
scrolyn_set_eq( array( $kit_script ? $kit_script->deps : null, $kit_script && str_contains( (string) $kit_script->src, '/admin-kit' ) ), array( array( 'wp-i18n' ), true ), 'kit: its own bundle, depending on wp-i18n only' );
scrolyn_set_eq( str_contains( (string) apply_filters( 'script_loader_tag', '<script src="x.js"></script>', $kit_handle, 'x.js' ), 'type="module"' ), true, 'kit: loaded as a module' );
scrolyn_set_eq( array( wp_script_is( $kit_handle, 'enqueued' ), wp_style_is( $kit_handle, 'enqueued' ) ), array( false, false ), 'kit: registered, not enqueued' );
$kit_reset();

// enqueue_styles(): the settings screen's look on another screen, from any screen.
scrolyn_set_eq( \Scrolyn\Admin\SettingsPage::body_class( 'x' ), 'x', 'enqueue_styles(): no body class before it is called' );
\Scrolyn\Admin\SettingsPage::enqueue_styles();
scrolyn_set_eq( array( wp_style_is( $kit_handle, 'enqueued' ), $kit_registered(), wp_script_is( $kit_handle, 'enqueued' ) ), array( true, true, false ), 'enqueue_styles(): the kit stylesheet is enqueued, the script only registered' );
$kit_style = wp_styles()->registered[ $kit_handle ] ?? null;
scrolyn_set_eq( $kit_style && str_ends_with( (string) $kit_style->src, '.css' ), true, 'enqueue_styles(): the stylesheet is the built one' );
scrolyn_set_eq( \Scrolyn\Admin\SettingsPage::body_class( 'x' ), 'x scrolyn-admin', 'enqueue_styles(): the scrolyn-admin body class follows' );
$kit_reset();

// The settings screen is built on the kit: its script depends on it.
\Scrolyn\Admin\SettingsPage::enqueue( 'toplevel_page_scrolyn' );
$admin_script = wp_scripts()->registered['scrolyn-admin'] ?? null;
scrolyn_set_eq( $admin_script ? $admin_script->deps : null, array( 'wp-i18n', $kit_handle ), 'settings screen: its script depends on the kit' );
scrolyn_set_eq( array( wp_script_is( 'scrolyn-admin', 'enqueued' ), wp_style_is( $kit_handle, 'enqueued' ) ), array( true, true ), 'settings screen: script and the kit stylesheet enqueued' );
$kit_reset();

// Put back what the checks moved.
$page_hook_ref->setValue( null, $hook_before );
( new ReflectionProperty( \Scrolyn\Admin\SettingsPage::class, 'styled' ) )->setValue( null, false );
if ( null === $hooks_before ) {
	unset( $GLOBALS['admin_page_hooks'] );
} else {
	$GLOBALS['admin_page_hooks'] = $hooks_before;
}

// Clean up.
wp_set_current_user( $original_user );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $admin_id );
wp_delete_user( $sub_id );

if ( null === $original_option ) {
	delete_option( Settings::OPTION );
} else {
	update_option( Settings::OPTION, $original_option );
}

echo "Settings: {$GLOBALS['scrolyn_ran']} checks, {$GLOBALS['scrolyn_failed']} failed\n";

if ( $GLOBALS['scrolyn_failed'] > 0 ) {
	exit( 1 );
}
