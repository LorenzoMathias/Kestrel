<script setup lang="ts">
import type { Monitor, PaginationMeta } from '~/types/kestrel'

useHead({ title: 'Monitores · Kestrel' })

const api = useKestrelApi()

const monitors = ref<Monitor[]>([])
const meta = ref<PaginationMeta | null>(null)
const currentPage = ref(1)
const loading = ref(true)
const loadError = ref<string | null>(null)
const feedback = ref<{ type: 'success' | 'error'; message: string } | null>(null)

const modalOpen = ref(false)
const editingMonitor = ref<Monitor | null>(null)

const busyIds = ref<Record<string, boolean>>({})
const confirmingDeleteId = ref<string | null>(null)

let feedbackTimer: ReturnType<typeof setTimeout> | null = null

function notify(type: 'success' | 'error', message: string) {
  feedback.value = { type, message }
  if (feedbackTimer) clearTimeout(feedbackTimer)
  feedbackTimer = setTimeout(() => {
    feedback.value = null
  }, 4000)
}

onBeforeUnmount(() => {
  if (feedbackTimer) clearTimeout(feedbackTimer)
})

const stats = computed(() => ({
  total: meta.value?.total ?? monitors.value.length,
  active: monitors.value.filter(m => m.status === 'active').length,
  failing: monitors.value.filter(m => m.status === 'failing').length,
}))

const isEmpty = computed(() => !loading.value && !loadError.value && monitors.value.length === 0)

async function fetchMonitors(page = currentPage.value) {
  loading.value = true
  loadError.value = null

  try {
    const response = await api.listMonitors(page, 15)
    monitors.value = response.data
    meta.value = response.meta
    currentPage.value = response.meta.current_page
  } catch (err) {
    loadError.value = extractApiError(err).message
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  fetchMonitors(1)
})

function openCreateModal() {
  editingMonitor.value = null
  modalOpen.value = true
}

function openEditModal(monitor: Monitor) {
  editingMonitor.value = monitor
  modalOpen.value = true
}

function handleSaved(saved: Monitor) {
  const index = monitors.value.findIndex(m => m.id === saved.id)
  if (index >= 0) {
    monitors.value[index] = saved
    notify('success', `Monitor "${saved.name}" atualizado.`)
  } else {
    notify('success', `Monitor "${saved.name}" criado.`)
    fetchMonitors(1)
  }
}

async function handleCheckNow(monitor: Monitor) {
  busyIds.value[monitor.id] = true
  try {
    await api.checkMonitor(monitor.id)
    notify('success', `Verificação enfileirada para "${monitor.name}".`)
  } catch (err) {
    notify('error', extractApiError(err).message)
  } finally {
    busyIds.value[monitor.id] = false
  }
}

async function handleToggleStatus(monitor: Monitor) {
  busyIds.value[monitor.id] = true
  const nextStatus = monitor.status === 'active' ? 'paused' : 'active'

  try {
    const response = await api.updateMonitor(monitor.id, { status: nextStatus })
    const index = monitors.value.findIndex(m => m.id === monitor.id)
    if (index >= 0) {
      monitors.value[index] = response.data
    }
    notify(
      'success',
      nextStatus === 'paused'
        ? `Monitor "${monitor.name}" pausado.`
        : `Monitor "${monitor.name}" reativado.`,
    )
  } catch (err) {
    notify('error', extractApiError(err).message)
  } finally {
    busyIds.value[monitor.id] = false
  }
}

async function handleDelete(monitor: Monitor) {
  busyIds.value[monitor.id] = true
  try {
    await api.deleteMonitor(monitor.id)
    confirmingDeleteId.value = null
    notify('success', `Monitor "${monitor.name}" removido.`)

    const nextPage = monitors.value.length === 1 && currentPage.value > 1
      ? currentPage.value - 1
      : currentPage.value

    await fetchMonitors(nextPage)
  } catch (err) {
    notify('error', extractApiError(err).message)
  } finally {
    busyIds.value[monitor.id] = false
  }
}
</script>

<template>
  <div>
    <div
      v-if="feedback"
      class="mb-6 flex items-center justify-between rounded-xl border px-4 py-2.5 text-xs font-medium shadow-sm"
      :class="feedback.type === 'success'
        ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/50 dark:text-emerald-300'
        : 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900/70 dark:bg-rose-950/50 dark:text-rose-300'"
    >
      <span>{{ feedback.message }}</span>
      <button type="button" class="ml-4 opacity-70 hover:opacity-100" @click="feedback = null">
        Fechar
      </button>
    </div>

    <!-- Centered Empty State -->
    <section
      v-if="isEmpty"
      class="flex min-h-[calc(100vh-12rem)] items-center justify-center"
    >
      <div class="w-full max-w-md rounded-2xl border border-zinc-200/90 bg-white p-8 text-center shadow-sm dark:border-zinc-800 dark:bg-[#151821] dark:shadow-black/20">
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-200/80 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/20">
          <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <path d="M2.75 12c2.1-4.1 5.65-6.5 9.75-6.5 3.35 0 6.2 1.6 8.75 4.75l-2.85 1.15c-1.15 3.1-3.9 5.35-7.6 5.6-3.15.2-5.9-1.25-8.05-5Z" />
            <circle cx="11.75" cy="11.25" r="2.25" fill="currentColor" stroke="none" />
          </svg>
        </div>

        <h1 class="mt-5 text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
          Nenhum monitor cadastrado
        </h1>
        <p class="mt-2 text-sm leading-relaxed text-zinc-500 dark:text-zinc-400">
          Acompanhe páginas web, compare o antes e depois das mudanças e receba alertas automáticos.
        </p>

        <button
          type="button"
          class="mt-6 inline-flex items-center gap-2 rounded-xl bg-zinc-900 px-5 py-2.5 text-sm font-medium text-white shadow-sm transition-colors hover:bg-zinc-800 dark:bg-emerald-500 dark:text-zinc-950 dark:hover:bg-emerald-400"
          @click="openCreateModal"
        >
          <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25">
            <path d="M12 5v14" />
            <path d="M5 12h14" />
          </svg>
          Criar primeiro monitor
        </button>
      </div>
    </section>

    <!-- Standard Dashboard State -->
    <div v-else class="space-y-6">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
            Monitores
          </h1>
          <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Acompanhe páginas web, compare o antes e depois das mudanças e receba alertas automáticos.
          </p>
        </div>

        <div class="flex items-center gap-3">
          <div
            v-if="!loading && monitors.length > 0"
            class="hidden items-center gap-3 rounded-xl border border-zinc-200 bg-white px-3.5 py-2 text-xs text-zinc-500 shadow-sm sm:flex dark:border-zinc-800 dark:bg-[#151821] dark:text-zinc-400"
          >
            <span><strong class="font-medium text-zinc-900 dark:text-zinc-100">{{ stats.total }}</strong> total</span>
            <span class="h-3 w-px bg-zinc-200 dark:bg-zinc-800" />
            <span><strong class="font-medium text-emerald-600 dark:text-emerald-400">{{ stats.active }}</strong> ativos</span>
            <template v-if="stats.failing > 0">
              <span class="h-3 w-px bg-zinc-200 dark:bg-zinc-800" />
              <span><strong class="font-medium text-rose-600 dark:text-rose-400">{{ stats.failing }}</strong> falhando</span>
            </template>
          </div>

          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl bg-zinc-900 px-4 py-2 text-xs font-medium text-white shadow-sm transition-colors hover:bg-zinc-800 dark:bg-emerald-500 dark:text-zinc-950 dark:hover:bg-emerald-400"
            @click="openCreateModal"
          >
            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25">
              <path d="M12 5v14" />
              <path d="M5 12h14" />
            </svg>
            Novo monitor
          </button>
        </div>
      </div>

      <div
        v-if="loading"
        class="rounded-2xl border border-zinc-200 bg-white p-12 text-center text-sm text-zinc-500 shadow-sm dark:border-zinc-800 dark:bg-[#151821] dark:text-zinc-400"
      >
        Carregando monitores...
      </div>

      <div
        v-else-if="loadError"
        class="rounded-2xl border border-rose-200 bg-rose-50/70 p-6 text-sm text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300"
      >
        <p>{{ loadError }}</p>
        <button
          type="button"
          class="mt-3 rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:bg-zinc-900 dark:text-rose-300"
          @click="fetchMonitors(currentPage)"
        >
          Tentar novamente
        </button>
      </div>

      <div
        v-else
        class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-sm dark:border-zinc-800 dark:bg-[#151821] dark:shadow-black/20"
      >
        <div class="divide-y divide-zinc-200/80 dark:divide-zinc-800/80">
          <article
            v-for="monitor in monitors"
            :key="monitor.id"
            class="flex flex-col gap-4 px-5 py-4 transition-colors hover:bg-zinc-50/80 lg:flex-row lg:items-center lg:justify-between dark:hover:bg-zinc-800/35"
          >
            <div class="min-w-0 flex-1 space-y-1.5">
              <div class="flex flex-wrap items-center gap-2.5">
                <NuxtLink
                  :to="`/monitors/${monitor.id}`"
                  class="truncate text-sm font-semibold text-zinc-900 hover:text-emerald-700 hover:underline dark:text-zinc-50 dark:hover:text-emerald-400"
                >
                  {{ monitor.name }}
                </NuxtLink>
                <StatusBadge :status="monitor.status" :failures="monitor.consecutive_failures" />
                <span class="rounded-md bg-zinc-100 px-2 py-0.5 text-[11px] font-medium text-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-400">
                  {{ formatInterval(monitor.interval_minutes) }}
                </span>
              </div>

              <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                <a
                  :href="monitor.url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="max-w-md truncate font-mono text-[11px] hover:text-zinc-800 hover:underline dark:hover:text-zinc-200"
                >
                  {{ monitor.url }}
                </a>
                <span class="rounded-md border border-zinc-200 bg-zinc-50 px-1.5 py-0.5 font-mono text-[11px] text-zinc-600 dark:border-zinc-700/80 dark:bg-zinc-900 dark:text-zinc-400">
                  {{ monitor.css_selector || 'página inteira' }}
                </span>
              </div>

              <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                <span :title="formatDateTime(monitor.last_checked_at)">
                  Verificado: <strong class="font-medium text-zinc-700 dark:text-zinc-300">{{ formatRelativeTime(monitor.last_checked_at) }}</strong>
                </span>
                <span :title="formatDateTime(monitor.last_changed_at)">
                  Última mudança: <strong class="font-medium text-zinc-700 dark:text-zinc-300">{{ formatRelativeTime(monitor.last_changed_at) }}</strong>
                </span>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 lg:shrink-0">
              <button
                type="button"
                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800"
                :disabled="busyIds[monitor.id]"
                @click="handleCheckNow(monitor)"
              >
                Verificar agora
              </button>

              <button
                type="button"
                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-800 dark:bg-zinc-900/70 dark:text-zinc-300 dark:hover:bg-zinc-800"
                :disabled="busyIds[monitor.id]"
                @click="handleToggleStatus(monitor)"
              >
                {{ monitor.status === 'active' ? 'Pausar' : 'Reativar' }}
              </button>

              <button
                type="button"
                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-800 dark:bg-zinc-900/70 dark:text-zinc-300 dark:hover:bg-zinc-800"
                :disabled="busyIds[monitor.id]"
                @click="openEditModal(monitor)"
              >
                Editar
              </button>

              <template v-if="confirmingDeleteId === monitor.id">
                <button
                  type="button"
                  class="rounded-lg bg-rose-600 px-2.5 py-1.5 text-xs font-medium text-white transition-colors hover:bg-rose-700 disabled:opacity-50"
                  :disabled="busyIds[monitor.id]"
                  @click="handleDelete(monitor)"
                >
                  Confirmar
                </button>
                <button
                  type="button"
                  class="rounded-lg px-2 py-1.5 text-xs text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200"
                  @click="confirmingDeleteId = null"
                >
                  Não
                </button>
              </template>
              <button
                v-else
                type="button"
                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-rose-600 transition-colors hover:border-rose-200 hover:bg-rose-50 disabled:opacity-50 dark:border-zinc-800 dark:bg-zinc-900/70 dark:text-rose-400 dark:hover:border-rose-900 dark:hover:bg-rose-950/50"
                :disabled="busyIds[monitor.id]"
                @click="confirmingDeleteId = monitor.id"
              >
                Excluir
              </button>
            </div>
          </article>
        </div>

        <div
          v-if="meta && meta.last_page > 1"
          class="flex items-center justify-between border-t border-zinc-200 px-5 py-3 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400"
        >
          <span>Página {{ meta.current_page }} de {{ meta.last_page }}</span>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="rounded-md border border-zinc-200 px-2.5 py-1 font-medium text-zinc-700 hover:bg-zinc-100 disabled:opacity-40 dark:border-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-800"
              :disabled="meta.current_page <= 1"
              @click="fetchMonitors(meta.current_page - 1)"
            >
              Anterior
            </button>
            <button
              type="button"
              class="rounded-md border border-zinc-200 px-2.5 py-1 font-medium text-zinc-700 hover:bg-zinc-100 disabled:opacity-40 dark:border-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-800"
              :disabled="meta.current_page >= meta.last_page"
              @click="fetchMonitors(meta.current_page + 1)"
            >
              Próxima
            </button>
          </div>
        </div>
      </div>
    </div>

    <MonitorModal
      :open="modalOpen"
      :monitor="editingMonitor"
      @close="modalOpen = false"
      @saved="handleSaved"
    />
  </div>
</template>
