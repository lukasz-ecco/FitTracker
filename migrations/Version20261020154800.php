<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Aktualizacja nazwy ćwiczenia ID 523 na poprawną formę:
 * "Rozpiętki na maszynie siedząc (Butterfly / Pec Deck)"
 * oraz zaktualizowanie normalized_name.
 */
final class Version20261020154800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Poprawa nazwy ćwiczenia ID 523 (Butterfly / Pec Deck)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            UPDATE exercises 
            SET name = 'Rozpiętki na maszynie siedząc (Butterfly / Pec Deck)',
                normalized_name = 'rozpietki na maszynie siedzac (butterfly / pec deck)'
            WHERE id = 523
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("
            UPDATE exercises 
            SET name = 'Muchówka z ciężarkiem na haczyku',
                normalized_name = 'muchowka z ciezarkiem na haczyku'
            WHERE id = 523
        ");
    }
}

