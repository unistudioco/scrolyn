<?php
/**
 * Scrolyn — the Entrance tab.
 *
 * @package Scrolyn
 */

declare( strict_types = 1 );

namespace Scrolyn\Elementor;

use Elementor\Controls_Manager;
use Scrolyn\Support\Easing;

defined( 'ABSPATH' ) || exit;

/**
 * How an element arrives, and what it does once it has.
 *
 * Entrance = None, Reveal, Split Text, or Timeline (which plays its children's
 * own entrances in order, and their Then Loop with them — an animated UI
 * mock-up is one). A Reveal or Split Text starts when it scrolls into view.
 * Its look comes from the effect library (Vocabulary) and the Customize
 * popover. Then Loop keeps it moving after.
 *
 * Writes `data-scrolyn-motion` / `data-scrolyn-split`, `data-scrolyn-timeline` and
 * `data-scrolyn-loop` (assets/src/js/engine/).
 */
final class EntranceTab {

	/**
	 * Conditions reused below.
	 */
	private const ANIMATED = array( 'scrolyn_type' => array( 'reveal', 'split' ) );

	/**
	 * When an entrance may start. 'view' is the only start Scrolyn offers
	 * itself; an extension may hand back the others through the
	 * `scrolyn_entrance_starts` filter (Module::entrance_start()):
	 *   intro  after the page intro has cleared (the engine's `intro` key)
	 *   stage  when its item becomes active — the extension's host plays it,
	 *          so Scrolyn writes no entrance attribute for it
	 */
	public const STARTS = array( 'view', 'intro', 'stage' );

	/**
	 * Add the tab's controls (the tab itself is opened by Module).
	 *
	 * There is no Starts When control: an entrance starts when it is scrolled
	 * into view, the one start Scrolyn has. An extension that adds starts
	 * adds the control (`scrolyn_starts`) through `scrolyn_register_controls`.
	 *
	 * @param \Elementor\Controls_Stack $element The control stack being built.
	 */
	public function register( $element ): void {
		$element->add_control(
			'scrolyn_type',
			array(
				'label'   => esc_html__( 'Entrance', 'scrolyn' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => self::types(),
			)
		);

		$this->register_effect( $element );
		$this->register_timing( $element );
		$this->register_timeline( $element );
		$this->register_loop( $element );
	}

	/**
	 * The Entrance choices.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		$types = array(
			''         => esc_html__( 'None', 'scrolyn' ),
			'reveal'   => esc_html__( 'Reveal', 'scrolyn' ),
			'split'    => esc_html__( 'Split Text', 'scrolyn' ),
			'timeline' => esc_html__( 'Timeline (sequence children)', 'scrolyn' ),
		);

		/**
		 * The Entrance choices, value => label.
		 *
		 * An extension adds a type of its own here and writes its attributes
		 * through `scrolyn_resolve`; its controls go in through
		 * `scrolyn_register_controls`. With the extension switched off, an
		 * element that stored its type writes no entrance and stays visible.
		 *
		 * @param array<string, string> $types Value => label.
		 */
		return self::choices( apply_filters( 'scrolyn_entrance_types', $types ), $types );
	}

	/**
	 * A filtered SELECT option list: value => label, labels escaped, or the
	 * list before the filter when an extension returned something else.
	 *
	 * @param mixed                 $filtered What the filter returned.
	 * @param array<string, string> $fallback The list before the filter.
	 * @return array<string, string>
	 */
	private static function choices( mixed $filtered, array $fallback ): array {
		if ( ! is_array( $filtered ) ) {
			return $fallback;
		}

		$choices = array();

		foreach ( $filtered as $value => $label ) {
			if ( is_scalar( $label ) ) {
				$choices[ (string) $value ] = esc_html( (string) $label );
			}
		}

		return $choices;
	}

	/**
	 * The effect library and Split Text's own options. (Customize — tuning
	 * an effect's values — is Scrolyn Pro, D-35.)
	 *
	 * @param \Elementor\Controls_Stack $element The control stack being built.
	 */
	private function register_effect( $element ): void {
		$groups = array();

		foreach ( Vocabulary::grouped_options() as $group => $args ) {
			$groups[ 'group-' . $group ] = $args;
		}

		$options = Vocabulary::options();

		$element->add_control(
			'scrolyn_effect',
			array(
				'label'     => esc_html__( 'Effect', 'scrolyn' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'fade-up',
				'options'   => $options,
				'groups'    => $groups,
				'condition' => self::ANIMATED,
			)
		);

		$element->add_control(
			'scrolyn_split_by',
			array(
				'label'     => esc_html__( 'Split By', 'scrolyn' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'words,lines',
				'options'   => array(
					'words,lines' => esc_html__( 'Words + Lines', 'scrolyn' ),
					'words'       => esc_html__( 'Words', 'scrolyn' ),
					'lines'       => esc_html__( 'Lines', 'scrolyn' ),
					'chars'       => esc_html__( 'Characters', 'scrolyn' ),
				),
				'condition' => array( 'scrolyn_type' => 'split' ),
			)
		);

		$element->add_control(
			'scrolyn_split_mask',
			array(
				'label'       => esc_html__( 'Mask Each', 'scrolyn' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''      => esc_html__( 'Off', 'scrolyn' ),
					'lines' => esc_html__( 'Line', 'scrolyn' ),
					'words' => esc_html__( 'Word', 'scrolyn' ),
					'chars' => esc_html__( 'Character', 'scrolyn' ),
				),
				'description' => esc_html__(
					'Each piece slides out from behind its own edge, the classic editorial reveal. Pair it with Fade Up or Offset Y.',
					'scrolyn'
				),
				'condition'   => array( 'scrolyn_type' => 'split' ),
			)
		);
	}

	/**
	 * Duration, delay, easing, how often it plays, and who it moves.
	 *
	 * @param \Elementor\Controls_Stack $element The control stack being built.
	 */
	private function register_timing( $element ): void {
		$element->add_control(
			'scrolyn_duration',
			array(
				'label'     => esc_html__( 'Duration (s)', 'scrolyn' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 0.8,
				'min'       => 0.1,
				'max'       => 5,
				'step'      => 0.1,
				'condition' => self::ANIMATED,
			)
		);

		$element->add_control(
			'scrolyn_delay',
			array(
				'label'       => esc_html__( 'Delay (s)', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 10,
				'step'        => 0.05,
				'placeholder' => '0',
				'condition'   => self::ANIMATED,
			)
		);

		$element->add_control(
			'scrolyn_ease',
			array(
				'label'     => esc_html__( 'Easing', 'scrolyn' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array( '' => esc_html__( 'Default', 'scrolyn' ) ) + Easing::options(),
				'condition' => self::ANIMATED,
			)
		);

		$element->add_control(
			'scrolyn_plays',
			array(
				'label'     => esc_html__( 'Plays', 'scrolyn' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'once',
				'options'   => array(
					'once'    => esc_html__( 'Once', 'scrolyn' ),
					'every'   => esc_html__( 'Every time it enters', 'scrolyn' ),
					'reverse' => esc_html__( 'And reverses when it leaves', 'scrolyn' ),
				),
				'condition' => self::ANIMATED,
			)
		);

		$element->add_control(
			'scrolyn_selector',
			array(
				'label'       => esc_html__( 'Target Selector', 'scrolyn' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '.some-child-class',
				'description' => esc_html__(
					'Animate a nested child instead of this element itself. Leave empty to animate this element (or, with Stagger on, its direct children).',
					'scrolyn'
				),
				'ai'          => array( 'active' => false ),
				'condition'   => array( 'scrolyn_type' => 'reveal' ),
			)
		);

		$element->add_control(
			'scrolyn_stagger',
			array(
				'label'        => esc_html__( 'Stagger', 'scrolyn' ),
				'type'         => Controls_Manager::POPOVER_TOGGLE,
				'return_value' => 'yes',
				'description'  => esc_html__(
					'Reveal: animate the direct children (or every Target Selector match) one after another. Split Text: the pieces one after another.',
					'scrolyn'
				),
				'condition'    => self::ANIMATED,
			)
		);

		$element->start_popover();

		$element->add_control(
			'scrolyn_stagger_duration',
			array(
				'label'     => esc_html__( 'Stagger (s)', 'scrolyn' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 0.12,
				'min'       => 0,
				'max'       => 2,
				'step'      => 0.01,
				'condition' => self::ANIMATED + array( 'scrolyn_stagger' => 'yes' ),
			)
		);

		$element->end_popover();

		$element->add_control(
			'scrolyn_position',
			array(
				'label'       => esc_html__( 'Sequence Position', 'scrolyn' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '<, +=0.2, 0',
				'description' => esc_html__(
					'Only inside a Timeline parent — when this element starts in its sequence. Leave empty to follow the one before.',
					'scrolyn'
				),
				'ai'          => array( 'active' => false ),
				'condition'   => self::ANIMATED,
			)
		);
	}

	/**
	 * Timeline: plays its children's entrances in order.
	 *
	 * @param \Elementor\Controls_Stack $element The control stack being built.
	 */
	private function register_timeline( $element ): void {
		$only = array( 'scrolyn_type' => 'timeline' );

		$element->add_control(
			'scrolyn_timeline_notice',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- a translatable string cannot be split.
					'Plays this element\'s children in order: give each child its own Reveal or Split Text; its Delay is the gap after the one before, or its Sequence Position decides when it starts (seconds from the start).',
					'scrolyn'
				),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
				'condition'       => $only,
			)
		);

		// Opens the Timeline dock under the canvas (assets/src/js/editor/dock/).
		// The Motion panel's summary hears the same button and opens the panel
		// with it, so the dock follows.
		$element->add_control(
			'scrolyn_timeline_dock',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<button type="button" class="elementor-button scrolyn-dock-open" data-scrolyn-timeline-open>' // kses-exempt -- panel-only button.
					. esc_html__( 'Open Timeline Editor', 'scrolyn' )
					. '</button>',
				'content_classes' => 'scrolyn-dock-open-wrap',
				'condition'       => $only,
			)
		);

		// The dock's named markers on its ruler: `[{"t":1.2,"name":"Click"}]`
		// (seconds, in time order, names up to 40 characters), '' for none.
		// Editor-only: nothing reads them on the page, so a change never
		// re-renders the element. Stored data: the key and the format are kept.
		$element->add_control(
			'scrolyn_timeline_markers',
			array(
				'type'        => Controls_Manager::HIDDEN,
				'default'     => '',
				'render_type' => 'none',
			)
		);

		$element->add_control(
			'scrolyn_timeline_trigger',
			array(
				'label'       => esc_html__( 'Trigger', 'scrolyn' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'autoplay',
				'options'     => self::timeline_triggers(),
				'description' => esc_html__( 'Autoplay: as the page opens. In View: as it comes on screen.', 'scrolyn' ),
				'condition'   => $only,
			)
		);

		$element->add_control(
			'scrolyn_timeline_visible_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- a translatable string cannot be split.
					'Plays from the start each time it comes into view, or its Tab, Accordion item, Swapper slide, Popup or Offcanvas opens, and pauses while it cannot be seen.',
					'scrolyn'
				),
				'content_classes' => 'elementor-descriptor',
				'condition'       => $only + array( 'scrolyn_timeline_trigger' => 'visible' ),
			)
		);

		$element->add_control(
			'scrolyn_timeline_replay',
			array(
				'label'       => esc_html__( 'Replays', 'scrolyn' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''      => esc_html__( 'Every time it shows', 'scrolyn' ),
					'first' => esc_html__( 'First time only', 'scrolyn' ),
				),
				'description' => esc_html__(
					'First time only: afterwards it carries on where it stopped, and a finished sequence stays finished.',
					'scrolyn'
				),
				'condition'   => $only + array( 'scrolyn_timeline_trigger' => 'visible' ),
			)
		);

		$element->add_control(
			'scrolyn_timeline_repeat',
			array(
				'label'       => esc_html__( 'Repeat', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => -1,
				'description' => esc_html__( '-1 = forever. A repeating Timeline pauses while out of sight.', 'scrolyn' ),
				'condition'   => $only,
			)
		);

		$repeats = array(
			array(
				'name'     => 'scrolyn_type',
				'operator' => '===',
				'value'    => 'timeline',
			),
			array(
				'name'     => 'scrolyn_timeline_repeat',
				'operator' => '!in',
				'value'    => array( 0, '0', '' ),
			),
		);

		$element->add_control(
			'scrolyn_timeline_hold',
			array(
				'label'       => esc_html__( 'Hold at End (s)', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 30,
				'step'        => 0.1,
				'placeholder' => '0',
				'description' => esc_html__(
					'How long the finished sequence stays on screen before the next round. Loops keep moving meanwhile.',
					'scrolyn'
				),
				'conditions'  => array( 'terms' => $repeats ),
			)
		);

		$element->add_control(
			'scrolyn_timeline_fade',
			array(
				'label'       => esc_html__( 'Fade Out Before Repeat (s)', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 5,
				'step'        => 0.05,
				'placeholder' => '0',
				'description' => esc_html__(
					'Fades the whole sequence out at the end of each round, so the next one starts on a clean slate.',
					'scrolyn'
				),
				'conditions'  => array(
					'terms' => array_merge(
						$repeats,
						array(
							array(
								'name'     => 'scrolyn_timeline_yoyo',
								'operator' => '!==',
								'value'    => 'yes',
							),
						)
					),
				),
			)
		);

		$element->add_control(
			'scrolyn_timeline_gap',
			array(
				'label'       => esc_html__( 'Wait Before Next Round (s)', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 30,
				'step'        => 0.1,
				'placeholder' => '0',
				'description' => esc_html__(
					'A pause after each round has ended (and faded out) before the next one starts.',
					'scrolyn'
				),
				'conditions'  => array( 'terms' => $repeats ),
			)
		);

		$element->add_control(
			'scrolyn_timeline_yoyo',
			array(
				'label'     => esc_html__( 'Alternate', 'scrolyn' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => '',
				'condition' => $only,
			)
		);

		$element->add_control(
			'scrolyn_timeline_delay',
			array(
				'label'     => esc_html__( 'Delay (s)', 'scrolyn' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 0,
				'min'       => 0,
				'condition' => $only,
			)
		);

		$element->add_control(
			'scrolyn_timeline_reduced',
			array(
				'label'       => esc_html__( 'Reduced Motion', 'scrolyn' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''     => esc_html__( 'Show at once', 'scrolyn' ),
					'fade' => esc_html__( 'Fade only', 'scrolyn' ),
					'play' => esc_html__( 'Play as designed', 'scrolyn' ),
				),
				'description' => esc_html__(
					'For visitors who ask for less motion. Fade only: same order and timing, nothing moves. Play as designed: for essential motion.',
					'scrolyn'
				),
				'condition'   => $only,
			)
		);
	}

	/**
	 * How a Timeline may start.
	 *
	 * @return array<string, string>
	 */
	public static function timeline_triggers(): array {
		$triggers = array(
			'autoplay' => esc_html__( 'Autoplay', 'scrolyn' ),
			'visible'  => esc_html__( 'In View', 'scrolyn' ),
		);

		/**
		 * How a Timeline may start, value => label. Scrolyn plays
		 * 'autoplay' (on page load) and 'visible' (in view).
		 *
		 * An extension that adds a trigger here also registers its runtime
		 * (`scrolyn.timelines.extend( { triggers } )`) and writes the
		 * trigger's key into `data-scrolyn-timeline` through `scrolyn_resolve`.
		 * With the extension switched off, the Timeline starts on page load,
		 * so nothing stays in its start pose, unseen.
		 *
		 * @param array<string, string> $triggers Value => label.
		 */
		return self::choices( apply_filters( 'scrolyn_timeline_triggers', $triggers ), $triggers );
	}

	/**
	 * Then Loop: an idle motion that keeps going after the entrance.
	 *
	 * @param \Elementor\Controls_Stack $element The control stack being built.
	 */
	private function register_loop( $element ): void {
		$element->add_control(
			'scrolyn_loop_on',
			array(
				'label'        => esc_html__( 'Loop', 'scrolyn' ),
				'type'         => Controls_Manager::POPOVER_TOGGLE,
				'return_value' => 'yes',
				'description'  => esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- a translatable string cannot be split.
					'Keeps moving after the entrance, and pauses while off screen — for floating shapes, badges and glows. Inside a Timeline it starts as its element arrives.',
					'scrolyn'
				),
				'separator'    => 'before',
			)
		);

		$element->start_popover();

		$on = array( 'scrolyn_loop_on' => 'yes' );

		$element->add_control(
			'scrolyn_loop',
			array(
				'label'     => esc_html__( 'Motion', 'scrolyn' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'float',
				'options'   => self::loop_options(),
				'groups'    => self::loop_groups(),
				'condition' => $on,
			)
		);

		$element->add_control(
			'scrolyn_loop_shine',
			array(
				'label'       => esc_html__( 'Shine Color', 'scrolyn' ),
				'type'        => Controls_Manager::COLOR,
				'description' => esc_html__( 'The band that sweeps across — a light tint on a dark block, a dark one on a light block.', 'scrolyn' ),
				'selectors'   => array( '{{WRAPPER}}' => '--scrolyn-shimmer-color: {{VALUE}};' ),
				'condition'   => $on + array( 'scrolyn_loop' => 'shimmer' ),
			)
		);

		$element->add_control(
			'scrolyn_loop_duration',
			array(
				'label'     => esc_html__( 'Cycle (s)', 'scrolyn' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 4,
				'min'       => 0.2,
				'max'       => 60,
				'step'      => 0.1,
				'condition' => $on,
			)
		);

		$element->add_control(
			'scrolyn_loop_amount',
			array(
				'label'     => esc_html__( 'Strength', 'scrolyn' ),
				'type'      => Controls_Manager::SLIDER,
				'default'   => array( 'size' => 5 ),
				'range'     => array(
					'px' => array(
						'min'  => 1,
						'max'  => 10,
						'step' => 1,
					),
				),
				'condition' => $on + array( 'scrolyn_loop!' => array( 'spin' ) ),
			)
		);

		$element->add_control(
			'scrolyn_loop_reverse',
			array(
				'label'        => esc_html__( 'Reverse Direction', 'scrolyn' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => $on + array( 'scrolyn_loop!' => Vocabulary::LOOPS_UNDIRECTED ),
			)
		);

		$element->add_control(
			'scrolyn_loop_gap',
			array(
				'label'       => esc_html__( 'Rest Between Cycles (s)', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 60,
				'step'        => 0.1,
				'placeholder' => '0',
				'description' => esc_html__( 'Stands still this long after each cycle — shake, wait, shake again.', 'scrolyn' ),
				'condition'   => $on,
			)
		);

		$element->add_control(
			'scrolyn_loop_count',
			array(
				'label'       => esc_html__( 'Times', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 100,
				'step'        => 1,
				'placeholder' => esc_html__( 'Forever', 'scrolyn' ),
				'description' => esc_html__( 'How many cycles it plays, then rests — 1 for a single pulse.', 'scrolyn' ),
				'condition'   => $on,
			)
		);

		$element->add_control(
			'scrolyn_loop_offset',
			array(
				'label'       => esc_html__( 'Start Offset (s)', 'scrolyn' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 30,
				'step'        => 0.05,
				'placeholder' => '0',
				'description' => esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- a translatable string cannot be split.
					'Waits this long before the first cycle, so neighbours with the same loop move one after another.',
					'scrolyn'
				),
				'condition'   => $on,
				'separator'   => 'before',
			)
		);

		$element->add_control(
			'scrolyn_loop_random',
			array(
				'label'        => esc_html__( 'Random Offset', 'scrolyn' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Adds up to one cycle at random, so a page of floating shapes never moves in step.', 'scrolyn' ),
				'condition'    => $on,
			)
		);

		$element->add_control(
			'scrolyn_loop_organic',
			array(
				'label'        => esc_html__( 'Organic', 'scrolyn' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Each cycle comes out a little different in size and pace, like something alive.', 'scrolyn' ),
				'condition'    => $on + array( 'scrolyn_loop!' => 'shimmer' ),
			)
		);

		$this->register_loop_anchor( $element, $on + array( 'scrolyn_loop!' => array( 'shimmer', 'blink', 'drift', 'float', 'orbit', 'figure8', 'shake' ) ) );

		$element->add_control(
			'scrolyn_loop_play',
			array(
				'label'       => esc_html__( 'Plays', 'scrolyn' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''            => esc_html__( 'Always', 'scrolyn' ),
					'hover-pause' => esc_html__( 'Always, paused on hover', 'scrolyn' ),
					'hover'       => esc_html__( 'Only while hovered', 'scrolyn' ),
				),
				'description' => esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- a translatable string cannot be split.
					'Inside a Timeline the loop follows the Timeline instead. Touch screens have no hover: Only While Hovered stays still there.',
					'scrolyn'
				),
				'condition'   => $on,
				'separator'   => 'before',
			)
		);

		if ( 'container' === $element->get_name() ) {
			$element->add_control(
				'scrolyn_loop_wave',
				array(
					'label'        => esc_html__( 'Wave Through Children', 'scrolyn' ),
					'type'         => Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => '',
					'description'  => esc_html__(
						// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- a translatable string cannot be split.
						'Moves each child instead of the container, one after another — three typing dots from one setting.',
						'scrolyn'
					),
					'condition'    => $on,
					'separator'    => 'before',
				)
			);

			$element->add_control(
				'scrolyn_loop_wave_delay',
				array(
					'label'     => esc_html__( 'Delay Between (s)', 'scrolyn' ),
					'type'      => Controls_Manager::NUMBER,
					'default'   => 0.15,
					'min'       => 0,
					'max'       => 10,
					'step'      => 0.05,
					'condition' => $on + array( 'scrolyn_loop_wave' => 'yes' ),
				)
			);
		}

		$element->end_popover();
	}

	/**
	 * The Then Loop motions, flat — for the control's options and validation.
	 *
	 * @return array<string, string>
	 */
	public static function loop_options(): array {
		$options = array();

		foreach ( self::loop_groups() as $group ) {
			$options += $group['options'];
		}

		return $options;
	}

	/**
	 * The Then Loop motions, grouped as the dropdown shows them.
	 *
	 * @return array<string, array{label: string, options: array<string, string>}>
	 */
	private static function loop_groups(): array {
		return array(
			'group-drift'     => array(
				'label'   => esc_html__( 'Drift', 'scrolyn' ),
				'options' => array(
					'float'   => esc_html__( 'Float', 'scrolyn' ),
					'drift'   => esc_html__( 'Drift', 'scrolyn' ),
					'orbit'   => esc_html__( 'Orbit', 'scrolyn' ),
					'figure8' => esc_html__( 'Figure 8', 'scrolyn' ),
					'bob'     => esc_html__( 'Bob', 'scrolyn' ),
				),
			),
			'group-scale'     => array(
				'label'   => esc_html__( 'Scale', 'scrolyn' ),
				'options' => array(
					'pulse'     => esc_html__( 'Pulse', 'scrolyn' ),
					'breathe'   => esc_html__( 'Breathe', 'scrolyn' ),
					'heartbeat' => esc_html__( 'Heartbeat', 'scrolyn' ),
					'jelly'     => esc_html__( 'Jelly', 'scrolyn' ),
				),
			),
			'group-rotate'    => array(
				'label'   => esc_html__( 'Rotate', 'scrolyn' ),
				'options' => array(
					'spin'   => esc_html__( 'Spin', 'scrolyn' ),
					'wiggle' => esc_html__( 'Wiggle', 'scrolyn' ),
					'swing'  => esc_html__( 'Swing', 'scrolyn' ),
					'rock'   => esc_html__( 'Rock', 'scrolyn' ),
					'tilt'   => esc_html__( 'Tilt 3D', 'scrolyn' ),
				),
			),
			'group-attention' => array(
				'label'   => esc_html__( 'Attention', 'scrolyn' ),
				'options' => array(
					'shake'  => esc_html__( 'Shake', 'scrolyn' ),
					'bounce' => esc_html__( 'Bounce', 'scrolyn' ),
					'tada'   => esc_html__( 'Tada', 'scrolyn' ),
				),
			),
			'group-skeleton'  => array(
				'label'   => esc_html__( 'Skeleton Loading', 'scrolyn' ),
				'options' => array(
					'blink'   => esc_html__( 'Blink (pulse)', 'scrolyn' ),
					'shimmer' => esc_html__( 'Shimmer', 'scrolyn' ),
				),
			),
		);
	}

	/**
	 * Anchor Point: where Swing, Wiggle, Spin and the scales pivot.
	 *
	 * @param \Elementor\Controls_Stack $element   The control stack being built.
	 * @param array<string, mixed>      $condition When the motion turns or scales.
	 */
	private function register_loop_anchor( $element, array $condition ): void {
		$element->add_control(
			'scrolyn_loop_origin_x',
			array(
				'label'     => esc_html__( 'X Anchor Point', 'scrolyn' ),
				'type'      => Controls_Manager::CHOOSE,
				'default'   => '',
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'scrolyn' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'scrolyn' ),
						'icon'  => 'eicon-h-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'scrolyn' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'condition' => $condition,
			)
		);

		$element->add_control(
			'scrolyn_loop_origin_y',
			array(
				'label'       => esc_html__( 'Y Anchor Point', 'scrolyn' ),
				'type'        => Controls_Manager::CHOOSE,
				'default'     => '',
				'options'     => array(
					'top'    => array(
						'title' => esc_html__( 'Top', 'scrolyn' ),
						'icon'  => 'eicon-v-align-top',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'scrolyn' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'bottom' => array(
						'title' => esc_html__( 'Bottom', 'scrolyn' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'description' => esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- a translatable string cannot be split.
					'Where it turns and grows from. Empty keeps the motion\'s own: Swing hangs from the top, Rock and Bounce stand on the bottom.',
					'scrolyn'
				),
				'condition'   => $condition,
			)
		);
	}

	/**
	 * Then Loop's options beyond the motion itself, as DSL parts — what
	 * engine/loop.js reads besides type, duration and amount.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 * @param string               $loop     The loop type.
	 * @param bool                 $wave     Whether it waves through the children.
	 * @return array<int, string>
	 */
	private static function loop_extra_parts( array $settings, string $loop, bool $wave ): array {
		$parts  = array();
		$number = static fn( string $key, float $max ): float => max( 0.0, min( $max, (float) ( $settings[ $key ] ?? 0 ) ) );

		if ( 'yes' === ( $settings['scrolyn_loop_reverse'] ?? '' ) && ! Vocabulary::loop_undirected( $loop ) ) {
			$parts[] = 'reverse: true';
		}

		foreach ( array(
			'gap'    => array( 'scrolyn_loop_gap', 60.0 ),
			'offset' => array( 'scrolyn_loop_offset', 30.0 ),
		) as $part => [ $key, $max ] ) {
			$value = $number( $key, $max );

			if ( $value > 0 ) {
				$parts[] = $part . ': ' . Vocabulary::number( $value );
			}
		}

		if ( 'yes' === ( $settings['scrolyn_loop_random'] ?? '' ) ) {
			$parts[] = 'random: true';
		}

		if ( 'yes' === ( $settings['scrolyn_loop_organic'] ?? '' ) && 'shimmer' !== $loop ) {
			$parts[] = 'organic: true';
		}

		$h = array(
			'left'   => '0%',
			'center' => '50%',
			'right'  => '100%',
		)[ (string) ( $settings['scrolyn_loop_origin_x'] ?? '' ) ] ?? '';
		$v = array(
			'top'    => '0%',
			'center' => '50%',
			'bottom' => '100%',
		)[ (string) ( $settings['scrolyn_loop_origin_y'] ?? '' ) ] ?? '';

		if ( '' !== $h ) {
			$parts[] = "originX: '" . $h . "'";
		}

		if ( '' !== $v ) {
			$parts[] = "originY: '" . $v . "'";
		}

		$play = (string) ( $settings['scrolyn_loop_play'] ?? '' );

		if ( in_array( $play, array( 'hover', 'hover-pause' ), true ) ) {
			$parts[] = "play: '" . $play . "'";
		}

		if ( $wave ) {
			$parts[] = 'wave: ' . Vocabulary::number( $number( 'scrolyn_loop_wave_delay', 10.0 ) );
		}

		return $parts;
	}

	/**
	 * The loop this element plays after its entrance, or '' — the Motion
	 * chosen under Then Loop, while Then Loop is on. A loop nobody knows (one
	 * from an extension that is switched off) plays nothing.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 */
	public static function loop_type( array $settings ): string {
		if ( 'yes' !== ( $settings['scrolyn_loop_on'] ?? '' ) ) {
			return '';
		}

		$loop = (string) ( $settings['scrolyn_loop'] ?? 'float' );

		return null !== Vocabulary::loop( $loop ) ? $loop : '';
	}

	/**
	 * Whether the loop moves the Container's children, one after another,
	 * instead of the Container.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 */
	public static function loop_wave( array $settings ): bool {
		return '' !== self::loop_type( $settings ) && 'yes' === ( $settings['scrolyn_loop_wave'] ?? '' );
	}

	/**
	 * The properties Then Loop moves on the element itself — for Conflicts.
	 * None when it waves through the children: they move, not the element.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 * @return array<int, string>
	 */
	public static function loop_props( array $settings ): array {
		$loop = self::loop_type( $settings );

		if ( '' === $loop || self::loop_wave( $settings ) ) {
			return array();
		}

		return Vocabulary::loop( $loop ) ?? array();
	}

	/**
	 * This tab's attributes for the element about to render, name => value.
	 *
	 * @param \Elementor\Element_Base $element  The element.
	 * @param array<string, mixed>    $settings Display settings.
	 * @param array<string, mixed>    $resolved Conflicts::resolve() for this element.
	 * @param string                  $media    Device gate ("Turn off on mobile"), or ''.
	 * @return array<string, string>
	 */
	public function apply( $element, array $settings, array $resolved, string $media ): array {
		$attrs  = array();
		$type   = (string) ( $settings['scrolyn_type'] ?? '' );
		$starts = (string) ( $settings['scrolyn_starts'] ?? 'view' );

		if ( in_array( $type, array( 'reveal', 'split' ), true ) ) {
			// An item start is played by the extension's host, which writes
			// its own attributes; anything else is a Reveal or Split Text.
			if ( 'stage' !== $starts ) {
				$attr  = 'split' === $type ? 'data-scrolyn-split' : 'data-scrolyn-motion';
				$value = $this->reveal_value( $settings, $resolved, 'split' === $type );

				if ( '' !== $value ) {
					$attrs[ $attr ] = Dsl::with_media( $value, $media );
				}
			}
		} elseif ( 'timeline' === $type ) {
			$attrs['data-scrolyn-timeline'] = Dsl::with_media( $this->timeline_value( $settings ), $media );
		}

		$loop = $this->loop_value( $settings, $resolved );

		if ( '' !== $loop ) {
			$attrs['data-scrolyn-loop'] = Dsl::with_media( $loop, $media );
		}

		return $attrs;
	}

	/**
	 * The resolved starting vars and their clip end, minus what a pin takes.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 * @param array<string, mixed> $resolved Conflicts::resolve() result.
	 * @return array{vars: array<string, int|float|string>, to: array<string, int|float|string>}
	 */
	public static function entrance_vars( array $settings, array $resolved = array() ): array {
		$state = Vocabulary::motion_vars( Conflicts::entrance_values( $settings ) );

		foreach ( (array) ( $resolved['skip']['entrance'] ?? array() ) as $prop ) {
			foreach ( 'skew' === $prop ? array( 'skewX', 'skewY' ) : array( (string) $prop ) as $key ) {
				unset( $state['vars'][ $key ], $state['to'][ $key ] );
			}
		}

		return $state;
	}

	/**
	 * The ease an entrance uses: the buyer's, the effect's own, or ''.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 */
	public static function entrance_ease( array $settings ): string {
		$ease = Vocabulary::ease( (string) ( $settings['scrolyn_ease'] ?? '' ) );

		if ( '' === $ease ) {
			$ease = Vocabulary::preset_ease( (string) ( $settings['scrolyn_effect'] ?? '' ) );
		}

		return $ease;
	}

	/**
	 * Build the `data-scrolyn-motion` / `data-scrolyn-split` value.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 * @param array<string, mixed> $resolved Conflicts::resolve() result.
	 * @param bool                 $is_split Whether this is Split Text.
	 */
	private function reveal_value( array $settings, array $resolved, bool $is_split ): string {
		$effect = (string) ( $settings['scrolyn_effect'] ?? 'fade-up' );

		// 'none' is not offered here; an element that stored it from an
		// extension's options (an entrance that only leaves) writes nothing.
		if ( 'none' === $effect ) {
			return '';
		}

		$state = self::entrance_vars( $settings, $resolved );
		$parts = array( 'from: ' . Vocabulary::literal( $state['vars'] ) );

		if ( array() !== $state['to'] ) {
			$parts[] = 'to: ' . Vocabulary::literal( $state['to'] );
		}

		if ( 'intro' === ( $settings['scrolyn_starts'] ?? 'view' ) ) {
			$parts[] = 'intro: true';
		} else {
			$parts[] = 'scroll: true';

			$plays = (string) ( $settings['scrolyn_plays'] ?? 'once' );

			if ( 'every' === $plays ) {
				$parts[] = "toggleActions: 'restart none restart none'";
			} elseif ( 'reverse' === $plays ) {
				$parts[] = "toggleActions: 'play reverse play reverse'";
			}
		}

		$parts[] = 'duration: ' . Vocabulary::number( (float) ( $settings['scrolyn_duration'] ?? 0.8 ) );

		$delay = (float) ( $settings['scrolyn_delay'] ?? 0 );

		if ( $delay > 0 ) {
			$parts[] = 'delay: ' . Vocabulary::number( $delay );
		}

		$ease = self::entrance_ease( $settings );

		if ( '' !== $ease ) {
			$parts[] = "ease: '" . $ease . "'";
		}

		if ( $is_split ) {
			$parts[] = "splitType: '" . Dsl::safe( (string) ( $settings['scrolyn_split_by'] ?? 'words,lines' ) ) . "'";

			$mask = (string) ( $settings['scrolyn_split_mask'] ?? '' );

			if ( in_array( $mask, array( 'lines', 'words', 'chars' ), true ) ) {
				$parts[] = "mask: '" . $mask . "'";
			}
		} else {
			$selector = trim( (string) ( $settings['scrolyn_selector'] ?? '' ) );

			if ( '' !== $selector ) {
				$parts[] = "selector: '" . Dsl::safe( $selector ) . "'";
			}
		}

		if ( 'yes' === ( $settings['scrolyn_stagger'] ?? '' ) ) {
			$parts[] = 'stagger: ' . Vocabulary::number( (float) ( $settings['scrolyn_stagger_duration'] ?? 0.12 ) );
		}

		$position = trim( (string) ( $settings['scrolyn_position'] ?? '' ) );

		if ( '' !== $position ) {
			$parts[] = "position: '" . Dsl::safe( $position ) . "'";
		}

		return Dsl::join( $parts );
	}

	/**
	 * Build the `data-scrolyn-timeline` value.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 */
	private function timeline_value( array $settings ): string {
		$parts   = array();
		$trigger = (string) ( $settings['scrolyn_timeline_trigger'] ?? 'autoplay' );

		$repeat = (int) ( $settings['scrolyn_timeline_repeat'] ?? 0 );

		$yoyo = 'yes' === ( $settings['scrolyn_timeline_yoyo'] ?? '' );

		if ( 0 !== $repeat ) {
			$parts[] = 'repeat: ' . $repeat;

			$hold = (float) ( $settings['scrolyn_timeline_hold'] ?? 0 );
			$fade = (float) ( $settings['scrolyn_timeline_fade'] ?? 0 );

			if ( $hold > 0 ) {
				$parts[] = 'hold: ' . Vocabulary::number( min( 30, $hold ) );
			}

			if ( $fade > 0 && ! $yoyo ) {
				$parts[] = 'fade: ' . Vocabulary::number( min( 5, $fade ) );
			}

			$gap = (float) ( $settings['scrolyn_timeline_gap'] ?? 0 );

			if ( $gap > 0 ) {
				$parts[] = 'repeatDelay: ' . Vocabulary::number( min( 30, $gap ) );
			}
		}

		if ( $yoyo ) {
			$parts[] = 'yoyo: true';
		}

		$delay = (float) ( $settings['scrolyn_timeline_delay'] ?? 0 );

		if ( $delay > 0 ) {
			$parts[] = 'delay: ' . Vocabulary::number( $delay );
		}

		$reduced = (string) ( $settings['scrolyn_timeline_reduced'] ?? '' );

		if ( in_array( $reduced, array( 'fade', 'play' ), true ) ) {
			$parts[] = "reduced: '" . $reduced . "'";
		}

		if ( 'visible' === $trigger ) {
			$parts[] = 'visible: true';

			if ( 'first' === ( $settings['scrolyn_timeline_replay'] ?? '' ) ) {
				$parts[] = "replay: 'first'";
			}
		}

		return '' === Dsl::join( $parts ) ? 'autoplay: true;' : Dsl::join( $parts );
	}

	/**
	 * Build the `data-scrolyn-loop` value, or '' when there is no loop or nothing
	 * of it survives the conflict rule.
	 *
	 * `after` is how long the element's own entrance takes, so the loop picks
	 * up where it lands instead of fighting it.
	 *
	 * @param array<string, mixed> $settings Display settings.
	 * @param array<string, mixed> $resolved Conflicts::resolve() result.
	 */
	private function loop_value( array $settings, array $resolved ): string {
		$loop = self::loop_type( $settings );

		if ( '' === $loop ) {
			return '';
		}

		$wave  = self::loop_wave( $settings );
		$lost  = array_map( 'strval', (array) ( $resolved['skip']['loop'] ?? array() ) );
		$props = array_diff( self::loop_props( $settings ), $lost );

		if ( ! $wave && array() === $props ) {
			return '';
		}

		$amount = $settings['scrolyn_loop_amount'] ?? array( 'size' => 5 );
		$amount = is_array( $amount ) ? (float) ( $amount['size'] ?? 5 ) : (float) $amount;

		$parts = array(
			"type: '" . $loop . "'",
			'duration: ' . Vocabulary::number( max( 0.2, (float) ( $settings['scrolyn_loop_duration'] ?? 4 ) ) ),
			'amount: ' . Vocabulary::number( max( 1, min( 10, $amount ) ) ),
		);

		$count = (int) ( $settings['scrolyn_loop_count'] ?? 0 );

		if ( $count > 0 ) {
			$parts[] = 'count: ' . min( 100, $count );
		}

		if ( array() !== $lost ) {
			$parts[] = "skip: '" . implode( ',', $lost ) . "'";
		}

		$parts = array_merge( $parts, self::loop_extra_parts( $settings, $loop, $wave ) );

		$type   = (string) ( $settings['scrolyn_type'] ?? '' );
		$starts = (string) ( $settings['scrolyn_starts'] ?? 'view' );

		if ( in_array( $type, array( 'reveal', 'split' ), true ) && 'stage' !== $starts && 'none' !== ( $settings['scrolyn_effect'] ?? '' ) ) {
			$after = max( 0, (float) ( $settings['scrolyn_delay'] ?? 0 ) ) + (float) ( $settings['scrolyn_duration'] ?? 0.8 );

			$parts[] = 'after: ' . Vocabulary::number( $after );

			if ( 'intro' === $starts ) {
				$parts[] = 'intro: true';
			}
		}

		return Dsl::join( $parts );
	}
}
