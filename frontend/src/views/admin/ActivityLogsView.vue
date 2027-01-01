<template>
  <div class="space-y-6">
    <div>
      <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Aktivitätsprotokoll</h1>
      <p class="mt-2 text-gray-600 dark:text-gray-400">
        Protokoll aller beobachteten Schreibaktionen sowie An-/Abmeldungen und verweigerter
        Zugriffe, zur nachträglichen Erkennbarkeit missbräuchlicher oder illegaler Aktionen.
      </p>
    </div>

    <!-- Filters -->
    <div class="card p-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <div>
          <label for="filter-user" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Nutzer</label>
          <select id="filter-user" v-model="filterUserId" class="input mt-1 w-full" @change="onFilterChange">
            <option value="">Alle Nutzer</option>
            <option v-for="option in filterOptions.users" :key="option.id" :value="option.id">
              {{ option.fullName }}
            </option>
          </select>
        </div>

        <div>
          <label for="filter-action" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Aktion</label>
          <select id="filter-action" v-model="filterAction" class="input mt-1 w-full" @change="onFilterChange">
            <option value="">Alle Aktionen</option>
            <option v-for="option in ACTION_OPTIONS" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </div>

        <div>
          <label for="filter-outcome" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Erfolg/Fehlschlag</label>
          <select id="filter-outcome" v-model="filterOutcome" class="input mt-1 w-full" @change="onFilterChange">
            <option value="">Alle</option>
            <option value="success">Erfolg</option>
            <option value="failure">Fehlschlag</option>
          </select>
        </div>

        <div>
          <label for="filter-subject-type" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Subjekt-Typ</label>
          <select id="filter-subject-type" v-model="filterSubjectType" class="input mt-1 w-full" @change="onFilterChange">
            <option value="">Alle Subjekt-Typen</option>
            <option v-for="option in filterOptions.subjectTypes" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </div>

        <div>
          <label for="filter-date-from" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Von</label>
          <input
            id="filter-date-from"
            v-model="filterDateFrom"
            type="date"
            class="input mt-1 w-full"
            @change="onFilterChange"
          >
        </div>

        <div>
          <label for="filter-date-to" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Bis</label>
          <input
            id="filter-date-to"
            v-model="filterDateTo"
            type="date"
            class="input mt-1 w-full"
            @change="onFilterChange"
          >
        </div>
      </div>
    </div>

    <!-- Entries Table -->
    <div class="card">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
          <thead class="bg-gray-50 dark:bg-gray-700">
            <tr>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Zeitpunkt</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Nutzer</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Aktion</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Erfolg/Fehlschlag</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Subjekt</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Route</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Änderungen</th>
            </tr>
          </thead>
          <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
            <tr v-if="loading">
              <td colspan="7" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400">
                <svg class="animate-spin h-8 w-8 text-primary-600 mx-auto" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <p class="mt-2">Lade Aktivitätsprotokoll...</p>
              </td>
            </tr>
            <tr v-else-if="loadError">
              <td colspan="7" class="px-6 py-4">
                <div class="rounded-lg p-4" :class="forbidden ? 'bg-yellow-50 border border-yellow-200 text-yellow-800 dark:bg-yellow-900/20 dark:border-yellow-700 dark:text-yellow-300' : 'bg-red-50 border border-red-200 text-red-800 dark:bg-red-900/20 dark:border-red-700 dark:text-red-300'">
                  <p class="font-medium">{{ loadError }}</p>
                  <button v-if="!forbidden" type="button" class="mt-2 text-sm underline hover:no-underline" @click="loadEntries">
                    Erneut laden
                  </button>
                </div>
              </td>
            </tr>
            <tr v-else-if="!entries.length">
              <td colspan="7" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400">
                Keine Protokolleinträge gefunden.
              </td>
            </tr>
            <template v-else v-for="entry in entries" :key="entry.id">
              <tr>
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="text-sm text-gray-600 dark:text-gray-400">{{ formatDateTime(entry.createdAt) }}</div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="text-sm text-gray-900 dark:text-gray-100">{{ entry.user?.fullName ?? entry.actorLabel ?? '-' }}</div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="text-sm text-gray-600 dark:text-gray-400">{{ actionLabel(entry.action) }}</div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <span :class="outcomeClass(entry.outcome)" class="px-2 py-1 text-xs font-medium rounded-full">
                    {{ outcomeLabel(entry.outcome) }}
                  </span>
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="text-sm text-gray-600 dark:text-gray-400">
                    {{ entry.subjectLabel ?? '-' }}<span v-if="entry.subjectId"> #{{ entry.subjectId }}</span>
                  </div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="text-sm font-mono text-gray-500 dark:text-gray-400">{{ entry.route ?? '-' }}</div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm">
                  <button
                    v-if="hasChanges(entry.changes)"
                    type="button"
                    class="text-primary-600 dark:text-primary-400 hover:underline"
                    @click="toggleDetails(entry.id)"
                  >
                    {{ expandedId === entry.id ? 'Verbergen' : 'Details' }}
                  </button>
                  <span v-else class="text-gray-400 dark:text-gray-500">–</span>
                </td>
              </tr>
              <tr v-if="expandedId === entry.id">
                <td colspan="7" class="px-6 py-4 bg-gray-50 dark:bg-gray-900/40">
                  <pre class="text-xs whitespace-pre-wrap text-gray-700 dark:text-gray-300">{{ formatChanges(entry.changes) }}</pre>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pagination -->
    <PaginationControls
      v-if="!loading"
      :current-page="currentPage"
      :last-page="lastPage"
      :total="total"
      @update:current-page="goToPage"
    />
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, onMounted } from 'vue'
import PaginationControls from '@/components/PaginationControls.vue'
import {
  listActivityLogs,
  getActivityLogFilterOptions,
  type ActivityLogEntry,
  type ActivityLogFilterOptions,
  type ActivityLogFilters,
} from '@/api/activityLogs'
import { usePagination } from '@/composables/usePagination'

// Die acht `ActivityAction`-Werte (backend/app/Enums/ActivityAction.php) sind
// seit `add-activity-log-infrastructure` stabil und werden laut design.md
// Entscheidung 4 bewusst hart codiert, analog zum Status-Filter in
// InvoicesView.vue, statt über einen eigenen Backend-Endpunkt bezogen.
const ACTION_OPTIONS: { value: string; label: string }[] = [
  { value: 'created', label: 'Angelegt' },
  { value: 'updated', label: 'Geändert' },
  { value: 'deleted', label: 'Gelöscht' },
  { value: 'restored', label: 'Wiederhergestellt' },
  { value: 'force_deleted', label: 'Endgültig gelöscht' },
  { value: 'login', label: 'Login' },
  { value: 'logout', label: 'Logout' },
  { value: 'authorization_denied', label: 'Zugriff verweigert' },
]

const entries = ref<ActivityLogEntry[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const forbidden = ref(false)
const expandedId = ref<number | null>(null)

const filterOptions = reactive<ActivityLogFilterOptions>({ users: [], subjectTypes: [] })

const filterUserId = ref<string>('')
const filterAction = ref<string>('')
const filterOutcome = ref<string>('')
const filterSubjectType = ref<string>('')
const filterDateFrom = ref<string>('')
const filterDateTo = ref<string>('')

const { currentPage, lastPage, total, updateFromMeta, resetPage } = usePagination()

onMounted(() => {
  loadFilterOptions()
  loadEntries()
})

async function loadFilterOptions(): Promise<void> {
  try {
    const options = await getActivityLogFilterOptions()
    filterOptions.users = options.users
    filterOptions.subjectTypes = options.subjectTypes
  } catch (err) {
    // Die Filter-Dropdowns bleiben in diesem Fall leer ("Alle ..."-Option
    // weiterhin nutzbar) – die Liste selbst ist davon unabhängig ladbar,
    // ein Fehler hier darf die Seite nicht blockieren.
    console.error('Error loading activity log filter options:', err)
  }
}

function buildFilters(): ActivityLogFilters {
  const filters: ActivityLogFilters = { page: currentPage.value }
  if (filterUserId.value !== '') filters.userId = Number(filterUserId.value)
  if (filterAction.value !== '') filters.action = filterAction.value
  if (filterOutcome.value !== '') filters.outcome = filterOutcome.value
  if (filterSubjectType.value !== '') filters.subjectType = filterSubjectType.value
  if (filterDateFrom.value !== '') filters.dateFrom = filterDateFrom.value
  if (filterDateTo.value !== '') filters.dateTo = filterDateTo.value
  return filters
}

async function loadEntries(): Promise<void> {
  loading.value = true
  loadError.value = null
  forbidden.value = false
  try {
    const { data, meta } = await listActivityLogs(buildFilters())
    entries.value = data
    updateFromMeta(meta)
  } catch (err) {
    console.error('Error loading activity logs:', err)
    const status = (err as { response?: { status?: number } })?.response?.status
    if (status === 403) {
      forbidden.value = true
      loadError.value = 'Du hast keine Berechtigung, diese Seite zu sehen.'
    } else {
      loadError.value = 'Beim Laden des Aktivitätsprotokolls ist ein Fehler aufgetreten.'
    }
  } finally {
    loading.value = false
  }
}

function onFilterChange(): void {
  resetPage()
  loadEntries()
}

function goToPage(page: number): void {
  currentPage.value = page
  loadEntries()
}

function toggleDetails(id: number): void {
  expandedId.value = expandedId.value === id ? null : id
}

function actionLabel(action: string): string {
  return ACTION_OPTIONS.find((option) => option.value === action)?.label ?? action
}

function outcomeLabel(outcome: string): string {
  if (outcome === 'success') return 'Erfolg'
  if (outcome === 'failure') return 'Fehlschlag'
  return outcome
}

function outcomeClass(outcome: string): string {
  return outcome === 'success'
    ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
    : 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
}

// `changes` ist laut `task-T01.notes.md` entweder `null` (z. B. bei
// Login/Logout/`authorization_denied`) oder ein Objekt, dessen Werte bereits
// beim Schreiben redaktiert wurden (`'[REDACTED]'`-Platzhalter für
// `password`/`bank_iban`/... – siehe `ActivityLogRecorder::redact()`). Diese
// Funktionen treffen bewusst keine Annahme, dass `changes` vorhanden ist,
// und redaktieren selbst nichts erneut (design.md Entscheidung 2).
function hasChanges(changes: Record<string, unknown> | null): boolean {
  return changes !== null && Object.keys(changes).length > 0
}

function formatChanges(changes: Record<string, unknown> | null): string {
  if (!hasChanges(changes)) {
    return 'Keine Änderungsdaten vorhanden.'
  }
  return JSON.stringify(changes, null, 2)
}

function formatDateTime(value: string | null): string {
  if (!value) return '-'
  return new Date(value).toLocaleString('de-DE')
}
</script>
