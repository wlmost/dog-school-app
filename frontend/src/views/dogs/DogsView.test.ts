import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import DogsView from '@/views/dogs/DogsView.vue'
import apiClient from '@/api/client'
import { useAuthStore } from '@/stores/auth'

// `DogsView.vue` navigiert seit T03 zur Team-Übersicht statt eines
// wirkungslosen Stubs (siehe tasks.md T03) und wertet zusätzlich
// `route.query.customerId` aus, um die Liste vorzufiltern (Navigationsfall
// "Kunde mit mehreren Hunden" aus `CustomersView.vue`).
const mockPush = vi.fn()
let mockRouteQuery: Record<string, string> = {}

vi.mock('vue-router', () => ({
  useRoute: vi.fn(() => ({ params: {}, query: mockRouteQuery })),
  useRouter: vi.fn(() => ({ push: mockPush })),
  RouterLink: { template: '<a><slot /></a>' },
}))

vi.mock('@/stores/auth', () => ({
  useAuthStore: vi.fn(),
}))

vi.mock('@/api/client', () => ({
  default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
}))

// --- Fixtures ---
function makeDog(overrides: Record<string, unknown> = {}) {
  return {
    id: 42,
    name: 'Bello',
    breed: 'Labrador',
    dateOfBirth: null,
    chipNumber: null,
    customer: { user: { fullName: 'Erika Musterfrau' } },
    ...overrides,
  }
}

function mockTrainerAuth(): void {
  vi.mocked(useAuthStore).mockReturnValue({
    user: { role: 'trainer' },
  } as any)
}

function mountView() {
  return mount(DogsView)
}

describe('DogsView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockRouteQuery = {}
    mockTrainerAuth()
  })

  describe('viewDog-Navigation', () => {
    it('navigiert zur Team-Übersicht beim Klick auf eine Hunde-Karte', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [makeDog()] } })

      const wrapper = mountView()
      await flushPromises()

      await wrapper.find('.card').trigger('click')

      expect(mockPush).toHaveBeenCalledWith({ name: 'DogOverview', params: { id: 42 } })
    })
  })

  describe('Vorfilterung über route.query.customerId', () => {
    it('ergänzt den customerId-Parameter wenn er in der Route gesetzt ist', async () => {
      mockRouteQuery = { customerId: '7' }
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } })

      mountView()
      await flushPromises()

      expect(apiClient.get).toHaveBeenCalledWith('/api/v1/dogs', {
        params: { page: 1, customerId: '7' },
      })
    })

    it('ruft ohne customerId in der Route keinen customerId-Parameter auf', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } })

      mountView()
      await flushPromises()

      expect(apiClient.get).toHaveBeenCalledWith('/api/v1/dogs', { params: { page: 1 } })
    })
  })
})
