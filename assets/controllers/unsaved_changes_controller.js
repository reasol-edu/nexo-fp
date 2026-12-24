import { Controller } from '@hotwired/stimulus';

// Avisa antes de abandonar la página (cerrar la pestaña, recargar o seguir un enlace) si el formulario tiene cambios
// sin guardar. No avisa si no se ha tocado nada, si se ha dejado como estaba ni al enviarlo.
// Uso: <form data-controller="unsaved-changes">
export default class extends Controller {
    connect() {
        this.touched = false;
        this.submitting = false;
        // Los desplegables y el editor con formato ajustan sus campos al iniciarse, y tardan lo que tarde en cargarse su
        // código: se compara con el estado que había justo antes de la primera pulsación o clic.
        this.snapshot = null;
        this.element.addEventListener('pointerdown', this.takeSnapshot, { capture: true });
        this.element.addEventListener('keydown', this.takeSnapshot, { capture: true });
        this.element.addEventListener('input', this.markTouched);
        this.element.addEventListener('change', this.markTouched);
        this.element.addEventListener('submit', this.onSubmit);
        window.addEventListener('beforeunload', this.onBeforeUnload);
    }

    disconnect() {
        this.element.removeEventListener('pointerdown', this.takeSnapshot, { capture: true });
        this.element.removeEventListener('keydown', this.takeSnapshot, { capture: true });
        this.element.removeEventListener('input', this.markTouched);
        this.element.removeEventListener('change', this.markTouched);
        this.element.removeEventListener('submit', this.onSubmit);
        window.removeEventListener('beforeunload', this.onBeforeUnload);
    }

    serialize() {
        return JSON.stringify([...new FormData(this.element).entries()].map(([name, value]) => [
            name,
            value instanceof File ? `${value.name}:${value.size}` : value,
        ]));
    }

    takeSnapshot = () => {
        this.snapshot ??= this.serialize();
    };

    markTouched = () => {
        this.touched = true;
    };

    onSubmit = (event) => {
        // Otro controlador puede cancelar el envío: se espera a que terminen todos.
        setTimeout(() => {
            if (!event.defaultPrevented) {
                this.submitting = true;
            }
        });
    };

    onBeforeUnload = (event) => {
        if (!this.submitting && this.touched && this.snapshot !== null && this.serialize() !== this.snapshot) {
            event.preventDefault();
        }
    };
}
