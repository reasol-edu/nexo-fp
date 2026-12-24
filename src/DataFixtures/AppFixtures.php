<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\AcademicYear;
use App\Entity\Company;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\PersonName;
use App\Entity\ProfessionalFamily;
use App\Entity\Programme;
use App\Entity\ProgrammeYear;
use App\Entity\Stay;
use App\Entity\StayTeacherHours;
use App\Entity\Student;
use App\Entity\StudentYearProfile;
use App\Entity\Teacher;
use App\Entity\TrainingPosition;
use App\Entity\TrainingPositionState;
use App\Entity\Worker;
use App\Entity\Workcenter;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly Connection $connection,
    ) {}

    /**
     * Fecha de referencia de los datos de demostración: todas las fechas se calculan a partir de hoy
     * para que, al instalarlos, siempre haya estancias finalizadas, en curso y futuras.
     */
    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today');
    }

    /** Fecha relativa a hoy, p. ej. `daysFromToday(-30)` es hace 30 días. */
    private function daysFromToday(int $days): \DateTimeImmutable
    {
        return $this->today()->modify(\sprintf('%+d days', $days));
    }

    /**
     * Periodo de cada fase de estancia: finalizada (terminó hace un mes), en curso (a mitad de camino)
     * y futura (empieza dentro de dos meses).
     *
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    private function stayPeriod(string $phase): array
    {
        return match ($phase) {
            'finished' => [$this->daysFromToday(-120), $this->daysFromToday(-30)],
            'ongoing'  => [$this->daysFromToday(-45), $this->daysFromToday(45)],
            default    => [$this->daysFromToday(60), $this->daysFromToday(150)],
        };
    }

    /** Nombre del curso académico que contiene la fecha de hoy (septiembre a agosto). */
    private function academicYearName(): string
    {
        $today = $this->today();
        $start = (int) $today->format('Y') - ((int) $today->format('n') < 9 ? 1 : 0);

        return $start . '-' . ($start + 1);
    }

    private function stayStart(string $phase): \DateTimeImmutable
    {
        return $this->stayPeriod($phase)[0];
    }

    private function stayEnd(string $phase): \DateTimeImmutable
    {
        return $this->stayPeriod($phase)[1];
    }

    public function load(ObjectManager $manager): void
    {
        $this->wipeDatabase();
        $manager->clear();

        // Hash 'ejemplo' once and reuse it for every teacher (except admin).
        $ejemploHash = $this->passwordHasher->hashPassword(
            new Teacher(new PersonName('tmp', 'tmp')),
            'ejemplo',
        );

        $admin = new Teacher(new PersonName('Admin', 'User'));
        $admin->setUsername('admin');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'admin'));
        $admin->setAdmin(true);
        $manager->persist($admin);

        $aTeachers = $this->makeAdaLovelaceTeachers($manager, $ejemploHash);
        $mTeachers = $this->makeMonterrubioTeachers($manager, $ejemploHash);
        $manager->flush();

        // buildAdaLovelace returns DAW separately so it can have M+T groups.
        [$aCentre, $aYear, , $aProgrammes, $aPyears, $dawProg, $dawPy1, $dawPy2] = $this->buildAdaLovelace($manager, $aTeachers);
        [$mCentre, $mYear, , $mProgrammes, $mPyears] = $this->buildMonterrubio($manager, $mTeachers);

        // Standard groups (one per ProgrammeYear, suffix -A)
        $aGroups = $this->buildGroups($manager, $aPyears, $aTeachers, 'M', 12);
        $sGroups = $this->buildGroups($manager, $mPyears, $mTeachers, 'S', 12);

        // DAW morning (12 students) and afternoon (7 students) groups
        $dawMGroups = $this->buildGroups($manager, [$dawPy1, $dawPy2], $aTeachers, 'DM', 12, '-M');
        $dawTGroups = $this->buildGroups($manager, [$dawPy1, $dawPy2], $aTeachers, 'DT', 7,  '-T');

        [, $mWorkcenters] = $this->buildCompanies($manager, $aCentre, $aTeachers);
        [, $sWorkcenters] = $this->buildCompanies($manager, $mCentre, $mTeachers, 's');

        $this->buildStays($manager, $aYear, $aProgrammes, $aPyears, $aGroups, $mWorkcenters, $aTeachers);
        $this->buildDAWStays($manager, $aYear, $dawProg, $dawPy1, $dawPy2, $dawMGroups, $dawTGroups, $mWorkcenters, $aTeachers);
        $this->buildSharedStay($manager, $aYear, $dawProg, $aProgrammes[0], $dawPy2, $aPyears[1], $dawMGroups[1], $aGroups[1], $mWorkcenters, $aTeachers);
        $this->buildStays($manager, $mYear, $mProgrammes, $mPyears, $sGroups, $sWorkcenters, $mTeachers);

        $this->buildStudentProfiles($manager, $aYear, array_merge($aGroups, $dawMGroups, $dawTGroups));
        $this->buildStudentProfiles($manager, $mYear, $sGroups);

        $manager->flush();
    }

    /**
     * Ficha del curso de los estudiantes (NUSS, FFEOE, coche, empresa aportada, actitud y localidades), con
     * todos los casos a la vista: algún estudiante sin NUSS, alguno que no realiza la FFEOE, alguno con
     * empresa propia. Todo inventado; una parte del alumnado se queda sin ficha («sin informar»).
     *
     * @param list<Group> $groups
     */
    private function buildStudentProfiles(ObjectManager $manager, AcademicYear $year, array $groups): void
    {
        $towns    = ['Utrera', 'Dos Hermanas', 'Alcalá de Guadaíra', 'Sevilla', 'Los Palacios', 'Lebrija', 'Mairena del Alcor', 'Carmona'];
        $reasons  = ['Ya realizó la FFEOE en un curso anterior', 'Tiene pendiente aprobar PRL', 'Convalidada por experiencia laboral'];
        $firms    = ['Informática Peñarroya S.L.', 'Taller Hermanos Ledesma', 'Estudio Gráfico Lucero', 'Soluciones Marisma S.L.'];

        foreach ($groups as $g => $group) {
            $s = 0;
            foreach ($group->getStudents() as $student) {
                $s++;
                // Cada cuatro estudiantes uno se queda sin ficha: «sin informar».
                if (($g + $s) % 4 === 0) {
                    continue;
                }

                $profile = (new StudentYearProfile($student, $year))
                    ->setHasNuss(($g * 2 + $s) % 7 !== 3)
                    ->setHasCar($s % 3 === 0)
                    ->setResidenceCity($towns[($g + $s) % \count($towns)]);

                if (($g * 3 + $s) % 11 === 6) {
                    $profile->setTakesFfeoe(false)->setFfeoeExclusionReason($reasons[($g + $s) % \count($reasons)]);
                }
                if (($g + $s * 2) % 9 === 4) {
                    $profile->setBringsCompany(true)->setBroughtCompanyName($firms[($g + $s) % \count($firms)]);
                }
                if ($s % 5 === 2) {
                    $profile->setAttitude(1 + ($g + $s) % 5);
                }
                if ($s % 6 === 1) {
                    // Linares es donde están las empresas de demostración: así el desplegable de asignar muestra el encaje.
                    $preferred = [...$towns, 'Linares'];
                    $profile->setPreferredCity($preferred[($g + $s + 3) % \count($preferred)]);
                } elseif ($s % 6 === 4) {
                    $profile->setPreferredCity('Linares');
                }

                $manager->persist($profile);
            }
        }
    }

    // ── Limpieza de base de datos ─────────────────────────────────────────────

    private function wipeDatabase(): void
    {
        $conn    = $this->connection;
        $isMysql = str_contains(get_class($conn->getDatabasePlatform()), 'MySQL')
                || str_contains(get_class($conn->getDatabasePlatform()), 'MariaDB');

        $q = $isMysql
            ? fn(string $t) => '`' . $t . '`'
            : fn(string $t) => '"' . $t . '"';

        $conn->executeStatement('UPDATE educational_centre SET active_academic_year_id = NULL');

        $stmts = [
            'DELETE FROM ' . $q('training_position_programme_year'),
            'DELETE FROM ' . $q('stay_students'),
            'DELETE FROM ' . $q('stay_programme_year'),
            'DELETE FROM ' . $q('training_position'),
            'DELETE FROM ' . $q('stay_teacher_hours'),
            'DELETE FROM ' . $q('student_year_profile'),
            'DELETE FROM ' . $q('stay'),
            'DELETE FROM ' . $q('comment'),
            'DELETE FROM ' . $q('company_audit'),
            'DELETE FROM ' . $q('company_liaisons'),
            'DELETE FROM ' . $q('company_workers'),
            'DELETE FROM ' . $q('worker'),
            'DELETE FROM ' . $q('workcenter'),
            'DELETE FROM ' . $q('company'),
            'DELETE FROM ' . $q('student_groups'),
            'DELETE FROM ' . $q('student'),
            'DELETE FROM ' . $q('group_tutor'),
            'DELETE FROM ' . $q('group_teacher'),
            'DELETE FROM ' . $q('group'),
            'DELETE FROM ' . $q('programme_year_coordinator'),
            'DELETE FROM ' . $q('programme_year'),
            'DELETE FROM ' . $q('programme'),
            'DELETE FROM ' . $q('professional_family'),
            'DELETE FROM ' . $q('teacher_academic_year'),
            'DELETE FROM ' . $q('educational_centre_admins'),
            'DELETE FROM ' . $q('academic_year'),
            'DELETE FROM ' . $q('calendar_feed'),
            'DELETE FROM ' . $q('teacher_setting_value'),
            'DELETE FROM ' . $q('centre_setting_value'),
            'DELETE FROM ' . $q('global_setting_value'),
            'DELETE FROM ' . $q('setting_image'),
            'DELETE FROM ' . $q('educational_centre'),
            'DELETE FROM ' . $q('teacher'),
        ];

        foreach ($stmts as $sql) {
            $conn->executeStatement($sql);
        }
    }

    // ── Helpers de creación de docentes ──────────────────────────────────────

    /** @return array<string, Teacher> */
    private function makeAdaLovelaceTeachers(ObjectManager $manager, string $passwordHash): array
    {
        // Positions 0-17: special-role teachers (admins, family heads, coordinators, liaisons, padding).
        // Positions 18+: regular teachers used as group tutors and co-teachers.
        $data = [
            ['rafael.exposito',   'Rafael',          'Expósito Moreno'],
            ['carmen.diaz',       'Carmen',          'Díaz Jiménez'],
            ['francisco.molina',  'Francisco Javier','Molina Ruiz'],
            ['isabel.lozano',     'Isabel',          'Lozano Herrera'],
            ['maria.garcia',      'María Dolores',   'García Fernández'],
            ['diego.romero',      'Diego',           'Romero Vega'],
            ['manuel.perez',      'Manuel',          'Pérez Blanco'],
            ['roberto.guerrero',  'Roberto',         'Guerrero Campos'],
            ['beatriz.alonso',    'Beatriz',         'Alonso Serrano'],
            ['rodrigo.fuentes',   'Rodrigo',         'Fuentes Parra'],
            ['elena.caballero',   'Elena',           'Caballero Ruiz'],
            ['julio.medina',      'Julio',           'Medina Torres'],
            ['sofia.delgado',     'Sofía',           'Delgado Iglesias'],
            ['marcos.herrero',    'Marcos',          'Herrero Vidal'],
            ['alberto.cabrera',   'Alberto',         'Cabrera García'],
            ['nuria.lopez',       'Nuria',           'López Morales'],
            ['javier.ortega',     'Javier',          'Ortega Bravo'],
            ['anabelen.castro',   'Ana Belén',       'Castro Fuentes'],
            // Regular teachers (group tutors / co-teachers):
            ['tomas.vazquez',     'Tomás',           'Vázquez Acosta'],
            ['rosamaria.serrano', 'Rosa María',      'Serrano Díaz'],
            ['fernando.ibanez',   'Fernando',        'Ibáñez Cano'],
            ['marta.ramos',       'Marta',           'Ramos Palacios'],
            ['sergio.gallego',    'Sergio',          'Gallego Nieto'],
            ['veronica.mora',     'Verónica',        'Mora Espinosa'],
            ['pablo.aguilar',     'Pablo',           'Aguilar Blanco'],
            ['concepcion.munoz',  'Concepción',      'Muñoz Aranda'],
            ['alvaro.suarez',     'Álvaro',          'Suárez Paredes'],
            ['patricia.rubio',    'Patricia',        'Rubio Fernández'],
            ['luis.carrasco',     'Luis',            'Carrasco Reyes'],
            ['sandra.dominguez',  'Sandra',          'Domínguez Orozco'],
        ];

        return $this->persistTeachers($manager, $data, $passwordHash, isGlobalAdmin: ['rafael.exposito']);
    }

    /** @return array<string, Teacher> */
    private function makeMonterrubioTeachers(ObjectManager $manager, string $passwordHash): array
    {
        // Positions 0-17: special-role teachers.
        // Positions 18+: regular teachers used as group tutors and co-teachers.
        $data = [
            ['mariajose.alvarez',    'María José',    'Álvarez García'],
            ['pedro.fernandez',      'Pedro Antonio', 'Fernández Rubio'],
            ['rosario.soto',         'Rosario',       'Soto Merino'],
            ['dolores.reyes',        'Dolores',       'Reyes Álvarez'],
            ['antonia.guzman',       'Antonia',       'Guzmán Osuna'],
            ['ignacio.crespo',       'Ignacio',       'Crespo Leal'],
            ['piedad.torres',        'Piedad',        'Torres Velázquez'],
            ['vicente.roldan',       'Vicente',       'Roldán Camacho'],
            ['carmenrosa.marin',     'Carmen Rosa',   'Marín Espejo'],
            ['josefa.naranjo',       'Josefa',        'Naranjo Hidalgo'],
            ['remedios.calvo',       'Remedios',      'Calvo Durán'],
            ['bartolome.morales',    'Bartolomé',     'Morales Cabello'],
            ['francisca.giron',      'Francisca',     'Girón Padilla'],
            ['sebastian.lara',       'Sebastián',     'Lara Nieto'],
            ['encarnacion.baena',    'Encarnación',   'Baena Vilches'],
            ['manuela.criado',       'Manuela',       'Criado Arroyo'],
            ['demetrio.gallardo',    'Demetrio',      'Gallardo Cruz'],
            ['amelia.fuentes',       'Amelia',        'Fuentes Olea'],
            // Regular teachers (group tutors / co-teachers):
            ['isidoro.bueno',        'Isidoro',       'Bueno Salas'],
            ['remedios.ortiz',       'Remedios',      'Ortiz Pedrera'],
            ['alfonso.serrano',      'Alfonso',       'Serrano Rico'],
            ['montserrat.cobo',      'Montserrat',    'Cobo Rivas'],
            ['gonzalo.torres',       'Gonzalo',       'Torres Jurado'],
            ['esperanza.ruiz',       'Esperanza',     'Ruiz Calero'],
            ['horacio.lopez',        'Horacio',       'López Bravo'],
            ['natividad.moreno',     'Natividad',     'Moreno Navarro'],
            ['dionisio.garcia',      'Dionisio',      'García Blanco'],
            ['rosalia.campos',       'Rosalía',       'Campos Vega'],
            ['teodoro.herrero',      'Teodoro',       'Herrero Reina'],
            ['milagros.jimenez',     'Milagros',      'Jiménez Villar'],
        ];

        return $this->persistTeachers($manager, $data, $passwordHash, isGlobalAdmin: ['mariajose.alvarez']);
    }

    /**
     * @param array<int, array{0: string, 1: string, 2: string}> $data
     * @param string[] $isGlobalAdmin
     * @return array<string, Teacher>
     */
    private function persistTeachers(ObjectManager $manager, array $data, string $passwordHash, array $isGlobalAdmin = []): array
    {
        $teachers = [];
        foreach ($data as [$username, $first, $last]) {
            $t = new Teacher(new PersonName($first, $last));
            $t->setUsername($username);
            $t->setPassword($passwordHash);
            if (in_array($username, $isGlobalAdmin, true)) {
                $t->setAdmin(true);
            }
            $manager->persist($t);
            $teachers[$username] = $t;
        }
        return $teachers;
    }

    // ── Estructura académica ──────────────────────────────────────────────────

    /**
     * Returns non-DAW programmes and pyears, plus DAW programme/pyears separately
     * so the caller can build M and T groups for DAW.
     *
     * @param array<string, Teacher> $teachers
     * @return array{EducationalCentre, AcademicYear, ProfessionalFamily[], Programme[], ProgrammeYear[], Programme, ProgrammeYear, ProgrammeYear}
     */
    private function buildAdaLovelace(ObjectManager $manager, array $teachers): array
    {
        $centre = (new EducationalCentre())
            ->setCode('23006123')
            ->setName('IES Ada Lovelace')
            ->setCity('Linares');

        $year = (new AcademicYear())->setName($this->academicYearName())->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $manager->persist($centre);
        $manager->persist($year);

        $centre->addAdmin($teachers['rafael.exposito']);
        $centre->addAdmin($teachers['carmen.diaz']);
        foreach ($teachers as $t) {
            $year->addTeacher($t);
        }

        $ic  = (new ProfessionalFamily())->setName('Informática y Comunicaciones')->setAcademicYear($year)->setHead($teachers['francisco.molina']);
        $san = (new ProfessionalFamily())->setName('Sanidad')->setAcademicYear($year)->setHead($teachers['isabel.lozano']);
        $manager->persist($ic);
        $manager->persist($san);

        // DAW is returned separately for M+T group handling
        $daw = $this->makeProgramme($manager, 'CFGS Desarrollo de Aplicaciones Web', $ic, $year, $teachers['diego.romero']);
        [$py1daw, $py2daw] = $this->makeProgrammeYears($manager, $daw, 'DAW');

        $smr = $this->makeProgramme($manager, 'CFGM Sistemas Microinformáticos y Redes', $ic, $year, $teachers['maria.garcia']);
        [$py1smr, $py2smr] = $this->makeProgrammeYears($manager, $smr, 'SMR');

        $ap = $this->makeProgramme($manager, 'CFGS Audiología Protésica', $san, $year, $teachers['manuel.perez']);
        [$py1ap, $py2ap] = $this->makeProgrammeYears($manager, $ap, 'AP');

        $hb = $this->makeProgramme($manager, 'CFGS Higiene Bucodental', $san, $year, $teachers['roberto.guerrero']);
        [$py1hb, $py2hb] = $this->makeProgrammeYears($manager, $hb, 'HB');

        $programmes   = [$smr, $ap, $hb];
        $pyears       = [$py1smr, $py2smr, $py1ap, $py2ap, $py1hb, $py2hb];

        return [$centre, $year, [$ic, $san], $programmes, $pyears, $daw, $py1daw, $py2daw];
    }

    /**
     * @param array<string, Teacher> $teachers
     * @return array{EducationalCentre, AcademicYear, ProfessionalFamily[], Programme[], ProgrammeYear[]}
     */
    private function buildMonterrubio(ObjectManager $manager, array $teachers): array
    {
        $centre = (new EducationalCentre())
            ->setCode('41017845')
            ->setName('IES Monterrubio')
            ->setCity('Utrera');

        $year = (new AcademicYear())->setName($this->academicYearName())->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $manager->persist($centre);
        $manager->persist($year);

        $centre->addAdmin($teachers['mariajose.alvarez']);
        $centre->addAdmin($teachers['pedro.fernandez']);
        foreach ($teachers as $t) {
            $year->addTeacher($t);
        }

        $ic  = (new ProfessionalFamily())->setName('Informática y Comunicaciones')->setAcademicYear($year)->setHead($teachers['rosario.soto']);
        $ssc = (new ProfessionalFamily())->setName('Servicios Socioculturales y a la Comunidad')->setAcademicYear($year)->setHead($teachers['dolores.reyes']);
        $ip  = (new ProfessionalFamily())->setName('Imagen Personal')->setAcademicYear($year)->setHead($teachers['antonia.guzman']);
        $manager->persist($ic);
        $manager->persist($ssc);
        $manager->persist($ip);

        $programmes = [];
        $pyears     = [];

        $smr = $this->makeProgramme($manager, 'CFGM Sistemas Microinformáticos y Redes', $ic, $year, $teachers['ignacio.crespo']);
        [$py1smr, $py2smr] = $this->makeProgrammeYears($manager, $smr, 'SMR');
        $programmes[] = $smr; $pyears[] = $py1smr; $pyears[] = $py2smr;

        $daw = $this->makeProgramme($manager, 'CFGS Desarrollo de Aplicaciones Web', $ic, $year, $teachers['piedad.torres']);
        [$py1daw, $py2daw] = $this->makeProgrammeYears($manager, $daw, 'DAW');
        $programmes[] = $daw; $pyears[] = $py1daw; $pyears[] = $py2daw;

        $is = $this->makeProgramme($manager, 'CFGS Integración Social', $ssc, $year, $teachers['vicente.roldan']);
        [$py1is, $py2is] = $this->makeProgrammeYears($manager, $is, 'IS');
        $programmes[] = $is; $pyears[] = $py1is; $pyears[] = $py2is;

        $pig = $this->makeProgramme($manager, 'CFGS Promoción de Igualdad de Género', $ssc, $year, $teachers['carmenrosa.marin']);
        [$py1pig, $py2pig] = $this->makeProgrammeYears($manager, $pig, 'PIG');
        $programmes[] = $pig; $pyears[] = $py1pig; $pyears[] = $py2pig;

        $pcc = $this->makeProgramme($manager, 'CFGM Peluquería y Cuidados Capilares', $ip, $year, $teachers['josefa.naranjo']);
        [$py1pcc, $py2pcc] = $this->makeProgrammeYears($manager, $pcc, 'PCC');
        $programmes[] = $pcc; $pyears[] = $py1pcc; $pyears[] = $py2pcc;

        $eb = $this->makeProgramme($manager, 'CFGS Estética y Belleza', $ip, $year, $teachers['remedios.calvo']);
        [$py1eb, $py2eb] = $this->makeProgrammeYears($manager, $eb, 'EB');
        $programmes[] = $eb; $pyears[] = $py1eb; $pyears[] = $py2eb;

        return [$centre, $year, [$ic, $ssc, $ip], $programmes, $pyears];
    }

    private function makeProgramme(
        ObjectManager $manager,
        string $name,
        ProfessionalFamily $family,
        AcademicYear $year,
        Teacher $coordinator,
    ): Programme {
        $p = (new Programme())
            ->setName($name)
            ->setProfessionalFamily($family)
            ->setAcademicYear($year);
        $manager->persist($p);
        // La coordinación vive en los niveles: se asigna al crearlos (makeProgrammeYears).
        $this->programmeCoordinators[spl_object_id($p)] = $coordinator;
        return $p;
    }

    /** @var array<int, Teacher> coordinador de cada enseñanza recién creada, a la espera de sus niveles */
    private array $programmeCoordinators = [];

    /** @return array{ProgrammeYear, ProgrammeYear} */
    private function makeProgrammeYears(ObjectManager $manager, Programme $programme, string $abbr): array
    {
        $py1 = (new ProgrammeYear())->setName('1.º ' . $abbr)->setProgramme($programme);
        $py2 = (new ProgrammeYear())->setName('2.º ' . $abbr)->setProgramme($programme);
        $manager->persist($py1);
        $manager->persist($py2);
        // El coordinador de la enseñanza lo es de sus dos niveles
        if (($coordinator = $this->programmeCoordinators[spl_object_id($programme)] ?? null) !== null) {
            $programme->addCoordinator($coordinator);
        }
        return [$py1, $py2];
    }

    // ── Grupos y alumnos ──────────────────────────────────────────────────────

    /**
     * @param ProgrammeYear[] $pyears Pairs [py1, py2, py1, py2, ...]
     * @param array<string, Teacher> $teachers
     * @return Group[]
     */
    private function buildGroups(
        ObjectManager $manager,
        array $pyears,
        array $teachers,
        string $prefix,
        int $studentsPerGroup,
        string $suffix = '-A',
    ): array {
        $teacherList  = array_values($teachers);
        $specialCount = 18; // positions 0-17 are admins, heads, coordinators and liaisons
        $regularCount = max(1, count($teacherList) - $specialCount);
        $groups       = [];
        $regularIdx   = 0; // cycles only within the regular (non-special) range

        foreach ($pyears as $i => $py) {
            $abbr  = $py->getName();
            $abbr  = preg_replace('/[^A-Z0-9]/i', '', $abbr) ?? $abbr;
            $group = (new Group())
                ->setName($abbr . $suffix)
                ->setProgrammeYear($py);

            $tutor = $teacherList[$specialCount + ($regularIdx % $regularCount)];
            $regularIdx++;
            $co = $teacherList[$specialCount + ($regularIdx % $regularCount)];
            $regularIdx++;

            $group->addTutor($tutor);
            $group->addTeacher($co);
            // Además del docente asignado, el tutor imparte en su grupo y hay un tercer docente, de modo
            // que el reparto por docente de las estancias tenga varios a los que repartir.
            $group->addTeacher($tutor);
            $group->addTeacher($teacherList[$specialCount + (($regularIdx + 1) % $regularCount)]);

            $manager->persist($group);

            for ($s = 1; $s <= $studentsPerGroup; $s++) {
                $student = new Student(new PersonName(
                    $this->firstName($prefix, $i, $s),
                    $this->lastName($prefix, $i, $s),
                ));
                $student->setStudentId(sprintf('%s%03d%02d', strtoupper($prefix), $i + 1, $s));
                $student->addGroup($group);
                $manager->persist($student);
            }

            $groups[] = $group;
        }

        return $groups;
    }

    private function firstName(string $prefix, int $groupIdx, int $studentIdx): string
    {
        $names = ['Laura', 'Carlos', 'María', 'David', 'Lucía', 'Alejandro', 'Ana', 'Jorge',
                  'Sofía', 'Miguel', 'Paula', 'Adrián', 'Sara', 'Diego', 'Marta', 'Pablo',
                  'Carla', 'Álvaro', 'Elena', 'Sergio', 'Irene', 'Rubén', 'Alba', 'Víctor'];
        return $names[($groupIdx * 12 + $studentIdx) % count($names)];
    }

    private function lastName(string $prefix, int $groupIdx, int $studentIdx): string
    {
        $surnames = ['García', 'Martínez', 'López', 'Sánchez', 'González', 'Pérez', 'Rodríguez',
                     'Fernández', 'Jiménez', 'Moreno', 'Muñoz', 'Álvarez', 'Romero', 'Díaz',
                     'Herrera', 'Torres', 'Ruiz', 'Navarro', 'Molina', 'Blanco'];
        $n  = count($surnames);
        $i1 = ($groupIdx * 7 + $studentIdx * 3) % $n;
        $i2 = ($groupIdx * 11 + $studentIdx * 5 + 7) % $n;
        if ($i1 === $i2) {
            $i2 = ($i2 + 1) % $n;
        }
        return $surnames[$i1] . ' ' . $surnames[$i2];
    }

    // ── Empresas ──────────────────────────────────────────────────────────────

    /**
     * @param array<string, Teacher> $teachers
     * @return array{Company[], Workcenter[]}
     */
    private function buildCompanies(ObjectManager $manager, EducationalCentre $centre, array $teachers, string $set = 'm'): array
    {
        $isFirstSet = $set === 'm';

        $companyData = $isFirstSet ? [
            ['Repsol Química S.A.',              'B12300001', 'Linares'],
            ['Indra Sistemas S.L.',              'B12300002', 'Linares'],
            ['Telco Jaén S.L.',                  'B12300003', 'Linares'],
            ['Informática Linares S.L.',          'B12300004', 'Linares'],
            ['DataSystems Jaén S.L.',            'B12300005', 'Linares'],
            ['NetConsulting Sur S.L.',           'B12300006', 'Linares'],
            ['Hospital Comarcal de Linares',     'B12300007', 'Linares'],
            ['Clínica Virgen del Carmen S.L.',   'B12300008', 'Linares'],
            ['Centro Médico Jaén Norte S.L.',    'B12300009', 'Linares'],
            ['Farmacia Morales Cano S.L.',       'B12300010', 'Linares'],
            ['Auxiliar Sanitaria Sur S.L.',      'B12300011', 'Linares'],
            ['Ortopedia Pérez Garrido S.L.',     'B12300012', 'Linares'],
        ] : [
            ['Accenture Spain S.L.',              'B41300001', 'Sevilla'],
            ['Comex Informática S.L.',            'B41300002', 'Utrera'],
            ['Red Eléctrica IT Services S.L.',   'B41300003', 'Sevilla'],
            ['Eviden Spain S.L.',                'B41300004', 'Sevilla'],
            ['Grupo Vitalia Sevilla S.L.',       'B41300005', 'Sevilla'],
            ['Centro de Día Los Olivos S.L.',    'B41300006', 'Utrera'],
            ['Fundación Sevilla Integra',         'B41300007', 'Sevilla'],
            ['Servicios Sociales Utrera S.L.',   'B41300008', 'Utrera'],
            ['Peluquería Marta García S.L.',     'B41300009', 'Utrera'],
            ['Centro Estético Belleza Sur S.L.', 'B41300010', 'Sevilla'],
            ['Instituto Belleza Hispalense S.L.','B41300011', 'Sevilla'],
            ['Spa y Bienestar Guadalquivir S.L.','B41300012', 'Utrera'],
        ];

        $liaisonGroups = $isFirstSet
            ? [
                [0,  5,  ['beatriz.alonso', 'rodrigo.fuentes']],
                [6,  8,  ['elena.caballero', 'julio.medina']],
                [9,  11, ['sofia.delgado',   'marcos.herrero']],
            ]
            : [
                [0,  3,  ['bartolome.morales', 'francisca.giron']],
                [4,  7,  ['sebastian.lara',    'encarnacion.baena']],
                [8,  11, ['manuela.criado']],
            ];

        // Sample contact information (HTML rich text) for some companies per set.
        $contactInfoByIdx = $isFirstSet ? [
            0 => '<p><strong>Responsable de prácticas:</strong> Carmen Vega Mora<br><strong>Email:</strong> practicas@repsol-quimica.es<br><strong>Tel.:</strong> 953 400 200</p>',
            1 => '<p><strong>Responsable de RR. HH.:</strong> Andrés Cano León<br><strong>Email:</strong> a.cano@indra.es<br><strong>Tel.:</strong> 953 510 100 (ext. 312)</p>',
            3 => '<p><strong>Director técnico:</strong> Joaquín Pardo Reyes<br><strong>Email:</strong> jpardo@informlinares.es<br><strong>Tel.:</strong> 953 620 300</p>',
            6 => '<p><strong>Supervisora de formación:</strong> Pilar Rueda Soto<br><strong>Email:</strong> formacion@hospitallinares.es<br><strong>Tel.:</strong> 953 700 400</p>',
            8 => '<ul><li><strong>Dra. Rosa Oliva Leal</strong> — Responsable de alumnos en prácticas</li><li>rosa.oliva@centromediconorte.es</li><li>953 820 500</li></ul>',
            10 => '<p><strong>Coordinadora:</strong> Inés Yuste Pino<br><strong>Email:</strong> iyuste@auxiliarsanitaria.es</p>',
        ] : [
            0 => '<p><strong>Campus Lead / Prácticas:</strong> Raúl Lagos Varo<br><strong>Email:</strong> practicas.es@accenture.com<br><strong>Tel.:</strong> 954 100 200</p>',
            2 => '<p><strong>Responsable de formación:</strong> Carmen Mora Varo<br><strong>Email:</strong> formacion@redsevilla.es<br><strong>Tel.:</strong> 954 210 300</p>',
            4 => '<p><strong>Directora asistencial:</strong> Lucía Bravo León<br><strong>Email:</strong> lbravo@vitaliasevilla.es<br><strong>Tel.:</strong> 954 350 450</p>',
            6 => '<p><strong>Responsable de voluntariado y prácticas:</strong> Andrés Cano Varo<br><strong>Email:</strong> practicas@sevilla-integra.org</p>',
            9 => '<ul><li><strong>Marta Salas Alba</strong> — Tutora de prácticas</li><li>marta@bellezasur.es</li><li>955 400 100</li></ul>',
        ];

        $workerFirstNames = ['Carmen',  'Andrés', 'Lucía',   'Joaquín', 'Pilar',  'Tomás',
                             'Rosa',    'Ignacio','Marta',   'Álvaro',  'Inés',   'Raúl'];
        $workerLastNames1 = ['Vega',    'Cano',   'Bravo',   'Pardo',   'Rueda',  'Oliva',
                             'Mena',    'Cruz',   'Salas',   'Nieto',   'Yuste',  'Lagos'];
        $workerLastNames2 = ['Mora',    'León',   'Peña',    'Reyes',   'Soto',   'Leal',
                             'Vera',    'Ríos',   'Alba',    'Toro',    'Pino',   'Varo'];

        $repFirstNames = ['Carmen', 'Andrés', 'Lucía', 'Joaquín', 'Pilar', 'Tomás',
                          'Rosa', 'Ignacio', 'Marta', 'Álvaro', 'Inés', 'Raúl'];
        $repLastNames  = ['Serrano', 'Gallego', 'Ferrer', 'Aguilar', 'Cordero', 'Vidal',
                          'Roldán', 'Calvo', 'Prieto', 'Sáez', 'Bermúdez', 'Castaño'];
        $repRoles      = ['Administrador/a', 'Gerente', 'Responsable de RR. HH.', 'Director/a'];

        $companies   = [];
        $workcenters = [];

        foreach ($companyData as $idx => [$name, $cif, $city]) {
            $company = (new Company())
                ->setName($name)
                ->setVatNumber($cif)
                ->setCity($city)
                ->setEducationalCentre($centre);

            if ($idx % 4 !== 3) {
                $company
                    ->setRepresentativeFirstName($repFirstNames[$idx % count($repFirstNames)])
                    ->setRepresentativeLastName($repLastNames[$idx % count($repLastNames)])
                    ->setRepresentativeNationalId(sprintf('%08dR', $idx + ($isFirstSet ? 30000000 : 40000000)))
                    ->setRepresentativeRole($repRoles[$idx % count($repRoles)]);
            }

            if (isset($contactInfoByIdx[$idx])) {
                $company->setContactInformation($contactInfoByIdx[$idx]);
            }

            foreach ($liaisonGroups as [$from, $to, $liaisonUsernames]) {
                if ($idx >= $from && $idx <= $to) {
                    foreach ($liaisonUsernames as $lu) {
                        if (isset($teachers[$lu])) {
                            $company->addLiaison($teachers[$lu]);
                        }
                    }
                }
            }

            $manager->persist($company);
            $companies[] = $company;

            $wc = (new Workcenter())->setName($name)->setCity($city)->setCompany($company);
            $manager->persist($wc);
            $workcenters[] = $wc;

            $n = count($workerFirstNames);
            $worker = new Worker(new PersonName(
                $workerFirstNames[$idx % $n],
                $workerLastNames1[$idx % $n] . ' ' . $workerLastNames2[$idx % $n],
            ));
            $worker->setNationalIdNumber(sprintf('%08dZ', $idx + ($isFirstSet ? 10000000 : 20000000)));
            $company->addWorker($worker);
            $manager->persist($worker);
        }

        return [$companies, $workcenters];
    }

    // ── Estancias y posiciones ────────────────────────────────────────────────

    /**
     * @param Programme[]    $programmes  One per enseñanza
     * @param ProgrammeYear[] $pyears     Pairs [py1, py2, ...]
     * @param Group[]        $groups      One per ProgrammeYear (same order)
     * @param Workcenter[]   $workcenters
     * @param array<string, Teacher> $teachers
     */
    private function buildStays(
        ObjectManager $manager,
        AcademicYear $year,
        array $programmes,
        array $pyears,
        array $groups,
        array $workcenters,
        array $teachers,
    ): void {
        $teacherList = array_values($teachers);
        $wcCount     = count($workcenters);

        $mentorOf = static fn (Workcenter $wc): ?Worker => $wc->getCompany()->getWorkers()->first() ?: null;

        foreach ($programmes as $progIdx => $programme) {
            $py1GroupIdx = $progIdx * 2;
            $py2GroupIdx = $progIdx * 2 + 1;
            $py1         = $pyears[$py1GroupIdx] ?? $pyears[0];
            $py2         = $pyears[$py2GroupIdx] ?? $pyears[0];
            $group1      = $groups[$py1GroupIdx] ?? $groups[0];
            $group2      = $groups[$py2GroupIdx] ?? $groups[0];
            $tutor       = $teacherList[($progIdx * 3) % count($teacherList)];
            $wc0         = $workcenters[$progIdx % $wcCount];
            $wc1         = $workcenters[($progIdx + 1) % $wcCount];
            $wc2         = $workcenters[($progIdx + 2) % $wcCount];
            $wc3         = $workcenters[($progIdx + 3) % $wcCount];

            $abbr = preg_replace('/^\d+\.º\s+/', '', $py1->getName()) ?? '';

            // ── Estancia finalizada ───────────────────────────────────────────
            $pastStay = (new Stay())
                ->setName('FFEOE ' . $abbr . ' (finalizada)')
                ->setAcademicYear($year)
                ->addProgramme($programme)
                ->setStartDate($this->stayStart('finished'))
                ->setEndDate($this->stayEnd('finished'));
            $manager->persist($pastStay);

            $students1 = $group1->getStudents()->toArray();

            foreach (range(0, 4) as $si) {
                if (isset($students1[$si])) {
                    $pastStay->addStudent($students1[$si]);
                    $wc = $workcenters[($progIdx + $si) % $wcCount];
                    $manager->persist((new TrainingPosition())
                        ->setStay($pastStay)
                        ->setWorkcenter($wc)
                        ->setAcademicTutor($tutor)
                        ->setWorkplaceMentor($mentorOf($wc))
                        ->addProgrammeYear($py1)
                        ->setStudent($students1[$si])
                        ->setState(TrainingPositionState::DONE)
                        ->setSigned(true));
                }
            }
            foreach ([5, 6] as $si) {
                if (isset($students1[$si])) {
                    $pastStay->addStudent($students1[$si]);
                }
            }

            // ── Estancia en curso ─────────────────────────────────────────────
            $currentStay = (new Stay())
                ->setName('FFEOE ' . $abbr . ' (en curso)')
                ->setAcademicYear($year)
                ->addProgramme($programme)
                ->setStartDate($this->stayStart('ongoing'))
                ->setEndDate($this->stayEnd('ongoing'));
            $manager->persist($currentStay);

            $students2 = $group2->getStudents()->toArray();

            // pos-1: DRAFT, sin alumno
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc0)
                ->addProgrammeYear($py2)->setState(TrainingPositionState::DRAFT));

            // pos-2: DRAFT, sin alumno
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc1)
                ->addProgrammeYear($py2)->setState(TrainingPositionState::DRAFT));

            // pos-3: DRAFT, alumno asignado pero SIN tutor dual docente → «Pendientes»
            if (isset($students2[0])) {
                $currentStay->addStudent($students2[0]);
                $manager->persist((new TrainingPosition())
                    ->setStay($currentStay)->setWorkcenter($wc0)
                    ->addProgrammeYear($py2)->setStudent($students2[0])
                    ->setState(TrainingPositionState::DRAFT));
            }

            // pos-4: PENDING, sin firmar, fecha próxima → campana de notificaciones
            if (isset($students2[1])) {
                $currentStay->addStudent($students2[1]);
                $manager->persist((new TrainingPosition())
                    ->setStay($currentStay)->setWorkcenter($wc0)->setAcademicTutor($tutor)
                    ->setWorkplaceMentor($mentorOf($wc0))
                    ->addProgrammeYear($py2)->setStudent($students2[1])
                    ->setState(TrainingPositionState::PENDING)
                    ->setEndDate($this->daysFromToday(5)));
            }

            // pos-5: PENDING, firmado
            if (isset($students2[2])) {
                $currentStay->addStudent($students2[2]);
                $manager->persist((new TrainingPosition())
                    ->setStay($currentStay)->setWorkcenter($wc2)->setAcademicTutor($tutor)
                    ->setWorkplaceMentor($mentorOf($wc2))
                    ->addProgrammeYear($py2)->setStudent($students2[2])
                    ->setState(TrainingPositionState::PENDING)->setSigned(true));
            }

            // pos-6: DONE, firmado
            if (isset($students2[3])) {
                $currentStay->addStudent($students2[3]);
                $manager->persist((new TrainingPosition())
                    ->setStay($currentStay)->setWorkcenter($wc0)->setAcademicTutor($tutor)
                    ->setWorkplaceMentor($mentorOf($wc0))
                    ->addProgrammeYear($py2)->setStudent($students2[3])
                    ->setState(TrainingPositionState::DONE)->setSigned(true));
            }

            // pos-7: DONE, firmado
            if (isset($students2[4])) {
                $currentStay->addStudent($students2[4]);
                $manager->persist((new TrainingPosition())
                    ->setStay($currentStay)->setWorkcenter($wc3)->setAcademicTutor($tutor)
                    ->setWorkplaceMentor($mentorOf($wc3))
                    ->addProgrammeYear($py2)->setStudent($students2[4])
                    ->setState(TrainingPositionState::DONE)->setSigned(true));
            }

            foreach ([5, 6] as $si) {
                if (isset($students2[$si])) {
                    $currentStay->addStudent($students2[$si]);
                }
            }

            $this->buildUpcomingStay($manager, $year, $programme, $abbr, $py1, $students1, $wc1, $wc2);
        }
    }

    /**
     * Estancia futura: aún no ha empezado, con puestos vacantes, un puesto asignado en borrador y
     * matriculados sin puesto. Usa al alumnado de 1.º que no participó en la estancia finalizada.
     *
     * @param Student[] $students
     */
    private function buildUpcomingStay(
        ObjectManager $manager,
        AcademicYear $year,
        Programme $programme,
        string $abbr,
        ProgrammeYear $level,
        array $students,
        Workcenter $wcA,
        Workcenter $wcB,
    ): void {
        $stay = (new Stay())
            ->setName('FFEOE ' . $abbr . ' (próxima)')
            ->setAcademicYear($year)
            ->addProgramme($programme)
            ->setStartDate($this->stayStart('upcoming'))
            ->setEndDate($this->stayEnd('upcoming'));
        $manager->persist($stay);

        $manager->persist((new TrainingPosition())
            ->setStay($stay)->setWorkcenter($wcA)
            ->addProgrammeYear($level)->setState(TrainingPositionState::DRAFT));
        $manager->persist((new TrainingPosition())
            ->setStay($stay)->setWorkcenter($wcB)
            ->addProgrammeYear($level)->setState(TrainingPositionState::DRAFT));

        if (isset($students[7])) {
            $stay->addStudent($students[7]);
            $manager->persist((new TrainingPosition())
                ->setStay($stay)->setWorkcenter($wcA)
                ->addProgrammeYear($level)->setStudent($students[7])
                ->setState(TrainingPositionState::DRAFT));
        }

        foreach ([8, 9, 10] as $si) {
            if (isset($students[$si])) {
                $stay->addStudent($students[$si]);
            }
        }
    }

    /**
     * Stays for DAW at Ada Lovelace, which has morning (M) and afternoon (T) groups.
     * The past stay uses only the 1ºDAW-M group; the current stay combines 2ºDAW-M and 2ºDAW-T.
     *
     * @param Group[] $mGroups [group_py1_M, group_py2_M]
     * @param Group[] $tGroups [group_py1_T, group_py2_T]
     * @param Workcenter[] $workcenters
     * @param array<string, Teacher> $teachers
     */
    private function buildDAWStays(
        ObjectManager $manager,
        AcademicYear $year,
        Programme $daw,
        ProgrammeYear $py1,
        ProgrammeYear $py2,
        array $mGroups,
        array $tGroups,
        array $workcenters,
        array $teachers,
    ): void {
        $wcCount  = count($workcenters);
        $tutor    = $teachers['diego.romero']; // DAW coordinator
        $mentorOf = static fn (Workcenter $wc): ?Worker => $wc->getCompany()->getWorkers()->first() ?: null;

        $wc0 = $workcenters[1 % $wcCount];
        $wc1 = $workcenters[2 % $wcCount];
        $wc2 = $workcenters[3 % $wcCount];
        $wc3 = $workcenters[4 % $wcCount];

        $group1M = $mGroups[0]; // 1ºDAW-M
        $group2M = $mGroups[1]; // 2ºDAW-M
        $group2T = $tGroups[1]; // 2ºDAW-T (tarde solo en la estancia actual)

        // ── Estancia finalizada — grupo mañana (1ºDAW-M) ─────────────────────
        $pastStay = (new Stay())
            ->setName('FFEOE DAW (finalizada)')
            ->setAcademicYear($year)
            ->addProgramme($daw)
            ->setStartDate($this->stayStart('finished'))
            ->setEndDate($this->stayEnd('finished'));
        $manager->persist($pastStay);

        $students1M = $group1M->getStudents()->toArray();
        foreach (range(0, 4) as $si) {
            if (isset($students1M[$si])) {
                $pastStay->addStudent($students1M[$si]);
                $wc = $workcenters[(1 + $si) % $wcCount];
                $manager->persist((new TrainingPosition())
                    ->setStay($pastStay)->setWorkcenter($wc)
                    ->setAcademicTutor($tutor)->setWorkplaceMentor($mentorOf($wc))
                    ->addProgrammeYear($py1)->setStudent($students1M[$si])
                    ->setState(TrainingPositionState::DONE)->setSigned(true));
            }
        }
        foreach ([5, 6] as $si) {
            if (isset($students1M[$si])) {
                $pastStay->addStudent($students1M[$si]);
            }
        }

        // ── Estancia en curso — grupos mañana (2ºDAW-M) y tarde (2ºDAW-T) ────
        $currentStay = (new Stay())
            ->setName('FFEOE DAW (en curso)')
            ->setAcademicYear($year)
            ->addProgramme($daw)
            ->setStartDate($this->stayStart('ongoing'))
            ->setEndDate($this->stayEnd('ongoing'));
        $manager->persist($currentStay);

        $students2M = $group2M->getStudents()->toArray();
        $students2T = $group2T->getStudents()->toArray();

        // Grupo mañana
        $manager->persist((new TrainingPosition())
            ->setStay($currentStay)->setWorkcenter($wc0)
            ->addProgrammeYear($py2)->setState(TrainingPositionState::DRAFT));

        $manager->persist((new TrainingPosition())
            ->setStay($currentStay)->setWorkcenter($wc1)
            ->addProgrammeYear($py2)->setState(TrainingPositionState::DRAFT));

        // DRAFT con alumno, sin tutor dual docente → «Pendientes»
        if (isset($students2M[0])) {
            $currentStay->addStudent($students2M[0]);
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc0)
                ->addProgrammeYear($py2)->setStudent($students2M[0])
                ->setState(TrainingPositionState::DRAFT));
        }

        // PENDING sin firmar, fecha próxima → notificación
        if (isset($students2M[1])) {
            $currentStay->addStudent($students2M[1]);
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc0)->setAcademicTutor($tutor)
                ->setWorkplaceMentor($mentorOf($wc0))
                ->addProgrammeYear($py2)->setStudent($students2M[1])
                ->setState(TrainingPositionState::PENDING)
                ->setEndDate($this->daysFromToday(5)));
        }

        if (isset($students2M[2])) {
            $currentStay->addStudent($students2M[2]);
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc2)->setAcademicTutor($tutor)
                ->setWorkplaceMentor($mentorOf($wc2))
                ->addProgrammeYear($py2)->setStudent($students2M[2])
                ->setState(TrainingPositionState::PENDING)->setSigned(true));
        }

        if (isset($students2M[3])) {
            $currentStay->addStudent($students2M[3]);
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc0)->setAcademicTutor($tutor)
                ->setWorkplaceMentor($mentorOf($wc0))
                ->addProgrammeYear($py2)->setStudent($students2M[3])
                ->setState(TrainingPositionState::DONE)->setSigned(true));
        }

        if (isset($students2M[4])) {
            $currentStay->addStudent($students2M[4]);
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc3)->setAcademicTutor($tutor)
                ->setWorkplaceMentor($mentorOf($wc3))
                ->addProgrammeYear($py2)->setStudent($students2M[4])
                ->setState(TrainingPositionState::DONE)->setSigned(true));
        }

        foreach ([5, 6] as $si) {
            if (isset($students2M[$si])) {
                $currentStay->addStudent($students2M[$si]);
            }
        }

        // Grupo tarde: un puesto PENDING con fecha próxima, otro sin tutor, resto sin asignar
        if (isset($students2T[0])) {
            $currentStay->addStudent($students2T[0]);
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc1)->setAcademicTutor($tutor)
                ->setWorkplaceMentor($mentorOf($wc1))
                ->addProgrammeYear($py2)->setStudent($students2T[0])
                ->setState(TrainingPositionState::PENDING)
                ->setEndDate($this->daysFromToday(4)));
        }

        // DRAFT con alumno, sin tutor dual docente → «Pendientes»
        if (isset($students2T[1])) {
            $currentStay->addStudent($students2T[1]);
            $manager->persist((new TrainingPosition())
                ->setStay($currentStay)->setWorkcenter($wc2)
                ->addProgrammeYear($py2)->setStudent($students2T[1])
                ->setState(TrainingPositionState::DRAFT));
        }

        // Resto del grupo tarde: matriculados sin puesto aún
        foreach (range(2, 6) as $si) {
            if (isset($students2T[$si])) {
                $currentStay->addStudent($students2T[$si]);
            }
        }

        $this->buildUpcomingStay($manager, $year, $daw, 'DAW', $py1, $students1M, $wc1, $wc2);
    }

    /**
     * Estancia compartida entre DAW y SMR: cada coordinación gestiona a su alumnado, los puestos se
     * ofertan a niveles de ambas enseñanzas y uno tiene preferencia para SMR hasta una fecha.
     *
     * @param Workcenter[] $workcenters
     * @param array<string, Teacher> $teachers
     */
    private function buildSharedStay(
        ObjectManager $manager,
        AcademicYear $year,
        Programme $daw,
        Programme $smr,
        ProgrammeYear $py2daw,
        ProgrammeYear $py2smr,
        Group $dawGroup,
        Group $smrGroup,
        array $workcenters,
        array $teachers,
    ): void {
        $wcCount  = count($workcenters);
        $mentorOf = static fn (Workcenter $wc): ?Worker => $wc->getCompany()->getWorkers()->first() ?: null;

        $stay = (new Stay())
            ->setName('FFEOE DAW + SMR (compartida)')
            ->setAcademicYear($year)
            // Solo 2.º de cada enseñanza: una estancia puede reunir niveles sueltos
            ->addProgrammeYear($py2daw)
            ->addProgrammeYear($py2smr)
            ->setStartDate($this->stayStart('ongoing'))
            ->setEndDate($this->stayEnd('ongoing'))
            ->setCalculateByTeacher(true);
        $manager->persist($stay);

        // Horas dualizadas de ejemplo de los docentes de cada grupo (40, 30, 20… h) para el reparto de tutorías.
        foreach ([$dawGroup, $smrGroup] as $group) {
            $hours = [40, 30, 20, 10];
            foreach ($group->getTeachers() as $i => $teacher) {
                $manager->persist(new StayTeacherHours($stay, $group, $teacher, $hours[$i % \count($hours)]));
            }
        }

        $dawStudents = array_slice($dawGroup->getStudents()->toArray(), 0, 6);
        $smrStudents = array_slice($smrGroup->getStudents()->toArray(), 0, 6);
        foreach ([...$dawStudents, ...$smrStudents] as $student) {
            $stay->addStudent($student);
        }

        $position = function (Workcenter $wc, ProgrammeYear ...$levels) use ($manager, $stay): TrainingPosition {
            $position = (new TrainingPosition())->setStay($stay)->setWorkcenter($wc);
            foreach ($levels as $level) {
                $position->addProgrammeYear($level);
            }
            $manager->persist($position);

            return $position;
        };

        // Puestos libres compartidos por ambas enseñanzas
        $position($workcenters[0 % $wcCount], $py2daw, $py2smr);
        $position($workcenters[1 % $wcCount], $py2daw, $py2smr);
        // Compartido con preferencia para SMR durante los próximos 15 días: después se abre a DAW
        $position($workcenters[2 % $wcCount], $py2daw, $py2smr)->setPriority($py2smr, $this->daysFromToday(15));
        // Puestos exclusivos de cada enseñanza
        $position($workcenters[3 % $wcCount], $py2smr);
        $position($workcenters[4 % $wcCount], $py2daw);

        // Un alumno de cada enseñanza ya tiene su puesto compartido asignado
        foreach ([[$dawStudents[0] ?? null, 5, $teachers['diego.romero']], [$smrStudents[0] ?? null, 6, $teachers['maria.garcia']]] as [$student, $wcIdx, $tutor]) {
            if ($student === null) {
                continue;
            }
            $wc = $workcenters[$wcIdx % $wcCount];
            $position($wc, $py2daw, $py2smr)
                ->setStudent($student)
                ->setAcademicTutor($tutor)
                ->setWorkplaceMentor($mentorOf($wc))
                ->setState(TrainingPositionState::PENDING);
        }
    }
}
