<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Security\ContentSecurityPolicy;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/** La política completa sale en observación, y las páginas ya la cumplen: todo script lleva su nonce y nada viene de fuera. */
final class ContentSecurityPolicyTest extends ControllerTestCase
{
    public function testEveryScriptOfThePageCarriesTheNonceOfItsRequest(): void
    {
        $nonces = [];
        foreach ([1, 2] as $visit) {
            $crawler = $this->client->request('GET', '/login');
            $header  = (string) $this->client->getResponse()->headers->get('Content-Security-Policy-Report-Only');
            self::assertSame(1, preg_match("/script-src 'self' 'nonce-([0-9a-f]{32})' 'strict-dynamic'/", $header, $m));
            self::assertStringContainsString('report-uri /csp-report', $header);
            $nonces[$visit] = $m[1];

            $scripts = $crawler->filter('script');
            self::assertGreaterThan(0, $scripts->count());
            foreach ($scripts as $script) {
                self::assertSame($m[1], $script->getAttribute('nonce'));
            }
        }
        self::assertNotSame($nonces[1], $nonces[2], 'uno nuevo en cada petición');
    }

    /** Sin `es-module-shims` en importmap.php, AssetMapper lo carga de ga.jspm.io. */
    public function testNoScriptOrStylesheetComesFromAnotherOrigin(): void
    {
        $crawler = $this->client->request('GET', '/login');

        foreach ([...$crawler->filter('script[src]')->extract(['src']), ...$crawler->filter('link[href]')->extract(['href'])] as $source) {
            self::assertDoesNotMatchRegularExpression('#^(https?:)?//#', $source);
        }
        self::assertStringNotContainsString('jspm.io', (string) $this->client->getResponse()->getContent());
    }

    /** Un script sin nonce o un manejador en un atributo dejarían de funcionar al hacer obligatoria la política. */
    public function testTemplatesHaveNoInlineScriptThePolicyWouldBlock(): void
    {
        $root  = \dirname(__DIR__, 3) . '/templates';
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all('/<script\b(?![^>]*csp_nonce\(\))[^>]*>|<[a-z][^<>]*\son[a-z]+\s*=\s*["\']/i', $source, $matches);
            foreach ($matches[0] as $match) {
                $found[] = substr($file->getPathname(), \strlen($root) + 1) . ': ' . substr($match, 0, 80);
            }
        }

        self::assertSame([], $found);
    }

    public function testReportsAreAcceptedWithoutLoggingInWhateverTheyBring(): void
    {
        foreach (['{"csp-report":{"document-uri":"https://nexo.test/estancias?q=x","blocked-uri":"inline"}}', 'no es JSON', '[1,2]', '{"csp-report":"x"}'] as $body) {
            $this->client->request('POST', '/csp-report', [], [], ['CONTENT_TYPE' => 'application/csp-report'], $body);
            self::assertResponseStatusCodeSame(204);
        }
    }

    public function testAMercureHubInAnotherDomainCanBeReached(): void
    {
        $requests = new RequestStack([new Request()]);

        self::assertStringContainsString("connect-src 'self' https://hub.example.org:3000;", (new ContentSecurityPolicy($requests, 'https://hub.example.org:3000/.well-known/mercure'))->header());
        self::assertStringContainsString("connect-src 'self';", (new ContentSecurityPolicy($requests, '/.well-known/mercure'))->header());
    }
}
