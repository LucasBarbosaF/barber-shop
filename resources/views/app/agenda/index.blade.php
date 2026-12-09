<x-app-layout title="Agendamentos" :assets="['resources/css/agenda.css', 'resources/js/agenda.js']">
    @php
        $today = now(config('app.timezone'))->startOfDay();
        $selectedBarber = request('barber_id');
        $selectedService = request('service_id');
        $selectedStatus = request('status');
        $searchTerm = trim((string) request('search', ''));
        $rangeLabel = $date === $endDate
            ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y')
            : \Illuminate\Support\Carbon::parse($date)->format('d/m/Y').' a '.\Illuminate\Support\Carbon::parse($endDate)->format('d/m/Y');
        $canManageSchedule = auth()->user()->can('schedule.manage');
        $modalHasErrors = collect(['barber_id', 'service_id', 'customer_name', 'customer_phone', 'date', 'time'])
            ->contains(fn (string $key): bool => $errors->has($key));
        $activeFilterCount = collect([$selectedBarber, $selectedService, $selectedStatus, $searchTerm !== '' ? $searchTerm : null])
            ->filter(fn ($value): bool => filled($value))
            ->count();
        $extraFiltersOpen = filled($selectedService) || filled($selectedStatus) || $searchTerm !== '';
        $periodLabel = match ($view) {
            'week' => 'Semana',
            'list' => 'Período',
            default => 'Dia',
        };
        $initials = function (string $name): string {
            $parts = preg_split('/\s+/', trim($name)) ?: [];

            return mb_strtoupper(collect($parts)->filter()->take(2)->map(fn (string $part): string => mb_substr($part, 0, 1))->implode(''));
        };
        $timezone = config('app.timezone');
    @endphp

    <div class="agenda-screen"
         data-agenda-calendar
         data-view="{{ $view }}"
         data-date="{{ $anchorDate }}"
         data-start="{{ $date }}"
         data-end="{{ $endDate }}"
         data-today="{{ $today->toDateString() }}"
         data-tenant="{{ $tenant->id }}"
         data-selected-barber="{{ $selectedBarber }}"
         data-store-url="{{ route('app.agenda.appointments.store') }}"
         data-availability-url="{{ route('app.agenda.availability') }}"
         data-can-manage="{{ $canManageSchedule ? '1' : '0' }}">

        <header class="agenda-topbar">
            <div class="agenda-topbar-title">
                <span class="agenda-eyebrow"><i class="fas fa-calendar-check" aria-hidden="true"></i> Operação</span>
                <h1>Agendamentos</h1>
                <p>{{ $title }}</p>
            </div>

            <div class="agenda-topbar-controls">
                <nav class="agenda-date-nav" aria-label="Navegação de datas">
                    <a href="{{ $nav['prev'] }}" class="agenda-icon-btn" aria-label="Período anterior">
                        <i class="fas fa-chevron-left" aria-hidden="true"></i>
                    </a>
                    <a href="{{ $nav['today'] }}" class="agenda-today-btn @if ($anchorDate === $today->toDateString()) is-active @endif">Hoje</a>
                    <a href="{{ $nav['next'] }}" class="agenda-icon-btn" aria-label="Próximo período">
                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                    </a>
                </nav>

                @if ($view === 'list')
                    <form method="GET" action="{{ route('app.agenda.index') }}" class="agenda-date-picker">
                        <input type="hidden" name="view" value="list">
                        @if ($selectedStatus)
                            <input type="hidden" name="status" value="{{ $selectedStatus }}">
                        @endif
                        @if ($selectedService)
                            <input type="hidden" name="service_id" value="{{ $selectedService }}">
                        @endif
                        @if ($selectedBarber)
                            <input type="hidden" name="barber_id" value="{{ $selectedBarber }}">
                        @endif
                        @if ($searchTerm !== '')
                            <input type="hidden" name="search" value="{{ $searchTerm }}">
                        @endif
                        <input type="date" name="start_date" value="{{ $date }}" aria-label="Data inicial">
                        <input type="date" name="end_date" value="{{ $endDate }}" aria-label="Data final">
                        <button type="submit" class="agenda-icon-btn" aria-label="Aplicar período">
                            <i class="fas fa-check" aria-hidden="true"></i>
                        </button>
                    </form>
                @else
                    <form method="GET" action="{{ route('app.agenda.index') }}" class="agenda-date-picker" data-agenda-date-form>
                        <input type="hidden" name="view" value="{{ $view }}">
                        @if ($selectedStatus)
                            <input type="hidden" name="status" value="{{ $selectedStatus }}">
                        @endif
                        @if ($selectedService)
                            <input type="hidden" name="service_id" value="{{ $selectedService }}">
                        @endif
                        @if ($selectedBarber)
                            <input type="hidden" name="barber_id" value="{{ $selectedBarber }}">
                        @endif
                        @if ($searchTerm !== '')
                            <input type="hidden" name="search" value="{{ $searchTerm }}">
                        @endif
                        <input type="date" name="date" value="{{ $anchorDate }}" aria-label="Escolher data" data-agenda-date-input>
                    </form>
                @endif

                <div class="agenda-segmented" role="group" aria-label="Visão">
                    @foreach (['day' => 'Dia', 'week' => 'Semana'] as $viewKey => $viewLabel)
                        <a href="{{ $nav['views'][$viewKey] }}"
                           class="agenda-segmented-btn @if ($view === $viewKey) is-active @endif"
                           @if ($view === $viewKey) aria-current="page" @endif>{{ $viewLabel }}</a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('app.agenda.index') }}" class="agenda-status-filter">
                    <input type="hidden" name="view" value="{{ $view }}">
                    @if ($view === 'list')
                        <input type="hidden" name="start_date" value="{{ $date }}">
                        <input type="hidden" name="end_date" value="{{ $endDate }}">
                    @else
                        <input type="hidden" name="date" value="{{ $anchorDate }}">
                    @endif
                    @if ($selectedBarber)
                        <input type="hidden" name="barber_id" value="{{ $selectedBarber }}">
                    @endif
                    @if ($selectedService)
                        <input type="hidden" name="service_id" value="{{ $selectedService }}">
                    @endif
                    @if ($searchTerm !== '')
                        <input type="hidden" name="search" value="{{ $searchTerm }}">
                    @endif
                    <label class="visually-hidden" for="agenda_status_filter">Filtrar por status</label>
                    <select id="agenda_status_filter" name="status" data-agenda-status-select>
                        <option value="">Todos os status</option>
                        @foreach ($statusOptions as $statusValue => $statusLabel)
                            <option value="{{ $statusValue }}" @selected($selectedStatus === $statusValue)>
                                {{ $statusLabel }}
                            </option>
                        @endforeach
                    </select>
                </form>

                @if ($canManageSchedule)
                    <div class="agenda-action-menu" data-agenda-action-menu>
                        <button type="button" class="agenda-primary-btn agenda-action-toggle" data-agenda-action-toggle aria-haspopup="true" aria-expanded="false">
                            <i class="fas fa-plus" aria-hidden="true"></i>
                            <span>Agendar</span>
                            <i class="fas fa-chevron-down agenda-action-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="agenda-action-list" data-agenda-action-list hidden>
                            <button type="button" class="agenda-action-item" data-agenda-new>
                                <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                                <span>Novo agendamento</span>
                            </button>
                            <a href="{{ route('booking.show', $tenant->slug) }}" class="agenda-action-item" target="_blank" rel="noopener">
                                <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                <span>Link Externo</span>
                            </a>
                        </div>
                    </div>
                @endif
            </div>
        </header>

        <details class="agenda-extra-filters mt-3" @if ($extraFiltersOpen) open @endif>
            <summary class="agenda-extra-filters-toggle">
                <span>
                    <i class="fas fa-sliders" aria-hidden="true"></i>
                    Mais filtros
                    @if ($activeFilterCount > 0)
                        <span class="agenda-filter-count">{{ $activeFilterCount }}</span>
                    @endif
                </span>
                <i class="fas fa-chevron-down" aria-hidden="true"></i>
            </summary>

            <form method="GET" action="{{ route('app.agenda.index') }}" class="agenda-extra-filters-form">
                <input type="hidden" name="view" value="{{ $view }}">
                @if ($view === 'list')
                    <input type="hidden" name="start_date" value="{{ $date }}">
                    <input type="hidden" name="end_date" value="{{ $endDate }}">
                @else
                    <input type="hidden" name="date" value="{{ $anchorDate }}">
                @endif
                @unless ($isBarber)
                    <div class="agenda-field">
                        <label for="agenda_barber_filter">Barbeiro</label>
                        <select id="agenda_barber_filter" name="barber_id">
                            <option value="">Todos os barbeiros</option>
                            @foreach ($filterBarbers as $filterBarber)
                                <option value="{{ $filterBarber->id }}" @selected((string) $selectedBarber === (string) $filterBarber->id)>
                                    {{ $filterBarber->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endunless

                <div class="agenda-field">
                    <label for="agenda_service_filter">Serviço</label>
                    <select id="agenda_service_filter" name="service_id">
                        <option value="">Todos os serviços</option>
                        @foreach ($services as $service)
                            <option value="{{ $service->id }}" @selected((string) $selectedService === (string) $service->id)>
                                {{ $service->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="agenda-field">
                    <label for="agenda_status_extra">Status</label>
                    <select id="agenda_status_extra" name="status">
                        <option value="">Todos os status</option>
                        @foreach ($statusOptions as $statusValue => $statusLabel)
                            <option value="{{ $statusValue }}" @selected($selectedStatus === $statusValue)>
                                {{ $statusLabel }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="agenda-field">
                    <label for="agenda_search_filter">Buscar cliente ou telefone</label>
                    <input id="agenda_search_filter" type="search" name="search" value="{{ $searchTerm }}"
                           placeholder="Nome ou celular">
                </div>

                <button type="submit" class="agenda-ghost-btn">
                    <i class="fas fa-filter" aria-hidden="true"></i>
                    Aplicar filtros
                </button>
            </form>
        </details>

        @if ($isBarber && $ownBarber === null)
            <div class="agenda-alert" role="status">
                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                Esta conta ainda não está vinculada a um cadastro de barbeiro. Peça ao administrador para vinculá-la
                em <a href="{{ route('app.barbers.index') }}">Cadastros &gt; Barbeiros</a>.
            </div>
        @endif

        <div class="agenda-list-head">
            <div>
                <span class="agenda-panel-kicker">{{ $periodLabel }}</span>
                <h2>{{ $title }}</h2>
            </div>
            <p class="agenda-list-summary">
                {{ $barbers->count() }} {{ $barbers->count() === 1 ? 'barbeiro' : 'barbeiros' }}
                <span class="agenda-meta-sep" aria-hidden="true">·</span>
                {{ $appointments->count() }} {{ $appointments->count() === 1 ? 'agendamento' : 'agendamentos' }}
            </p>
        </div>

        @php
            // Até 6 colunas: com poucos barbeiros eles ocupam a largura toda;
            // conforme o número cresce, as colunas dividem o espaço.
            $barberColumnCount = max(1, min($barbers->count(), 6));
        @endphp

        <div class="agenda-barber-lists"
             data-agenda-barber-lists
             style="--agenda-barber-cols: {{ $barberColumnCount }}">
            @forelse ($barbers as $barber)
                @php
                    $stats = $barberStats[$barber->id] ?? ['count' => 0, 'busy' => false];
                    $barberAppointments = $appointmentsByBarber->get($barber->id, collect());
                @endphp

                <section class="agenda-barber-section @if ($barberAppointments->isEmpty()) is-empty @endif"
                         aria-labelledby="agenda-barber-{{ $barber->id }}">
                    <header class="agenda-barber-head">
                        <span class="agenda-avatar" aria-hidden="true">{{ $initials($barber->name) }}</span>

                        <div class="agenda-barber-identity">
                            <h2 id="agenda-barber-{{ $barber->id }}">{{ $barber->name }}</h2>
                            <p>
                                <span class="agenda-dot {{ $stats['busy'] ? 'is-busy' : 'is-free' }}"></span>
                                {{ $stats['busy'] ? 'Em atendimento' : 'Disponível' }}
                                <span class="agenda-meta-sep" aria-hidden="true">·</span>
                                {{ $stats['count'] }} {{ $stats['count'] === 1 ? 'agendamento' : 'agendamentos' }}
                            </p>
                        </div>

                        @if ($canManageSchedule)
                            <button type="button" class="agenda-ghost-btn agenda-barber-new"
                                    data-agenda-new data-agenda-new-barber="{{ $barber->id }}">
                                <i class="fas fa-plus" aria-hidden="true"></i>
                                <span>Novo</span>
                            </button>
                        @endif
                    </header>

                    <div class="agenda-card-list @if ($barberAppointments->count() > 10) is-scrollable @endif"
                         data-agenda-card-list
                         data-agenda-card-count="{{ $barberAppointments->count() }}">
                        @forelse ($barberAppointments as $appointment)
                            @php
                                $startsAt = $appointment->starts_at->setTimezone($timezone);
                                $endsAt = $appointment->ends_at->setTimezone($timezone);
                            @endphp

                            <button type="button"
                                    class="agenda-card"
                                    data-event-id="appointment-{{ $appointment->id }}"
                                    data-status="{{ $appointment->status->value }}"
                                    aria-label="{{ $startsAt->format('H:i') }}–{{ $endsAt->format('H:i') }} — {{ $appointment->customer->name }} — {{ $appointment->status->label() }}">
                                <span class="agenda-card-top">
                                    <span class="agenda-card-time">
                                        <span class="agenda-card-start">{{ $startsAt->format('H:i') }}</span>
                                        <span class="agenda-card-end">até {{ $endsAt->format('H:i') }}</span>
                                    </span>

                                    <span class="agenda-status-pill" data-status="{{ $appointment->status->value }}">
                                        {{ $appointment->status->label() }}
                                    </span>
                                </span>

                                <span class="agenda-card-client">{{ $appointment->customer->name }}</span>

                                <span class="agenda-card-service">
                                    <i class="fas fa-scissors" aria-hidden="true"></i>
                                    {{ $appointment->service->name }}
                                </span>

                                <span class="agenda-card-meta">
                                    <span>
                                        <i class="fas fa-money-bill" aria-hidden="true"></i>
                                        R$ {{ number_format((float) $appointment->service->price, 2, ',', '.') }}
                                    </span>
                                    <span>
                                        <i class="fas fa-hourglass-half" aria-hidden="true"></i>
                                        {{ $appointment->service->duration_minutes }} min
                                    </span>
                                </span>

                                <span class="agenda-card-foot">
                                    <span class="agenda-card-phone">
                                        <i class="fas fa-phone" aria-hidden="true"></i>
                                        {{ $appointment->customer->phone }}
                                    </span>
                                    <span class="agenda-card-open">
                                        Ver detalhes
                                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                    </span>
                                </span>
                            </button>
                        @empty
                            <p class="agenda-barber-empty">
                                <i class="far fa-calendar" aria-hidden="true"></i>
                                Sem agendamentos no período.
                            </p>
                        @endforelse
                    </div>
                </section>
            @empty
                <div class="agenda-list-empty">
                    <i class="fas fa-user-tie" aria-hidden="true"></i>
                    <p>Nenhum barbeiro ativo cadastrado.</p>
                </div>
            @endforelse
        </div>

        <script type="application/json" data-agenda-events>@json($events, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
        <script type="application/json" data-agenda-services>@json($servicesPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
        <script type="application/json" data-agenda-barber-services>@json($barberServices, JSON_HEX_TAG)</script>

        <noscript>
            <div class="agenda-noscript">
                @include('app.agenda._list')
            </div>
        </noscript>

        {{-- Painel de detalhes do agendamento --}}
        <div class="agenda-backdrop" data-agenda-backdrop hidden></div>
        <aside class="agenda-drawer" data-agenda-drawer hidden aria-label="Detalhes do agendamento">
            <div class="agenda-drawer-head">
                <div>
                    <span class="agenda-drawer-kicker">Detalhes</span>
                    <h2 class="agenda-drawer-title" data-drawer-title>—</h2>
                </div>
                <button type="button" class="agenda-icon-btn" data-agenda-close aria-label="Fechar detalhes">
                    <i class="fas fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="agenda-drawer-body" data-drawer-body></div>
        </aside>

        {{-- Modal de criar/editar agendamento --}}
        <div class="agenda-modal" data-agenda-modal hidden @if ($modalHasErrors) data-open-modal="1" @endif>
            <div class="agenda-modal-backdrop" data-agenda-close-modal></div>
            <div class="agenda-modal-card" role="dialog" aria-modal="true" aria-labelledby="agenda_modal_title">
                <div class="agenda-modal-head">
                    <div>
                        <span class="agenda-drawer-kicker">Agenda</span>
                        <h2 id="agenda_modal_title" data-agenda-modal-title>Novo agendamento</h2>
                    </div>
                    <button type="button" class="agenda-icon-btn" data-agenda-close-modal aria-label="Fechar">
                        <i class="fas fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                @if ($modalHasErrors)
                    <div class="agenda-form-errors" role="alert">
                        <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                        <div>
                            <strong>Não foi possível salvar.</strong>
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                <form method="POST"
                      action="{{ old('appointment_id') ? route('app.agenda.appointments.update', old('appointment_id')) : route('app.agenda.appointments.store') }}"
                      class="agenda-form" data-agenda-form>
                    @csrf
                    <input type="hidden" name="appointment_id" value="{{ old('appointment_id') }}" data-agenda-appointment-id>
                    <input type="hidden" name="_method" value="PUT" data-agenda-method @disabled(! old('appointment_id'))>

                    <div class="agenda-form-grid">
                        <div class="agenda-field">
                            <label for="agenda_barber_id">Barbeiro</label>
                            <select id="agenda_barber_id" name="barber_id" data-agenda-form-barber required>
                                <option value="">Selecione o barbeiro</option>
                                @foreach ($barbers as $barber)
                                    <option value="{{ $barber->id }}" @selected((string) old('barber_id') === (string) $barber->id)>
                                        {{ $barber->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="agenda-field">
                            <label for="agenda_service_id">Serviço</label>
                            <select id="agenda_service_id" name="service_id" data-agenda-form-service required>
                                <option value="">Selecione o serviço</option>
                                @foreach ($services->where('is_active', true) as $service)
                                    <option value="{{ $service->id }}"
                                            data-duration="{{ $service->duration_minutes }}"
                                            data-price="{{ number_format((float) $service->price, 2, ',', '.') }}"
                                            @selected((string) old('service_id') === (string) $service->id)>
                                        {{ $service->name }} · {{ $service->duration_minutes }} min
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="agenda-field">
                            <label for="agenda_date">Data</label>
                            <input id="agenda_date" type="date" name="date" data-agenda-form-date
                                   value="{{ old('date', $anchorDate) }}" required>
                        </div>

                        <div class="agenda-field">
                            <label for="agenda_time">Horário</label>
                            <select id="agenda_time" name="time" data-agenda-form-time
                                    data-placeholder="Selecione um horário" required>
                                <option value="">Selecione barbeiro, serviço e data</option>
                                @if (old('time'))
                                    <option value="{{ old('time') }}" selected>{{ old('time') }}</option>
                                @endif
                            </select>
                            <p class="agenda-field-hint" data-agenda-form-time-hint>
                                Selecione barbeiro, serviço e data para ver os horários.
                            </p>
                        </div>

                        <div class="agenda-field agenda-field-wide">
                            <label for="agenda_customer_name">Cliente</label>
                            <input id="agenda_customer_name" type="text" name="customer_name" maxlength="150"
                                   autocomplete="off" placeholder="Nome do cliente"
                                   value="{{ old('customer_name') }}" data-agenda-form-name required>
                        </div>

                        <div class="agenda-field agenda-field-wide">
                            <label for="agenda_customer_phone">Celular com DDD</label>
                            <input id="agenda_customer_phone" type="tel" name="customer_phone" maxlength="15"
                                   inputmode="numeric" data-mask="phone" placeholder="(11) 99210-8613"
                                   value="{{ old('customer_phone') }}" data-agenda-form-phone required>
                        </div>
                    </div>

                    <div class="agenda-form-preview" data-agenda-form-preview>
                        <i class="fas fa-circle-info" aria-hidden="true"></i>
                        <span>Selecione barbeiro e serviço para ver o resumo do horário.</span>
                    </div>

                    <div class="agenda-form-actions">
                        <button type="button" class="agenda-ghost-btn" data-agenda-close-modal>Cancelar</button>
                        <button type="submit" class="agenda-primary-btn" data-agenda-form-submit>
                            <i class="fas fa-check" aria-hidden="true"></i>
                            <span>Salvar agendamento</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @can('schedule.manage')
            <details class="agenda-blocked"
                     @if ($errors->has('barber_id') || $errors->has('starts_at') || $errors->has('ends_at') || $errors->has('reason')) open @endif>
                <summary>
                    <span class="agenda-blocked-title">
                        <i class="fas fa-ban" aria-hidden="true"></i>
                        Gerenciar indisponibilidades
                    </span>
                    <span class="agenda-blocked-meta">
                        {{ $blockedPeriods->count() }} {{ $blockedPeriods->count() === 1 ? 'bloqueio no período' : 'bloqueios no período' }}
                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                    </span>
                </summary>

                <div class="agenda-blocked-body">
                    <form method="POST" action="{{ route('app.agenda.blocked-periods.store') }}" class="agenda-blocked-form">
                        @csrf
                        <div class="agenda-field">
                            <label for="blocked_barber_id">Barbeiro</label>
                            <select id="blocked_barber_id" name="barber_id" required>
                                <option value="">Selecione</option>
                                @foreach ($barbers as $barber)
                                    <option value="{{ $barber->id }}" @selected(old('barber_id') == $barber->id)>
                                        {{ $barber->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="agenda-field">
                            <label for="blocked_starts_at">Início</label>
                            <input id="blocked_starts_at" name="starts_at" type="datetime-local"
                                   value="{{ old('starts_at') }}" required>
                        </div>
                        <div class="agenda-field">
                            <label for="blocked_ends_at">Fim</label>
                            <input id="blocked_ends_at" name="ends_at" type="datetime-local"
                                   value="{{ old('ends_at') }}" required>
                        </div>
                        <div class="agenda-field">
                            <label for="blocked_reason">Motivo (opcional)</label>
                            <input id="blocked_reason" name="reason" type="text" maxlength="255"
                                   value="{{ old('reason') }}" placeholder="Pausa, folga, compromisso…">
                        </div>
                        <button type="submit" class="agenda-ghost-btn">
                            <i class="fas fa-plus" aria-hidden="true"></i> Bloquear período
                        </button>
                    </form>

                    @if ($blockedPeriods->isNotEmpty())
                        <ul class="agenda-blocked-list">
                            @foreach ($blockedPeriods as $period)
                                <li>
                                    <span class="agenda-blocked-time">
                                        {{ $period->starts_at->format('d/m H:i') }}–{{ $period->ends_at->format('H:i') }}
                                    </span>
                                    <span class="agenda-blocked-barber">{{ $period->barber->name }}</span>
                                    <span class="agenda-blocked-reason">{{ $period->reason ?: 'Sem motivo informado' }}</span>
                                    <form method="POST" action="{{ route('app.agenda.blocked-periods.destroy', $period) }}"
                                          onsubmit="return confirm('Remover esta indisponibilidade?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="agenda-icon-btn is-danger" type="submit" aria-label="Remover indisponibilidade">
                                            <i class="fas fa-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </details>
        @endcan
    </div>
</x-app-layout>
