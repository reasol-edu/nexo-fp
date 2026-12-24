import { Controller } from '@hotwired/stimulus';

// Muestra el nombre del fichero elegido en un campo de fichero oculto tras un botón propio.
// Uso: <input type="file" data-controller="filename" data-filename-output-value="id-del-texto">
export default class extends Controller {
    static values = { output: String };

    connect() {
        this.output = document.getElementById(this.outputValue);
        this.placeholder = this.output?.textContent ?? '';
        this.element.addEventListener('change', this.show);
    }

    disconnect() {
        this.element.removeEventListener('change', this.show);
    }

    show = () => {
        if (this.output) {
            this.output.textContent = this.element.files[0]?.name ?? this.placeholder;
        }
    };
}
