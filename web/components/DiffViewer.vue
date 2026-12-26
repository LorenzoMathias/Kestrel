<script setup lang="ts">
import type { DiffLine, SnapshotDetail } from '~/types/kestrel'

const props = defineProps<{
  snapshot: SnapshotDetail | null
  loading: boolean
  error: string | null
}>()

const viewMode = ref<'diff' | 'raw'>('diff')

watch(
  () => props.snapshot?.id,
  () => {
    viewMode.value = props.snapshot?.diff_payload ? 'diff' : 'raw'
  },
  { immediate: true },
)

const diffLines = computed<DiffLine[]>(() => props.snapshot?.diff_payload?.lines ?? [])
const summary = computed(() => props.snapshot?.diff_payload?.summary ?? null)

function lineClasses(type: DiffLine['type']): string {
  switch (type) {
    case 'added':
      return 'bg-emerald-50/90 text-emerald-950 dark:bg-emerald-950/45 dark:text-emerald-200'
    case 'removed':
      return 'bg-rose-50/90 text-rose-950 dark:bg-rose-950/45 dark:text-rose-200'
    default:
      return 'text-zinc-700 dark:text-zinc-300'
  }
}

function markerClasses(type: DiffLine['type']): string {
  switch (type) {
    case 'added':
      return 'text-emerald-600 dark:text-emerald-400'
    case 'removed':
      return 'text-rose-600 dark:text-rose-400'
    default:
      return 'text-zinc-400 dark:text-zinc-600'
  }
}

function markerChar(type: DiffLine['type']): string {
  if (type === 'added') return '+'
  if (type === 'removed') return '-'
  return ' '
}
</script>

<template>
  <div class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-sm dark:border-zinc-800 dark:bg-[#151821] dark:shadow-black/20">
    <div v-if="loading" class="p-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
      Carregando snapshot...
    </div>

    <div v-else-if="error" class="p-6 text-sm text-rose-600 dark:text-rose-400">
      {{ error }}
    </div>

    <div v-else-if="!snapshot" class="p-10 text-center text-sm text-zinc-500 dark:text-zinc-400">
      Selecione um snapshot na lista ao lado para inspecionar o diff.
    </div>

    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400">
          <span class="font-medium text-zinc-900 dark:text-zinc-100">
            {{ formatDateTime(snapshot.created_at) }}
          </span>
          <span v-if="snapshot.http_status" class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-zinc-800">
            HTTP {{ snapshot.http_status }}
          </span>
          <span v-if="snapshot.response_time_ms !== null" class="font-mono text-[11px]">
            {{ snapshot.response_time_ms }} ms
          </span>
          <span class="font-mono text-[11px] text-zinc-400 dark:text-zinc-500" :title="snapshot.content_hash">
            #{{ snapshot.content_hash.slice(0, 10) }}
          </span>
        </div>

        <div class="flex items-center gap-2">
          <template v-if="summary">
            <span class="rounded-md bg-emerald-50 px-2 py-0.5 font-mono text-xs font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
              +{{ summary.added }}
            </span>
            <span class="rounded-md bg-rose-50 px-2 py-0.5 font-mono text-xs font-medium text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
              -{{ summary.removed }}
            </span>
          </template>
          <span
            v-else
            class="rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
          >
            Baseline inicial
          </span>

          <div
            v-if="snapshot.diff_payload"
            class="ml-1 inline-flex rounded-lg border border-zinc-200 bg-zinc-50 p-0.5 text-xs dark:border-zinc-800 dark:bg-zinc-950"
          >
            <button
              type="button"
              class="rounded-md px-2 py-1 font-medium transition-colors"
              :class="viewMode === 'diff'
                ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-800 dark:text-zinc-100'
                : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
              @click="viewMode = 'diff'"
            >
              Diff
            </button>
            <button
              type="button"
              class="rounded-md px-2 py-1 font-medium transition-colors"
              :class="viewMode === 'raw'
                ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-800 dark:text-zinc-100'
                : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
              @click="viewMode = 'raw'"
            >
              Texto
            </button>
          </div>
        </div>
      </div>

      <div v-if="viewMode === 'diff' && snapshot.diff_payload" class="max-h-[600px] overflow-auto font-mono text-xs leading-6">
        <div
          v-for="(line, index) in diffLines"
          :key="index"
          class="flex border-b border-zinc-100/70 last:border-b-0 dark:border-zinc-800/40"
          :class="lineClasses(line.type)"
        >
          <span class="w-10 shrink-0 select-none border-r border-zinc-200/70 px-2 text-right text-[11px] text-zinc-400 dark:border-zinc-800/70 dark:text-zinc-600">
            {{ index + 1 }}
          </span>
          <span
            class="w-6 shrink-0 select-none text-center font-semibold"
            :class="markerClasses(line.type)"
          >
            {{ markerChar(line.type) }}
          </span>
          <span class="flex-1 whitespace-pre-wrap break-words pr-4">{{ line.content || ' ' }}</span>
        </div>
      </div>

      <div v-else class="max-h-[600px] overflow-auto p-4">
        <p v-if="!snapshot.diff_payload" class="mb-3 text-xs text-zinc-500 dark:text-zinc-400">
          Primeira coleta registrada para este monitor. As próximas alterações serão comparadas com este conteúdo.
        </p>
        <pre class="whitespace-pre-wrap break-words font-mono text-xs leading-6 text-zinc-700 dark:text-zinc-300">{{ snapshot.extracted_text || '(vazio)' }}</pre>
      </div>
    </template>
  </div>
</template>
