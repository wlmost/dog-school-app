import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import DogOverviewView from '@/views/dogs/DogOverviewView.vue'
import apiClient from '@/api/client'

// `DogOverviewView.vue` liest die Hunde-ID ausschließlich über
// `route.params.id` (siehe design.md T02) — kein echter Router nötig,
// `useRoute()` wird analog zu `CourseDetailView.test.ts` gemockt.
vi.mock('vue-router', () => ({
  useRoute: vi.fn(() => ({ params: { id: '1' } })),
}))

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
  },
}))

// --- Fixtures ---
// Felder exakt in der Shape, die `DogController::overview()` liefert
// (siehe task-T01.notes.md: `{ dog: {...}, courses: [...] }`, DogResource /
// AnamnesisResponseResource / TrainingLogResource / BookingResource /
// CourseResource).
function makeOverviewResponse(overrides: Record<string, unknown> = {}) {
  return {
    dog: {
      id: 1,
      name: 'Bello',
      breed: 'Labrador',
      dateOfBirth: '2022-01-15',
      gender: 'male',
      ownerSince: '2022-03-01',
      ageAtAcquisition: 2,
      origin: 'Züchter',
      neutered: true,
      weight: 28.5,
      color: 'Schwarz',
      chipNumber: '123456789',
      specialNeeds: null,
      customer: {
        id: 10,
        fullAddress: 'Musterstraße 1, 12345 Musterstadt',
        user: {
          id: 20,
          fullName: 'Erika Musterfrau',
          email: 'erika@example.com',
          phone: '0123456789',
        },
        trainer: {
          id: 30,
          fullName: 'Trainer Trude',
          email: 'trude@example.com',
          phone: null,
        },
      },
      anamnesisResponses: [],
      bookings: [],
      trainingLogs: [],
      ...((overrides.dog as Record<string, unknown>) ?? {}),
    },
    courses: (overrides.courses as unknown[]) ?? [],
  }
}

function mountView() {
  return mount(DogOverviewView)
}

describe('DogOverviewView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  describe('Laden', () => {
    it('zeigt einen Ladezustand während die Übersicht geladen wird', async () => {
      vi.mocked(apiClient.get).mockReturnValue(new Promise(() => {}))

      const wrapper = mountView()
      await nextTick()

      expect(wrapper.text()).toContain('Lade Team-Übersicht...')
    })

    it('ruft den Overview-Endpunkt mit der ID aus der Route auf', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: makeOverviewResponse() })

      mountView()
      await flushPromises()

      expect(apiClient.get).toHaveBeenCalledWith('/api/v1/dogs/1/overview')
    })
  })

  describe('Abschnitte mit Daten', () => {
    it('zeigt alle sechs inhaltlichen Abschnitte plus den Medien-Abschnitt', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: makeOverviewResponse() })

      const wrapper = mountView()
      await flushPromises()

      const headings = wrapper.findAll('h2').map((h) => h.text())
      expect(headings).toEqual([
        'Halter-Stammdaten',
        'Hunde-Stammdaten',
        'Anamnesen',
        'Geplante Trainings',
        'Durchgeführte Trainings',
        'Kurse',
        'Medien',
      ])
    })

    it('zeigt die Halter-Stammdaten aus dog.customer', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: makeOverviewResponse() })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Erika Musterfrau')
      expect(wrapper.text()).toContain('erika@example.com')
      expect(wrapper.text()).toContain('0123456789')
      expect(wrapper.text()).toContain('Musterstraße 1, 12345 Musterstadt')
      expect(wrapper.text()).toContain('Trainer Trude')
    })

    it('zeigt die Hunde-Stammdaten inklusive Geschlecht-Label', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: makeOverviewResponse() })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Bello')
      expect(wrapper.text()).toContain('Labrador')
      expect(wrapper.text()).toContain('Rüde')
      expect(wrapper.text()).toContain('123456789')
    })

    it('zeigt den Anzeigenamen der Anamnese über completedByUser.fullName, nicht über completedBy', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: makeOverviewResponse({
          dog: {
            anamnesisResponses: [
              {
                id: 100,
                templateName: 'Erstanamnese',
                completedAt: '2026-05-01T10:00:00Z',
                completedBy: 20, // rohe FK-ID — darf NICHT angezeigt werden
                completedByUser: { id: 20, fullName: 'Trainer Trude', email: 't@example.com', phone: null },
              },
            ],
          },
        }),
      })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Erstanamnese')
      expect(wrapper.text()).toContain('Trainer Trude')
    })

    it('zeigt den Status-Badge "Stornierung angefragt" für cancellation_requested', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: makeOverviewResponse({
          dog: {
            bookings: [
              {
                id: 200,
                bookingDate: '2026-06-01T00:00:00Z',
                status: 'cancellation_requested',
                trainingSession: { course: { id: 1, name: 'Welpenkurs', courseType: 'group', status: 'active' } },
              },
            ],
          },
        }),
      })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Welpenkurs')
      expect(wrapper.text()).toContain('Stornierung angefragt')
    })

    it('zeigt Trainingsdokumentation inklusive Anhänge ohne Löschmöglichkeit', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: makeOverviewResponse({
          dog: {
            trainingLogs: [
              {
                id: 300,
                progressNotes: 'Guter Fortschritt',
                behaviorNotes: 'Ruhig',
                homework: 'Sitz üben',
                createdAt: '2026-05-02T12:00:00Z',
                trainer: { id: 30, fullName: 'Trainer Trude', email: 't@example.com', phone: null },
                attachments: [
                  {
                    id: 1,
                    trainingLogId: 300,
                    fileType: 'image',
                    filePath: 'foo.jpg',
                    fileName: 'foo.jpg',
                    uploadedAt: '2026-05-02T12:00:00Z',
                    downloadUrl: '/download/1',
                    createdAt: '2026-05-02T12:00:00Z',
                    updatedAt: '2026-05-02T12:00:00Z',
                  },
                ],
              },
            ],
          },
        }),
      })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Guter Fortschritt')
      expect(wrapper.text()).toContain('Ruhig')
      expect(wrapper.text()).toContain('Sitz üben')
      expect(wrapper.findAll('button[title="Löschen"]').length).toBe(0)
    })

    it('zeigt die abgeleitete Kursliste aus courses', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: makeOverviewResponse({
          courses: [{ id: 1, name: 'Welpenkurs', courseType: 'group', status: 'active' }],
        }),
      })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Welpenkurs')
      expect(wrapper.text()).toContain('Gruppentraining')
      expect(wrapper.text()).toContain('Aktiv')
    })
  })

  describe('Leer-Zustände', () => {
    it('zeigt Leer-Zustände für Anamnesen, Trainings, Trainingsdokumentation und Kurse ohne Daten', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: makeOverviewResponse() })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Keine Anamnesen vorhanden')
      expect(wrapper.text()).toContain('Keine geplanten Trainings vorhanden')
      expect(wrapper.text()).toContain('Keine durchgeführten Trainings vorhanden')
      expect(wrapper.text()).toContain('Keine Kurse vorhanden')
    })
  })

  describe('Medien', () => {
    // Shape exakt wie von `DogAttachmentResource` geliefert (siehe
    // task-T02.notes.md / task-T03.notes.md): camelCase, inkl. fertigem
    // `url`-Feld, das `AttachmentList.vue` gegenüber `getPublicUrl`
    // bevorzugt.
    const attachmentFixture = {
      id: 1,
      dogId: 1,
      fileType: 'image',
      filePath: 'dog-attachments/1/a.jpg',
      fileName: 'a.jpg',
      uploadedAt: '2026-05-01T10:00:00Z',
      url: 'http://localhost/storage/dog-attachments/1/a.jpg',
      downloadUrl: '/api/v1/dog-attachments/1/download',
      createdAt: '2026-05-01T10:00:00Z',
      updatedAt: '2026-05-01T10:00:00Z',
    }

    function selectFile(wrapper: ReturnType<typeof mountView>, file: File) {
      const input = wrapper.find('input[type="file"]')
      Object.defineProperty(input.element, 'files', { value: [file], writable: false })
      return input.trigger('change')
    }

    it('zeigt den Upload-Button und, falls vorhanden, bereits hochgeladene Medien', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: makeOverviewResponse({ dog: { attachments: [attachmentFixture] } }),
      })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.find('input[type="file"]').exists()).toBe(true)
      expect(wrapper.text()).toContain('Datei hochladen')
      expect(wrapper.text()).toContain('a.jpg')
    })

    it('fügt einen erfolgreichen Upload ohne vollständigen Seiten-Reload der Liste hinzu', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: makeOverviewResponse() })
      vi.mocked(apiClient.post).mockResolvedValue({ data: { data: attachmentFixture } })

      const wrapper = mountView()
      await flushPromises()

      const file = new File(['bild'], 'a.jpg', { type: 'image/jpeg' })
      await selectFile(wrapper, file)
      await flushPromises()

      expect(apiClient.post).toHaveBeenCalledWith(
        '/api/v1/dogs/1/attachments',
        expect.any(FormData),
        expect.objectContaining({ headers: { 'Content-Type': 'multipart/form-data' } }),
      )
      expect(apiClient.get).toHaveBeenCalledTimes(1) // kein Reload der gesamten Übersicht
      expect(wrapper.text()).toContain('a.jpg')
    })

    it('zeigt die typ-spezifische deutsche Fehlermeldung bei einem abgelehnten Upload (422), ohne die Seite in einen Fehlerzustand zu versetzen', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({ data: makeOverviewResponse() })
      vi.mocked(apiClient.post).mockRejectedValue({
        response: {
          status: 422,
          data: { errors: { file: ['Das Video darf maximal 512 MB groß sein.'] } },
        },
      })

      const wrapper = mountView()
      await flushPromises()

      const file = new File(['video'], 'b.mp4', { type: 'video/mp4' })
      await selectFile(wrapper, file)
      await flushPromises()

      expect(wrapper.text()).toContain('Das Video darf maximal 512 MB groß sein.')
      // Seite bleibt vollständig nutzbar, kein globaler Fehlerzustand
      expect(wrapper.text()).toContain('Halter-Stammdaten')
      expect(wrapper.find('input[type="file"]').exists()).toBe(true)
    })

    it('entfernt einen Anhang nach Bestätigung ohne vollständigen Seiten-Reload', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: makeOverviewResponse({ dog: { attachments: [attachmentFixture] } }),
      })
      vi.mocked(apiClient.delete).mockResolvedValue({ data: null })
      vi.stubGlobal('confirm', vi.fn(() => true))

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('a.jpg')

      await wrapper.find('button[title="Löschen"]').trigger('click')
      await flushPromises()

      expect(apiClient.delete).toHaveBeenCalledWith('/api/v1/dog-attachments/1')
      expect(apiClient.get).toHaveBeenCalledTimes(1) // kein Reload der gesamten Übersicht
      expect(wrapper.text()).not.toContain('a.jpg')

      vi.unstubAllGlobals()
    })

    it('löscht nicht, wenn der Bestätigungsdialog abgebrochen wird', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: makeOverviewResponse({ dog: { attachments: [attachmentFixture] } }),
      })
      vi.stubGlobal('confirm', vi.fn(() => false))

      const wrapper = mountView()
      await flushPromises()

      await wrapper.find('button[title="Löschen"]').trigger('click')
      await flushPromises()

      expect(apiClient.delete).not.toHaveBeenCalled()
      expect(wrapper.text()).toContain('a.jpg')

      vi.unstubAllGlobals()
    })
  })

  describe('Fehlerbehandlung', () => {
    it('zeigt eine verständliche Meldung wenn der Hund nicht gefunden wird (404)', async () => {
      vi.mocked(apiClient.get).mockRejectedValue({ response: { status: 404 } })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Dieser Hund wurde nicht gefunden.')
      expect(wrapper.find('button').exists()).toBe(false)
    })

    it('zeigt eine Berechtigungsmeldung bei 403 ohne Retry-Button', async () => {
      vi.mocked(apiClient.get).mockRejectedValue({ response: { status: 403 } })

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Du hast keine Berechtigung, diese Daten zu sehen.')
      expect(wrapper.find('button').exists()).toBe(false)
    })

    it('zeigt eine generische Fehlermeldung mit Retry-Button bei anderen Fehlern', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(new Error('Netzwerkfehler'))

      const wrapper = mountView()
      await flushPromises()

      expect(wrapper.text()).toContain('Beim Laden der Daten ist ein Fehler aufgetreten.')
      expect(wrapper.find('button').exists()).toBe(true)
    })
  })
})
