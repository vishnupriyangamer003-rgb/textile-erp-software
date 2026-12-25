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

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Manually configured, per-company database target (PLAN Phase 20.1).
 *
 * A row only ever *describes* a database an operator created by hand — the
 * software never creates, alters or drops one. The password column holds
 * ciphertext because of the `encrypted` cast, so the stored bytes can never be
 * read back without the application key.
 */
class XCompanyConnection extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    public const DRIVER_MYSQL = 'mysql';

    public const DRIVER_MARIADB = 'mariadb';

    public const DRIVER_SQLITE = 'sqlite';

    /** @var list<string> */
    public const DRIVERS = [
        self::DRIVER_MYSQL,
        self::DRIVER_MARIADB,
        self::DRIVER_SQLITE,
    ];

    public const STATUS_NEVER_TESTED = 'never_tested';

    public const STATUS_OK = 'ok';

    public const STATUS_FAILED = 'failed';

    protected $table = 'x_company_connections';

    protected $fillable = [
        'company_id',
        'connection_name',
        'driver',
        'host',
        'port',
        'database',
        'username',
        'password',
        'is_active',
        'last_tested_at',
        'last_test_status',
        'last_test_message',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'port' => 'integer',
            'is_active' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The connection name this company's row is registered under. */
    public static function nameFor(int $companyId): string
    {
        return 'company_'.$companyId;
    }

    /**
     * Row state safe for an audit row or a blade view — the password is
     * replaced by a marker so plaintext can never reach either.
     *
     * @return array<string, mixed>
     */
    public function auditState(): array
    {
        return [
            'connection_name' => $this->connection_name,
            'driver' => $this->driver,
            'host' => $this->host,
            'port' => $this->port,
            'database' => $this->database,
            'username' => $this->username,
            'password' => $this->password === null ? null : '*** (stored encrypted)',
            'is_active' => $this->is_active,
        ];
    }
}
