<?php

/*
|--------------------------------------------------------------------------
| Secciones ocultas temporalmente
|--------------------------------------------------------------------------
|
| Cualquier clave listada aquí queda completamente inaccesible (404, como
| si la ruta no existiera) para todos los roles, tanto en el panel web
| como en la API, y su enlace desaparece del menú lateral.
|
| Para volver a hacer visible una sección, simplemente quita su clave de
| este arreglo.
|
*/

return [
    'ocultas' => [
        'inscripciones',
        'pagos',
        'constancias',
        'asistencia',
        'estadisticas',
    ],
];
