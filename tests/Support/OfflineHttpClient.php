<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;

/** Un servidor sin salida a Internet: toda petición falla. */
final class OfflineHttpClient extends MockHttpClient
{
    public function __construct()
    {
        parent::__construct(static fn () => throw new TransportException('Sin red en los tests.'));
    }
}
