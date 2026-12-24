/*
 * Resuelve el tema elegido (<html data-theme="system|light|dark">, ajuste display.theme) en data-theme-applied, que es lo que miran los
 * estilos. «system» sigue al dispositivo, también si cambia con la página abierta. Se carga sin diferir para que lo primero que se pinta
 * ya tenga el tema correcto.
 */
(function () {
    const root = document.documentElement;
    const device = window.matchMedia('(prefers-color-scheme: dark)');
    const apply = () => {
        const { theme } = root.dataset;
        root.dataset.themeApplied = theme === 'dark' || (theme === 'system' && device.matches) ? 'dark' : 'light';
    };

    apply();
    device.addEventListener('change', apply);
}());
