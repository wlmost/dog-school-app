import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import AnamnesisTemplateImportButton from '@/components/anamnesis/AnamnesisTemplateImportButton.vue'
import { anamnesisTemplatesApi, type AnamnesisTemplate } from '@/api/anamnesis'
import { useAuthStore } from '@/stores/auth'

vi.mock('@/stores/auth', () => ({
  useAuthStore: vi.fn(),
}))

vi.mock('@/api/anamnesis', () => ({
  anamnesisTemplatesApi: {
    importFromFile: vi.fn(),
  },
}))

function mockAuth(role: 'admin' | 'trainer' | 'customer' | null): void {
  vi.mocked(useAuthStore).mockReturnValue({ user: role ? { id: 1, role } : null } as any)
}

const sampleTemplate: AnamnesisTemplate = {
  id: 42,
  trainerId: null,
  name: 'Importierte Vorlage',
  description: null,
  isDefault: true,
  createdAt: '2026-01-01T10:00:00.000000Z',
  updatedAt: '2026-01-01T10:00:00.000000Z',
}

// jsdom/happy-dom erlauben kein direktes Zuweisen an `input.files` per
// Konstruktor-Semantik — die Property muss über `Object.defineProperty`
// überschrieben werden, um ein ausgewähltes File im Test zu simulieren.
function selectFile(input: HTMLInputElement, file: File): void {
  Object.defineProperty(input, 'files', {
    value: [file],
    configurable: true,
  })
}

describe('AnamnesisTemplateImportButton', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  describe('Sichtbarkeit', () => {
    it('zeigt den Button für die Rolle admin', () => {
      mockAuth('admin')
      const wrapper = mount(AnamnesisTemplateImportButton)

      expect(wrapper.find('button').exists()).toBe(true)
    })

    it('zeigt den Button für die Rolle trainer', () => {
      mockAuth('trainer')
      const wrapper = mount(AnamnesisTemplateImportButton)

      expect(wrapper.find('button').exists()).toBe(true)
    })

    it('zeigt den Button NICHT für die Rolle customer', () => {
      mockAuth('customer')
      const wrapper = mount(AnamnesisTemplateImportButton)

      expect(wrapper.find('button').exists()).toBe(false)
      expect(wrapper.find('input[type="file"]').exists()).toBe(false)
    })

    it('zeigt den Button nicht ohne angemeldeten Nutzer', () => {
      mockAuth(null)
      const wrapper = mount(AnamnesisTemplateImportButton)

      expect(wrapper.find('button').exists()).toBe(false)
    })
  })

  describe('Erfolgreicher Import', () => {
    it('ruft importFromFile mit der ausgewählten Datei auf und emittiert "imported" mit der neuen Vorlage', async () => {
      mockAuth('trainer')
      vi.mocked(anamnesisTemplatesApi.importFromFile).mockResolvedValue(sampleTemplate)
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, file)
      await input.trigger('change')
      await flushPromises()

      expect(anamnesisTemplatesApi.importFromFile).toHaveBeenCalledWith(file)
      expect(wrapper.emitted('imported')).toHaveLength(1)
      expect(wrapper.emitted('imported')![0]).toEqual([sampleTemplate])
      expect(wrapper.emitted('error')).toBeUndefined()
    })

    it('setzt den Dateiwert zurück, damit dieselbe Datei erneut ausgewählt werden kann', async () => {
      mockAuth('trainer')
      vi.mocked(anamnesisTemplatesApi.importFromFile).mockResolvedValue(sampleTemplate)
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, file)
      await input.trigger('change')
      await flushPromises()

      expect((input.element as HTMLInputElement).value).toBe('')
    })
  })

  describe('Fehlerhafter Import (422)', () => {
    it('emittiert "error" mit der Backend-Fehlermeldung, ohne "imported" zu emittieren', async () => {
      mockAuth('trainer')
      vi.mocked(anamnesisTemplatesApi.importFromFile).mockRejectedValue({
        isAxiosError: true,
        response: { status: 422, data: { message: 'Die Datei enthält kein gültiges JSON.' } },
      })
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      const file = new File(['not valid json'], 'broken.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, file)
      await input.trigger('change')
      await flushPromises()

      expect(wrapper.emitted('error')).toHaveLength(1)
      expect(wrapper.emitted('error')![0]).toEqual(['Die Datei enthält kein gültiges JSON.'])
      expect(wrapper.emitted('imported')).toBeUndefined()
    })

    it('fällt auf eine generische Meldung zurück, wenn das Backend keine Nachricht liefert', async () => {
      mockAuth('admin')
      vi.mocked(anamnesisTemplatesApi.importFromFile).mockRejectedValue({
        isAxiosError: true,
        response: { status: 422, data: {} },
      })
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      const file = new File(['not valid json'], 'broken.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, file)
      await input.trigger('change')
      await flushPromises()

      expect(wrapper.emitted('error')![0]).toEqual(['Die Vorlage konnte nicht importiert werden.'])
    })

    it('zeigt den Button und die bisherige Liste nicht an (keine Seitennavigation) — der Button bleibt nach einem Fehler weiterhin nutzbar', async () => {
      mockAuth('trainer')
      vi.mocked(anamnesisTemplatesApi.importFromFile).mockRejectedValue({
        isAxiosError: true,
        response: { status: 422, data: { message: 'Ungültig' } },
      })
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      const file = new File(['not valid json'], 'broken.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, file)
      await input.trigger('change')
      await flushPromises()

      expect(wrapper.find('button').exists()).toBe(true)
      expect(wrapper.find('button').attributes('disabled')).toBeUndefined()
    })
  })

  describe('Kein Datei-Auswahl-Abbruch', () => {
    it('ruft importFromFile nicht auf, wenn kein File ausgewählt wurde', async () => {
      mockAuth('trainer')
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      selectFile(input.element as HTMLInputElement, undefined as unknown as File)
      Object.defineProperty(input.element, 'files', { value: [], configurable: true })
      await input.trigger('change')
      await flushPromises()

      expect(anamnesisTemplatesApi.importFromFile).not.toHaveBeenCalled()
      expect(wrapper.emitted('imported')).toBeUndefined()
      expect(wrapper.emitted('error')).toBeUndefined()
    })

    it('bleibt nach einem Dialog-Abbruch nutzbar und zeigt keinen "Importiere..."-Zustand', async () => {
      mockAuth('trainer')
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      Object.defineProperty(input.element, 'files', { value: [], configurable: true })
      await input.trigger('change')
      await flushPromises()

      const button = wrapper.find('button')
      expect(button.attributes('disabled')).toBeUndefined()
      expect(button.text()).toBe('JSON importieren')
    })
  })

  describe('Mehrfacher Import hintereinander', () => {
    it('importiert eine zweite, andere Datei erfolgreich nach einem bereits abgeschlossenen ersten Import — ohne Neumontage der Komponente', async () => {
      mockAuth('trainer')
      const secondTemplate: AnamnesisTemplate = {
        ...sampleTemplate,
        id: 43,
        name: 'Zweite importierte Vorlage',
      }
      vi.mocked(anamnesisTemplatesApi.importFromFile)
        .mockResolvedValueOnce(sampleTemplate)
        .mockResolvedValueOnce(secondTemplate)
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      const firstFile = new File(['{"name":"Erste"}'], 'erste.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, firstFile)
      await input.trigger('change')
      await flushPromises()

      const secondFile = new File(['{"name":"Zweite"}'], 'zweite.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, secondFile)
      await input.trigger('change')
      await flushPromises()

      expect(anamnesisTemplatesApi.importFromFile).toHaveBeenNthCalledWith(1, firstFile)
      expect(anamnesisTemplatesApi.importFromFile).toHaveBeenNthCalledWith(2, secondFile)
      expect(wrapper.emitted('imported')).toHaveLength(2)
      expect(wrapper.emitted('imported')![0]).toEqual([sampleTemplate])
      expect(wrapper.emitted('imported')![1]).toEqual([secondTemplate])
      expect(wrapper.find('button').attributes('disabled')).toBeUndefined()
    })

    it('erlaubt einen erfolgreichen zweiten Import, nachdem der erste Versuch mit einem 422-Fehler fehlgeschlagen ist', async () => {
      mockAuth('trainer')
      vi.mocked(anamnesisTemplatesApi.importFromFile)
        .mockRejectedValueOnce({
          isAxiosError: true,
          response: { status: 422, data: { message: 'Die Datei enthält kein gültiges JSON.' } },
        })
        .mockResolvedValueOnce(sampleTemplate)
      const wrapper = mount(AnamnesisTemplateImportButton)

      const input = wrapper.find('input[type="file"]')
      const brokenFile = new File(['not valid json'], 'broken.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, brokenFile)
      await input.trigger('change')
      await flushPromises()

      expect(wrapper.emitted('error')).toHaveLength(1)

      const validFile = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })
      selectFile(input.element as HTMLInputElement, validFile)
      await input.trigger('change')
      await flushPromises()

      expect(anamnesisTemplatesApi.importFromFile).toHaveBeenCalledTimes(2)
      expect(wrapper.emitted('imported')).toHaveLength(1)
      expect(wrapper.emitted('imported')![0]).toEqual([sampleTemplate])
    })
  })
})
