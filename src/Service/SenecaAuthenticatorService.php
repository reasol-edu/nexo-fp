<?php
/*
  Copyright (C) 2018-2025: Luis Ramón López López

  This program is free software: you can redistribute it and/or modify
  it under the terms of the GNU Affero General Public License as published by
  the Free Software Foundation, either version 3 of the License, or
  (at your option) any later version.

  This program is distributed in the hope that it will be useful,
  but WITHOUT ANY WARRANTY; without even the implied warranty of
  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
  GNU Affero General Public License for more details.

  You should have received a copy of the GNU Affero General Public License
  along with this program.  If not, see [http://www.gnu.org/licenses/].
*/

namespace App\Service;

use phpseclib3\Math\BigInteger;
use Psr\Log\LoggerInterface;
use Random\RandomException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class SenecaAuthenticatorService
{
    public function __construct(
        #[Autowire(env: 'APP_EXTERNAL_URL')]
        private readonly string $url,
        #[Autowire(env: 'bool:APP_EXTERNAL_URL_FORCE_SECURITY')]
        private readonly bool $forceSecurity,
        #[Autowire(env: 'bool:APP_EXTERNAL_ENABLED')]
        private readonly bool $enabled,
        // Proxy opcional para los servidores que no pueden conectar directamente con iSéneca
        // (p. ej. «http://proxy.centro.local:3128»). Vacío: conexión directa.
        #[Autowire(env: 'APP_EXTERNAL_URL_PROXY')]
        private readonly string $proxy,
        private readonly LoggerInterface $logger,
    ) {
        if (!$this->forceSecurity) {
            $this->logger->warning('iSéneca TLS verification is DISABLED — do not use in production');
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @throws RandomException
     */
    public function checkUserCredentials(string $user, string $password): bool
    {
        if (!$this->enabled) {
            throw new RuntimeException('External authentication is disabled.');
        }

        $passwordCodificada = '';
        $encodedPassword = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $password);
        $normalizedPassword = is_string($encodedPassword) ? $encodedPassword : $password;

        for ($i = 0, $iMax = strlen($normalizedPassword); $i < $iMax; $i++) {
            $passwordCodificada .= ord($normalizedPassword[$i]);
        }

        $p = new BigInteger($passwordCodificada);

        $passwordCifrada = $p->powMod(
            new BigInteger('3584956249', 10),
            new BigInteger('356056806984207294102423357623243547284021', 10)
        )->toString();

        $fields = ['USUARIO' => $user, 'rndval' => random_int(10000000, 99999999), 'CLAVECIFRADA' => $passwordCifrada, 'CON_PRUEBA' => 'N', 'N_V_' => 'NV_' . random_int(1, 9999), 'NAV_WEB_NOMBRE' => 'Chrome', 'NAV_WEB_VERSION' => '99', 'C_INTERFAZ' => 'PASEN'];
        $str = $this->postToUrl($fields, $this->url, $this->url, $this->forceSecurity);

        if ($str === '') {
            throw new RuntimeException('External authentication service is unavailable.');
        }

        return $this->parseCredentialsResponse($str);
    }

    /**
     * Interpreta la respuesta XML del servicio: solo lee «<correcto>».
     *
     * No se usa LIBXML_NOENT: la sustitución de entidades es justo lo que permitiría a una respuesta
     * hostil o suplantada (la verificación TLS puede desactivarse con APP_EXTERNAL_URL_FORCE_SECURITY)
     * leer ficheros locales mediante entidades externas, y para leer «<correcto>» no hace falta.
     *
     * @throws RuntimeException si la respuesta no es un XML válido
     */
    public function parseCredentialsResponse(string $xml): bool
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        if (!$dom->loadXML($xml, LIBXML_NONET)) {
            libxml_use_internal_errors($previous);
            throw new RuntimeException('External authentication service returned an invalid response.');
        }

        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($dom);
        $nav = $xpath->query('//correcto');
        $item = $nav !== false ? $nav->item(0) : null;

        return $nav !== false && $nav->length === 1 && $item instanceof \DOMNode && $item->textContent === 'SI';
    }

    /**
     * Gets the content after POSTing into a URL.
     *
     * @param array<string, scalar> $fields
     */
    private function postToUrl(array $fields, string $postUrl, string $refererUrl, bool $forceSecurity): string
    {
        $fieldsString = '';
        foreach ($fields as $key => $value) {
            $fieldsString .= $key.'='.rawurlencode((string) $value).'&';
        }
        $fieldsString = rtrim($fieldsString, '&');

        $curl = curl_init();

        if ($curl === false) {
            return '';
        }

        $this->setCurlDefaultOptions($postUrl, $forceSecurity, $curl);
        curl_setopt($curl, CURLOPT_REFERER, $refererUrl);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $fieldsString);
        $str = curl_exec($curl);
        if ($str === false) {
            $this->logger->error('iSéneca cURL error', [
                'errno' => curl_errno($curl),
                'error' => curl_error($curl),
            ]);
        }
        // Sin curl_close(): desde PHP 8.0 no hace nada (el recurso se libera al salir del ámbito) y en 8.5 está obsoleta.

        return $str === false ? '' : (string) $str;
    }

    private function setCurlDefaultOptions(string $url, bool $forceSecurity, \CurlHandle $curl): void
    {
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, $forceSecurity);
        // Las credenciales nunca salen por otros protocolos ni, tras una redirección, sin cifrar.
        curl_setopt($curl, CURLOPT_PROTOCOLS_STR, 'https,http');
        curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS_STR, $forceSecurity ? 'https' : 'https,http');
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        curl_setopt($curl, CURLOPT_HEADER, false);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($curl, CURLOPT_MAXREDIRS, 2);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        if (trim($this->proxy) !== '') {
            curl_setopt($curl, CURLOPT_PROXY, trim($this->proxy));
        }
        curl_setopt(
            $curl,
            CURLOPT_USERAGENT,
            'Mozilla/5.0 (Windows; U; Windows NT 6.1; en-US) ' .
            'AppleWebKit/533.4 (KHTML, like Gecko) Chrome/5.0.375.125 Safari/533.4'
        );
    }
}
