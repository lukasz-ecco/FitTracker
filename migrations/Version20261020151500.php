<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Dodaje kolumnę normalized_name do tabeli exercises wraz z indeksem idx_exercises_normalized_name
 * oraz automatycznie uzupełnia istniejące rekordy znormalizowanymi nazwami bez polskich znaków.
 */
final class Version20261020151500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add normalized_name column and index to exercises table and populate existing data with transliterated ASCII names';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercises ADD COLUMN IF NOT EXISTS normalized_name VARCHAR(150) DEFAULT NULL');
        $this->addSql("UPDATE exercises SET normalized_name = TRANSLATE(LOWER(name), 'ąćęłńóśźżĄĆĘŁŃÓŚŹŻ', 'acelnoszzacelnoszz') WHERE normalized_name IS NULL");
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_exercises_normalized_name ON exercises (normalized_name)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_exercises_normalized_name');
        $this->addSql('ALTER TABLE exercises DROP COLUMN IF EXISTS normalized_name');
    }
}

