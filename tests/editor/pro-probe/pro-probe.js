/**
 * Scrolyn Pro Probe — the editor half. Registers, through
 * `window.scrolyn.panel` only, what a Pro feature would:
 *
 * - an effect kind ("Probe Wiggle", Scroll group) with its own icon;
 * - a row type of its own (the "Dial" row: a button, not a select);
 * - a view with its own state ("Probe view"), opened from a 'head' section;
 * - a preset, and a conflict clause on a free kind.
 *
 * Tests only (tests/editor/run.mjs); never shipped.
 */
const panel = window.scrolyn.panel;
const { ui } = panel;
const get = ( c, k ) => window.scrolyn.editor.get( c, k );

panel.registerIcon( 'probe', '<circle cx="8" cy="8" r="6" fill="currentColor"/>' );

panel.registerEffectKind( 'probe', {
	label: 'Probe Wiggle',
	group: 'scroll',
	key: 'scrolyn_probe_on',
	icon: () => 'probe',
	owns: ( name ) => name.startsWith( 'scrolyn_probe_' ),
	groups: [ [ '', [ 'scrolyn_probe_amount', 'scrolyn_probe_mode' ] ] ],
} );

panel.registerField( ( name ) => 'scrolyn_probe_mode' === name, {
	type: 'probe-dial',
	row: ( c, name ) => ( { value: get( c, name ) || 'a' } ),
	template: '<div class="scrolyn-panel__ctl"><button type="button" class="scrolyn-panel__fld probe-dial" @click="set( r, r.value === \'a\' ? \'b\' : \'a\' )" x-text="\'Dial \' + r.value"></button></div>',
} );

panel.registerPreset( 'scroll', { label: 'Probe preset', icon: 'probe', values: { scrolyn_probe_on: 'yes', scrolyn_probe_amount: 7 } } );

// Magnetic cannot go on an element the probe wiggles.
panel.registerConflict( 'magnet', ( c ) => ( 'yes' === get( c, 'scrolyn_probe_on' ) ? 'The probe wiggles this element' : '' ) );

panel.registerSection( 'head', {
	template: ui.btn( 'probe', 'Probe view', '@click="go( \'probe\' )"', 'probe-open' ),
} );

panel.registerView( 'probe', {
	template: `
		<div class="scrolyn-panel__head scrolyn-panel__head--sub">
			${ ui.btn( 'back', 'Back', '@click="go( \'list\' )"' ) }
			<span class="scrolyn-panel__title scrolyn-panel__title--center">Probe view</span>
		</div>
		<div class="scrolyn-panel__body"><section class="scrolyn-panel__section">
			<p class="probe-greeting" x-text="probeGreeting"></p>
			<button type="button" class="scrolyn-panel__ghost probe-inc" @click="probeCount++">+1</button>
			<span class="probe-count" x-text="probeCount"></span>
		</section></div>`,
	data() {
		return {
			probeCount: 0,
			get probeGreeting() {
				return 'Probe ' + ( window.scrolyn.config.probe?.greeting || '' ) + ' on ' + this.element;
			},
		};
	},
	// Stays open on the same element; another element: the panel's choice.
	onSelect: ( c, changed ) => ( changed ? '' : 'probe' ),
	keys( event ) {
		if ( 'ArrowUp' !== event.key ) return false;
		this.probeCount += 10;
		return true;
	},
} );

// The Timeline dock, through `scrolyn.dock` only: a part that draws on
// every row, a tool, a menu item, and a mode that follows an element the
// probe wiggles (outside any Timeline) on a 0-100% ruler.
const dock = window.scrolyn.dock;
const tally = { tool: 0, menu: 0 };

dock.registerPart( 'probe', {
	label: 'Probe',
	legend: { key: 'probe', label: 'Probe bar' },
	draw( lane, row, entry, kit ) {
		const bar = kit.el( 'div', 'scrolyn-dock__bar probe-bar', { text: 'probe' } );
		kit.position( bar, row.in[ 1 ], row.in[ 1 ] + 0.25 );
		bar.dataset.part = 'probe';
		lane.appendChild( bar );
	},
	// The editing tools' seams (Q-021b): the dock does the dragging, the part
	// says where its bar is and what a drag writes; Copy and Delete too.
	drag: ( entry ) => [ entry.row.in[ 1 ], entry.row.in[ 1 ] + 0.25 ],
	commit( d, settings ) {
		if ( 'probe' === d.part ) settings.scrolyn_probe_at = String( d.now[ 0 ] );
	},
	shift( entry, delta, settings ) {
		settings.scrolyn_probe_shifted = String( delta );
	},
	copy: () => ( { keys: [ 'scrolyn_probe_at' ] } ),
	remove: () => ( { scrolyn_probe_at: '' } ),
} );

dock.registerTool( { id: 'probe', icon: 'plus', label: 'Probe tool', action: () => tally.tool++ } );

dock.registerMenu( ( entry, part ) => ( 'in' === part ? [ { label: 'Probe item', action: () => tally.menu++ } ] : [] ) );

dock.registerMode( 'probe', {
	match: ( c ) => ( c && 'yes' === get( c, 'scrolyn_probe_on' ) ? c : null ),
	map: () => ( {
		tl: { time: () => 0, paused: () => true, progress: () => 0, play() {}, pause() {}, isActive: () => false, timeScale() {}, restart() {} },
		rows: [], round: 5, content: 5, repeat: 0, repeatDelay: 0, hold: 0, fade: 0, trigger: 'probe',
	} ),
	label: ( t ) => Math.round( t * 10 ) + '%',
	step: 0.1,
} );

// The Motion Spec: its tracks' cleaner in the editor (the twin of its PHP
// `clean`), and a Timeline written the way Pro's assistant will — through
// scrolyn.spec.write(), one undo step with a label of its own.
window.scrolyn.spec.registerType( 'probe-tracks', {
	clean( value ) {
		if ( ! value || 'object' !== typeof value || Array.isArray( value ) ) return null;
		const out = {};
		Object.keys( value ).forEach( ( prop ) => {
			if ( /^[a-z]{1,12}$/.test( prop ) && Array.isArray( value[ prop ] ) ) {
				out[ prop ] = value[ prop ].filter( ( k ) => Array.isArray( k ) && 2 === k.length && k.every( ( n ) => 'number' === typeof n || ( 'string' === typeof n && '' !== n.trim() && ! isNaN( n ) ) ) );
			}
		} );
		return out;
	},
} );
const applySpec = ( id, spec ) => window.scrolyn.spec.write( id, spec, { label: 'AI: Probe timeline' } );

window.scrolynProbe = { ready: true, tally, applySpec };

// Its conflict layer (the twin of its `scrolyn_conflict_rules` filter), a
// line of its own in the Scroll tab, and the tab marked while it is on.
const conflicts = window.scrolyn.conflicts;
conflicts.label( 'probe', 'Probe Wiggle' );
conflicts.register( ( s, resolved ) => {
	if ( 'yes' === s.scrolyn_probe_on && 'yes' === s.scrolyn_velocity_skew ) resolved.off = { ...resolved.off, velocity_skew: true };
	return resolved;
} );
conflicts.warn( ( s ) => ( { scroll: 'yes' === s.scrolyn_probe_on && 'yes' === s.scrolyn_velocity_skew ? [ { template: '%s takes the skew here.', args: [ 'Probe Wiggle' ] } ] : [] } ) );
conflicts.inUse( ( s ) => ( { scroll: 'yes' === s.scrolyn_probe_on } ) );
