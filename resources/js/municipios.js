// Lista de municipios con cuadro de búsqueda (componente <x-select-municipio>).
// Tom Select busca sin importar acentos ni mayúsculas ("comitan" encuentra
// "Comitán de Domínguez") y no permite escribir valores fuera de la lista.
import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.css';
import '../css/select-municipio.css';

export function iniciarSelectMunicipio(raiz = document) {
    raiz.querySelectorAll('select[data-select-municipio]').forEach((select) => {
        if (select.tomselect) {
            return;
        }

        const sinResultados = select.dataset.sinResultados || 'No se encontró ningún municipio';

        new TomSelect(select, {
            // La opción vacía hace de "sin municipio" y no aparece en la lista.
            create: false,
            maxOptions: null,
            placeholder: select.dataset.placeholder || '',
            searchField: ['text'],
            // Los resultados siguen el orden alfabético de la lista.
            sortField: [{ field: '$order' }],
            // Cuadro de búsqueda dentro de la lista y botón para quitar el municipio.
            plugins: ['dropdown_input', 'clear_button'],
            render: {
                no_results: () => {
                    const div = document.createElement('div');
                    div.className = 'no-results';
                    div.textContent = sinResultados;
                    return div;
                },
            },
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => iniciarSelectMunicipio());
} else {
    iniciarSelectMunicipio();
}
