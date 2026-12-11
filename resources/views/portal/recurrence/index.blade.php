@php
    $statusClasses = [
        'active' => 'portal-status portal-status-confirmed',
        'pending_payment' => 'portal-status portal-status-pending',
        'canceled' => 'portal-status portal-status-canceled',
        'expired' => 'portal-status portal-status-canceled',
    ];
    $money = static fn ($value): string => 'R$ '.number_format((float) $value, 2, ',', '.');
@endphp

<x-portal-layout title="Recorrência" :authenticated="true">
    <section class="portal-book-header">
        <a href="{{ route('portal.dashboard', $tenant->slug) }}" class="portal-back-link">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar para meus agendamentos
        </a>
        <span class="portal-eyebrow">RECORRÊNCIA</span>
        <h1>Seus planos de corte</h1>
        <p>Assine um plano mensal, acompanhe suas cotas e agende os próximos cortes sem sair do portal.</p>
    </section>

    <section class="portal-section" aria-labelledby="portal-my-plans-title">
        <div class="portal-section-heading">
            <h2 id="portal-my-plans-title">Meus planos</h2>
            <span>{{ $subscriptions->count() }}</span>
        </div>

        @if ($subscriptions->isEmpty())
            <div class="portal-empty portal-card">
                <span class="portal-card-icon" aria-hidden="true"><i class="fas fa-repeat"></i></span>
                <h2>Você ainda não tem um plano</h2>
                <p>Escolha um plano abaixo para garantir seus cortes do mês com preço fixo.</p>
            </div>
        @else
            <div class="portal-subscription-grid">
                @foreach ($subscriptions as $subscription)
                    @php($usedInMonth = $quota->usedInMonth($subscription, $today))
                    @php($remainingInMonth = $quota->remainingInMonth($subscription, $today))
                    @php($remainingInTerm = $quota->remainingInTerm($subscription))
                    <article class="portal-card portal-subscription-card">
                        <div class="portal-subscription-head">
                            <div>
                                <h3>{{ $subscription->plan_name }}</h3>
                                <p>{{ $subscription->service?->name }}@if ($subscription->barber) · {{ $subscription->barber->name }}@endif</p>
                            </div>
                            <span class="{{ $statusClasses[$subscription->status->value] ?? 'portal-status' }}">
                                {{ $subscription->status->label() }}
                            </span>
                        </div>

                        <dl class="portal-subscription-stats">
                            <div>
                                <dt>{{ ucfirst($today->locale('pt_BR')->isoFormat('MMMM')) }}</dt>
                                <dd>{{ $usedInMonth }} de {{ $subscription->sessions_per_month }}</dd>
                                <small>{{ $remainingInMonth }} restante(s) neste mês</small>
                            </div>
                            <div>
                                <dt>No plano</dt>
                                <dd>{{ $remainingInTerm }} de {{ $subscription->total_sessions }}</dd>
                                <small>cortes restantes</small>
                            </div>
                            <div>
                                <dt>Mensalidade</dt>
                                <dd>{{ $money($subscription->price) }}</dd>
                                <small>até {{ $subscription->ends_at->format('d/m/Y') }}</small>
                            </div>
                        </dl>

                        <a href="{{ route('portal.recurrence.manage', ['tenant' => $tenant->slug, 'subscriptionPublicId' => $subscription->public_id]) }}"
                           class="portal-btn portal-btn-secondary portal-btn-block">
                            <i class="fas fa-sliders" aria-hidden="true"></i>
                            Gerenciar plano
                        </a>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    <section class="portal-section" aria-labelledby="portal-available-plans-title">
        <div class="portal-section-heading">
            <h2 id="portal-available-plans-title">Planos disponíveis</h2>
            <span>{{ $plans->count() }}</span>
        </div>

        @if ($plans->isEmpty())
            <p class="portal-muted">Esta barbearia ainda não oferece planos de recorrência.</p>
        @else
            <div class="portal-plan-grid">
                @foreach ($plans as $plan)
                    <article class="portal-card portal-plan-card">
                        <span class="portal-eyebrow">RECORRÊNCIA</span>
                        <h3>{{ $plan->name }}</h3>
                        @if (filled($plan->description))
                            <p class="portal-plan-description">{{ $plan->description }}</p>
                        @endif

                        <ul class="portal-plan-features">
                            <li><i class="fas fa-check" aria-hidden="true"></i> {{ $plan->sessions_per_month }} corte(s) por mês</li>
                            <li><i class="fas fa-check" aria-hidden="true"></i> {{ $plan->duration_months }} meses ({{ $plan->total_sessions }} cortes)</li>
                            <li><i class="fas fa-check" aria-hidden="true"></i> Até {{ $plan->max_sessions_per_week }} por semana</li>
                            <li><i class="fas fa-cut" aria-hidden="true"></i> {{ $plan->service?->name }}</li>
                        </ul>

                        <div class="portal-plan-price">
                            <strong>{{ $money($plan->price) }}<span>/mês</span></strong>
                            <small>Total {{ $money((float) $plan->price * $plan->duration_months) }}</small>
                        </div>

                        <a href="{{ route('portal.recurrence.plans.show', ['tenant' => $tenant->slug, 'plan' => $plan->getKey()]) }}"
                           class="portal-btn portal-btn-primary portal-btn-block">
                            <i class="fas fa-plus" aria-hidden="true"></i>
                            Assinar plano
                        </a>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</x-portal-layout>
