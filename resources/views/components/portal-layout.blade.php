@props(['title' => null, 'authenticated' => false])

@php
    $barbershop = $currentBarbershop ?? null;
    $shopName = filled($barbershop?->name) ? $barbershop->name : config('app.name', 'Barber SaaS');
    $slug = $barbershop?->slug;
@endphp

<!DOCTYPE html>
<html lang="pt_BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' — ' : '' }}{{ $shopName }}</title>
    @if (filled($barbershop?->logo_path))
        <link rel="icon" href="{{ asset('storage/'.$barbershop->logo_path) }}">
    @endif
    @vite(['resources/css/admin.css', 'resources/css/portal.css', 'resources/js/portal.js'])
    @stack('styles')
</head>
<body class="portal-body">
    <div class="portal-shell">
        <header class="portal-header">
            <a class="portal-brand" href="{{ $slug ? route('portal.show', $slug) : '#' }}">
                @if (filled($barbershop?->logo_path))
                    <img src="{{ asset('storage/'.$barbershop->logo_path) }}" alt="Logo de {{ $shopName }}" class="portal-brand-logo">
                @else
                    <span class="portal-brand-icon" aria-hidden="true"><i class="fas fa-scissors"></i></span>
                @endif
                <span class="portal-brand-name">{{ $shopName }}</span>
            </a>

            @if ($authenticated && $slug)
                <nav class="portal-nav" aria-label="Navegação do portal">
                    <a href="{{ route('portal.dashboard', $slug) }}"
                       class="portal-nav-link @if (request()->routeIs('portal.dashboard')) is-active @endif">
                        <i class="fas fa-calendar-check" aria-hidden="true"></i>
                        <span>Meus agendamentos</span>
                    </a>
                    <!-- <a href="{{ route('portal.recurrence.index', $slug) }}"
                       class="portal-nav-link @if (request()->routeIs('portal.recurrence.*')) is-active @endif">
                        <i class="fas fa-repeat" aria-hidden="true"></i>
                        <span>Recorrência</span>
                    </a> -->
                    <a href="{{ route('portal.appointments.create', $slug) }}"
                       class="portal-nav-link portal-nav-cta"
                       data-portal-booking-open
                       data-booking-url="{{ route('portal.appointments.create', $slug) }}">
                        <i class="fas fa-plus" aria-hidden="true"></i>
                        <span>Novo agendamento</span>
                    </a>
                    <form method="POST" action="{{ route('portal.logout', $slug) }}" class="portal-logout">
                        @csrf
                        <button type="submit" class="portal-nav-link" title="Sair do portal">
                            <i class="fas fa-arrow-right-from-bracket" aria-hidden="true"></i>
                            <span>Sair</span>
                        </button>
                    </form>
                </nav>
            @endif
        </header>

        <main class="portal-container">
            @if (session('portal_status'))
                <div class="portal-alert portal-alert-success" role="status">
                    <i class="fas fa-circle-check" aria-hidden="true"></i>
                    <span>{{ session('portal_status') }}</span>
                </div>
            @endif

            @if (session('portal_error'))
                <div class="portal-alert portal-alert-danger" role="alert">
                    <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                    <span>{{ session('portal_error') }}</span>
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="portal-footer">
            <span>{{ $shopName }} · Portal do Cliente</span>
            @if (filled($barbershop?->phone))
                <a href="tel:{{ preg_replace('/\D+/', '', $barbershop->phone) }}">
                    <i class="fas fa-phone" aria-hidden="true"></i> {{ $barbershop->phone }}
                </a>
            @endif
        </footer>
    </div>

    @if ($authenticated && $slug)
        <div class="modal fade portal-booking-modal" id="portalBookingModal" tabindex="-1"
             aria-labelledby="portalBookingModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="portalBookingModalLabel">
                            <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                            Agendamento
                        </h2>
                        <button type="button" class="btn-close" data-portal-modal-close aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body" data-portal-booking-body>
                        <div class="portal-modal-loading" role="status">
                            <span class="portal-spinner" aria-hidden="true"></span>
                            Carregando horários...
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @stack('scripts')
</body>
</html>
