import apiClient from './client'

export interface DogAttachment {
  id: number
  dogId: number
  fileType: 'image' | 'video' | 'document'
  filePath: string
  fileName: string
  uploadedAt: string
  url: string
  downloadUrl: string
  createdAt: string
  updatedAt: string
}

class DogAttachmentsApi {
  /**
   * Upload a new attachment for a dog
   */
  async uploadAttachment(dogId: number, file: File): Promise<DogAttachment> {
    const formData = new FormData()
    formData.append('file', file)

    const response = await apiClient.post(`/api/v1/dogs/${dogId}/attachments`, formData, {
      headers: {
        'Content-Type': 'multipart/form-data'
      }
    })
    return response.data.data
  }

  /**
   * Delete an attachment
   */
  async deleteAttachment(id: number): Promise<void> {
    await apiClient.delete(`/api/v1/dog-attachments/${id}`)
  }

  /**
   * Get download URL for an attachment
   */
  getDownloadUrl(id: number): string {
    return `${apiClient.defaults.baseURL}/api/v1/dog-attachments/${id}/download`
  }
}

export const dogAttachmentsApi = new DogAttachmentsApi()
