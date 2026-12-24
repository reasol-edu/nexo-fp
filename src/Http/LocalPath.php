<?php

declare(strict_types=1);

namespace App\Http;

/** Direcciones de vuelta («return») recibidas del navegador: solo se aceptan las de esta misma aplicación. */
final class LocalPath
{
    /**
     * Devuelve la ruta solo si apunta a una página de esta aplicación, o null. Rechaza lo que no empieza por
     * «/» («javascript:…»), las rutas relativas al protocolo («//otro.sitio», «/\otro.sitio»), que el navegador
     * interpretaría como otro dominio, y los caracteres de control: además de inyectar cabeceras, el navegador
     * descarta tabuladores y saltos de línea, con lo que «/⇥/otro.sitio» acabaría siendo «//otro.sitio».
     */
    public static function orNull(string $path): ?string
    {
        if (preg_match('#^/(?![/\\\\])#', $path) === 1 && preg_match('/[\x00-\x1F\x7F]/', $path) !== 1) {
            return $path;
        }

        return null;
    }
}
