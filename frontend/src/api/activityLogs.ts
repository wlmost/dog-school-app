import apiClient from './client'
import type { PaginationMeta } from '@/composables/usePagination'

/**
 * Nutzer-Shape, wie sie sowohl in `ActivityLogEntry.user` (der Akteur
 * einer Protokollzeile) als auch in `ActivityLogFilterOptions.users`
 * (Filter-Dropdown) vorkommt. Siehe `task-T01.notes.md`.
 */
export interface ActivityLogUser {
  id: number
  fullName: string
  email: string
}

/**
 * Ein Subjekt-Typ-Eintrag im Filter-Dropdown: `value` ist der rohe FQCN
 * (z. B. `App\Models\Customer`), der 1:1 als `subjectType`-Query-Parameter
 * zurück an `listActivityLogs()` geschickt werden muss; `label` ist der
 * kurze Klassenname für die Anzeige (z. B. `Customer`).
 */
export interface ActivityLogSubjectTypeOption {
  value: string
  label: string
}

/**
 * Shape eines `data[]`-Elements von `GET /api/v1/admin/activity-logs`,
 * wie von `ActivityLogResource` (Backend) produziert. Siehe
 * `openspec/changes/add-admin-activity-log-page/task-T01.notes.md` für
 * die verifizierte, exakte Response-Form.
 */
export interface ActivityLogEntry {
  id: number
  createdAt: string | null
  user: ActivityLogUser | null
  actorLabel: string | null
  action: string
  outcome: string
  subjectType: string | null
  subjectLabel: string | null
  subjectId: number | null
  changes: Record<string, unknown> | null
  ipAddress: string | null
  userAgent: string | null
  route: string | null
}

/**
 * Alle Filter sind optional und werden 1:1 als camelCase-Query-Parameter
 * an `GET /api/v1/admin/activity-logs` durchgereicht (siehe
 * `task-T01.notes.md`). `dateFrom`/`dateTo` im Format `YYYY-MM-DD`.
 */
export interface ActivityLogFilters {
  userId?: number
  action?: string
  outcome?: string
  subjectType?: string
  dateFrom?: string
  dateTo?: string
  page?: number
  perPage?: number
}

/**
 * Shape von `GET /api/v1/admin/activity-logs/filter-options` — keine
 * `data`-Hülle, nur tatsächlich im Protokoll vorkommende Nutzer/
 * Subjekt-Typen (siehe `task-T01.notes.md`).
 */
export interface ActivityLogFilterOptions {
  users: ActivityLogUser[]
  subjectTypes: ActivityLogSubjectTypeOption[]
}

/**
 * Lädt eine Seite des Aktivitätsprotokolls, gefiltert nach den
 * übergebenen Kriterien. Axios lässt Keys mit `undefined`-Werten beim
 * Query-String-Aufbau weg, daher kann `filters` unvollständig befüllt
 * sein, ohne dass leere Query-Parameter gesendet werden.
 */
export async function listActivityLogs(
  filters: ActivityLogFilters = {},
): Promise<{ data: ActivityLogEntry[]; meta: PaginationMeta }> {
  const response = await apiClient.get<{ data: ActivityLogEntry[]; meta: PaginationMeta }>(
    '/api/v1/admin/activity-logs',
    { params: filters },
  )
  return { data: response.data.data, meta: response.data.meta }
}

/**
 * Lädt die tatsächlich im Protokoll vorkommenden Filter-Optionen
 * (Nutzer, Subjekt-Typen). `action`/`outcome`-Optionen sind bewusst
 * nicht Teil dieser Antwort — das Frontend codiert die acht bzw. zwei
 * Enum-Werte hart (siehe `design.md` Entscheidung 4).
 */
export async function getActivityLogFilterOptions(): Promise<ActivityLogFilterOptions> {
  const response = await apiClient.get<ActivityLogFilterOptions>(
    '/api/v1/admin/activity-logs/filter-options',
  )
  return response.data
}
