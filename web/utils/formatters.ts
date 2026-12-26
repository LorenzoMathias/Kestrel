export function formatRelativeTime(iso: string | null): string {
  if (!iso) return 'Nunca'

  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return 'Nunca'

  const diffSeconds = Math.floor((Date.now() - date.getTime()) / 1000)

  if (diffSeconds < 45) return 'agora'
  if (diffSeconds < 3600) {
    const minutes = Math.floor(diffSeconds / 60)
    return `há ${minutes} min`
  }
  if (diffSeconds < 86400) {
    const hours = Math.floor(diffSeconds / 3600)
    return `há ${hours} h`
  }
  const days = Math.floor(diffSeconds / 86400)
  return `há ${days} d`
}

export function formatDateTime(iso: string | null): string {
  if (!iso) return '-'

  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '-'

  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  }).format(date)
}

export function formatInterval(minutes: number): string {
  switch (minutes) {
    case 15:
      return '15 min'
    case 60:
      return '1 hora'
    case 360:
      return '6 horas'
    case 1440:
      return '24 horas'
    default:
      return `${minutes} min`
  }
}
