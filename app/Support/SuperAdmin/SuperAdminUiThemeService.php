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

use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XUiTheme;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Transactional writer for the Phase 29 per-company presentation bundle
 * (`x_ui_themes`): theme preset, density, light/dark default, branded
 * sign-in copy/images, locale and date/number formats.
 *
 * Follows the §6.1 control-plane pattern exactly: reason required, enum
 * whitelist, one `x_control_audits` row per change, resolver `forget()`
 * inside the same transaction. Uploaded brand images are stored on the
 * public disk under `branding/{companyId}/…` (server-generated names only)
 * after passing the image subset of the AttachmentService MIME/size
 * allowlist — a raw user-controlled URL is never accepted into the columns.
 */
class SuperAdminUiThemeService
{
    /** Branding images are display assets: image types only, ≤ 2 MB. */
    public const MAX_IMAGE_BYTES = 2097152;

    /** @var array<int, string> */
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly SuperAdminUiThemeResolver $resolver,
    ) {}

    /**
     * Create or update the company's theme row. Optional uploaded images
     * replace `login_logo_path` / `login_background_path`; explicit path
     * inputs are accepted only as stored relative paths (or '' to clear)
     * and are refused by `sanitizeAssetPath()` otherwise.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SuperAdminException
     */
    public function upsert(
        Company $company,
        array $data,
        User $actor,
        string $reason,
        ?string $ip = null,
        ?UploadedFile $logo = null,
        ?UploadedFile $background = null,
    ): XUiTheme {
        $reason = $this->requireReason($reason);
        $this->assertEnums($data);

        // Validate & stage files BEFORE the transaction so a refused upload
        // never leaves a half-written row; delete them again if the write fails.
        $staged = [];
        try {
            if ($logo !== null) {
                $staged['login_logo_path'] = $this->storeBrandImage((int) $company->id, $logo, 'Login logo');
            }
            if ($background !== null) {
                $staged['login_background_path'] = $this->storeBrandImage((int) $company->id, $background, 'Login background');
            }
        } catch (SuperAdminException $exception) {
            $this->deleteStaged($staged);

            throw $exception;
        }

        try {
            return DB::transaction(function () use ($company, $data, $staged, $actor, $reason, $ip): XUiTheme {
                $theme = XUiTheme::query()->firstOrNew(['company_id' => $company->id]);
                $keys = [
                    'theme_preset', 'design_style', 'color_mode', 'custom_primary_color', 'custom_accent_color',
                    'gradient_from', 'gradient_to', 'gradient_angle', 'density', 'default_theme',
                    'sidebar_collapsed_default', 'login_headline', 'login_subtext', 'login_background_path',
                    'login_logo_path', 'locale', 'date_format', 'number_format',
                ];
                $before = $theme->exists ? $theme->only($keys) : null;

                // Path precedence: a fresh upload wins; an explicit input key
                // (including '' = clear) wins over the stored value; otherwise
                // the existing path is kept — a theme update that does not
                // touch images must never wipe them.
                $logoPath = $theme->login_logo_path;
                if (array_key_exists('login_logo_path', $data)) {
                    $logoPath = $this->resolver->sanitizeAssetPath($data['login_logo_path'], (int) $company->id);
                }
                if (isset($staged['login_logo_path'])) {
                    $logoPath = $staged['login_logo_path'];
                }

                $backgroundPath = $theme->login_background_path;
                if (array_key_exists('login_background_path', $data)) {
                    $backgroundPath = $this->resolver->sanitizeAssetPath($data['login_background_path'], (int) $company->id);
                }
                if (isset($staged['login_background_path'])) {
                    $backgroundPath = $staged['login_background_path'];
                }

                // Replacing an uploaded image retires the previous blob so
                // orphaned files never accumulate on disk.
                foreach (['login_logo_path' => $logoPath, 'login_background_path' => $backgroundPath] as $column => $newPath) {
                    $old = $theme->getAttribute($column);
                    if ($newPath !== null && is_string($old) && $old !== '' && $old !== $newPath) {
                        $this->deleteStoredImage($old, (int) $company->id);
                    }
                }

                $theme->fill([
                    'theme_preset' => (string) ($data['theme_preset'] ?? $theme->theme_preset ?? 'default'),
                    'design_style' => (string) ($data['design_style'] ?? $theme->design_style ?? 'default'),
                    'color_mode' => (string) ($data['color_mode'] ?? $theme->color_mode ?? 'preset'),
                    'custom_primary_color' => $this->nullIfEmpty($data['custom_primary_color'] ?? $theme->custom_primary_color),
                    'custom_accent_color' => $this->nullIfEmpty($data['custom_accent_color'] ?? $theme->custom_accent_color),
                    'gradient_from' => $this->nullIfEmpty($data['gradient_from'] ?? $theme->gradient_from),
                    'gradient_to' => $this->nullIfEmpty($data['gradient_to'] ?? $theme->gradient_to),
                    'gradient_angle' => (string) ($data['gradient_angle'] ?? $theme->gradient_angle ?? '135deg'),
                    'density' => (string) ($data['density'] ?? $theme->density ?? 'comfortable'),
                    'default_theme' => (string) ($data['default_theme'] ?? $theme->default_theme ?? 'light'),
                    'sidebar_collapsed_default' => $this->toBool($data['sidebar_collapsed_default'] ?? null, $theme->sidebar_collapsed_default ?? false),
                    'login_headline' => $this->nullIfEmpty($data['login_headline'] ?? null),
                    'login_subtext' => $this->nullIfEmpty($data['login_subtext'] ?? null),
                    'login_background_path' => $backgroundPath,
                    'login_logo_path' => $logoPath,
                    'locale' => (string) ($data['locale'] ?? $theme->locale ?? 'en'),
                    'date_format' => (string) ($data['date_format'] ?? $theme->date_format ?? 'd M Y'),
                    'number_format' => (string) ($data['number_format'] ?? $theme->number_format ?? '1,234.56'),
                    'updated_by' => $actor->id,
                ]);
                $theme->save();

                $this->recordAudit($company->id, $actor->id, 'ui_theme', $before === null ? 'created' : 'updated', $before, $theme->only($keys), $reason, $ip);
                $this->resolver->forget($company->id);

                return $theme;
            });
        } catch (\Throwable $exception) {
            $this->deleteStaged($staged);

            throw $exception;
        }
    }

    /**
     * Enum + format whitelist. Anything outside the allowed set is a
     * Super-Admin exception (never a silent fallback), so the studio screen
     * can only ever persist values the renderer knows how to apply.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SuperAdminException
     */
    private function assertEnums(array $data): void
    {
        $checks = [
            'theme_preset' => XUiTheme::PRESETS,
            'design_style' => XUiTheme::DESIGN_STYLES,
            'color_mode' => XUiTheme::COLOR_MODES,
            'gradient_angle' => XUiTheme::GRADIENT_ANGLES,
            'density' => XUiTheme::DENSITIES,
            'default_theme' => XUiTheme::DEFAULT_THEMES,
            'locale' => XUiTheme::LOCALES,
            'date_format' => XUiTheme::DATE_FORMATS,
            'number_format' => XUiTheme::NUMBER_FORMATS,
        ];

        foreach ($checks as $key => $allowed) {
            if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                continue;
            }

            if (! in_array((string) $data[$key], $allowed, true)) {
                throw new SuperAdminException("Unsupported value [{$data[$key]}] for {$key}.");
            }
        }

        foreach (['custom_primary_color', 'custom_accent_color', 'gradient_from', 'gradient_to'] as $hexKey) {
            if (! array_key_exists($hexKey, $data) || $data[$hexKey] === null || trim((string) $data[$hexKey]) === '') {
                continue;
            }

            if (! preg_match('/^#[0-9a-fA-F]{6}$/', trim((string) $data[$hexKey]))) {
                throw new SuperAdminException("Color {$hexKey} must be a 6-digit hex code like #4f46e5.");
            }
        }
    }

    /**
     * Store one brand image under `branding/{companyId}/` on the public disk
     * with a server-generated UUID name (AttachmentService allowlist pattern).
     *
     * @throws SuperAdminException
     */
    private function storeBrandImage(int $companyId, UploadedFile $file, string $label): string
    {
        if (! $file->isValid()) {
            throw new SuperAdminException("The uploaded {$label} could not be read.");
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_IMAGE_BYTES) {
            throw new SuperAdminException("{$label} must be between 1 byte and 2 MB.");
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        if (! in_array($mime, self::IMAGE_MIMES, true)) {
            throw new SuperAdminException("{$label} must be a JPG, PNG or WebP image (got '{$mime}').");
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'png'));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new SuperAdminException("{$label} must use a .jpg, .png or .webp extension.");
        }

        $path = Storage::disk('public')->putFileAs(
            "branding/{$companyId}",
            $file,
            Str::uuid()->toString().'.'.$ext,
        );

        if ($path === false) {
            throw new SuperAdminException("Could not save the {$label} to storage.");
        }

        return $path;
    }

    /**
     * @param  array<string, string>  $staged
     */
    private function deleteStaged(array $staged): void
    {
        foreach ($staged as $path) {
            $this->deleteStoredImage($path, null);
        }
    }

    private function deleteStoredImage(string $path, ?int $companyId): void
    {
        try {
            // Re-validate before touching disk: only our own branding paths.
            if ($companyId !== null) {
                $this->resolver->sanitizeAssetPath($path, $companyId);
            } elseif (! preg_match('#^branding/\d+/[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp)$#', $path)) {
                return;
            }

            Storage::disk('public')->delete($path);
        } catch (SuperAdminException) {
            // Not a path we manage — leave it alone.
        }
    }

    private function toBool(mixed $value, bool $fallback): bool
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        return in_array($value, [true, 1, '1', 'on', 'true'], true);
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new SuperAdminException('A change reason is required for Super-Admin Studio updates.');
        }

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function recordAudit(
        int $companyId,
        int $actorId,
        string $area,
        string $action,
        ?array $before,
        array $after,
        string $reason,
        ?string $ip,
    ): void {
        XControlAudit::query()->create([
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'control_area' => $area,
            'action' => $action,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => $reason,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
