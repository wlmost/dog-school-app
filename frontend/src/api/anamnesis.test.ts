import { describe, it, expect, vi, beforeEach } from 'vitest'
import { anamnesisTemplatesApi, type AnamnesisTemplate } from '@/api/anamnesis'
import apiClient from '@/api/client'

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}))

const sampleTemplate: AnamnesisTemplate = {
  id: 7,
  trainerId: null,
  name: 'Standard-Anamnese',
  description: null,
  isDefault: true,
  createdAt: '2026-01-01T10:00:00.000000Z',
  updatedAt: '2026-01-01T10:00:00.000000Z',
}

describe('anamnesisTemplatesApi.importFromFile', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: sampleTemplate } })
  })

  it('posts to the import endpoint with a multipart/form-data content type', async () => {
    const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })

    await anamnesisTemplatesApi.importFromFile(file)

    const [url, , config] = vi.mocked(apiClient.post).mock.calls[0]!
    expect(url).toBe('/api/v1/anamnesis-templates/import')
    expect(config?.headers).toEqual({ 'Content-Type': 'multipart/form-data' })
  })

  it('sends a FormData body with the file under the "file" field', async () => {
    const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })

    await anamnesisTemplatesApi.importFromFile(file)

    const [, formData] = vi.mocked(apiClient.post).mock.calls[0]!
    expect(formData).toBeInstanceOf(FormData)
    const uploaded = (formData as FormData).get('file')
    expect(uploaded).toBeInstanceOf(File)
    expect((uploaded as File).name).toBe('template.json')
  })

  it('resolves with the created template, unwrapped from the data envelope', async () => {
    const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })

    const result = await anamnesisTemplatesApi.importFromFile(file)

    expect(result).toEqual(sampleTemplate)
  })

  it('rejects with the backend validation error on an invalid JSON file (422)', async () => {
    vi.mocked(apiClient.post).mockRejectedValue({
      response: { status: 422, data: { message: 'Die Datei enthält kein gültiges JSON.' } },
    })
    const file = new File(['not valid json'], 'broken.json', { type: 'application/json' })

    await expect(anamnesisTemplatesApi.importFromFile(file)).rejects.toMatchObject({
      response: { status: 422, data: { message: 'Die Datei enthält kein gültiges JSON.' } },
    })
  })

  it('rejects unchanged on a server error (500), without special-casing non-422 errors', async () => {
    vi.mocked(apiClient.post).mockRejectedValue({
      response: { status: 500, data: { message: 'Server Error' } },
    })
    const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })

    await expect(anamnesisTemplatesApi.importFromFile(file)).rejects.toMatchObject({
      response: { status: 500, data: { message: 'Server Error' } },
    })
  })

  it('rejects unchanged on a network error with no response object at all', async () => {
    const networkError = new Error('Network Error')
    vi.mocked(apiClient.post).mockRejectedValue(networkError)
    const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })

    await expect(anamnesisTemplatesApi.importFromFile(file)).rejects.toBe(networkError)
  })

  it('still sends a well-formed FormData body with an empty file', async () => {
    const emptyFile = new File([], 'empty.json', { type: 'application/json' })

    await anamnesisTemplatesApi.importFromFile(emptyFile)

    const [, formData] = vi.mocked(apiClient.post).mock.calls[0]!
    expect(formData).toBeInstanceOf(FormData)
    const uploaded = (formData as FormData).get('file')
    expect(uploaded).toBeInstanceOf(File)
    expect((uploaded as File).name).toBe('empty.json')
    expect((uploaded as File).size).toBe(0)
  })

  it('resolves with sharedWithTrainerIds when present in the response envelope', async () => {
    const importedTemplate: AnamnesisTemplate = {
      ...sampleTemplate,
      id: 11,
      trainerId: 3,
      isDefault: false,
      sharedWithTrainerIds: [],
    }
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: importedTemplate } })
    const file = new File(['{"name":"Test"}'], 'template.json', { type: 'application/json' })

    const result = await anamnesisTemplatesApi.importFromFile(file)

    expect(result).toEqual(importedTemplate)
    expect(result.sharedWithTrainerIds).toEqual([])
  })
})

describe('anamnesisTemplatesApi.syncShares', () => {
  const sharedTemplate: AnamnesisTemplate = {
    ...sampleTemplate,
    id: 9,
    trainerId: 3,
    isDefault: false,
    sharedWithTrainerIds: [4, 5],
  }

  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(apiClient.put).mockResolvedValue({ data: { data: sharedTemplate } })
  })

  it('sends a PUT request to the shares endpoint with the template id', async () => {
    await anamnesisTemplatesApi.syncShares(9, [4, 5])

    const [url] = vi.mocked(apiClient.put).mock.calls[0]!
    expect(url).toBe('/api/v1/anamnesis-templates/9/shares')
  })

  it('sends the body in the exact expected shape ({ trainerIds })', async () => {
    await anamnesisTemplatesApi.syncShares(9, [4, 5])

    const [, body] = vi.mocked(apiClient.put).mock.calls[0]!
    expect(body).toEqual({ trainerIds: [4, 5] })
  })

  it('sends an empty trainerIds array unchanged when clearing all shares', async () => {
    await anamnesisTemplatesApi.syncShares(9, [])

    const [, body] = vi.mocked(apiClient.put).mock.calls[0]!
    expect(body).toEqual({ trainerIds: [] })
  })

  it('resolves with the updated template, unwrapped from the data envelope', async () => {
    const result = await anamnesisTemplatesApi.syncShares(9, [4, 5])

    expect(result).toEqual(sharedTemplate)
  })

  it('rejects with the backend validation error when a trainerId is invalid (422)', async () => {
    vi.mocked(apiClient.put).mockRejectedValue({
      response: {
        status: 422,
        data: { message: 'The selected trainerIds.0 is invalid.' },
      },
    })

    await expect(anamnesisTemplatesApi.syncShares(9, [999])).rejects.toMatchObject({
      response: { status: 422, data: { message: 'The selected trainerIds.0 is invalid.' } },
    })
  })

  it('rejects unchanged on a server error (500), without special-casing non-422 errors', async () => {
    vi.mocked(apiClient.put).mockRejectedValue({
      response: { status: 500, data: { message: 'Server Error' } },
    })

    await expect(anamnesisTemplatesApi.syncShares(9, [4, 5])).rejects.toMatchObject({
      response: { status: 500, data: { message: 'Server Error' } },
    })
  })

  it('rejects unchanged on a network error with no response object at all', async () => {
    const networkError = new Error('Network Error')
    vi.mocked(apiClient.put).mockRejectedValue(networkError)

    await expect(anamnesisTemplatesApi.syncShares(9, [4, 5])).rejects.toBe(networkError)
  })
})

describe('anamnesisTemplatesApi.duplicate', () => {
  const originalTemplate: AnamnesisTemplate = {
    ...sampleTemplate,
    id: 20,
    trainerId: 3,
    name: 'Welpen-Anamnese',
    description: 'Für Welpen bis 6 Monate',
    isDefault: false,
  }

  const originalQuestions = [
    { id: 101, templateId: 20, questionText: 'Frage 1', questionType: 'text', isRequired: true, order: 0, options: null, helpText: null },
    { id: 102, templateId: 20, questionText: 'Frage 2', questionType: 'select', isRequired: false, order: 5, options: ['a', 'b'], helpText: null },
  ]

  const duplicatedTemplate: AnamnesisTemplate = {
    ...originalTemplate,
    id: 21,
    name: 'Welpen-Anamnese (Kopie)',
  }

  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(apiClient.get).mockImplementation(async (url: unknown) => {
      if (url === '/api/v1/anamnesis-templates/20') {
        return { data: { data: originalTemplate } }
      }
      if (url === '/api/v1/anamnesis-templates/20/questions') {
        return { data: { data: originalQuestions } }
      }
      throw new Error(`unerwartete URL in GET-Mock: ${String(url)}`)
    })
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: duplicatedTemplate } })
  })

  it('lädt sowohl die Vorlage als auch deren Fragen über die id', async () => {
    await anamnesisTemplatesApi.duplicate(20)

    expect(apiClient.get).toHaveBeenCalledWith('/api/v1/anamnesis-templates/20')
    expect(apiClient.get).toHaveBeenCalledWith('/api/v1/anamnesis-templates/20/questions')
  })

  it('postet den Namen mit "(Kopie)"-Suffix und die unveränderte Beschreibung', async () => {
    await anamnesisTemplatesApi.duplicate(20)

    const [url, body] = vi.mocked(apiClient.post).mock.calls[0]!
    expect(url).toBe('/api/v1/anamnesis-templates')
    expect(body).toMatchObject({
      name: 'Welpen-Anamnese (Kopie)',
      description: 'Für Welpen bis 6 Monate',
    })
  })

  // Regressionstest für den T11/T12-Review-Fix: anamnesisTemplatesApi.duplicate()
  // schickte bislang ein totes `isDefault: false` mit, obwohl das Backend das
  // Feld beim Anlegen ignoriert (siehe task-T11-T12-followup.notes.md).
  it('sendet kein isDefault-Feld im Payload', async () => {
    await anamnesisTemplatesApi.duplicate(20)

    const [, body] = vi.mocked(apiClient.post).mock.calls[0]!
    expect(body).not.toHaveProperty('isDefault')
  })

  it('vergibt den Fragen eine neue, lückenlose Reihenfolge (order) anstelle der ursprünglichen', async () => {
    await anamnesisTemplatesApi.duplicate(20)

    const [, body] = vi.mocked(apiClient.post).mock.calls[0]!
    expect((body as { questions: Array<{ order: number }> }).questions.map(q => q.order)).toEqual([0, 1])
  })

  it('übernimmt questionText, questionType, isRequired und options unverändert aus den Original-Fragen', async () => {
    await anamnesisTemplatesApi.duplicate(20)

    const [, body] = vi.mocked(apiClient.post).mock.calls[0]!
    expect((body as { questions: unknown }).questions).toEqual([
      { questionText: 'Frage 1', questionType: 'text', isRequired: true, options: null, order: 0 },
      { questionText: 'Frage 2', questionType: 'select', isRequired: false, options: ['a', 'b'], order: 1 },
    ])
  })

  it('löst mit der neu erstellten Vorlage auf, unwrapped aus dem data-Envelope', async () => {
    const result = await anamnesisTemplatesApi.duplicate(20)

    expect(result).toEqual(duplicatedTemplate)
  })
})
