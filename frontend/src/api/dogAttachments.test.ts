import { describe, it, expect, vi, beforeEach } from 'vitest'
import { dogAttachmentsApi } from '@/api/dogAttachments'
import apiClient from '@/api/client'

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
    defaults: { baseURL: 'https://example.test' },
  },
}))

describe('dogAttachmentsApi.uploadAttachment', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: { id: 1 } } })
  })

  it('posts to /api/v1/dogs/{dogId}/attachments with multipart headers', async () => {
    const file = new File(['bytes'], 'photo.jpg', { type: 'image/jpeg' })

    await dogAttachmentsApi.uploadAttachment(42, file)

    const [url, , config] = vi.mocked(apiClient.post).mock.calls[0]!
    expect(url).toBe('/api/v1/dogs/42/attachments')
    expect(config?.headers).toEqual({ 'Content-Type': 'multipart/form-data' })
  })

  it('appends the file under the field name "file"', async () => {
    const file = new File(['bytes'], 'photo.jpg', { type: 'image/jpeg' })

    await dogAttachmentsApi.uploadAttachment(42, file)

    const [, formData] = vi.mocked(apiClient.post).mock.calls[0]!
    expect(formData).toBeInstanceOf(FormData)
    const uploaded = (formData as FormData).get('file')
    expect(uploaded).toBeInstanceOf(File)
    expect((uploaded as File).name).toBe('photo.jpg')
  })

  it('resolves with the attachment returned under data.data', async () => {
    const attachment = {
      id: 7,
      dogId: 42,
      fileType: 'image',
      filePath: 'dog-attachments/42/dog_42_abc.jpg',
      fileName: 'photo.jpg',
      uploadedAt: '2026-12-29T10:00:00Z',
      url: 'https://example.test/storage/dog-attachments/42/dog_42_abc.jpg',
      downloadUrl: 'https://example.test/api/v1/dog-attachments/7/download',
      createdAt: '2026-12-29T10:00:00Z',
      updatedAt: '2026-12-29T10:00:00Z',
    }
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: attachment } })

    const result = await dogAttachmentsApi.uploadAttachment(42, new File(['x'], 'photo.jpg'))

    expect(result).toEqual(attachment)
  })
})

describe('dogAttachmentsApi.deleteAttachment', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(apiClient.delete).mockResolvedValue({ data: null })
  })

  it('sends a DELETE request to /api/v1/dog-attachments/{id}', async () => {
    await dogAttachmentsApi.deleteAttachment(7)

    expect(apiClient.delete).toHaveBeenCalledWith('/api/v1/dog-attachments/7')
  })
})

describe('dogAttachmentsApi.getDownloadUrl', () => {
  it('builds the download URL from the configured baseURL', () => {
    expect(dogAttachmentsApi.getDownloadUrl(7)).toBe(
      'https://example.test/api/v1/dog-attachments/7/download',
    )
  })
})
