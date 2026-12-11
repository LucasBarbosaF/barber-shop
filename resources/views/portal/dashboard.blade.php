@php
$timezone = config('app.timezone');
$statusClass = static fn (string $status): string => 'portal-status portal-status-'.str_replace('_', '-', $status);
$money = static fn ($value): string => 'R$ '.number_format((float) $value, 2, ',', '.');
$canCancel = static fn ($appointment): bool => in_array($appointment->status->value, ['pending', 'confirmed'], true)
&& $appointment->starts_at->greaterThan(now($timezone)->addHours($tenant->portalMinCancelHours()));
$canReschedule = static fn ($appointment): bool => in_array($appointment->status->value, ['pending', 'confirmed'], true)
&& $appointment->starts_at->greaterThan(now($timezone));
@endphp

<x-portal-layout title="Meus agendamentos" :authenticated="true">
    <section class="portal-welcome">
        <div>
            <span class="portal-eyebrow">ÁREA DO CLIENTE</span>
            <h1>Olá, {{ $customer->name }}</h1>
            <p>Este é o seu espaço para acompanhar os horários na {{ $tenant->name }}.</p>
        </div>

        <div class="portal-welcome-meta">
            <span><i class="fas fa-phone" aria-hidden="true"></i> {{ $customer->phone }}</span>
            <span><i class="fas fa-calendar-check" aria-hidden="true"></i> {{ $dashboard['upcoming_count'] }} agendamento(s) futuro(s)</span>
        </div>
    </section>
    @if ($recurrence['total'] > 0)
    <section class="portal-recurrence-teaser portal-card">
        <div class="portal-recurrence-teaser-main">
            <span class="portal-card-icon" aria-hidden="true"><i class="fas fa-repeat"></i></span>
            <div>
                <h2>Clube de recorrência</h2>
                <p>
                    @if ($recurrence['total'] > 0)
                    Você tem {{ $recurrence['active'] }} plano(s) ativo(s)
                    @if ($recurrence['pending'] > 0)
                    e {{ $recurrence['pending'] }} aguardando pagamento
                    @endif.
                    @endif
                </p>
            </div>
        </div>
        @endif
        <!-- <a href="{{ route('portal.recurrence.index', $tenant->slug) }}" class="portal-btn portal-btn-secondary">
            <i class="fas fa-arrow-right" aria-hidden="true"></i>
            {{ $recurrence['total'] === 0 ? 'Conhecer planos' : 'Ver recorrência' }}
        </a> -->
    </section>

    @if ($dashboard['next'] !== null)
    @php($next = $dashboard['next'])
    <section class="portal-next-card">
        <div class="portal-next-head">
            <span class="portal-next-label"><i class="fas fa-star" aria-hidden="true"></i> Próximo agendamento</span>
            <span class="{{ $statusClass($next->status->value) }}">{{ $next->status->label() }}</span>
        </div>

        <div class="portal-next-body">
            <div class="portal-next-date">
                <strong>{{ $next->starts_at->setTimezone($timezone)->format('d') }}</strong>
                <span>{{ $next->starts_at->setTimezone($timezone)->locale('pt_BR')->translatedFormat('M') }}</span>
            </div>
            <div class="portal-next-info">
                <h2>{{ $next->service->name }}</h2>
                <p>
                    <span><i class="fas fa-user" aria-hidden="true"></i> {{ $next->barber->name }}</span>
                    <span><i class="fas fa-clock" aria-hidden="true"></i>
                        {{ $next->starts_at->setTimezone($timezone)->format('H:i') }}
                        às {{ $next->ends_at->setTimezone($timezone)->format('H:i') }}
                    </span>
                </p>
            </div>
            <div class="portal-next-price">
                <span>Valor</span>
                <strong>{{ $money($next->service->price) }}</strong>
            </div>
        </div>

        <div class="portal-next-actions">
            <a href="{{ route('portal.appointments.create', ['tenant' => $tenant->slug, 'reagendar' => $next->getKey()]) }}"
                class="portal-btn portal-btn-secondary"
                data-portal-booking-open
                data-booking-url="{{ route('portal.appointments.create', ['tenant' => $tenant->slug, 'reagendar' => $next->getKey()]) }}">
                <i class="fas fa-clock-rotate-left" aria-hidden="true"></i> Reagendar
            </a>

            @if ($canCancel($next))
            <form method="POST" action="{{ route('portal.appointments.cancel', ['tenant' => $tenant->slug, 'appointment' => $next->getKey()]) }}"
                data-portal-cancel>
                @csrf
                <input type="hidden" name="reason" value="">
                <button type="submit" class="portal-btn portal-btn-danger">
                    <i class="fas fa-xmark" aria-hidden="true"></i> 
                </button>
            </form>
            @endif
        </div>
    </section>
    @else
    <section class="portal-empty portal-card">
        <span class="portal-card-icon" aria-hidden="true"><i class="fas fa-calendar-day"></i></span>
        <h2>Nenhum agendamento futuro</h2>
        <p>Que tal reservar seu próximo corte?</p>
        <a href="{{ route('portal.appointments.create', $tenant->slug) }}"
            class="portal-btn portal-btn-primary"
            data-portal-booking-open
            data-booking-url="{{ route('portal.appointments.create', $tenant->slug) }}">
            <i class="fas fa-plus" aria-hidden="true"></i> Novo agendamento
        </a>
    </section>
    @endif

    <section class="portal-section" aria-labelledby="portal-upcoming-title">
        <div class="portal-section-heading">
            <h2 id="portal-upcoming-title">Agendamentos futuros</h2>
            <span>{{ $dashboard['upcoming_count'] }}</span>
        </div>

        @if ($dashboard['upcoming']->isEmpty())
        <p class="portal-muted">Você não tem agendamentos futuros.</p>
        @else
        <div class="portal-list">
            @foreach ($dashboard['upcoming'] as $appointment)
            <article class="portal-appointment-card">
                <div class="portal-appointment-date">
                    <strong>{{ $appointment->starts_at->setTimezone($timezone)->format('d') }}</strong>
                    <span>{{ $appointment->starts_at->setTimezone($timezone)->locale('pt_BR')->translatedFormat('M') }}</span>
                    <small>{{ $appointment->starts_at->setTimezone($timezone)->format('H:i') }}</small>
                </div>

                <div class="portal-appointment-main">
                    <div class="portal-appointment-top">
                        <h3>{{ $appointment->service->name }}</h3>
                        <span class="{{ $statusClass($appointment->status->value) }}">{{ $appointment->status->label() }}</span>
                    </div>
                    <dl class="portal-appointment-details">
                        <div>
                            <dt>Profissional</dt>
                            <dd>{{ $appointment->barber->name }}</dd>
                        </div>
                        <div>
                            <dt>Horário</dt>
                            <dd>{{ $appointment->starts_at->setTimezone($timezone)->format('H:i') }}–{{ $appointment->ends_at->setTimezone($timezone)->format('H:i') }}</dd>
                        </div>
                        <div>
                            <dt>Data</dt>
                            <dd>{{ $appointment->starts_at->setTimezone($timezone)->format('d/m/Y') }}</dd>
                        </div>
                        <div>
                            <dt>Valor</dt>
                            <dd>{{ $money($appointment->service->price) }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="portal-appointment-actions">
                    @if ($canReschedule($appointment))
                    <a href="{{ route('portal.appointments.create', ['tenant' => $tenant->slug, 'reagendar' => $appointment->getKey()]) }}"
                        class="portal-btn portal-btn-secondary portal-btn-sm"
                        data-portal-booking-open
                        data-booking-url="{{ route('portal.appointments.create', ['tenant' => $tenant->slug, 'reagendar' => $appointment->getKey()]) }}">
                        Reagendar
                    </a>
                    @endif

                    @if ($canCancel($appointment))
                    <form method="POST" action="{{ route('portal.appointments.cancel', ['tenant' => $tenant->slug, 'appointment' => $appointment->getKey()]) }}"
                        data-portal-cancel>
                        @csrf
                        <input type="hidden" name="reason" value="">
                        <button type="submit" class="portal-btn portal-btn-danger portal-btn-sm">Cancelar</button>
                    </form>
                    @endif
                </div>
            </article>
            @endforeach
        </div>
        @endif
    </section>

    <section class="portal-section" aria-labelledby="portal-history-title">
        <div class="portal-section-heading">
            <h2 id="portal-history-title">Histórico</h2>
            <span>{{ $dashboard['history']->count() }}</span>
        </div>

        @if ($dashboard['history']->isEmpty())
        <p class="portal-muted">Seu histórico aparece aqui depois do primeiro atendimento.</p>
        @else
        <div class="portal-list">
            @foreach ($dashboard['history'] as $appointment)
            <article class="portal-appointment-card is-past">
                <div class="portal-appointment-date">
                    <strong>{{ $appointment->starts_at->setTimezone($timezone)->format('d') }}</strong>
                    <span>{{ $appointment->starts_at->setTimezone($timezone)->locale('pt_BR')->translatedFormat('M') }}</span>
                    <small>{{ $appointment->starts_at->setTimezone($timezone)->format('Y') }}</small>
                </div>

                <div class="portal-appointment-main">
                    <div class="portal-appointment-top">
                        <h3>{{ $appointment->service->name }}</h3>
                        <span class="{{ $statusClass($appointment->status->value) }}">{{ $appointment->status->label() }}</span>
                    </div>
                    <dl class="portal-appointment-details">
                        <div>
                            <dt>Profissional</dt>
                            <dd>{{ $appointment->barber->name }}</dd>
                        </div>
                        <div>
                            <dt>Data</dt>
                            <dd>{{ $appointment->starts_at->setTimezone($timezone)->format('d/m/Y') }}</dd>
                        </div>
                        <div>
                            <dt>Horário</dt>
                            <dd>{{ $appointment->starts_at->setTimezone($timezone)->format('H:i') }}</dd>
                        </div>
                        <div>
                            <dt>Valor</dt>
                            <dd>{{ $money($appointment->service->price) }}</dd>
                        </div>
                    </dl>
                </div>
            </article>
            @endforeach
        </div>
        @endif
    </section>
</x-portal-layout>