import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

export default class extends Controller {
    async save() {
        const root = this.element.closest('[data-controller~="live"]');
        const component = await getComponent(root);

        // String() evita el typecast JSON de Stimulus: "true"/"false" llegarían
        // al servidor como bool y PHP los coercionaría a "1"/"".
        await component.action('save', {
            key: this.element.dataset.settingKey,
            value: String(this.element.value),
        });

        // El tema lo escribe el servidor en <html>, fuera del componente que se acaba de redibujar.
        if (this.element.dataset.settingKey === 'display.theme') {
            window.location.reload();
        }
    }
}
