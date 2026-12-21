<script src="https://cdn.tailwindcss.com"></script>
<script>
    tailwind.config = {
        theme: {
            extend: {
                colors: {
                    primario: '#6b1f2a',
                    'primario-oscuro': '#4d1620',
                    secundario: '#b8860b',
                    fondo: '#f4f3f1',
                    borde: '#e2e0dc',
                },
            },
        },
    };
</script>
<style type="text/tailwindcss">
    @layer base {
        body {
            @apply m-0 bg-fondo text-gray-800 text-[15px];
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        a { @apply text-primario no-underline; }
        a:hover { @apply underline; }
        input, select, textarea {
            @apply w-full px-3 py-2.5 border border-borde rounded-lg text-sm bg-white text-gray-800;
            font-family: inherit;
        }
        input:focus, select:focus, textarea:focus {
            @apply outline-none border-primario ring-4 ring-primario/10;
        }
        table { @apply w-full border-collapse bg-white text-sm; }
        th, td { @apply px-3.5 py-2.5 text-left border-b border-borde whitespace-nowrap; }
        th { @apply bg-[#faf8f6] text-xs uppercase tracking-wide text-gray-500; }
        tbody tr:hover { @apply bg-[#faf7f2]; }
    }

    @layer components {
        /* ---------- Layout autenticado ---------- */
        .app { @apply flex min-h-screen; }

        .sidebar {
            @apply fixed inset-y-0 left-0 z-40 w-72 max-w-[85vw] flex-shrink-0 bg-primario-oscuro text-red-50
                   flex flex-col -translate-x-full transition-transform duration-200 ease-in-out
                   md:static md:translate-x-0 md:w-64 md:max-w-none;
        }
        .sidebar__marca { @apply px-5 py-[22px] border-b border-white/10; }
        .sidebar__marca strong { @apply block text-[17px] tracking-wide; }
        .sidebar__marca span { @apply block text-xs opacity-75; }
        .sidebar__marca .sidebar__siglas { @apply mt-0.5 text-[13px] font-bold tracking-[0.2em] opacity-100 text-secundario; }

        .sidebar__usuario { @apply px-5 py-3.5 text-[13px] border-b border-white/10; }
        .sidebar__usuario .rol {
            @apply inline-block mt-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-secundario text-[#2a1f00];
        }

        .sidebar nav { @apply flex-1 py-2.5 overflow-y-auto; }
        .sidebar nav a { @apply block px-5 py-2.5 text-red-100 text-sm border-l-[3px] border-transparent no-underline; }
        .sidebar nav a:hover { @apply bg-white/5 no-underline; }
        .sidebar nav a.activo { @apply bg-white/10 border-l-secundario font-semibold text-white; }
        .sidebar nav .grupo-titulo { @apply px-5 pt-4 pb-1.5 text-[11px] uppercase tracking-wider opacity-55; }

        .sidebar__salir { @apply px-5 py-4 border-t border-white/10; }
        .sidebar__salir button {
            @apply bg-transparent border border-white/30 text-red-50 px-3.5 py-2 rounded-lg cursor-pointer w-full text-[13px];
        }
        .sidebar__salir button:hover { @apply bg-white/10; }

        .sidebar-backdrop { @apply fixed inset-0 bg-black/40 z-30 md:hidden; }

        .main { @apply flex-1 min-w-0 flex flex-col; }

        .topbar {
            @apply bg-white border-b border-borde px-4 py-3 flex items-center justify-between gap-4 flex-wrap md:px-7;
        }
        .topbar h1 { @apply m-0 text-xl; }
        .topbar__logo { @apply h-10 w-auto; }
        .topbar__menu-btn {
            @apply md:hidden inline-flex items-center justify-center w-10 h-10 rounded-lg border border-borde text-primario-oscuro;
        }

        .contenido { @apply p-4 md:p-7 flex-1; }

        /* ---------- Componentes ---------- */
        .card { @apply bg-white border border-borde rounded-lg shadow-sm p-5 mb-5; }
        .card__titulo { @apply m-0 mb-4 text-base text-primario-oscuro; }

        .grid-stats { @apply grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6; }

        .stat { @apply bg-white border border-borde border-l-4 border-l-primario rounded-lg p-4 shadow-sm; }
        .stat__valor { @apply text-[26px] font-bold text-primario-oscuro; }
        .stat__etiqueta { @apply text-[13px] text-gray-500 mt-1; }

        .barra-acciones { @apply flex flex-col sm:flex-row sm:justify-between sm:items-center mb-4 gap-3; }
        .filtros { @apply flex flex-wrap gap-2.5 items-end; }

        .tabla-wrap { @apply overflow-x-auto border border-borde rounded-lg; }

        .vacio { @apply p-8 text-center text-gray-500; }

        .badge { @apply inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold; }
        .badge--activo { @apply bg-green-50 text-green-700; }
        .badge--inactivo { @apply bg-gray-100 text-gray-600; }
        .badge--advertencia { @apply bg-amber-50 text-amber-700; }
        .badge--error { @apply bg-red-50 text-red-700; }

        .btn {
            @apply inline-block px-4 py-2 rounded-lg border border-primario bg-primario text-white text-sm cursor-pointer text-center no-underline;
        }
        .btn:hover { @apply bg-primario-oscuro border-primario-oscuro text-white no-underline; }
        .btn--secundario { @apply bg-transparent text-primario; }
        .btn--secundario:hover { @apply bg-[#f6ecea] text-primario-oscuro; }
        .btn--peligro { @apply bg-red-700 border-red-700; }
        .btn--peligro:hover { @apply bg-red-800 border-red-800; }
        .btn--pequeno { @apply px-2.5 py-1.5 text-xs; }

        .acciones { @apply flex gap-1.5 flex-wrap; }

        form.form { @apply max-w-[640px]; }
        .form--ancho { @apply max-w-none; }
        .form-fila { @apply grid grid-cols-1 sm:grid-cols-2 gap-3.5; }
        .form-grupo { @apply mb-4; }
        .form-grupo label { @apply block text-[13px] font-semibold mb-1.5 text-gray-800; }
        .form-grupo .ayuda { @apply text-xs text-gray-500 mt-1; }

        .error { @apply text-red-700 text-xs mt-1; }

        .alerta { @apply px-4 py-3 rounded-lg mb-4 text-sm; }
        .alerta--exito { @apply bg-green-50 text-green-700 border border-green-200; }
        .alerta--error { @apply bg-red-50 text-red-700 border border-red-200; }

        .lista-errores { @apply m-0 pl-4; }

        .texto-suave { @apply text-gray-500; }

        /* ---------- Login ---------- */
        .pagina-login {
            @apply min-h-screen flex items-center justify-center p-5 bg-gradient-to-br from-primario-oscuro via-primario to-secundario;
        }
        .login-caja { @apply bg-white rounded-xl shadow-2xl p-9 w-full max-w-[380px]; }
        .login-caja h1 { @apply m-0 mb-1 text-xl text-primario-oscuro; }
        .login-caja p.subtitulo { @apply m-0 mb-6 text-gray-500 text-[13px]; }
        .login-caja .btn { @apply w-full py-2.5 mt-2; }
        .login-caja .demo { @apply mt-5 pt-4 border-t border-borde text-xs text-gray-500; }

        /* ---------- utilidades ---------- */
        .doc-links a { @apply inline-block mr-2.5 mb-1.5 text-[13px]; }
        .paginacion { @apply mt-4; }

        .solo-imprimir { @apply hidden; }
    }

    @media print {
        .sidebar, .sidebar-backdrop, .topbar, .no-imprimir { display: none !important; }
        .main, .contenido { display: block !important; padding: 0 !important; margin: 0 !important; }
        .app { display: block !important; }
        .card { box-shadow: none !important; border: 1px solid #ccc !important; break-inside: avoid; }
        .solo-imprimir { display: block !important; }
        .encabezado-impresion { text-align: center; margin-bottom: 20px; }
        .encabezado-impresion img { max-width: 220px; width: 100%; height: auto; margin: 0 auto 8px; }
        .encabezado-impresion h1 { font-size: 18px; color: #6b1f2a; margin: 4px 0; }
        .encabezado-impresion p { font-size: 12px; color: #555; margin: 2px 0; }
    }
</style>
