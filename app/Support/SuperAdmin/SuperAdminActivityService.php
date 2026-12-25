<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Support\SuperAdmin;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Super-Admin activity diary (PLAN Phase 21.2).
 *
 * Merges the two immutable trails the app already keeps — `x_control_audits`
 * (platform decisions) and `audit_logs` (business changes) — into one
 * time-ordered, filterable feed that defaults to the last 3 months.
 *
 * Nothing here writes: both source tables are append-only evidence.
 */
class SuperAdminActivityService
{
    /** Default look-back window: three months. */
    public const DEFAULT_WINDOW_DAYS = 90;

    public const PER_PAGE = 50;

    /**
     * Filtered, time-windowed, paginated activity rows.
     *
     * @param  array<string, mixed>  $raw
     * @return array{filters: array<string, mixed>, rows: LengthAwarePaginator, actions: list<string>, areas: list<string>}
     */
    public function search(array $raw): array
    {
        $filters = $this->normalize($raw);

        return [
            'filters' => $filters,
            'rows' => $this->paginate($filters),
            'actions' => $this->availableValues($filters, 'action'),
            'areas' => $this->availableValues($filters, 'area'),
        ];
    }

    /**
     * Every matching row, newest first, for `?export=csv`.
     *
     * @param  array<string, mixed>  $raw
     * @return list<object>
     */
    public function export(array $raw): array
    {
        $filters = $this->normalize($raw);

        return $this->fetch($filters)
            ->map(fn (object $row): object => $this->present($row))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalize(array $raw): array
    {
        $from = filled($raw['date_from'] ?? null) ? (string) $raw['date_from'] : null;
        $to = filled($raw['date_to'] ?? null) ? (string) $raw['date_to'] : null;

        if ($from !== null && $to !== null && Carbon::parse($to)->lt(Carbon::parse($from))) {
            [$from, $to] = [$to, $from];
        }

        // Any date the operator did not pick falls back to the 3-month window.
        $fromAt = $from !== null ? Carbon::parse($from)->startOfDay() : now()->subDays(self::DEFAULT_WINDOW_DAYS);
        $toAt = $to !== null ? Carbon::parse($to)->endOfDay() : now();

        // Free text: trim, bound, and drop LIKE wildcards so the operator can
        // never turn one search into a table scan of everything.
        $q = Str::limit(preg_replace('/[%_]/u', '', (string) ($raw['q'] ?? '')) ?? '', 100, '');

        return [
            'q' => trim($q),
            'user_id' => $this->intOrNull($raw['user_id'] ?? null),
            'company_id' => $this->intOrNull($raw['company_id'] ?? null),
            'action' => filled($raw['action'] ?? null) ? trim((string) $raw['action']) : null,
            'area' => filled($raw['area'] ?? null) ? trim((string) $raw['area']) : null,
            'date_from' => $fromAt->toDateString(),
            'date_to' => $toAt->toDateString(),
            'from' => $fromAt,
            'to' => $toAt,
        ];
    }

    private function intOrNull(mixed $value): ?int
    {
        return filled($value) && is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function paginate(array $filters): LengthAwarePaginator
    {
        if ($this->tablesShareOneConnection()) {
            return $this->sqlPaginator($filters);
        }

        // SUPERADMIN_DB_CONNECTION points somewhere else: the two tables live
        // on different servers, so no single SQL statement can merge them.
        // Page in PHP instead — the 3-month window keeps the set small.
        $rows = $this->fetch($filters);
        $page = Paginator::resolveCurrentPage();
        $slice = $rows->forPage($page, self::PER_PAGE)->values();

        return new Paginator($slice->all(), $rows->count(), self::PER_PAGE, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * Both trails on one database: merge them in SQL so counts and pages are exact.
     *
     * @param  array<string, mixed>  $filters
     */
    private function sqlPaginator(array $filters): LengthAwarePaginator
    {
        $paginator = DB::connection(config('superadmin.connection'))
            ->query()
            ->fromSub($this->controlQuery($filters)->unionAll($this->auditQuery($filters)), 'activity')
            ->orderByDesc('occurred_at')
            ->orderByDesc('source')
            ->orderByDesc('row_id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return $paginator->setCollection(
            $paginator->getCollection()->map(fn (object $row): object => $this->present($row)),
        );
    }

    /**
     * Fetch every matching row (unioned when possible), newest first.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, object>
     */
    private function fetch(array $filters)
    {
        if ($this->tablesShareOneConnection()) {
            return DB::connection(config('superadmin.connection'))
                ->query()
                ->fromSub($this->controlQuery($filters)->unionAll($this->auditQuery($filters)), 'activity')
                ->orderByDesc('occurred_at')
                ->orderByDesc('source')
                ->orderByDesc('row_id')
                ->get();
        }

        $control = $this->controlQuery($filters)->get();
        $audit = $this->auditQuery($filters)->get();

        return $control->concat($audit)
            ->sortBy([
                ['occurred_at', 'desc'],
                ['source', 'desc'],
                ['row_id', 'desc'],
            ])
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function controlQuery(array $filters): Builder
    {
        $query = DB::connection(config('superadmin.connection'))
            ->table('x_control_audits')
            ->leftJoin('users', 'users.id', '=', 'x_control_audits.actor_id')
            ->leftJoin('companies', 'companies.id', '=', 'x_control_audits.company_id')
            ->select([
                'x_control_audits.id as row_id',
                DB::raw("'control' as source"),
                'x_control_audits.created_at as occurred_at',
                'x_control_audits.actor_id as user_id',
                'x_control_audits.company_id as company_id',
                'x_control_audits.action as action',
                'x_control_audits.control_area as area',
                'x_control_audits.reason as detail',
                'x_control_audits.before_state as before_state',
                'x_control_audits.after_state as after_state',
                DB::raw('NULL as changed'),
                'x_control_audits.ip_address as ip_address',
                'users.name as actor_name',
                'companies.name as company_name',
                DB::raw('NULL as auditable_id'),
                DB::raw('NULL as auditable_type'),
            ]);

        $this->applyWindowAndFilters($query, $filters, [
            'user' => 'x_control_audits.actor_id',
            'company' => 'x_control_audits.company_id',
            'action' => 'x_control_audits.action',
            'area' => 'x_control_audits.control_area',
            'at' => 'x_control_audits.created_at',
        ]);

        if ($filters['q'] !== '') {
            $like = '%'.$filters['q'].'%';
            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('x_control_audits.reason', 'like', $like)
                    ->orWhere('x_control_audits.action', 'like', $like)
                    ->orWhere('x_control_audits.control_area', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('companies.name', 'like', $like)
                    ->orWhere('x_control_audits.ip_address', 'like', $like);
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function auditQuery(array $filters): Builder
    {
        $query = DB::connection(config('database.default'))
            ->table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->leftJoin('companies', 'companies.id', '=', 'audit_logs.company_id')
            ->select([
                'audit_logs.id as row_id',
                DB::raw("'audit' as source"),
                'audit_logs.created_at as occurred_at',
                'audit_logs.user_id as user_id',
                'audit_logs.company_id as company_id',
                'audit_logs.action as action',
                'audit_logs.auditable_type as area',
                'audit_logs.url as detail',
                'audit_logs.before as before_state',
                'audit_logs.after as after_state',
                'audit_logs.changed as changed',
                'audit_logs.ip_address as ip_address',
                'users.name as actor_name',
                'companies.name as company_name',
                'audit_logs.auditable_id as auditable_id',
                'audit_logs.auditable_type as auditable_type',
            ]);

        $this->applyWindowAndFilters($query, $filters, [
            'user' => 'audit_logs.user_id',
            'company' => 'audit_logs.company_id',
            'action' => 'audit_logs.action',
            'area' => 'audit_logs.auditable_type',
            'at' => 'audit_logs.created_at',
        ]);

        if ($filters['q'] !== '') {
            $like = '%'.$filters['q'].'%';
            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('audit_logs.auditable_type', 'like', $like)
                    ->orWhere('audit_logs.action', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('companies.name', 'like', $like)
                    ->orWhere('audit_logs.url', 'like', $like);
            });
        }

        return $query;
    }

    /**
     * The shared 3-month window plus the composable user/company/action/area
     * filters, applied identically to both trails.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{user: string, company: string, action: string, area: string, at: string}  $columns
     */
    private function applyWindowAndFilters(Builder $query, array $filters, array $columns): void
    {
        $query->whereBetween($columns['at'], [$filters['from'], $filters['to']]);

        if ($filters['user_id'] !== null) {
            $query->where($columns['user'], $filters['user_id']);
        }

        if ($filters['company_id'] !== null) {
            $query->where($columns['company'], $filters['company_id']);
        }

        if ($filters['action'] !== null) {
            $query->where($columns['action'], $filters['action']);
        }

        if ($filters['area'] !== null) {
            $query->where($columns['area'], $filters['area']);
        }
    }

    /**
     * Distinct action/area values inside the active window, for the filter
     * dropdowns — only values that actually exist, never a raw guess, and
     * deliberately independent of the other filters so a chosen value can
     * always be changed again without clearing the form first.
     *
     * Built as their own queries: `pluck()` keeps an existing select list, and
     * these two need exactly one column each.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function availableValues(array $filters, string $which): array
    {
        $controlColumn = $which === 'action' ? 'action' : 'control_area';
        $auditColumn = $which === 'action' ? 'action' : 'auditable_type';

        $control = DB::connection(config('superadmin.connection'))
            ->table('x_control_audits')
            ->whereBetween('created_at', [$filters['from'], $filters['to']])
            ->distinct()
            ->pluck($controlColumn);

        $audit = DB::connection(config('database.default'))
            ->table('audit_logs')
            ->whereBetween('created_at', [$filters['from'], $filters['to']])
            ->distinct()
            ->pluck($auditColumn);

        return $control
            ->concat($audit)
            ->filter(fn ($value): bool => filled($value))
            ->map(fn ($value): string => (string) $value)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function tablesShareOneConnection(): bool
    {
        return DB::connection(config('superadmin.connection'))->getName()
            === DB::connection(config('database.default'))->getName();
    }

    /**
     * Add the plain-English summary a human can read at a glance.
     */
    private function present(object $row): object
    {
        $row->summary = $row->source === 'control'
            ? $this->controlSummary($row)
            : $this->auditSummary($row);

        return $row;
    }

    private function controlSummary(object $row): string
    {
        $before = json_decode((string) $row->before_state, true);
        $after = json_decode((string) $row->after_state, true);

        $before = is_array($before) ? $before : [];
        $after = is_array($after) ? $after : [];

        $changes = [];

        foreach ($after as $key => $value) {
            if (array_key_exists($key, $before) && $before[$key] === $value) {
                continue;
            }

            $changes[] = sprintf('%s: %s → %s', $key, $this->plain($before[$key] ?? null), $this->plain($value));
        }

        foreach ($before as $key => $value) {
            if (! array_key_exists($key, $after)) {
                $changes[] = sprintf('%s: %s → (removed)', $key, $this->plain($value));
            }
        }

        if ($changes === []) {
            $summary = $row->detail !== null && $row->detail !== ''
                ? (string) $row->detail
                : 'Recorded without field-level changes.';
        } else {
            $summary = implode('; ', array_slice($changes, 0, 5));

            if (count($changes) > 5) {
                $summary .= sprintf(' … (+%d more)', count($changes) - 5);
            }
        }

        if (filled($row->detail) && $changes !== []) {
            $summary .= ' — reason: '.$row->detail;
        }

        return $summary;
    }

    private function auditSummary(object $row): string
    {
        $changed = json_decode((string) $row->changed, true);
        $keys = is_array($changed) ? $this->changedKeys($changed) : [];

        if ($keys === []) {
            $summary = sprintf('Recorded as %s without field-level detail.', $row->action);
        } else {
            $summary = 'Changed fields: '.implode(', ', array_slice($keys, 0, 8));

            if (count($keys) > 8) {
                $summary .= sprintf(' … (+%d more)', count($keys) - 8);
            }
        }

        // The screen the change came from is part of the story (and searchable).
        return filled($row->detail) ? $summary.' — at '.$row->detail : $summary;
    }

    /**
     * `changed` is stored as a list of key names, but tolerate a map too.
     *
     * @param  array<mixed>  $changed
     * @return list<string>
     */
    private function changedKeys(array $changed): array
    {
        $keys = array_is_list($changed) ? $changed : array_keys($changed);

        return array_values(array_map('strval', $keys));
    }

    private function plain(mixed $value): string
    {
        if ($value === null) {
            return '(none)';
        }

        if (is_bool($value)) {
            return $value ? 'on' : 'off';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if (is_array($value)) {
            return Str::limit((string) json_encode($value), 60, '…');
        }

        return '(not set)';
    }
}
