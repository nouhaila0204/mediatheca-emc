<?php

declare(strict_types=1);

namespace App\DataFixtures;

use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class LocalDemoDatabaseGuard
{
    public function __construct(private EntityManagerInterface $manager)
    {
    }

    #[AsEventListener(event: ConsoleEvents::COMMAND)]
    public function verifyBeforeLoad(ConsoleCommandEvent $event): void
    {
        if ($event->getCommand()?->getName() !== 'doctrine:fixtures:load') {
            return;
        }

        $input = $event->getInput();
        if (!$input->hasParameterOption('--append', true) || $input->hasParameterOption('--em', true)) {
            throw new RuntimeException('Utiliser doctrine:fixtures:load --append avec la connexion par défaut.');
        }

        $connection = $this->manager->getConnection();
        $params = $connection->getParams();
        if (($params['host'] ?? null) !== '127.0.0.1'
            || (int) ($params['port'] ?? 0) !== 3307
            || ($params['dbname'] ?? null) !== 'mediatheca'
            || $connection->fetchOne('SELECT DATABASE()') !== 'mediatheca') {
            throw new RuntimeException('Chargement réservé à la base mediatheca sur 127.0.0.1:3307.');
        }

        foreach ($this->manager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $table = $connection->quoteSingleIdentifier($metadata->getTableName());
            if ($connection->fetchOne("SELECT 1 FROM $table LIMIT 1") !== false) {
                throw new RuntimeException('La base contient déjà des données métier. Le chargement préserve les données en place.');
            }
        }
    }
}
