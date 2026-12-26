export type MonitorStatus = 'active' | 'paused' | 'failing'

export type MonitorInterval = 15 | 60 | 360 | 1440

export interface Monitor {
  id: string
  name: string
  url: string
  css_selector: string | null
  interval_minutes: MonitorInterval
  webhook_url: string | null
  status: MonitorStatus
  consecutive_failures: number
  last_checked_at: string | null
  last_changed_at: string | null
  created_at: string
  updated_at: string
}

export interface MonitorFormPayload {
  name: string
  url: string
  css_selector: string | null
  interval_minutes: MonitorInterval
  webhook_url: string | null
}

export interface MonitorUpdatePayload extends Partial<MonitorFormPayload> {
  status?: 'active' | 'paused'
}

export interface DiffSummary {
  added: number
  removed: number
}

export interface DiffLine {
  type: 'unchanged' | 'added' | 'removed'
  content: string
}

export interface DiffPayload {
  summary: DiffSummary
  lines: DiffLine[]
}

export interface SnapshotSummary {
  id: string
  monitor_id: string
  content_hash: string
  has_changes: boolean
  diff_summary: DiffSummary | null
  http_status: number | null
  response_time_ms: number | null
  created_at: string
}

export interface SnapshotDetail extends SnapshotSummary {
  extracted_text: string
  diff_payload: DiffPayload | null
}

export interface AlertLog {
  id: string
  monitor_id: string
  snapshot_id: string
  channel: 'webhook' | 'email'
  status: 'sent' | 'failed'
  error_message: string | null
  sent_at: string
}

export interface PaginationMeta {
  current_page: number
  from: number | null
  last_page: number
  per_page: number
  to: number | null
  total: number
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: PaginationMeta
}

export interface SingleResponse<T> {
  data: T
}

export interface ApiErrorResult {
  message: string
  errors: Record<string, string[]>
}
