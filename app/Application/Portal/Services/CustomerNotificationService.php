<?php

namespace App\Application\Portal\Services;

use App\Application\WhatsApp\Support\WhatsAppPhone;
use App\Domain\Tenant\Models\Tenant;
use App\Infrastructure\WhatsApp\Jobs\SendWhatsAppMessage;
use App\Models\Appointment;
use App\Models\Customer;
use Illuminate\Support\Facades\Log;

/**
 * Mensagens do portal ao cliente.
 *
 * A regra de "avisar ou não" é da barbearia (`whatsapp_notifications`), mas a
 * configuração do canal é a mesma do bot (`tenants.whatsapp_settings`). Sem
 * canal, a mensagem não é enviada e o portal continua funcionando: notificação
 * é um extra, nunca pré-requisito de uma operação já confirmada no banco.
 */
final class CustomerNotificationService
{
    public function sendOtp(Tenant $tenant, string $phone, string $code): bool
    {
        return $this->send(
            $tenant,
            $phone,
            sprintf('%s: seu código de acesso é %s. Ele expira em 10 minutos.', $tenant->name, $code),
            requireChannel: true,
        );
    }

    public function sendBookingConfirmation(Tenant $tenant, Customer $customer, Appointment $appointment): bool
    {
        if (! $tenant->portalWhatsAppNotificationsEnabled()) {
            return false;
        }

        return $this->send(
            $tenant,
            $customer->phone,
            sprintf(
                'Olá, %s! Seu agendamento de %s com %s foi confirmado para %s às %s. Até logo!',
                $customer->name,
                $appointment->service->name,
                $appointment->barber->name,
                $appointment->starts_at->format('d/m/Y'),
                $appointment->starts_at->format('H:i'),
            ),
        );
    }

    public function sendBookingCanceled(Tenant $tenant, Customer $customer, Appointment $appointment): bool
    {
        if (! $tenant->portalWhatsAppNotificationsEnabled()) {
            return false;
        }

        return $this->send(
            $tenant,
            $customer->phone,
            sprintf(
                'Olá, %s. Seu agendamento de %s em %s às %s foi cancelado.',
                $customer->name,
                $appointment->service->name,
                $appointment->starts_at->format('d/m/Y'),
                $appointment->starts_at->format('H:i'),
            ),
        );
    }

    public function sendBookingRescheduled(
        Tenant $tenant,
        Customer $customer,
        Appointment $appointment,
        string $previousDate,
        string $previousTime,
    ): bool {
        if (! $tenant->portalWhatsAppNotificationsEnabled()) {
            return false;
        }

        return $this->send(
            $tenant,
            $customer->phone,
            sprintf(
                'Olá, %s. Seu agendamento de %s foi remarcado de %s às %s para %s às %s.',
                $customer->name,
                $appointment->service->name,
                $previousDate,
                $previousTime,
                $appointment->starts_at->format('d/m/Y'),
                $appointment->starts_at->format('H:i'),
            ),
        );
    }

    private function send(Tenant $tenant, string $phone, string $text, bool $requireChannel = false): bool
    {
        $settings = $tenant->whatsapp_settings ?? [];
        $phoneNumberId = (string) ($settings['phone_number_id'] ?? '');
        $accessToken = (string) ($settings['access_token'] ?? config('services.whatsapp.access_token') ?? '');
        $destination = WhatsAppPhone::international($phone);

        if ($phoneNumberId === '' || $accessToken === '' || $destination === null) {
            Log::info('portal.whatsapp_sem_canal', [
                'barbearia' => $tenant->slug,
                'destino' => $phone,
                'mensagem' => $requireChannel ? $text : null,
            ]);

            return false;
        }

        SendWhatsAppMessage::dispatch($destination, $text, $phoneNumberId, $accessToken);

        return true;
    }
}
