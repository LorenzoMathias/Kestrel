<script setup lang="ts">
import type {
  AlertLog,
  Monitor,
  PaginationMeta,
  SnapshotDetail,
  SnapshotSummary,
} from '~/types/kestrel'

const route = useRoute()
const api = useKestrelApi()

const monitorId = computed(() => String(route.params.id))

const monitor = ref<Monitor | null>(null)
const loadingMonitor = ref(true)
const monitorError = ref<string | null>(null)

const activeTab = ref<'snapshots' | 'alerts'>('snapshots')

const snapshots = ref<SnapshotSummary[]>([])
const snapshotsMeta = ref<PaginationMeta | null>(null)
const loadingSnapshots = ref(false)
const snapshotsError = ref<string | null>(null)

const selectedSnapshotId = ref<string | null>(null)
const selectedSnapshot = ref<SnapshotDetail | null>(null)
const loadingDetail = ref(false)
const detailError = ref<string | null>(null)

const alerts = ref<AlertLog[]>([])
const alertsMeta = ref<PaginationMeta | null>(null)
const loadingAlerts = ref(false)
const alertsError = ref<string | null>(null)
const alertsLoaded = ref(false)

const actionBusy = ref(false)
const feedback = ref<{ type: 'success' | 'error'; message: string } | null>(null)
const modalOpen = ref(false)

useHead(() => ({
  title: monitor.value ? `${monitor.value.name} · Kestrel` : 'Monitor · Kestrel',
}))

async function fetchMonitor() {
  loadingMonitor.value = true
  monitorError.value = null

  try {
    const response = await api.getMonitor(monitorId.value)
    monitor.value = response.data
  } catch (err) {
    monitorError.value = extractApiError(err).message
  } finally {
    loadingMonitor.value = false
  }
}

async function fetchSnapshots(page = 1) {
  loadingSnapshots.value = true
  snapshotsError.value = null

  try {
    const response = await api.listSnapshots(monitorId.value, page, 20)
    snapshots.value = response.data
    snapshotsMeta.value = response.meta

    if (response.data.length > 0 && !response.data.some(s => s.id === selectedSnapshotId.value)) {
      await selectSnapshot(response.data[0].id)
    } else if (response.data.length === 0) {
      selectedSnapshotId.value = null
      selectedSnapshot.value = null
    }
  } catch (err) {
    snapshotsError.value = extractApiError(err).message
  } finally {
    loadingSnapshots.value = false
  }
}

async function selectSnapshot(snapshotId: string) {
  selectedSnapshotId.value = snapshotId
  loadingDetail.value = true
  detailError.value = null

  try {
    const response = await api.getSnapshot(monitorId.value, snapshotId)
    if (selectedSnapshotId.value === snapshotId) {
      selectedSnapshot.value = response.data
    }
  } catch (err) {
    detailError.value = extractApiError(err).message
  } finally {
    loadingDetail.value = false
  }
}

async function fetchAlerts(page = 1) {
  loadingAlerts.value = true
  alertsError.value = null

  try {
    const response = await api.listAlerts(monitorId.value, page, 20)
    alerts.value = response.data
    alertsMeta.value = response.meta
    alertsLoaded.value = true
  } catch (err) {
    alertsError.value = extractApiError(err).message
  } finally {
    loadingAlerts.value = false
  }
}

async function loadAll() {
  await fetchMonitor()
  if (monitor.value) {
    await fetchSnapshots(1)
  }
}

onMounted(() => {
  loadAll()
})

watch(activeTab, (tab) => {
  if (tab === 'alerts' && !alertsLoaded.value) {
    fetchAlerts(1)
  }
})

async function handleCheckNow() {
  if (!monitor.value) return
  actionBusy.value = true
  feedback.value = null

  try {
    await api.checkMonitor(monitor.value.id)
    feedback.value = {
      type: 'success',
      message: 'Verificação enfileirada. Atualize em alguns segundos para ver o resultado.',
    }
  } catch (err) {
    feedback.value = {
      type: 'error',
      message: extractApiError(err).message,
    }
  } finally {
    actionBusy.value = false
  }
}

async function handleToggleStatus() {
  if (!monitor.value) return
  actionBusy.value = true
  feedback.value = null

  const nextStatus = monitor.value.status === 'active' ? 'paused' : 'active'

  try {
    const response = await api.updateMonitor(monitor.value.id, { status: nextStatus })
    monitor.value = response.data
    feedback.value = {
      type: 'success',
      message: nextStatus === 'paused' ? 'Monitor pausado.' : 'Monitor reativado.',
    }
  } catch (err) {
    feedback.value = {
      type: 'error',
      message: extractApiError(err).message,
    }
  } finally {
    actionBusy.value = false
  }
}

function handleMonitorUpdated(updated: Monitor) {
  monitor.value = updated
  feedback.value = { type: 'success', message: 'Configurações atualizadas.' }
}

async function handleRefresh() {
  await fetchMonitor()
  if (activeTab.value === 'snapshots') {
    await fetchSnapshots(snapshotsMeta.value?.current_page ?? 1)
  } else {
    await fetchAlerts(alertsMeta.value?.current_page ?? 1)
  }
}
</script>

<template>
  <div class="space-y-6">
    <div>
      <NuxtLink
        to="/"
        class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100"
      >
        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="m15 18-6-6 6-6" />
        </svg>
        Voltar para monitores
      </NuxtLink>
    </div>

    <div
      v-if="loadingMonitor"
      class="rounded-xl border border-zinc-200 bg-white p-10 text-center text-sm text-zinc-500 dark:border-zinc-800 dark:bg-zinc-900/50 dark:text-zinc-400"
    >
      Carregando monitor...
    </div>

    <div
      v-else-if="monitorError || !monitor"
      class="rounded-xl border border-rose-200 bg-rose-50/70 p-6 text-sm text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300"
    >
      {{ monitorError || 'Monitor não encontrado.' }}
    </div>

    <template v-else>
      <section class="rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-[#151821] dark:shadow-black/20">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
          <div class="min-w-0 space-y-2">
            <div class="flex flex-wrap items-center gap-2.5">
              <h1 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
                {{ monitor.name }}
              </h1>
              <StatusBadge :status="monitor.status" :failures="monitor.consecutive_failures" />
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
              <a
                :href="monitor.url"
                target="_blank"
                rel="noopener noreferrer"
                class="break-all font-mono text-[11px] hover:text-zinc-900 hover:underline dark:hover:text-zinc-100"
              >
                {{ monitor.url }}
              </a>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              class="rounded-xl bg-zinc-900 px-3.5 py-2 text-xs font-medium text-white shadow-sm transition-colors hover:bg-zinc-800 disabled:opacity-50 dark:bg-emerald-500 dark:text-zinc-950 dark:hover:bg-emerald-400"
              :disabled="actionBusy"
              @click="handleCheckNow"
            >
              Verificar agora
            </button>
            <button
              type="button"
              class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800"
              :disabled="actionBusy"
              @click="handleToggleStatus"
            >
              {{ monitor.status === 'active' ? 'Pausar' : 'Reativar' }}
            </button>
            <button
              type="button"
              class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800"
              @click="modalOpen = true"
            >
              Editar
            </button>
            <button
              type="button"
              class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800"
              @click="handleRefresh"
            >
              Atualizar
            </button>
          </div>
        </div>

        <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-zinc-200/80 pt-4 text-xs sm:grid-cols-4 dark:border-zinc-800/80">
          <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Seletor CSS</dt>
            <dd class="mt-1 truncate font-mono text-[11px] font-medium text-zinc-900 dark:text-zinc-100">
              {{ monitor.css_selector || 'body' }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Intervalo</dt>
            <dd class="mt-1 font-medium text-zinc-900 dark:text-zinc-100">
              {{ formatInterval(monitor.interval_minutes) }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Última verificação</dt>
            <dd class="mt-1 font-medium text-zinc-900 dark:text-zinc-100" :title="formatDateTime(monitor.last_checked_at)">
              {{ formatRelativeTime(monitor.last_checked_at) }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Última mudança</dt>
            <dd class="mt-1 font-medium text-zinc-900 dark:text-zinc-100" :title="formatDateTime(monitor.last_changed_at)">
              {{ formatRelativeTime(monitor.last_changed_at) }}
            </dd>
          </div>
        </dl>
      </section>

      <div
        v-if="feedback"
        class="flex items-center justify-between rounded-lg border px-4 py-2.5 text-xs font-medium"
        :class="feedback.type === 'success'
          ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/40 dark:text-emerald-300'
          : 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900/70 dark:bg-rose-950/40 dark:text-rose-300'"
      >
        <span>{{ feedback.message }}</span>
        <button type="button" class="ml-4 opacity-70 hover:opacity-100" @click="feedback = null">
          Fechar
        </button>
      </div>

      <div class="border-b border-zinc-200 dark:border-zinc-800">
        <nav class="-mb-px flex gap-6" aria-label="Abas do monitor">
          <button
            type="button"
            class="border-b-2 pb-3 text-sm font-medium transition-colors"
            :class="activeTab === 'snapshots'
              ? 'border-zinc-900 text-zinc-900 dark:border-zinc-100 dark:text-zinc-100'
              : 'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
            @click="activeTab = 'snapshots'"
          >
            Snapshots
            <span
              v-if="snapshotsMeta"
              class="ml-1.5 rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
            >
              {{ snapshotsMeta.total }}
            </span>
          </button>

          <button
            type="button"
            class="border-b-2 pb-3 text-sm font-medium transition-colors"
            :class="activeTab === 'alerts'
              ? 'border-zinc-900 text-zinc-900 dark:border-zinc-100 dark:text-zinc-100'
              : 'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
            @click="activeTab = 'alerts'"
          >
            Histórico de Alertas
            <span
              v-if="alertsMeta"
              class="ml-1.5 rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
            >
              {{ alertsMeta.total }}
            </span>
          </button>
        </nav>
      </div>

      <section v-if="activeTab === 'snapshots'">
        <div
          v-if="loadingSnapshots"
          class="rounded-xl border border-zinc-200 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-800 dark:bg-zinc-900/50 dark:text-zinc-400"
        >
          Carregando snapshots...
        </div>

        <div
          v-else-if="snapshotsError"
          class="rounded-xl border border-rose-200 bg-rose-50/70 p-6 text-sm text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300"
        >
          {{ snapshotsError }}
        </div>

        <div
          v-else-if="snapshots.length === 0"
          class="rounded-xl border border-dashed border-zinc-300 bg-white px-6 py-12 text-center dark:border-zinc-800 dark:bg-zinc-900/40"
        >
          <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">
            Nenhum snapshot coletado ainda
          </p>
          <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
            Clique em "Verificar agora" para coletar a primeira versão da página.
          </p>
        </div>

        <div v-else class="grid grid-cols-1 gap-5 lg:grid-cols-12">
          <div class="lg:col-span-4">
            <div class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-sm dark:border-zinc-800 dark:bg-[#151821] dark:shadow-black/20">
              <div class="divide-y divide-zinc-200/80 dark:divide-zinc-800/80">
                <button
                  v-for="snap in snapshots"
                  :key="snap.id"
                  type="button"
                  class="flex w-full items-start justify-between gap-3 px-4 py-3 text-left transition-colors"
                  :class="selectedSnapshotId === snap.id
                    ? 'bg-zinc-100/90 dark:bg-zinc-800/80'
                    : 'hover:bg-zinc-50 dark:hover:bg-zinc-900'"
                  @click="selectSnapshot(snap.id)"
                >
                  <div class="min-w-0">
                    <p class="text-xs font-medium text-zinc-900 dark:text-zinc-100">
                      {{ formatDateTime(snap.created_at) }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] text-zinc-500 dark:text-zinc-400">
                      <span v-if="snap.http_status">HTTP {{ snap.http_status }}</span>
                      <span v-if="snap.response_time_ms !== null"> · {{ snap.response_time_ms }} ms</span>
                    </p>
                  </div>

                  <div class="shrink-0">
                    <div v-if="snap.diff_summary" class="flex items-center gap-1 font-mono text-[11px]">
                      <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                        +{{ snap.diff_summary.added }}
                      </span>
                      <span class="rounded bg-rose-50 px-1.5 py-0.5 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                        -{{ snap.diff_summary.removed }}
                      </span>
                    </div>
                    <span
                      v-else
                      class="rounded bg-zinc-100 px-1.5 py-0.5 text-[11px] font-medium text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                    >
                      Baseline
                    </span>
                  </div>
                </button>
              </div>

              <div
                v-if="snapshotsMeta && snapshotsMeta.last_page > 1"
                class="flex items-center justify-between border-t border-zinc-200 px-4 py-2.5 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400"
              >
                <span>{{ snapshotsMeta.current_page }} / {{ snapshotsMeta.last_page }}</span>
                <div class="flex gap-1.5">
                  <button
                    type="button"
                    class="rounded border border-zinc-200 px-2 py-0.5 text-zinc-700 disabled:opacity-40 dark:border-zinc-800 dark:text-zinc-300"
                    :disabled="snapshotsMeta.current_page <= 1"
                    @click="fetchSnapshots(snapshotsMeta.current_page - 1)"
                  >
                    Anterior
                  </button>
                  <button
                    type="button"
                    class="rounded border border-zinc-200 px-2 py-0.5 text-zinc-700 disabled:opacity-40 dark:border-zinc-800 dark:text-zinc-300"
                    :disabled="snapshotsMeta.current_page >= snapshotsMeta.last_page"
                    @click="fetchSnapshots(snapshotsMeta.current_page + 1)"
                  >
                    Próxima
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div class="lg:col-span-8">
            <DiffViewer
              :snapshot="selectedSnapshot"
              :loading="loadingDetail"
              :error="detailError"
            />
          </div>
        </div>
      </section>

      <section v-else>
        <div
          v-if="loadingAlerts"
          class="rounded-xl border border-zinc-200 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-800 dark:bg-zinc-900/50 dark:text-zinc-400"
        >
          Carregando alertas...
        </div>

        <div
          v-else-if="alertsError"
          class="rounded-xl border border-rose-200 bg-rose-50/70 p-6 text-sm text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300"
        >
          {{ alertsError }}
        </div>

        <div
          v-else-if="alerts.length === 0"
          class="rounded-xl border border-dashed border-zinc-300 bg-white px-6 py-12 text-center dark:border-zinc-800 dark:bg-zinc-900/40"
        >
          <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">
            Nenhum alerta enviado
          </p>
          <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
            {{ monitor.webhook_url
              ? 'Os envios de webhook aparecerão aqui assim que uma alteração for detectada.'
              : 'Configure uma URL de webhook neste monitor para receber alertas.' }}
          </p>
        </div>

        <div
          v-else
          class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-sm dark:border-zinc-800 dark:bg-[#151821] dark:shadow-black/20"
        >
          <div class="divide-y divide-zinc-200/80 dark:divide-zinc-800/80">
            <div
              v-for="alert in alerts"
              :key="alert.id"
              class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
            >
              <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium"
                    :class="alert.status === 'sent'
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/70 dark:bg-emerald-950/50 dark:text-emerald-300'
                      : 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/70 dark:bg-rose-950/50 dark:text-rose-300'"
                  >
                    <span
                      class="h-1.5 w-1.5 rounded-full"
                      :class="alert.status === 'sent' ? 'bg-emerald-500' : 'bg-rose-500'"
                    />
                    {{ alert.status === 'sent' ? 'Enviado' : 'Falhou' }}
                  </span>
                  <span class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] uppercase text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400">
                    {{ alert.channel }}
                  </span>
                  <span class="font-mono text-[11px] text-zinc-400 dark:text-zinc-500">
                    snapshot {{ alert.snapshot_id.slice(0, 8) }}
                  </span>
                </div>

                <p
                  v-if="alert.error_message"
                  class="font-mono text-xs text-rose-600 dark:text-rose-400"
                >
                  {{ alert.error_message }}
                </p>
              </div>

              <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                {{ formatDateTime(alert.sent_at) }}
              </span>
            </div>
          </div>

          <div
            v-if="alertsMeta && alertsMeta.last_page > 1"
            class="flex items-center justify-between border-t border-zinc-200 px-5 py-3 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400"
          >
            <span>Página {{ alertsMeta.current_page }} de {{ alertsMeta.last_page }}</span>
            <div class="flex gap-2">
              <button
                type="button"
                class="rounded border border-zinc-200 px-2.5 py-1 text-zinc-700 disabled:opacity-40 dark:border-zinc-800 dark:text-zinc-300"
                :disabled="alertsMeta.current_page <= 1"
                @click="fetchAlerts(alertsMeta.current_page - 1)"
              >
                Anterior
              </button>
              <button
                type="button"
                class="rounded border border-zinc-200 px-2.5 py-1 text-zinc-700 disabled:opacity-40 dark:border-zinc-800 dark:text-zinc-300"
                :disabled="alertsMeta.current_page >= alertsMeta.last_page"
                @click="fetchAlerts(alertsMeta.current_page + 1)"
              >
                Próxima
              </button>
            </div>
          </div>
        </div>
      </section>

      <MonitorModal
        :open="modalOpen"
        :monitor="monitor"
        @close="modalOpen = false"
        @saved="handleMonitorUpdated"
      />
    </template>
  </div>
</template>
