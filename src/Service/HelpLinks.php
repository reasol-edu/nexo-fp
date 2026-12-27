<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * El apartado del manual que explica cada pantalla. La dirección base es `APP_HELP_URL` (por defecto, el manual publicado
 * en la web del proyecto), para que una instalación sin salida a Internet pueda usar una copia propia.
 *
 * Es el único sitio con la correspondencia. HelpLinksTest comprueba que cada apartado existe: si se cambia un título del
 * manual, falla.
 */
final class HelpLinks
{
    /**
     * Prefijo del nombre de la ruta → [capítulo, ancla del apartado, o '' para el capítulo entero]. Gana el más largo.
     *
     * @var array<string, array{string, string}>
     */
    public const array MAP = [
        'app_dashboard'                             => ['13-pantallas-de-la-aplicacion', 'inicio'],
        'app_stays'                                 => ['13-pantallas-de-la-aplicacion', 'estancias'],
        'app_stays_new'                             => ['12-flujo-de-trabajo', '2-crear-estancias-y-puestos-formativos'],
        'app_stays_edit'                            => ['12-flujo-de-trabajo', '2-crear-estancias-y-puestos-formativos'],
        'app_stays_copy_positions'                  => ['12-flujo-de-trabajo', '2-crear-estancias-y-puestos-formativos'],
        'app_stays_manage_students'                 => ['12-flujo-de-trabajo', '3-asignar-estudiantes-y-tutores'],
        'app_calendar'                              => ['13-pantallas-de-la-aplicacion', 'calendario'],
        'app_companies'                             => ['13-pantallas-de-la-aplicacion', 'empresas'],
        'app_companies_import'                      => ['13-pantallas-de-la-aplicacion', 'exportar-e-importar-empresas-desde-excel'],
        'app_companies_history'                     => ['13-pantallas-de-la-aplicacion', 'historial-de-cambios'],
        'app_profile_two_factor'                    => ['11-acceso-a-la-plataforma', 'verificacion-en-dos-pasos'],
        'app_profile'                               => ['15-ajustes-personales', ''],
        'app_educational_centre'                    => ['23-centro-y-cursos', 'centro-educativo'],
        'app_educational_centre_settings'           => ['25-ajustes-y-bloqueos', ''],
        'app_educational_centre_email_log'          => ['26-control-y-registro-de-correos', 'registro-de-correos-enviados'],
        'app_admin_centre_teachers'                 => ['22-primeros-pasos', '2-anadir-los-docentes-del-curso-academico-equipo-directivo'],
        'app_admin_centre_teachers_import_assignments' => ['22-primeros-pasos', '4-asignar-tutores-y-docentes-a-los-grupos-equipo-directivo'],
        'app_admin_centre_teachers_replace'         => ['23-centro-y-cursos', 'sustituir-a-un-docente'],
        'app_admin_centre_teachers_substitution'    => ['23-centro-y-cursos', 'sustituir-a-un-docente'],
        'app_admin_families'                        => ['23-centro-y-cursos', 'estructurar-la-oferta-formativa'],
        'app_admin_families_import'                 => ['23-centro-y-cursos', 'exportar-e-importar-la-oferta-formativa'],
        'app_admin_students'                        => ['22-primeros-pasos', '5-dar-de-alta-a-los-estudiantes-equipo-directivo'],
        'app_admin'                                 => ['24-administracion-global', ''],
        'app_admin_teachers'                        => ['24-administracion-global', 'tipo-de-acceso-de-cada-docente'],
        'app_admin_centres'                         => ['23-centro-y-cursos', 'cambio-de-curso-academico'],
        'app_admin_centres_year_rollover'           => ['23-centro-y-cursos', 'preparar-el-curso-siguiente'],
        'app_admin_centres_year_delete'             => ['23-centro-y-cursos', 'eliminar-un-curso'],
        'app_admin_settings'                        => ['25-ajustes-y-bloqueos', 'ajustes-disponibles'],
        'app_admin_system'                          => ['24-administracion-global', 'copias-de-seguridad'],
        'app_admin_system_status'                   => ['24-administracion-global', 'estado-del-sistema'],
        'app_admin_activity_log'                    => ['24-administracion-global', 'registro-de-actividad'],
        'app_admin_email_log'                       => ['26-control-y-registro-de-correos', 'registro-de-correos-enviados'],
    ];

    public function __construct(
        #[Autowire('%app.help_url%')]
        private readonly string $baseUrl,
    ) {}

    /** Dirección del apartado del manual, o la portada si la pantalla no tiene uno propio. */
    public function urlForRoute(?string $route): string
    {
        $base   = rtrim($this->baseUrl, '/') . '/';
        $target = null;
        $length = 0;
        foreach (self::MAP as $prefix => $candidate) {
            if (\strlen($prefix) > $length && ($route === $prefix || str_starts_with((string) $route, $prefix . '_'))) {
                $target = $candidate;
                $length = \strlen($prefix);
            }
        }

        return $target === null ? $base : $base . $target[0] . '.html' . ($target[1] !== '' ? '#' . $target[1] : '');
    }
}
