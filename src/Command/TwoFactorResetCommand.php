<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\TeacherRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Para cuando quien ha perdido el móvil y los códigos es el único administrador, y nadie más puede restablecérsela. */
#[AsCommand(name: 'app:two-factor:reset')]
final class TwoFactorResetCommand extends Command
{
    public function __construct(
        private readonly TeacherRepository $teachers,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription($this->translator->trans('two_factor_reset.description', domain: 'command'))
            ->addArgument('username', InputArgument::REQUIRED, $this->translator->trans('two_factor_reset.argument.username', domain: 'command'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io       = new SymfonyStyle($input, $output);
        $username = $input->getArgument('username');
        $teacher  = \is_string($username) ? $this->teachers->findByUsername($username) : null;

        if ($teacher === null) {
            $io->error($this->translator->trans('two_factor_reset.error.not_found', domain: 'command'));

            return Command::FAILURE;
        }
        if (!$teacher->isTotpAuthenticationEnabled()) {
            $io->note($this->translator->trans('two_factor_reset.not_enabled', domain: 'command'));

            return Command::SUCCESS;
        }

        $teacher->disableTotp();
        $this->em->flush();
        $io->success($this->translator->trans('two_factor_reset.success', ['%username%' => $teacher->getUsername()], 'command'));

        return Command::SUCCESS;
    }
}
