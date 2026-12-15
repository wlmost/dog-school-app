import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import AnamnesisTemplateSharingModal from '@/components/anamnesis/AnamnesisTemplateSharingModal.vue'
import apiClient from '@/api/client'
import { anamnesisTemplatesApi, type AnamnesisTemplate } from '@/api/anamnesis'
import { useAuthStore } from '@/stores/auth'

vi.mock('@/stores/auth', () => ({
  useAuthStore: vi.fn(),
}))

vi.mock('@/api/client', () => ({
  default: { get: vi.fn() },
}))

vi.mock('@/api/anamnesis', () => ({
  anamnesisTemplatesApi: {
    syncShares: vi.fn(),
  },
}))

function mockAuth(id: number): void {
  vi.mocked(useAuthStore).mockReturnValue({ user: { id, role: 'trainer' } } as any)
}

const trainerOptions = [
  { id: 5, firstName: 'Anna', lastName: 'Admin', fullName: 'Anna Admin' },
  { id: 7, firstName: 'Bert', lastName: 'Berger', fullName: 'Bert Berger' },
  { id: 9, firstName: 'Clara', lastName: 'Carlsen', fullName: 'Clara Carlsen' },
]

function mockTrainerOptions(): void {
  vi.mocked(apiClient.get).mockResolvedValue({ data: { data: trainerOptions } })
}

const ownTemplate: AnamnesisTemplate = {
  id: 10,
  trainerId: 5,
  name: 'Welpen-Anamnese',
  description: null,
  isDefault: false,
  createdAt: '2026-01-01T10:00:00.000000Z',
  updatedAt: '2026-01-01T10:00:00.000000Z',
  sharedWithTrainerIds: [7],
}

// Analog zum Precedent `CustomerFormModal.test.ts`: die Komponente lädt die
// Trainerliste über einen `watch(() => props.isOpen, ...)`-Handler (ohne
// `immediate`) — ein Mount direkt mit `isOpen: true` löst den Watcher nicht
// aus. Daher erst geschlossen mounten, dann per `setProps` öffnen.
async function openModal(props: Partial<{ template: AnamnesisTemplate | null }> = {}) {
  const wrapper = mount(AnamnesisTemplateSharingModal, {
    props: { isOpen: false, template: props.template ?? ownTemplate },
  })
  await wrapper.setProps({ isOpen: true })
  await flushPromises()
  return wrapper
}

describe('AnamnesisTemplateSharingModal', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockAuth(5)
  })

  describe('Vorbefüllung', () => {
    it('lädt beim Öffnen die Trainerliste und zeigt die aktuell freigegebenen Trainer vorausgewählt an', async () => {
      mockTrainerOptions()
      const wrapper = await openModal()

      expect(apiClient.get).toHaveBeenCalledWith('/api/v1/trainers/options')

      const checkboxes = wrapper.findAll('input[type="checkbox"]')
      const checkedValues = checkboxes
        .filter(c => (c.element as HTMLInputElement).checked)
        .map(c => Number((c.element as HTMLInputElement).value))
      expect(checkedValues).toEqual([7])
    })

    it('entfernt den eingeloggten Trainer selbst aus der Auswahlliste', async () => {
      mockTrainerOptions()
      const wrapper = await openModal()

      expect(wrapper.text()).not.toContain('Anna Admin')
      expect(wrapper.text()).toContain('Bert Berger')
      expect(wrapper.text()).toContain('Clara Carlsen')
    })

    it('zeigt keine Vorauswahl, wenn die Vorlage noch nicht freigegeben wurde', async () => {
      mockTrainerOptions()
      const templateWithoutShares: AnamnesisTemplate = { ...ownTemplate, sharedWithTrainerIds: [] }
      const wrapper = await openModal({ template: templateWithoutShares })

      const checkboxes = wrapper.findAll('input[type="checkbox"]')
      expect(checkboxes.every(c => !(c.element as HTMLInputElement).checked)).toBe(true)
    })
  })

  describe('Fehler beim Laden der Trainerliste', () => {
    it('zeigt nur die Fehlermeldung an, nicht zusätzlich den "Keine weiteren Trainer verfügbar"-Platzhalter', async () => {
      vi.mocked(apiClient.get).mockRejectedValue({
        isAxiosError: true,
        response: { status: 500, data: {} },
      })
      const wrapper = await openModal()

      expect(wrapper.text()).toContain('Die Trainerliste konnte nicht geladen werden.')
      expect(wrapper.text()).not.toContain('Keine weiteren Trainer verfügbar.')
    })
  })

  describe('Auswahländerung', () => {
    it('aktualisiert die Auswahl, wenn ein zusätzlicher Trainer angehakt wird', async () => {
      mockTrainerOptions()
      vi.mocked(anamnesisTemplatesApi.syncShares).mockResolvedValue({ ...ownTemplate, sharedWithTrainerIds: [7, 9] })
      const wrapper = await openModal()

      const checkboxes = wrapper.findAll('input[type="checkbox"]')
      const claraCheckbox = checkboxes.find(c => (c.element as HTMLInputElement).value === '9')
      expect(claraCheckbox, 'Checkbox für Clara Carlsen muss gefunden werden').toBeDefined()
      await claraCheckbox!.setValue(true)

      await wrapper.find('button.bg-indigo-600').trigger('click')
      await flushPromises()

      expect(anamnesisTemplatesApi.syncShares).toHaveBeenCalledWith(10, [7, 9])
    })

    it('aktualisiert die Auswahl, wenn ein Trainer wieder abgehakt wird', async () => {
      mockTrainerOptions()
      vi.mocked(anamnesisTemplatesApi.syncShares).mockResolvedValue({ ...ownTemplate, sharedWithTrainerIds: [] })
      const wrapper = await openModal()

      const checkboxes = wrapper.findAll('input[type="checkbox"]')
      const bertCheckbox = checkboxes.find(c => (c.element as HTMLInputElement).value === '7')
      expect(bertCheckbox, 'Checkbox für Bert Berger muss gefunden werden').toBeDefined()
      await bertCheckbox!.setValue(false)

      await wrapper.find('button.bg-indigo-600').trigger('click')
      await flushPromises()

      expect(anamnesisTemplatesApi.syncShares).toHaveBeenCalledWith(10, [])
    })
  })

  describe('Speichern', () => {
    it('ruft syncShares mit der Template-ID und den ausgewählten Trainer-IDs auf und emittiert "saved"', async () => {
      mockTrainerOptions()
      vi.mocked(anamnesisTemplatesApi.syncShares).mockResolvedValue(ownTemplate)
      const wrapper = await openModal()

      await wrapper.find('button.bg-indigo-600').trigger('click')
      await flushPromises()

      expect(anamnesisTemplatesApi.syncShares).toHaveBeenCalledWith(10, [7])
      expect(wrapper.emitted('saved')).toHaveLength(1)
      expect(wrapper.emitted('close')).toBeUndefined()
    })

    it('zeigt bei einem Fehler (z.B. 403/422) eine verständliche Meldung an, ohne "saved" oder "close" zu emittieren', async () => {
      mockTrainerOptions()
      vi.mocked(anamnesisTemplatesApi.syncShares).mockRejectedValue({
        isAxiosError: true,
        response: { status: 422, data: { message: 'Standard-Vorlagen können nicht gezielt freigegeben werden.' } },
      })
      const wrapper = await openModal()

      await wrapper.find('button.bg-indigo-600').trigger('click')
      await flushPromises()

      expect(wrapper.text()).toContain('Standard-Vorlagen können nicht gezielt freigegeben werden.')
      expect(wrapper.emitted('saved')).toBeUndefined()
      expect(wrapper.emitted('close')).toBeUndefined()
      // Das Modal selbst entscheidet nicht über sein Schließen (das macht die
      // Eltern-Komponente via `isOpen`) — hier beweisen wir nur, dass kein
      // ungewollter close-Event ausgelöst wurde und das Modal weiterhin rendert.
      expect(wrapper.find('.fixed').exists()).toBe(true)
    })

    it('fällt auf eine generische Meldung zurück, wenn das Backend keine Nachricht liefert', async () => {
      mockTrainerOptions()
      vi.mocked(anamnesisTemplatesApi.syncShares).mockRejectedValue({
        isAxiosError: true,
        response: { status: 403, data: {} },
      })
      const wrapper = await openModal()

      await wrapper.find('button.bg-indigo-600').trigger('click')
      await flushPromises()

      expect(wrapper.text()).toContain('Die Freigabe konnte nicht gespeichert werden.')
    })
  })

  describe('Schließen', () => {
    it('emittiert "close", wenn auf "Abbrechen" geklickt wird', async () => {
      mockTrainerOptions()
      const wrapper = await openModal()

      await wrapper.find('button.border-gray-300').trigger('click')

      expect(wrapper.emitted('close')).toHaveLength(1)
    })
  })
})
