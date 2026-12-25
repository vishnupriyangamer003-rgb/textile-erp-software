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
<div class="space-y-6">
    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Per-Company Database Connection --}}
        <x-card title="Per-Company Database Connection (x_company_connections)">
            <div class="mb-4 space-y-2 text-sm">
                @if ($connection === null)
                    <span class="pill pill-neutral">Not configured — this company uses the default database</span>
                @elseif ($connection->is_active)
                    <span class="pill pill-success">Active — company data goes to <code>{{ $connection->database }}</code></span>
                @else
                    <span class="pill pill-warning">Saved but switched off — using the default database</span>
                @endif

                <p class="text-xs text-surface-soft">
                    Manual setup only: create the database yourself first (see <code>agent/RUNBOOK.md</code> §4),
                    enter its details below, save, then press <strong>Test connection</strong>. The software never
                    creates, changes or drops a database.
                </p>

                @if ($connection !== null && $connection->last_tested_at !== null)
                    <p class="text-xs text-surface-soft">
                        Last test {{ $connection->last_tested_at->format('Y-m-d H:i') }} ·
                        <span class="{{ $connection->last_test_status === \App\Models\SuperAdmin\XCompanyConnection::STATUS_OK ? 'text-emerald-600' : 'text-rose-600' }}">
                            {{ $connection->last_test_status }}
                        </span>
                    </p>
                    <p class="rounded-lg border border-surface-line p-2 text-xs text-surface-soft">{{ $connection->last_test_message }}</p>
                @endif
            </div>

            <form method="POST" action="{{ route('superadmin.connection.update', $company) }}" class="space-y-4">
                @csrf
                @if (!empty($studioTab))
                    <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="conn_driver">Database type</label>
                        <select id="conn_driver" name="driver" class="field">
                            <option value="mysql" @selected(old('driver', $connection?->driver ?? 'mysql') === 'mysql')>MySQL / MariaDB (XAMPP)</option>
                            <option value="mariadb" @selected(old('driver', $connection?->driver) === 'mariadb')>MariaDB (dedicated driver)</option>
                            <option value="sqlite" @selected(old('driver', $connection?->driver) === 'sqlite')>SQLite file</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="conn_port">Port</label>
                        <input id="conn_port" name="port" type="number" min="1" max="65535"
                               value="{{ old('port', $connection?->port ?? 3306) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_host">Host</label>
                        <input id="conn_host" name="host" type="text" maxlength="191" placeholder="127.0.0.1"
                               value="{{ old('host', $connection?->host ?? '127.0.0.1') }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_database">Database name (file path for SQLite)</label>
                        <input id="conn_database" name="database" type="text" maxlength="191" required
                               placeholder="textile_erp_alpha" value="{{ old('database', $connection?->database) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_username">Username</label>
                        <input id="conn_username" name="username" type="text" maxlength="64" placeholder="root"
                               value="{{ old('username', $connection?->username) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_password">Password</label>
                        <input id="conn_password" name="password" type="password" maxlength="500" autocomplete="new-password"
                               placeholder="{{ $connection !== null && $connection->getRawOriginal('password') !== null
                                   ? 'Leave blank to keep the saved password'
                                   : 'Database password' }}" class="field">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1"
                           @checked(old('is_active', $connection?->is_active ?? false)) class="rounded border-surface-line">
                    <span>Use this database for {{ $company->name }} (switch off to fall back to the default database)</span>
                </label>

                <p class="text-xs text-surface-soft">
                    Connection name: <code>{{ $connection?->connection_name ?? $connectionName }}</code> (assigned automatically).
                </p>

                <div>
                    <label class="label" for="conn_reason">Change reason (required)</label>
                    <input id="conn_reason" name="reason" type="text" required
                           placeholder="e.g. Company Alpha moved to its own database" class="field">
                </div>

                <button type="submit" class="btn-primary">Save connection</button>
            </form>

            <form method="POST" action="{{ route('superadmin.connection.test', $company) }}" class="mt-3">
                @csrf
                @if (!empty($studioTab))
                    <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                @endif
                <button type="submit" class="btn-secondary">Test connection</button>
                <span class="ml-2 text-xs text-surface-soft">
                    Read-only: runs <code>SELECT 1</code> and counts tables — it never creates, changes or drops anything.
                </span>
            </form>
        </x-card>

        {{-- Trash Retention & Permanent JSON Backups --}}
        <x-card title="Trash Retention & Permanent JSON Backups">
            <div class="space-y-6">
                <form method="POST" action="{{ route('superadmin.retention.update', $company) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    @if (!empty($studioTab))
                        <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                    @endif

                    <div>
                        <label class="label" for="trash_days">Trash retention duration (days)</label>
                        <input id="trash_days" name="trash_days" type="number" min="1" max="3650" required
                               value="{{ old('trash_days', $retentionDays) }}" class="field">
                        <p class="mt-1 text-xs text-surface-soft">
                            Soft-deleted records older than this window with an existing JSON backup are eligible for <code>trash:purge</code>. JSON backup files are kept permanently on disk.
                        </p>
                    </div>

                    <div>
                        <label class="label" for="retention_reason">Reason for change</label>
                        <input id="retention_reason" name="reason" type="text" required
                               placeholder="e.g. Extend retention window to 60 days per mill policy"
                               class="field">
                    </div>

                    <button type="submit" class="btn-primary">Save retention policy</button>
                </form>

                <div class="border-t border-surface-line pt-4">
                    <h3 class="mb-2 text-sm font-semibold text-surface-ink">Saved Permanent JSON Backups ({{ $trashBackups->count() }})</h3>
                    @if ($trashBackups->isEmpty())
                        <p class="text-sm text-surface-soft">No permanent trash backups saved yet for this company.</p>
                    @else
                        <div class="max-h-60 overflow-y-auto rounded-lg border border-surface-line">
                            <table class="erp-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>File</th>
                                        <th>Saved</th>
                                        <th class="text-right">Download</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($trashBackups as $backup)
                                        <tr>
                                            <td><span class="pill pill-info">{{ $backup['type_label'] }}</span></td>
                                            <td class="font-mono text-xs">{{ $backup['filename'] }}</td>
                                            <td class="text-xs text-surface-soft">{{ $backup['last_modified'] }}</td>
                                            <td class="text-right">
                                                <a href="{{ route('superadmin.backups.download', [$company, 'file' => $backup['relative']]) }}"
                                                   class="btn btn-sm btn-secondary">
                                                    JSON
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </x-card>
    </div>

    {{-- Immutable x_control_audits trail --}}
    <x-card title="Recent Super-Admin Control Audits">
        @if ($audits->isEmpty())
            <p class="text-sm text-surface-soft">No Super-Admin control changes recorded for this company yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table w-full text-left text-xs">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Area</th>
                            <th>Action</th>
                            <th>Actor</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($audits as $audit)
                            <tr>
                                <td class="whitespace-nowrap">{{ $audit->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td><span class="pill pill-info">{{ $audit->control_area }}</span></td>
                                <td>{{ $audit->action }}</td>
                                <td>{{ $audit->actor?->name ?? 'System' }}</td>
                                <td>{{ $audit->reason }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</div>
