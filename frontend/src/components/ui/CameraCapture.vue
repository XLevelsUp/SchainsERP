<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { Camera, X } from 'lucide-vue-next'
import BaseButton from './BaseButton.vue'
import {
  CAMERA_CONSTRAINTS,
  PHOTO_QUALITY,
  cameraErrorMessage,
  fitWithin,
  photoFileName,
} from '@/lib/camera'

/*
|--------------------------------------------------------------------------
| Take Photo (2026-12-19): the live camera, inside the form
|--------------------------------------------------------------------------
| Opens the device's camera in place (not a second dialog). Each Capture
| emits a JPEG File; the camera stays on for the next shot until Close.
| The camera is always switched off when the panel goes away. Rules in
| lib/camera.ts.
|--------------------------------------------------------------------------
*/

const emit = defineEmits<{ captured: [file: File]; close: [] }>()

const video = ref<HTMLVideoElement | null>(null)
const status = ref<'starting' | 'ready' | 'error'>('starting')
const errorMessage = ref('')
const taken = ref(0)
const isCapturing = ref(false)

let stream: MediaStream | null = null
let unmounted = false

function stopCamera() {
  stream?.getTracks().forEach((track) => track.stop())
  stream = null
}

onMounted(async () => {
  if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
    status.value = 'error'
    errorMessage.value = cameraErrorMessage(null, window.isSecureContext)
    return
  }
  try {
    const opened = await navigator.mediaDevices.getUserMedia(CAMERA_CONSTRAINTS)
    if (unmounted) {
      opened.getTracks().forEach((track) => track.stop())
      return
    }
    stream = opened
    if (video.value) {
      video.value.srcObject = opened
      try {
        await video.value.play()
      } catch {
        // A refused play() still leaves the muted preview to autoplay.
      }
    }
    status.value = 'ready'
  } catch (error) {
    status.value = 'error'
    errorMessage.value = cameraErrorMessage(error)
  }
})

onBeforeUnmount(() => {
  unmounted = true
  stopCamera()
})

async function capture() {
  const frame = video.value
  if (!frame || !frame.videoWidth || isCapturing.value) return
  isCapturing.value = true
  try {
    const { width, height } = fitWithin(frame.videoWidth, frame.videoHeight)
    const canvas = document.createElement('canvas')
    canvas.width = width
    canvas.height = height
    canvas.getContext('2d')?.drawImage(frame, 0, 0, width, height)
    const blob = await new Promise<Blob | null>((resolve) =>
      canvas.toBlob(resolve, 'image/jpeg', PHOTO_QUALITY),
    )
    if (!blob) {
      errorMessage.value = 'The photo could not be taken. Try again.'
      return
    }
    errorMessage.value = ''
    emit('captured', new File([blob], photoFileName(new Date()), { type: 'image/jpeg' }))
    taken.value += 1
  } finally {
    isCapturing.value = false
  }
}

function close() {
  stopCamera()
  emit('close')
}
</script>

<template>
  <div class="flex flex-col gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3">
    <div class="flex items-center justify-between">
      <span class="text-sm font-medium text-slate-700">Camera</span>
      <button
        type="button"
        class="rounded p-1 text-slate-400 hover:bg-slate-200 hover:text-slate-600"
        aria-label="Close camera"
        @click="close"
      >
        <X class="h-4 w-4" />
      </button>
    </div>

    <p v-if="status === 'error'" class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800" role="alert">
      {{ errorMessage }}
    </p>
    <template v-else>
      <div class="relative overflow-hidden rounded-md bg-slate-900">
        <video
          ref="video"
          class="mx-auto max-h-72 w-full object-contain"
          autoplay
          muted
          playsinline
          aria-label="Camera preview"
        />
        <p
          v-if="status === 'starting'"
          class="absolute inset-0 flex items-center justify-center text-sm text-slate-200"
        >
          Starting the camera…
        </p>
      </div>
      <p v-if="errorMessage" class="text-sm text-red-600" role="alert">{{ errorMessage }}</p>
      <div class="flex items-center gap-3">
        <BaseButton
          type="button"
          :icon="Camera"
          :disabled="status !== 'ready'"
          :loading="isCapturing"
          @click="capture"
        >
          Capture
        </BaseButton>
        <span v-if="taken" class="text-sm text-slate-600" aria-live="polite">
          {{ taken }} photo{{ taken === 1 ? '' : 's' }} added to Photos
        </span>
      </div>
    </template>
  </div>
</template>
