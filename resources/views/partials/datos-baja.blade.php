{{-- Estado de la persona y, si está dada de baja, fecha y motivo. Recibe $persona (App\Support\Persona). --}}
@php $registro = $persona->registroEstado(); @endphp
<p><strong>Estado:</strong> <x-estado-persona :estado="$persona->estado()" /></p>
@if (! $persona->estaActiva())
    <p><strong>Fecha de baja:</strong> {{ $registro->fecha_baja?->format('d/m/Y H:i') ?? '—' }}</p>
    <p><strong>Motivo de la baja:</strong> {{ $registro->motivo_baja ?: '—' }}</p>
@endif
