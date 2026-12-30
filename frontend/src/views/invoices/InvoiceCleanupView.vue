<template>
  <div class="space-y-6">
    <div>
      <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Rechnungs-Bereinigung</h1>
      <p class="mt-2 text-gray-600 dark:text-gray-400">
        Löscht Rechnungen endgültig und unwiderruflich (inkl. aller Zahlungen, Positionen und
        Mahnungen). Gedacht für die Bereinigung von Testdaten — jedes Löschen wird protokolliert.
        Entwürfe werden stattdessen über die reguläre Rechnungsübersicht gelöscht.
      </p>
    </div>

    <!-- Loading State -->
    <div v-if="loading" class="flex justify-center items-center py-12">
      <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-indigo-600"></div>
    </div>

    <!-- Load Error State -->
    <div v-else-if="loadError" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4">
      <p class="text-red-800 dark:text-red-400">{{ loadError }}</p>
      <button type="button" class="mt-2 text-sm underline hover:no-underline" @click="loadCandidates">
        Erneut laden
      </button>
    </div>

    <!-- Candidates Table -->
    <div v-else class="card">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
          <thead class="bg-gray-50 dark:bg-gray-700">
            <tr>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Rechnungsnr.</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Kunde</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Status</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Betrag</th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Warnhinweise</th>
              <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Aktionen</th>
            </tr>
          </thead>
          <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
            <tr v-if="!candidates.length">
              <td colspan="6" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400">
                Keine zum Löschen geeigneten Rechnungen gefunden.
              </td>
            </tr>
            <tr v-for="candidate in candidates" :key="candidate.id">
              <td class="px-6 py-4 whitespace-nowrap">
                <div class="text-sm font-mono font-medium text-gray-900 dark:text-gray-100">{{ candidate.invoiceNumber }}</div>
              </td>
              <td class="px-6 py-4 whitespace-nowrap">
                <div class="text-sm text-gray-600 dark:text-gray-400">{{ candidate.customer?.user?.fullName || '-' }}</div>
              </td>
              <td class="px-6 py-4 whitespace-nowrap">
                <span :class="statusClass(candidate.status)" class="px-2 py-1 text-xs font-medium rounded-full">
                  {{ statusLabel(candidate.status) }}
                </span>
              </td>
              <td class="px-6 py-4 whitespace-nowrap">
                <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ formatCurrency(candidate.totalAmount) }}</div>
              </td>
              <td class="px-6 py-4">
                <ul v-if="warningsFor(candidate).length" class="space-y-1">
                  <li
                    v-for="warning in warningsFor(candidate)"
                    :key="warning"
                    class="text-xs text-yellow-800 dark:text-yellow-300 bg-yellow-50 dark:bg-yellow-900/20 rounded px-2 py-1 inline-block mr-1"
                  >
                    {{ warning }}
                  </li>
                </ul>
                <span v-else class="text-xs text-gray-400 dark:text-gray-500">–</span>
              </td>
              <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                <button
                  type="button"
                  class="text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300"
                  @click="openDeleteDialog(candidate)"
                >
                  Endgültig löschen
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Delete Confirmation Dialog -->
    <div
      v-if="deleteTarget"
      class="fixed inset-0 z-50 flex items-start justify-center bg-black/50 overflow-y-auto py-10"
      @click.self="closeDeleteDialog"
    >
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-lg mx-4 flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-xl font-bold text-gray-900 dark:text-white">
            Rechnung {{ deleteTarget.invoiceNumber }} endgültig löschen
          </h2>
          <button
            type="button"
            class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors"
            aria-label="Dialog schließen"
            @click="closeDeleteDialog"
          >
            <XMarkIcon class="w-6 h-6" />
          </button>
        </div>

        <form class="p-6 space-y-4" @submit.prevent="confirmDelete">
          <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 rounded-md p-3">
            <p class="text-sm text-red-800 dark:text-red-400 font-medium">
              Dieser Vorgang ist unwiderruflich und wird protokolliert.
            </p>
            <p class="mt-1 text-sm text-red-800 dark:text-red-400">
              Alle Positionen, Zahlungen und Mahnungen dieser Rechnung werden mitgelöscht.
            </p>
          </div>

          <div v-if="warningsFor(deleteTarget).length" class="bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-700 rounded-md p-3">
            <p class="text-sm font-medium text-yellow-800 dark:text-yellow-300">Zu beachten:</p>
            <ul class="mt-1 list-disc list-inside text-sm text-yellow-800 dark:text-yellow-300">
              <li v-for="warning in warningsFor(deleteTarget)" :key="warning">{{ warning }}</li>
            </ul>
          </div>

          <div>
            <label for="cleanup-reason" class="block text-sm font-medium text-gray-700 dark:text-gray-300">
              Begründung (mind. 10 Zeichen) <span class="text-red-500">*</span>
            </label>
            <textarea
              id="cleanup-reason"
              v-model="reason"
              rows="3"
              class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
              :class="{ 'border-red-300 focus:border-red-500 focus:ring-red-500': reasonError }"
              placeholder="z. B. Testrechnung aus der Abnahme von Change XY, keine echten Kundendaten."
            ></textarea>
            <p v-if="reasonError" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ reasonError }}</p>
          </div>

          <div class="flex justify-end space-x-3 pt-2">
            <button
              type="button"
              :disabled="isDeleting"
              class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md shadow-sm text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed"
              @click="closeDeleteDialog"
            >
              Abbrechen
            </button>
            <button
              type="submit"
              :disabled="isDeleting"
              class="px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 disabled:opacity-50 disabled:cursor-not-allowed"
            >
              <span v-if="isDeleting">Wird gelöscht...</span>
              <span v-else>Endgültig löschen</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { XMarkIcon } from '@heroicons/vue/24/outline'
import {
  listCleanupCandidates,
  deleteInvoicePermanently,
  type InvoiceCleanupCandidate,
} from '@/api/invoiceCleanup'
import { handleApiError, showSuccess } from '@/utils/errorHandler'

// Mindestlänge der Begründung, clientseitig gespiegelt gegen die
// serverseitige Validierung (`DestroyInvoiceCleanupRequest::rules()`,
// `reason` => `required|string|min:10`).
const MIN_REASON_LENGTH = 10

const candidates = ref<InvoiceCleanupCandidate[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

const deleteTarget = ref<InvoiceCleanupCandidate | null>(null)
const reason = ref('')
const reasonError = ref<string | null>(null)
const isDeleting = ref(false)

onMounted(() => {
  loadCandidates()
})

async function loadCandidates(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    candidates.value = await listCleanupCandidates()
  } catch (err) {
    console.error('Error loading invoice cleanup candidates:', err)
    const status = (err as { response?: { status?: number } })?.response?.status
    loadError.value = status === 403
      ? 'Du hast keine Berechtigung, diese Seite zu sehen.'
      : 'Beim Laden der Rechnungen ist ein Fehler aufgetreten.'
  } finally {
    loading.value = false
  }
}

/**
 * Baut die Warnhinweis-Texte für eine Kandidat-Rechnung (design.md
 * Entscheidung 5, Punkt 1/2): Zahlungen, Mahnungen und nicht kaskadierte
 * Storno-/Mahngebühren-Verknüpfungen, die beim Löschen ihre
 * Rückverknüpfung verlieren, aber nicht mitgelöscht werden.
 */
function warningsFor(candidate: InvoiceCleanupCandidate): string[] {
  const warnings: string[] = []

  if (candidate.paymentsCount > 0) {
    warnings.push(
      `${candidate.paymentsCount} ${candidate.paymentsCount === 1 ? 'Zahlung' : 'Zahlungen'} über ${formatCurrency(candidate.paymentsTotal)}`,
    )
  }
  if (candidate.dunningsCount > 0) {
    warnings.push(`${candidate.dunningsCount} ${candidate.dunningsCount === 1 ? 'Mahnung' : 'Mahnungen'}`)
  }
  if (candidate.hasCancellationInvoice) {
    warnings.push('Besitzt eine Stornorechnung – diese bleibt erhalten, verliert aber ihre Rückverknüpfung')
  }
  if (candidate.dunningFeeInvoiceIds.length > 0) {
    warnings.push('Besitzt Mahngebühren-Rechnung(en) – diese bleiben erhalten, verlieren aber ihre Rückverknüpfung')
  }

  return warnings
}

function openDeleteDialog(candidate: InvoiceCleanupCandidate): void {
  deleteTarget.value = candidate
  reason.value = ''
  reasonError.value = null
}

function closeDeleteDialog(): void {
  if (isDeleting.value) return
  deleteTarget.value = null
  reason.value = ''
  reasonError.value = null
}

async function confirmDelete(): Promise<void> {
  const target = deleteTarget.value
  if (!target) return

  const trimmedReason = reason.value.trim()
  if (trimmedReason.length < MIN_REASON_LENGTH) {
    reasonError.value = `Die Begründung muss mindestens ${MIN_REASON_LENGTH} Zeichen lang sein.`
    return
  }
  reasonError.value = null

  isDeleting.value = true
  try {
    await deleteInvoicePermanently(target.id, trimmedReason)
    candidates.value = candidates.value.filter((candidate) => candidate.id !== target.id)
    showSuccess('Rechnung gelöscht', `Rechnung ${target.invoiceNumber} wurde endgültig gelöscht und protokolliert.`)
    deleteTarget.value = null
    reason.value = ''
  } catch (err) {
    handleApiError(err, 'Fehler beim endgültigen Löschen der Rechnung')
    // Dialog bleibt bewusst offen, damit die Begründung bei einem
    // serverseitigen 422 (z. B. Race Condition bei paralleler Bearbeitung)
    // korrigiert werden kann, ohne den Dialog erneut öffnen zu müssen.
  } finally {
    isDeleting.value = false
  }
}

function formatCurrency(amount: number): string {
  return new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(amount || 0)
}

function statusClass(status: string): string {
  const classes: Record<string, string> = {
    sent: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
    paid: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
    overdue: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
    reminded: 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-200',
    cancelled: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
  }
  return classes[status] || 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
}

function statusLabel(status: string): string {
  const labels: Record<string, string> = {
    sent: 'Versendet',
    paid: 'Bezahlt',
    overdue: 'Überfällig',
    reminded: 'Gemahnt',
    cancelled: 'Storniert',
  }
  return labels[status] || status
}
</script>
