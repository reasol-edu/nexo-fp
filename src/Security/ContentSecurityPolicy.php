<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * La Content-Security-Policy completa de las páginas, de momento solo en observación (SecurityHeadersSubscriber la envía
 * como Report-Only): el navegador no bloquea nada y avisa a /csp-report de lo que habría bloqueado. Cuando los avisos
 * estén limpios se puede hacer obligatoria.
 *
 * Scripts: solo los que llevan el nonce de esta petición (`csp_nonce()` en Twig) y los que ellos cargan. Estilos: los
 * propios y los incrustados, porque el editor, los desplegables y los Live Components escriben atributos `style`, que un
 * nonce no cubre. Conexiones: la aplicación y el hub de Mercure, que puede estar en otro dominio.
 */
final class ContentSecurityPolicy
{
    public const string REPORT_PATH = '/csp-report';

    private const string NONCE_ATTRIBUTE = '_csp_nonce';

    public function __construct(
        private readonly RequestStack $requests,
        #[Autowire('%env(MERCURE_PUBLIC_URL)%')]
        private readonly string $mercurePublicUrl,
    ) {}

    /** El de esta petición, siempre el mismo; vacío fuera de una petición (un comando que genera un correo). */
    public function nonce(): string
    {
        $request = $this->requests->getMainRequest();
        if ($request === null) {
            return '';
        }

        $nonce = $request->attributes->get(self::NONCE_ATTRIBUTE);
        if (!\is_string($nonce)) {
            $nonce = bin2hex(random_bytes(16));
            $request->attributes->set(self::NONCE_ATTRIBUTE, $nonce);
        }

        return $nonce;
    }

    public function header(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-" . $this->nonce() . "' 'strict-dynamic'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            trim("connect-src 'self' " . $this->mercureOrigin()),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            'report-uri ' . self::REPORT_PATH,
        ]);
    }

    /** Vacío si el hub se sirve desde la propia aplicación (una ruta sin dominio). */
    private function mercureOrigin(): string
    {
        $url = parse_url($this->mercurePublicUrl);
        if (!isset($url['scheme'], $url['host'])) {
            return '';
        }

        return $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
    }
}
