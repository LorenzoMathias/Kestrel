<script setup lang="ts">
import type { MonitorStatus } from '~/types/kestrel'

const props = defineProps<{
  status: MonitorStatus
  failures?: number
}>()

const config = computed(() => {
  switch (props.status) {
    case 'active':
      return {
        label: 'Ativo',
        dot: 'bg-emerald-500',
        badge: 'border-emerald-200/80 bg-emerald-50 text-emerald-700 dark:border-emerald-900/70 dark:bg-emerald-950/50 dark:text-emerald-300',
      }
    case 'paused':
      return {
        label: 'Pausado',
        dot: 'bg-zinc-400 dark:bg-zinc-500',
        badge: 'border-zinc-200 bg-zinc-100 text-zinc-600 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400',
      }
    case 'failing':
      return {
        label: props.failures && props.failures > 0 ? `Falhando (${props.failures})` : 'Falhando',
        dot: 'bg-rose-500',
        badge: 'border-rose-200/80 bg-rose-50 text-rose-700 dark:border-rose-900/70 dark:bg-rose-950/50 dark:text-rose-300',
      }
  }
})
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
    :class="config.badge"
  >
    <span class="h-1.5 w-1.5 rounded-full" :class="config.dot" />
    {{ config.label }}
  </span>
</template>
