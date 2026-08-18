<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión - CONECULTA</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <div class="pagina-login">
        <div class="login-caja">
            <h1>CONECULTA</h1>
            <p class="subtitulo">Sistema de administración de cursos artísticos</p>

            @if ($errors->any())
                <div class="alerta alerta--error">
                    <ul class="lista-errores">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('login.intentar') }}">
                @csrf
                <div class="form-grupo">
                    <label for="login">Usuario o correo electrónico</label>
                    <input type="text" id="login" name="login" value="{{ old('login') }}" autofocus required>
                </div>
                <div class="form-grupo">
                    <label for="contrasena">Contraseña</label>
                    <input type="password" id="contrasena" name="contrasena" required>
                </div>
                <div class="form-grupo">
                    <label><input type="checkbox" name="recordar" value="1" style="width:auto;display:inline-block;vertical-align:middle;margin-right:6px;"> Recordarme</label>
                </div>
                <button type="submit" class="btn">Ingresar</button>
            </form>
        </div>
    </div>
</body>
</html>
