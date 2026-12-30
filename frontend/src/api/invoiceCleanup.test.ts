import { describe, it, expect, vi, beforeEach } from 'vitest'
import {
  listCleanupCandidates,
  deleteInvoicePermanently,
  type InvoiceCleanupCandidate,
} from '@/api/invoiceCleanup'
import apiClient from '@/api/client'

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn(),
    delete: vi.fn(),
  },
}))

function makeCandidate(overrides: Partial<InvoiceCleanupCandidate> = {}): InvoiceCleanupCandidate {
  return {
    id: 42,
    customerId: 7,
    invoiceNumber: 'INV-000123',
    status: 'sent',
    documentType: null,
    totalAmount: 150,
    issueDate: '2026-12-01',
    dueDate: '2026-12-15',
    notes: null,
    createdAt: '2026-12-01T10:00:00.000000Z',
    customer: {
      id: 7,
      user: { id: 3, fullName: 'Max Mustermann', email: 'max@example.test' },
    },
    paymentsCount: 2,
    paymentsTotal: 100,
    dunningsCount: 0,
    hasCancellationInvoice: false,
    dunningFeeInvoiceIds: [],
    ...overrides,
  }
}

describe('listCleanupCandidates', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('ruft den cleanup-candidates-endpunkt auf und entpackt die data-envelope', async () => {
    const candidate = makeCandidate()
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [candidate] } })

    const result = await listCleanupCandidates()

    expect(apiClient.get).toHaveBeenCalledWith('/api/v1/admin/invoices/cleanup-candidates')
    expect(result).toEqual([candidate])
  })

  it('gibt eine leere liste zurück, wenn keine kandidaten vorhanden sind', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } })

    const result = await listCleanupCandidates()

    expect(result).toEqual([])
  })

  it('gibt den fehler weiter, wenn der request fehlschlägt', async () => {
    const error = { response: { status: 403, data: { message: 'Forbidden' } } }
    vi.mocked(apiClient.get).mockRejectedValue(error)

    await expect(listCleanupCandidates()).rejects.toBe(error)
  })
})

describe('deleteInvoicePermanently', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(apiClient.delete).mockResolvedValue({ data: null, status: 204 })
  })

  it('sendet eine DELETE-anfrage an den cleanup-endpunkt der rechnung', async () => {
    await deleteInvoicePermanently(42, 'War nur eine Testrechnung für die Abnahme')

    expect(apiClient.delete).toHaveBeenCalledWith('/api/v1/admin/invoices/42/cleanup', {
      data: { reason: 'War nur eine Testrechnung für die Abnahme' },
    })
  })

  it('weist die anfrage mit 422 zurück, wenn die begründung serverseitig zu kurz ist', async () => {
    const validationError = {
      response: {
        status: 422,
        data: { errors: { reason: ['Die Begründung muss mindestens 10 Zeichen lang sein.'] } },
      },
    }
    vi.mocked(apiClient.delete).mockRejectedValue(validationError)

    await expect(deleteInvoicePermanently(42, 'zu kurz')).rejects.toBe(validationError)
  })
})
