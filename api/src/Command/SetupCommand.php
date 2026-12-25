<?php

namespace App\Command;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Creates the first tenant and its administrator.
 *
 * Without it a fresh installation has no account at all: users can only be
 * created by someone who is already logged in.
 */
#[AsCommand(
    name: 'app:setup',
    description: 'Legt den ersten Mandanten samt Administrator an.',
)]
final class SetupCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('company', null, InputOption::VALUE_REQUIRED, 'Name des ersten Mandanten', 'Meine Firma')
            ->addOption('username', null, InputOption::VALUE_REQUIRED, 'Benutzername', 'admin')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Passwort (leer: CRM_ADMIN_PASSWORD, sonst zufällig)')
            ->addOption('superadmin', null, InputOption::VALUE_NONE, 'Plattform-Konto ohne Mandant, das Mandanten verwaltet');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $superadmin = (bool) $input->getOption('superadmin');
        $username = trim((string) $input->getOption('username'));
        $users = $this->em->getRepository(User::class);

        // Safe to run on every container start: once any account exists,
        // the installation is considered set up.
        if (!$superadmin && $users->count([]) > 0) {
            $io->writeln('Bereits eingerichtet, nichts zu tun.');

            return Command::SUCCESS;
        }

        if ($username === '') {
            $io->error('Der Benutzername darf nicht leer sein.');

            return Command::INVALID;
        }

        if ($users->findOneBy(['username' => $username]) !== null) {
            $io->error(sprintf('Der Benutzer "%s" gibt es schon.', $username));

            return Command::FAILURE;
        }

        // The environment variable belongs to the first administrator; a
        // platform account added later must not silently share it.
        $fromEnvironment = $superadmin ? '' : ($_SERVER['CRM_ADMIN_PASSWORD'] ?? '');
        $password = (string) ($input->getOption('password') ?: $fromEnvironment);
        $generated = $password === '';
        if ($generated) {
            $password = bin2hex(random_bytes(9));
        }
        if (mb_strlen($password) < 8) {
            $io->error('Das Passwort muss mindestens 8 Zeichen haben.');

            return Command::INVALID;
        }

        $user = (new User())
            ->setUsername($username)
            ->setDisplayName($username)
            ->setRoles($superadmin ? ['ROLE_SUPERADMIN', 'ROLE_ADMIN'] : ['ROLE_ADMIN']);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        if (!$superadmin) {
            $company = trim((string) $input->getOption('company'));
            $slug = (new AsciiSlugger('de'))->slug($company)->lower()->toString();
            if ($slug === '') {
                $io->error('Der Name des Mandanten braucht Buchstaben oder Ziffern.');

                return Command::INVALID;
            }

            // Listeners give a new tenant its starter pipeline and groups.
            $tenant = (new Tenant())->setName($company)->setSlug($slug);
            $this->em->persist($tenant);
            $user->setTenant($tenant);
        }

        $this->em->persist($user);
        $this->em->flush();

        $io->success(sprintf('Benutzer "%s" angelegt.', $username));
        if ($generated) {
            $io->writeln(sprintf('Passwort (wird nur einmal angezeigt): %s', $password));
        }

        return Command::SUCCESS;
    }
}
