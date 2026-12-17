import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import InvoiceFormModal from '@/components/InvoiceFormModal.vue'
import apiClient from '@/api/client'
import { pricingItemsApi } from '@/api/pricingItems'
import type { PricingItem } from '@/api/pricingItems'
import { handleApiError } from '@/utils/errorHandler'

vi.mock('@/api/client', () => ({
  default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

vi.mock('@/api/pricingItems', () => ({
  pricingItemsApi: {
    getPublic: vi.fn(),
    getAll: vi.fn(),
    getOptions: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    delete: vi.fn(),
  },
}))

vi.mock('@/utils/errorHandler', () => ({
  handleApiError: vi.fn(),
  showSuccess: vi.fn(),
}))

// HeadlessUI-Stubs: TransitionRoot respektiert show-Prop; restliche
// Komponenten rendern den Slot direkt, ohne Transitions-Overhead im Test.
// Stilvorbild: InvoicePaymentDialog.test.ts / InvoiceDetailModal.test.ts.
const headlessUiStubs = {
  TransitionRoot: {
    props: ['show'],
    template: '<div v-if="show"><slot /></div>',
  },
  TransitionChild: {
    template: '<div><slot /></div>',
  },
  Dialog: {
    template: '<div><slot /></div>',
  },
  DialogPanel: {
    template: '<div><slot /></div>',
  },
  DialogTitle: {
    template: '<div><slot /></div>',
  },
}

function makePricingItem(overrides: Partial<PricingItem> = {}): PricingItem {
  return {
    id: 1,
    category: 'Gruppenstunde',
    title: 'Gruppenstunde Standard',
    price: '25.00',
    unit: null,
    description: null,
    isFromPrice: false,
    createdAt: null,
    updatedAt: null,
    ...overrides,
  }
}

const groupLesson = makePricingItem({ id: 1, category: 'Gruppenstunde', title: 'Gruppenstunde Standard', price: '25.00' })
const singleLesson = makePricingItem({ id: 2, category: 'Einzelstunde', title: 'Einzelstunde', price: '60.00' })
const abPreisItem = makePricingItem({
  id: 3,
  category: 'Einzelstunde',
  title: 'Einzelstunde Premium',
  price: '50.00',
  isFromPrice: true,
})

// `Intl.NumberFormat('de-DE', { style: 'currency' })` trennt Betrag und
// Symbol mit einem geschützten Leerzeichen (U+00A0), kein normales
// Leerzeichen — daher über dieselbe Formatierung erzeugen statt hart zu
// kodieren (Stilvorbild: InvoiceDetailModal.test.ts).
const formatEuro = (amount: number) =>
  new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(amount)

const mockCustomer = { id: 1, user: { fullName: 'Max Mustermann' } }

/**
 * Mockt `GET /api/v1/customers`, `GET /api/v1/settings/invoice-relevant`
 * (Kleinunternehmerregelung) und `pricingItemsApi.getOptions()` (Artikel-
 * Auswahl) für einen `InvoiceFormModal`-Mount. Beide Optionsgruppen sind
 * unabhängig voneinander steuerbar, da `loadSettings()` und
 * `loadPricingItemOptions()` in der Komponente unabhängig in `onMounted()`
 * aufgerufen werden.
 */
async function mountModal(options: {
  pricingItems?: Awaited<ReturnType<typeof pricingItemsApi.getOptions>>
  pricingItemsError?: unknown
  companySmallBusiness?: boolean
  reject?: unknown
} = {}) {
  vi.mocked(apiClient.get).mockImplementation((url: string) => {
    if (url.includes('/customers')) {
      return Promise.resolve({ data: { data: [mockCustomer] } })
    }
    if (url.includes('/settings/invoice-relevant')) {
      if ('reject' in options) return Promise.reject(options.reject)
      return Promise.resolve({ data: { data: { companySmallBusiness: options.companySmallBusiness ?? false } } })
    }
    return Promise.reject(new Error(`Unerwartete URL: ${url}`))
  })

  if (options.pricingItemsError !== undefined) {
    vi.mocked(pricingItemsApi.getOptions).mockRejectedValue(options.pricingItemsError)
  } else {
    vi.mocked(pricingItemsApi.getOptions).mockResolvedValue(options.pricingItems ?? [groupLesson, singleLesson])
  }

  const wrapper = mount(InvoiceFormModal, {
    props: { isOpen: true },
    global: { stubs: headlessUiStubs },
  })
  await flushPromises()
  return wrapper
}

function addPosition(wrapper: Awaited<ReturnType<typeof mountModal>>) {
  return wrapper.findAll('button').find((b) => b.text().includes('Position hinzufügen'))?.trigger('click')
}

function pricingItemSelect(wrapper: Awaited<ReturnType<typeof mountModal>>, index: number) {
  // Select 0 ist die Kundenauswahl, je Position folgt ein Artikel-Select.
  // Nicht-Null-Annahme: Tests rufen diese Helfer nur mit Indizes auf, die
  // zuvor über `addPosition()` tatsächlich angelegt wurden.
  return wrapper.findAll('select')[index + 1]!
}

function descriptionInput(wrapper: Awaited<ReturnType<typeof mountModal>>, index: number) {
  return wrapper.findAll('input[placeholder="Beschreibung"]')[index]!
}

function priceInput(wrapper: Awaited<ReturnType<typeof mountModal>>, index: number) {
  return wrapper.findAll('input[placeholder="Preis"]')[index]!
}

function quantityInput(wrapper: Awaited<ReturnType<typeof mountModal>>, index: number) {
  return wrapper.findAll('input[placeholder="Menge"]')[index]!
}

describe('InvoiceFormModal', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('lädt die Artikel-Liste beim Öffnen des Modals über pricingItemsApi.getOptions()', async () => {
    const wrapper = await mountModal()

    expect(pricingItemsApi.getOptions).toHaveBeenCalledTimes(1)
    const optionTexts = pricingItemSelect(wrapper, 0).findAll('option').map((o) => o.text())
    expect(optionTexts.some((text) => text.includes('Gruppenstunde Standard') && text.includes(formatEuro(25)))).toBe(true)
    expect(optionTexts.some((text) => text.includes('Einzelstunde') && text.includes(formatEuro(60)))).toBe(true)
  })

  it('befüllt description und unit_price exakt der Position, in der ein Artikel ausgewählt wurde', async () => {
    const wrapper = await mountModal()
    await addPosition(wrapper)

    await pricingItemSelect(wrapper, 1).setValue(String(singleLesson.id))

    expect((descriptionInput(wrapper, 1).element as HTMLInputElement).value).toBe('Einzelstunde')
    expect((priceInput(wrapper, 1).element as HTMLInputElement).value).toBe('60')
    // Position 0 bleibt unverändert (nur die ausgewählte Position wird befüllt).
    expect((descriptionInput(wrapper, 0).element as HTMLInputElement).value).toBe('')
  })

  it('lässt den befüllten Preis nach Artikel-Auswahl frei editierbar, ohne ihn zurückzusetzen', async () => {
    const wrapper = await mountModal()

    await pricingItemSelect(wrapper, 0).setValue(String(groupLesson.id))
    expect((priceInput(wrapper, 0).element as HTMLInputElement).value).toBe('25')

    await priceInput(wrapper, 0).setValue('15')

    expect((priceInput(wrapper, 0).element as HTMLInputElement).value).toBe('15')
  })

  it('erlaubt eine Position ohne Artikel-Auswahl komplett frei mit Text und Preis zu erfassen und zu versenden', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: {} } })
    const wrapper = await mountModal()

    await descriptionInput(wrapper, 0).setValue('Sonderleistung')
    await quantityInput(wrapper, 0).setValue('2')
    await priceInput(wrapper, 0).setValue('42')

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(apiClient.post).toHaveBeenCalledWith(
      '/api/v1/invoices',
      expect.objectContaining({
        items: [{ description: 'Sonderleistung', quantity: 2, unitPrice: 42 }],
      }),
    )
  })

  it('sendet beim Speichern ausschließlich description, quantity und unitPrice pro Position, auch nach einer Artikel-Auswahl', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: {} } })
    const wrapper = await mountModal()

    await pricingItemSelect(wrapper, 0).setValue(String(groupLesson.id))

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    const payload = vi.mocked(apiClient.post).mock.calls[0]?.[1] as { items: Record<string, unknown>[] }
    expect(payload.items).toHaveLength(1)
    expect(Object.keys(payload.items[0]!).sort()).toEqual(['description', 'quantity', 'unitPrice'])
    expect(payload.items[0]).toMatchObject({
      description: 'Gruppenstunde Standard',
      unitPrice: 25,
    })
  })

  it('bleibt bedienbar und erlaubt freie texteingabe, wenn das laden der artikel-liste fehlschlägt', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { data: {} } })
    const wrapper = await mountModal({ pricingItemsError: new Error('Netzwerkfehler') })

    // Das Artikel-Select bleibt vorhanden, enthält aber nur die Default-Option.
    const optionTexts = pricingItemSelect(wrapper, 0).findAll('option').map((o) => o.text())
    expect(optionTexts).toEqual(['Artikel wählen...'])

    // Freitext-Fallback funktioniert trotz fehlgeschlagenem Artikel-Laden unverändert.
    await descriptionInput(wrapper, 0).setValue('Sonderleistung ohne Artikel')
    await quantityInput(wrapper, 0).setValue('1')
    await priceInput(wrapper, 0).setValue('33')

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(apiClient.post).toHaveBeenCalledWith(
      '/api/v1/invoices',
      expect.objectContaining({
        items: [{ description: 'Sonderleistung ohne Artikel', quantity: 1, unitPrice: 33 }],
      }),
    )
  })

  // Dokumentiert einen beim Testen gefundenen Befund (siehe Test-Report
  // T01/T02, Punkt 5): `PricingItem.is_from_price` ("ab-Preis", z. B. "ab
  // 50 €", vgl. `PricingModal.vue:41` `<span v-if="item.isFromPrice">ab
  // </span>`) wird in der Artikel-Auswahl der Rechnungserstellung weder in
  // der Optionsbeschriftung noch beim Übernehmen des Preises kenntlich
  // gemacht. Dieser Test fixiert das aktuelle (nicht von diesem
  // Tester-Agent veränderte) Verhalten, damit ein künftiger Fix bewusst
  // gegen diesen Test entschieden wird, statt ihn unbemerkt zu brechen.
  it('übernimmt bei einem ab-preis-artikel den exakten preis ohne "ab"-hinweis in auswahl und position', async () => {
    const wrapper = await mountModal({ pricingItems: [groupLesson, abPreisItem] })

    const optionTexts = pricingItemSelect(wrapper, 0).findAll('option').map((o) => o.text())
    const abPreisOptionText = optionTexts.find((text) => text.includes('Einzelstunde Premium'))
    expect(abPreisOptionText).toBeDefined()
    expect(abPreisOptionText).not.toContain('ab')

    await pricingItemSelect(wrapper, 0).setValue(String(abPreisItem.id))

    expect((descriptionInput(wrapper, 0).element as HTMLInputElement).value).toBe('Einzelstunde Premium')
    expect((priceInput(wrapper, 0).element as HTMLInputElement).value).toBe('50')
  })

  // ------------------------------------------------------------------ //
  // Kleinunternehmerregelung laden über den neuen, trainer-zugänglichen //
  // Endpoint GET /api/v1/settings/invoice-relevant                     //
  // (Bugfix: zuvor admin-only GET /api/v1/settings, 403 für Trainer).   //
  // ------------------------------------------------------------------ //
  describe('Kleinunternehmerregelung (loadSettings)', () => {
    it('ruft GET /api/v1/settings/invoice-relevant auf (nicht mehr die admin-only Route)', async () => {
      await mountModal()

      expect(vi.mocked(apiClient.get)).toHaveBeenCalledWith('/api/v1/settings/invoice-relevant')
    })

    it('zeigt "Zwischensumme" und MwSt-Ausweis, wenn companySmallBusiness false ist', async () => {
      const wrapper = await mountModal({ companySmallBusiness: false })

      expect(wrapper.text()).toContain('Zwischensumme')
      expect(wrapper.text()).toContain('MwSt (19%)')
      expect(wrapper.text()).not.toContain('Gemäß §19 UStG')
    })

    it('zeigt "Gesamt (netto)" und den §19-Hinweis statt MwSt-Ausweis, wenn companySmallBusiness true ist', async () => {
      const wrapper = await mountModal({ companySmallBusiness: true })

      expect(wrapper.text()).toContain('Gesamt (netto)')
      expect(wrapper.text()).toContain('Gemäß §19 UStG wird keine Umsatzsteuer berechnet')
      expect(wrapper.text()).not.toContain('MwSt (19%)')
    })

    it('ruft bei einem Ladefehler handleApiError auf und fällt konservativ auf companySmallBusiness=false (MwSt-Ausweis) zurück', async () => {
      const forbiddenError = { response: { status: 403, data: {} } }
      const wrapper = await mountModal({ reject: forbiddenError })

      expect(vi.mocked(handleApiError)).toHaveBeenCalledWith(forbiddenError, 'Fehler beim Laden der Rechnungseinstellungen')
      expect(wrapper.text()).toContain('MwSt (19%)')
    })
  })
})
