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
<x-app-layout title="Reserve stock">
    <x-page-header
        title="Reserve stock"
        subtitle="Promise quantity for a sales order without moving it. On-hand is unchanged; available (on-hand − reserved) drops by the same amount until the reservation is released or the stock is issued."
    >
        <x-slot name="actions">
            <a href="{{ route('inventory.reservations.index') }}" class="btn-secondary">Back to reservations</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('inventory.reservations.store') }}">
            @csrf
            <x-card title="Reservation">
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
                        <p class="mt-1 text-xs text-surface-soft">Only stock already at the chosen address can be reserved.</p>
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
                        <p class="mt-1 text-xs text-surface-soft">Reserve at the exact address holding the stock.</p>
                    </div>

                    <div>
                        <label class="input-label" for="quantity">Quantity <span class="text-rose-500">*</span></label>
                        <input id="quantity" name="quantity" type="number" step="any" min="0.000001" required
                               value="{{ old('quantity') }}" class="field" placeholder="12">
                        <p class="mt-1 text-xs text-surface-soft">Must fit inside what is on hand at that address.</p>
                    </div>

                    <div>
                        <label class="input-label" for="reference">Reference <span class="text-rose-500">*</span></label>
                        <input id="reference" name="reference" required value="{{ old('reference') }}"
                               class="field" maxlength="64" placeholder="SO-114">
                        <p class="mt-1 text-xs text-surface-soft">What this promise is for — stored on the ledger row.</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="input-label" for="note">Note</label>
                        <input id="note" name="note" value="{{ old('note') }}" class="field" placeholder="Held for the exporter's dispatch">
                    </div>
                </div>

                <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
                    <button type="submit" class="btn-primary">Reserve</button>
                    <a href="{{ route('inventory.reservations.index') }}" class="btn-ghost">Cancel</a>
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
