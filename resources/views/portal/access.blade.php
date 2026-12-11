{{--
    Funil público de agendamento — etapa 1 (identificação).

    Um único formulário com três passos (celular / cadastro / código). O
    `action` muda conforme a página para que, sem JavaScript, o POST caia
    direto no endpoint do passo aberto; com JavaScript o mesmo POST identifica
    o cliente e injeta as etapas 2 a 5 na mesma página (sem recarregar).
--}}
<x-portal-layout>
    <div class="portal-flow" data-portal-flow>
        <div data-portal-identify>
            <section class="portal-hero">
                <span class="portal-eyebrow">PORTAL DO CLIENTE</span>
                <h1>{{ $mode === 'register' ? 'Vamos ao seu primeiro agendamento' : 'Agende seu horário em poucos passos' }}</h1>
                <p>{{ $mode === 'register'
                    ? 'Informe seu nome e o celular da barbearia. Na sequência você escolhe serviço, profissional e horário.'
                    : 'Informe seu celular, escolha o serviço, o profissional e o horário. Sem senha e sem espera.' }}</p>
            </section>

            <div class="portal-identify-grid">
                <section class="portal-card portal-identify-card">
                    <ol class="portal-progress" aria-label="Etapas do agendamento">
                        <li class="is-current" data-flow-step="1">
                            <span>1</span><em>Identificação</em>
                        </li>
                        <li data-flow-step="2">
                            <span>2</span><em>Serviço</em>
                        </li>
                        <li data-flow-step="3">
                            <span>3</span><em>Profissional</em>
                        </li>
                        <li data-flow-step="4">
                            <span>4</span><em>Data e hora</em>
                        </li>
                        <li data-flow-step="5">
                            <span>5</span><em>Confirmar</em>
                        </li>
                    </ol>

                    <div class="portal-card-heading">
                        <span class="portal-card-icon" aria-hidden="true"><i class="fas fa-mobile-screen-button"></i></span>
                        <div>
                            <h2>{{ $mode === 'register' ? 'Crie seu cadastro' : 'Comece pelo seu celular' }}</h2>
                            <p>{{ $mode === 'register'
                                ? 'Informe seu nome e o celular da barbearia.'
                                : 'É o mesmo número que você usa para agendar.' }}</p>
                        </div>
                    </div>

                    <form data-portal-access
                          data-mode="{{ $mode }}"
                          data-request-url="{{ route('portal.auth.request', $tenant->slug) }}"
                          data-verify-url="{{ route('portal.auth.verify', $tenant->slug) }}"
                          data-register-url="{{ route('portal.auth.register', $tenant->slug) }}"
                          data-dashboard-url="{{ route('portal.dashboard', $tenant->slug) }}"
                          data-booking-url="{{ route('portal.appointments.create', $tenant->slug) }}"
                          action="{{ $mode === 'register'
                              ? route('portal.auth.register', $tenant->slug)
                              : route('portal.auth.request', $tenant->slug) }}"
                          method="POST"
                          novalidate>
                        @csrf

                        <div data-portal-phone-field>
                            <label for="portal_phone" class="form-label">Celular com DDD</label>
                            <input id="portal_phone" name="phone" type="tel" inputmode="numeric"
                                   autocomplete="tel" maxlength="15" data-mask="phone"
                                   value="{{ old('phone') }}"
                                   placeholder="(11) 99210-8613" class="portal-input" required>
                            <p class="portal-help">Localizamos seu cadastro ou criamos um na hora.</p>
                        </div>

                        <div data-portal-name-field @if ($mode !== 'register') hidden @endif>
                            <label for="portal_name" class="form-label">Seu nome</label>
                            <input id="portal_name" name="name" type="text" autocomplete="name"
                                   maxlength="150" value="{{ old('name') }}"
                                   placeholder="Como você quer ser chamado" class="portal-input">
                            <p class="portal-help">Só para identificar seus agendamentos na agenda.</p>
                        </div>

                        <div data-portal-login-step @if ($mode === 'register') hidden @endif>
                            <button type="submit" class="portal-btn portal-btn-primary portal-btn-block portal-btn-lg">
                                Continuar para agendar
                                <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </button>

                            <a href="{{ route('portal.dashboard', $tenant->slug) }}"
                               class="portal-btn portal-btn-link" data-portal-appointments>
                                Já tenho cadastro? Ver meus agendamentos
                            </a>
                        </div>

                        <div data-portal-register-step @if ($mode !== 'register') hidden @endif>
                            <button type="submit" class="portal-btn portal-btn-primary portal-btn-block portal-btn-lg">
                                <i class="fas fa-scissors" aria-hidden="true"></i>
                                Criar cadastro e agendar
                            </button>

                            <a href="{{ route('portal.show', $tenant->slug) }}"
                               class="portal-btn portal-btn-link" data-portal-back-to-login>
                                Já tenho cadastro
                            </a>
                        </div>

                        <div data-portal-code-step hidden>
                            <div class="portal-otp-heading">
                                <i class="fas fa-shield-halved" aria-hidden="true"></i>
                                <div>
                                    <strong>Confirme o código recebido</strong>
                                    <p>Enviamos um código para o seu WhatsApp/SMS.</p>
                                </div>
                            </div>

                            <label for="portal_code" class="form-label">Código de verificação</label>
                            <input id="portal_code" name="code" type="text" inputmode="numeric"
                                   autocomplete="one-time-code" maxlength="6" placeholder="000000"
                                   class="portal-input portal-input-code">

                            <button type="submit" class="portal-btn portal-btn-primary portal-btn-block portal-btn-lg">
                                <i class="fas fa-arrow-right-to-bracket" aria-hidden="true"></i>
                                Confirmar e continuar
                            </button>

                            <button type="button" class="portal-btn portal-btn-link" data-portal-resend>
                                Reenviar código
                            </button>
                        </div>

                        <div class="portal-feedback" data-portal-feedback role="status" aria-live="polite" hidden></div>
                    </form>

                    <noscript>
                        <p class="portal-help">Sem JavaScript o código de verificação não pode ser digitado. Ative-o para continuar.</p>
                    </noscript>
                </section>

                <aside class="portal-card portal-how">
                    <div class="portal-card-heading">
                        <span class="portal-card-icon is-accent" aria-hidden="true"><i class="fas fa-list-check"></i></span>
                        <div>
                            <h2>Como funciona</h2>
                            <p>Cinco passos rápidos, do celular à confirmação.</p>
                        </div>
                    </div>

                    <ol class="portal-how-list">
                        <li class="portal-how-item">
                            <span><strong>Informe seu celular</strong>Encontramos seu cadastro ou criamos um na hora.</span>
                        </li>
                        <li class="portal-how-item">
                            <span><strong>Escolha o serviço</strong>Preço e duração aparecem em cada card.</span>
                        </li>
                        <li class="portal-how-item">
                            <span><strong>Escolha o profissional</strong>Ou deixe a barbearia escolher por você.</span>
                        </li>
                        <li class="portal-how-item">
                            <span><strong>Data e horário</strong>Só aparecem os horários livres de verdade.</span>
                        </li>
                        <li class="portal-how-item">
                            <span><strong>Confirme</strong>Revise o resumo e pronto — sem senha.</span>
                        </li>
                    </ol>

                    <ul class="portal-benefits">
                        <li><i class="fas fa-circle-check" aria-hidden="true"></i> Veja data, valor e status</li>
                        <li><i class="fas fa-circle-check" aria-hidden="true"></i> Reagende em poucos toques</li>
                        <li><i class="fas fa-circle-check" aria-hidden="true"></i> Cancele dentro do prazo</li>
                    </ul>

                    @if ($allowRegistration)
                        {{--
                            Sem JavaScript o POST do celular devolve para esta
                            página com o aviso de "faça seu cadastro": este link
                            é a porta de entrada nesse caso (e, com JS, ele só
                            abre o passo de nome aqui mesmo).
                        --}}
                        <a href="{{ route('portal.register', $tenant->slug) }}"
                           class="portal-btn portal-btn-secondary portal-btn-block"
                           data-portal-open-register>
                            <i class="fas fa-scissors" aria-hidden="true"></i>
                            Primeiro agendamento? Criar cadastro
                        </a>
                    @else
                        <p class="portal-help">Novos cadastros pelo portal estão desativados. Fale com a barbearia para fazer seu primeiro agendamento.</p>
                    @endif
                </aside>
            </div>
        </div>

        <div data-portal-wizard hidden></div>
    </div>
</x-portal-layout>
