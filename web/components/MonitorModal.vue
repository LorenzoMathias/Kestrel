<script setup lang="ts">
import type { Monitor, MonitorFormPayload, MonitorInterval } from '~/types/kestrel'

const props = defineProps<{
  open: boolean
  monitor: Monitor | null
}>()

const emit = defineEmits<{
  close: []
  saved: [monitor: Monitor]
}>()

const api = useKestrelApi()

const intervals: { value: MonitorInterval; label: string }[] = [
  { value: 15, label: 'A cada 15 minutos' },
  { value: 60, label: 'A cada 1 hora' },
  { value: 360, label: 'A cada 6 horas' },
  { value: 1440, label: 'A cada 24 horas' },
]

const form = reactive({
  name: '',
  url: '',
  css_selector: '',
  interval_minutes: 60 as MonitorInterval,
  webhook_url: '',
})

const submitting = ref(false)
const generalError = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

const isEditing = computed(() => props.monitor !== null)

function resetForm() {
  generalError.value = null
  fieldErrors.value = {}

  if (props.monitor) {
    form.name = props.monitor.name
    form.url = props.monitor.url
    form.css_selector = props.monitor.css_selector ?? ''
    form.interval_minutes = props.monitor.interval_minutes
    form.webhook_url = props.monitor.webhook_url ?? ''
  } else {
    form.name = ''
    form.url = ''
    form.css_selector = ''
    form.interval_minutes = 60
    form.webhook_url = ''
  }
}

watch(
  () => [props.open, props.monitor],
  () => {
    if (props.open) {
      resetForm()
    }
  },
  { immediate: true },
)

function handleKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && props.open && !submitting.value) {
    emit('close')
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
})

function firstError(field: string): string | null {
  return fieldErrors.value[field]?.[0] ?? null
}

async function handleSubmit() {
  submitting.value = true
  generalError.value = null
  fieldErrors.value = {}

  const payload: MonitorFormPayload = {
    name: form.name.trim(),
    url: form.url.trim(),
    css_selector: form.css_selector.trim() || null,
    interval_minutes: Number(form.interval_minutes) as MonitorInterval,
    webhook_url: form.webhook_url.trim() || null,
  }

  try {
    const response = props.monitor
      ? await api.updateMonitor(props.monitor.id, payload)
      : await api.createMonitor(payload)

    emit('saved', response.data)
    emit('close')
  } catch (err) {
    const parsed = extractApiError(err)
    fieldErrors.value = parsed.errors
    generalError.value = Object.keys(parsed.errors).length > 0
      ? 'Revise os campos destacados abaixo.'
      : parsed.message
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex justify-end bg-zinc-950/40 backdrop-blur-[1px] dark:bg-black/60"
      @click.self="!submitting && emit('close')"
    >
      <div
        role="dialog"
        aria-modal="true"
        class="flex h-full w-full max-w-md flex-col border-l border-zinc-200 bg-white shadow-xl dark:border-zinc-800 dark:bg-zinc-950"
      >
        <div class="flex items-center justify-between border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
          <div>
            <h2 class="text-base font-semibold text-zinc-900 dark:text-zinc-100">
              {{ isEditing ? 'Editar monitor' : 'Novo monitor' }}
            </h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
              Configure a página, o seletor e a frequência de verificação.
            </p>
          </div>
          <button
            type="button"
            class="rounded-md p-1.5 text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-900 dark:hover:text-zinc-200"
            aria-label="Fechar"
            :disabled="submitting"
            @click="emit('close')"
          >
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M18 6 6 18" />
              <path d="m6 6 12 12" />
            </svg>
          </button>
        </div>

        <form class="flex flex-1 flex-col justify-between overflow-y-auto px-6 py-5" @submit.prevent="handleSubmit">
          <div class="space-y-4">
            <div
              v-if="generalError"
              class="rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700 dark:border-rose-900/70 dark:bg-rose-950/40 dark:text-rose-300"
            >
              {{ generalError }}
            </div>

            <div>
              <label for="monitor-name" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                Nome
              </label>
              <input
                id="monitor-name"
                v-model="form.name"
                type="text"
                required
                placeholder="Página de preços"
                class="mt-1.5 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:placeholder:text-zinc-500 dark:focus:border-zinc-400"
                :class="{ 'border-rose-500 dark:border-rose-500': firstError('name') }"
              >
              <p v-if="firstError('name')" class="mt-1 text-xs text-rose-600 dark:text-rose-400">
                {{ firstError('name') }}
              </p>
            </div>

            <div>
              <label for="monitor-url" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                URL
              </label>
              <input
                id="monitor-url"
                v-model="form.url"
                type="url"
                required
                placeholder="https://exemplo.com/precos"
                class="mt-1.5 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:placeholder:text-zinc-500 dark:focus:border-zinc-400"
                :class="{ 'border-rose-500 dark:border-rose-500': firstError('url') }"
              >
              <p v-if="firstError('url')" class="mt-1 text-xs text-rose-600 dark:text-rose-400">
                {{ firstError('url') }}
              </p>
            </div>

            <div>
              <label for="monitor-selector" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                Seletor CSS <span class="font-normal text-zinc-400">(opcional)</span>
              </label>
              <input
                id="monitor-selector"
                v-model="form.css_selector"
                type="text"
                placeholder="main .pricing-table"
                class="mt-1.5 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:placeholder:text-zinc-500 dark:focus:border-zinc-400"
                :class="{ 'border-rose-500 dark:border-rose-500': firstError('css_selector') }"
              >
              <p class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                Se vazio, o conteúdo inteiro de <code class="font-mono">body</code> será monitorado.
              </p>
              <p v-if="firstError('css_selector')" class="mt-1 text-xs text-rose-600 dark:text-rose-400">
                {{ firstError('css_selector') }}
              </p>
            </div>

            <div>
              <label for="monitor-interval" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                Intervalo de verificação
              </label>
              <select
                id="monitor-interval"
                v-model.number="form.interval_minutes"
                class="mt-1.5 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-900 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:focus:border-zinc-400"
                :class="{ 'border-rose-500 dark:border-rose-500': firstError('interval_minutes') }"
              >
                <option v-for="option in intervals" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
              <p v-if="firstError('interval_minutes')" class="mt-1 text-xs text-rose-600 dark:text-rose-400">
                {{ firstError('interval_minutes') }}
              </p>
            </div>

            <div>
              <label for="monitor-webhook" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                Webhook URL <span class="font-normal text-zinc-400">(opcional)</span>
              </label>
              <input
                id="monitor-webhook"
                v-model="form.webhook_url"
                type="url"
                placeholder="https://hooks.exemplo.com/kestrel"
                class="mt-1.5 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:placeholder:text-zinc-500 dark:focus:border-zinc-400"
                :class="{ 'border-rose-500 dark:border-rose-500': firstError('webhook_url') }"
              >
              <p class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                Recebe um POST JSON com o resumo do diff sempre que o conteúdo mudar.
              </p>
              <p v-if="firstError('webhook_url')" class="mt-1 text-xs text-rose-600 dark:text-rose-400">
                {{ firstError('webhook_url') }}
              </p>
            </div>
          </div>

          <div class="mt-6 flex items-center justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
            <button
              type="button"
              class="rounded-lg border border-zinc-200 bg-white px-3.5 py-2 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800"
              :disabled="submitting"
              @click="emit('close')"
            >
              Cancelar
            </button>
            <button
              type="submit"
              class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-medium text-white transition-colors hover:bg-zinc-800 disabled:opacity-50 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
              :disabled="submitting"
            >
              {{ submitting ? 'Salvando...' : (isEditing ? 'Salvar alterações' : 'Criar monitor') }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </Teleport>
</template>
