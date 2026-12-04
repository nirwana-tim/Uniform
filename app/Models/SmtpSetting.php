<?php

namespace App\Models;

use App\Services\CacheKeyRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class SmtpSetting extends Model
{
    protected $hidden = [
        'password',
        'api_key',
    ];

    protected $fillable = [
        'mailer',
        'scheme',
        'host',
        'port',
        'username',
        'password',
        'verify_peer',
        'api_key',
        'from_address',
        'from_name',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'is_active' => 'boolean',
            'verify_peer' => 'boolean',
        ];
    }

    // Password: encrypt on set, decrypt on get
    public function setPasswordAttribute(?string $value): void
    {
        $this->attributes['password'] = $value ? Crypt::encryptString($value) : null;
    }

    public function getPasswordAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    // API Key: encrypt on set, decrypt on get
    public function setApiKeyAttribute(?string $value): void
    {
        $this->attributes['api_key'] = $value ? Crypt::encryptString($value) : null;
    }

    public function getApiKeyAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Build a full config array including decrypted secrets for runtime mailer configuration.
     *
     * @return array<string, mixed>
     */
    public function toMailConfigArray(): array
    {
        return [
            'id' => $this->id,
            'mailer' => $this->mailer,
            'scheme' => $this->scheme,
            'host' => $this->host,
            'port' => $this->port,
            'username' => $this->username,
            'password' => $this->password,
            'verify_peer' => (bool) $this->verify_peer,
            'api_key' => $this->api_key,
            'from_address' => $this->from_address,
            'from_name' => $this->from_name,
            'is_active' => (bool) $this->is_active,
            'created_by' => $this->created_by,
        ];
    }

    /**
     * Retrieve active mailer config as a plain array (serializable_classes=false safe).
     *
     * @return array<string, mixed>|null
     */
    public static function getActiveConfigArray(): ?array
    {
        return cache()->remember(CacheKeyRegistry::SMTP_ACTIVE, 60, function (): ?array {
            $active = static::where('is_active', true)->first();

            return $active?->toMailConfigArray();
        });
    }

    public static function getActive(): ?self
    {
        $attrs = static::getActiveConfigArray();

        if (! is_array($attrs)) {
            return null;
        }

        $setting = new static;
        $setting->forceFill($attrs);
        $setting->exists = true;

        return $setting;
    }

    /**
     * Whether an active mailer configuration has been saved by the super admin.
     * Used to decide whether email features are available across the app.
     */
    public static function isActiveConfigured(): bool
    {
        return static::getActiveConfigArray() !== null;
    }

    public static function current(): ?self
    {
        return static::find(1);
    }

    /**
     * Persist the given attributes as the single active mailer config.
     */
    public static function write(array $attrs, ?int $createdBy = null): self
    {
        static::query()->update(['is_active' => false]);

        $s = static::find(1) ?? new static;
        $s->id = 1;
        $s->fill($attrs);
        $s->scheme = $s->scheme ?: 'tls';
        $s->is_active = true;
        $s->created_by = $createdBy ?? $s->created_by ?? auth()->id();
        $s->save();

        CacheKeyRegistry::forgetSmtpSetting();

        return $s;
    }
}
