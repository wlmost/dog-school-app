import { describe, it, expect, vi, beforeEach } from 'vitest'
import {
  listActivityLogs,
  getActivityLogFilterOptions,
  type ActivityLogEntry,
  type ActivityLogFilterOptions,
} from '@/api/activityLogs'
import apiClient from '@/api/client'

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn(),
  },
}))

function makeEntry(overrides: Partial<ActivityLogEntry> = {}): ActivityLogEntry {
  return {
    id: 42,
    createdAt: '2027-01-01T09:15:00+00:00',
    user: { id: 3, fullName: 'Max Mustermann', email: 'max@example.test' },
    actorLabel: 'max@example.test',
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

describe('listActivityLogs', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('ruft den activity-logs-endpunkt ohne filter auf und gibt data und meta zurück', async () => {
    const entry = makeEntry()
    const meta = { current_page: 1, last_page: 3, per_page: 15, total: 42 }
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [entry], meta } })

    const result = await listActivityLogs()

    expect(apiClient.get).toHaveBeenCalledWith('/api/v1/admin/activity-logs', { params: {} })
    expect(result).toEqual({ data: [entry], meta })
  })

  it('reicht alle übergebenen filter als query-parameter weiter', async () => {
    const meta = { current_page: 1, last_page: 1, per_page: 15, total: 0 }
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [], meta } })

    await listActivityLogs({
      userId: 3,
      action: 'updated',
      outcome: 'success',
      subjectType: 'App\\Models\\Customer',
      dateFrom: '2027-01-01',
      dateTo: '2027-01-31',
      page: 2,
      perPage: 25,
    })

    expect(apiClient.get).toHaveBeenCalledWith('/api/v1/admin/activity-logs', {
      params: {
        userId: 3,
        action: 'updated',
        outcome: 'success',
        subjectType: 'App\\Models\\Customer',
        dateFrom: '2027-01-01',
        dateTo: '2027-01-31',
        page: 2,
        perPage: 25,
      },
    })
  })

  it('gibt eine leere liste zurück, wenn keine einträge vorhanden sind', async () => {
    const meta = { current_page: 1, last_page: 1, per_page: 15, total: 0 }
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [], meta } })

    const result = await listActivityLogs()

    expect(result.data).toEqual([])
  })

  it('weist die anfrage mit 403 zurück, wenn die rolle nicht admin ist', async () => {
    const error = { response: { status: 403, data: { message: 'Forbidden' } } }
    vi.mocked(apiClient.get).mockRejectedValue(error)

    await expect(listActivityLogs()).rejects.toBe(error)
  })
})

describe('getActivityLogFilterOptions', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('ruft den filter-options-endpunkt auf und gibt die antwort ohne data-hülle zurück', async () => {
    const options: ActivityLogFilterOptions = {
      users: [{ id: 3, fullName: 'Max Mustermann', email: 'max@example.test' }],
      subjectTypes: [{ value: 'App\\Models\\Customer', label: 'Customer' }],
    }
    vi.mocked(apiClient.get).mockResolvedValue({ data: options })

    const result = await getActivityLogFilterOptions()

    expect(apiClient.get).toHaveBeenCalledWith('/api/v1/admin/activity-logs/filter-options')
    expect(result).toEqual(options)
  })

  it('weist die anfrage mit 403 zurück, wenn die rolle nicht admin ist', async () => {
    const error = { response: { status: 403, data: { message: 'Forbidden' } } }
    vi.mocked(apiClient.get).mockRejectedValue(error)

    await expect(getActivityLogFilterOptions()).rejects.toBe(error)
  })
})
