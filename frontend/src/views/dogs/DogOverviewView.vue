<template>
  <div class="space-y-6">
    <!-- Loading -->
    <div v-if="loading" class="card text-center py-12 text-gray-500 dark:text-gray-400">
      Lade Team-Übersicht...
    </div>

    <!-- Error / Forbidden / Not Found -->
    <div
      v-else-if="error"
      class="rounded-lg p-4"
      :class="forbidden ? 'bg-yellow-50 border border-yellow-200 text-yellow-800 dark:bg-yellow-900/20 dark:border-yellow-700 dark:text-yellow-300' : 'bg-red-50 border border-red-200 text-red-800 dark:bg-red-900/20 dark:border-red-700 dark:text-red-300'"
    >
      <p class="font-medium">{{ error }}</p>
      <button
        v-if="!forbidden && !notFound"
        @click="loadOverview()"
        class="mt-2 text-sm underline hover:no-underline"
      >
        Erneut laden
      </button>
    </div>

    <!-- Content -->
    <div v-else-if="dog" class="space-y-6">
      <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ dog.name }}</h1>
      </div>

      <!-- Halter-Stammdaten -->
      <section class="card">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Halter-Stammdaten</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Name</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.customer?.user?.fullName || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">E-Mail</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.customer?.user?.email || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Telefon</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.customer?.user?.phone || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Adresse</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.customer?.fullAddress || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Zuständiger Trainer</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.customer?.trainer?.fullName || '-' }}</p>
          </div>
        </div>
      </section>

      <!-- Hunde-Stammdaten -->
      <section class="card">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Hunde-Stammdaten</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Name</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.name }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Rasse</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.breed || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Geburtsdatum</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ formatDate(dog.dateOfBirth) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Geschlecht</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ getGenderLabel(dog.gender) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Gewicht</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.weight ? `${dog.weight} kg` : '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Chipnummer</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.chipNumber || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Kastriert</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ formatBoolean(dog.neutered) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Farbe</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.color || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Besondere Bedürfnisse</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.specialNeeds || '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Im Besitz seit</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ formatDate(dog.ownerSince) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Alter bei Erwerb</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.ageAtAcquisition ?? '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">Herkunft</p>
            <p class="font-medium text-gray-900 dark:text-white">{{ dog.origin || '-' }}</p>
          </div>
        </div>
      </section>

      <!-- Anamnesen -->
      <section class="card">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Anamnesen</h2>
        <p v-if="!dog.anamnesisResponses?.length" class="text-gray-500 dark:text-gray-400">
          Keine Anamnesen vorhanden
        </p>
        <ul v-else class="divide-y divide-gray-200 dark:divide-gray-700">
          <li v-for="response in dog.anamnesisResponses" :key="response.id" class="py-3">
            <p class="font-medium text-gray-900 dark:text-white">{{ response.templateName || 'Anamnese' }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400">
              {{ formatDate(response.completedAt) }} · {{ response.completedByUser?.fullName || '-' }}
            </p>
          </li>
        </ul>
      </section>

      <!-- Geplante Trainings -->
      <section class="card">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Geplante Trainings</h2>
        <p v-if="!dog.bookings?.length" class="text-gray-500 dark:text-gray-400">
          Keine geplanten Trainings vorhanden
        </p>
        <ul v-else class="divide-y divide-gray-200 dark:divide-gray-700">
          <li v-for="booking in dog.bookings" :key="booking.id" class="py-3 flex justify-between items-center">
            <div>
              <p class="font-medium text-gray-900 dark:text-white">{{ booking.trainingSession?.course?.name || '-' }}</p>
              <p class="text-sm text-gray-500 dark:text-gray-400">{{ formatDate(booking.bookingDate) }}</p>
            </div>
            <span :class="getBookingStatusClass(booking.status)" class="px-2 py-1 text-xs font-medium rounded-full">
              {{ getBookingStatusLabel(booking.status) }}
            </span>
          </li>
        </ul>
      </section>

      <!-- Durchgeführte Trainings -->
      <section class="card">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Durchgeführte Trainings</h2>
        <p v-if="!dog.trainingLogs?.length" class="text-gray-500 dark:text-gray-400">
          Keine durchgeführten Trainings vorhanden
        </p>
        <div v-else class="space-y-4">
          <div
            v-for="log in dog.trainingLogs"
            :key="log.id"
            class="border-b border-gray-200 dark:border-gray-700 pb-4 last:border-0 last:pb-0"
          >
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">
              {{ formatDateTime(log.createdAt) }} · {{ log.trainer?.fullName || '-' }}
            </p>
            <p v-if="log.progressNotes" class="text-sm text-gray-900 dark:text-white mb-1">
              <span class="font-medium">Fortschritt:</span> {{ log.progressNotes }}
            </p>
            <p v-if="log.behaviorNotes" class="text-sm text-gray-900 dark:text-white mb-1">
              <span class="font-medium">Verhalten:</span> {{ log.behaviorNotes }}
            </p>
            <p v-if="log.homework" class="text-sm text-gray-900 dark:text-white mb-1">
              <span class="font-medium">Hausaufgabe:</span> {{ log.homework }}
            </p>
            <AttachmentList
              v-if="log.attachments?.length"
              :attachments="log.attachments"
              :can-delete="false"
              :show-filters="false"
              view-mode="list"
              class="mt-3"
            />
          </div>
        </div>
      </section>

      <!-- Kurse -->
      <section class="card">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Kurse</h2>
        <p v-if="!courses.length" class="text-gray-500 dark:text-gray-400">
          Keine Kurse vorhanden
        </p>
        <ul v-else class="divide-y divide-gray-200 dark:divide-gray-700">
          <li v-for="course in courses" :key="course.id" class="py-3 flex justify-between items-center">
            <div>
              <p class="font-medium text-gray-900 dark:text-white">{{ course.name }}</p>
              <p class="text-sm text-gray-500 dark:text-gray-400">{{ getCourseTypeLabel(course.courseType) }}</p>
            </div>
            <span class="text-sm text-gray-500 dark:text-gray-400">{{ getCourseStatusLabel(course.status) }}</span>
          </li>
        </ul>
      </section>

      <!-- Medien -->
      <section class="card">
        <div class="flex items-center justify-between mb-4">
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Medien</h2>
          <label class="cursor-pointer" :class="{ 'opacity-50 pointer-events-none': uploading }">
            <span class="btn btn-primary text-sm inline-flex items-center gap-2">
              <span v-if="uploading" class="animate-spin rounded-full h-4 w-4 border-b-2 border-white"></span>
              {{ uploading ? 'Wird hochgeladen...' : 'Datei hochladen' }}
            </span>
            <input
              type="file"
              accept=".jpg,.jpeg,.png,.gif,.webp,.mp4,.mov,.avi,.pdf,.doc,.docx"
              class="hidden"
              :disabled="uploading"
              @change="handleUpload"
            />
          </label>
        </div>

        <div
          v-if="mediaError"
          class="mb-4 rounded-md bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 p-3"
        >
          <p class="text-sm text-red-800 dark:text-red-200">{{ mediaError }}</p>
        </div>

        <AttachmentList
          :attachments="dog.attachments ?? []"
          :can-delete="true"
          view-mode="grid"
          @delete="handleDeleteAttachment"
        />
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import apiClient from '@/api/client'
import AttachmentList, { type GenericAttachment } from '@/components/AttachmentList.vue'
import type { TrainingAttachment } from '@/api/trainingAttachments'
import { dogAttachmentsApi, type DogAttachment } from '@/api/dogAttachments'

interface UserSummary {
  id: number
  fullName: string
  email: string
  phone: string | null
}

interface CustomerSummary {
  id: number
  fullAddress: string | null
  user?: UserSummary | null
  trainer?: UserSummary | null
}

interface AnamnesisResponseSummary {
  id: number
  templateName: string | null
  completedAt: string | null
  completedByUser?: UserSummary | null
}

interface CourseSummary {
  id: number
  name: string
  courseType: string
  status: string
}

interface BookingSummary {
  id: number
  bookingDate: string | null
  status: string
  trainingSession?: {
    course?: CourseSummary | null
  } | null
}

interface TrainingLogSummary {
  id: number
  progressNotes: string | null
  behaviorNotes: string | null
  homework: string | null
  createdAt: string
  trainer?: UserSummary | null
  attachments?: TrainingAttachment[]
}

interface DogOverview {
  id: number
  name: string
  breed: string | null
  dateOfBirth: string | null
  gender: string | null
  ownerSince: string | null
  ageAtAcquisition: number | null
  origin: string | null
  neutered: boolean | null
  weight: number | null
  color: string | null
  chipNumber: string | null
  specialNeeds: string | null
  customer?: CustomerSummary | null
  anamnesisResponses?: AnamnesisResponseSummary[]
  trainingLogs?: TrainingLogSummary[]
  bookings?: BookingSummary[]
  attachments?: DogAttachment[]
}

interface OverviewResponse {
  dog: DogOverview
  courses: CourseSummary[]
}

const route = useRoute()

const loading = ref(true)
const error = ref<string | null>(null)
const forbidden = ref(false)
const notFound = ref(false)
const dog = ref<DogOverview | null>(null)
const courses = ref<CourseSummary[]>([])

// Separater Ladezustand für den Medien-Upload, bewusst getrennt vom
// `loading`-Ref des initialen Seitenaufbaus (tasks.md T04 Punkt 2) — ein
// laufender Upload darf die restliche Seite nicht in den Ladezustand
// zurückversetzen.
const uploading = ref(false)
const mediaError = ref<string | null>(null)

onMounted(() => {
  loadOverview()
})

async function loadOverview() {
  error.value = null
  forbidden.value = false
  notFound.value = false
  loading.value = true
  try {
    const response = await apiClient.get<OverviewResponse>(`/api/v1/dogs/${route.params.id}/overview`)
    dog.value = response.data.dog
    courses.value = response.data.courses
  } catch (err) {
    console.error('Error loading dog overview:', err)
    const status = (err as { response?: { status?: number } })?.response?.status
    if (status === 403) {
      forbidden.value = true
      error.value = 'Du hast keine Berechtigung, diese Daten zu sehen.'
    } else if (status === 404) {
      notFound.value = true
      error.value = 'Dieser Hund wurde nicht gefunden.'
    } else {
      error.value = 'Beim Laden der Daten ist ein Fehler aufgetreten.'
    }
  } finally {
    loading.value = false
  }
}

/**
 * Extrahiert eine für Nutzer verständliche Fehlermeldung aus einer
 * fehlgeschlagenen Upload-/Lösch-Antwort. Bei 422-Validierungsfehlern liegt
 * die typ-spezifische deutsche Meldung unter `errors.file[0]` (siehe
 * `StoreDogAttachmentRequest::withValidator()`, task-T02.notes.md) — diese
 * hat Vorrang vor der generischen `message`.
 */
function extractMediaErrorMessage(err: unknown): string {
  const response = (err as { response?: { data?: { errors?: { file?: string[] }; message?: string } } })?.response
  return (
    response?.data?.errors?.file?.[0] ??
    response?.data?.message ??
    'Beim Verarbeiten der Datei ist ein Fehler aufgetreten.'
  )
}

async function handleUpload(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  // Input sofort zurücksetzen, damit dieselbe Datei nach einem
  // fehlgeschlagenen Versuch erneut ausgewählt werden kann.
  input.value = ''
  if (!file || !dog.value) return

  mediaError.value = null
  uploading.value = true
  try {
    const attachment = await dogAttachmentsApi.uploadAttachment(dog.value.id, file)
    dog.value.attachments = [attachment, ...(dog.value.attachments ?? [])]
  } catch (err) {
    console.error('Error uploading dog attachment:', err)
    mediaError.value = extractMediaErrorMessage(err)
  } finally {
    uploading.value = false
  }
}

async function handleDeleteAttachment(attachment: GenericAttachment) {
  if (!dog.value) return

  mediaError.value = null
  try {
    await dogAttachmentsApi.deleteAttachment(attachment.id)
    dog.value.attachments = (dog.value.attachments ?? []).filter((a) => a.id !== attachment.id)
  } catch (err) {
    console.error('Error deleting dog attachment:', err)
    mediaError.value = extractMediaErrorMessage(err)
  }
}

function formatDate(date: string | null | undefined): string {
  if (!date) return '-'
  return new Date(date).toLocaleDateString('de-DE')
}

function formatDateTime(date: string | null | undefined): string {
  if (!date) return '-'
  return new Date(date).toLocaleString('de-DE')
}

function formatBoolean(value: boolean | null | undefined): string {
  if (value === null || value === undefined) return '-'
  return value ? 'Ja' : 'Nein'
}

function getGenderLabel(gender: string | null | undefined): string {
  const labels: Record<string, string> = {
    male: 'Rüde',
    female: 'Hündin'
  }
  return (gender && labels[gender]) || '-'
}

function getCourseTypeLabel(type: string): string {
  const labels: Record<string, string> = {
    group: 'Gruppentraining',
    individual: 'Einzeltraining',
    workshop: 'Workshop',
    open_group: 'Offene Gruppe'
  }
  return labels[type] || type
}

function getCourseStatusLabel(status: string): string {
  const labels: Record<string, string> = {
    active: 'Aktiv',
    planned: 'Geplant',
    completed: 'Abgeschlossen',
    cancelled: 'Abgesagt'
  }
  return labels[status] || status
}

// Status-/Farblogik 1:1 übernommen aus dem entfernten
// CustomerDetailModal.vue (getBookingStatusClass/getBookingStatusLabel),
// ergänzt um den dort fehlenden Status `cancellation_requested`
// (siehe tasks.md T02).
function getBookingStatusClass(status: string): string {
  const classes: Record<string, string> = {
    confirmed: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
    pending: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200',
    cancelled: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
    cancellation_requested: 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-200',
    attended: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200'
  }
  return classes[status] || 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200'
}

function getBookingStatusLabel(status: string): string {
  const labels: Record<string, string> = {
    confirmed: 'Bestätigt',
    pending: 'Ausstehend',
    cancelled: 'Storniert',
    cancellation_requested: 'Stornierung angefragt',
    attended: 'Teilgenommen'
  }
  return labels[status] || status
}
</script>
