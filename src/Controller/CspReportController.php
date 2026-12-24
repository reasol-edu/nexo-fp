<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\ContentSecurityPolicy;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Donde los navegadores avisan de lo que la Content-Security-Policy habría bloqueado ({@see ContentSecurityPolicy}). Se
 * apunta en el canal «csp» del registro. Es pública (un aviso puede venir de la página de acceso), siempre responde 204
 * y está limitada por dirección y tamaño para que no sirva para llenar el registro.
 */
final class CspReportController
{
    private const int MAX_BYTES = 16384;

    public function __construct(
        #[Target('cspLogger')]
        private readonly LoggerInterface $logger,
        #[Target('csp_report.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {}

    #[Route(ContentSecurityPolicy::REPORT_PATH, name: 'app_csp_report', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        if ($this->limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            $body   = json_decode(substr($request->getContent(), 0, self::MAX_BYTES), true);
            $report = \is_array($body) ? ($body['csp-report'] ?? null) : null;
            if (\is_array($report)) {
                $this->logger->warning('La CSP bloquearía {blocked} ({directive}) en {page}', [
                    'blocked'   => self::field($report, 'blocked-uri'),
                    'directive' => self::field($report, 'violated-directive'),
                    'page'      => self::field($report, 'document-uri'),
                    'source'    => self::field($report, 'source-file') . ':' . self::field($report, 'line-number'),
                ]);
            }
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Sin la parte `?…` de las direcciones: puede llevar un token o un texto buscado, y no hace falta en el registro.
     *
     * @param array<mixed> $report
     */
    private static function field(array $report, string $name): string
    {
        $value = $report[$name] ?? '';

        return \is_scalar($value) ? mb_substr(explode('?', (string) $value, 2)[0], 0, 300) : '';
    }
}
