/*
 * Portal do Cliente.
 *
 * Duas telas compartilham este bundle: o funil público (identificação →
 * agendamento em cinco etapas, tudo na mesma página) e o wizard do cliente
 * logado (página inteira ou dentro do modal). Tudo é progressive enhancement:
 * os formulários têm fallback de servidor onde faz sentido; a navegação em
 * etapas é orientada por dados do backend embutidos em JSON, nunca por ids
 * digitados no navegador.
 */

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const jsonHeaders = () => ({
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN': csrfToken,
});

const firstError = (payload) => {
    if (!payload || typeof payload !== 'object') {
        return null;
    }

    if (payload.errors && typeof payload.errors === 'object') {
        const key = Object.keys(payload.errors)[0];
        const value = payload.errors[key];
        return Array.isArray(value) ? value[0] : value;
    }

    return payload.message ?? null;
};

const maskPhone = (value) => {
    let digits = value.replace(/\D/g, '');
    if (digits.startsWith('55') && digits.length > 11) {
        digits = digits.slice(2);
    }
    digits = digits.slice(0, 11);

    if (digits.length <= 2) {
        return digits ? `(${digits}` : '';
    }

    const ddd = digits.slice(0, 2);
    const number = digits.slice(2);
    const splitAt = number.length > 8 ? 5 : 4;

    return number.length <= 4
        ? `(${ddd}) ${number}`
        : `(${ddd}) ${number.slice(0, splitAt)}-${number.slice(splitAt)}`;
};

const formatDay = (date) => {
    if (!date) {
        return '—';
    }

    return new Date(`${date}T12:00:00`).toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

/* -------------------------------------------------------------------------
 * Etapa 1 do funil: identificação (telefone + OTP opcional + registro)
 * ---------------------------------------------------------------------- */

const accessForm = document.querySelector('[data-portal-access]');

if (accessForm) {
    const nameField = accessForm.querySelector('[data-portal-name-field]');
    const loginStep = accessForm.querySelector('[data-portal-login-step]');
    const registerStep = accessForm.querySelector('[data-portal-register-step]');
    const codeStep = accessForm.querySelector('[data-portal-code-step]');
    const phoneInput = accessForm.querySelector('#portal_phone');
    const nameInput = accessForm.querySelector('#portal_name');
    const codeInput = accessForm.querySelector('#portal_code');
    const feedback = accessForm.querySelector('[data-portal-feedback]');
    const resendButton = accessForm.querySelector('[data-portal-resend]');
    const backButton = accessForm.querySelector('[data-portal-back-to-login]');
    const submitButtons = accessForm.querySelectorAll('button[type="submit"]');
    const pageMode = accessForm.dataset.mode === 'register' ? 'register' : 'login';

    /*
     * `book` (padrão) é o funil: identificado, as etapas 2 a 5 entram na
     * mesma página. `appointments` é o atalho de quem só quer ver a área do
     * cliente — aí o destino continua sendo o painel, como antes.
     */
    let intent = 'book';
    let wizardLoaded = false;

    const identifyPanel = document.querySelector('[data-portal-identify]');
    const wizardHost = document.querySelector('[data-portal-wizard]');

    const showFeedback = (message, isError = true) => {
        if (!feedback) {
            return;
        }

        feedback.hidden = false;
        feedback.textContent = message;
        feedback.classList.toggle('is-error', isError);
        feedback.classList.toggle('is-info', !isError);
    };

    const hideFeedback = () => {
        if (!feedback) {
            return;
        }

        feedback.hidden = true;
        feedback.textContent = '';
    };

    const setLoading = (loading) => {
        submitButtons.forEach((button) => {
            button.disabled = loading;
        });
    };

    const showLoginStep = () => {
        if (loginStep) loginStep.hidden = false;
        if (registerStep) registerStep.hidden = true;
        if (codeStep) codeStep.hidden = true;
        if (nameField) nameField.hidden = true;
        hideFeedback();
        phoneInput?.focus();
    };

    const showRegisterStep = () => {
        if (loginStep) loginStep.hidden = true;
        if (registerStep) registerStep.hidden = false;
        if (codeStep) codeStep.hidden = true;
        if (nameField) nameField.hidden = false;
        nameInput?.focus();
    };

    const showCodeStep = (message) => {
        if (loginStep) loginStep.hidden = true;
        if (registerStep) registerStep.hidden = true;
        if (nameField) nameField.hidden = true;
        if (codeStep) codeStep.hidden = false;
        codeInput?.focus();
        showFeedback(message ?? 'Digite o código recebido.', false);
    };

    /*
     * Identificado: injeta as etapas 2 a 5 (mesmo HTML do modal, pedido em
     * modo `inline`) e troca a etapa 1 pelo wizard. Segunda vez que entra,
     * reaproveita o que já está carregado — as escolhas continuam lá.
     */
    const startBooking = async () => {
        if (!wizardHost) {
            return false;
        }

        if (wizardLoaded) {
            if (identifyPanel) identifyPanel.hidden = true;
            wizardHost.hidden = false;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return true;
        }

        wizardHost.hidden = false;
        wizardHost.innerHTML = `
            <div class="portal-modal-loading" role="status">
                <span class="portal-spinner" aria-hidden="true"></span>
                Preparando seu agendamento...
            </div>`;

        try {
            const url = new URL(accessForm.dataset.bookingUrl, window.location.origin);
            url.searchParams.set('inline', '1');

            const response = await fetch(url.toString(), {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (response.redirected) {
                window.location.assign(response.url);
                return true;
            }

            if (!response.ok) {
                throw new Error('request failed');
            }

            wizardHost.innerHTML = await response.text();
            wizardLoaded = true;

            if (identifyPanel) identifyPanel.hidden = true;
            window.scrollTo({ top: 0, behavior: 'smooth' });

            initPortalBooking(wizardHost);
            return true;
        } catch (error) {
            wizardHost.hidden = true;
            showFeedback('Não foi possível carregar o agendamento. Tente novamente.');
            return false;
        }
    };

    /*
     * Ponto único de saída da identificação: quem quer agendar entra no funil
     * na hora; quem só quer consultar cai no painel (ou no destino que o
     * servidor devolveu, como o `portal.intended` do OTP).
     */
    const finishAuth = async (payload) => {
        if (intent === 'book' && wizardHost) {
            await startBooking();
            return;
        }

        if (payload?.redirect) {
            window.location.assign(payload.redirect);
        }
    };

    if (phoneInput) {
        phoneInput.value = maskPhone(phoneInput.value);
        phoneInput.addEventListener('input', () => {
            phoneInput.value = maskPhone(phoneInput.value);
        });
    }

    const requestCode = async () => {
        const response = await fetch(accessForm.dataset.requestUrl, {
            method: 'POST',
            headers: jsonHeaders(),
            body: JSON.stringify({ phone: phoneInput.value }),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            showFeedback(firstError(payload) ?? 'Não foi possível consultar este número.');
            return;
        }

        if (payload.otp_required) {
            showCodeStep(payload.message);
            return;
        }

        if (payload.registration_required) {
            intent = 'book';
            showRegisterStep();
            showFeedback(payload.message ?? 'Faça seu cadastro para agendar.', false);
            return;
        }

        if (payload.redirect) {
            await finishAuth(payload);
            return;
        }

        showFeedback(payload.message ?? 'Não encontramos agendamentos para este número.', false);
    };

    const registerAccount = async () => {
        if (nameInput && !nameInput.value.trim()) {
            showFeedback('Informe seu nome para criar o cadastro.');
            nameInput.focus();
            return;
        }

        const response = await fetch(accessForm.dataset.registerUrl, {
            method: 'POST',
            headers: jsonHeaders(),
            body: JSON.stringify({ name: nameInput?.value ?? '', phone: phoneInput.value }),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            showFeedback(firstError(payload) ?? 'Não foi possível criar o cadastro.');
            return;
        }

        if (payload.otp_required) {
            showCodeStep(payload.message);
            return;
        }

        await finishAuth(payload);
    };

    const verifyCode = async () => {
        const response = await fetch(accessForm.dataset.verifyUrl, {
            method: 'POST',
            headers: jsonHeaders(),
            body: JSON.stringify({ phone: phoneInput.value, code: codeInput.value }),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            showFeedback(firstError(payload) ?? 'Código inválido ou expirado.');
            return;
        }

        await finishAuth(payload);
    };

    accessForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!phoneInput.value.trim()) {
            showFeedback('Informe seu celular com DDD.');
            return;
        }

        setLoading(true);
        try {
            if (codeStep && !codeStep.hidden) {
                await verifyCode();
            } else if (registerStep && !registerStep.hidden) {
                await registerAccount();
            } else {
                await requestCode();
            }
        } catch (error) {
            showFeedback('Não foi possível concluir agora. Tente novamente em instantes.');
        } finally {
            setLoading(false);
        }
    });

    resendButton?.addEventListener('click', async () => {
        setLoading(true);
        try {
            await requestCode();
        } finally {
            setLoading(false);
        }
    });

    /*
     * "Já tenho cadastro? Ver meus agendamentos": mesma identificação, outro
     * destino. Sem JS o link cai no painel — que, sem sessão, devolve para
     * esta página.
     */
    document.querySelectorAll('[data-portal-appointments]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            intent = 'appointments';
            accessForm.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
        });
    });

    /*
     * Na página de cadastro o link aponta para o próprio acesso (é o
     * fallback sem JS); aqui ele só troca de passo. Na página de acesso ele
     * é o passo de registro aberto pelo convite.
     */
    backButton?.addEventListener('click', (event) => {
        if (pageMode === 'register') {
            return;
        }

        event.preventDefault();
        intent = 'book';
        showLoginStep();
    });

    document.querySelectorAll('[data-portal-open-register]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            intent = 'book';
            showRegisterStep();
            accessForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });
}

/* -------------------------------------------------------------------------
 * Agendamento em etapas (funil, página inteira ou dentro do modal)
 * ---------------------------------------------------------------------- */

export const initPortalBooking = (root = document) => {
    const servicesContainer = root.querySelector('[data-portal-services]');
    const configElement = root.querySelector('[data-portal-config]');

    if (!servicesContainer || !configElement) {
        return;
    }

    const rootElement = root === document ? document.documentElement : root;
    if (rootElement.dataset.portalBookingInitialized === '1') {
        return;
    }
    rootElement.dataset.portalBookingInitialized = '1';

    let portalConfig;
    try {
        portalConfig = JSON.parse(configElement.textContent ?? '{}');
    } catch (error) {
        return;
    }

    const barbersContainer = root.querySelector('[data-portal-barbers]');
    const services = portalConfig.services ?? [];
    const barbers = portalConfig.barbers ?? [];
    const calendarDays = portalConfig.calendar_days ?? [];
    const calendarContainer = root.querySelector('[data-portal-calendar]');
    const slotsContainer = root.querySelector('[data-portal-slots]');
    const selectedDateLabel = root.querySelector('[data-portal-selected-date]');
    const confirmButton = root.querySelector('[data-portal-confirm]');
    const feedback = root.querySelector('[data-portal-feedback]');
    const progressItems = root.querySelectorAll('[data-progress]');
    const steps = root.querySelectorAll('[data-step]');
    const stepsWrapper = root.querySelector('[data-portal-steps]');
    const successPanel = root.querySelector('[data-portal-success]');
    const aside = root.querySelector('.portal-book-aside');
    const progress = root.querySelector('.portal-progress');
    const allowBarberChoice = Boolean(portalConfig.settings?.allow_barber_choice);
    const reschedule = portalConfig.reschedule;

    /*
     * Etapa 1 (identificação) acontece antes deste wizard no funil público e
     * já está resolvida nas demais entradas — por isso ela fica marcada como
     * concluída e nunca é o passo corrente aqui.
     */
    const order = ['identification', 'service', 'barber', 'date', 'confirm'];

    const state = {
        serviceId: null,
        barberId: null,
        date: null,
        time: null,
        barberIds: [],
        month: null,
    };

    let availabilityController;

    const showFeedback = (message, isError = true) => {
        if (!feedback) {
            return;
        }

        feedback.hidden = false;
        feedback.textContent = message;
        feedback.classList.toggle('is-error', isError);
        feedback.classList.toggle('is-info', !isError);
    };

    const hideFeedback = () => {
        if (feedback) {
            feedback.hidden = true;
            feedback.textContent = '';
        }
    };

    const serviceById = (id) => services.find((service) => String(service.id) === String(id));
    const barberById = (id) => barbers.find((barber) => String(barber.id) === String(id));

    const barberLabel = () => {
        if (state.barberId === null) {
            return 'Qualquer profissional disponível';
        }

        return barberById(state.barberId)?.name ?? 'Profissional selecionado';
    };

    const updateSummary = () => {
        const service = serviceById(state.serviceId);

        root.querySelectorAll('[data-summary-service]').forEach((element) => {
            element.textContent = service?.name ?? '—';
        });
        root.querySelectorAll('[data-summary-barber]').forEach((element) => {
            element.textContent = state.serviceId ? barberLabel() : '—';
        });
        root.querySelectorAll('[data-summary-date]').forEach((element) => {
            element.textContent = state.date ? formatDay(state.date) : '—';
        });
        root.querySelectorAll('[data-summary-time]').forEach((element) => {
            element.textContent = state.time ?? '—';
        });
        root.querySelectorAll('[data-summary-duration]').forEach((element) => {
            element.textContent = service?.duration_minutes ? `${service.duration_minutes} min` : '—';
        });
        root.querySelectorAll('[data-summary-price]').forEach((element) => {
            element.textContent = service?.price_label ?? '—';
        });
    };

    const goToStep = (name) => {
        steps.forEach((step) => {
            step.classList.toggle('is-active', step.dataset.step === name);
        });

        const currentIndex = order.indexOf(name);
        progressItems.forEach((item) => {
            const index = order.indexOf(item.dataset.progress);
            item.classList.toggle('is-current', index === currentIndex);
            item.classList.toggle('is-complete', index < currentIndex);
        });
    };

    const currentStep = () => {
        let active = 'service';
        steps.forEach((step) => {
            if (step.classList.contains('is-active')) {
                active = step.dataset.step;
            }
        });

        return active;
    };

    const stepExists = (name) => Array.from(steps).some((step) => step.dataset.step === name);

    const previousStepOf = (name) => {
        const index = order.indexOf(name);

        for (let cursor = index - 1; cursor >= 0; cursor--) {
            const candidate = order[cursor];
            if (candidate === 'identification') {
                continue;
            }
            if (candidate === 'barber' && !allowBarberChoice) {
                continue;
            }
            if (stepExists(candidate)) {
                return candidate;
            }
        }

        return 'service';
    };

    const continueButton = (name) => root.querySelector(`[data-portal-continue="${name}"]`);

    const updateContinues = () => {
        const serviceButton = continueButton('service');
        if (serviceButton) {
            serviceButton.disabled = state.serviceId === null;
        }

        const barberButton = continueButton('barber');
        if (barberButton) {
            barberButton.disabled = !allowBarberChoice;
        }

        const dateButton = continueButton('date');
        if (dateButton) {
            dateButton.disabled = !(state.date && state.time);
        }
    };

    const syncBarberSelection = () => {
        barbersContainer?.querySelectorAll('[data-barber-id]').forEach((button) => {
            const id = button.dataset.barberId;
            const selected = state.barberId === null ? id === 'any' : Number(id) === state.barberId;
            button.classList.toggle('is-selected', selected);
        });
    };

    const filterBarbers = () => {
        barbersContainer?.querySelectorAll('[data-barber-id]').forEach((button) => {
            const ids = (button.dataset.serviceIds ?? '').split(',').filter(Boolean).map(Number);
            const isAny = button.dataset.barberId === 'any';
            const visible = isAny || ids.includes(Number(state.serviceId));
            button.hidden = !visible;
        });
    };

    /* ---------------------------- serviços ---------------------------- */

    /*
     * Trocar serviço ou profissional invalida a data escolhida: a grade de
     * horários volta ao estado inicial para não sugerir horário de outra
     * combinação.
     */
    const resetSlots = () => {
        if (slotsContainer) {
            slotsContainer.innerHTML = '<p class="portal-muted">Selecione uma data para ver os horários.</p>';
        }

        if (selectedDateLabel) {
            selectedDateLabel.hidden = true;
            selectedDateLabel.textContent = '';
        }
    };

    const selectService = (id) => {
        if (state.serviceId === Number(id)) {
            return;
        }

        state.serviceId = Number(id);
        state.date = null;
        state.time = null;
        state.barberIds = [];
        state.month = null;
        resetSlots();

        servicesContainer.querySelectorAll('[data-service-id]').forEach((button) => {
            button.classList.toggle('is-selected', Number(button.dataset.serviceId) === state.serviceId);
        });

        if (state.barberId !== null) {
            const barber = barberById(state.barberId);
            if (barber && !barber.service_ids.map(Number).includes(state.serviceId)) {
                state.barberId = null;
            }
        }

        filterBarbers();
        syncBarberSelection();
        updateSummary();
        updateContinues();
        renderCalendar();
    };

    /* -------------------------- profissionais ------------------------- */

    const selectBarber = (value) => {
        const next = value === null || value === 'any' ? null : Number(value);

        // Clicar de novo na escolha já marcada não zera data e horário.
        if (next === state.barberId) {
            return;
        }

        state.barberId = next;
        state.date = null;
        state.time = null;
        state.barberIds = [];
        state.month = null;
        resetSlots();

        syncBarberSelection();
        updateSummary();
        updateContinues();
        renderCalendar();
    };

    /* ------------------------ calendário (meses) ---------------------- */

    const monthKeys = () => {
        const keys = [];
        calendarDays.forEach((day) => {
            const key = day.date.slice(0, 7);
            if (!keys.includes(key)) {
                keys.push(key);
            }
        });

        return keys.sort();
    };

    const currentMonthKey = () => {
        const keys = monthKeys();
        if (keys.length === 0) {
            return null;
        }

        if (state.month && keys.includes(state.month)) {
            return state.month;
        }

        const now = new Date();
        const thisMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;

        return keys.find((key) => key >= thisMonth) ?? keys[0];
    };

    const renderCalendar = () => {
        if (!calendarContainer) {
            return;
        }

        calendarContainer.replaceChildren();

        const keys = monthKeys();
        if (keys.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'portal-muted';
            empty.textContent = 'Nenhuma data disponível no momento.';
            calendarContainer.append(empty);
            return;
        }

        const monthKey = currentMonthKey();
        state.month = monthKey;
        const monthIndex = keys.indexOf(monthKey);

        const nav = document.createElement('div');
        nav.className = 'portal-calendar-nav';

        const previous = document.createElement('button');
        previous.type = 'button';
        previous.setAttribute('aria-label', 'Mês anterior');
        previous.innerHTML = '<i class="fas fa-chevron-left" aria-hidden="true"></i>';
        previous.disabled = monthIndex <= 0;
        previous.addEventListener('click', () => {
            state.month = keys[monthIndex - 1];
            renderCalendar();
        });

        const title = document.createElement('h3');
        title.textContent = new Date(`${monthKey}-01T12:00:00`).toLocaleDateString('pt-BR', {
            month: 'long',
            year: 'numeric',
        });

        const next = document.createElement('button');
        next.type = 'button';
        next.setAttribute('aria-label', 'Próximo mês');
        next.innerHTML = '<i class="fas fa-chevron-right" aria-hidden="true"></i>';
        next.disabled = monthIndex >= keys.length - 1;
        next.addEventListener('click', () => {
            state.month = keys[monthIndex + 1];
            renderCalendar();
        });

        nav.append(previous, title, next);
        calendarContainer.append(nav);

        const weekdays = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];
        const labels = document.createElement('div');
        labels.className = 'portal-calendar-weekdays';
        weekdays.forEach((label) => {
            const span = document.createElement('span');
            span.textContent = label;
            labels.append(span);
        });
        calendarContainer.append(labels);

        const byDate = new Map();
        calendarDays.forEach((day) => byDate.set(day.date, day));

        const [year, month] = monthKey.split('-').map(Number);
        const lastDay = new Date(year, month, 0).getDate();
        const firstWeekday = new Date(`${monthKey}-01T12:00:00`).getDay();

        const grid = document.createElement('div');
        grid.className = 'portal-calendar-grid';

        for (let i = 0; i < firstWeekday; i++) {
            const empty = document.createElement('span');
            empty.className = 'portal-calendar-day is-empty';
            grid.append(empty);
        }

        const now = new Date();
        const todayKey = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

        for (let dayNumber = 1; dayNumber <= lastDay; dayNumber++) {
            const date = `${monthKey}-${String(dayNumber).padStart(2, '0')}`;
            const day = byDate.get(date);

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'portal-calendar-day';
            button.textContent = String(dayNumber);

            if (day?.available) {
                button.classList.add('is-available');
            } else {
                button.disabled = true;
                button.title = 'Sem atendimento';
            }

            if (date === state.date) {
                button.classList.add('is-selected');
            }

            if (date === todayKey) {
                button.classList.add('is-today');
            }

            button.addEventListener('click', () => {
                if (!day?.available) {
                    return;
                }

                state.date = date;
                state.time = null;
                state.barberIds = [];
                renderCalendar();
                updateSummary();
                updateContinues();
                loadSlots();
            });

            grid.append(button);
        }

        calendarContainer.append(grid);

        const legend = document.createElement('p');
        legend.className = 'portal-calendar-legend';
        legend.innerHTML = `
            <span class="is-on"><i class="fas fa-circle" aria-hidden="true"></i> Disponível</span>
            <span class="is-off"><i class="fas fa-circle" aria-hidden="true"></i> Sem atendimento</span>`;
        calendarContainer.append(legend);
    };

    /* ---------------------------- horários ---------------------------- */

    const renderSlots = (slots) => {
        if (!slotsContainer) {
            return;
        }

        slotsContainer.replaceChildren();

        if (selectedDateLabel) {
            selectedDateLabel.hidden = !state.date;
            selectedDateLabel.textContent = state.date ? formatDay(state.date) : '';
        }

        if (!slots || slots.length === 0) {
            const message = document.createElement('p');
            message.className = 'portal-muted';
            message.textContent = 'Não há horários livres neste dia. Tente outra data.';
            slotsContainer.append(message);
            return;
        }

        slots.forEach((slot) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'portal-slot';
            button.textContent = slot.time;
            button.dataset.time = slot.time;

            button.addEventListener('click', () => {
                state.time = slot.time;
                state.barberIds = slot.barber_ids.map(Number);

                slotsContainer.querySelectorAll('.portal-slot').forEach((element) => {
                    element.classList.toggle('is-selected', element.dataset.time === state.time);
                });

                updateSummary();
                updateContinues();
                hideFeedback();
            });

            slotsContainer.append(button);
        });
    };

    const loadSlots = async () => {
        if (!state.serviceId || !state.date) {
            return;
        }

        if (selectedDateLabel) {
            selectedDateLabel.hidden = false;
            selectedDateLabel.textContent = formatDay(state.date);
        }

        slotsContainer.innerHTML = '<p class="portal-muted">Carregando horários...</p>';

        if (availabilityController) {
            availabilityController.abort();
        }
        availabilityController = new AbortController();

        const params = new URLSearchParams({
            service_id: String(state.serviceId),
            date: state.date,
        });

        if (state.barberId !== null) {
            params.set('barber_id', String(state.barberId));
        }

        if (reschedule) {
            params.set('exclude_appointment_id', String(reschedule.id));
        }

        try {
            const response = await fetch(`${portalConfig.urls.availability}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: availabilityController.signal,
            });

            if (response.status === 401) {
                window.location.reload();
                return;
            }

            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                renderSlots([]);
                showFeedback(firstError(payload) ?? 'Não foi possível carregar os horários.');
                return;
            }

            hideFeedback();
            renderSlots(payload.data ?? []);
        } catch (error) {
            if (error.name !== 'AbortError') {
                renderSlots([]);
                showFeedback('Não foi possível carregar os horários. Tente novamente.');
            }
        }
    };

    /* ------------------------- navegação por etapa -------------------- */

    const backTo = (target) => {
        if (target === 'identification') {
            const flow = document.querySelector('[data-portal-flow]');
            const identify = flow?.querySelector('[data-portal-identify]');
            const host = flow?.querySelector('[data-portal-wizard]');

            if (flow && identify && host) {
                host.hidden = true;
                identify.hidden = false;
                window.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }

            window.location.assign(portalConfig.urls.dashboard);
            return;
        }

        const destination = target === 'prev' ? previousStepOf(currentStep()) : target;

        if (destination === 'date') {
            renderCalendar();
        }

        goToStep(destination);
        updateContinues();
    };

    root.querySelectorAll('[data-step-back]').forEach((button) => {
        button.addEventListener('click', () => backTo(button.dataset.stepBack));
    });

    root.querySelectorAll('[data-portal-continue]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = button.dataset.portalContinue;

            if (target === 'service' && state.serviceId !== null) {
                goToStep(allowBarberChoice ? 'barber' : 'date');
            } else if (target === 'barber' && allowBarberChoice) {
                goToStep('date');
            } else if (target === 'date' && state.date && state.time) {
                goToStep('confirm');
            }

            if (currentStep() === 'date') {
                renderCalendar();
            }

            updateSummary();
            updateContinues();
            root.querySelector('.portal-book-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    /* --------------------------- confirmação -------------------------- */

    const showSuccess = (body) => {
        if (!successPanel) {
            showFeedback(body?.message ?? 'Agendamento confirmado!', false);
            window.location.assign(body?.redirect ?? portalConfig.urls.dashboard);
            return;
        }

        updateSummary();

        successPanel.querySelectorAll('[data-success-title]').forEach((element) => {
            element.textContent = reschedule ? 'Reagendamento confirmado!' : 'Agendamento confirmado!';
        });

        successPanel.querySelectorAll('[data-success-lead]').forEach((element) => {
            element.textContent = body?.message
                ?? 'Pronto, seu horário está reservado. Acompanhe tudo na sua área do cliente.';
        });

        if (stepsWrapper) stepsWrapper.hidden = true;
        if (progress) progress.hidden = true;
        if (aside) aside.hidden = true;

        successPanel.hidden = false;
        successPanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    confirmButton?.addEventListener('click', async () => {
        if (!state.serviceId || !state.date || !state.time) {
            showFeedback('Escolha serviço, data e horário antes de confirmar.');
            return;
        }

        confirmButton.disabled = true;
        hideFeedback();

        const payload = {
            date: state.date,
            time: state.time,
        };

        if (!reschedule) {
            payload.service_id = state.serviceId;
            if (state.barberId !== null) {
                payload.barber_id = state.barberId;
            }
        } else if (allowBarberChoice) {
            payload.barber_id = state.barberId;
        }

        try {
            const response = await fetch(
                reschedule ? portalConfig.urls.reschedule : portalConfig.urls.store,
                {
                    method: reschedule ? 'PUT' : 'POST',
                    headers: jsonHeaders(),
                    body: JSON.stringify(payload),
                },
            );

            if (response.status === 401) {
                window.location.reload();
                return;
            }

            const body = await response.json().catch(() => ({}));

            if (!response.ok) {
                showFeedback(firstError(body) ?? 'Não foi possível concluir o agendamento.');
                return;
            }

            showSuccess(body);
        } catch (error) {
            showFeedback('Não foi possível concluir agora. Tente novamente em instantes.');
        } finally {
            confirmButton.disabled = false;
        }
    });

    root.querySelectorAll('[data-portal-book-again]').forEach((button) => {
        button.addEventListener('click', () => window.location.reload());
    });

    /* ----------------------------- início ----------------------------- */

    servicesContainer.querySelectorAll('[data-service-id]').forEach((button) => {
        button.addEventListener('click', () => {
            if (button.disabled) {
                return;
            }
            selectService(button.dataset.serviceId);
        });
    });

    barbersContainer?.querySelectorAll('[data-barber-id]').forEach((button) => {
        button.addEventListener('click', () => selectBarber(button.dataset.barberId));
    });

    if (allowBarberChoice) {
        syncBarberSelection();
    }

    if (reschedule) {
        selectService(reschedule.service_id);
        if (allowBarberChoice) {
            state.barberId = reschedule.barber_id !== null ? Number(reschedule.barber_id) : null;
            syncBarberSelection();
        } else {
            state.barberId = null;
        }

        if (reschedule.date && reschedule.time) {
            state.date = reschedule.date;
            state.time = reschedule.time;
            updateSummary();
            renderCalendar();
            loadSlots();
            goToStep('date');
        } else {
            goToStep('date');
        }
    } else if (!allowBarberChoice) {
        state.barberId = null;
        goToStep('service');
    } else {
        goToStep('service');
    }

    updateSummary();
    updateContinues();
    renderCalendar();
};

initPortalBooking(document);

/* -------------------------------------------------------------------------
 * Modal de agendamento
 * ---------------------------------------------------------------------- */

const bookingModalElement = document.getElementById('portalBookingModal');

if (bookingModalElement) {
    const bookingModalBody = bookingModalElement.querySelector('[data-portal-booking-body]');
    const closeButtons = bookingModalElement.querySelectorAll('[data-portal-modal-close]');
    let lastFocused = null;

    const isOpen = () => bookingModalElement.classList.contains('show');

    const closeBookingModal = () => {
        bookingModalElement.classList.remove('show');
        bookingModalElement.style.display = 'none';
        bookingModalElement.setAttribute('aria-hidden', 'true');
        bookingModalElement.removeAttribute('aria-modal');
        document.body.classList.remove('modal-open');
        document.querySelector('.portal-modal-backdrop')?.remove();

        if (bookingModalBody) {
            bookingModalBody.replaceChildren();
            bookingModalBody.removeAttribute('data-portal-booking-initialized');
        }

        lastFocused?.focus?.();
        lastFocused = null;
    };

    const openBookingModalShell = () => {
        lastFocused = document.activeElement;
        bookingModalElement.classList.add('show');
        bookingModalElement.style.display = 'block';
        bookingModalElement.removeAttribute('aria-hidden');
        bookingModalElement.setAttribute('aria-modal', 'true');
        document.body.classList.add('modal-open');

        if (!document.querySelector('.portal-modal-backdrop')) {
            const backdrop = document.createElement('div');
            backdrop.className = 'portal-modal-backdrop';
            backdrop.addEventListener('click', closeBookingModal);
            document.body.append(backdrop);
        }

        closeButtons[0]?.focus();
    };

    closeButtons.forEach((button) => {
        button.addEventListener('click', closeBookingModal);
    });

    bookingModalElement.addEventListener('click', (event) => {
        if (event.target === bookingModalElement) {
            closeBookingModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            closeBookingModal();
        }
    });

    const openBookingModal = async (rawUrl) => {
        if (!bookingModalBody) {
            window.location.assign(rawUrl);
            return;
        }

        const url = new URL(rawUrl, window.location.origin);
        url.searchParams.set('modal', '1');

        bookingModalBody.removeAttribute('data-portal-booking-initialized');
        bookingModalBody.innerHTML = `
            <div class="portal-modal-loading" role="status">
                <span class="portal-spinner" aria-hidden="true"></span>
                Carregando horários...
            </div>`;
        openBookingModalShell();

        try {
            const response = await fetch(url.toString(), {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (response.redirected) {
                window.location.assign(response.url);
                return;
            }

            if (!response.ok) {
                throw new Error('request failed');
            }

            const html = await response.text();
            bookingModalBody.innerHTML = html;
            initPortalBooking(bookingModalBody);
        } catch (error) {
            bookingModalBody.innerHTML = `
                <div class="portal-alert portal-alert-danger" role="alert">
                    <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                    <span>Não foi possível carregar o agendamento. Tente novamente.</span>
                </div>`;
        }
    };

    document.querySelectorAll('[data-portal-booking-open]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            openBookingModal(trigger.dataset.bookingUrl || trigger.href);
        });
    });
}

/* -------------------------------------------------------------------------
 * Cancelamento com confirmação e motivo opcional
 * ---------------------------------------------------------------------- */

document.querySelectorAll('[data-portal-cancel]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const confirmed = window.confirm('Cancelar este agendamento? O horário será liberado na agenda.');

        if (!confirmed) {
            event.preventDefault();
            return;
        }

        const reason = window.prompt('Quer contar o motivo do cancelamento? (opcional)');
        const input = form.querySelector('input[name="reason"]');

        if (reason && input) {
            input.value = reason.slice(0, 255);
        }
    });
});
