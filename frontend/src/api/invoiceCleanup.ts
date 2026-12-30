import apiClient from './client'

/**
 * Minimal user-/customer-shape, as returned nested inside
 * `InvoiceCleanupCandidateResource` (backend `UserResource`/`CustomerResource`).
 * Only the fields the cleanup page actually renders are modeled here —
 * the real backend response contains more fields, but those are not
 * consumed by this page (see `UserResource`/`CustomerResource` for the
 * full shape).
 */
export interface InvoiceCleanupCandidateUser {
  id: number
  fullName: string
  email: string
}

export interface InvoiceCleanupCandidateCustomer {
  id: number
  user: InvoiceCleanupCandidateUser
}

/**
 * Shape of one element of `GET /api/v1/admin/invoices/cleanup-candidates`,
 * as produced by `InvoiceCleanupCandidateResource` (backend). See
 * `openspec/changes/add-invoice-cleanup-audit-log/task-T02.notes.md` for
 * the verified, exact response form this type mirrors.
 */
export interface InvoiceCleanupCandidate {
  id: number
  customerId: number
  invoiceNumber: string
  status: string
  documentType: 'cancellation' | 'dunning_fee' | null
  totalAmount: number
  issueDate: string
  dueDate: string
  notes: string | null
  createdAt: string
  customer: InvoiceCleanupCandidateCustomer
  paymentsCount: number
  paymentsTotal: number
  dunningsCount: number
  hasCancellationInvoice: boolean
  dunningFeeInvoiceIds: number[]
}

/**
 * Lädt alle nicht-draft Rechnungen, die über die Admin-Bereinigungsseite
 * endgültig gelöscht werden dürfen (`status !== 'draft'`), inkl. der
 * aggregierten Warnhinweis-Felder (Zahlungen/Mahnungen/Storno-Verknüpfung).
 * Nicht paginiert (siehe `task-T02.notes.md`, Abweichung 2).
 */
export async function listCleanupCandidates(): Promise<InvoiceCleanupCandidate[]> {
  const response = await apiClient.get<{ data: InvoiceCleanupCandidate[] }>(
    '/api/v1/admin/invoices/cleanup-candidates',
  )
  return response.data.data
}

/**
 * Löscht eine Rechnung endgültig (Hard-Delete, inkl. DB-Cascade auf Items/
 * Payments/Dunnings) und schreibt dabei serverseitig einen
 * `InvoiceDeletionLog`-Audit-Eintrag. `reason` muss serverseitig mindestens
 * 10 Zeichen lang sein (HTTP 422 sonst) — die aufrufende Seite validiert
 * das zusätzlich clientseitig, bevor dieser Aufruf erfolgt.
 */
export async function deleteInvoicePermanently(invoiceId: number, reason: string): Promise<void> {
  await apiClient.delete(`/api/v1/admin/invoices/${invoiceId}/cleanup`, {
    data: { reason },
  })
}
