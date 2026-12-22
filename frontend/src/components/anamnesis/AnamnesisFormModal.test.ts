import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import AnamnesisFormModal from '@/components/anamnesis/AnamnesisFormModal.vue'
import {
  anamnesisResponsesApi,
  anamnesisTemplatesApi,
  type AnamnesisQuestion,
  type AnamnesisResponse,
} from '@/api/anamnesis'

vi.mock('@/api/anamnesis', () => ({
  anamnesisResponsesApi: {
    getById: vi.fn(),
  },
  anamnesisTemplatesApi: {
    getQuestions: vi.fn(),
  },
}))

// Simuliert das Listen-Objekt aus `anamnesisResponsesApi.getAll()` /
// `AnamnesisResponseController::index()`: dort wird die `answers`-Relation
// nicht eager geladen, das Feld fehlt daher auf dem Props-Objekt.
const responseFromList: AnamnesisResponse = {
  id: 5,
  dogId: 1,
  templateId: 2,
  completedAt: null,
  completedBy: null,
  createdAt: '2026-12-01T00:00:00Z',
  updatedAt: '2026-12-01T00:00:00Z',
}

const questionsOfTemplate: AnamnesisQuestion[] = [
  {
    id: 10,
    templateId: 2,
    questionText: 'Wie verhält sich der Hund bei Fremden?',
    questionType: 'text' as const,
    isRequired: false,
    order: 0,
    options: null,
    helpText: null,
  },
  {
    id: 11,
    templateId: 2,
    questionText: 'Welche Verhaltensweisen zeigt der Hund?',
    questionType: 'checkbox' as const,
    isRequired: false,
    order: 1,
    options: ['Bellen', 'Zerren'],
    helpText: null,
  },
]

// Fragen-Set für den Radio-/Select-Fall, analog `questionsOfTemplate`, aber
// mit eigener `templateId: 7`, damit der Test unten eindeutig nachweisen
// kann, dass `loadTemplate()` die frisch geladene `templateId` verwendet.
const radioSelectQuestionsOfTemplate: AnamnesisQuestion[] = [
  {
    id: 20,
    templateId: 7,
    questionText: 'Wie reagiert der Hund auf andere Hunde?',
    questionType: 'radio' as const,
    isRequired: false,
    order: 0,
    options: ['Entspannt', 'Unsicher', 'Aggressiv'],
    helpText: null,
  },
  {
    id: 21,
    templateId: 7,
    questionText: 'Wie ist der Ernährungszustand?',
    questionType: 'select' as const,
    isRequired: false,
    order: 1,
    options: ['Untergewichtig', 'Normal', 'Übergewichtig'],
    helpText: null,
  },
]

// Das, was `anamnesisResponsesApi.getById()` (Backend `show()`, lädt
// `answers.question` eager) tatsächlich liefert — im Gegensatz zum
// unvollständigen Listen-Objekt oben.
const fullResponseWithAnswers: AnamnesisResponse = {
  ...responseFromList,
  answers: [
    { id: 100, responseId: 5, questionId: 10, answerValue: 'Freundlich' },
    { id: 101, responseId: 5, questionId: 11, answerValue: JSON.stringify(['Bellen', 'Zerren']) },
  ],
}

// Bewusst abweichende `dogId`/`templateId` gegenüber `responseFromList`, um
// nachzuweisen, dass `form.value.dogId`/`form.value.templateId` aus der
// frisch geladenen `getById()`-Antwort stammen und nicht aus dem
// (unvollständigen) Props-Objekt — siehe T01-Akzeptanzkriterium "entsprechen
// den Werten der frisch geladenen Antwort, nicht denen des Listen-Objekts".
const fullResponseWithDifferingIdsAndRadioSelectAnswers: AnamnesisResponse = {
  ...responseFromList,
  dogId: 99,
  templateId: 7,
  answers: [
    { id: 200, responseId: 5, questionId: 20, answerValue: 'Unsicher' },
    { id: 201, responseId: 5, questionId: 21, answerValue: 'Normal' },
  ],
}

// `loadExisting()` wird über den `watch` auf `props.modelValue` ausgelöst
// (kein `immediate: true`), analog zum echten Öffnen des Modals in
// `AnamnesisView.vue::editResponse()`: erst `modelValue: false` mounten,
// dann auf `true` wechseln.
async function mountEditModal() {
  const wrapper = mount(AnamnesisFormModal, {
    props: {
      modelValue: false,
      anamnesisResponse: responseFromList,
      templates: [],
      dogs: [],
    },
    // Die Komponente rendert ihren Inhalt per <Teleport to="body">. Ohne
    // Stub landet der Inhalt außerhalb des von `wrapper.find()`/`wrapper.text()`
    // durchsuchten Baums, siehe Vue-Test-Utils-Doku zu Teleport.
    global: {
      stubs: {
        teleport: true,
      },
    },
  })
  await wrapper.setProps({ modelValue: true })
  return wrapper
}

describe('AnamnesisFormModal', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  describe('Bearbeiten-Modus: Vorbefüllung bestehender Antworten', () => {
    it('befüllt die Formularfelder aus getById(), nicht aus dem unvollständigen Listen-Objekt', async () => {
      vi.mocked(anamnesisResponsesApi.getById).mockResolvedValue(fullResponseWithAnswers)
      vi.mocked(anamnesisTemplatesApi.getQuestions).mockResolvedValue({ data: questionsOfTemplate })

      const wrapper = await mountEditModal()
      await flushPromises()

      expect(anamnesisResponsesApi.getById).toHaveBeenCalledTimes(1)
      expect(anamnesisResponsesApi.getById).toHaveBeenCalledWith(responseFromList.id)

      // Text-Frage: aus fullResponseWithAnswers.answers befüllt, nicht leer.
      const textInput = wrapper.find('input[type="text"]')
      expect(textInput.exists()).toBe(true)
      expect((textInput.element as HTMLInputElement).value).toBe('Freundlich')

      // Checkbox-Frage: beide zuvor gespeicherten Optionen sind angehakt.
      const checkboxInputs = wrapper.findAll('input[type="checkbox"]')
      expect(checkboxInputs).toHaveLength(2)
      expect(checkboxInputs.every(input => (input.element as HTMLInputElement).checked)).toBe(true)
    })

    it('zeigt eine Fehlermeldung, wenn getById() fehlschlägt, statt abzustürzen', async () => {
      vi.mocked(anamnesisResponsesApi.getById).mockRejectedValue(new Error('Netzwerkfehler'))

      const wrapper = await mountEditModal()
      await flushPromises()

      expect(anamnesisResponsesApi.getById).toHaveBeenCalledTimes(1)
      expect(anamnesisTemplatesApi.getQuestions).not.toHaveBeenCalled()
      expect(wrapper.text()).toContain('Fehler beim Laden der bestehenden Antworten')
    })

    it('befüllt Radio- und Select-Fragen und lädt die Fragen anhand der templateId aus getById(), nicht aus den Props', async () => {
      vi.mocked(anamnesisResponsesApi.getById).mockResolvedValue(fullResponseWithDifferingIdsAndRadioSelectAnswers)
      vi.mocked(anamnesisTemplatesApi.getQuestions).mockResolvedValue({ data: radioSelectQuestionsOfTemplate })

      const wrapper = await mountEditModal()
      await flushPromises()

      // `loadTemplate()` wird mit der templateId aus der getById()-Antwort
      // (7) aufgerufen, nicht mit der der Props (2) — Beleg, dass
      // form.value.templateId aus der frisch geladenen Antwort stammt.
      expect(anamnesisTemplatesApi.getQuestions).toHaveBeenCalledWith(7)

      // Radio-Frage: die zuvor gespeicherte Option ist ausgewählt.
      const checkedRadio = wrapper.find('input[type="radio"][value="Unsicher"]')
      expect(checkedRadio.exists()).toBe(true)
      expect((checkedRadio.element as HTMLInputElement).checked).toBe(true)

      // Select-Frage: die zuvor gespeicherte Option ist ausgewählt.
      const select = wrapper.find('select')
      expect(select.exists()).toBe(true)
      expect((select.element as HTMLSelectElement).value).toBe('Normal')
    })

    it('zeigt keinen Fehler und stürzt nicht ab, wenn getById() erfolgreich aber ohne answers-Feld antwortet', async () => {
      vi.mocked(anamnesisResponsesApi.getById).mockResolvedValue(responseFromList)
      vi.mocked(anamnesisTemplatesApi.getQuestions).mockResolvedValue({ data: questionsOfTemplate })

      const wrapper = await mountEditModal()
      await flushPromises()

      expect(anamnesisResponsesApi.getById).toHaveBeenCalledTimes(1)
      expect(wrapper.text()).not.toContain('Fehler beim Laden der bestehenden Antworten')

      const textInput = wrapper.find('input[type="text"]')
      expect(textInput.exists()).toBe(true)
      expect((textInput.element as HTMLInputElement).value).toBe('')
    })
  })

  describe('Erstellen-Modus', () => {
    it('ruft getById() nicht auf, wenn keine anamnesisResponse-Prop übergeben wird', async () => {
      const wrapper = mount(AnamnesisFormModal, {
        props: {
          modelValue: false,
          anamnesisResponse: null,
          templates: [],
          dogs: [],
        },
        global: {
          stubs: {
            teleport: true,
          },
        },
      })
      await wrapper.setProps({ modelValue: true })
      await flushPromises()

      expect(anamnesisResponsesApi.getById).not.toHaveBeenCalled()
      expect(wrapper.text()).toContain('Neue Anamnese erstellen')
    })
  })
})
