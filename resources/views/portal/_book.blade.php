@php
    $isReschedule = $reschedule !== null;
    $isModal = $isModal ?? false;
    $isInline = $isInline ?? false;

    /*
     * Serviços e profissionais não têm foto no cadastro: o ícone é derivado
     * do nome do serviço e o avatar recebe as iniciais do profissional. Nada
     * de dado fictício — só apresentação.
     */
    $serviceIcon = static function (string $name): string {
        $name = mb_strtolower($name);

        return match (true) {
            str_contains($name, 'corte') && str_contains($name, 'barba') => 'fa-user-group',
            str_contains($name, 'barba') => 'fa-user',
            str_contains($name, 'corte'), str_contains($name, 'degrau'),
            str_contains($name, 'social') => 'fa-scissors',
            str_contains($name, 'sobrancelha'), str_contains($name, 'pezinho'),
            str_contains($name, 'massagem') => 'fa-wand-magic-sparkles',
            str_contains($name, 'luzes'), str_contains($name, 'colora'),
            str_contains($name, 'platin') => 'fa-palette',
            default => 'fa-cut',
        };
    };

    $initials = static function (string $name): string {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

        return mb_strtoupper(implode('', array_map(
            static fn (string $part): string => mb_substr($part, 0, 1),
            array_slice($letters, 0, 2),
        )));
    };
@endphp

<script type="application/json" data-portal-config>@json($portalData)</script>

@unless ($isModal)
    <section class="portal-book-header">
        @unless ($isInline)
            <a href="{{ route('portal.dashboard', $tenant->slug) }}" class="portal-back-link">
                <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar para meus agendamentos
            </a>
        @endunless
        <span class="portal-eyebrow">{{ $isReschedule ? 'REAGENDAMENTO' : 'NOVO AGENDAMENTO' }}</span>
        <h1>{{ $isReschedule ? 'Escolha o novo horário' : 'Reserve seu horário' }}</h1>
        <p>
            @if ($isReschedule)
                O serviço e o profissional atuais já vêm selecionados. Você pode trocar o profissional, a data e o horário.
            @else
                Serviço, profissional, data e horário — em quatro passos rápidos.
            @endif
        </p>
    </section>
@endunless

<div class="portal-book-grid">
    <section class="portal-card portal-book-card">
        <ol class="portal-progress" aria-label="Etapas do agendamento">
            <li class="is-complete" data-progress="identification">
                <span><i class="fas fa-check" aria-hidden="true"></i></span><em>Identificação</em>
            </li>
            <li class="is-current" data-progress="service">
                <span>2</span><em>Serviço</em>
            </li>
            <li data-progress="barber">
                <span>3</span><em>Profissional</em>
            </li>
            <li data-progress="date">
                <span>4</span><em>Data e hora</em>
            </li>
            <li data-progress="confirm">
                <span>5</span><em>Confirmar</em>
            </li>
        </ol>

        <div data-portal-steps>
            <section class="portal-book-step is-active" data-step="service" aria-labelledby="portal-service-heading">
                <div class="portal-step-heading">
                    <div>
                        <h2 id="portal-service-heading">Escolha o serviço</h2>
                        <p>Um serviço por agendamento. Toque no card para selecionar.</p>
                    </div>
                </div>

                <div class="portal-choice-grid" data-portal-services>
                    @foreach ($services as $service)
                        <button type="button" class="portal-choice portal-service-choice"
                                data-service-id="{{ $service->id }}"
                                @if ($isReschedule && (int) $reschedule->service_id === (int) $service->id) data-preselected="1" @endif
                                @if ($isReschedule) disabled @endif>
                            <span class="portal-choice-head">
                                <span class="portal-choice-icon" aria-hidden="true">
                                    <i class="fas {{ $serviceIcon($service->name) }}"></i>
                                </span>
                                <span class="portal-choice-check" aria-hidden="true">
                                    <i class="fas fa-check"></i>
                                </span>
                            </span>
                            <span class="portal-choice-title">{{ $service->name }}</span>
                            @if (filled($service->description))
                                <span class="portal-choice-text">{{ $service->description }}</span>
                            @endif
                            <span class="portal-choice-meta">
                                <span class="portal-pill">
                                    <i class="far fa-clock" aria-hidden="true"></i> {{ $service->duration_minutes }} min
                                </span>
                                <span class="portal-choice-price">
                                    R$ {{ number_format((float) $service->price, 2, ',', '.') }}
                                </span>
                            </span>
                        </button>
                    @endforeach
                </div>

                @if ($services->isEmpty())
                    <p class="portal-muted">Nenhum serviço disponível para agendamento no momento.</p>
                @endif

                <div class="portal-step-footer">
                    <button type="button" class="portal-step-back" data-step-back="identification">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar
                    </button>
                    <button type="button" class="portal-btn portal-btn-primary" data-portal-continue="service" disabled>
                        Continuar <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
            </section>

            <section class="portal-book-step" data-step="barber" aria-labelledby="portal-barber-heading">
                <div class="portal-step-heading">
                    <div>
                        <h2 id="portal-barber-heading">Escolha o profissional</h2>
                        <p>Você pode escolher alguém específico ou deixar a barbearia decidir.</p>
                    </div>
                </div>

                <div class="portal-choice-grid" data-portal-barbers>
                    @if ($tenant->portalAllowsBarberChoice())
                        <button type="button" class="portal-choice portal-barber-choice" data-barber-id="any">
                            <span class="portal-choice-head">
                                <span class="portal-choice-avatar" aria-hidden="true">
                                    <i class="fas fa-user-group"></i>
                                </span>
                                <span class="portal-choice-check" aria-hidden="true">
                                    <i class="fas fa-check"></i>
                                </span>
                            </span>
                            <span class="portal-choice-title">Qualquer profissional</span>
                            <span class="portal-choice-text">Mostramos os horários de todos os profissionais disponíveis.</span>
                        </button>
                    @endif

                    @foreach ($barbers as $barber)
                        <button type="button" class="portal-choice portal-barber-choice"
                                data-barber-id="{{ $barber->id }}"
                                data-service-ids="{{ $barber->services->pluck('id')->implode(',') }}"
                                @if ($isReschedule && (int) $reschedule->barber_id === (int) $barber->id) data-preselected="1" @endif>
                            <span class="portal-choice-head">
                                <span class="portal-choice-avatar" aria-hidden="true">{{ $initials($barber->name) }}</span>
                                <span class="portal-choice-check" aria-hidden="true">
                                    <i class="fas fa-check"></i>
                                </span>
                            </span>
                            <span class="portal-choice-title">{{ $barber->name }}</span>
                            @if (filled($barber->bio))
                                <span class="portal-choice-text">{{ $barber->bio }}</span>
                            @endif
                            @if ($barber->services->isNotEmpty())
                                <span class="portal-tags">
                                    @foreach ($barber->services as $barberService)
                                        <span class="portal-tag">{{ $barberService->name }}</span>
                                    @endforeach
                                </span>
                            @endif
                        </button>
                    @endforeach
                </div>

                @if ($barbers->isEmpty())
                    <p class="portal-muted">Nenhum profissional disponível para agendamento no momento.</p>
                @endif

                <div class="portal-step-footer">
                    <button type="button" class="portal-step-back" data-step-back="prev">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar
                    </button>
                    <button type="button" class="portal-btn portal-btn-primary" data-portal-continue="barber" disabled>
                        Continuar <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
            </section>

            <section class="portal-book-step" data-step="date" aria-labelledby="portal-date-heading">
                <div class="portal-step-heading">
                    <div>
                        <h2 id="portal-date-heading">Escolha a data e o horário</h2>
                        <p>Dias sem atendimento aparecem desabilitados. Horários ocupados não são exibidos.</p>
                    </div>
                </div>

                <div class="portal-date-time">
                    <div class="portal-calendar" data-portal-calendar></div>

                    <div class="portal-slots-panel">
                        <div class="portal-slots-heading">
                            <h3>Horários disponíveis</h3>
                            <span class="portal-pill" data-portal-selected-date hidden></span>
                        </div>
                        <div class="portal-slots" data-portal-slots>
                            <p class="portal-muted">Selecione uma data para ver os horários.</p>
                        </div>
                    </div>
                </div>

                <div class="portal-step-footer">
                    <button type="button" class="portal-step-back" data-step-back="prev">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar
                    </button>
                    <button type="button" class="portal-btn portal-btn-primary" data-portal-continue="date" disabled>
                        Continuar <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
            </section>

            <section class="portal-book-step" data-step="confirm" aria-labelledby="portal-confirm-heading">
                <div class="portal-step-heading">
                    <div>
                        <h2 id="portal-confirm-heading">Confirme seu agendamento</h2>
                        <p>Revise os dados antes de concluir.</p>
                    </div>
                </div>

                <dl class="portal-summary">
                    <div><dt>Cliente</dt><dd>{{ $customer->name }}</dd></div>
                    <div><dt>Serviço</dt><dd data-summary-service>—</dd></div>
                    <div><dt>Profissional</dt><dd data-summary-barber>—</dd></div>
                    <div><dt>Data</dt><dd data-summary-date>—</dd></div>
                    <div><dt>Horário</dt><dd data-summary-time>—</dd></div>
                    <div><dt>Duração</dt><dd data-summary-duration>—</dd></div>
                    <div class="portal-summary-total"><dt>Valor total</dt><dd data-summary-price>—</dd></div>
                </dl>

                @if ($isReschedule)
                    <p class="portal-note">
                        <i class="fas fa-clock-rotate-left" aria-hidden="true"></i>
                        O serviço atual é mantido; apenas data, horário e profissional podem mudar.
                    </p>
                @endif

                <div class="portal-feedback" data-portal-feedback role="status" aria-live="polite" hidden></div>

                <div class="portal-step-footer">
                    <button type="button" class="portal-step-back" data-step-back="prev">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar
                    </button>
                    <button type="button" class="portal-btn portal-btn-primary portal-btn-lg" data-portal-confirm>
                        <i class="fas fa-calendar-check" aria-hidden="true"></i>
                        {{ $isReschedule ? 'Confirmar reagendamento' : 'Confirmar agendamento' }}
                    </button>
                </div>
            </section>
        </div>

        <div class="portal-success" data-portal-success hidden>
            <span class="portal-success-icon" aria-hidden="true">
                <i class="fas fa-circle-check"></i>
            </span>
            <h2 data-success-title>Agendamento confirmado!</h2>
            <p class="portal-success-lead" data-success-lead>
                Pronto, seu horário está reservado. Você pode acompanhar tudo na sua área do cliente.
            </p>

            <dl class="portal-summary">
                <div><dt>Cliente</dt><dd>{{ $customer->name }}</dd></div>
                <div><dt>Serviço</dt><dd data-summary-service>—</dd></div>
                <div><dt>Profissional</dt><dd data-summary-barber>—</dd></div>
                <div><dt>Data</dt><dd data-summary-date>—</dd></div>
                <div><dt>Horário</dt><dd data-summary-time>—</dd></div>
                <div><dt>Duração</dt><dd data-summary-duration>—</dd></div>
                <div class="portal-summary-total"><dt>Valor total</dt><dd data-summary-price>—</dd></div>
            </dl>

            <div class="portal-success-actions">
                <a href="{{ route('portal.dashboard', $tenant->slug) }}"
                   class="portal-btn portal-btn-primary portal-btn-lg" data-success-dashboard>
                    <i class="fas fa-calendar-check" aria-hidden="true"></i> Ver meus agendamentos
                </a>
                <button type="button" class="portal-btn portal-btn-secondary portal-btn-lg" data-portal-book-again>
                    <i class="fas fa-plus" aria-hidden="true"></i> Agendar outro horário
                </button>
            </div>
        </div>
    </section>

    <!-- <aside class="portal-card portal-book-aside">
        <h2>Resumo</h2>
        <dl class="portal-summary is-compact">
            <div><dt>Cliente</dt><dd>{{ $customer->name }}</dd></div>
            <div><dt>Serviço</dt><dd data-summary-service>—</dd></div>
            <div><dt>Profissional</dt><dd data-summary-barber>—</dd></div>
            <div><dt>Data</dt><dd data-summary-date>—</dd></div>
            <div><dt>Horário</dt><dd data-summary-time>—</dd></div>
            <div><dt>Duração</dt><dd data-summary-duration>—</dd></div>
            <div class="portal-summary-total"><dt>Valor total</dt><dd data-summary-price>—</dd></div>
        </dl>
        <p class="portal-note">
            <i class="fas fa-shield-halved" aria-hidden="true"></i>
            Seus dados são usados apenas para organizar seu atendimento.
        </p>
    </aside> -->
</div>
