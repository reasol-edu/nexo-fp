<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Averigua si hay una versión publicada más reciente que la instalada, para avisar a los administradores globales.
 *
 * Consulta las releases de GitHub desde el servidor con un tiempo máximo corto. El resultado se guarda en caché (24 horas,
 * o 1 si falló) para que un servidor sin salida a Internet no espere en cada carga. No envía ningún dato de la
 * instalación, y de la respuesta solo usa el número de versión. El ajuste global `updates.check_enabled` la desactiva.
 */
class LatestReleaseChecker
{
    public const string SETTING = 'updates.check_enabled';

    private const string CACHE_KEY = 'latest_release';
    private const int TTL_OK       = 86400;
    private const int TTL_FAILURE  = 3600;
    private const float TIMEOUT    = 3.0;

    public function __construct(
        private readonly HttpClientInterface $client,
        #[Autowire(service: 'app.update_check')]
        private readonly CacheInterface $cache,
        private readonly AppSettingsInterface $settings,
        #[Autowire('%app.repository%')]
        private readonly string $repository,
        #[Autowire('%app.version%')]
        private readonly string $currentVersion,
    ) {}

    /** @return array{version: string, url: string}|null null si no hay ninguna más reciente o no se sabe */
    public function newer(): ?array
    {
        // Sin la definición del ajuste (base de datos sin migrar) se comprueba, que es el valor por defecto.
        if ($this->settings->getGlobal(self::SETTING) === false) {
            return null;
        }

        /** @var string|null $tag */
        $tag = $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): ?string {
            $tag = $this->fetchTag();
            $item->expiresAfter($tag === null ? self::TTL_FAILURE : self::TTL_OK);

            return $tag;
        });

        if ($tag === null || !version_compare(ltrim($tag, 'v'), $this->currentVersion, '>')) {
            return null;
        }

        // La dirección se construye aquí en vez de tomarla de la respuesta: siempre lleva al repositorio del proyecto.
        return ['version' => ltrim($tag, 'v'), 'url' => $this->repository . '/releases/tag/' . $tag];
    }

    private function fetchTag(): ?string
    {
        try {
            $data = $this->client->request('GET', str_replace('https://github.com/', 'https://api.github.com/repos/', $this->repository) . '/releases/latest', [
                'headers'      => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'Nexo-FP'],
                'timeout'      => self::TIMEOUT,
                'max_duration' => self::TIMEOUT + 1,
            ])->toArray();
        } catch (\Throwable) {
            return null;
        }

        $tag = $data['tag_name'] ?? null;

        return \is_string($tag) && preg_match('/^v?\d+\.\d+\.\d+$/D', $tag) === 1 ? $tag : null;
    }
}
