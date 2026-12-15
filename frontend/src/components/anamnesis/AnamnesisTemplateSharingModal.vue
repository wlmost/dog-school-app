<template>
  <div v-if="isOpen" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-lg w-full max-h-[90vh] overflow-hidden flex flex-col">
      <!-- Header -->
      <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
        <h3 class="text-xl font-semibold text-gray-900 dark:text-white">
          Vorlage freigeben{{ template ? `: ${template.name}` : '' }}
        </h3>
        <button @click="close" class="text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      <!-- Content -->
      <div class="flex-1 overflow-y-auto px-6 py-4">
        <!-- Error Message -->
        <div v-if="error" class="mb-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-800 dark:text-red-200 px-4 py-3 rounded-lg">
          {{ error }}
        </div>

        <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
          Wählen Sie die Trainer aus, für die diese Vorlage sichtbar sein soll. Sie selbst haben immer Zugriff auf Ihre eigenen Vorlagen.
        </p>

        <div v-if="loadingTrainers" class="text-center py-8">
          <svg class="animate-spin h-8 w-8 text-primary-600 mx-auto" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
          </svg>
          <p class="mt-2 text-gray-500 dark:text-gray-400">Lade Trainerliste...</p>
        </div>

        <div v-else-if="!error && selectableTrainers.length === 0" class="text-center py-8 text-gray-500 dark:text-gray-400 border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg">
          Keine weiteren Trainer verfügbar.
        </div>

        <div v-else class="space-y-2">
          <label
            v-for="trainer in selectableTrainers"
            :key="trainer.id"
            class="flex items-center space-x-2 px-3 py-2 border border-gray-200 dark:border-gray-700 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
          >
            <input
              v-model="selectedTrainerIds"
              type="checkbox"
              :value="trainer.id"
              class="w-4 h-4 text-indigo-600 border-gray-300 dark:border-gray-600 rounded focus:ring-indigo-500"
            />
            <span class="text-sm text-gray-700 dark:text-gray-300">{{ trainerLabel(trainer) }}</span>
          </label>
        </div>
      </div>

      <!-- Footer -->
      <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex justify-end space-x-3 bg-gray-50 dark:bg-gray-700">
        <button
          @click="close"
          type="button"
          class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors"
        >
          Abbrechen
        </button>
        <button
          @click="save"
          :disabled="saving || loadingTrainers || !template"
          type="button"
          class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
        >
          {{ saving ? 'Speichern...' : 'Speichern' }}
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import apiClient from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import { anamnesisTemplatesApi, type AnamnesisTemplate } from '@/api/anamnesis'

// Schlankes Trainer-Format aus GET /api/v1/trainers/options
// (TrainerOptionResource) — identisches Precedent wie
// CustomerFormModal.vue:255-260 / CourseFormModal.vue.
interface TrainerOption {
  id: number
  firstName: string | null
  lastName: string | null
  fullName: string | null
}

interface Props {
  isOpen: boolean
  template?: AnamnesisTemplate | null
}

interface Emits {
  (e: 'close'): void
  (e: 'saved'): void
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

const authStore = useAuthStore()
const currentUser = computed(() => authStore.user)

const trainers = ref<TrainerOption[]>([])
const selectedTrainerIds = ref<number[]>([])
const loadingTrainers = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)

// Der eingeloggte Trainer hat als Eigentümer ohnehin immer Zugriff und wird
// deshalb nicht als Freigabe-Ziel angeboten (siehe tasks.md T11).
const selectableTrainers = computed(() =>
  trainers.value.filter(trainer => trainer.id !== currentUser.value?.id)
)

watch(() => props.template, (newTemplate) => {
  selectedTrainerIds.value = newTemplate?.sharedWithTrainerIds ? [...newTemplate.sharedWithTrainerIds] : []
}, { immediate: true })

watch(() => props.isOpen, (isOpen) => {
  if (isOpen) {
    error.value = null
    selectedTrainerIds.value = props.template?.sharedWithTrainerIds ? [...props.template.sharedWithTrainerIds] : []
    loadTrainers()
  }
})

function trainerLabel(trainer: TrainerOption): string {
  return trainer.fullName || `${trainer.firstName ?? ''} ${trainer.lastName ?? ''}`.trim()
}

async function loadTrainers() {
  loadingTrainers.value = true
  try {
    const response = await apiClient.get('/api/v1/trainers/options')
    trainers.value = response.data.data || response.data
  } catch (err: unknown) {
    trainers.value = []
    error.value = extractErrorMessage(err, 'Die Trainerliste konnte nicht geladen werden.')
  } finally {
    loadingTrainers.value = false
  }
}

async function save() {
  if (!props.template) return

  saving.value = true
  error.value = null

  try {
    await anamnesisTemplatesApi.syncShares(props.template.id, selectedTrainerIds.value)
    emit('saved')
  } catch (err: unknown) {
    error.value = extractErrorMessage(err, 'Die Freigabe konnte nicht gespeichert werden.')
  } finally {
    saving.value = false
  }
}

function extractErrorMessage(error: unknown, fallback: string): string {
  if (axios.isAxiosError<{ message?: string }>(error)) {
    return error.response?.data?.message || fallback
  }
  return fallback
}

function close() {
  emit('close')
}
</script>
