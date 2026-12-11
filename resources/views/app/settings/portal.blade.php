<x-app-layout title="Portal do Cliente">
    <div class="mb-4">
        <h1 class="h3 mb-1">Portal do Cliente</h1>
        <p class="text-secondary mb-0">Defina como seus clientes acessam e usam a área de agendamentos pelo celular.</p>
    </div>
    @include('app.settings._navigation')

    <div class="row g-4">
        <div class="col-xl-8">
            <form method="POST" action="{{ route('app.settings.portal.update') }}" class="card">
                @csrf
                @method('PUT')
                <div class="card-header"><h2 class="h5 mb-0">Acesso e regras</h2></div>
                <div class="card-body">
                    <div class="form-check form-switch mb-3">
                        <input id="enabled" name="enabled" type="checkbox" value="1" class="form-check-input"
                               @checked(old('enabled', $settings['enabled']))>
                        <label for="enabled" class="form-check-label">
                            <strong>Portal ativo</strong>
                            <span class="d-block small text-secondary">Quando desligado, o endereço do portal responde como página não encontrada.</span>
                        </label>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input id="otp_enabled" name="otp_enabled" type="checkbox" value="1" class="form-check-input"
                               @checked(old('otp_enabled', $settings['otp_enabled']))>
                        <label for="otp_enabled" class="form-check-label">
                            <strong>Exigir código de verificação</strong>
                            <span class="d-block small text-secondary">Envia um código pelo WhatsApp antes de liberar o acesso. Requer o WhatsApp configurado.</span>
                        </label>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input id="allow_barber_choice" name="allow_barber_choice" type="checkbox" value="1" class="form-check-input"
                               @checked(old('allow_barber_choice', $settings['allow_barber_choice']))>
                        <label for="allow_barber_choice" class="form-check-label">
                            <strong>Permitir escolher o profissional</strong>
                            <span class="d-block small text-secondary">Se desligado, o cliente vê os horários e a barbearia define quem atende.</span>
                        </label>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input id="allow_new_customer_registration" name="allow_new_customer_registration" type="checkbox" value="1" class="form-check-input"
                               @checked(old('allow_new_customer_registration', $settings['allow_new_customer_registration']))>
                        <label for="allow_new_customer_registration" class="form-check-label">
                            <strong>Aceitar primeiro agendamento pelo portal</strong>
                            <span class="d-block small text-secondary">Mostra o convite para quem ainda não tem cadastro fazer a primeira reserva.</span>
                        </label>
                    </div>

                    <div class="form-check form-switch mb-4">
                        <input id="whatsapp_notifications" name="whatsapp_notifications" type="checkbox" value="1" class="form-check-input"
                               @checked(old('whatsapp_notifications', $settings['whatsapp_notifications']))>
                        <label for="whatsapp_notifications" class="form-check-label">
                            <strong>Avisar o cliente pelo WhatsApp</strong>
                            <span class="d-block small text-secondary">Confirmações, cancelamentos e reagendamentos são enviados ao cliente.</span>
                        </label>
                    </div>

                    <hr class="my-4">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="min_advance_minutes" class="form-label">Antecedência mínima (minutos)</label>
                            <input id="min_advance_minutes" name="min_advance_minutes" type="number" min="0" max="10080"
                                   value="{{ old('min_advance_minutes', $settings['min_advance_minutes']) }}"
                                   class="form-control @error('min_advance_minutes') is-invalid @enderror" required>
                            <div class="form-text">Tempo mínimo entre agora e o início do agendamento. 1440 = 1 dia.</div>
                            @error('min_advance_minutes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="min_cancel_hours" class="form-label">Prazo mínimo para cancelar (horas)</label>
                            <input id="min_cancel_hours" name="min_cancel_hours" type="number" min="0" max="168"
                                   value="{{ old('min_cancel_hours', $settings['min_cancel_hours']) }}"
                                   class="form-control @error('min_cancel_hours') is-invalid @enderror" required>
                            <div class="form-text">Depois desse prazo, o cancelamento pelo portal fica bloqueado.</div>
                            @error('min_cancel_hours')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="card-footer text-end">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-floppy-disk me-1" aria-hidden="true"></i>
                        Salvar configurações
                    </button>
                </div>
            </form>
        </div>

        <div class="col-xl-4">
            <section class="card h-100">
                <div class="card-header"><h2 class="h5 mb-0">Endereço do portal</h2></div>
                <div class="card-body">
                    <p class="small text-secondary">Compartilhe este endereço com seus clientes. Cada barbearia tem o seu.</p>
                    <div class="input-group mb-3">
                        <input type="text" class="form-control" value="{{ $portalUrl }}" readonly
                               onclick="this.select()" aria-label="Endereço do portal do cliente">
                        <a href="{{ $portalUrl }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>
                            <span class="visually-hidden">Abrir portal</span>
                        </a>
                    </div>
                    <p class="small text-secondary mb-0">Ao desligar o portal, este endereço deixa de abrir mesmo para clientes já cadastrados.</p>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
