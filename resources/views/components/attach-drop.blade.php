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
@props([
    'attachableType',
    'attachableId',
    'attachments' => collect(),
    'storeRoute',
    'downloadRoute',
    'destroyRoute',
    'canUpload' => false,
    'canDelete' => false,
    'title' => 'Attachments',
])

@php
    $categories = \App\Models\Attachment::CATEGORIES;
@endphp

<x-card :title="$title" class="mt-6">
    @if ($canUpload)
        <form
            method="post"
            action="{{ $storeRoute }}"
            enctype="multipart/form-data"
            x-data="{
                dragging: false,
                fileName: '',
                fileSize: '',
                pickFile(files) {
                    if (!files || !files.length) return;
                    const f = files[0];
                    this.fileName = f.name;
                    this.fileSize = f.size >= 1048576
                        ? (f.size / 1048576).toFixed(1) + ' MB'
                        : (f.size >= 1024 ? (f.size / 1024).toFixed(1) + ' KB' : f.size + ' B');
                },
                onDrop(event) {
                    this.dragging = false;
                    const files = event.dataTransfer?.files;
                    if (!files || !files.length) return;
                    const dt = new DataTransfer();
                    dt.items.add(files[0]);
                    this.$refs.fileInput.files = dt.files;
                    this.pickFile(files);
                }
            }"
            class="mb-5 rounded-lg border border-dashed p-4 transition"
            :class="dragging ? 'border-brand-500 bg-brand-50/40 dark:bg-brand-950/20' : 'border-surface-line bg-surface-muted/30'"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop($event)"
        >
            @csrf
            <input type="hidden" name="attachable_type" value="{{ $attachableType }}">
            <input type="hidden" name="attachable_id" value="{{ $attachableId }}">

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <label class="flex cursor-pointer items-center gap-3 text-sm">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-surface-card text-brand-600 shadow-sm dark:text-brand-400">
                        <x-icon name="plus" :size="18" />
                    </span>
                    <span>
                        <span class="font-semibold text-surface-ink" x-text="fileName || 'Drop a file here or click to attach'"></span>
                        <span class="block text-xs text-surface-soft" x-text="fileSize ? ('Selected · ' + fileSize) : 'PDF, JPG, PNG, WebP, TXT, CSV, XLS/XLSX (max 10 MB)'"></span>
                    </span>
                    <input
                        x-ref="fileInput"
                        type="file"
                        name="file"
                        class="sr-only"
                        accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.xls,.xlsx"
                        required
                        @change="pickFile($event.target.files)"
                    >
                </label>

                <button type="submit" class="btn-secondary shrink-0">Upload attachment</button>
            </div>

            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="att-category-{{ $attachableId }}" class="field-label">Category</label>
                    <select id="att-category-{{ $attachableId }}" name="category" class="field">
                        <option value="">— Optional —</option>
                        @foreach ($categories as $key => $label)
                            <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="att-caption-{{ $attachableId }}" class="field-label">Caption / note</label>
                    <input id="att-caption-{{ $attachableId }}" type="text" name="caption" class="field"
                           value="{{ old('caption') }}" placeholder="e.g. Lab moisture report / warp defect photo">
                </div>
            </div>

            <x-input-error :messages="$errors->get('file')" class="mt-2" />
            <x-input-error :messages="$errors->get('category')" class="mt-1" />
        </form>
    @endif

    @if ($attachments->isEmpty())
        <p class="text-sm text-surface-soft">No files attached yet.</p>
    @else
        <ul class="divide-y divide-surface-line">
            @foreach ($attachments as $attachment)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route($downloadRoute, ['attachment' => $attachment, 'preview' => 1]) }}"
                               target="_blank"
                               rel="noopener"
                               class="truncate text-sm font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                {{ $attachment->original_name }}
                            </a>
                            @if ($attachment->category)
                                <span class="pill pill-neutral">{{ $categories[$attachment->category] ?? $attachment->category }}</span>
                            @endif
                        </div>
                        <p class="mt-0.5 text-xs text-surface-soft">
                            {{ $attachment->humanSize() }}
                            @if ($attachment->caption)
                                · {{ $attachment->caption }}
                            @endif
                            · {{ $attachment->uploader?->name ?? 'System' }}
                            · {{ $attachment->created_at?->format('d M Y H:i') }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <a href="{{ route($downloadRoute, $attachment) }}" class="btn-secondary py-1 text-xs">
                            Download
                        </a>

                        @if ($canDelete)
                            <form method="post" action="{{ route($destroyRoute, $attachment) }}"
                                  data-confirm="Detach {{ $attachment->original_name }}?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-secondary py-1 text-xs text-rose-600 dark:text-rose-400">
                                    Detach
                                </button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-card>
