<?php
/**
 * First-paint hold tests (Site\SiteMotion::hold_css() and critical_css(), and
 * the classes Elementor\InteractionTab writes for Hidden Until Triggered): run
 * by tests/php/run.sh inside the dev site's WordPress. Never shipped (/tests
 * is in .distignore).
 *
 *   - the entrance hold applies only with no reduced-motion preference; under
 *     reduced motion only the children of a Timeline set to Fade only or Play
 *     as designed are held;
 *   - both sets are filterable, and a filter cannot break out of the rule;
 *   - Hidden Until Triggered writes scrolyn-reveal-gated only with "Turn off on
 *     mobile", and the critical CSS lets a gated element hide only while held
 *     or live.
 *
 * @package Scrolyn
 */

use Scrolyn\Elementor\Conflicts;
use Scrolyn\Elementor\InteractionTab;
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
function scrolyn_hold_eq( $actual, $expected, string $what ): void {
	++$GLOBALS['scrolyn_ran'];

	$a = wp_json_encode( $actual );
	$e = wp_json_encode( $expected );

	if ( $a !== $e ) {
		++$GLOBALS['scrolyn_failed'];
		echo "  FAIL  $what: expected $e, got $a\n";
	}
}

/**
 * The part of a CSS string inside the first `@media (query){…}` block.
 *
 * @param string $css   CSS.
 * @param string $query The media query, with its parentheses.
 */
function scrolyn_hold_media( string $css, string $query ): string {
	$start = strpos( $css, '@media ' . $query . '{' );

	if ( false === $start ) {
		return '';
	}

	$from  = $start + strlen( '@media ' . $query . '{' );
	$depth = 1;

	for ( $i = $from, $n = strlen( $css ); $i < $n; $i++ ) {
		$depth += '{' === $css[ $i ] ? 1 : ( '}' === $css[ $i ] ? -1 : 0 );

		if ( 0 === $depth ) {
			return substr( $css, $from, $i - $from );
		}
	}

	return '';
}

// ── Entrance hold ───────────────────────────────────────────────────────────

$hold    = SiteMotion::hold_css();
$normal  = scrolyn_hold_media( $hold, '(prefers-reduced-motion:no-preference)' );
$reduced = scrolyn_hold_media( $hold, '(prefers-reduced-motion:reduce)' );

scrolyn_hold_eq(
	str_contains( $normal, '.scrolyn-motion-hold :is([data-scrolyn-motion]),.scrolyn-motion-hold :is([data-scrolyn-split]){visibility:hidden}' ),
	true,
	'with no preference, every entrance is held'
);

// Outside any @media block, nothing may hide an entrance: strip every block.
$bare = preg_replace( '/@media[^{]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $hold );
scrolyn_hold_eq( str_contains( (string) $bare, '[data-scrolyn-motion]' ) || str_contains( (string) $bare, '[data-scrolyn-split]' ), false, 'no entrance is held outside the no-preference block' );

scrolyn_hold_eq( str_contains( $reduced, '{visibility:hidden}' ), true, 'reduced motion has its own, smaller hold' );
scrolyn_hold_eq( str_contains( $reduced, '.scrolyn-motion-hold :is([data-scrolyn-motion])' ) || str_contains( $reduced, '.scrolyn-motion-hold :is([data-scrolyn-split])' ), false, 'under reduced motion a plain entrance is not held' );

foreach ( array( 'fade', 'play' ) as $mode ) {
	foreach ( array( '[data-scrolyn-motion]', '[data-scrolyn-split]' ) as $child ) {
		scrolyn_hold_eq(
			str_contains( $reduced, '.scrolyn-motion-hold :is([data-scrolyn-timeline*="reduced: \'' . $mode . '\'"] ' . $child . ')' ),
			true,
			"under reduced motion the children of a Timeline set to $mode are held ($child)"
		);
	}
}

scrolyn_hold_eq( str_contains( $reduced, "reduced: 'once'" ), false, 'the default Reduced Motion mode (at once) is not held' );
scrolyn_hold_eq( preg_match_all( '/\{/', $hold ) === preg_match_all( '/\}/', $hold ), true, 'the hold CSS is balanced' );

// The selector matches what the Timeline writes.
$tab  = new \Scrolyn\Elementor\EntranceTab();
$attr = array();
foreach ( array( 'fade', 'play', '' ) as $mode ) {
	$attr[ $mode ] = $tab->apply( null, array( 'scrolyn_type' => 'timeline', 'scrolyn_timeline_reduced' => $mode ), array(), '' )['data-scrolyn-timeline'] ?? '';
}
scrolyn_hold_eq( str_contains( $attr['fade'], "reduced: 'fade'" ) && str_contains( $attr['play'], "reduced: 'play'" ) && ! str_contains( $attr[''], 'reduced' ), true, 'the Timeline writes the text the hold matches' );

// Filters.
$normal_cb  = static fn( $list ) => array_merge( (array) $list, array( '[data-extra]', '.a{b}', '', '[data-x];y', '.one, .two', '.p)', '[data-q', '[data-r="x]' ) );
$reduced_cb = static fn( $list ) => array_merge( (array) $list, array( '[data-keys]' ) );
add_filter( 'scrolyn_hold_selectors', $normal_cb );
add_filter( 'scrolyn_hold_selectors_reduced', $reduced_cb );
$hold    = SiteMotion::hold_css();
$normal  = scrolyn_hold_media( $hold, '(prefers-reduced-motion:no-preference)' );
$reduced = scrolyn_hold_media( $hold, '(prefers-reduced-motion:reduce)' );
scrolyn_hold_eq( str_contains( $normal, '.scrolyn-motion-hold :is([data-extra])' ) && ! str_contains( $reduced, '[data-extra]' ), true, 'scrolyn_hold_selectors is held with no preference only' );
scrolyn_hold_eq( str_contains( $reduced, '.scrolyn-motion-hold :is([data-keys])' ) && ! str_contains( $normal, '[data-keys]' ), true, 'scrolyn_hold_selectors_reduced is held under reduced motion only' );
scrolyn_hold_eq( str_contains( $hold, '.a{b}' ) || str_contains( $hold, 'y{' ), false, 'a selector that could close the rule is left out' );
scrolyn_hold_eq( str_contains( $normal, '.scrolyn-motion-hold :is(.one, .two)' ), true, 'a comma list is scoped as a whole (its second part never sits outside the hold)' );
scrolyn_hold_eq( str_contains( $hold, '.p)' ) || str_contains( $hold, '[data-q' ) || str_contains( $hold, '[data-r' ), false, 'a selector with unbalanced brackets or quotes is left out (it could close the :is())' );
scrolyn_hold_eq( preg_match_all( '/\(/', $hold ) === preg_match_all( '/\)/', $hold ), true, 'the filtered hold CSS keeps its brackets balanced' );
remove_filter( 'scrolyn_hold_selectors', $normal_cb );
remove_filter( 'scrolyn_hold_selectors_reduced', $reduced_cb );

// Both filters empty: nothing of the entrance hold is printed.
add_filter( 'scrolyn_hold_selectors', '__return_empty_array' );
add_filter( 'scrolyn_hold_selectors_reduced', '__return_empty_array' );
scrolyn_hold_eq( str_contains( SiteMotion::hold_css(), '[data-scrolyn-motion]' ), false, 'a filter can empty either set' );
remove_filter( 'scrolyn_hold_selectors', '__return_empty_array' );
remove_filter( 'scrolyn_hold_selectors_reduced', '__return_empty_array' );

// The hold script: a late run (an optimisation plugin delaying inline scripts)
// never hides a page the engine has started on or that has fully loaded, and a
// run after parsing starts the failsafe at once.
$script = SiteMotion::hold_script();
scrolyn_hold_eq( str_contains( $script, "if(h.hasAttribute('data-scrolyn-started')||'complete'===d.readyState)return;" ), true, 'the hold script skips the hold once the engine has started or the page has loaded' );
scrolyn_hold_eq( str_contains( $script, "'loading'===d.readyState?d.addEventListener('DOMContentLoaded',f):f();" ), true, 'run after parsing, the failsafe starts at once' );

// ── Hidden Until Triggered ──────────────────────────────────────────────────

/**
 * The classes InteractionTab writes for some settings.
 *
 * @param array<string, mixed> $settings Display settings.
 * @param string               $media    Device gate.
 */
function scrolyn_hold_class( array $settings, string $media = '' ): string {
	$settings += array( 'scrolyn_interaction' => 'hover', 'scrolyn_interaction_effect' => 'grow' );

	return ( new InteractionTab() )->apply( null, $settings, ( new Conflicts() )->resolve( $settings, false ), $media )['class'] ?? '';
}

$hidden = array( 'scrolyn_interaction_hidden' => 'yes' );
$touch  = $hidden + array( 'scrolyn_interaction_hidden_touch' => 'yes' );
$query  = '(min-width: 768px)';

scrolyn_hold_eq( scrolyn_hold_class( $hidden ), 'scrolyn-reveal-hidden', 'hidden: one class' );
scrolyn_hold_eq( scrolyn_hold_class( $touch ), 'scrolyn-reveal-hidden scrolyn-reveal-touch', 'hidden on touch screens: the touch class too' );
scrolyn_hold_eq( scrolyn_hold_class( $hidden, $query ), 'scrolyn-reveal-hidden scrolyn-reveal-gated', 'with Turn off on mobile: gated' );
scrolyn_hold_eq( scrolyn_hold_class( $touch, $query ), 'scrolyn-reveal-hidden scrolyn-reveal-touch scrolyn-reveal-gated', 'touch and gated' );
scrolyn_hold_eq( scrolyn_hold_class( array(), $query ), '', 'not hidden: no class, gate or not' );
scrolyn_hold_eq( scrolyn_hold_class( array( 'scrolyn_interaction_hidden_touch' => 'yes' ), $query ), '', 'the touch switch alone writes nothing' );

$css = SiteMotion::critical_css();
scrolyn_hold_eq( str_starts_with( $css, '@layer scrolyn{' ), true, 'the critical rules stay in the scrolyn layer' );
scrolyn_hold_eq( str_contains( $css, '@media (hover:hover){:is(.scrolyn-motion-hold,[data-scrolyn-started]) .scrolyn-reveal-hidden:not(.scrolyn-reveal-gated){opacity:0}' ), true, 'a plain hidden element hides where it can hover, while held or once the engine has started' );
scrolyn_hold_eq( str_contains( $css, ':is(.scrolyn-motion-hold,[data-scrolyn-started]) .scrolyn-reveal-hidden.scrolyn-reveal-touch:not(.scrolyn-reveal-gated){opacity:0}' ), true, 'and on touch screens when asked' );
scrolyn_hold_eq( preg_match( '/(?:^|[{}])\.scrolyn-reveal-hidden(?:\.scrolyn-reveal-touch)?:not\(\.scrolyn-reveal-gated\)\{/', $css ), 0, 'no plain hidden element hides unconditionally: with the engine never run it must show' );
scrolyn_hold_eq( str_contains( $css, '.scrolyn-motion-hold .scrolyn-reveal-gated,.scrolyn-reveal-gated.scrolyn-reveal-live{opacity:0}' ), true, 'a gated element hides while held and while live' );
scrolyn_hold_eq( str_contains( $css, '.scrolyn-motion-hold .scrolyn-reveal-gated.scrolyn-reveal-touch,.scrolyn-reveal-gated.scrolyn-reveal-touch.scrolyn-reveal-live{opacity:0}' ), true, 'a gated touch element likewise' );
scrolyn_hold_eq( str_contains( $css, '.scrolyn-reveal-hidden:focus-within{opacity:1!important}' ), true, 'keyboard focus still shows it' );
scrolyn_hold_eq( preg_match_all( '/\{/', $css ) === preg_match_all( '/\}/', $css ), true, 'the critical CSS is balanced' );

echo "Hold: {$GLOBALS['scrolyn_ran']} checks, {$GLOBALS['scrolyn_failed']} failed\n";

if ( $GLOBALS['scrolyn_failed'] > 0 ) {
	exit( 1 );
}
