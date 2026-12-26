import type {
  AlertLog,
  ApiErrorResult,
  Monitor,
  MonitorFormPayload,
  MonitorUpdatePayload,
  PaginatedResponse,
  SingleResponse,
  SnapshotDetail,
  SnapshotSummary,
} from '~/types/kestrel'

export function extractApiError(error: unknown): ApiErrorResult {
  const fallback: ApiErrorResult = {
    message: 'Não foi possível concluir a requisição.',
    errors: {},
  }

  if (!error || typeof error !== 'object') {
    return fallback
  }

  const err = error as {
    data?: { message?: string; errors?: Record<string, string[]> }
    message?: string
  }

  return {
    message: err.data?.message || err.message || fallback.message,
    errors: err.data?.errors || {},
  }
}

export function useKestrelApi() {
  const config = useRuntimeConfig()
  const baseURL = config.public.apiBase.replace(/\/$/, '')

  const request = <T>(path: string, options: Parameters<typeof $fetch<T>>[1] = {}) => {
    return $fetch<T>(`${baseURL}${path}`, {
      ...options,
      headers: {
        Accept: 'application/json',
        ...options?.headers,
      },
    })
  }

  return {
    listMonitors(page = 1, perPage = 15) {
      return request<PaginatedResponse<Monitor>>('/monitors', {
        query: { page, per_page: perPage },
      })
    },

    getMonitor(id: string) {
      return request<SingleResponse<Monitor>>(`/monitors/${id}`)
    },

    createMonitor(payload: MonitorFormPayload) {
      return request<SingleResponse<Monitor>>('/monitors', {
        method: 'POST',
        body: payload,
      })
    },

    updateMonitor(id: string, payload: MonitorUpdatePayload) {
      return request<SingleResponse<Monitor>>(`/monitors/${id}`, {
        method: 'PATCH',
        body: payload,
      })
    },

    deleteMonitor(id: string) {
      return request<void>(`/monitors/${id}`, {
        method: 'DELETE',
      })
    },

    checkMonitor(id: string) {
      return request<{ message: string; monitor_id: string }>(`/monitors/${id}/check`, {
        method: 'POST',
      })
    },

    listSnapshots(monitorId: string, page = 1, perPage = 20) {
      return request<PaginatedResponse<SnapshotSummary>>(`/monitors/${monitorId}/snapshots`, {
        query: { page, per_page: perPage },
      })
    },

    getSnapshot(monitorId: string, snapshotId: string) {
      return request<SingleResponse<SnapshotDetail>>(`/monitors/${monitorId}/snapshots/${snapshotId}`)
    },

    listAlerts(monitorId: string, page = 1, perPage = 20) {
      return request<PaginatedResponse<AlertLog>>(`/monitors/${monitorId}/alerts`, {
        query: { page, per_page: perPage },
      })
    },
  }
}
