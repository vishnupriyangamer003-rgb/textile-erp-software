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
<x-app-layout title="Post stock adjustment">
    <x-page-header
        title="Post stock adjustment"
        subtitle="A hand-count correction: + what was found, − what is missing or damaged. Each correction is recorded in the stock history with a mandatory reason — balances are never edited directly."
    >
        <x-slot name="actions">
            <a href="{{ route('inventory.stock.index') }}" class="btn-secondary">Back to stock</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('inventory.adjustments.store') }}">
            @csrf
            <x-card title="Correction">
                <p class="mb-4 text-sm text-surface-soft">
                    A <x-help-tip term="Correction" /> posts a new stock row with your reason — past balances are never edited.
                </p>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="input-label" for="product_id">Product <span class="text-rose-500">*</span></label>
                        <select id="product_id" name="product_id" class="field" required>
                            <option value="">Choose a product…</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>
                                    {{ $product->code }} — {{ $product->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="input-label" for="godown_id">Godown <span class="text-rose-500">*</span></label>
                        <select id="godown_id" name="godown_id" class="field" required>
                            <option value="">Choose a godown…</option>
                            @foreach ($godowns as $godown)
                                <option value="{{ $godown->id }}" @selected((string) old('godown_id') === (string) $godown->id)>
                                    {{ $godown->code }} — {{ $godown->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="input-label" for="location_id">Location</label>
                        <select id="location_id" name="location_id" class="field">
                            <option value="">Godown level (no bin)</option>
                            @foreach ($godowns as $godown)
                                @foreach ($godown->locations as $location)
                                    <option value="{{ $location->id }}"
                                            data-godown="{{ $godown->id }}"
                                            @selected((string) old('location_id') === (string) $location->id)>
                                        {{ $godown->code }} · {{ $location->code }} — {{ $location->name }}
                                    </option>
                                @endforeach
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="input-label" for="quantity">Quantity change <span class="text-rose-500">*</span></label>
                        <input id="quantity" name="quantity" type="number" step="any" required
                               value="{{ old('quantity') }}" class="field" placeholder="-1.5">
                        <p class="mt-1 text-xs text-surface-soft">Signed delta: + found, − missing. May not be zero.</p>
                    </div>

                    <div>
                        <label class="input-label" for="reason">Reason <span class="text-rose-500">*</span></label>
                        <input id="reason" name="reason" required value="{{ old('reason') }}"
                               class="field" placeholder="Damaged piece found in roll">
                        <p class="mt-1 text-xs text-surface-soft">Stored with the correction in the stock history.</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="input-label" for="note">Note</label>
                        <input id="note" name="note" value="{{ old('note') }}" class="field" placeholder="Counted during monthly stock check">
                    </div>
                </div>

                <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
                    <button type="submit" class="btn-primary">Post correction</button>
                    <a href="{{ route('inventory.stock.index') }}" class="btn-ghost">Cancel</a>
                </div>
            </x-card>
        </form>
    </div>

    <script>
        // Hide bins that belong to a godown the operator has not picked.
        document.getElementById('godown_id')?.addEventListener('change', function () {
            const chosen = this.value;
            document.querySelectorAll('#location_id option[data-godown]').forEach(function (option) {
                option.hidden = chosen !== '' && option.dataset.godown !== chosen;
            });
            const selected = document.querySelector('#location_id option:checked');
            if (selected && selected.hidden) document.getElementById('location_id').value = '';
        });
    </script>
</x-app-layout>
