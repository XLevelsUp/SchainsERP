/*
|--------------------------------------------------------------------------
| Take Photo (2026-12-19): rules for the live camera panel
|--------------------------------------------------------------------------
| CameraCapture.vue shows the device's camera (webcam on a PC, back camera
| on a phone) inside the form and turns a shot into a JPEG File for the
| Photos list. The browser offers the camera only on a secure page (https,
| or localhost), and asks the user for permission the first time.
|--------------------------------------------------------------------------
*/

/** Back camera on a phone, any camera on a PC; HD is plenty for a receipt. */
export const CAMERA_CONSTRAINTS: MediaStreamConstraints = {
  video: {
    facingMode: { ideal: 'environment' },
    width: { ideal: 1280 },
    height: { ideal: 720 },
  },
  audio: false,
}

/** A photo's longest side, in pixels: keeps each one well under the 5 MB limit. */
export const MAX_PHOTO_EDGE = 1600

/** The JPEG quality a photo is saved at. */
export const PHOTO_QUALITY = 0.85

/** Why the camera didn't start, in words the operator can act on. */
export function cameraErrorMessage(error: unknown, secureContext = true): string {
  if (!secureContext) {
    return 'The camera needs a secure (https) page. Use Browse to add a photo instead.'
  }
  const name = typeof error === 'object' && error !== null ? (error as { name?: unknown }).name : undefined
  switch (name) {
    case 'NotAllowedError':
    case 'SecurityError':
      return 'Camera access was refused. Allow the camera for this site in the browser, or use Browse.'
    case 'NotFoundError':
    case 'OverconstrainedError':
      return 'No camera was found on this device. Use Browse to add a photo.'
    case 'NotReadableError':
    case 'AbortError':
      return 'The camera is in use by another app. Close it and try again.'
    default:
      return 'The camera could not be started. Use Browse to add a photo.'
  }
}

/** The size a frame is saved at: shrunk to fit MAX_PHOTO_EDGE, never enlarged. */
export function fitWithin(width: number, height: number, maxEdge = MAX_PHOTO_EDGE) {
  const longest = Math.max(width, height)
  if (longest <= maxEdge || longest <= 0) return { width, height }
  const scale = maxEdge / longest
  return { width: Math.round(width * scale), height: Math.round(height * scale) }
}

/** "photo-20261219-143005.jpg", the local time it was taken. */
export function photoFileName(takenAt: Date): string {
  const p = (n: number) => String(n).padStart(2, '0')
  const day = `${takenAt.getFullYear()}${p(takenAt.getMonth() + 1)}${p(takenAt.getDate())}`
  const time = `${p(takenAt.getHours())}${p(takenAt.getMinutes())}${p(takenAt.getSeconds())}`
  return `photo-${day}-${time}.jpg`
}
