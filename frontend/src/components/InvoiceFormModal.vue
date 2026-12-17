<template>
  <TransitionRoot appear :show="isOpen" as="template">
    <Dialog as="div" @close="closeModal" class="relative z-50">
      <TransitionChild
        as="template"
        enter="duration-300 ease-out"
        enter-from="opacity-0"
        enter-to="opacity-100"
        leave="duration-200 ease-in"
        leave-from="opacity-100"
        leave-to="opacity-0"
      >
        <div class="fixed inset-0 bg-black bg-opacity-25" />
      </TransitionChild>

      <div class="fixed inset-0 overflow-y-auto">
        <div class="flex min-h-full items-center justify-center p-4 text-center">
          <TransitionChild
            as="template"
            enter="duration-300 ease-out"
            enter-from="opacity-0 scale-95"
            enter-to="opacity-100 scale-100"
            leave="duration-200 ease-in"
            leave-from="opacity-100 scale-100"
            leave-to="opacity-0 scale-95"
          >
            <DialogPanel class="w-full max-w-4xl transform overflow-hidden rounded-2xl bg-white dark:bg-gray-800 p-6 text-left align-middle shadow-xl transition-all">
              <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 dark:text-white mb-4">
                {{ invoice ? 'Rechnung bearbeiten' : 'Neue Rechnung' }}
              </DialogTitle>

              <form @submit.prevent="handleSubmit" class="space-y-4">
                <!-- Customer & Dates -->
                <div class="grid grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Kunde *</label>
                    <select v-model="form.customer_id" required class="input">
                      <option value="">Kunde auswählen...</option>
                      <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                        {{ customer.user?.fullName }}
                      </option>
                    </select>
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Rechnungsdatum *</label>
                    <input v-model="form.invoice_date" type="date" required class="input" />
                  </div>
                </div>

                <div class="grid grid-cols-1 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Fälligkeitsdatum *</label>
                    <input v-model="form.due_date" type="date" required class="input" />
                  </div>
                </div>

                <!-- Invoice Items -->
                <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                  <div class="flex justify-between items-center mb-3">
                    <h4 class="text-sm font-medium text-gray-900 dark:text-gray-100">Rechnungspositionen</h4>
                    <button type="button" @click="addItem" class="text-sm text-primary-600 dark:text-primary-400 hover:text-primary-700 dark:hover:text-primary-300">
                      + Position hinzufügen
                    </button>
                  </div>

                  <!-- Column Headers -->
                  <div class="grid grid-cols-12 gap-2 mb-2">
                    <div class="col-span-3">
                      <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Artikel</label>
                    </div>
                    <div class="col-span-4">
                      <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Beschreibung</label>
                    </div>
                    <div class="col-span-1">
                      <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Menge</label>
                    </div>
                    <div class="col-span-1">
                      <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Einzelpreis</label>
                    </div>
                    <div class="col-span-2">
                      <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Gesamt</label>
                    </div>
                    <div class="col-span-1">
                      <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">&nbsp;</label>
                    </div>
                  </div>

                  <div v-for="(item, index) in form.items" :key="index" class="grid grid-cols-12 gap-2 mb-2">
                    <div class="col-span-3">
                      <select @change="selectPricingItem(index, $event)" class="input">
                        <option value="">Artikel wählen...</option>
                        <optgroup v-for="group in pricingItemGroups" :key="group.category" :label="group.category">
                          <option v-for="pricingItem in group.items" :key="pricingItem.id" :value="pricingItem.id">
                            {{ pricingItem.title }} ({{ formatCurrency(parseFloat(pricingItem.price)) }})
                          </option>
                        </optgroup>
                      </select>
                    </div>
                    <div class="col-span-4">
                      <input v-model="item.description" type="text" placeholder="Beschreibung" required class="input" />
                    </div>
                    <div class="col-span-1">
                      <input v-model.number="item.quantity" type="number" min="1" placeholder="Menge" required class="input" />
                    </div>
                    <div class="col-span-1">
                      <input v-model.number="item.unit_price" type="number" step="0.01" min="0" placeholder="Preis" required class="input" />
                    </div>
                    <div class="col-span-2">
                      <input :value="calculateItemTotal(item)" type="text" readonly class="input bg-gray-50 dark:bg-gray-700" />
                    </div>
                    <div class="col-span-1 flex items-center justify-center">
                      <button type="button" @click="removeItem(index)" class="text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                      </button>
                    </div>
                  </div>

                  <div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700 flex justify-end">
                    <div class="text-right">
                      <div class="flex justify-between gap-8 mb-1">
                        <span class="text-sm text-gray-600 dark:text-gray-400">{{ isSmallBusiness ? 'Gesamt (netto)' : 'Zwischensumme' }}:</span>
                        <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ formatCurrency(calculateSubtotal()) }}</span>
                      </div>
                      <div v-if="!isSmallBusiness" class="flex justify-between gap-8 mb-1">
                        <span class="text-sm text-gray-600 dark:text-gray-400">MwSt (19%):</span>
                        <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ formatCurrency(calculateTax()) }}</span>
                      </div>
                      <div v-if="isSmallBusiness" class="text-xs text-gray-500 dark:text-gray-400 mb-1 italic">
                        Gemäß §19 UStG wird keine Umsatzsteuer berechnet
                      </div>
                      <div class="flex justify-between gap-8 pt-2 border-t border-gray-200 dark:border-gray-700">
                        <span class="text-base font-medium text-gray-900 dark:text-white">Gesamt:</span>
                        <span class="text-base font-bold text-gray-900 dark:text-white">{{ formatCurrency(calculateTotal()) }}</span>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Notes -->
                <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notizen</label>
                  <textarea v-model="form.notes" rows="3" class="input"></textarea>
                </div>

                <!-- Buttons -->
                <div class="flex justify-end space-x-3 pt-4">
                  <button type="button" @click="closeModal" class="btn bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300">
                    Abbrechen
                  </button>
                  <button type="submit" :disabled="loading" class="btn btn-primary disabled:opacity-50">
                    <span v-if="loading">Speichert...</span>
                    <span v-else>{{ invoice ? 'Aktualisieren' : 'Erstellen' }}</span>
                  </button>
                </div>
              </form>
            </DialogPanel>
          </TransitionChild>
        </div>
      </div>
    </Dialog>
  </TransitionRoot>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'
import apiClient from '@/api/client'
import { handleApiError, showSuccess } from '@/utils/errorHandler'
import { usePricingItems } from '@/composables/usePricingItems'
import type { PricingItem } from '@/api/pricingItems'

const props = defineProps<{
  isOpen: boolean
  invoice?: any
}>()

const emit = defineEmits<{
  close: []
  saved: []
}>()

const loading = ref(false)
const customers = ref<any[]>([])
const isSmallBusiness = ref(false)

// Artikel-Auswahl (Komfortfunktion, siehe design.md Entscheidung 2/4):
// Die Auswahl befüllt `description`/`unit_price` einer Position einmalig,
// es wird keine Artikel-Referenz in `form.items` gespeichert oder an die
// API gesendet.
const { items: pricingItems, loadOptions: loadPricingItemOptions } = usePricingItems()

interface PricingItemGroup {
  category: string
  items: PricingItem[]
}

const pricingItemGroups = computed<PricingItemGroup[]>(() => {
  const groups: PricingItemGroup[] = []
  for (const item of pricingItems.value) {
    const group = groups.find((g) => g.category === item.category)
    if (group) {
      group.items.push(item)
    } else {
      groups.push({ category: item.category, items: [item] })
    }
  }
  return groups
})

const form = ref({
  customer_id: '',
  invoice_date: new Date().toISOString().split('T')[0],
  due_date: new Date(Date.now() + 14 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
  items: [
    { description: '', quantity: 1, unit_price: 0 }
  ],
  notes: ''
})

onMounted(() => {
  loadCustomers()
  loadSettings()
  loadPricingItemOptions()
})

watch(() => props.invoice, (newInvoice) => {
  if (newInvoice) {
    form.value = {
      customer_id: newInvoice.customerId,
      invoice_date: newInvoice.invoiceDate,
      due_date: newInvoice.dueDate,
      items: newInvoice.items?.length > 0 ? newInvoice.items.map((item: any) => ({
        description: item.description,
        quantity: item.quantity,
        unit_price: item.unitPrice
      })) : [{ description: '', quantity: 1, unit_price: 0 }],
      notes: newInvoice.notes || ''
    }
  } else {
    resetForm()
  }
}, { immediate: true })

async function loadCustomers() {
  try {
    const response = await apiClient.get('/api/v1/customers')
    customers.value = response.data.data
  } catch (err) {
    console.error('Error loading customers:', err)
  }
}

async function loadSettings() {
  try {
    const response = await apiClient.get('/api/v1/settings')
    const allSettings = [
      ...(response.data.data.company || []),
      ...(response.data.data.email || []),
      ...(response.data.data.general || []),
    ]
    const smallBusinessSetting = allSettings.find((s: any) => s.key === 'company_small_business')
    
    // Robuste Boolean-Konvertierung
    if (smallBusinessSetting) {
      const value = smallBusinessSetting.value
      isSmallBusiness.value = value === true || value === 'true' || value === 1 || value === '1'
      console.log('Kleinunternehmerregelung:', isSmallBusiness.value, 'Raw value:', value)
    } else {
      isSmallBusiness.value = false
      console.log('Kleinunternehmerregelung: Keine Einstellung gefunden, Standard: false')
    }
  } catch (err) {
    console.error('Error loading settings:', err)
    isSmallBusiness.value = false
  }
}

function addItem() {
  form.value.items.push({ description: '', quantity: 1, unit_price: 0 })
}

function removeItem(index: number) {
  form.value.items.splice(index, 1)
}

// Befüllt `description`/`unit_price` der Position `index` einmalig mit den
// Werten des gewählten Artikels. Das Feld bleibt danach normal editierbar;
// die Auswahl wird nicht in `form.items` gespeichert (siehe design.md
// Entscheidung 2) und das Select springt zurück auf die Default-Option,
// damit ein erneutes Auswählen desselben Artikels wieder ein `change`-Event
// auslöst.
function selectPricingItem(index: number, event: Event) {
  const select = event.target as HTMLSelectElement
  const selectedId = select.value
  if (!selectedId) {
    return
  }

  const pricingItem = pricingItems.value.find((candidate) => String(candidate.id) === selectedId)
  const position = form.value.items[index]
  if (pricingItem && position) {
    position.description = pricingItem.title
    position.unit_price = parseFloat(pricingItem.price)
  }

  select.value = ''
}

function calculateItemTotal(item: any) {
  return formatCurrency((item.quantity || 0) * (item.unit_price || 0))
}

function calculateSubtotal() {
  return form.value.items.reduce((sum, item) => sum + (item.quantity || 0) * (item.unit_price || 0), 0)
}

function calculateTax() {
  if (isSmallBusiness.value) {
    return 0
  }
  return calculateSubtotal() * 0.19
}

function calculateTotal() {
  return calculateSubtotal() + calculateTax()
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(amount)
}

function resetForm() {
  form.value = {
    customer_id: '',
    invoice_date: new Date().toISOString().split('T')[0],
    due_date: new Date(Date.now() + 14 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
    items: [{ description: '', quantity: 1, unit_price: 0 }],
    notes: ''
  }
}

async function handleSubmit() {
  loading.value = true

  try {
    const payload = {
      customerId: form.value.customer_id,
      issueDate: form.value.invoice_date,
      dueDate: form.value.due_date,
      items: form.value.items.map(item => ({
        description: item.description,
        quantity: item.quantity,
        unitPrice: item.unit_price
      })),
      notes: form.value.notes
    }

    if (props.invoice) {
      await apiClient.put(`/api/v1/invoices/${props.invoice.id}`, payload)
      showSuccess('Rechnung aktualisiert', 'Die Rechnung wurde erfolgreich aktualisiert')
    } else {
      await apiClient.post('/api/v1/invoices', payload)
      showSuccess('Rechnung erstellt', 'Die Rechnung wurde erfolgreich erstellt')
    }

    emit('saved')
    closeModal()
  } catch (err) {
    handleApiError(err, 'Fehler beim Speichern der Rechnung')
  } finally {
    loading.value = false
  }
}

function closeModal() {
  resetForm()
  emit('close')
}
</script>
