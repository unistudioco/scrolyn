/**
 * Motion presets: finished looks, each a handful of the settings an effect
 * already has (no setting of their own). Picking one writes them in one undo
 * step. Every value is one of its control's own options.
 *
 * Registered with the panel's registry like Scrolyn Pro's (its Parallax,
 * the site's saved presets): registry.js registerPreset().
 *
 * Ported from ns-framework assets/src/js/motion-editor/presets.js
 * (@62ac893); Parallax (a Scroll Keyframes recipe) is Scrolyn Pro's.
 */
import { __ } from '../lib/i18n.js';
import { definePresetGroup, registerPreset } from './registry.js';

export function registerFreePresets() {
	definePresetGroup( 'appear', __( 'Appear', 'scrolyn' ) );
	definePresetGroup( 'loop', __( 'Loop', 'scrolyn' ) );
	definePresetGroup( 'interaction', __( 'Interaction', 'scrolyn' ) );
	definePresetGroup( 'scroll', __( 'Scroll', 'scrolyn' ) );

	registerPreset( 'appear', { label: __( 'Soft rise', 'scrolyn' ), icon: 'rise-up', values: { scrolyn_type: 'reveal', scrolyn_effect: 'fade-up', scrolyn_duration: 0.9, scrolyn_ease: 'smooth' } } );
	registerPreset( 'appear', { label: __( 'Blur in', 'scrolyn' ), icon: 'blur', values: { scrolyn_type: 'reveal', scrolyn_effect: 'blur-in', scrolyn_duration: 0.8, scrolyn_ease: 'smooth' } } );
	registerPreset( 'appear', { label: __( 'Pop', 'scrolyn' ), icon: 'fade', values: { scrolyn_type: 'reveal', scrolyn_effect: 'pop', scrolyn_duration: 0.6, scrolyn_ease: 'overshoot' } } );
	registerPreset( 'appear', { label: __( 'Words rise', 'scrolyn' ), icon: 'text-effects', values: { scrolyn_type: 'split', scrolyn_split_by: 'words', scrolyn_effect: 'fade-up', scrolyn_stagger: 'yes', scrolyn_stagger_duration: 0.06 } } );
	registerPreset( 'loop', { label: __( 'Gentle float', 'scrolyn' ), icon: 'loop', values: { scrolyn_loop_on: 'yes', scrolyn_loop: 'float' } } );
	registerPreset( 'loop', { label: __( 'Pulse', 'scrolyn' ), icon: 'loop', values: { scrolyn_loop_on: 'yes', scrolyn_loop: 'pulse' } } );
	registerPreset( 'interaction', { label: __( 'Lift on hover', 'scrolyn' ), icon: 'hover-click', values: { scrolyn_interaction: 'hover', scrolyn_interaction_effect: 'lift' } } );
	registerPreset( 'interaction', { label: __( 'Grow on hover', 'scrolyn' ), icon: 'hover-click', values: { scrolyn_interaction: 'hover', scrolyn_interaction_effect: 'grow' } } );
	registerPreset( 'scroll', { label: __( 'Stick to the top', 'scrolyn' ), icon: 'sticky', values: { scrolyn_sticky: 'yes', scrolyn_sticky_offset: 0 } } );
}
