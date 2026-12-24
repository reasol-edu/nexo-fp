<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\AppSettingsInterface;
use App\Service\LatestReleaseChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class LatestReleaseCheckerTest extends TestCase
{
    /** @param array{version: string, url: string}|null $expected */
    #[DataProvider('releases')]
    public function testOnlyAValidNewerReleaseIsReported(string $body, int $status, ?array $expected): void
    {
        $client  = new MockHttpClient(static fn () => new MockResponse($body, ['http_code' => $status]));
        $checker = $this->checker($client);

        self::assertSame($expected, $checker->newer());
        self::assertSame($expected, $checker->newer());
        self::assertSame(1, $client->getRequestsCount(), 'el resultado se guarda, también si falla');
    }

    /** @return iterable<string, array{string, int, array{version: string, url: string}|null}> */
    public static function releases(): iterable
    {
        $newer = ['version' => '2.10.0', 'url' => 'https://github.com/org/app/releases/tag/v2.10.0'];

        yield 'más reciente'     => ['{"tag_name":"v2.10.0","html_url":"https://evil.example/"}', 200, $newer];
        yield 'la instalada'     => ['{"tag_name":"v2.9.0"}', 200, null];
        yield 'anterior'         => ['{"tag_name":"v2.8.9"}', 200, null];
        yield 'etiqueta extraña' => ['{"tag_name":"v3.0.0/../../x"}', 200, null];
        yield 'límite superado'  => ['{"message":"rate limit"}', 403, null];
        yield 'no es JSON'       => ['<html>', 200, null];
    }

    public function testTheRequestSaysNothingAboutTheInstallation(): void
    {
        $seen   = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen = [$method, $url, implode("\n", $options['headers']), $options['body'] ?? ''];

            return new MockResponse('{"tag_name":"v2.9.0"}');
        });
        $this->checker($client)->newer();

        self::assertSame(['GET', 'https://api.github.com/repos/org/app/releases/latest'], [$seen[0], $seen[1]]);
        self::assertStringContainsString("User-Agent: Nexo-FP", $seen[2]);
        self::assertStringNotContainsString('2.9.0', $seen[2]);
        self::assertSame('', $seen[3]);
    }

    public function testTheSettingPreventsAnyRequest(): void
    {
        $client = new MockHttpClient(static fn () => new MockResponse('{"tag_name":"v9.0.0"}'));

        self::assertNull($this->checker($client, false)->newer());
        self::assertSame(0, $client->getRequestsCount());
    }

    private function checker(MockHttpClient $client, ?bool $enabled = true): LatestReleaseChecker
    {
        $settings = self::createStub(AppSettingsInterface::class);
        $settings->method('getGlobal')->willReturn($enabled);

        return new LatestReleaseChecker($client, new ArrayAdapter(), $settings, 'https://github.com/org/app', '2.9.0');
    }
}
