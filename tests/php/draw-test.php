<?php
/**
 * SVG Draw tests (Elementor\Draw, Site\SiteMotion hold, Spec fields): run by
 * tests/php/run.sh inside the dev site's WordPress. Never shipped (/tests is
 * in .distignore).
 *
 *   - apply() writes data-scrolyn-draw in the documented format;
 *   - numbers are clamped, choices allow-listed, the selector sanitised;
 *   - the media gate is appended, a switched-off element writes nothing;
 *   - the hold rule hides only the stroke, under .scrolyn-motion-hold;
 *   - Draw does not change Conflicts::resolve();
 *   - the Spec fields round-trip and validate; with Pro off an unknown key is ignored.
 *
 * @package Scrolyn
 */

use Scrolyn\Elementor\Conflicts;
use Scrolyn\Elementor\Draw;
use Scrolyn\Elementor\Vocabulary;
use Scrolyn\Site\SiteMotion;
use Scrolyn\Spec;
use Scrolyn\Spec\Fields;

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
function scrolyn_draw_eq( $actual, $expected, string $what ): void {
	++$GLOBALS['scrolyn_ran'];

	$a = wp_json_encode( $actual );
	$e = wp_json_encode( $expected );

	if ( $a !== $e ) {
		++$GLOBALS['scrolyn_failed'];
		echo "  FAIL  $what: expected $e, got $a\n";
	}
}

/**
 * The attributes Draw writes for some settings.
 *
 * @param array<string, mixed> $settings Display settings.
 * @param string               $media    Device gate.
 * @return array<string, string>
 */
function scrolyn_draw_apply( array $settings, string $media = '' ): array {
	return ( new Draw() )->apply( $settings, $media );
}

$on = array( 'scrolyn_draw' => 'yes' );

// Format: every key but target, always; defaults as the controls store them.
scrolyn_draw_eq(
	scrolyn_draw_apply( $on ),
	array( 'data-scrolyn-draw' => 'start: view; dir: in; dur: 1.5; delay: 0; ease: smooth; stagger: 0; fill: none; once: 1;' ),
	'a switched-on element with nothing else stored writes the defaults'
);

scrolyn_draw_eq(
	scrolyn_draw_apply(
		$on + array(
			'scrolyn_draw_start'    => 'load',
			'scrolyn_draw_dir'      => 'in-out',
			'scrolyn_draw_duration' => 2.25,
			'scrolyn_draw_delay'    => '0.3',
			'scrolyn_draw_ease'     => 'expo',
			'scrolyn_draw_stagger'  => 0.1,
			'scrolyn_draw_fill'     => 'fade',
			'scrolyn_draw_once'     => '',
			'scrolyn_draw_target'   => '.logo path',
		)
	),
	array( 'data-scrolyn-draw' => 'start: load; dir: in-out; dur: 2.25; delay: 0.3; ease: expo; stagger: 0.1; fill: fade; once: 0; target: .logo path;' ),
	'the documented example, every key'
);

scrolyn_draw_eq(
	scrolyn_draw_apply( $on, '(min-width: 768px)' ),
	array( 'data-scrolyn-draw' => "start: view; dir: in; dur: 1.5; delay: 0; ease: smooth; stagger: 0; fill: none; once: 1; media: '(min-width: 768px)';" ),
	'Turn off on mobile appends the media gate'
);

scrolyn_draw_eq( scrolyn_draw_apply( array( 'scrolyn_draw_dir' => 'out' ) ), array(), 'controls without the switch write nothing' );
scrolyn_draw_eq( scrolyn_draw_apply( array( 'scrolyn_draw' => '' ) ), array(), 'switch off writes nothing' );

// The attribute is a flat list the engine's parseModuleAttr() reads: every ';' ends a key.
$value = Draw::value( $on + array( 'scrolyn_draw_target' => "svg path[d^='M']; } body { x" ) );
scrolyn_draw_eq( substr_count( $value, ';' ), 9, 'a hostile selector adds no extra key' );
scrolyn_draw_eq( str_contains( $value, '{' ) || str_contains( $value, '}' ) || str_contains( $value, "'" ), false, 'and no brace or quote' );

// Clamping.
$clamped = Draw::values(
	$on + array(
		'scrolyn_draw_duration' => 99,
		'scrolyn_draw_delay'    => -4,
		'scrolyn_draw_stagger'  => 7,
	)
);
scrolyn_draw_eq( array( $clamped['duration'], $clamped['delay'], $clamped['stagger'] ), array( 10.0, 0.0, 2.0 ), 'duration, delay and stagger are clamped' );

$clamped = Draw::values( $on + array( 'scrolyn_draw_duration' => 0, 'scrolyn_draw_stagger' => -1 ) );
scrolyn_draw_eq( array( $clamped['duration'], $clamped['stagger'] ), array( 0.1, 0.0 ), 'a zero duration rises to the lowest, a negative stagger is off' );

$clamped = Draw::values( $on + array( 'scrolyn_draw_duration' => 'long', 'scrolyn_draw_delay' => '', 'scrolyn_draw_stagger' => array( 1 ) ) );
scrolyn_draw_eq( array( $clamped['duration'], $clamped['delay'], $clamped['stagger'] ), array( 1.5, 0.0, 0.0 ), 'what is not a number falls back to the default' );

scrolyn_draw_eq( Draw::value( $on + array( 'scrolyn_draw_stagger' => 0.125 ) ), 'start: view; dir: in; dur: 1.5; delay: 0; ease: smooth; stagger: 0.125; fill: none; once: 1;', 'stagger keeps its fraction' );
scrolyn_draw_eq( str_contains( Draw::value( $on + array( 'scrolyn_draw_duration' => NAN, 'scrolyn_draw_delay' => INF ) ), 'NAN' ), false, 'NAN and INF never reach the attribute' );

// Allow-lists.
$bad = Draw::values(
	$on + array(
		'scrolyn_draw_start' => 'scrub',
		'scrolyn_draw_dir'   => "in'; evil: 1",
		'scrolyn_draw_ease'  => 'spring-wobbly',
		'scrolyn_draw_fill'  => 'solid',
	)
);
scrolyn_draw_eq( array( $bad['start'], $bad['dir'], $bad['ease'], $bad['fill'] ), array( 'view', 'in', 'smooth', 'none' ), 'unknown choices fall back to the defaults (a Pro value is not taken)' );
scrolyn_draw_eq( Draw::values( $on + array( 'scrolyn_draw_start' => array( 'view' ) ) )['start'], 'view', 'a choice that is not a string falls back' );

foreach ( Draw::EASINGS as $ease ) {
	scrolyn_draw_eq( Draw::values( $on + array( 'scrolyn_draw_ease' => $ease ) )['ease'], $ease, "ease $ease is offered" );
	scrolyn_draw_eq( Vocabulary::ease( $ease ) !== '', true, "ease $ease is a word the Vocabulary knows" );
}

// Selector sanitising.
scrolyn_draw_eq( Draw::target( '<b>.logo</b> path' ), '.logo path', 'tags are stripped' );
scrolyn_draw_eq( Draw::target( "path[data-x=\"1\"]; circle's" ), 'path[data-x=1] circles', 'quotes and semicolons are stripped' );
scrolyn_draw_eq( Draw::target( '.a { color: red } .b' ), '.a color: red .b', 'braces are stripped' );
scrolyn_draw_eq( Draw::target( "  .a   \n  .b  " ), '.a .b', 'whitespace and control characters collapse' );
scrolyn_draw_eq( mb_strlen( Draw::target( str_repeat( 'a', 500 ) ) ), 120, 'capped at 120 characters' );
scrolyn_draw_eq( Draw::target( array( '.a' ) ), '', 'a non-string is empty' );
scrolyn_draw_eq( str_contains( Draw::value( $on ), 'target' ), false, 'an empty target is not written' );
scrolyn_draw_eq( str_contains( Draw::value( $on + array( 'scrolyn_draw_target' => ';;' ) ), 'target' ), false, 'a target that sanitises to nothing is not written' );

// Pro adds its key by appending to the value: still a well-formed list.
$appended = Draw::value( $on ) . ' scrub: 1;';
scrolyn_draw_eq( str_ends_with( $appended, 'once: 1; scrub: 1;' ), true, 'an extension can append a key (Pro: scrub)' );

// Hold: the stroke (and a fade fill) of elements that start by drawing in, under .scrolyn-motion-hold, not under reduced motion.
$hold = SiteMotion::hold_css();
$in   = '.scrolyn-motion-hold [data-scrolyn-draw*="; dir: in"]';
scrolyn_draw_eq( str_contains( $hold, '@media (prefers-reduced-motion:no-preference){' . $in . ' path,' ), true, 'the hold has a stroke rule for the shapes, outside reduced motion' );
scrolyn_draw_eq( str_contains( $hold, '{stroke-dasharray:100000;stroke-dashoffset:100000}' ), true, 'it pushes the stroke off the path' );
scrolyn_draw_eq( str_contains( $hold, $in . '[data-scrolyn-draw*="; fill: fade"] path,' ) && str_contains( $hold, '{fill-opacity:0}}' ), true, 'fill: fade also holds the fill transparent' );
scrolyn_draw_eq( str_contains( $hold, 'dir: out' ), false, 'dir: out is never held (it starts fully drawn)' );

// The selectors match what Draw really writes.
foreach ( array( 'in' => true, 'in-out' => true, 'out' => false ) as $dir => $held ) {
	$written = Draw::value( $on + array( 'scrolyn_draw_dir' => $dir, 'scrolyn_draw_fill' => 'fade' ) );
	scrolyn_draw_eq( str_contains( $written, '; dir: in' ), $held, "dir $dir: the stroke hold " . ( $held ? 'matches' : 'skips' ) . ' the written value' );
	scrolyn_draw_eq( str_contains( $written, '; fill: fade' ), true, "dir $dir: the fill selector matches the written value" );
}
scrolyn_draw_eq( str_contains( Draw::value( $on + array( 'scrolyn_draw_fill' => 'none' ) ), '; fill: fade' ), false, 'fill none does not match the fill selector' );

foreach ( Draw::SHAPES as $shape ) {
	scrolyn_draw_eq( str_contains( $hold, $in . ' ' . $shape ), true, "the hold covers $shape" );
}

scrolyn_draw_eq( str_contains( $hold, '[data-scrolyn-draw]{visibility' ), false, 'the shapes are not made invisible (fills stay)' );
scrolyn_draw_eq( str_contains( $hold, '[data-scrolyn-motion]' ), true, 'the Entrance holds are still there' );
scrolyn_draw_eq( preg_match_all( '/\{/', $hold ) === preg_match_all( '/\}/', $hold ), true, 'the hold CSS is balanced' );

// Draw owns nothing Conflicts ranks.
foreach (
	array(
		array(),
		array( 'scrolyn_type' => 'reveal', 'scrolyn_effect' => 'fade-up', 'scrolyn_starts' => 'view' ),
		array( 'scrolyn_sticky' => 'yes', 'scrolyn_interaction' => 'hover', 'scrolyn_interaction_effect' => 'lift', 'scrolyn_loop_on' => 'yes', 'scrolyn_loop' => 'float' ),
		array( 'scrolyn_scroll_fx' => 'yes', 'scrolyn_sfx_y' => 'yes', 'scrolyn_sfx_fade' => 'yes', 'scrolyn_type' => 'reveal', 'scrolyn_effect' => 'blur-up', 'scrolyn_mouse_tilt' => 'yes' ),
	) as $i => $settings
) {
	$plain = ( new Conflicts() )->resolve( $settings, false );
	$draw  = ( new Conflicts() )->resolve( $settings + $on + array( 'scrolyn_draw_dir' => 'in-out', 'scrolyn_draw_fill' => 'fade', 'scrolyn_draw_target' => '.a path' ), false );

	scrolyn_draw_eq( $draw, $plain, "Conflicts::resolve() is the same with Draw on (case $i)" );
}

// Export for the JavaScript twins.
$export = Vocabulary::export()['draw'] ?? array();
scrolyn_draw_eq( $export, Draw::export(), 'Vocabulary::export() carries draw' );
scrolyn_draw_eq( array( $export['starts'], $export['dirs'], $export['fills'] ), array( array( 'view', 'load' ), array( 'in', 'out', 'in-out' ), array( 'none', 'fade' ) ), 'export: the enums' );
scrolyn_draw_eq( array( $export['duration']['default'], $export['stagger']['max'], $export['target']['max'] ), array( 1.5, 2.0, 120 ), 'export: the limits' );

// Controls as Elementor registered them: keys, defaults and the same limits.
$fields = Fields::all();
$keys   = array(
	'draw.on'       => 'scrolyn_draw',
	'draw.start'    => 'scrolyn_draw_start',
	'draw.dir'      => 'scrolyn_draw_dir',
	'draw.duration' => 'scrolyn_draw_duration',
	'draw.delay'    => 'scrolyn_draw_delay',
	'draw.ease'     => 'scrolyn_draw_ease',
	'draw.stagger'  => 'scrolyn_draw_stagger',
	'draw.fill'     => 'scrolyn_draw_fill',
	'draw.once'     => 'scrolyn_draw_once',
	'draw.target'   => 'scrolyn_draw_target',
);

foreach ( $keys as $path => $key ) {
	scrolyn_draw_eq( isset( $fields[ $path ] ) && $fields[ $path ]['key'] === $key && $fields[ $path ]['control'], true, "$path is the control $key" );
}

scrolyn_draw_eq( array( $fields['draw.duration']['default'], $fields['draw.duration']['min'], $fields['draw.duration']['max'] ), array( 1.5, 0.1, 10 ), 'the duration control carries the limits' );
scrolyn_draw_eq( array( $fields['draw.stagger']['min'], $fields['draw.stagger']['max'] ), array( 0, 2 ), 'the stagger control carries the limits' );
scrolyn_draw_eq( array_keys( $fields['draw.ease']['options'] ), Draw::EASINGS, 'the easing control offers the Draw easings' );
scrolyn_draw_eq( array( $fields['draw.once']['default'], $fields['draw.once']['on'] ), array( 'yes', 'yes' ), 'Play Once is on by default' );
scrolyn_draw_eq( $fields['draw.dir']['when'] ?? null, array( 'draw.on' => 'yes' ), 'the choices show only while the switch is on' );

// Spec round trip: the attribute and the Spec agree.
$stored = array(
	'scrolyn_draw'          => 'yes',
	'scrolyn_draw_start'    => 'load',
	'scrolyn_draw_dir'      => 'out',
	'scrolyn_draw_duration' => 2,
	'scrolyn_draw_delay'    => 0.5,
	'scrolyn_draw_ease'     => 'bounce',
	'scrolyn_draw_stagger'  => 0.2,
	'scrolyn_draw_fill'     => 'fade',
	'scrolyn_draw_once'     => '',
	'scrolyn_draw_target'   => '.logo path',
);
$spec = Spec::from_settings( $stored );
scrolyn_draw_eq(
	$spec['draw'] ?? null,
	array(
		'on'       => true,
		'start'    => 'load',
		'dir'      => 'out',
		'duration' => 2,
		'delay'    => 0.5,
		'ease'     => 'bounce',
		'stagger'  => 0.2,
		'fill'     => 'fade',
		'once'     => false,
		'target'   => '.logo path',
	),
	'settings read as the draw object'
);
scrolyn_draw_eq( Spec::validate( $spec )['issues'], array(), 'and it is valid as read' );

$back = Spec::to_settings( $spec );
unset( $back['__globals__'] );
scrolyn_draw_eq( array_intersect_key( $back, $stored ), $stored, 'Spec → settings gives the same settings' );
scrolyn_draw_eq( Draw::value( $back ), Draw::value( $stored ), 'and the same attribute' );

// Validation: clamps, allow-lists, selector, with the issue codes.
$result = Spec::validate( array( 'spec' => 1, 'draw' => array( 'on' => true, 'duration' => 99, 'delay' => -1, 'stagger' => 5 ) ) );
scrolyn_draw_eq( array( $result['spec']['draw']['duration'], $result['spec']['draw']['delay'], $result['spec']['draw']['stagger'] ), array( 10, 0, 2 ), 'validate() clamps the numbers' );
scrolyn_draw_eq( array_map( static fn( array $i ): string => $i['code'], $result['issues'] ), array( 'clamped', 'clamped', 'clamped' ), 'and reports them as clamped' );

$result = Spec::validate( array( 'spec' => 1, 'draw' => array( 'on' => true, 'start' => 'scrub', 'dir' => 'sideways', 'ease' => 'wobbly', 'fill' => 7 ) ) );
scrolyn_draw_eq( $result['spec']['draw'] ?? null, array( 'on' => true ), 'unknown choices are refused' );
scrolyn_draw_eq( array_values( array_unique( array_map( static fn( array $i ): string => $i['code'], $result['issues'] ) ) ), array( 'unknown', 'invalid' ), 'as unknown, or invalid when not text' );

$result = Spec::validate( array( 'spec' => 1, 'draw' => array( 'on' => true, 'target' => '<b>.a</b>; ' . str_repeat( 'x', 200 ) ) ) );
scrolyn_draw_eq( mb_strlen( $result['spec']['draw']['target'] ?? '' ), 120, 'validate() caps the target at 120' );
scrolyn_draw_eq( str_contains( $result['spec']['draw']['target'] ?? '', '<' ) || str_contains( $result['spec']['draw']['target'] ?? '', ';' ), false, 'and strips tags and semicolons' );
scrolyn_draw_eq( $result['issues'][0]['code'] ?? '', 'cleaned', 'reported as cleaned' );

// Pro off: a key only Pro would claim is ignored, never an error for the rest.
$result = Spec::validate( array( 'spec' => 1, 'draw' => array( 'on' => true, 'dir' => 'in', 'scrub' => true ) ) );
scrolyn_draw_eq( $result['spec']['draw'] ?? null, array( 'on' => true, 'dir' => 'in' ), 'an unclaimed draw.scrub is left out' );
scrolyn_draw_eq( $result['ok'], true, 'and the rest is kept' );

$guard = Spec::clean_settings( array_merge( $stored, array( 'scrolyn_draw_scrub' => '1', 'scrolyn_draw_duration' => '50', 'scrolyn_draw_target' => '<i>a</i>;b' ) ) );
scrolyn_draw_eq( array( $guard['scrolyn_draw_scrub'] ?? null, $guard['scrolyn_draw_duration'], $guard['scrolyn_draw_target'] ), array( '1', 10, 'ab' ), 'the save guard leaves an unknown key alone and cleans the known ones' );
scrolyn_draw_eq( Draw::value( $guard ), 'start: load; dir: out; dur: 10; delay: 0.5; ease: bounce; stagger: 0.2; fill: fade; once: 0; target: ab;', 'a stored Pro key does not reach the attribute' );

// describe() lists the fields with their limits.
$described = array();
foreach ( Spec::describe()['fields'] as $field ) {
	if ( str_starts_with( $field['path'], 'draw.' ) ) {
		$described[ $field['path'] ] = $field;
	}
}
scrolyn_draw_eq( array_keys( $described ), array_keys( $keys ), 'describe() lists every draw field' );
scrolyn_draw_eq( $described['draw.target']['max_length'] ?? null, 120, 'with the target limit' );
scrolyn_draw_eq( isset( $described['draw.dir']['pro'] ) || isset( $described['draw.dir']['options'][0]['pro'] ), false, 'and none of them needs Pro' );

echo "SVG Draw: {$GLOBALS['scrolyn_ran']} checks, {$GLOBALS['scrolyn_failed']} failed\n";

if ( $GLOBALS['scrolyn_failed'] > 0 ) {
	exit( 1 );
}
