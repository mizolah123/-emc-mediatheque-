<?php

namespace App\Command;

use App\Repository\SiteRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Charge les données de démonstration uniquement si la base est vide :
 * on peut relancer « docker compose up » sans écraser les données saisies.
 */
#[AsCommand(name: 'app:demo:load-if-empty', description: 'Charge les fixtures de démonstration si la base ne contient aucun site')]
class LoadDemoIfEmptyCommand extends Command
{
    public function __construct(private readonly SiteRepository $sites)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->sites->count([]) > 0) {
            $output->writeln('[demo] Données déjà présentes : chargement ignoré.');

            return Command::SUCCESS;
        }
        if (!$this->getApplication()?->has('doctrine:fixtures:load')) {
            $output->writeln('<error>[demo] DoctrineFixturesBundle absent (environnement prod ?).</error>');

            return Command::FAILURE;
        }

        $output->writeln('[demo] Base vide : chargement des données de démonstration (environ 1 minute)…');
        $load = new ArrayInput(['--append' => true]);
        $load->setInteractive(false);

        return $this->getApplication()->find('doctrine:fixtures:load')->run($load, $output);
    }
}
