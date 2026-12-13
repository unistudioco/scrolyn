<?php
/**
 * Effect values filter tests (Elementor\Conflicts, `scrolyn_effect_values`):
 * run by tests/php/run.sh inside the dev site's WordPress. Never shipped
 * (/tests is in .distignore).
 *
 *   - with no filter, the Entrance's and Hover/Click's values are the preset's;
 *   - a probe filter's value reaches the attribute the page writes (the
 *     Entrance's data-scrolyn-motion, the Hover/Click's data-scrolyn-trigger-anim) and
 *     the conflict rule: a fade that never moved the element now holds x;
 *   - the filter is told which layer asked and the element's settings;
 *   - a result that is not an array, an unknown field, a value of the wrong
 *     kind (an array, text for a number, a number for text) falls back to
 *     the preset's value for that field;
 *   - taking the filter away gives back exactly what was written before.
 *
 * @package Scrolyn
 */

use Scrolyn\Elementor\Conflicts;
use Scrolyn\Elementor\EntranceTab;
use Scrolyn\Elementor\InteractionTab;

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
function scrolyn_values_eq( $actual, $expected, string $what ): void {
	++$GLOBALS['scrolyn_ran'];

	$a = wp_json_encode( $actual );
	$e = wp_json_encode( $expected );

	if ( $a !== $e ) {
		++$GLOBALS['scrolyn_failed'];
		echo "  FAIL  $what: expected $e, got $a\n";
	}
}

/**
 * Everything the page writes for these settings: the Entrance's and the
 * Hover/Click's attributes, and the conflict rule.
 *
 * @param array<string, mixed> $settings Display settings.
 * @return array<string, mixed>
 */
function scrolyn_values_page( array $settings ): array {
	$resolved = ( new Conflicts() )->resolve( $settings, false );

	return array(
		'entrance'    => ( new EntranceTab() )->apply( null, $settings, $resolved, '' ),
		'interaction' => ( new InteractionTab() )->apply( null, $settings, $resolved, '' ),
		'resolved'    => $resolved,
	);
}

$settings = array(
	'scrolyn_type'               => 'reveal',
	'scrolyn_effect'             => 'fade',
	'scrolyn_interaction'        => 'hover',
	'scrolyn_interaction_effect' => 'grow',
	'scrolyn_sticky'             => 'yes',
);

$entrance_preset    = Conflicts::entrance_values( $settings );
$interaction_preset = Conflicts::interaction_values( $settings );
$before             = scrolyn_values_page( $settings );

scrolyn_values_eq( $entrance_preset['opacity'], 0, 'no filter: a fade starts at opacity 0' );
scrolyn_values_eq( $entrance_preset['x'], 0, 'no filter: a fade does not move x' );
scrolyn_values_eq( Conflicts::entrance_props( $settings ), array( 'opacity' ), 'no filter: a fade drives only opacity' );
scrolyn_values_eq( array_keys( $entrance_preset ), array_keys( \Scrolyn\Elementor\Vocabulary::NEUTRAL ), 'the values come as the vocabulary lists its fields' );

// A probe, as Scrolyn Pro's Customize would be: x for the Entrance only.
$seen  = array();
$probe = static function ( $values, $layer, $element_settings ) use ( &$seen ) {
	$seen[] = array( $layer, $element_settings['scrolyn_effect'] ?? null );

	if ( 'entrance' === $layer ) {
		$values['x'] = 123;
	}

	return $values;
};

add_filter( 'scrolyn_effect_values', $probe, 10, 3 );

$with = scrolyn_values_page( $settings );

scrolyn_values_eq( Conflicts::entrance_values( $settings )['x'], 123, 'probe: the Entrance value carries x 123' );
scrolyn_values_eq( Conflicts::entrance_values( $settings )['opacity'], 0, 'probe: the rest of the preset is kept' );
scrolyn_values_eq( Conflicts::interaction_values( $settings ), $interaction_preset, 'probe: the Hover/Click values are the preset, the probe left them alone' );
scrolyn_values_eq( str_contains( $with['entrance']['data-scrolyn-motion'] ?? '', 'x:' ), false, 'probe, with a pin: the pin takes x, so data-scrolyn-motion has none' );
scrolyn_values_eq( str_contains( $before['entrance']['data-scrolyn-motion'] ?? '', 'x:' ), false, 'before the probe: no x in data-scrolyn-motion' );
scrolyn_values_eq( Conflicts::entrance_props( $settings ), array( 'opacity', 'x' ), 'probe: the fade now drives x as well' );
scrolyn_values_eq( $with['resolved']['skip']['entrance'] ?? null, array( 'x' ), 'probe: the rule sees x as moved, so a pin takes it from the Entrance' );
scrolyn_values_eq( $before['resolved']['skip']['entrance'] ?? null, null, 'before the probe: the pin took nothing from a fade' );
scrolyn_values_eq( in_array( array( 'entrance', 'fade' ), $seen, true ), true, 'probe: told the Entrance layer and the element settings' );
scrolyn_values_eq( in_array( array( 'interaction', 'fade' ), $seen, true ), true, 'probe: asked for the Hover/Click layer too' );

// Without the pin, the attribute itself carries x.
$free = $settings;
unset( $free['scrolyn_sticky'] );
scrolyn_values_eq( str_contains( scrolyn_values_page( $free )['entrance']['data-scrolyn-motion'] ?? '', 'x: 123' ), true, 'probe: data-scrolyn-motion carries x 123 (no pin to take it)' );

remove_filter( 'scrolyn_effect_values', $probe, 10 );

scrolyn_values_eq( scrolyn_values_page( $settings ), $before, 'probe removed: everything is what it was before, byte for byte' );

// The Hover/Click layer.
$hover = static function ( $values, $layer ) {
	if ( 'interaction' === $layer ) {
		$values['rotate'] = 15.5;
		$values['clip']   = 'circle';
	}

	return $values;
};

add_filter( 'scrolyn_effect_values', $hover, 10, 2 );

$values = Conflicts::interaction_values( $settings );

scrolyn_values_eq( array( $values['rotate'], $values['clip'] ), array( 15.5, 'circle' ), 'Hover/Click: the filter sets rotate and clip' );
scrolyn_values_eq( str_contains( scrolyn_values_page( $free )['interaction']['data-scrolyn-trigger-anim'] ?? '', 'rotation: 15.5' ), true, 'Hover/Click: data-scrolyn-trigger-anim carries it (no pin to take it)' );
scrolyn_values_eq( Conflicts::entrance_values( $settings ), $entrance_preset, 'Hover/Click: the Entrance is untouched' );

remove_filter( 'scrolyn_effect_values', $hover, 10 );

// Mistakes fall back to the preset, field by field.
$returns = array(
	'not an array (a string)' => 'nope',
	'not an array (null)'     => null,
	'not an array (false)'    => false,
);

foreach ( $returns as $what => $return ) {
	$bad = static fn() => $return;

	add_filter( 'scrolyn_effect_values', $bad );
	scrolyn_values_eq( Conflicts::entrance_values( $settings ), $entrance_preset, "$what: the preset" );
	scrolyn_values_eq( Conflicts::interaction_values( $settings ), $interaction_preset, "$what: the preset, Hover/Click too" );
	remove_filter( 'scrolyn_effect_values', $bad );
}

$mixed = static function ( array $values ): array {
	return array(
		'x'        => 123,                // Kept.
		'unknown'  => 5,                  // Not a vocabulary field: dropped.
		'y'        => array( 1, 2 ),      // An array: the preset's.
		'scale'    => '2',                // Text for a number: the preset's.
		'rotate'   => NAN,                // Not a finite number: the preset's.
		'clip'     => 7,                  // A number for text: the preset's.
		'origin_x' => 'left',             // Kept.
		'blur'     => INF,                // Not finite: the preset's.
		// `opacity` is missing: the preset's.
	) + array();
};

add_filter( 'scrolyn_effect_values', $mixed );

$got = Conflicts::entrance_values( $settings );

scrolyn_values_eq(
	$got,
	array_merge( $entrance_preset, array( 'x' => 123, 'origin_x' => 'left' ) ),
	'bad fields fall back one by one, good ones stay, and no unknown key gets in'
);
scrolyn_values_eq( array_keys( $got ), array_keys( $entrance_preset ), 'and the fields keep the vocabulary order' );

remove_filter( 'scrolyn_effect_values', $mixed );

scrolyn_values_eq( scrolyn_values_page( $settings ), $before, 'all removed: identical to before' );

echo "Effect values: {$GLOBALS['scrolyn_ran']} checks, {$GLOBALS['scrolyn_failed']} failed\n";

if ( $GLOBALS['scrolyn_failed'] > 0 ) {
	exit( 1 );
}
