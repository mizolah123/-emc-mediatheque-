<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201200252 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(20) NOT NULL, position INT NOT NULL, contributor_id INT NOT NULL, work_id INT DEFAULT NULL, edition_id INT DEFAULT NULL, INDEX IDX_EA351E157A19A357 (contributor_id), INDEX IDX_EA351E15BB3453DB (work_id), INDEX IDX_EA351E1574281A5E (edition_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contributor (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, open_library_key VARCHAR(30) DEFAULT NULL, INDEX IDX_DA6F97935E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy_item (id INT AUTO_INCREMENT NOT NULL, barcode VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, acquired_at DATE NOT NULL, note VARCHAR(255) DEFAULT NULL, edition_id INT NOT NULL, home_site_id INT NOT NULL, current_site_id INT NOT NULL, UNIQUE INDEX UNIQ_CE7535E297AE0266 (barcode), INDEX IDX_CE7535E27B00651C (status), INDEX IDX_CE7535E274281A5E (edition_id), INDEX IDX_CE7535E2439DDD1E (home_site_id), INDEX IDX_CE7535E25CB093C3 (current_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, isbn VARCHAR(13) DEFAULT NULL, publisher VARCHAR(255) DEFAULT NULL, published_year INT DEFAULT NULL, language VARCHAR(40) DEFAULT NULL, page_count INT DEFAULT NULL, cover_url VARCHAR(500) DEFAULT NULL, replacement_price_cents INT NOT NULL, work_id INT NOT NULL, UNIQUE INDEX UNIQ_A891181FCC1CF4E6 (isbn), INDEX IDX_A891181FBB3453DB (work_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan (id INT AUTO_INCREMENT NOT NULL, loaned_at DATETIME NOT NULL, due_at DATETIME NOT NULL, returned_at DATETIME DEFAULT NULL, renewals INT NOT NULL, copy_id INT NOT NULL, member_id INT NOT NULL, site_id INT NOT NULL, INDEX IDX_C5D30D03530929C8 (returned_at), INDEX IDX_C5D30D035303022F (due_at), INDEX IDX_C5D30D03A8752772 (copy_id), INDEX IDX_C5D30D037597D3FE (member_id), INDEX IDX_C5D30D03F6BD1646 (site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `member` (id INT AUTO_INCREMENT NOT NULL, card_number VARCHAR(20) NOT NULL, subscription_ends_at DATE NOT NULL, phone VARCHAR(30) DEFAULT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, plan_id INT NOT NULL, home_site_id INT NOT NULL, UNIQUE INDEX UNIQ_70E4FA78E4AF4C20 (card_number), UNIQUE INDEX UNIQ_70E4FA78A76ED395 (user_id), INDEX IDX_70E4FA78E899029B (plan_id), INDEX IDX_70E4FA78439DDD1E (home_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE penalty (id INT AUTO_INCREMENT NOT NULL, reason VARCHAR(20) NOT NULL, amount_cents INT NOT NULL, created_at DATETIME NOT NULL, paid_at DATETIME DEFAULT NULL, note VARCHAR(255) DEFAULT NULL, member_id INT NOT NULL, loan_id INT DEFAULT NULL, INDEX IDX_AFE28FD87597D3FE (member_id), INDEX IDX_AFE28FD8CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, ready_at DATETIME DEFAULT NULL, expires_at DATETIME DEFAULT NULL, closed_at DATETIME DEFAULT NULL, member_id INT NOT NULL, edition_id INT NOT NULL, pickup_site_id INT NOT NULL, assigned_copy_id INT DEFAULT NULL, INDEX IDX_42C849557B00651C (status), INDEX IDX_42C849557597D3FE (member_id), INDEX IDX_42C8495574281A5E (edition_id), INDEX IDX_42C84955999F10EB (pickup_site_id), INDEX IDX_42C84955A2ED9FFD (assigned_copy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE site (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, address VARCHAR(255) DEFAULT NULL, UNIQUE INDEX UNIQ_694309E45E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription_plan (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(80) NOT NULL, max_loans INT NOT NULL, loan_duration_days INT NOT NULL, max_renewals INT NOT NULL, yearly_price_cents INT NOT NULL, UNIQUE INDEX UNIQ_EA664B635E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE transfer (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, sent_at DATETIME NOT NULL, received_at DATETIME DEFAULT NULL, reason VARCHAR(255) DEFAULT NULL, copy_id INT NOT NULL, from_site_id INT NOT NULL, to_site_id INT NOT NULL, reservation_id INT DEFAULT NULL, INDEX IDX_4034A3C0A8752772 (copy_id), INDEX IDX_4034A3C070E3F5E9 (from_site_id), INDEX IDX_4034A3C078252BB3 (to_site_id), INDEX IDX_4034A3C0B83297E7 (reservation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, type VARCHAR(10) NOT NULL, summary LONGTEXT DEFAULT NULL, first_published_year INT DEFAULT NULL, INDEX IDX_534E68802B36786B (title), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE contribution ADD CONSTRAINT FK_EA351E157A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id)');
        $this->addSql('ALTER TABLE contribution ADD CONSTRAINT FK_EA351E15BB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE contribution ADD CONSTRAINT FK_EA351E1574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE copy_item ADD CONSTRAINT FK_CE7535E274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE copy_item ADD CONSTRAINT FK_CE7535E2439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE copy_item ADD CONSTRAINT FK_CE7535E25CB093C3 FOREIGN KEY (current_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy_item (id)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D037597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03F6BD1646 FOREIGN KEY (site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA78A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA78E899029B FOREIGN KEY (plan_id) REFERENCES subscription_plan (id)');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA78439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD87597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD8CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849557597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955999F10EB FOREIGN KEY (pickup_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955A2ED9FFD FOREIGN KEY (assigned_copy_id) REFERENCES copy_item (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0A8752772 FOREIGN KEY (copy_id) REFERENCES copy_item (id)');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C070E3F5E9 FOREIGN KEY (from_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C078252BB3 FOREIGN KEY (to_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE contribution DROP FOREIGN KEY FK_EA351E157A19A357');
        $this->addSql('ALTER TABLE contribution DROP FOREIGN KEY FK_EA351E15BB3453DB');
        $this->addSql('ALTER TABLE contribution DROP FOREIGN KEY FK_EA351E1574281A5E');
        $this->addSql('ALTER TABLE copy_item DROP FOREIGN KEY FK_CE7535E274281A5E');
        $this->addSql('ALTER TABLE copy_item DROP FOREIGN KEY FK_CE7535E2439DDD1E');
        $this->addSql('ALTER TABLE copy_item DROP FOREIGN KEY FK_CE7535E25CB093C3');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D037597D3FE');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03F6BD1646');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78A76ED395');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78E899029B');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78439DDD1E');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD87597D3FE');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD8CE73868F');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849557597D3FE');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495574281A5E');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955999F10EB');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955A2ED9FFD');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0A8752772');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C070E3F5E9');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C078252BB3');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0B83297E7');
        $this->addSql('DROP TABLE contribution');
        $this->addSql('DROP TABLE contributor');
        $this->addSql('DROP TABLE copy_item');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE `member`');
        $this->addSql('DROP TABLE penalty');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE site');
        $this->addSql('DROP TABLE subscription_plan');
        $this->addSql('DROP TABLE transfer');
        $this->addSql('DROP TABLE `user`');
        $this->addSql('DROP TABLE work');
    }
}
