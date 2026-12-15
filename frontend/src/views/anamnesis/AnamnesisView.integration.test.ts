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

// Integrationstest für T11: den "Freigeben"-Button in `AnamnesisView.vue`
// (Sichtbarkeitsbedingung `!template.isDefault && template.trainerId ===
// currentUser?.id`, siehe `tasks.md` T11 und `task-T11.notes.md`) sowie den
// kompletten Pfad Button-Klick -> `openSharingModal()` -> echtes
// `AnamnesisTemplateSharingModal.vue` (kein Stub) -> `syncShares()` ->
// `handleSharingSaved()`. Nur die hier nicht relevanten Geschwister-Modals
// bleiben gestubbt (identisches Muster wie oben).
describe('"Freigeben"-Button-Sichtbarkeit und Integration AnamnesisView <-> echtes AnamnesisTemplateSharingModal', () => {
  const ownNonDefaultTemplate: AnamnesisTemplate = {
    id: 2,
    trainerId: 5,
    name: 'Eigene Welpen-Anamnese',
    description: null,
    isDefault: false,
    createdAt: '2026-01-01T10:00:00.000000Z',
    updatedAt: '2026-01-01T10:00:00.000000Z',
    sharedWithTrainerIds: [7],
  }

  const ownDefaultTemplate: AnamnesisTemplate = {
    id: 3,
    // Fachlich wäre eine Default-Vorlage normalerweise trainerId: null;
    // hier bewusst trainerId: 5 gesetzt, um die isDefault-Bedingung isoliert
    // von der Eigentümer-Bedingung zu prüfen (siehe Akzeptanzkriterium 1).
    trainerId: 5,
    name: 'Standard-Vorlage',
    description: null,
    isDefault: true,
    createdAt: '2026-01-01T10:00:00.000000Z',
    updatedAt: '2026-01-01T10:00:00.000000Z',
  }

  const foreignNonDefaultTemplate: AnamnesisTemplate = {
    id: 4,
    trainerId: 99,
    name: 'Fremde Vorlage von Trainer 99',
    description: null,
    isDefault: false,
    createdAt: '2026-01-01T10:00:00.000000Z',
    updatedAt: '2026-01-01T10:00:00.000000Z',
  }

  const trainerOptions = [
    { id: 5, firstName: 'Eigener', lastName: 'Trainer', fullName: 'Eigener Trainer' },
    { id: 7, firstName: 'Bert', lastName: 'Berger', fullName: 'Bert Berger' },
  ]

  function mockApiGetForSharing(opts: {
    templates: AnamnesisTemplate[]
    templatesAfterSave?: AnamnesisTemplate[]
    templateDetail?: AnamnesisTemplate
    templateDetailError?: unknown
  }): void {
    templatesCallCount = 0
    vi.mocked(apiClient.get).mockImplementation(((url: string) => {
      if (url === '/api/v1/anamnesis-templates') {
        templatesCallCount++
        const data = templatesCallCount === 1 ? opts.templates : (opts.templatesAfterSave ?? opts.templates)
        return Promise.resolve({ data: { data } })
      }
      if (url === '/api/v1/anamnesis-responses') {
        return Promise.resolve({ data: { data: [] } })
      }
      if (url === '/api/v1/dogs') {
        return Promise.resolve({ data: { data: [] } })
      }
      if (url === '/api/v1/trainers/options') {
        return Promise.resolve({ data: { data: trainerOptions } })
      }
      if (/^\/api\/v1\/anamnesis-templates\/\d+$/.test(url)) {
        if (opts.templateDetailError) {
          return Promise.reject(opts.templateDetailError)
        }
        return Promise.resolve({ data: { data: opts.templateDetail } })
      }
      return Promise.reject(new Error(`unerwartete URL im Test: ${url}`))
    }) as any)
  }

  beforeEach(() => {
    vi.clearAllMocks()
    mockTrainerAuth()
  })

  it('zeigt den "Freigeben"-Button nur bei der eigenen, nicht-default Vorlage — nicht bei der fremden Vorlage', async () => {
    mockApiGetForSharing({ templates: [ownNonDefaultTemplate, foreignNonDefaultTemplate] })
    const wrapper = await mountView()

    const shareButtons = wrapper.findAll('button[title="Freigeben"]')
    expect(shareButtons).toHaveLength(1)
    expect(wrapper.text()).toContain(ownNonDefaultTemplate.name)
    expect(wrapper.text()).toContain(foreignNonDefaultTemplate.name)
  })

  it('zeigt den "Freigeben"-Button nicht bei einer eigenen Default-Vorlage', async () => {
    mockApiGetForSharing({ templates: [ownDefaultTemplate] })
    const wrapper = await mountView()

    // Default-Vorlagen laufen über den "Standard-Vorlagen"-Tab.
    const defaultTab = wrapper.findAll('nav button').find(b => b.text() === 'Standard-Vorlagen')
    expect(defaultTab, 'Tab "Standard-Vorlagen" muss gefunden werden').toBeDefined()
    await defaultTab!.trigger('click')

    expect(wrapper.text()).toContain(ownDefaultTemplate.name)
    expect(wrapper.find('button[title="Freigeben"]').exists()).toBe(false)
  })

  it('lädt beim Klick auf "Freigeben" frische Freigabe-Details über GET show() und öffnet das echte Modal vorbefüllt', async () => {
    mockApiGetForSharing({
      templates: [ownNonDefaultTemplate],
      templateDetail: ownNonDefaultTemplate,
    })
    const wrapper = await mountView()

    await wrapper.find('button[title="Freigeben"]').trigger('click')
    await flushPromises()

    expect(apiClient.get).toHaveBeenCalledWith(`/api/v1/anamnesis-templates/${ownNonDefaultTemplate.id}`)
    expect(apiClient.get).toHaveBeenCalledWith('/api/v1/trainers/options')

    // Das echte Modal ist jetzt offen und die vorab freigegebenen Trainer
    // (sharedWithTrainerIds: [7]) sind vorausgewählt.
    expect(wrapper.find('.fixed').exists()).toBe(true)
    const checkboxes = wrapper.findAll('input[type="checkbox"]')
    const checkedValues = checkboxes
      .filter(c => (c.element as HTMLInputElement).checked)
      .map(c => Number((c.element as HTMLInputElement).value))
    expect(checkedValues).toEqual([7])
  })

  it('zeigt bei einem Fehler beim Laden der Freigabe-Details eine Fehlermeldung an und öffnet das Modal nicht', async () => {
    const loadError = { isAxiosError: true, response: { status: 403, data: { message: 'Keine Berechtigung.' } } }
    mockApiGetForSharing({
      templates: [ownNonDefaultTemplate],
      templateDetailError: loadError,
    })
    const wrapper = await mountView()

    await wrapper.find('button[title="Freigeben"]').trigger('click')
    await flushPromises()

    expect(handleApiError).toHaveBeenCalledWith(loadError, 'Fehler beim Laden der Freigabe-Details')
    expect(wrapper.find('.fixed').exists()).toBe(false)
  })

  it('speichert die Freigabe über das echte Modal, lädt die Vorlagenliste neu, zeigt eine Erfolgsmeldung und schließt das Modal', async () => {
    const sharedTemplateAfterSave: AnamnesisTemplate = { ...ownNonDefaultTemplate, sharedWithTrainerIds: [7] }
    mockApiGetForSharing({
      templates: [ownNonDefaultTemplate],
      templatesAfterSave: [sharedTemplateAfterSave],
      templateDetail: ownNonDefaultTemplate,
    })
    vi.mocked(apiClient.put).mockResolvedValueOnce({ data: { data: sharedTemplateAfterSave } })
    const wrapper = await mountView()

    await wrapper.find('button[title="Freigeben"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('.fixed').exists()).toBe(true)

    await wrapper.find('button.bg-indigo-600').trigger('click')
    await flushPromises()

    expect(apiClient.put).toHaveBeenCalledWith(
      `/api/v1/anamnesis-templates/${ownNonDefaultTemplate.id}/shares`,
      { trainerIds: [7] }
    )
    expect(templatesCallCount).toBe(2)
    expect(showSuccess).toHaveBeenCalledWith(
      'Freigabe gespeichert',
      'Die Freigabe wurde erfolgreich aktualisiert'
    )
    expect(wrapper.find('.fixed').exists()).toBe(false)
  })
})
