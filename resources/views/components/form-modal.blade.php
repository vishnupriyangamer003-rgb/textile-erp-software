{{--
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
--}}
{{-- Global form modal for quick create/edit access from any index or dashboard page. --}}
<div id="erp-form-modal"
     x-data
     x-show="$store.formModal.isOpen"
     x-cloak
     @keydown.escape.window="$store.formModal.close()"
     class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto px-4 py-6 sm:items-center sm:px-6"
     role="dialog"
     aria-modal="true"
     aria-labelledby="erp-form-modal-title">

    {{-- Backdrop --}}
    <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm"
         x-show="$store.formModal.isOpen"
         x-transition.opacity.duration.200ms
         @click="$store.formModal.close()"></div>

    {{-- Dialog panel --}}
    <div id="erp-form-modal-dialog"
         class="relative z-10 flex w-full flex-col overflow-hidden rounded-2xl border border-surface-line bg-surface-card text-surface-ink shadow-pop transition-all"
         :class="{
             'max-w-xl': $store.formModal.size === 'xl',
             'max-w-2xl': $store.formModal.size === '2xl',
             'max-w-3xl': $store.formModal.size === '3xl',
             'max-w-4xl': $store.formModal.size === '4xl',
             'max-w-5xl': $store.formModal.size === '5xl',
         }"
         x-show="$store.formModal.isOpen"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-3 sm:scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave-end="opacity-0 translate-y-3 sm:scale-95"
         @click.stop>

        {{-- Header --}}
        <div class="flex shrink-0 items-start justify-between gap-4 border-b border-surface-line bg-surface-card px-5 py-4 sm:px-6">
            <div class="min-w-0">
                <h2 id="erp-form-modal-title" class="truncate text-base font-bold text-surface-ink sm:text-lg"
                    x-text="$store.formModal.title"></h2>
                <p class="mt-0.5 text-xs text-surface-soft"
                   x-show="$store.formModal.subtitle"
                   x-text="$store.formModal.subtitle"></p>
            </div>

            <button type="button"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                    @click="$store.formModal.close()"
                    aria-label="Close modal">
                <x-icon name="close" :size="18" />
            </button>
        </div>

        {{-- Body --}}
        <div class="max-h-[82vh] overflow-y-auto p-5 sm:p-6">
            {{-- Loading state --}}
            <div class="flex items-center justify-center gap-3 py-14 text-sm text-surface-soft"
                 x-show="$store.formModal.loading">
                <img src="{{ asset('assets/gif/spinner.gif') }}" alt="" width="20" height="20" class="h-5 w-5" decoding="async">
                <span>Loading form…</span>
            </div>

            {{-- Validation / request error banner --}}
            <div class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300"
                 x-show="! $store.formModal.loading && $store.formModal.errorBanner"
                 x-cloak
                 role="alert">
                <p class="font-semibold" x-text="$store.formModal.errorBanner"></p>
                <ul class="mt-1.5 list-disc space-y-0.5 ps-5 text-xs"
                    x-show="$store.formModal.unmatchedErrors.length > 0">
                    <template x-for="(msg, idx) in $store.formModal.unmatchedErrors" :key="idx">
                        <li x-text="msg"></li>
                    </template>
                </ul>
            </div>

            {{-- Dynamic form content --}}
            <div id="erp-form-modal-body"
                 class="modal-form-body"
                 x-show="! $store.formModal.loading"
                 @submit="$store.formModal.handleSubmit($event)"></div>
        </div>
    </div>
</div>

