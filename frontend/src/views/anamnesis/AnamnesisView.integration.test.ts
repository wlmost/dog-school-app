import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import AnamnesisView from '@/views/anamnesis/AnamnesisView.vue'
import apiClient from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import { handleApiError, showSuccess } from '@/utils/errorHandler'
import type { AnamnesisTemplate } from '@/api/anamnesis'

// Echter Integrationstest für den Event-Vertrag zwischen `AnamnesisView.vue`
// (T10-Einbindung) und der echten `AnamnesisTemplateImportButton.vue`
// (T10): `AnamnesisTemplateImportButton.test.ts` stubbt/mockt die
// Button-Komponente isoliert und beweist nur, dass die Komponente selbst
// korrekt `imported`/`error` emittiert. Dieser Test mountet die *echte*
// `AnamnesisTemplateImportButton.vue` als Kind von `AnamnesisView.vue`
// (kein Stub) und prüft den kompletten Pfad: echte Datei-Auswahl im echten
// Input -> echter `importFromFile`-Aufruf -> echtes Event ->
// `AnamnesisView.vue`s `handleTemplateImported`/`handleTemplateImportError`
// rufen tatsächlich `loadTemplates()` (erneuter GET) bzw. `showSuccess()`/
// `handleApiError()` auf. Nur die hier nicht relevanten Geschwister-Modals
// (`AnamnesisFormModal`, `AnamnesisDetailModal`, `AnamnesisTemplateFormModal`)
// bleiben gestubbt. Siehe auch das Präzedenzmuster in
// `frontend/src/views/invoices/InvoicesView.integration.test.ts`.

vi.mock('@/stores/auth', () => ({
  useAuthStore: vi.fn(),
}))

vi.mock('@/api/client', () => ({
  default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

vi.mock('@/utils/errorHandler', () => ({
  handleApiError: vi.fn(),
  showSuccess: vi.fn(),
  showWarning: vi.fn(),
}))

const siblingModalStubs = {
  AnamnesisFormModal: {
    template: '<div data-testid="anamnesis-form-modal" />',
  },
  AnamnesisDetailModal: {
    template: '<div data-testid="anamnesis-detail-modal" />',
  },
  AnamnesisTemplateFormModal: {
    template: '<div data-testid="anamnesis-template-form-modal" />',
  },
}

const existingTemplate: AnamnesisTemplate = {
  id: 1,
  trainerId: 5,
  name: 'Bestehende Vorlage',
  description: null,
  isDefault: false,
  createdAt: '2026-01-01T10:00:00.000000Z',
  updatedAt: '2026-01-01T10:00:00.000000Z',
}

const importedTemplate: AnamnesisTemplate = {
  id: 99,
  trainerId: 5,
  name: 'Importierte Vorlage',
  description: null,
  isDefault: false,
  createdAt: '2026-02-01T10:00:00.000000Z',
  updatedAt: '2026-02-01T10:00:00.000000Z',
}

function mockTrainerAuth(): void {
  vi.mocked(useAuthStore).mockReturnValue({ user: { id: 5, role: 'trainer' } } as any)
}

// jsdom/happy-dom erlauben kein direktes Zuweisen an `input.files` per
// Konstruktor-Semantik — die Property muss über `Object.defineProperty`
// überschrieben werden, um ein ausgewähltes File im Test zu simulieren
// (1:1 übernommen aus `AnamnesisTemplateImportButton.test.ts`).
function selectFile(input: HTMLInputElement, file: File): void {
  Object.defineProperty(input, 'files', {
    value: [file],
    configurable: true,
  })
}

let templatesCallCount: number

function mockApiGet(initialTemplates: AnamnesisTemplate[]): void {
  templatesCallCount = 0
  vi.mocked(apiClient.get).mockImplementation(((url: string) => {
    if (url === '/api/v1/anamnesis-templates') {
      templatesCallCount++
      const data = templatesCallCount === 1 ? initialTemplates : [...initialTemplates, importedTemplate]
      return Promise.resolve({ data: { data } })
    }
    if (url === '/api/v1/anamnesis-responses') {
      return Promise.resolve({ data: { data: [] } })
    }
    if (url === '/api/v1/dogs') {
      return Promise.resolve({ data: { data: [] } })
    }
    return Promise.reject(new Error(`unerwartete URL im Test: ${url}`))
  }) as any)
}

async function mountView() {
  const wrapper = mount(AnamnesisView, {
    global: {
      stubs: siblingModalStubs,
    },
  })
  await flushPromises()
  return wrapper
}

describe('Event-Vertrag AnamnesisView <-> echtes AnamnesisTemplateImportButton (Integrationstest)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockTrainerAuth()
  })

  it('lädt nach einem echten erfolgreichen Import über das echte Datei-Input die Vorlagenliste neu und zeigt eine Erfolgsmeldung mit dem Vorlagennamen', async () => {
    mockApiGet([existingTemplate])
    vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { data: importedTemplate } })
    const wrapper = await mountView()

    expect(wrapper.text()).toContain(existingTemplate.name)
    expect(wrapper.text()).not.toContain(importedTemplate.name)

    const input = wrapper.find('input[type="file"]')
    expect(input.exists(), 'Das echte Datei-Input der echten AnamnesisTemplateImportButton muss im DOM existieren').toBe(true)

    const file = new File(['{"name":"Importierte Vorlage"}'], 'vorlage.json', { type: 'application/json' })
    selectFile(input.element as HTMLInputElement, file)
    await input.trigger('change')
    await flushPromises()

    // Echter POST der echten Button-Komponente gegen den Import-Endpunkt.
    expect(apiClient.post).toHaveBeenCalledWith(
      '/api/v1/anamnesis-templates/import',
      expect.any(FormData),
      expect.objectContaining({ headers: expect.objectContaining({ 'Content-Type': 'multipart/form-data' }) })
    )
    const sentFormData = vi.mocked(apiClient.post).mock.calls[0]![1] as FormData
    expect(sentFormData.get('file')).toBe(file)

    // `handleTemplateImported` muss tatsächlich `loadTemplates()` erneut
    // ausgelöst haben (zweiter GET gegen die Templates-Route).
    expect(templatesCallCount).toBe(2)
    expect(wrapper.text()).toContain(importedTemplate.name)

    expect(showSuccess).toHaveBeenCalledWith(
      'Vorlage importiert',
      `Die Vorlage "${importedTemplate.name}" wurde erfolgreich importiert`
    )
    expect(handleApiError).not.toHaveBeenCalled()
  })

  it('zeigt bei einem echten fehlgeschlagenen Import (422) die Backend-Fehlermeldung über handleApiError an, ohne die bestehende Vorlagenliste zu verlieren', async () => {
    mockApiGet([existingTemplate])
    vi.mocked(apiClient.post).mockRejectedValueOnce({
      isAxiosError: true,
      response: { status: 422, data: { message: 'Die Datei enthält kein gültiges JSON.' } },
    })
    const wrapper = await mountView()

    const input = wrapper.find('input[type="file"]')
    const file = new File(['not valid json'], 'broken.json', { type: 'application/json' })
    selectFile(input.element as HTMLInputElement, file)
    await input.trigger('change')
    await flushPromises()

    expect(handleApiError).toHaveBeenCalledTimes(1)
    const [passedError, fallbackMessage] = vi.mocked(handleApiError).mock.calls[0]!
    expect(passedError).toBeInstanceOf(Error)
    expect((passedError as Error).message).toBe('Die Datei enthält kein gültiges JSON.')
    expect(fallbackMessage).toBe('Fehler beim Importieren der Vorlage')

    // `handleTemplateImportError` darf `loadTemplates()` NICHT auslösen —
    // die bestehende Liste bleibt unverändert erhalten.
    expect(templatesCallCount).toBe(1)
    expect(wrapper.text()).toContain(existingTemplate.name)
    expect(showSuccess).not.toHaveBeenCalled()
  })
})
