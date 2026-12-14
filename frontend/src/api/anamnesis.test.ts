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
})
