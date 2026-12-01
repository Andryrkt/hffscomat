<?php

namespace App\Command\admin;

use App\Service\Admin\GuideVerificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class SynchroniserGuideVerificationCommand extends Command
{
    protected static $defaultName = 'app:guide-verification:synchroniser-ips';

    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Aligne le guide de vérification sur les familles IPS (libellés agr_tab STA).')
            ->setHelp(
                "Pour chaque ligne du guide de vérification :\n" .
                    "  • code famille connu d'IPS     → libellé remplacé par celui d'IPS\n" .
                    "  • '*' (toutes les familles)    → conservée\n" .
                    "  • sans code ou code inconnu    → ligne supprimée\n\n" .
                    "Sans option, la commande affiche seulement ce qui serait fait.\n\n" .
                    "Usage :\n" .
                    "  php bin/console app:guide-verification:synchroniser-ips            (simulation)\n" .
                    "  php bin/console app:guide-verification:synchroniser-ips --executer (applique)"
            )
            ->addOption('executer', null, InputOption::VALUE_NONE, 'Applique les modifications (sinon simulation)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $executer = (bool) $input->getOption('executer');

        $io->title('Guide de vérification : synchronisation avec IPS' . ($executer ? '' : ' (simulation)'));

        $rapport = (new GuideVerificationService($this->entityManager))->synchroniserAvecIps($executer);

        $io->table(
            ['Id', 'Constructeur', 'Code', 'Libellé actuel', 'Nouveau libellé', 'Action'],
            array_map(fn(array $l) => [$l['id'], $l['constructeurs'], $l['codes'] ?: '-', $l['avant'], $l['apres'] ?? '-', $l['action']], $rapport)
        );

        $modifiees = count(array_filter($rapport, fn(array $l) => $l['action'] !== 'inchangée'));
        if ($modifiees === 0) {
            $io->success('Le guide est déjà aligné sur IPS.');
        } elseif ($executer) {
            $io->success("$modifiees ligne(s) modifiée(s) ou supprimée(s).");
        } else {
            $io->note("$modifiees ligne(s) seraient modifiées ou supprimées. Relancez avec --executer pour appliquer.");
        }

        return Command::SUCCESS;
    }
}
