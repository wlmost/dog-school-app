import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import InvoiceCleanupView from '@/views/invoices/InvoiceCleanupView.vue'
import { listCleanupCandidates, deleteInvoicePermanently } from '@/api/invoiceCleanup'
import { handleApiError, showSuccess } from '@/utils/errorHandler'
import type { InvoiceCleanupCandidate } from '@/api/invoiceCleanup'

vi.mock('@/api/invoiceCleanup', () => ({
  listCleanupCandidates: vi.fn(),
  deleteInvoicePermanently: vi.fn(),
}))

vi.mock('@/utils/errorHandler', () => ({
  handleApiError: vi.fn(),
  showSuccess: vi.fn(),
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
    paymentsCount: 0,
    paymentsTotal: 0,
    dunningsCount: 0,
    hasCancellationInvoice: false,
    dunningFeeInvoiceIds: [],
    ...overrides,
  }
}

async function mountView() {
  const wrapper = mount(InvoiceCleanupView)
  await flushPromises()
  return wrapper
}

describe('InvoiceCleanupView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('lädt die kandidatenliste beim mounten und rendert sie', async () => {
    vi.mocked(listCleanupCandidates).mockResolvedValue([makeCandidate()])

    const wrapper = await mountView()

    expect(listCleanupCandidates).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('INV-000123')
    expect(wrapper.text()).toContain('Max Mustermann')
  })

  it('zeigt eine leere liste an, wenn keine kandidaten vorhanden sind', async () => {
    vi.mocked(listCleanupCandidates).mockResolvedValue([])

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Keine zum Löschen geeigneten Rechnungen gefunden.')
  })

  it('zeigt einen fehlerhinweis an, wenn das laden fehlschlägt', async () => {
    vi.mocked(listCleanupCandidates).mockRejectedValue({ response: { status: 500 } })

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Beim Laden der Rechnungen ist ein Fehler aufgetreten.')
  })

  it('zeigt einen berechtigungshinweis bei 403', async () => {
    vi.mocked(listCleanupCandidates).mockRejectedValue({ response: { status: 403 } })

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Du hast keine Berechtigung, diese Seite zu sehen.')
  })

  it('listet warnhinweise für zahlungen, mahnungen und storno-verknüpfung auf', async () => {
    vi.mocked(listCleanupCandidates).mockResolvedValue([
      makeCandidate({
        paymentsCount: 2,
        paymentsTotal: 100,
        dunningsCount: 1,
        hasCancellationInvoice: true,
        dunningFeeInvoiceIds: [99],
      }),
    ])

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('2 Zahlungen über 100,00')
    expect(wrapper.text()).toContain('1 Mahnung')
    expect(wrapper.text()).toContain('Besitzt eine Stornorechnung')
    expect(wrapper.text()).toContain('Besitzt Mahngebühren-Rechnung(en)')
  })

  it('verweigert das absenden, wenn die begründung weniger als 10 zeichen hat', async () => {
    vi.mocked(listCleanupCandidates).mockResolvedValue([makeCandidate()])
    const wrapper = await mountView()

    await wrapper.find('button[aria-label], button').exists()
    const deleteButton = wrapper.findAll('button').find((b) => b.text() === 'Endgültig löschen')!
    await deleteButton.trigger('click')

    const textarea = wrapper.find('#cleanup-reason')
    await textarea.setValue('zu kurz')
    await wrapper.find('form').trigger('submit.prevent')

    expect(wrapper.text()).toContain('Die Begründung muss mindestens 10 Zeichen lang sein.')
    expect(deleteInvoicePermanently).not.toHaveBeenCalled()
  })

  it('löscht die rechnung bei gültiger begründung und entfernt die zeile lokal', async () => {
    vi.mocked(listCleanupCandidates).mockResolvedValue([makeCandidate()])
    vi.mocked(deleteInvoicePermanently).mockResolvedValue(undefined)
    const wrapper = await mountView()

    const deleteButton = wrapper.findAll('button').find((b) => b.text() === 'Endgültig löschen')!
    await deleteButton.trigger('click')

    const textarea = wrapper.find('#cleanup-reason')
    await textarea.setValue('War nur eine Testrechnung aus der Abnahme')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(deleteInvoicePermanently).toHaveBeenCalledWith(42, 'War nur eine Testrechnung aus der Abnahme')
    expect(showSuccess).toHaveBeenCalled()
    expect(wrapper.text()).not.toContain('INV-000123')
    expect(wrapper.text()).toContain('Keine zum Löschen geeigneten Rechnungen gefunden.')
  })

  it('zeigt eine fehlermeldung ohne absturz, wenn das löschen fehlschlägt, und lässt den dialog offen', async () => {
    vi.mocked(listCleanupCandidates).mockResolvedValue([makeCandidate()])
    const validationError = { response: { status: 422, data: { errors: { reason: ['zu kurz'] } } } }
    vi.mocked(deleteInvoicePermanently).mockRejectedValue(validationError)
    const wrapper = await mountView()

    const deleteButton = wrapper.findAll('button').find((b) => b.text() === 'Endgültig löschen')!
    await deleteButton.trigger('click')

    const textarea = wrapper.find('#cleanup-reason')
    await textarea.setValue('War nur eine Testrechnung aus der Abnahme')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(handleApiError).toHaveBeenCalledWith(validationError, 'Fehler beim endgültigen Löschen der Rechnung')
    // Zeile bleibt bestehen, Dialog bleibt offen für eine Korrektur.
    expect(wrapper.text()).toContain('INV-000123')
    expect(wrapper.find('#cleanup-reason').exists()).toBe(true)
  })

  it('schließt den dialog beim abbrechen ohne zu löschen', async () => {
    vi.mocked(listCleanupCandidates).mockResolvedValue([makeCandidate()])
    const wrapper = await mountView()

    const deleteButton = wrapper.findAll('button').find((b) => b.text() === 'Endgültig löschen')!
    await deleteButton.trigger('click')
    expect(wrapper.find('#cleanup-reason').exists()).toBe(true)

    const cancelButton = wrapper.findAll('button').find((b) => b.text() === 'Abbrechen')!
    await cancelButton.trigger('click')

    expect(wrapper.find('#cleanup-reason').exists()).toBe(false)
    expect(deleteInvoicePermanently).not.toHaveBeenCalled()
  })
})
