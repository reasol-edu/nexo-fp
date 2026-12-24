<?php

namespace App\Command;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Repository\TeacherRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:setup')]
class SetupCommand extends Command
{
    /** Usuario y contraseña del primer administrador. */
    private const string DEFAULT_ADMIN = 'admin';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TeacherRepository $teachers,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription($this->translator->trans('setup.description', domain: 'command'))
            ->addOption('no-force-password-change', null, InputOption::VALUE_NONE, $this->translator->trans('setup.option.no_force_password_change', domain: 'command'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $t  = fn(string $key) => $this->translator->trans($key, domain: 'command');

        $force = !$input->getOption('no-force-password-change');

        if ($this->teachers->countAll() > 0) {
            $io->note($t('setup.skipped'));
            if ($force) {
                $this->protectDefaultAdmin($io);
            }

            return Command::SUCCESS;
        }

        $year     = (int) $this->clock->now()->format('Y');
        $yearName = $year . '-' . ($year + 1);

        $centre = new EducationalCentre();
        $centre->setCode('23999999');
        $centre->setName('IES Test');
        $centre->setCity('Linares');

        $academicYear = (new AcademicYear())
            ->setName($yearName)
            ->setEducationalCentre($centre);

        $centre->setActiveAcademicYear($academicYear);

        $teacher = new Teacher(new PersonName('Admin', 'User'));
        $teacher->setUsername(self::DEFAULT_ADMIN);
        $teacher->setPassword($this->passwordHasher->hashPassword($teacher, self::DEFAULT_ADMIN));
        $teacher->setAdmin(true);
        $teacher->setForcePasswordChange($force);

        $this->em->persist($centre);
        $this->em->persist($academicYear);
        $this->em->persist($teacher);
        $this->em->flush();

        $io->success($t('setup.success'));

        return Command::SUCCESS;
    }

    /**
     * El comando se ejecuta en cada arranque: una instalación anterior que conserve admin/admin también queda obligada a
     * cambiar la contraseña al actualizar.
     */
    private function protectDefaultAdmin(SymfonyStyle $io): void
    {
        $admin = $this->teachers->findByUsername(self::DEFAULT_ADMIN);
        if ($admin === null || $admin->isExternal() || $admin->mustChangePassword()
            || !$this->passwordHasher->isPasswordValid($admin, self::DEFAULT_ADMIN)) {
            return;
        }

        $admin->setForcePasswordChange(true);
        $this->em->flush();
        $io->warning($this->translator->trans('setup.default_password', domain: 'command'));
    }
}
