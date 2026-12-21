<?php

declare(strict_types=1);

namespace App\Domain\Notification\Command;

use App\Domain\Notification\Service\PushNotificationService;
use App\Domain\User\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:push:test-send',
    description: 'Envoie une notification push de test a un utilisateur (diagnostic)',
)]
class PushTestSendCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly PushNotificationService $pushNotificationService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Email de l\'utilisateur destinataire');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = (string) $input->getArgument('email');

        $user = $this->userRepository->findOneBy(['email' => $email]);
        if ($user === null) {
            $io->error(sprintf('Utilisateur introuvable : %s', $email));

            return Command::FAILURE;
        }

        $this->pushNotificationService->notifyUser(
            $user,
            'Notification de test',
            'Ceci est une notification de test TOA — si tu la vois, tout fonctionne.',
        );

        $io->success(sprintf('Notification de test envoyee a %s', $email));

        return Command::SUCCESS;
    }
}
