<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Sylius\Component\Core\Model\AdminUserInterface;

final class VersionHistoryTest extends ThemeEditorTestCase
{
    public function testAVersionSaysWhoPublishedIt(): void
    {
        $this->nameTheAdmin('Jane', 'Doe');
        $this->signInAsAdmin();

        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Published')]);
        $this->publish();
        self::assertResponseIsSuccessful();

        self::assertSame('Jane Doe', $this->lastAuthor());
    }

    public function testAnAdministratorWithoutANameIsKnownByTheUserName(): void
    {
        $this->nameTheAdmin(null, null);
        $this->signInAsAdmin();

        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Published')]);
        $this->publish();

        self::assertSame('sylius', $this->lastAuthor());
    }

    private function nameTheAdmin(?string $firstName, ?string $lastName): void
    {
        $admin = $this->entityManager()->getRepository(AdminUserInterface::class)->findOneBy(['username' => 'sylius']);
        self::assertInstanceOf(AdminUserInterface::class, $admin);
        $admin->setFirstName($firstName);
        $admin->setLastName($lastName);
        $this->entityManager()->flush();
    }

    private function lastAuthor(): mixed
    {
        return $this->connection()->fetchOne('SELECT author FROM odiseo_theme_editor_version ORDER BY version DESC');
    }
}
