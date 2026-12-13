<?php
/**
 * `scrolyn_resolve`'s fourth argument (N-10a): run by tests/php/run.sh
 * inside the dev site's WordPress. Never shipped (/tests is in .distignore).
 *
 *   - a callback registered for four arguments gets { resolved, media,
 *     container }: the same conflict rule Conflicts::resolve() gives, the
 *     media query the element's own attributes carry (after
 *     `scrolyn_media_query`), and whether it is a Container;
 *   - a callback registered for three arguments still runs as before.
 *
 * @package Scrolyn
 */

use Scrolyn\Elementor\Conflicts;
use Scrolyn\Elementor\Module;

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
function scrolyn_ctx_eq( $actual, $expected, string $what ): void {
	++$GLOBALS['scrolyn_ran'];

	$a = wp_json_encode( $actual );
	$e = wp_json_encode( $expected );

	if ( $a !== $e ) {
		++$GLOBALS['scrolyn_failed'];
		echo "  FAIL  $what: expected $e, got $a\n";
	}
}

/**
 * Render one element's attributes, as Elementor would before it prints it.
 *
 * @param array<string, mixed> $settings Display settings.
 * @param string               $name     The element's name.
 * @return array<string, string> What it wrote on its wrapper.
 */
function scrolyn_ctx_render( array $settings, string $name = 'heading' ): array {
	$element = new class( $settings, $name ) {
		/** @var array<string, string> */
		public array $written = array();

		/**
		 * @param array<string, mixed> $settings Display settings.
		 * @param string               $name     Name.
		 */
		public function __construct( private array $settings, private string $name ) {}

		/** Settings. */
		public function get_settings_for_display(): array {
			return $this->settings;
		}

		/** Name. */
		public function get_name(): string {
			return $this->name;
		}

		/**
		 * Record a render attribute.
		 *
		 * @param string $key   Element key.
		 * @param string $name  Attribute.
		 * @param string $value Value.
		 */
		public function add_render_attribute( $key, $name, $value ): void {
			$this->written[ $name ] = $value;
		}
	};

	Module::apply_attributes( $element );

	return $element->written;
}

$scrolyn_seen = array();
$scrolyn_four = static function ( array $attrs, array $settings, $element, array $context ) use ( &$scrolyn_seen ): array {
	$scrolyn_seen[] = $context;
	return $attrs;
};
$scrolyn_three = static function ( array $attrs, array $settings, $element ): array {
	$attrs['data-scrolyn-probe-three'] = 'yes';
	return $attrs;
};

add_filter( 'scrolyn_resolve', $scrolyn_four, 10, 4 );
add_filter( 'scrolyn_resolve', $scrolyn_three, 10, 3 );

// An Entrance that a pin partly holds, off on mobile.
$scrolyn_settings = array(
	'scrolyn_type'       => 'reveal',
	'scrolyn_effect'     => 'fade-up',
	'scrolyn_sticky'     => 'yes',
	'scrolyn_mobile_off' => 'yes',
);

$scrolyn_written = scrolyn_ctx_render( $scrolyn_settings );
$scrolyn_context = $scrolyn_seen[0] ?? array();

scrolyn_ctx_eq( array_keys( $scrolyn_context ), array( 'resolved', 'media', 'container' ), 'the fourth argument has resolved, media and container' );
scrolyn_ctx_eq( $scrolyn_context['resolved'] ?? null, ( new Conflicts() )->resolve( $scrolyn_settings, false ), 'resolved is the conflict rule' );
scrolyn_ctx_eq( $scrolyn_context['resolved']['skip']['entrance'] ?? null, array( 'y' ), 'the pin takes the entrance’s rise (y), which the extension can see' );
scrolyn_ctx_eq( '' !== ( $scrolyn_context['media'] ?? '' ) && str_contains( $scrolyn_written['data-scrolyn-motion'] ?? '', "media: '" . $scrolyn_context['media'] . "'" ), true, 'media is the query the element’s own attribute carries' );
scrolyn_ctx_eq( $scrolyn_context['container'] ?? null, false, 'a widget is not a Container' );
scrolyn_ctx_eq( $scrolyn_written['data-scrolyn-probe-three'] ?? null, 'yes', 'a three-argument callback still runs' );

// The media query after `scrolyn_media_query`, and a Container.
$scrolyn_query = static fn(): string => '(min-width: 1200px)';
add_filter( 'scrolyn_media_query', $scrolyn_query );
$scrolyn_seen = array();
scrolyn_ctx_render( array( 'scrolyn_type' => 'reveal' ), 'container' );
remove_filter( 'scrolyn_media_query', $scrolyn_query );

scrolyn_ctx_eq( $scrolyn_seen[0]['media'] ?? null, '(min-width: 1200px)', 'media follows scrolyn_media_query' );
scrolyn_ctx_eq( $scrolyn_seen[0]['container'] ?? null, true, 'a Container says so' );

// No motion at all: still called, with an empty query.
$scrolyn_seen = array();
scrolyn_ctx_render( array() );
scrolyn_ctx_eq( array( $scrolyn_seen[0]['media'] ?? null, $scrolyn_seen[0]['resolved']['pin'] ?? null ), array( '', '' ), 'an element without motion: no query, no pin' );

remove_filter( 'scrolyn_resolve', $scrolyn_four, 10 );
remove_filter( 'scrolyn_resolve', $scrolyn_three, 10 );

printf( "Resolve context: %d checks, %d failed\n", (int) $GLOBALS['scrolyn_ran'], (int) $GLOBALS['scrolyn_failed'] );

if ( $GLOBALS['scrolyn_failed'] > 0 ) {
	exit( 1 );
}
