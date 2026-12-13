/**
 * The Motion panel's markup helpers: buttons, its own select, the row of a
 * setting. Each view's template is a string of Alpine markup built from
 * these; Scrolyn Pro's views use the same ones (`scrolyn.panel.ui`),
 * so they look and behave like the panel's own.
 *
 * Words go into markup through `t()` (text, attribute values) or `q()` (a
 * string literal inside an Alpine expression), never raw: a translation
 * may hold quotes.
 *
 * Ported from ns-framework assets/src/js/motion-editor/index.js
 * (@62ac893): btn(), CARET, SELECT(), the FIELD and ROWS templates. The
 * device, media, icon, keyframes and colour-with-Global-Colors rows are
 * Scrolyn Pro's (registry.js registerField).
 */
import { __ } from '../lib/i18n.js';
import { icon } from './icons.js';
import { fieldTemplates } from './registry.js';

/** HTML-escaped text. */
export const esc = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );

/** Words for markup: text or an attribute value. */
export const t = esc;

/** Words as a string literal inside an Alpine expression (in an attribute). */
export const q = ( s ) => esc( JSON.stringify( String( s ?? '' ) ) );

/**
 * An icon button.
 *
 * @param {string} name  The icon.
 * @param {string} label Its accessible name (already escaped), or '' when `attrs` binds one.
 * @param {string} [attrs] More attributes (Alpine).
 * @param {string} [cls]   More classes.
 */
export function btn( name, label, attrs = '', cls = '' ) {
	const named = label ? `aria-label="${ label }" title="${ label }"` : '';
	return `<button type="button" class="scrolyn-panel__btn ${ cls }" ${ named } ${ attrs }>${ icon( name ) }</button>`;
}

/**
 * The Pro marker (D-59): a small gradient crown, drawn by CSS (.scrolyn-panel__pro)
 * and named "Pro" for assistive technology and for the panel's tip. Text is
 * never part of it.
 */
export const PRO_MARK = () => {
	const name = t( __( 'Pro', 'scrolyn' ) );
	return `<span class="scrolyn-panel__pro" role="img" aria-label="${ name }" title="${ name }"></span>`;
};

/**
 * The "Soon" marker, for the one Pro entry that does not exist yet: quiet
 * text where the others show the crown, named "Coming soon to Scrolyn Pro"
 * for assistive technology and for the panel's tip (the visible word is part
 * of that name).
 */
export const SOON_MARK = () => {
	const name = t( __( 'Coming soon to Scrolyn Pro', 'scrolyn' ) );
	return `<span class="scrolyn-panel__soon" role="img" aria-label="${ name }" title="${ name }">${ t( __( 'Soon', 'scrolyn' ) ) }</span>`;
};

export const CARET = '<svg class="scrolyn-panel__caret" width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M2 3.5 5 6.5 8 3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';

/**
 * A select: a button that opens the panel's own listbox (openSelect()),
 * not the browser's. Its arguments are Alpine expressions.
 *
 * @param {string} list  The options, as [ value, label ] pairs.
 * @param {string} value The current value.
 * @param {string} pick  What runs with the picked value `v`.
 * @param {string} label Its accessible name.
 * @param {string} [cls] More classes.
 */
export function SELECT( list, value, pick, label, cls = '' ) {
	const opens = `openSelect( $event, ${ list }, ${ value }, ( v, el ) => { ${ pick } } )`;
	return `<button type="button" class="scrolyn-panel__fld scrolyn-panel__select ${ cls }" aria-haspopup="listbox" :aria-label="${ label }" @click="${ opens }" @keydown.down.prevent="${ opens }" @keydown.up.prevent="${ opens }"><span class="scrolyn-panel__select-text" x-text="optionLabel( ${ list }, ${ value } )"></span>${ CARET }</button>`;
}

/** A row's control, by its type (one template; Alpine picks the branch). */
export function FIELD() {
	const none = t( __( 'None', 'scrolyn' ) );
	const repeats = [
		[ 'off', 'none', t( __( 'Off', 'scrolyn' ) ) ],
		[ 'loop', 'loop', t( __( 'Loop', 'scrolyn' ) ) ],
		[ 'alternate', 'alternate', t( __( 'Alternate', 'scrolyn' ) ) ],
	];
	return `
	<template x-if="( r.type === 'select' && ! r.anim ) || r.type === 'ease'">
		<div class="scrolyn-panel__ctl">
			${ SELECT( 'r.options', 'r.value', 'set( r, v )', 'r.label' ) }
			<template x-if="r.type === 'ease'">${ btn( 'wave-sine', t( __( 'See the curve', 'scrolyn' ) ), '@click="openEase( r.name )"', 'scrolyn-panel__btn--box' ) }</template>
		</div>
	</template>
	<template x-if="r.type === 'choose'">
		<div class="scrolyn-panel__ctl"><div class="scrolyn-panel__seg" role="group" :aria-label="r.label">
			<template x-for="o in r.options" :key="o[0]">
				<button type="button" :class="{ 'is-on': String( r.value ) === String( o[0] ) }" :aria-pressed="String( r.value ) === String( o[0] )" :aria-label="o[1]" :title="o[1]" @click="set( r, String( r.value ) === String( o[0] ) ? '' : o[0] )" x-html="r.icons ? ico( r.icons[ o[0] ] ) : txt( o[1] )"></button>
			</template>
		</div></div>
	</template>
	<template x-if="r.type === 'number'">
		<div class="scrolyn-panel__ctl">
			<label class="scrolyn-panel__fld scrolyn-panel__fld--input" :class="{ 'scrolyn-panel__fld--short': r.track }"><input type="text" inputmode="decimal" :aria-label="r.label" :value="r.number ?? ''" :placeholder="r.placeholder || ''" @change="setNumber( r, $event.target.value )" @keydown.enter="$event.target.blur()" @keydown.up.prevent="nudge( r, 1, $event )" @keydown.down.prevent="nudge( r, -1, $event )"><span class="scrolyn-panel__unit" x-text="r.unit"></span></label>
			<template x-if="r.track">
				<input class="scrolyn-panel__range" type="range" :min="r.min ?? 0" :max="r.max ?? 100" :step="r.step === 'any' ? 0.01 : r.step" :value="'' === r.number || null == r.number ? ( r.rest ?? ( '' !== ( r.placeholder ?? '' ) && isFinite( r.placeholder ) ? r.placeholder : null ) ?? r.min ?? 0 ) : r.number" :aria-label="r.label" @input="follow( $event.target )" @change="setNumber( r, $event.target.value )">
			</template>
		</div>
	</template>
	<template x-if="r.type === 'pair'">
		<div class="scrolyn-panel__ctl">
			<label class="scrolyn-panel__fld scrolyn-panel__fld--input"><input type="text" inputmode="decimal" :aria-label="r.a.label" :value="r.a.number ?? ''" :placeholder="r.a.placeholder || ''" @change="setNumber( r.a, $event.target.value )" @keydown.enter="$event.target.blur()"><span class="scrolyn-panel__unit">X</span></label>
			<label class="scrolyn-panel__fld scrolyn-panel__fld--input"><input type="text" inputmode="decimal" :aria-label="r.b.label" :value="r.b.number ?? ''" :placeholder="r.b.placeholder || ''" @change="setNumber( r.b, $event.target.value )" @keydown.enter="$event.target.blur()"><span class="scrolyn-panel__unit">Y</span></label>
		</div>
	</template>
	<template x-if="r.type === 'select' && r.anim">
		<div class="scrolyn-panel__ctl">
			<button type="button" class="scrolyn-panel__fld scrolyn-panel__select scrolyn-panel__select--tile" aria-haspopup="listbox" :aria-label="r.label" @click="openSelect( $event, r.options, r.value, ( v ) => { set( r, v ) }, { search: true } )" @keydown.down.prevent="openSelect( $event, r.options, r.value, ( v ) => { set( r, v ) }, { search: true } )">
				<template x-if="tileOfValue( r )"><i class="scrolyn-panel__tile scrolyn-panel__tile--sm" aria-hidden="true"><b :style="tileOfValue( r )"></b></i></template>
				<span class="scrolyn-panel__select-text" x-text="optionLabel( r.options, r.value )"></span>${ CARET }
			</button>
		</div>
	</template>
	<template x-if="r.type === 'switch'">
		<div class="scrolyn-panel__ctl scrolyn-panel__ctl--end"><button type="button" class="scrolyn-panel__switch" role="switch" :aria-checked="r.on" :aria-label="r.label" @click="set( r, r.on ? '' : r.yes )"><i></i></button></div>
	</template>
	<template x-if="r.type === 'text'">
		<div class="scrolyn-panel__ctl"><label class="scrolyn-panel__fld scrolyn-panel__fld--input"><input type="text" :aria-label="r.label" :value="r.value ?? ''" :placeholder="r.placeholder || ''" @change="set( r, $event.target.value )" @keydown.enter="$event.target.blur()"></label></div>
	</template>
	<template x-if="r.type === 'color'">
		<div class="scrolyn-panel__ctl"><div class="scrolyn-panel__color">
			<button type="button" class="scrolyn-panel__swatch" :class="{ 'is-own': ! r.value }" :style="r.value ? 'background:' + swatchOf( r.value ) : ''" aria-haspopup="dialog" :aria-label="r.label" @click="openColor( $event, r.value, ( v ) => { set( r, v ) } )"></button>
			<label class="scrolyn-panel__fld scrolyn-panel__fld--input"><input type="text" spellcheck="false" :aria-label="r.label" :value="r.value || ''" placeholder="${ none }" @change="set( r, colorText( $event.target.value ) )" @keydown.enter="$event.target.blur()"></label>
		</div>
			<template x-if="r.clearable && r.value">${ btn( 'x', t( __( 'Clear', 'scrolyn' ) ), '@click="set( r, \'\' )"' ) }</template></div>
	</template>
	<template x-if="r.type === 'popover'">
		<div class="scrolyn-panel__ctl scrolyn-panel__ctl--end">
			${ btn( 'customize', '', ':aria-label="r.label" :title="r.label" @click="openPop( r )"', 'scrolyn-panel__btn--box' ) }
			<template x-if="r.on">${ btn( 'reset', t( __( 'Reset', 'scrolyn' ) ), '@click="resetPop( r )"' ) }</template>
		</div>
	</template>
	<template x-if="r.type === 'repeat'">
		<div class="scrolyn-panel__ctl"><div class="scrolyn-panel__seg scrolyn-panel__seg--icons" role="group" aria-label="${ t( __( 'Repeat', 'scrolyn' ) ) }">
			${ repeats.map( ( [ v, ic, l ] ) => `<button type="button" :class="{ 'is-on': repeatMode === '${ v }' }" :aria-pressed="repeatMode === '${ v }'" aria-label="${ l }" title="${ l }" @click="setRepeat( '${ v }' )">${ icon( ic, 14 ) }</button>` ).join( '' ) }
		</div></div>
	</template>
	<template x-if="r.type === 'panel'">
		<div class="scrolyn-panel__ctl"><button type="button" class="scrolyn-panel__fld scrolyn-panel__fld--link" @click="inPanel( r.name )"><span>${ t( __( 'Edit in the panel', 'scrolyn' ) ) }</span>${ icon( 'edit', 14 ) }</button></div>
	</template>
	${ fieldTemplates().map( ( f ) => `<template x-if="r.type === ${ q( f.type ) }">${ f.template }</template>` ).join( '\n' ) }`;
}

/**
 * Rows for a list of row objects (fields.js rows()).
 *
 * @param {string} source An Alpine expression giving the rows.
 */
export function ROWS( source ) {
	return `
	<template x-for="r in ${ source }" :key="r.name">
		<div class="scrolyn-panel__row" :class="{ 'scrolyn-panel__row--pair': r.type === 'pair', 'scrolyn-panel__row--block': !! r.block }">
			<span class="scrolyn-panel__label"><span x-text="r.label"></span><template x-if="r.help"><button type="button" class="scrolyn-panel__help" :aria-label="${ q( __( 'About', 'scrolyn' ) + ' ' ) } + r.label" aria-describedby="scrolyn-panel-tip" @mouseenter="showHelp( $event, r.help )" @mouseleave="hideHelp()" @focus="showHelp( $event, r.help )" @blur="hideHelp()">?</button></template></span>
			${ FIELD() }
		</div>
	</template>`;
}

/** What `scrolyn.panel.ui` publishes. */
export const ui = { esc, t, q, btn, icon, CARET, select: SELECT, rows: ROWS, field: FIELD };
