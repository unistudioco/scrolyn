<?php
/**
 * Support\Translations finds the JSON files WordPress.org language packs and
 * `wp i18n make-json` write: `<text domain>-<locale>-<md5 of source>.json` in
 * wp-content/languages/plugins. Run by tests/php/run.sh inside the dev site's
 * WordPress. Never shipped (/tests is in .distignore).
 *
 * An earlier rename once made this look for the handle prefix instead of the
 * text domain, so every JS string stayed in English on translated sites while
 * PHP strings translated. Since Scrolyn the two are the same word, `scrolyn`.
 *
 * @package Scrolyn
 */

use Scrolyn\Support\Translations;

defined( 'ABSPATH' ) || exit;

$GLOBALS['scrolyn_failed'] = 0;
$GLOBALS['scrolyn_ran']    = 0;

/**
 * Check a condition.
 *
 * @param bool   $ok   Whether it holds.
 * @param string $what What it is.
 */
function scrolyn_tr_ok( bool $ok, string $what ): void {
	++$GLOBALS['scrolyn_ran'];
	if ( ! $ok ) {
		++$GLOBALS['scrolyn_failed'];
		echo "  FAIL  $what\n";
	}
}

$scrolyn_locale = 'xx_XX';
$scrolyn_source = 'assets/src/js/editor/panel.js';
$scrolyn_dir    = WP_LANG_DIR . '/plugins';
$scrolyn_file   = $scrolyn_dir . '/scrolyn-' . $scrolyn_locale . '-' . md5( $scrolyn_source ) . '.json';
$scrolyn_made   = ! is_dir( $scrolyn_dir ) && wp_mkdir_p( $scrolyn_dir );

$scrolyn_json = array(
	'domain'      => 'messages',
	'locale_data' => array(
		'messages' => array(
			''        => array( 'domain' => 'messages', 'lang' => $scrolyn_locale ),
			'Timeline' => array( 'Zeitleiste-test' ),
		),
	),
);

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture in the dev site only.
file_put_contents( $scrolyn_file, wp_json_encode( $scrolyn_json ) );

$scrolyn_merged = Translations::merge( array( $scrolyn_source ), $scrolyn_locale );
scrolyn_tr_ok( false !== $scrolyn_merged, 'a language-pack file named after the text domain is found' );
scrolyn_tr_ok( is_string( $scrolyn_merged ) && str_contains( $scrolyn_merged, 'Zeitleiste-test' ), 'its strings are in the merged translations' );

wp_delete_file( $scrolyn_file );


if ( $scrolyn_made ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- remove the folder this test made.
	rmdir( $scrolyn_dir );
}

printf( "Translations: %d checks, %d failed\n", (int) $GLOBALS['scrolyn_ran'], (int) $GLOBALS['scrolyn_failed'] );

if ( $GLOBALS['scrolyn_failed'] > 0 ) {
	exit( 1 );
}
