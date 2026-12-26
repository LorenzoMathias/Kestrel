export type ThemeMode = 'light' | 'dark'

const STORAGE_KEY = 'kestrel-theme'

export function useTheme() {
  const theme = useState<ThemeMode>('kestrel-theme', () => 'light')

  const applyTheme = (mode: ThemeMode) => {
    theme.value = mode
    if (import.meta.client) {
      document.documentElement.classList.toggle('dark', mode === 'dark')
      try {
        localStorage.setItem(STORAGE_KEY, mode)
      } catch {
        // Ignore storage errors in private browsing contexts
      }
    }
  }

  const initTheme = () => {
    if (!import.meta.client) return

    try {
      const stored = localStorage.getItem(STORAGE_KEY)
      if (stored === 'dark' || stored === 'light') {
        applyTheme(stored)
        return
      }
    } catch {
      // Fallback to DOM/media query
    }

    const prefersDark = document.documentElement.classList.contains('dark')
      || window.matchMedia('(prefers-color-scheme: dark)').matches

    theme.value = prefersDark ? 'dark' : 'light'
    document.documentElement.classList.toggle('dark', prefersDark)
  }

  const toggleTheme = () => {
    applyTheme(theme.value === 'dark' ? 'light' : 'dark')
  }

  return {
    theme,
    initTheme,
    toggleTheme,
  }
}
