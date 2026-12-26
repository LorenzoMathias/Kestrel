<template>
  <div class="relative min-h-screen bg-zinc-50 text-zinc-900 dark:bg-[#0e1015] dark:text-zinc-100">
    <div
      class="pointer-events-none fixed inset-x-0 top-0 h-72 bg-gradient-to-b from-emerald-500/[0.04] to-transparent dark:from-emerald-500/[0.06]"
      aria-hidden="true"
    />

    <header class="sticky top-0 z-30 border-b border-zinc-200/80 bg-white/85 backdrop-blur-md dark:border-zinc-800/80 dark:bg-[#12141b]/85">
      <div class="mx-auto flex h-16 max-w-5xl items-center justify-between px-4 sm:px-6">
        <NuxtLink
          to="/"
          class="group inline-flex items-center gap-3 focus:outline-none"
        >
          <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-sm shadow-emerald-600/25 ring-1 ring-emerald-400/30 transition-transform duration-150 group-hover:scale-[1.03]">
            <!-- Geometric stylized kestrel falcon / watchful eye mark -->
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path
                d="M3.2 12.2C5.4 7.7 8.9 5.5 13 5.5c3.2 0 5.9 1.5 7.8 4.4l-2.3 1.4c-.7 2.8-2.9 5.2-6.5 6.2-3.4.9-6.6-.4-8.8-5.3Z"
                fill="currentColor"
                fill-opacity="0.18"
              />
              <path
                d="M2.75 12c2.1-4.1 5.65-6.5 9.75-6.5 3.35 0 6.2 1.6 8.75 4.75l-2.85 1.15c-1.15 3.1-3.9 5.35-7.6 5.6-3.15.2-5.9-1.25-8.05-5Z"
                stroke="currentColor"
                stroke-width="1.75"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
              <circle cx="11.75" cy="11.25" r="2.25" fill="currentColor" />
            </svg>
          </span>
          <span class="flex flex-col">
            <span class="text-base font-semibold leading-none tracking-tight text-zinc-900 dark:text-zinc-50">
              Kestrel
            </span>
            <span class="mt-0.5 text-[11px] font-medium leading-none text-zinc-500 dark:text-zinc-400">
              Monitor de páginas
            </span>
          </span>
        </NuxtLink>

        <ThemeToggle />
      </div>
    </header>

    <main class="relative mx-auto max-w-5xl px-4 py-8 sm:px-6">
      <slot />
    </main>
  </div>
</template>
