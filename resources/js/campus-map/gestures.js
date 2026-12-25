// The campus map's gestures (UAMS-Web/aether-campus-wayfinding#84). A campus map needs no rotation
// or tilt, and MapLibre's defaults allow both by two-finger, right-drag and Shift-arrow gestures
// with no single-pointer way to do or undo them (WCAG 2.5.1). The map is kept north-up and flat.

/** The map options that turn off rotating and tilting by mouse and touch. */
export const NO_ROTATE_OR_TILT = Object.freeze({
    dragRotate: false,
    pitchWithRotate: false,
    touchPitch: false,
    maxPitch: 0,
})

/**
 * Turn off the rotation the handlers keep when their options cannot: the two-finger twist, which
 * leaves pinch zoom on, and the Shift-arrow keys, which leave the arrow keys panning.
 *
 * @param {{touchZoomRotate: {disableRotation: () => void}, keyboard: {disableRotation: () => void}}} map The map.
 */
export function lockBearing(map) {
    map.touchZoomRotate.disableRotation()
    map.keyboard.disableRotation()
}
