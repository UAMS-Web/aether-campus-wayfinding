import { describe, expect, it, vi } from 'vitest'
import { lockBearing, NO_ROTATE_OR_TILT } from './gestures.js'

describe('NO_ROTATE_OR_TILT', () => {
    it('turns off rotating by right-drag and tilting by any gesture', () => {
        expect(NO_ROTATE_OR_TILT).toEqual({ dragRotate: false, pitchWithRotate: false, touchPitch: false, maxPitch: 0 })
    })
})

describe('lockBearing', () => {
    it('turns off the two-finger twist and the Shift-arrow keys, and nothing else', () => {
        const map = { touchZoomRotate: { disableRotation: vi.fn(), disable: vi.fn() }, keyboard: { disableRotation: vi.fn(), disable: vi.fn() } }

        lockBearing(map)

        expect(map.touchZoomRotate.disableRotation).toHaveBeenCalledOnce()
        expect(map.keyboard.disableRotation).toHaveBeenCalledOnce()
        expect(map.touchZoomRotate.disable).not.toHaveBeenCalled()
        expect(map.keyboard.disable).not.toHaveBeenCalled()
    })
})
