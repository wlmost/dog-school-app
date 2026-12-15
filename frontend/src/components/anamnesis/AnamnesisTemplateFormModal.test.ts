import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import AnamnesisTemplateFormModal from '@/components/anamnesis/AnamnesisTemplateFormModal.vue'
import { anamnesisTemplatesApi } from '@/api/anamnesis'

vi.mock('@/api/anamnesis', () => ({
  anamnesisTemplatesApi: {
    createTemplate: vi.fn(),
    updateTemplate: vi.fn(),
  },
}))

const existingTemplate = {
  id: 3,
  name: 'Welpen-Anamnese',
  description: 'Fragen für Welpenkunden',
  questions: [
    {
      id: 1,
      questionText: 'Wie alt ist der Hund?',
      questionType: 'text',
      isRequired: true,
      options: null,
    },
  ],
}

async function mountModalWithOneQuestion(template?: Record<string, unknown>) {
  const wrapper = mount(AnamnesisTemplateFormModal, {
    props: {
      isOpen: true,
      template,
    },
  })
  await flushPromises()

  if (!template) {
    await wrapper.find('button[title="Frage entfernen"]').exists()
    // Im Create-Modus existiert noch keine Frage — eine hinzufügen und befüllen,
    // damit isValid true wird.
    const addButton = wrapper.findAll('button').find(b => b.text().includes('Frage hinzufügen'))
    await addButton?.trigger('click')
    await wrapper.find('input[placeholder="Frage eingeben..."]').setValue('Wie alt ist der Hund?')
  }

  await wrapper.find('input[placeholder="z.B. Welpen-Anamnese"]').setValue('Neue Vorlage')

  return wrapper
}

describe('AnamnesisTemplateFormModal', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(anamnesisTemplatesApi.createTemplate).mockResolvedValue({} as any)
    vi.mocked(anamnesisTemplatesApi.updateTemplate).mockResolvedValue({} as any)
  })

  describe('Speichern im Erstellen-Modus', () => {
    it('ruft createTemplate ohne isDefault-Feld im Payload auf', async () => {
      const wrapper = await mountModalWithOneQuestion()

      await wrapper.find('button:not([title]):not([type="button"])').exists()
      const saveButton = wrapper.findAll('button').find(b => b.text() === 'Speichern')
      await saveButton?.trigger('click')
      await flushPromises()

      expect(anamnesisTemplatesApi.createTemplate).toHaveBeenCalledTimes(1)
      const payload = vi.mocked(anamnesisTemplatesApi.createTemplate).mock.calls[0]![0]
      expect(payload).not.toHaveProperty('isDefault')
      expect(Object.keys(payload).sort()).toEqual(['description', 'name', 'questions'])
    })
  })

  describe('Speichern im Bearbeiten-Modus', () => {
    it('ruft updateTemplate ohne isDefault-Feld im Payload auf', async () => {
      const wrapper = await mountModalWithOneQuestion(existingTemplate)

      const saveButton = wrapper.findAll('button').find(b => b.text() === 'Speichern')
      await saveButton?.trigger('click')
      await flushPromises()

      expect(anamnesisTemplatesApi.updateTemplate).toHaveBeenCalledTimes(1)
      const [id, payload] = vi.mocked(anamnesisTemplatesApi.updateTemplate).mock.calls[0]!
      expect(id).toBe(existingTemplate.id)
      expect(payload).not.toHaveProperty('isDefault')
      expect(Object.keys(payload).sort()).toEqual(['description', 'name', 'questions'])
    })
  })
})
