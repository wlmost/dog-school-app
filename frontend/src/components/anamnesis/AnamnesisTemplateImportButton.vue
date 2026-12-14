<template>
  <div v-if="canImport" class="inline-block">
    <input
      ref="fileInputRef"
      type="file"
      accept=".json,application/json"
      class="hidden"
      @change="onFileSelected"
    />
    <button
      type="button"
      :disabled="importing"
      class="btn btn-secondary disabled:opacity-50 disabled:cursor-not-allowed"
      @click="triggerFileSelect"
    >
      <svg class="w-5 h-5 mr-2 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2" />
      </svg>
      {{ importing ? 'Importiere...' : 'JSON importieren' }}
    </button>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { anamnesisTemplatesApi, type AnamnesisTemplate } from '@/api/anamnesis'
import { useAuthStore } from '@/stores/auth'
import axios from 'axios'

interface Emits {
  (e: 'imported', template: AnamnesisTemplate): void
  (e: 'error', message: string): void
}

const emit = defineEmits<Emits>()

const authStore = useAuthStore()
const fileInputRef = ref<HTMLInputElement | null>(null)
const importing = ref(false)

// Server-seitig ist der Import ohnehin durch die `create`-Policy auf
// Admin/Trainer beschränkt (siehe T05) — die clientseitige Sichtbarkeit
// hier blendet den Button für Customer nur zusätzlich aus, da die
// Router-Konfiguration für `/anamnesis` keinen Rollen-Guard besitzt.
const canImport = computed(() => authStore.user?.role === 'admin' || authStore.user?.role === 'trainer')

function triggerFileSelect(): void {
  fileInputRef.value?.click()
}

async function onFileSelected(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  // Erlaubt erneutes Auswählen derselben Datei (sonst feuert "change" nicht).
  input.value = ''

  if (!file) return

  importing.value = true
  try {
    const template = await anamnesisTemplatesApi.importFromFile(file)
    emit('imported', template)
  } catch (error: unknown) {
    emit('error', extractErrorMessage(error))
  } finally {
    importing.value = false
  }
}

function extractErrorMessage(error: unknown): string {
  if (axios.isAxiosError<{ message?: string }>(error)) {
    return error.response?.data?.message || 'Die Vorlage konnte nicht importiert werden.'
  }
  return 'Die Vorlage konnte nicht importiert werden.'
}
</script>
