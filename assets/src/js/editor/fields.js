/**
 * The rows of an effect's editor, built from Elementor's own control
 * definitions: their types, labels, options, limits and conditions. So the
 * panel shows exactly the controls Elementor's panel shows for the same
 * settings, and never one whose condition hides it there.
 *
 * - X and Y twins (Origin X, Origin Y) share a row: X and Y.
 * - A popover's toggle (Stagger) is a row that opens its controls.
 * - An easing is a list with a curve button (the easing view).
 * - What the panel does not edit itself is a row that shows the control in
 *   Elementor's panel; a hidden control has no row at all.
 * - A row type registered with the panel (registry.js registerField) draws
 *   its row its own way.
 *
 * Ported from ns-framework assets/src/js/motion-editor/fields.js
 * (@62ac893). The device, media, icon and keyframes rows and "Runs until"
 * are Scrolyn Pro's, registered by it.
 */
import { __ } from '../lib/i18n.js';
import { controlsOf, get, isAtomic, optionsOf, visible } from './elementor.js';
import { fieldFor, placeholderFor, rowHidden } from './registry.js';

/** The panel's shorter words for some controls. */
const LABELS = () => ( {
	scrolyn_effect: __( 'Preset', 'scrolyn' ),
	scrolyn_loop: __( 'Motion', 'scrolyn' ),
	scrolyn_interaction: __( 'Trigger', 'scrolyn' ),
	scrolyn_interaction_effect: __( 'Preset', 'scrolyn' ),
	scrolyn_position: __( 'Position', 'scrolyn' ),
	// A Timeline's repeat, in a word.
	scrolyn_timeline_hold: __( 'Hold', 'scrolyn' ),
	scrolyn_timeline_fade: __( 'Fade out', 'scrolyn' ),
	scrolyn_timeline_gap: __( 'Rest', 'scrolyn' ),
	scrolyn_loop_reverse: __( 'Reverse', 'scrolyn' ),
	scrolyn_sticky_boundary_selector: __( 'Selector', 'scrolyn' ),
	scrolyn_sticky_zindex: __( 'Z-index', 'scrolyn' ),
	// Inside the Stagger popover, "Stagger" goes without saying.
	scrolyn_stagger_duration: __( 'Gap', 'scrolyn' ),
	scrolyn_selector: __( 'Target', 'scrolyn' ),
	scrolyn_interaction_selector: __( 'Target', 'scrolyn' ),
	// SVG Draw: the effect's name says what is drawn; the rest are Appear's words.
	scrolyn_draw_start: __( 'Starts', 'scrolyn' ),
	scrolyn_draw_once: __( 'Plays', 'scrolyn' ),
	scrolyn_draw_stagger: __( 'Stagger', 'scrolyn' ),
	scrolyn_draw_duration: __( 'Duration', 'scrolyn' ),
	scrolyn_draw_delay: __( 'Delay', 'scrolyn' ),
	scrolyn_draw_ease: __( 'Easing', 'scrolyn' ),
	scrolyn_draw_target: __( 'Target', 'scrolyn' ),
	scrolyn_editor_preview: __( 'Live Preview', 'scrolyn' ),
	scrolyn_mobile_off: __( 'Off on mobile', 'scrolyn' ),
	scrolyn_loop_gap: __( 'Rest', 'scrolyn' ),
	scrolyn_interaction_hidden: __( 'Hidden at first', 'scrolyn' ),
	scrolyn_interaction_hidden_touch: __( 'Hidden on touch', 'scrolyn' ),
	scrolyn_sticky_offset_up: __( 'Offset going up', 'scrolyn' ),
	scrolyn_sticky_pin_spacing: __( 'Placeholder', 'scrolyn' ),
} );

/** The panel's shorter words for some options (Elementor's panel has room for the long ones). */
const OPTION_LABELS = () => ( {
	scrolyn_plays: { once: __( 'Once', 'scrolyn' ), every: __( 'Every time', 'scrolyn' ), reverse: __( 'Reverses', 'scrolyn' ) },
	scrolyn_draw_start: { view: __( 'In view', 'scrolyn' ), load: __( 'On load', 'scrolyn' ) },
	scrolyn_draw_dir: { 'in-out': __( 'Draw in, then out', 'scrolyn' ) },
	scrolyn_draw_fill: { fade: __( 'Fill fades in', 'scrolyn' ) },
} );

/**
 * Switches the panel shows as a choice of two, in the words of the setting
 * beside them (SVG Draw's Play Once reads as Appear's "Plays": Once / Every
 * time). Each: [ label when on, label when off ]. The stored value is the
 * switch's own: its return value, or ''.
 */
const SWITCH_CHOICES = () => ( {
	scrolyn_draw_once: [ __( 'Once', 'scrolyn' ), __( 'Every time', 'scrolyn' ) ],
} );

let labels = null;
let optionLabels = null;
let switchChoices = null;

/** Types the panel edits itself; anything else opens in Elementor's panel. */
const OWN = [ 'select', 'choose', 'number', 'slider', 'switcher', 'text', 'color', 'popover_toggle' ];

const UNIT = /\s*\((px|s|ms|°|%)[^)]*\)\s*$/;

function label( control, name, ext ) {
	labels ??= LABELS();
	return ext?.label || labels[ name ] || String( control.label || name ).replace( UNIT, '' );
}

function unit( control ) {
	const m = String( control.label || '' ).match( UNIT );
	if ( m ) return m[ 1 ];
	if ( 'slider' === control.type ) return ( control.size_units && control.size_units[ 0 ] ) || '';
	return '';
}

/** An anchor point's choices drawn as align icons, when they are left/center/right or top/center/bottom. */
const ANCHORS = {
	x: { left: 'align-x-left', center: 'align-x-center', right: 'align-x-right' },
	y: { top: 'align-v-top', center: 'align-v-center', bottom: 'align-v-bottom' },
};

function anchorIcons( options ) {
	const keys = options.map( ( [ v ] ) => v );
	const set = [ ANCHORS.x, ANCHORS.y ].find( ( map ) => keys.length && keys.every( ( k ) => map[ k ] ) );
	return set || null;
}

/** A control's own description, as plain text: the panel's "?" says it. */
function helpOf( control ) {
	const html = String( control.description || '' ).trim();
	if ( ! html ) return '';
	// Parsed inert (DOMParser runs nothing and loads nothing), read as text.
	const doc = new window.DOMParser().parseFromString( html, 'text/html' );
	return ( doc.body.textContent || '' ).replace( /\s+/g, ' ' ).trim();
}

const isEase = ( name, control ) => 'select' === control.type && /_eas(e|ing)$/.test( name );

/** A popover toggle's controls: from the one after it to the one that ends the popover. */
function popoverChildren( controls, toggle ) {
	const names = Object.keys( controls );
	const out = [];
	let inside = false;
	for ( let i = names.indexOf( toggle ) + 1; i > 0 && i < names.length; i++ ) {
		const c = controls[ names[ i ] ];
		if ( ! c ) continue;
		if ( ! inside && ! ( c.popover && c.popover.start ) ) break;
		inside = true;
		if ( ! /_(tablet|mobile|laptop|widescreen|tablet_extra|mobile_extra)$/.test( names[ i ] ) ) out.push( names[ i ] );
		if ( c.popover && c.popover.end ) break;
	}
	return out;
}

/**
 * A preset's tile in the Preset list: its starting values (Elementor\Vocabulary's
 * effect library, `scrolyn.config.vocab`) as CSS custom properties for one
 * shared animation (panel.css, `scrolyn-panel-tile`) — distances scaled to the
 * tile, blur kept small. '' for none.
 */
function tileOf( key ) {
	const vocab = window.scrolyn?.config?.vocab || {};
	const preset = ( vocab.presets || {} )[ key ];
	if ( ! preset ) return '';
	const v = Object.assign( {}, vocab.neutral || {}, preset );
	const n = ( x, d = 0 ) => ( '' !== x && null !== x && Number.isFinite( Number( x ) ) ? Number( x ) : d );
	const clipFrom = { top: 'inset(0 0 100% 0)', bottom: 'inset(100% 0 0 0)', left: 'inset(0 100% 0 0)', right: 'inset(0 0 0 100%)', circle: 'circle(0% at 50% 50%)', diagonal: 'polygon(0% 0%, 0% 0%, 0% 0%, 0% 0%)' };
	const clipTo = { circle: 'circle(75% at 50% 50%)', diagonal: 'polygon(0% 0%, 200% 0%, 0% 200%, 0% 0%)' };
	const ox = { left: '0%', right: '100%' }[ v.origin_x ] || '50%';
	const oy = { top: '0%', bottom: '100%' }[ v.origin_y ] || '50%';
	return [
		`--to:${ n( v.opacity, 1 ) }`,
		`--tx:${ Math.round( n( v.x ) * 0.16 * 10 ) / 10 }px`,
		`--ty:${ Math.round( n( v.y ) * 0.16 * 10 ) / 10 }px`,
		`--ts:${ n( v.scale, 1 ) }`,
		`--tr:${ n( v.rotate ) }deg`,
		`--trx:${ n( v.rotate_x ) }deg`,
		`--try:${ n( v.rotate_y ) }deg`,
		`--tkx:${ n( v.skew_x ) }deg`,
		`--tky:${ n( v.skew_y ) }deg`,
		`--tb:${ Math.min( 3, n( v.blur ) * 0.25 ) }px`,
		`--tc:${ clipFrom[ v.clip ] || 'inset(0 0 0 0)' }`,
		`--tce:${ clipTo[ v.clip ] || 'inset(0 0 0 0)' }`,
		`--tor:${ ox } ${ oy }`,
	].join( ';' );
}

/** Selects whose options are motions: each shows its tile, and the list a search field. */
const ANIMATED = [ 'scrolyn_effect' ];

/** A number or text row's placeholder: the registered field's, else the control's. */
function placeholderOf( container, name, control ) {
	const def = placeholderFor( name, control );
	const own = 'function' === typeof def ? def( container, name, control ) : def;
	const text = undefined === own || null === own ? control.placeholder : own;
	return undefined === text || null === text ? '' : String( text );
}

/** One row for a control, or null when it does not show. */
function row( container, name ) {
	const controls = controlsOf( container );
	const control = controls[ name ];
	if ( ! control || ! visible( container, name ) ) return null;
	const ext = fieldFor( name, control );
	const base = { name, label: label( control, name, ext ), value: get( container, name ), control, help: helpOf( control ), placeholder: placeholderOf( container, name, control ) };

	// A row type of its own (registerField).
	if ( ext && 'function' === typeof ext.row ) {
		const own = ext.row( container, name, control );
		return own ? Object.assign( base, own, { type: ext.type || own.type } ) : null;
	}

	// A hidden control (Elementor's HIDDEN) holds data and has no field to
	// edit, in Elementor's panel either, so its row would be a link to nothing.
	// An extension that gave it a row type of its own was served above.
	if ( 'hidden' === control.type ) return null;

	if ( 'popover_toggle' === control.type ) {
		return Object.assign( base, { type: 'popover', on: !! get( container, name ), children: popoverChildren( controls, name ) } );
	}
	if ( isEase( name, control ) ) return Object.assign( base, { type: 'ease', options: optionsOf( control ) } );
	// A V4 element has no Scrolyn section in Elementor's panel to send it to.
	if ( ! OWN.includes( control.type ) ) return isAtomic( container ) ? null : Object.assign( base, { type: 'panel' } );

	if ( 'select' === control.type || 'choose' === control.type ) {
		optionLabels ??= OPTION_LABELS();
		const short = Object.assign( {}, optionLabels[ name ], ext?.optionLabels );
		const anim = 'select' === control.type && ANIMATED.includes( name );
		// [ value, label, colour, tile ]: a motion's options carry their tile.
		const options = optionsOf( control ).map( ( [ v, l ] ) => ( anim ? [ v, short[ v ] || l, '', tileOf( v ) ] : [ v, short[ v ] || l ] ) );
		return Object.assign( base, { type: control.type, options, anim, icons: 'choose' === control.type ? anchorIcons( options ) : null } );
	}
	if ( 'number' === control.type || 'slider' === control.type ) {
		const range = 'slider' === control.type ? ( control.range && ( control.range[ unit( control ) ] || Object.values( control.range )[ 0 ] ) ) || {} : control;
		const slider = 'slider' === control.type;
		return Object.assign( base, {
			type: 'number',
			slider,
			// A track beside it: a slider, or a number with a short range.
			track: slider || ( undefined !== range.min && undefined !== range.max && range.max - range.min <= 400 ),
			unit: unit( control ),
			min: range.min,
			max: range.max,
			step: range.step || ( 'slider' === control.type ? 1 : 'any' ),
			number: 'slider' === control.type ? ( base.value && base.value.size ) : base.value,
		} );
	}
	if ( 'switcher' === control.type ) {
		switchChoices ??= SWITCH_CHOICES();
		const yes = control.return_value || 'yes';
		if ( switchChoices[ name ] ) {
			// Its description speaks of the switch ("Off draws it again…"): not of these words.
			return Object.assign( base, { type: 'select', value: yes === base.value ? yes : '', options: [ [ yes, switchChoices[ name ][ 0 ] ], [ '', switchChoices[ name ][ 1 ] ] ], help: '' } );
		}
		return Object.assign( base, { type: 'switch', on: ( control.return_value || 'yes' ) === base.value, yes: control.return_value || 'yes' } );
	}
	return Object.assign( base, { type: control.type } );
}

/** The Text Effects row: Off (a plain Appear) or how the text splits. */
function textfx( container ) {
	const type = get( container, 'scrolyn_type' );
	if ( ! [ 'reveal', 'split' ].includes( type ) ) return null;
	const split = optionsOf( controlsOf( container ).scrolyn_split_by );
	const seen = new Set();
	return {
		name: '@textfx',
		type: 'select',
		label: __( 'Text Effects', 'scrolyn' ),
		value: 'split' === type ? String( get( container, 'scrolyn_split_by' ) || 'words' ) : '',
		options: [ [ '', __( 'Off', 'scrolyn' ) ] ].concat( split.filter( ( [ v ] ) => ! seen.has( v ) && seen.add( v ) ) ),
	};
}

/**
 * The rows for a list of control names: pairs joined, hidden ones left out.
 *
 * @param {Object}   container
 * @param {string[]} names
 */
export function rows( container, names ) {
	const out = [];
	for ( let i = 0; i < names.length; i++ ) {
		const name = names[ i ];
		if ( rowHidden( container, name ) ) continue;
		if ( '@repeat' === name ) {
			out.push( { name, type: 'repeat', label: __( 'Repeat', 'scrolyn' ), help: __( 'Off plays it once. Loop starts it over each time; Alternate plays it forward, then back.', 'scrolyn' ) } );
			continue;
		}
		if ( '@textfx' === name ) {
			const r = textfx( container );
			if ( r ) out.push( r );
			continue;
		}
		if ( '@' === String( name ?? '' )[ 0 ] ) {
			// A row with no control, an extension's (registerField).
			const ext = fieldFor( name, undefined );
			const r = ext && 'function' === typeof ext.row ? ext.row( container, name, undefined ) : null;
			if ( r ) out.push( Object.assign( { name }, r, { type: ext.type || r.type } ) );
			continue;
		}
		const r = row( container, name );
		if ( ! r ) continue;

		// X and Y: one row.
		const twin = name.endsWith( '_x' ) ? name.slice( 0, -2 ) + '_y' : null;
		const next = twin && names[ i + 1 ] === twin && ! rowHidden( container, twin ) ? row( container, twin ) : null;
		if ( next && 'number' === r.type && 'number' === next.type ) {
			out.push( { type: 'pair', name, label: r.label.replace( /\s+X$/, '' ), a: r, b: next } );
			i++;
			continue;
		}
		out.push( r );
	}
	return out;
}

/** The groups of an editor, empty ones dropped. */
export function groups( container, spec ) {
	return spec.map( ( [ head, names ] ) => ( { head, rows: rows( container, names ) } ) ).filter( ( g ) => g.rows.length );
}

/** What a number field writes: a number, '' when emptied; a slider keeps its unit. */
export function numberValue( r, text ) {
	const raw = String( text ).trim().replace( /[^0-9.eE+-]/g, '' );
	const n = '' === raw ? '' : Number( raw );
	if ( '' !== n && ! Number.isFinite( n ) ) return undefined;
	let v = n;
	if ( '' !== v && Number.isFinite( Number( r.min ) ) ) v = Math.max( Number( r.min ), v );
	if ( '' !== v && Number.isFinite( Number( r.max ) ) ) v = Math.min( Number( r.max ), v );
	if ( r.slider ) {
		// A plain copy: `r.value` comes from the panel's Alpine state, and its
		// nested `sizes: []` would be written as an Alpine proxy, which
		// Elementor's structuredClone() refuses, breaking every later write.
		const was = r.value && 'object' === typeof r.value ? JSON.parse( JSON.stringify( r.value ) ) : {};
		return Object.assign( was, { unit: was.unit || r.unit || 'px', size: v } );
	}
	return v;
}
