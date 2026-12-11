<?php

namespace App\Domain\Tenant\Models;

use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Tenant\Enums\MembershipRole;
use App\Models\User;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Barbearia do sistema SaaS.
 *
 * Todo dado de negócio é escopado por tenant_id. O tenant é criado
 * exclusivamente pelo superadmin — não há registro público.
 *
 * @property string $name
 * @property string $slug
 * @property string|null $document
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $logo_path
 * @property array<int, string>|null $payment_methods
 * @property array<string, mixed>|null $whatsapp_settings
 * @property array<string, mixed>|null $portal_settings
 */
#[Fillable(['name', 'slug', 'document', 'email', 'phone', 'logo_path', 'payment_methods', 'whatsapp_settings', 'portal_settings', 'is_active', 'trial_ends_at'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * Configuração padrão do Portal do Cliente.
     *
     * Os valores existem em código (e não só no banco) para que uma barbearia
     * criada antes deste recurso funcione sem precisar de seeder. O que estiver
     * salvo em `portal_settings` sobrescreve chave por chave.
     *
     * `otp_enabled` nasce desligado: a troca por código depende de um canal de
     * WhatsApp/SMS configurado e será habilitada por barbearia quando o envio
     * estiver disponível. Mesmo desligado, o login nunca confia apenas no
     * telefone digitado — a sessão só é criada para um cliente que existe no
     * tenant resolvido e passa pelas travas de rate limit.
     *
     * @var array<string, bool|int>
     */
    public const PORTAL_DEFAULTS = [
        'enabled' => true,
        'otp_enabled' => false,
        'min_advance_minutes' => 60,
        'min_cancel_hours' => 4,
        'allow_barber_choice' => true,
        'whatsapp_notifications' => false,
        'allow_new_customer_registration' => true,
    ];

    /**
     * Os modelos de domínio não ficam em App\Models, então o Laravel não
     * consegue adivinhar o nome da factory sozinho.
     */
    protected static function newFactory(): TenantFactory
    {
        return TenantFactory::new();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'trial_ends_at' => 'datetime',
            'payment_methods' => 'array',
            'whatsapp_settings' => 'array',
            'portal_settings' => 'array',
        ];
    }

    /**
     * Configuração efetiva do portal: padrões do código + o que a barbearia
     * salvou. Chaves desconhecidas são preservadas, mas nunca lidas pelo
     * portal.
     *
     * @return array<string, bool|int>
     */
    public function portalSettings(): array
    {
        $settings = is_array($this->portal_settings) ? $this->portal_settings : [];

        return array_merge(self::PORTAL_DEFAULTS, array_intersect_key($settings, self::PORTAL_DEFAULTS));
    }

    public function portalSetting(string $key, mixed $default = null): mixed
    {
        return $this->portalSettings()[$key] ?? $default;
    }

    public function portalEnabled(): bool
    {
        return (bool) $this->portalSetting('enabled', true);
    }

    public function portalOtpEnabled(): bool
    {
        return (bool) $this->portalSetting('otp_enabled', false);
    }

    public function portalMinAdvanceMinutes(): int
    {
        return max(0, (int) $this->portalSetting('min_advance_minutes', 60));
    }

    public function portalMinCancelHours(): int
    {
        return max(0, (int) $this->portalSetting('min_cancel_hours', 4));
    }

    public function portalAllowsBarberChoice(): bool
    {
        return (bool) $this->portalSetting('allow_barber_choice', true);
    }

    public function portalWhatsAppNotificationsEnabled(): bool
    {
        return (bool) $this->portalSetting('whatsapp_notifications', false);
    }

    public function portalAllowsNewCustomerRegistration(): bool
    {
        return (bool) $this->portalSetting('allow_new_customer_registration', true);
    }

    /**
     * @return array<int, string>
     */
    public function enabledPaymentMethodValues(): array
    {
        if ($this->payment_methods === null) {
            return array_map(
                static fn (PaymentMethod $method): string => $method->value,
                PaymentMethod::cases(),
            );
        }

        return array_values(array_filter(
            $this->payment_methods,
            static fn (mixed $method): bool => is_string($method) && PaymentMethod::tryFrom($method) !== null,
        ));
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships')
            ->withPivot(['role', 'is_active'])
            ->withTimestamps();
    }

    public function activeUsers(): BelongsToMany
    {
        return $this->users()->wherePivot('is_active', true);
    }

    public function admins(): BelongsToMany
    {
        return $this->activeUsers()->wherePivot('role', MembershipRole::Admin->value);
    }

    public function belongsToTenant(?string $tenantId): bool
    {
        return $tenantId !== null && (string) $this->getKey() === $tenantId;
    }

    /**
     * Gera um slug único a partir do nome informado.
     */
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'barbearia';
        $slug = $base;
        $suffix = 1;

        while (
            static::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
