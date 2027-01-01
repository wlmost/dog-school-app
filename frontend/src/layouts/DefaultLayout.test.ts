import { mount } from '@vue/test-utils'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import DefaultLayout from '@/layouts/DefaultLayout.vue'
import { useAuthStore } from '@/stores/auth'
import { useThemeStore } from '@/stores/theme'

// Hinweis: Dieser Test prüft die Vue-Computed-Logik hinter dem
// Seitenhintergrund, NICHT das gerenderte `style`-Attribut im DOM.
// happy-dom (die in diesem Projekt konfigurierte Test-Umgebung, siehe
// frontend/vitest.config.ts) normalisiert das `background`-Shorthand beim
// Serialisieren und verliert dabei den `linear-gradient(...)`-Layer
// (verifiziert per Spike: `style="background: ..."` liefert nach dem
// Setzen von `background: 'linear-gradient(...), url(...)'` nur noch
// `background: url("...") center center / cover fixed` zurück, die
// rgba-Werte fehlen). Ein DOM-Attribut-Assert wäre daher unabhängig vom
// Produktivcode immer fehlgeschlagen (Environment-Limitation, kein Bug).
// Die Prüfung gegen `wrapper.vm.backgroundStyle` testet stattdessen direkt
// die Komponenten-Logik, die den in `task-T01.notes.md` beschriebenen
// Bugfix ausmacht (computed reagiert jetzt auf `themeStore.isDark`).

vi.mock('vue-router', () => ({
  useRoute: vi.fn(() => ({ meta: {} })),
  useRouter: vi.fn(() => ({ push: vi.fn() })),
  RouterLink: { template: '<a><slot /></a>' },
  RouterView: { template: '<div />' },
}))

vi.mock('@/stores/auth', () => ({
  useAuthStore: vi.fn(),
}))

vi.mock('@/stores/theme', () => ({
  useThemeStore: vi.fn(),
}))

function mockAuth(role: 'admin' | 'trainer' | 'customer' = 'admin'): void {
  vi.mocked(useAuthStore).mockReturnValue({
    user: {
      id: 1,
      first_name: 'Ada',
      last_name: 'Lovelace',
      role,
      full_name: 'Ada Lovelace',
    },
    logout: vi.fn(),
  } as any)
}

function mockAuthWithoutUser(): void {
  vi.mocked(useAuthStore).mockReturnValue({
    user: null,
    logout: vi.fn(),
  } as any)
}

function mockTheme(isDark: boolean): void {
  vi.mocked(useThemeStore).mockReturnValue({
    isDark,
    toggleTheme: vi.fn(),
  } as any)
}

function mountLayout() {
  return mount(DefaultLayout)
}

describe('DefaultLayout', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockAuth()
  })

  // ------------------------------------------------------------------ //
  // Regressionstest für den in task-T01 behobenen Layout-Bug:            //
  // backgroundStyle reagierte vorher nicht auf themeStore.isDark         //
  // ------------------------------------------------------------------ //
  describe('Seitenhintergrund reagiert auf den Theme-Zustand', () => {
    it('setzt im Light-Mode das ursprüngliche helle Overlay', () => {
      mockTheme(false)

      const wrapper = mountLayout()
      const background = (wrapper.vm as any).backgroundStyle.background as string

      expect(background).toContain('rgba(255, 255, 255, 0.7)')
      expect(background).toContain('rgba(255, 255, 255, 0.8)')
    })

    it('setzt im Dark-Mode ein dunkles Overlay statt des hellen Overlays', () => {
      mockTheme(true)

      const wrapper = mountLayout()
      const background = (wrapper.vm as any).backgroundStyle.background as string

      expect(background).toContain('rgba(17, 24, 39, 0.75)')
      expect(background).toContain('rgba(17, 24, 39, 0.85)')
      expect(background).not.toContain('rgba(255, 255, 255')
    })

    it('behält das Hintergrundbild in beiden Modi bei (kein Entfernen des Bildes durch den Fix)', () => {
      mockTheme(true)
      const darkWrapper = mountLayout()
      const darkBackground = (darkWrapper.vm as any).backgroundStyle.background as string

      mockTheme(false)
      const lightWrapper = mountLayout()
      const lightBackground = (lightWrapper.vm as any).backgroundStyle.background as string

      expect(darkBackground).toMatch(/url\(.*pet-01-1280x664\.jpg\)/)
      expect(lightBackground).toMatch(/url\(.*pet-01-1280x664\.jpg\)/)
    })
  })

  // ------------------------------------------------------------------ //
  // Regressionstest für den in task-T01 behobenen Bug: Die Sidebar      //
  // hatte keinen Einstiegspunkt zur Admin-Bereinigungsseite.            //
  // ------------------------------------------------------------------ //
  describe('Navigationseintrag Rechnungs-Bereinigung', () => {
    function findCleanupEntry(wrapper: ReturnType<typeof mountLayout>) {
      const navigation = (wrapper.vm as any).navigation as Array<{ name: string; to: { name: string } }>
      return navigation.find(item => item.name === 'Rechnungs-Bereinigung')
    }

    it('ist für die Rolle admin sichtbar und verlinkt auf InvoiceCleanup', () => {
      mockTheme(false)
      mockAuth('admin')

      const wrapper = mountLayout()
      const entry = findCleanupEntry(wrapper)

      expect(entry).toBeDefined()
      expect(entry?.to).toEqual({ name: 'InvoiceCleanup' })
    })

    it('ist für die Rolle trainer NICHT sichtbar', () => {
      mockTheme(false)
      mockAuth('trainer')

      const wrapper = mountLayout()

      expect(findCleanupEntry(wrapper)).toBeUndefined()
    })

    it('ist für die Rolle customer NICHT sichtbar', () => {
      mockTheme(false)
      mockAuth('customer')

      const wrapper = mountLayout()

      expect(findCleanupEntry(wrapper)).toBeUndefined()
    })

    it('steht direkt nach "Rechnungen" in der Navigationsliste', () => {
      mockTheme(false)
      mockAuth('admin')

      const wrapper = mountLayout()
      const navigation = (wrapper.vm as any).navigation as Array<{ name: string }>
      const names = navigation.map(item => item.name)

      const invoicesIndex = names.indexOf('Rechnungen')
      const cleanupIndex = names.indexOf('Rechnungs-Bereinigung')

      expect(invoicesIndex).toBeGreaterThanOrEqual(0)
      expect(cleanupIndex).toBe(invoicesIndex + 1)
    })

    // Hinweis (Tester-Befund, siehe task-T01.test-report.md): Die bestehende
    // Filterlogik `!user.value || item.roles.includes(user.value.role)`
    // (DefaultLayout.vue) blendet OHNE eingeloggten User KEINEN Eintrag aus —
    // auch admin-only Einträge erscheinen dann. Dieser Test dokumentiert das
    // tatsächliche (nicht notwendigerweise gewünschte) Verhalten als
    // Regression-Schutz; laut design.md ist die Sidebar-Sichtbarkeit ohnehin
    // kein Sicherheitsmechanismus (das übernehmen Router-Guard + Backend-Policy).
    it('ist auch ohne eingeloggten User in der Liste enthalten (Sidebar-Sichtbarkeit ist kein Security-Mechanismus)', () => {
      mockTheme(false)
      mockAuthWithoutUser()

      const wrapper = mountLayout()

      expect(findCleanupEntry(wrapper)).toBeDefined()
    })
  })

  // ------------------------------------------------------------------ //
  // Navigationseintrag Aktivitätsprotokoll (T03 von                     //
  // add-admin-activity-log-page) — gleiches Rollen-Sichtbarkeitsmuster  //
  // wie "Rechnungs-Bereinigung" oben.                                    //
  // ------------------------------------------------------------------ //
  describe('Navigationseintrag Aktivitätsprotokoll', () => {
    function findActivityLogEntry(wrapper: ReturnType<typeof mountLayout>) {
      const navigation = (wrapper.vm as any).navigation as Array<{ name: string; to: { name: string } }>
      return navigation.find(item => item.name === 'Aktivitätsprotokoll')
    }

    it('ist für die Rolle admin sichtbar und verlinkt auf ActivityLogs', () => {
      mockTheme(false)
      mockAuth('admin')

      const wrapper = mountLayout()
      const entry = findActivityLogEntry(wrapper)

      expect(entry).toBeDefined()
      expect(entry?.to).toEqual({ name: 'ActivityLogs' })
    })

    it('ist für die Rolle trainer NICHT sichtbar', () => {
      mockTheme(false)
      mockAuth('trainer')

      const wrapper = mountLayout()

      expect(findActivityLogEntry(wrapper)).toBeUndefined()
    })

    it('ist für die Rolle customer NICHT sichtbar', () => {
      mockTheme(false)
      mockAuth('customer')

      const wrapper = mountLayout()

      expect(findActivityLogEntry(wrapper)).toBeUndefined()
    })

    it('steht direkt nach "Rechnungs-Bereinigung" und vor "Einstellungen" in der Navigationsliste', () => {
      mockTheme(false)
      mockAuth('admin')

      const wrapper = mountLayout()
      const navigation = (wrapper.vm as any).navigation as Array<{ name: string }>
      const names = navigation.map(item => item.name)

      const cleanupIndex = names.indexOf('Rechnungs-Bereinigung')
      const activityLogIndex = names.indexOf('Aktivitätsprotokoll')
      const settingsIndex = names.indexOf('Einstellungen')

      expect(cleanupIndex).toBeGreaterThanOrEqual(0)
      expect(settingsIndex).toBeGreaterThanOrEqual(0)
      expect(activityLogIndex).toBe(cleanupIndex + 1)
      expect(settingsIndex).toBe(activityLogIndex + 1)
    })
  })
})
