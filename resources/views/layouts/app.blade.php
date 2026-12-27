<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Panel') - CONECULTA</title>
    @include('layouts.tailwind')
    @vite(['resources/js/app.js'])
</head>
<body>
    @php
        $rol = auth()->user()->rol;
        $seccionesOcultas = config('visibilidad.ocultas', []);
        // Permisos por área: un administrador que no es el general solo ve
        // en el menú las áreas que tiene marcadas.
        $permisos = app(\App\Services\PermisoAreaService::class);
        $puede = fn (string $area) => $permisos->tieneArea(auth()->user(), $area);
        $esGeneral = $permisos->esGeneral(auth()->user());
        // Secciones del director que el administrador solo consulta: ruta => [área, texto].
        $consultaAdmin = [
            'cursos.index' => ['cursos', 'Cursos'],
            'maestros.index' => ['maestros', 'Maestros'],
            'tutores.index' => ['tutores', 'Tutores'],
            'alumnos.index' => ['alumnos', 'Alumnos'],
            'inscripciones.index' => ['inscripciones', 'Inscripciones'],
            'pagos.index' => ['pagos', 'Pagos'],
            'constancias.index' => ['constancias', 'Reconocimientos'],
            'asistencia.index' => ['asistencia', 'Asistencia'],
        ];
    @endphp
    <div class="app">
        <div id="sidebar-backdrop" class="sidebar-backdrop hidden" onclick="cerrarMenu()"></div>
        <aside class="sidebar" id="sidebar">
            <div class="sidebar__marca">
                <strong>CONECULTA</strong>
                <span class="sidebar__siglas">SIGREC</span>
                <span>Sistema Integral de Gestión de Recintos Culturales</span>
            </div>

            <div class="sidebar__usuario">
                {{ auth()->user()->nombre }} {{ auth()->user()->apellido }}
                <div><span class="rol">{{ $rol }}</span></div>
            </div>

            <nav>
                <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'activo' : '' }}">Inicio</a>

                @if ($rol === 'ADMINISTRADOR')
                    <div class="grupo-titulo">Institución</div>
                    @if ($puede('casas'))
                        <a href="{{ route('casas.index') }}" class="{{ request()->routeIs('casas.*') ? 'activo' : '' }}">Casas de cultura</a>
                    @endif
                    @if ($puede('directores'))
                        <a href="{{ route('directores.index') }}" class="{{ request()->routeIs('directores.*') ? 'activo' : '' }}">Directores</a>
                    @endif
                    @if ($esGeneral)
                        <a href="{{ route('administradores.index') }}" class="{{ request()->routeIs('administradores.*') ? 'activo' : '' }}">Administradores</a>
                    @endif
                    @if ($puede('modificaciones'))
                        <a href="{{ route('modificaciones.index') }}" class="{{ request()->routeIs('modificaciones.*') ? 'activo' : '' }}">Historial de cambios</a>
                    @endif

                    @php
                        $consultas = array_filter($consultaAdmin, fn ($datos) => $puede($datos[0]) && ! in_array($datos[0], $seccionesOcultas));
                    @endphp
                    @if ($consultas)
                        <div class="grupo-titulo">Consulta</div>
                        @foreach ($consultas as $ruta => [$area, $texto])
                            <a href="{{ route($ruta) }}" class="{{ request()->routeIs(\Illuminate\Support\Str::before($ruta, '.').'.*') ? 'activo' : '' }}">{{ $texto }}</a>
                        @endforeach
                    @endif
                @endif

                @if ($rol === 'DIRECTOR')
                    <div class="grupo-titulo">Operación</div>
                    <a href="{{ route('cursos.index') }}" class="{{ request()->routeIs('cursos.*') ? 'activo' : '' }}">Cursos</a>
                    <a href="{{ route('maestros.index') }}" class="{{ request()->routeIs('maestros.*') ? 'activo' : '' }}">Maestros</a>
                    <a href="{{ route('tutores.index') }}" class="{{ request()->routeIs('tutores.*') ? 'activo' : '' }}">Tutores</a>
                    <a href="{{ route('alumnos.index') }}" class="{{ request()->routeIs('alumnos.*') ? 'activo' : '' }}">Alumnos</a>
                    @unless (in_array('inscripciones', $seccionesOcultas))
                        <a href="{{ route('inscripciones.index') }}" class="{{ request()->routeIs('inscripciones.*') ? 'activo' : '' }}">Inscripciones</a>
                    @endunless
                    @unless (in_array('pagos', $seccionesOcultas))
                        <a href="{{ route('pagos.index') }}" class="{{ request()->routeIs('pagos.*') ? 'activo' : '' }}">Pagos</a>
                    @endunless
                    @unless (in_array('constancias', $seccionesOcultas))
                        <a href="{{ route('constancias.index') }}" class="{{ request()->routeIs('constancias.*') ? 'activo' : '' }}">Reconocimientos</a>
                    @endunless
                    @unless (in_array('asistencia', $seccionesOcultas))
                        <a href="{{ route('asistencia.index') }}" class="{{ request()->routeIs('asistencia.*') ? 'activo' : '' }}">Asistencia</a>
                    @endunless
                @endif

                @if ($rol === 'MAESTRO')
                    <div class="grupo-titulo">Mis cursos</div>
                    <a href="{{ route('cursos.index') }}" class="{{ request()->routeIs('cursos.*') ? 'activo' : '' }}">Mis cursos</a>
                    @unless (in_array('asistencia', $seccionesOcultas))
                        <a href="{{ route('asistencia.index') }}" class="{{ request()->routeIs('asistencia.*') ? 'activo' : '' }}">Tomar asistencia</a>
                    @endunless
                    <a href="{{ route('alumnos.index') }}" class="{{ request()->routeIs('alumnos.*') ? 'activo' : '' }}">Mis alumnos</a>
                @endif

                @if ($rol === 'ALUMNO')
                    <div class="grupo-titulo">Mi actividad</div>
                    <a href="{{ route('cursos.index') }}" class="{{ request()->routeIs('cursos.*') ? 'activo' : '' }}">Catálogo de cursos</a>
                    @unless (in_array('inscripciones', $seccionesOcultas))
                        <a href="{{ route('inscripciones.index') }}" class="{{ request()->routeIs('inscripciones.*') ? 'activo' : '' }}">Mis inscripciones</a>
                    @endunless
                    @unless (in_array('pagos', $seccionesOcultas))
                        <a href="{{ route('pagos.index') }}" class="{{ request()->routeIs('pagos.*') ? 'activo' : '' }}">Mis pagos</a>
                    @endunless
                    @unless (in_array('constancias', $seccionesOcultas))
                        <a href="{{ route('constancias.index') }}" class="{{ request()->routeIs('constancias.*') ? 'activo' : '' }}">Mis reconocimientos</a>
                    @endunless
                @endif

                @unless (in_array('estadisticas', $seccionesOcultas))
                    @if ($rol === 'ADMINISTRADOR' && $puede('estadisticas'))
                        <div class="grupo-titulo">Reportes</div>
                        <a href="{{ route('estadisticas.index') }}" class="{{ request()->routeIs('estadisticas.*') ? 'activo' : '' }}">Estadísticas</a>
                    @elseif ($rol === 'DIRECTOR')
                        <div class="grupo-titulo">Reportes</div>
                        <a href="{{ route('estadisticas.index') }}" class="{{ request()->routeIs('estadisticas.*') ? 'activo' : '' }}">Estadísticas de mi casa</a>
                    @endif
                @endunless
            </nav>

            <div class="sidebar__salir">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Cerrar sesión</button>
                </form>
            </div>
        </aside>

        <div class="main">
            <div class="topbar">
                <div class="flex items-center gap-3">
                    <button type="button" class="topbar__menu-btn" onclick="abrirMenu()" aria-label="Abrir menú">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <h1>@yield('titulo', 'Panel')</h1>
                </div>
                <img src="{{ asset('images/logo-coneculta.png') }}" alt="Consejo Estatal para las Culturas y las Artes de Chiapas" class="topbar__logo">
            </div>
            <div class="contenido">
                @if (session('exito'))
                    <div class="alerta alerta--exito">{{ session('exito') }}</div>
                @endif
                @if (session('error'))
                    <div class="alerta alerta--error">{{ session('error') }}</div>
                @endif
                @if ($errors->any() && !$errors->has('login'))
                    <div class="alerta alerta--error">
                        <ul class="lista-errores">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('contenido')
            </div>
        </div>
    </div>

    <script>
        function abrirMenu() {
            document.getElementById('sidebar').style.transform = 'translateX(0px)';
            document.getElementById('sidebar-backdrop').classList.remove('hidden');
        }
        function cerrarMenu() {
            document.getElementById('sidebar').style.transform = '';
            document.getElementById('sidebar-backdrop').classList.add('hidden');
        }
        document.querySelectorAll('#sidebar nav a').forEach(function (enlace) {
            enlace.addEventListener('click', cerrarMenu);
        });
    </script>
</body>
</html>
