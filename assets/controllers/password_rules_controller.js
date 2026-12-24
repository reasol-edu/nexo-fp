import { Controller } from '@hotwired/stimulus';

// Marca qué requisitos cumple la contraseña mientras se escribe (App\Service\PasswordPolicy; el servidor decide siempre).
// Los requisitos llevan data-rule: length, username o match. Ver templates/security/_password_rules.html.twig.
export default class extends Controller {
    static targets = ['rule', 'status'];
    static values  = { input: String, confirm: String, min: Number, username: String, metText: String, pendingText: String };

    connect() {
        this.input   = document.getElementById(this.inputValue);
        this.confirm = document.getElementById(this.confirmValue);
        this.input?.addEventListener('input', this.refresh);
        this.confirm?.addEventListener('input', this.refresh);
        this.refresh();
    }

    disconnect() {
        this.input?.removeEventListener('input', this.refresh);
        this.confirm?.removeEventListener('input', this.refresh);
    }

    refresh = () => {
        const password = this.input?.value ?? '';
        const username = this.usernameValue.toLowerCase();
        const checks = {
            length: [...password].length >= this.minValue,
            // Como en el servidor, un nombre de usuario de menos de tres letras no cuenta.
            username: password !== '' && (username.length < 3 || !password.toLowerCase().includes(username)),
            match: password !== '' && password === (this.confirm?.value ?? ''),
        };
        this.ruleTargets.forEach((rule) => {
            const met = checks[rule.dataset.rule];
            rule.classList.toggle('is-met', met);
            rule.querySelector('.sr-only').textContent = met ? this.metTextValue : this.pendingTextValue;
        });
    };
}
