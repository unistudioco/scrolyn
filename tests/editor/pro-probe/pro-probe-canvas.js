/**
 * Scrolyn Pro Probe — the canvas half: writes its attribute in the editor
 * canvas through `scrolyn.canvas.extend` only, the same value its PHP
 * writes on the page (pro-probe.php, `scrolyn_resolve`).
 *
 * Tests only (tests/editor/run.mjs); never shipped.
 */
window.scrolyn.canvas.extend( ( container, settings ) => (
	'yes' === settings.scrolyn_probe_on ? { 'data-scrolyn-probe': 'amount: ' + ( Math.trunc( parseFloat( settings.scrolyn_probe_amount ?? 5 ) ) || 0 ) + ';' } : {}
) );

window.scrolynProbeCanvas = true;
