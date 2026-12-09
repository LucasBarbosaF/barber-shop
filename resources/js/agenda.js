/*
 * Agendamentos — lista por barbeiro.
 *
 * A tela não desenha mais uma grade de horários: os cards chegam prontos do
 * Blade, agrupados por barbeiro. O JS cuida apenas do que precisa ser
 * interativo — abrir os detalhes de um card, criar/editar pelo modal e
 * filtrar serviços conforme o barbeiro escolhido.
 */

const element = (tag, className, text) => {
    const node = document.createElement(tag);

    if (className) {
        node.className = className;
    }

    if (text !== undefined) {
        node.textContent = text;
    }

    return node;
};

const clear = (node) => {
    while (node.firstChild) {
        node.removeChild(node.firstChild);
    }
};

const formatMinutes = (minutes) => {
    const clamped = Math.max(0, Math.min(24 * 60 - 1, Math.round(minutes)));

    return `${String(Math.floor(clamped / 60)).padStart(2, '0')}:${String(clamped % 60).padStart(2, '0')}`;
};

const formatPrice = (value) => {
    const number = Number.parseFloat(String(value ?? '').replace(',', '.'));

    return Number.isFinite(number)
        ? `R$ ${number.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
        : null;
};

const initAgenda = (root) => {
    const eventsPayload = root.querySelector('script[data-agenda-events]');
    const servicesPayload = root.querySelector('script[data-agenda-services]');
    const barberServicesPayload = root.querySelector('script[data-agenda-barber-services]');

    let events = [];
    let services = [];
    let barberServices = {};

    try {
        events = JSON.parse(eventsPayload?.textContent ?? '[]');
        services = JSON.parse(servicesPayload?.textContent ?? '[]');
        barberServices = JSON.parse(barberServicesPayload?.textContent ?? '{}');
    } catch (error) {
        console.error('Não foi possível ler os dados da agenda.', error);
    }

    const eventsById = new Map(events.map((event) => [event.id, event]));
    const serviceById = new Map(services.map((service) => [String(service.id), service]));

    /* ---------- Detalhes do agendamento ---------- */

    const drawer = root.querySelector('[data-agenda-drawer]');
    const drawerBody = root.querySelector('[data-drawer-body]');
    const drawerTitle = root.querySelector('[data-drawer-title]');
    const backdrop = root.querySelector('[data-agenda-backdrop]');

    const closeDrawer = () => {
        if (drawer) {
            drawer.hidden = true;
        }
        if (backdrop) {
            backdrop.hidden = true;
        }
    };

    const openDrawer = (event) => {
        if (!drawer || !drawerBody || !drawerTitle || !backdrop) {
            return;
        }

        drawerTitle.textContent = event.kind === 'blocked' ? 'Indisponibilidade' : event.title;
        clear(drawerBody);

        const status = element('span', 'agenda-status-pill', event.statusLabel);
        status.dataset.status = event.status;
        drawerBody.append(status);

        const rows = element('dl', 'agenda-details');

        const addRow = (label, value, icon) => {
            if (!value) {
                return;
            }
            const row = element('div', 'agenda-details-row');
            const dt = element('dt');
            dt.append(element('i', `fas ${icon}`), document.createTextNode(label));
            row.append(dt, element('dd', '', value));
            rows.append(row);
        };

        addRow('Horário', event.time, 'fa-clock');
        addRow('Serviço', event.service, 'fa-scissors');

        if (event.durationMinutes) {
            addRow('Duração', `${event.durationMinutes} min`, 'fa-hourglass-half');
        }

        if (event.servicePrice) {
            addRow('Valor', formatPrice(event.servicePrice), 'fa-money-bill');
        }

        addRow('Barbeiro', event.barber, 'fa-user-tie');

        if (event.customerPhone) {
            addRow('Celular', event.customerPhone, 'fa-phone');
        }

        if (event.kind === 'blocked') {
            addRow('Motivo', event.title, 'fa-circle-info');
        }

        drawerBody.append(rows);

        const actions = element('div', 'agenda-details-actions');

        if (event.canEdit) {
            const edit = element('button', 'agenda-primary-btn', 'Editar agendamento');
            edit.type = 'button';
            edit.addEventListener('click', () => {
                closeDrawer();
                openForm(event);
            });
            actions.append(edit);
        }

        if (event.actions?.length) {
            const formToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

            for (const action of event.actions) {
                if (action.method === 'GET') {
                    const link = element('a', 'agenda-ghost-btn', action.label);
                    link.href = action.url;
                    actions.append(link);
                    continue;
                }

                const form = element('form');
                form.method = 'POST';
                form.action = action.url;

                const token = element('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = formToken;
                form.append(token);

                if (action.method !== 'POST') {
                    const method = element('input');
                    method.type = 'hidden';
                    method.name = '_method';
                    method.value = action.method;
                    form.append(method);
                }

                const submit = element('button', action.method === 'DELETE' ? 'agenda-danger-btn' : 'agenda-ghost-btn', action.label);
                submit.type = 'submit';
                form.append(submit);
                actions.append(form);
            }
        }

        if (event.statusTargets?.length && event.statusUrl) {
            const statusBox = element('div', 'agenda-status-actions');
            statusBox.append(element('span', 'agenda-status-actions-label', 'Alterar status'));

            const row = element('div', 'agenda-status-actions-row');

            for (const target of event.statusTargets) {
                const form = element('form');
                form.method = 'POST';
                form.action = event.statusUrl;

                const token = element('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

                const method = element('input');
                method.type = 'hidden';
                method.name = '_method';
                method.value = 'PATCH';

                const value = element('input');
                value.type = 'hidden';
                value.name = 'status';
                value.value = target.value;

                const submit = element('button', 'agenda-status-chip', target.label);
                submit.type = 'submit';
                submit.dataset.status = target.value;

                form.append(token, method, value, submit);
                row.append(form);
            }

            statusBox.append(row);
            actions.append(statusBox);
        }

        if (actions.childElementCount > 0) {
            drawerBody.append(actions);
        }

        drawer.hidden = false;
        backdrop.hidden = false;
    };

    /* ---------- Formulário de criar/editar ---------- */

    const modal = root.querySelector('[data-agenda-modal]');
    const form = root.querySelector('[data-agenda-form]');
    const modalTitle = root.querySelector('[data-agenda-modal-title]');
    const methodInput = root.querySelector('[data-agenda-method]');
    const appointmentIdInput = root.querySelector('[data-agenda-appointment-id]');
    const barberSelect = root.querySelector('[data-agenda-form-barber]');
    const serviceSelect = root.querySelector('[data-agenda-form-service]');
    const dateInput = root.querySelector('[data-agenda-form-date]');
    const timeInput = root.querySelector('[data-agenda-form-time]');
    const nameInput = root.querySelector('[data-agenda-form-name]');
    const phoneInput = root.querySelector('[data-agenda-form-phone]');
    const preview = root.querySelector('[data-agenda-form-preview]');
    const submitLabel = root.querySelector('[data-agenda-form-submit] span');
    const availabilityUrl = root.dataset.availabilityUrl;
    const timeHint = root.querySelector('[data-agenda-form-time-hint]');

    let currentEditSlot = null;
    let availabilityRequest = null;

    const closeModal = () => {
        if (modal) {
            modal.hidden = true;
        }
    };

    const updatePreview = () => {
        if (!preview) {
            return;
        }

        const service = serviceById.get(String(serviceSelect?.value ?? ''));

        if (!service || !timeInput?.value) {
            preview.replaceChildren(
                element('i', 'fas fa-circle-info'),
                document.createTextNode(' Selecione barbeiro, serviço e horário para ver o resumo.'),
            );
            return;
        }

        const [hours, minutes] = timeInput.value.split(':').map(Number);
        const end = formatMinutes(hours * 60 + minutes + Number(service.duration ?? 0));
        const price = formatPrice(service.price);
        const parts = [`${timeInput.value}–${end}`, `${service.duration} min`, price].filter(Boolean);

        preview.replaceChildren(
            element('i', 'fas fa-circle-check'),
            document.createTextNode(` ${parts.join(' · ')}`),
        );
    };

    const filterServices = () => {
        if (!serviceSelect) {
            return;
        }

        const barberId = String(barberSelect?.value ?? '');
        const allowed = barberServices[barberId];
        const hasAllowList = Array.isArray(allowed) && allowed.length > 0;

        [...serviceSelect.options].forEach((option) => {
            if (!option.value) {
                return;
            }

            option.hidden = hasAllowList && !allowed.includes(String(option.value));
            option.disabled = hasAllowList && !allowed.includes(String(option.value));
        });

        if (serviceSelect.value && serviceSelect.selectedOptions[0]?.hidden) {
            serviceSelect.value = '';
        }

        serviceSelect.disabled = barberId === '';
        updatePreview();
    };

    const setTimeHint = (message, isError = false) => {
        if (!timeHint) {
            return;
        }

        timeHint.textContent = message;
        timeHint.hidden = message === '';
        timeHint.classList.toggle('is-error', isError);
    };

    const renderTimeOptions = (slots, desired = '') => {
        if (!timeInput) {
            return;
        }

        clear(timeInput);

        const placeholder = element('option', '', timeInput.dataset.placeholder ?? 'Selecione um horário');
        placeholder.value = '';
        timeInput.appendChild(placeholder);

        slots.forEach((slot) => {
            const option = element('option', '', slot);
            option.value = slot;
            timeInput.appendChild(option);
        });

        if (desired && !slots.includes(desired)) {
            const option = element('option', '', `${desired} (atual)`);
            option.value = desired;
            timeInput.appendChild(option);
        }

        timeInput.value = desired && [...timeInput.options].some((option) => option.value === desired)
            ? desired
            : '';
    };

    /*
     * Consulta os horários livres usando a mesma regra do link externo, para a
     * recepção não conseguir marcar em cima de outro atendimento ou de uma
     * indisponibilidade. Ao remarcar, o próprio agendamento é excluído do
     * cálculo para o horário atual continuar disponível na lista.
     */
    const loadAvailability = async () => {
        if (!timeInput) {
            return;
        }

        const barberId = String(barberSelect?.value ?? '');
        const serviceId = String(serviceSelect?.value ?? '');
        const date = dateInput?.value ?? '';

        if (!barberId || !serviceId || !date) {
            renderTimeOptions([], '');
            timeInput.disabled = true;
            setTimeHint('Selecione barbeiro, serviço e data para ver os horários.');
            updatePreview();
            return;
        }

        const matchesEdit = currentEditSlot
            && currentEditSlot.barberId === barberId
            && currentEditSlot.serviceId === serviceId
            && currentEditSlot.date === date;
        const desired = matchesEdit ? currentEditSlot.time : '';

        availabilityRequest?.abort();
        availabilityRequest = new AbortController();

        timeInput.disabled = true;
        setTimeHint('Buscando horários disponíveis…');

        const query = new URLSearchParams({ barber_id: barberId, service_id: serviceId, date });

        if (currentEditSlot?.appointmentId) {
            query.set('exclude_appointment_id', currentEditSlot.appointmentId);
        }

        try {
            const response = await fetch(`${availabilityUrl}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: availabilityRequest.signal,
            });

            if (!response.ok) {
                throw new Error(`Falha ao consultar horários (${response.status}).`);
            }

            const payload = await response.json();
            const slots = Array.isArray(payload.data) ? payload.data : [];

            renderTimeOptions(slots, desired);
            timeInput.disabled = false;
            setTimeHint(slots.length ? '' : 'Nenhum horário disponível para esta data.');
            updatePreview();
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            renderTimeOptions([], desired);
            timeInput.disabled = false;
            setTimeHint('Não foi possível carregar os horários. Tente novamente.', true);
            updatePreview();
            console.error(error);
        }
    };

    const openForm = (event = null, barberId = '') => {
        if (!modal || !form) {
            return;
        }

        form.reset();

        if (event) {
            modalTitle.textContent = 'Editar agendamento';
            submitLabel.textContent = 'Salvar alterações';
            form.action = event.updateUrl;
            methodInput.disabled = false;
            methodInput.value = 'PUT';
            appointmentIdInput.value = event.appointmentId ?? '';
            barberSelect.value = String(event.barberId ?? '');
            filterServices();
            serviceSelect.value = String(event.serviceId ?? '');
            dateInput.value = event.date ?? root.dataset.date;
            nameInput.value = event.customerName ?? event.title ?? '';
            phoneInput.value = event.customerPhone ?? '';
            currentEditSlot = {
                appointmentId: String(event.appointmentId ?? ''),
                barberId: String(event.barberId ?? ''),
                serviceId: String(event.serviceId ?? ''),
                date: dateInput.value,
                time: event.timeValue ?? '',
            };
        } else {
            modalTitle.textContent = 'Novo agendamento';
            submitLabel.textContent = 'Salvar agendamento';
            form.action = root.dataset.storeUrl;
            methodInput.disabled = true;
            appointmentIdInput.value = '';

            const preferred = String(barberId ?? '');
            const hasPreferred = [...(barberSelect?.options ?? [])].some((option) => option.value === preferred);

            barberSelect.value = hasPreferred ? preferred : '';
            filterServices();
            serviceSelect.value = '';
            dateInput.value = root.dataset.date;
            nameInput.value = '';
            phoneInput.value = '';
            currentEditSlot = null;
        }

        loadAvailability();
        modal.hidden = false;

        requestAnimationFrame(() => {
            (nameInput?.value ? serviceSelect : barberSelect)?.focus();
        });
    };

    barberSelect?.addEventListener('change', () => {
        filterServices();
        serviceSelect.value = '';
        loadAvailability();
    });
    serviceSelect?.addEventListener('change', loadAvailability);
    dateInput?.addEventListener('change', loadAvailability);
    timeInput?.addEventListener('change', updatePreview);

    form?.addEventListener('submit', (event) => {
        if (!timeInput?.value) {
            event.preventDefault();
            setTimeHint('Selecione um horário disponível antes de salvar.', true);
            timeInput?.focus();
            return;
        }

        const submit = root.querySelector('[data-agenda-form-submit]');

        if (submit) {
            submit.disabled = true;
            const label = submit.querySelector('span');
            if (label) {
                label.textContent = 'Salvando…';
            }
        }
    });

    /* ---------- Eventos de interface ---------- */

    root.addEventListener('click', (click) => {
        const trigger = click.target.closest('[data-event-id]');

        if (!trigger) {
            return;
        }

        const event = eventsById.get(trigger.dataset.eventId);

        if (event) {
            openDrawer(event);
        }
    });

    root.querySelectorAll('[data-agenda-new]').forEach((button) => {
        button.addEventListener('click', () => openForm(null, button.dataset.agendaNewBarber ?? ''));
    });

    root.querySelectorAll('[data-agenda-close]').forEach((button) => {
        button.addEventListener('click', closeDrawer);
    });

    backdrop?.addEventListener('click', closeDrawer);

    root.querySelectorAll('[data-agenda-close-modal]').forEach((button) => {
        button.addEventListener('click', closeModal);
    });

    /* ---------- Menu de ações do topo ---------- */

    const actionMenu = root.querySelector('[data-agenda-action-menu]');
    const actionToggle = root.querySelector('[data-agenda-action-toggle]');
    const actionList = root.querySelector('[data-agenda-action-list]');

    const closeActionMenu = () => {
        if (!actionMenu || !actionList) {
            return;
        }

        actionMenu.classList.remove('is-open');
        actionList.hidden = true;
        actionToggle?.setAttribute('aria-expanded', 'false');
    };

    actionToggle?.addEventListener('click', () => {
        const willOpen = actionList.hidden;

        actionList.hidden = !willOpen;
        actionMenu.classList.toggle('is-open', willOpen);
        actionToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    actionList?.querySelectorAll('button, a').forEach((item) => {
        item.addEventListener('click', closeActionMenu);
    });

    document.addEventListener('click', (event) => {
        if (actionMenu && !actionMenu.contains(event.target)) {
            closeActionMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        if (actionMenu && actionList && !actionList.hidden) {
            closeActionMenu();
            return;
        }

        if (modal && !modal.hidden) {
            closeModal();
            return;
        }

        closeDrawer();
    });

    root.querySelector('[data-agenda-date-input]')?.addEventListener('change', (event) => {
        event.target.closest('form')?.submit();
    });

    root.querySelector('[data-agenda-status-select]')?.addEventListener('change', (event) => {
        event.target.closest('form')?.submit();
    });

    /* ---------- Overflow das colunas ---------- */

    /*
     * Cada barbeiro mostra no máximo 10 atendimentos antes de rolar. A
     * altura exata vem da posição do 10º card, então funciona igual em
     * qualquer largura de tela mesmo quando o card muda de altura.
     */
    const limitBarberLists = () => {
        root.querySelectorAll('[data-agenda-card-list]').forEach((list) => {
            const cards = list.querySelectorAll('.agenda-card');

            if (cards.length <= 10) {
                list.classList.remove('is-scrollable');
                list.style.removeProperty('max-height');
                return;
            }

            list.classList.add('is-scrollable');
            list.style.removeProperty('max-height');

            const listTop = list.getBoundingClientRect().top;
            const tenthCardBottom = cards[9].getBoundingClientRect().bottom;

            list.style.maxHeight = `${Math.ceil(tenthCardBottom - listTop)}px`;
        });
    };

    let resizeFrame = null;
    const scheduleBarberListLimit = () => {
        if (resizeFrame !== null) {
            cancelAnimationFrame(resizeFrame);
        }

        resizeFrame = requestAnimationFrame(() => {
            resizeFrame = null;
            limitBarberLists();
        });
    };

    window.addEventListener('resize', scheduleBarberListLimit);
    document.fonts?.ready.then(limitBarberLists);

    /* ---------- Inicialização ---------- */

    if (modal?.dataset.openModal === '1') {
        modal.hidden = false;

        const editingId = String(appointmentIdInput?.value ?? '');

        if (editingId) {
            currentEditSlot = {
                appointmentId: editingId,
                barberId: String(barberSelect?.value ?? ''),
                serviceId: String(serviceSelect?.value ?? ''),
                date: dateInput?.value ?? '',
                time: timeInput?.value ?? '',
            };
        }

        filterServices();
        loadAvailability();
    }

    limitBarberLists();
};

const agendaRoot = document.querySelector('[data-agenda-calendar]');

if (agendaRoot) {
    initAgenda(agendaRoot);
}
