import { mount } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import AttachmentList from '@/components/AttachmentList.vue'
import type { GenericAttachment } from '@/components/AttachmentList.vue'

/**
 * Structurally identical to the real `DogAttachment` shape (@/api/dogAttachments)
 * without importing it, so this test proves the component compiles and runs
 * against a plain GenericAttachment[] that never had a `trainingLogId` —
 * i.e. it is not secretly still bound to `TrainingAttachment`.
 */
function buildAttachment(overrides: Partial<GenericAttachment> = {}): GenericAttachment {
  return {
    id: 1,
    fileType: 'document',
    filePath: 'dog-attachments/1/dog_1_abc.pdf',
    fileName: 'impfpass.pdf',
    uploadedAt: '2026-12-29T10:00:00Z',
    downloadUrl: 'https://example.test/api/v1/dog-attachments/1/download',
    ...overrides,
  }
}

describe('AttachmentList', () => {
  beforeEach(() => {
    vi.stubGlobal('open', vi.fn())
  })

  it('rendert ein GenericAttachment-Array ohne trainingLogId-Feld', () => {
    const wrapper = mount(AttachmentList, {
      props: {
        attachments: [buildAttachment({ fileName: 'anamnese.pdf' })],
        viewMode: 'list',
      },
    })

    expect(wrapper.text()).toContain('anamnese.pdf')
    expect(wrapper.text()).toContain('Anhänge (1)')
  })

  it('nutzt die übergebene getPublicUrl-Prop statt des Defaults beim Anzeigen', async () => {
    const customGetPublicUrl = vi.fn().mockReturnValue('https://custom.example/file.jpg')
    const attachment = buildAttachment({ fileType: 'image' })

    const wrapper = mount(AttachmentList, {
      props: {
        attachments: [attachment],
        viewMode: 'list',
        getPublicUrl: customGetPublicUrl,
      },
    })

    const viewButton = wrapper.find('button[title="Anzeigen"]')
    await viewButton.trigger('click')

    expect(customGetPublicUrl).toHaveBeenCalledWith(attachment.filePath)
    expect(window.open).toHaveBeenCalledWith('https://custom.example/file.jpg', '_blank')
  })

  it('bevorzugt das url-Feld des Attachments gegenüber getPublicUrl, falls vorhanden', () => {
    const attachment = buildAttachment({
      fileType: 'image',
      url: 'https://example.test/storage/dog-attachments/1/dog_1_abc.jpg',
    })

    const wrapper = mount(AttachmentList, {
      props: {
        attachments: [attachment],
        viewMode: 'grid',
      },
    })

    const img = wrapper.find('img')
    expect(img.attributes('src')).toBe(attachment.url)
  })

  it('fällt ohne url-Feld auf die getPublicUrl-Prop zurück', () => {
    const customGetPublicUrl = vi.fn().mockReturnValue('https://fallback.example/file.jpg')
    const attachment = buildAttachment({ fileType: 'image' })

    const wrapper = mount(AttachmentList, {
      props: {
        attachments: [attachment],
        viewMode: 'grid',
        getPublicUrl: customGetPublicUrl,
      },
    })

    const img = wrapper.find('img')
    expect(img.attributes('src')).toBe('https://fallback.example/file.jpg')
    expect(customGetPublicUrl).toHaveBeenCalledWith(attachment.filePath)
  })

  it('emittiert delete nach Bestätigung des confirm()-Dialogs', async () => {
    vi.stubGlobal('confirm', vi.fn().mockReturnValue(true))
    const attachment = buildAttachment()

    const wrapper = mount(AttachmentList, {
      props: { attachments: [attachment], viewMode: 'list', canDelete: true },
    })

    await wrapper.find('button[title="Löschen"]').trigger('click')

    expect(wrapper.emitted('delete')).toEqual([[attachment]])
  })

  it('emittiert kein delete, wenn der confirm()-Dialog abgelehnt wird', async () => {
    vi.stubGlobal('confirm', vi.fn().mockReturnValue(false))
    const attachment = buildAttachment()

    const wrapper = mount(AttachmentList, {
      props: { attachments: [attachment], viewMode: 'list', canDelete: true },
    })

    await wrapper.find('button[title="Löschen"]').trigger('click')

    expect(wrapper.emitted('delete')).toBeUndefined()
  })
})
