import { mount, flushPromises } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import ActivityLogsView from '@/views/admin/ActivityLogsView.vue'
import { listActivityLogs, getActivityLogFilterOptions } from '@/api/activityLogs'
import type { ActivityLogEntry, ActivityLogFilterOptions } from '@/api/activityLogs'

vi.mock('@/api/activityLogs', () => ({
  listActivityLogs: vi.fn(),
  getActivityLogFilterOptions: vi.fn(),
}))

function makeEntry(overrides: Partial<ActivityLogEntry> = {}): ActivityLogEntry {
  return {
    id: 42,
    createdAt: '2027-01-01T09:15:00+00:00',
    user: { id: 3, fullName: 'Max Mustermann', email: 'max@example.com' },
    actorLabel: 'max@example.com',
    action: 'updated',
    outcome: 'success',
    subjectType: 'App\\Models\\Customer',
    subjectLabel: 'Customer',
    subjectId: 17,
    changes: { city: 'Hamburg', bank_iban: '[REDACTED]' },
    ipAddress: '127.0.0.1',
    userAgent: 'Mozilla/5.0',
    route: 'api/v1/customers/17',
    ...overrides,
  }
}

function makeFilterOptions(overrides: Partial<ActivityLogFilterOptions> = {}): ActivityLogFilterOptions {
  return {
    users: [{ id: 3, fullName: 'Max Mustermann', email: 'max@example.com' }],
    subjectTypes: [{ value: 'App\\Models\\Customer', label: 'Customer' }],
    ...overrides,
  }
}

const DEFAULT_META = { current_page: 1, last_page: 1, total: 1, per_page: 15 }

async function mountView() {
  const wrapper = mount(ActivityLogsView)
  await flushPromises()
  return wrapper
}

describe('ActivityLogsView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(getActivityLogFilterOptions).mockResolvedValue(makeFilterOptions())
    vi.mocked(listActivityLogs).mockResolvedValue({ data: [makeEntry()], meta: DEFAULT_META })
  })

  it('lädt Einträge und Filter-Optionen beim Mounten und rendert die Liste', async () => {
    const wrapper = await mountView()

    expect(listActivityLogs).toHaveBeenCalledTimes(1)
    expect(getActivityLogFilterOptions).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('Max Mustermann')
    expect(wrapper.text()).toContain('Customer')
    expect(wrapper.text()).toContain('#17')
    expect(wrapper.text()).toContain('api/v1/customers/17')
    expect(wrapper.text()).toContain('Erfolg')
  })

  it('zeigt einen Hinweistext bei leerer Liste', async () => {
    vi.mocked(listActivityLogs).mockResolvedValue({ data: [], meta: { ...DEFAULT_META, total: 0 } })

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Keine Protokolleinträge gefunden.')
  })

  it('zeigt eine Fehlermeldung mit Retry-Button bei Ladefehler und lädt bei Klick erneut', async () => {
    vi.mocked(listActivityLogs).mockRejectedValueOnce({ response: { status: 500 } })
    vi.mocked(listActivityLogs).mockResolvedValueOnce({ data: [makeEntry()], meta: DEFAULT_META })

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Beim Laden des Aktivitätsprotokolls ist ein Fehler aufgetreten.')
    const retryButton = wrapper.findAll('button').find((b) => b.text() === 'Erneut laden')!
    await retryButton.trigger('click')
    await flushPromises()

    expect(listActivityLogs).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Max Mustermann')
  })

  it('zeigt einen Berechtigungshinweis ohne Retry-Button bei 403', async () => {
    vi.mocked(listActivityLogs).mockRejectedValue({ response: { status: 403 } })

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Du hast keine Berechtigung, diese Seite zu sehen.')
    expect(wrapper.findAll('button').find((b) => b.text() === 'Erneut laden')).toBeUndefined()
  })

  it('sendet den Nutzer-Filter als userId und setzt die Seite zurück', async () => {
    const wrapper = await mountView()

    await wrapper.find('#filter-user').setValue('3')
    await flushPromises()

    expect(listActivityLogs).toHaveBeenLastCalledWith(expect.objectContaining({ userId: 3, page: 1 }))
  })

  it('sendet den Aktions-Filter als action', async () => {
    const wrapper = await mountView()

    await wrapper.find('#filter-action').setValue('login')
    await flushPromises()

    expect(listActivityLogs).toHaveBeenLastCalledWith(expect.objectContaining({ action: 'login', page: 1 }))
  })

  it('sendet den Erfolg/Fehlschlag-Filter als outcome', async () => {
    const wrapper = await mountView()

    await wrapper.find('#filter-outcome').setValue('failure')
    await flushPromises()

    expect(listActivityLogs).toHaveBeenLastCalledWith(expect.objectContaining({ outcome: 'failure', page: 1 }))
  })

  it('sendet den Subjekt-Typ-Filter als exakten FQCN-Wert', async () => {
    const wrapper = await mountView()

    await wrapper.find('#filter-subject-type').setValue('App\\Models\\Customer')
    await flushPromises()

    expect(listActivityLogs).toHaveBeenLastCalledWith(
      expect.objectContaining({ subjectType: 'App\\Models\\Customer', page: 1 }),
    )
  })

  it('sendet dateFrom und dateTo', async () => {
    const wrapper = await mountView()

    await wrapper.find('#filter-date-from').setValue('2027-01-01')
    await flushPromises()
    await wrapper.find('#filter-date-to').setValue('2027-01-31')
    await flushPromises()

    expect(listActivityLogs).toHaveBeenLastCalledWith(
      expect.objectContaining({ dateFrom: '2027-01-01', dateTo: '2027-01-31', page: 1 }),
    )
  })

  it('setzt die Seite auf 1 zurück, wenn ein Filter geändert wird, nachdem zuvor geblättert wurde', async () => {
    vi.mocked(listActivityLogs).mockResolvedValue({
      data: [makeEntry()],
      meta: { current_page: 1, last_page: 3, total: 40, per_page: 15 },
    })
    const wrapper = await mountView()

    const nextButton = wrapper.findAll('button').find((b) => b.text() === 'Nächste')!
    await nextButton.trigger('click')
    await flushPromises()
    expect(listActivityLogs).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))

    await wrapper.find('#filter-action').setValue('logout')
    await flushPromises()

    expect(listActivityLogs).toHaveBeenLastCalledWith(expect.objectContaining({ action: 'logout', page: 1 }))
  })

  it('zeigt den Details-Button nur bei vorhandenen changes und rendert bereits redaktierte Werte robust', async () => {
    const wrapper = await mountView()

    const detailsButton = wrapper.findAll('button').find((b) => b.text() === 'Details')!
    await detailsButton.trigger('click')

    expect(wrapper.text()).toContain('"bank_iban": "[REDACTED]"')
    expect(wrapper.text()).toContain('"city": "Hamburg"')
  })

  it('zeigt keinen Details-Button, wenn changes null ist', async () => {
    vi.mocked(listActivityLogs).mockResolvedValue({
      data: [makeEntry({ changes: null, action: 'login', subjectType: null, subjectLabel: null, subjectId: null })],
      meta: DEFAULT_META,
    })

    const wrapper = await mountView()

    expect(wrapper.findAll('button').find((b) => b.text() === 'Details')).toBeUndefined()
  })

  it('fällt bei fehlendem user auf actorLabel zurück', async () => {
    vi.mocked(listActivityLogs).mockResolvedValue({
      data: [makeEntry({ user: null, actorLabel: 'unbekannt@example.com' })],
      meta: DEFAULT_META,
    })

    const wrapper = await mountView()

    expect(wrapper.text()).toContain('unbekannt@example.com')
  })
})
