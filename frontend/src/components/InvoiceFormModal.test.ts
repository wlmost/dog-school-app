import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import InvoiceFormModal from '@/components/InvoiceFormModal.vue'
import apiClient from '@/api/client'
import { handleApiError } from '@/utils/errorHandler'

vi.mock('@/api/client', () => ({
  default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

vi.mock('@/utils/errorHandler', () => ({
  handleApiError: vi.fn(),
  showSuccess: vi.fn(),
}))

// HeadlessUI-Stubs: TransitionRoot respektiert show-Prop; restliche
// Komponenten rendern den Slot direkt, ohne Transitions-Overhead im Test.
// Stilvorbild: InvoiceDetailModal.test.ts.
const headlessUiStubs = {
  TransitionRoot: {
    props: ['show'],
    template: '<div v-if="show"><slot /></div>',
  },
  TransitionChild: {
    template: '<div><slot /></div>',
  },
  Dialog: {
    template: '<div><slot /></div>',
  },
  DialogPanel: {
    template: '<div><slot /></div>',
  },
  DialogTitle: {
    template: '<div><slot /></div>',
  },
}

const mockCustomer = { id: 1, user: { fullName: 'Max Mustermann' } }

/**
 * Mockt `GET /api/v1/customers` und `GET /api/v1/settings/invoice-relevant`
 * anhand der aufgerufenen URL. `settingsMock` steuert entweder einen
 * Erfolgsfall (flaches `companySmallBusiness`-Objekt) oder einen Fehlerfall
 * (`reject`).
 */
function setupMocks(settingsMock: { reject: unknown } | { companySmallBusiness: boolean }): void {
  vi.mocked(apiClient.get).mockImplementation((url: string) => {
    if (url.includes('/customers'))
      return Promise.resolve({ data: { data: [mockCustomer] } })
    if (url.includes('/settings/invoice-relevant')) {
      if ('reject' in settingsMock) return Promise.reject(settingsMock.reject)
      return Promise.resolve({ data: { data: settingsMock } })
    }
    return Promise.reject(new Error(`Unerwartete URL: ${url}`))
  })
}

async function mountModal(settingsMock: { reject: unknown } | { companySmallBusiness: boolean } = { companySmallBusiness: false }) {
  setupMocks(settingsMock)
  const wrapper = mount(InvoiceFormModal, {
    props: { isOpen: true },
    global: { stubs: headlessUiStubs },
  })
  await flushPromises()
  return wrapper
}

describe('InvoiceFormModal', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  // ------------------------------------------------------------------ //
  // Kleinunternehmerregelung laden über den neuen, trainer-zugänglichen //
  // Endpoint GET /api/v1/settings/invoice-relevant                     //
  // (Bugfix: zuvor admin-only GET /api/v1/settings, 403 für Trainer).   //
  // ------------------------------------------------------------------ //
  describe('Kleinunternehmerregelung (loadSettings)', () => {
    it('ruft GET /api/v1/settings/invoice-relevant auf (nicht mehr die admin-only Route)', async () => {
      await mountModal()

      expect(vi.mocked(apiClient.get)).toHaveBeenCalledWith('/api/v1/settings/invoice-relevant')
    })

    it('zeigt "Zwischensumme" und MwSt-Ausweis, wenn companySmallBusiness false ist', async () => {
      const wrapper = await mountModal({ companySmallBusiness: false })

      expect(wrapper.text()).toContain('Zwischensumme')
      expect(wrapper.text()).toContain('MwSt (19%)')
      expect(wrapper.text()).not.toContain('Gemäß §19 UStG')
    })

    it('zeigt "Gesamt (netto)" und den §19-Hinweis statt MwSt-Ausweis, wenn companySmallBusiness true ist', async () => {
      const wrapper = await mountModal({ companySmallBusiness: true })

      expect(wrapper.text()).toContain('Gesamt (netto)')
      expect(wrapper.text()).toContain('Gemäß §19 UStG wird keine Umsatzsteuer berechnet')
      expect(wrapper.text()).not.toContain('MwSt (19%)')
    })

    it('ruft bei einem Ladefehler handleApiError auf und fällt konservativ auf companySmallBusiness=false (MwSt-Ausweis) zurück', async () => {
      const forbiddenError = { response: { status: 403, data: {} } }
      const wrapper = await mountModal({ reject: forbiddenError })

      expect(vi.mocked(handleApiError)).toHaveBeenCalledWith(forbiddenError, 'Fehler beim Laden der Rechnungseinstellungen')
      expect(wrapper.text()).toContain('MwSt (19%)')
    })
  })
})
