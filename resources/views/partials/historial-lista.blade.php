{{--
    Una lista del historial de una persona (cambios, inscripciones, pagos o
    reconocimientos). Se usa en la ficha ($pdf = false, paginada) y en el PDF.
--}}
@php
    $fecha = fn ($valor, $conHora = false) => $valor ? \Illuminate\Support\Carbon::parse($valor)->format($conHora ? 'd/m/Y H:i' : 'd/m/Y') : '—';
    $alumnoDe = fn ($inscripcion) => $inscripcion?->alumno?->usuario?->nombreCompleto() ?? '—';
    $registros = $seccion['registros'];
@endphp
<h3 style="font-size:14px;margin:18px 0 8px;color:#4d1620;">{{ $seccion['titulo'] }}</h3>
@if ($registros->isEmpty())
    <p class="texto-suave" style="font-size:13px;">Sin registros{{ $pdf ? '' : ' en este periodo' }}.</p>
@else
    <div class="{{ $pdf ? '' : 'tabla-wrap' }}">
        <table class="{{ $pdf ? 'tabla' : '' }}">
            @switch($seccion['tipo'])
                @case('cambios')
                    <thead><tr><th>Fecha</th><th>Acción</th><th>Sección</th><th>Descripción</th><th>Quién</th></tr></thead>
                    <tbody>
                        @foreach ($registros as $m)
                            <tr>
                                <td style="white-space:nowrap;">{{ $fecha($m->fecha_hora, true) }}</td>
                                <td>{{ $m->accion }}</td>
                                <td>{{ $m->entidad }}</td>
                                <td>{{ $m->descripcion }}</td>
                                <td>{{ $m->nombreDeQuienLoHizo() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    @break
                @case('inscripciones')
                    <thead><tr><th>Fecha</th><th>Folio</th><th>Curso</th><th>Casa de cultura</th></tr></thead>
                    <tbody>
                        @foreach ($registros as $i)
                            <tr>
                                <td style="white-space:nowrap;">{{ $fecha($i->fecha_inscripcion) }}</td>
                                <td>{{ $i->numero_folio ?: '—' }}</td>
                                <td>{{ $i->curso?->nombre_curso ?? '—' }}</td>
                                <td>{{ $i->curso?->casaCultura?->nombre ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    @break
                @case('pagos')
                    <thead><tr><th>Fecha</th><th>Alumno</th><th>Curso</th><th>Monto</th><th>Recibo</th><th>Recibió</th></tr></thead>
                    <tbody>
                        @foreach ($registros as $p)
                            <tr>
                                <td style="white-space:nowrap;">{{ $fecha($p->fecha_pago) }}</td>
                                <td>{{ $alumnoDe($p->inscripcion) }}</td>
                                <td>{{ $p->inscripcion?->curso?->nombre_curso ?? '—' }}</td>
                                <td style="white-space:nowrap;">${{ number_format((float) $p->monto, 2) }}</td>
                                <td>{{ $p->numero_recibo ?: '—' }}</td>
                                <td>{{ $p->nombreDeQuienLoHizo() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td colspan="3" style="text-align:right;"><strong>Total</strong></td><td colspan="3"><strong>${{ number_format((float) $seccion['total'], 2) }}</strong></td></tr>
                    </tfoot>
                    @break
                @case('reconocimientos')
                    <thead><tr><th>Fecha</th><th>Alumno</th><th>Curso</th><th>Código</th><th>Firmó</th></tr></thead>
                    <tbody>
                        @foreach ($registros as $c)
                            <tr>
                                <td style="white-space:nowrap;">{{ $fecha($c->fecha_emision) }}</td>
                                <td>{{ $alumnoDe($c->inscripcion) }}</td>
                                <td>{{ $c->inscripcion?->curso?->nombre_curso ?? '—' }}</td>
                                <td>{{ $c->codigo_verificacion ?: '—' }}</td>
                                <td>{{ $c->nombreDeQuienLoHizo() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    @break
            @endswitch
        </table>
    </div>
    @if (! $pdf && $registros instanceof \Illuminate\Contracts\Pagination\Paginator && $registros->hasPages())
        <div class="paginacion">{{ $registros->links() }}</div>
    @endif
@endif
