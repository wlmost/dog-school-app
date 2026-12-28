import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import CustomersView from '@/views/customers/CustomersView.vue'
import CustomerFormModal from '@/components/CustomerFormModal.vue'
import apiClient from '@/api/client'
import { showWarning } from '@/utils/errorHandler'

// `CustomersView.vue` navigiert seit T03 statt `CustomerDetailModal` zu
// öffnen (siehe tasks.md T03). `useRouter().push` wird über ein geteiltes
// `mockPush` beobachtet, analog zum Muster in `DefaultLayout.test.ts`.
const mockPush = vi.fn()

vi.mock('vue-router', () => ({
  useRoute: vi.fn(() => ({ params: {} })),
  useRouter: vi.fn(() => ({ push: mockPush })),
  RouterLink: { template: '<a><slot /></a>' },
}))

vi.mock('@/api/client', () => ({
  default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
}))

// `CustomerFormModal.vue` liest `useAuthStore()` für die
// Trainer-Vorbelegung (nicht Teil dieses Tests) — ohne Mock würde das
// Mounten ohne aktive Pinia-Instanz fehlschlagen.
vi.mock('@/stores/auth', () => ({
  useAuthStore: vi.fn(() => ({ user: { id: 1, role: 'admin' } })),
}))

vi.mock('@/utils/errorHandler', () => ({
  handleApiError: vi.fn(),
  showSuccess: vi.fn(),
  showWarning: vi.fn(),
}))

// --- Fixtures ---
function makeCustomer(overrides: Record<string, unknown> = {}) {
  return {
    id: 1,
    user: { id: 10, fullName: 'Erika Musterfrau', email: 'erika@example.com', phone: '0123456789' },
    dogs: [],
    ...overrides,
  }
}

function mountView() {
  return mount(CustomersView)
}

describe('CustomersView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  describe('viewCustomer-Navigation', () => {
    it('navigiert direkt zur Team-Übersicht wenn der Kunde genau einen Hund hat', async () => {
      const customer = makeCustomer({ dogs: [{ id: 42, name: 'Bello', breed: 'Labrador' }] })
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [customer] } })

      const wrapper = mountView()
      await flushPromises()

      await wrapper.find('tbody tr').trigger('click')

      expect(mockPush).toHaveBeenCalledWith({ name: 'DogOverview', params: { id: 42 } })
      expect(showWarning).not.toHaveBeenCalled()
    })

    it('navigiert zur gefilterten Hundeliste wenn der Kunde mehrere Hunde hat', async () => {
      const customer = makeCustomer({
        id: 7,
        dogs: [
          { id: 1, name: 'Bello', breed: 'Labrador' },
          { id: 2, name: 'Rex', breed: 'Schäferhund' },
        ],
      })
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [customer] } })

      const wrapper = mountView()
      await flushPromises()

      await wrapper.find('tbody tr').trigger('click')

      expect(mockPush).toHaveBeenCalledWith({ name: 'Dogs', query: { customerId: '7' } })
    })

    it('zeigt einen Hinweis-Toast statt zu navigieren wenn der Kunde keinen Hund hat', async () => {
      const customer = makeCustomer({ dogs: [] })
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [customer] } })

      const wrapper = mountView()
      await flushPromises()

      await wrapper.find('tbody tr').trigger('click')

      expect(mockPush).not.toHaveBeenCalled()
      expect(showWarning).toHaveBeenCalledWith('Kein Hund vorhanden', 'Dieser Kunde hat noch keinen Hund.')
    })
  })

  describe('editCustomer', () => {
    it('öffnet das CustomerFormModal beim Klick auf "Bearbeiten" ohne Regression', async () => {
      const customer = makeCustomer({ dogs: [{ id: 42, name: 'Bello', breed: 'Labrador' }] })
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [customer] } })

      const wrapper = mountView()
      await flushPromises()

      const editButton = wrapper.findAll('button').find((button) => button.text() === 'Bearbeiten')
      expect(editButton).toBeDefined()
      await editButton?.trigger('click')
      await flushPromises()

      expect(wrapper.findComponent(CustomerFormModal).props('isOpen')).toBe(true)
      expect(mockPush).not.toHaveBeenCalled()
    })
  })
})
