@push('styles')
    @vite('resources/css/booking.css')
@endpush

@push('scripts')
    @vite('resources/js/booking.js')
@endpush

<x-portal-layout title="Assinar {{ $plan->name }}" :authenticated="true">
    <section class="portal-book-header">
        <a href="{{ route('portal.recurrence.index', $tenant->slug) }}" class="portal-back-link">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar para planos
        </a>
        <span class="portal-eyebrow">RECORRÊNCIA</span>
        <h1>Assinar {{ $plan->name }}</h1>
        <p>{{ $plan->sessions_per_month }} corte(s) por mês durante {{ $plan->duration_months }} meses.</p>
    </section>

    @if ($errors->any())
        <div class="portal-alert portal-alert-danger" role="alert" tabindex="-1" data-booking-errors>
            <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
            <div>
                <strong>Não foi possível assinar o plano.</strong>
                <ul class="mb-0 mt-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($barbers->isEmpty())
        <div class="portal-empty portal-card">
            <span class="portal-card-icon" aria-hidden="true"><i class="fas fa-calendar-xmark"></i></span>
            <h2>Assinatura indisponível no momento</h2>
            <p>Não há profissionais com expediente para este serviço. Entre em contato com a barbearia.</p>
        </div>
    @else
        <div class="booking-layout">
            <section class="booking-card">
                <form method="POST"
                      action="{{ route('portal.recurrence.plans.subscribe', ['tenant' => $tenant->slug, 'plan' => $plan->getKey()]) }}"
                      data-booking-form
                      data-booking-fixed-service="{{ $plan->service_id }}"
                      data-availability-url="{{ route('portal.availability', $tenant->slug) }}">
                    @csrf

                    <section class="booking-section" aria-labelledby="portal-recurrence-barber-heading">
                        <div class="booking-section-title">
                            <span class="booking-step-number">1</span>
                            <div>
                                <h3 id="portal-recurrence-barber-heading">Profissional preferencial</h3>
                                <p>Serviço do plano: {{ $plan->service?->name }}.</p>
                            </div>
                        </div>

                        <label for="barber_id" class="form-label">Profissional</label>
                        <select id="barber_id" name="barber_id"
                                class="form-select @error('barber_id') is-invalid @enderror"
                                data-booking-barber required>
                            <option value="">Selecione o profissional</option>
                            @foreach ($barbers as $barber)
                                <option value="{{ $barber->id }}"
                                    data-service-ids="{{ $plan->service_id }}"
                                    @selected((string) old('barber_id') === (string) $barber->id)>
                                    {{ $barber->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('barber_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </section>

                    <section class="booking-section" aria-labelledby="portal-recurrence-time-heading">
                        <div class="booking-section-title">
                            <span class="booking-step-number">2</span>
                            <div>
                                <h3 id="portal-recurrence-time-heading">Primeiro horário</h3>
                                <p>Os próximos cortes você agenda pela própria página do plano.</p>
                            </div>
                        </div>

                        <div class="booking-date-field">
                            <label for="appointment_date" class="form-label">Data do primeiro corte</label>
                            <input id="appointment_date" type="date" name="date"
                                   min="{{ now(config('app.timezone'))->toDateString() }}"
                                   value="{{ old('date') }}"
                                   class="form-control @error('date') is-invalid @enderror"
                                   data-booking-date required>
                            @error('date')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <fieldset class="booking-slots-field">
                            <legend class="form-label">Horários disponíveis</legend>
                            <p class="booking-slot-hint">Toque em um horário para selecioná-lo.</p>
                            <div data-booking-slots class="booking-slots" aria-live="polite" tabindex="-1">
                                <div class="booking-slot-placeholder">
                                    <i class="far fa-clock" aria-hidden="true"></i>
                                    <span>Escolha o profissional e a data para ver os horários.</span>
                                </div>
                            </div>
                            <input type="hidden" name="time" data-booking-time value="{{ old('time') }}">
                            @error('time')
                                <div class="text-danger small mt-2">{{ $message }}</div>
                            @enderror
                        </fieldset>
                    </section>

                    <section class="booking-section" aria-labelledby="portal-recurrence-customer-heading">
                        <div class="booking-section-title">
                            <span class="booking-step-number">3</span>
                            <div>
                                <h3 id="portal-recurrence-customer-heading">Seus dados</h3>
                                <p>O plano fica vinculado ao seu cadastro no portal.</p>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Nome</label>
                                <input type="text" class="form-control" value="{{ $customer->name }}" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Celular</label>
                                <input type="tel" class="form-control" value="{{ $customer->phone }}" readonly>
                            </div>
                        </div>
                    </section>

                    <button type="submit" class="btn btn-primary btn-lg w-100 booking-submit">
                        <i class="fas fa-rotate me-2" aria-hidden="true"></i>
                        Confirmar assinatura
                    </button>
                    <p class="booking-privacy-note">
                        <i class="fas fa-shield-halved" aria-hidden="true"></i>
                        O pagamento é feito diretamente na barbearia. Seu plano fica ativo após a confirmação.
                    </p>
                </form>
            </section>

            <aside class="booking-summary" aria-labelledby="portal-recurrence-summary-heading">
                <div class="booking-summary-top">
                    <span class="booking-summary-icon" aria-hidden="true">
                        <i class="fas fa-rotate"></i>
                    </span>
                    <div>
                        <h2 id="portal-recurrence-summary-heading">Resumo do plano</h2>
                        <p>{{ $plan->name }}</p>
                    </div>
                </div>
                <dl class="booking-summary-list">
                    <div>
                        <dt>Serviço</dt>
                        <dd>{{ $plan->service?->name }}</dd>
                    </div>
                    <div>
                        <dt>Vigência</dt>
                        <dd>{{ $plan->duration_months }} meses</dd>
                    </div>
                    <div>
                        <dt>Cortes</dt>
                        <dd>{{ $plan->sessions_per_month }} por mês ({{ $plan->total_sessions }} no total)</dd>
                    </div>
                    <div>
                        <dt>Primeiro horário</dt>
                        <dd data-summary-date>Não selecionado</dd>
                    </div>
                    <div>
                        <dt>Horário</dt>
                        <dd data-summary-time>Aguardando seleção</dd>
                    </div>
                </dl>
                <div class="booking-summary-price">
                    <span>Valor mensal</span>
                    <strong>
                        R$ {{ number_format((float) $plan->price, 2, ',', '.') }}
                        <span class="fs-6 fw-normal">/mês</span>
                    </strong>
                </div>
                <p class="booking-summary-note">
                    <i class="fas fa-circle-info" aria-hidden="true"></i>
                    Total de R$ {{ number_format((float) $plan->price * $plan->duration_months, 2, ',', '.') }}
                    em {{ $plan->duration_months }} meses, pago mês a mês na barbearia.
                </p>
            </aside>
        </div>
    @endif
</x-portal-layout>
