@php
    $isReschedule = $reschedule !== null;
@endphp

<x-portal-layout :title="$isReschedule ? 'Reagendar agendamento' : 'Novo agendamento'" :authenticated="true">
    @include('portal._book')
</x-portal-layout>
