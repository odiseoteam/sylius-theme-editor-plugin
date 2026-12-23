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

    public function testAnOldVersionComesBack(): void
    {
        $this->signInAsAdmin();
        $this->publishHero('First');
        $this->publishHero('Second');

        $this->restore($this->versions()[1]['id']);
        self::assertResponseIsSuccessful();
        self::assertSame(['hasDraft' => true], $this->answer());

        $this->preview('home');
        self::assertSelectorTextContains('body', 'First');
        $this->shop();
        self::assertSelectorTextContains('body', 'Second');

        $this->publish();
        $this->shop();
        self::assertSelectorTextContains('body', 'First');
        self::assertCount(4, $this->versions());
    }

    public function testTheShopWithoutTheEditorComesBack(): void
    {
        $this->signInAsAdmin();
        $this->publishHero('Not for long');
        $original = $this->versions()[1];
        self::assertNull($original['publishedAt']);

        $this->restore($original['id']);
        $this->publish();

        $this->preview('home');
        self::assertSame(['banner', 'latest_deals', 'new_collection', 'latest_products'], $this->renderedSections(self::HOME));
    }

    public function testItSaysWhatChanged(): void
    {
        $this->signInAsAdmin();
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Published')]);
        $this->saveSections('home', 'sylius_shop.base.header.content', [$this->coreSection('logo', visible: false)]);
        $this->saveSections('home', 'sylius_shop.base.header', [$this->coreSection('content', visible: false)]);
        $this->saveTheme(['primary' => '#d6336c']);
        $this->publish();

        $versions = $this->versions();

        self::assertSame(['Home page', 'Header', 'Theme settings'], $versions[0]['changes']);
        self::assertSame([], $versions[1]['changes']);
        self::assertNotNull($versions[0]['publishedAt']);
        self::assertEqualsWithDelta(time(), (new \DateTimeImmutable($versions[0]['publishedAt']))->getTimestamp(), 60);
    }

    public function testUnpublishedChangesAreNotReplacedWithoutAsking(): void
    {
        $this->signInAsAdmin();
        $this->publishHero('First');
        $this->publishHero('Second');
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Someone is on it')]);
        $first = $this->versions()[1]['id'];

        self::assertSame(409, $this->restore($first)->getStatusCode());
        $this->preview('home');
        self::assertSelectorTextContains('body', 'Someone is on it');

        self::assertSame(200, $this->restore($first, replaceDraft: true)->getStatusCode());
        $this->preview('home');
        self::assertSelectorTextContains('body', 'First');
    }

    public function testAVersionOfAnotherChannelIsNotFound(): void
    {
        $this->signInAsAdmin();
        $this->connection()->insert('odiseo_theme_editor_version', ['scope' => 'channel:ANOTHER', 'version' => 7, 'zones' => '[]', 'documents' => '{}']);

        self::assertSame(404, $this->restore(7)->getStatusCode());
        self::assertSame([], $this->versions());
    }

    public function testASectionWhoseTypeIsGoneIsKept(): void
    {
        $this->signInAsAdmin();
        $this->publishHero('Published');
        $this->connection()->update('odiseo_theme_editor_version', [
            'documents' => json_encode([self::HOME => ['order' => ['old', 'banner'], 'sections' => ['old' => ['type' => 'gone', 'settings' => ['text' => 'Kept']]]]], \JSON_THROW_ON_ERROR),
        ], ['version' => 1]);

        self::assertSame(200, $this->restore(1)->getStatusCode());

        $this->preview('home');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Kept', $this->homeDraft());

        $this->saveSections('home', self::HOME, $this->homeSections());
        self::assertStringContainsString('Kept', $this->homeDraft());
    }

    public function testItNeedsTheToken(): void
    {
        $this->signInAsAdmin();
        $this->publishHero('Published');

        self::assertSame(403, $this->restore(1, csrf: 'another')->getStatusCode());
    }

    public function testItNeedsAnAdministrator(): void
    {
        $this->client->request('GET', '/admin/theme-editor/_versions');

        self::assertResponseRedirects();
    }

    private function publishHero(string $text): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero($text)]);
        $this->publish();
        self::assertResponseIsSuccessful();
    }

    private function homeDraft(): string
    {
        /** @var string|false $document */
        $document = $this->connection()->fetchOne("SELECT document FROM odiseo_theme_editor_layout WHERE stage = 'draft' AND zone = ?", [self::HOME]);

        return (string) $document;
    }

    private function answer(): mixed
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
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
