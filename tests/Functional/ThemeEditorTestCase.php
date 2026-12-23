<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Core\Model\AdminUserInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requests against the test application over the default Sylius fixtures. DAMA rolls every test back.
 * The format of the editor's requests and answers is known here only, so the tests read as what a
 * merchant does.
 */
abstract class ThemeEditorTestCase extends WebTestCase
{
    protected const HOME = 'sylius_shop.homepage.index';

    private const TABLES = ['odiseo_theme_editor_layout', 'odiseo_theme_editor_version', 'odiseo_theme_editor_page_translation', 'odiseo_theme_editor_page'];

    protected KernelBrowser $client;

    /** The channel to edit; the first one when null. */
    protected ?string $channel = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        // The demo fixtures must not reach the tests.
        foreach (self::TABLES as $table) {
            $this->connection()->executeStatement('DELETE FROM ' . $table);
        }
    }

    protected function signInAsAdmin(): void
    {
        $admin = $this->entityManager()->getRepository(AdminUserInterface::class)->findOneBy(['username' => 'sylius']);
        self::assertInstanceOf(AdminUserInterface::class, $admin);
        $this->client->loginUser($admin, 'admin');
    }

    /** @return array<string, mixed> what the editor page hands to its script */
    protected function editorConfig(string $page = 'home'): array
    {
        $crawler = $this->client->request('GET', $this->editorUrl($page));
        self::assertResponseIsSuccessful();

        return self::decode((string) $crawler->filter('[data-controller="theme-editor"]')->attr('data-theme-editor-config-value'));
    }

    /** @return array<string, mixed> */
    protected function state(string $page, string $query = ''): array
    {
        $url = $this->editorUrl($page . '/state');
        $this->client->request('GET', '' === $query ? $url : $url . (str_contains($url, '?') ? '&' : '?') . $query);
        self::assertResponseIsSuccessful();

        return self::decode((string) $this->client->getResponse()->getContent());
    }

    /**
     * @param list<array<string, mixed>> $sections every section of the hook, in order
     * @param string|null $revision the one this edit started from; the current one when null
     */
    protected function saveSections(string $page, string $hook, array $sections, ?string $csrf = null, ?string $revision = null): Response
    {
        $revision ??= $this->revision($page, $hook);

        return $this->send('PUT', $page, 'draft', ['zones' => [$hook => ['revision' => $revision, 'sections' => $sections]]], $csrf);
    }

    /** @param array<string, mixed> $values */
    protected function saveTheme(array $values, ?string $revision = null): Response
    {
        $revision ??= $this->revision('home', '@theme');

        return $this->send('PUT', 'home', 'draft', ['theme' => ['revision' => $revision, 'values' => $values]]);
    }

    protected function revision(string $page, string $zone): string
    {
        /** @var array<string, string> $revisions */
        $revisions = $this->state($page)['revisions'];

        return $revisions[$zone];
    }

    /** @param array<string, string> $revisions what the editor had on screen, by zone */
    protected function publish(array $revisions = []): Response
    {
        return $this->send('POST', 'home', 'publish', ['revisions' => (object) $revisions]);
    }

    protected function discard(): Response
    {
        return $this->send('POST', 'home', 'discard');
    }

    /** @param string $revision the one of the changes, as the editor shows them */
    protected function undoAssistant(string $revision, ?string $csrf = null): Response
    {
        return $this->send('POST', 'home', 'undo-assistant', ['revision' => $revision], $csrf);
    }

    /** @return list<array{id: int, publishedAt: string|null, author: string|null, changes: list<string>, restoreUrl: string}> */
    protected function versions(): array
    {
        $this->client->request('GET', $this->editorUrl('_versions'));
        self::assertResponseIsSuccessful();
        /** @var list<array{id: int, publishedAt: string|null, author: string|null, changes: list<string>, restoreUrl: string}> $versions */
        $versions = self::decode((string) $this->client->getResponse()->getContent())['versions'];

        return $versions;
    }

    protected function restore(int $version, bool $replaceDraft = false, ?string $csrf = null): Response
    {
        return $this->send('POST', '_versions', $version . '/restore', ['replaceDraft' => $replaceDraft], $csrf ?? $this->csrf());
    }

    protected function shop(string $path = '/en_US/'): Crawler
    {
        return $this->client->request('GET', $path);
    }

    /** The page as the editor shows it: the draft, with its markers. */
    protected function preview(string $page): Crawler
    {
        $url = $this->state($page)['previewUrl'];
        self::assertIsString($url);

        return $this->client->request('GET', $url);
    }

    /** @return array<string, mixed> a section configured in code, as the editor sends it */
    protected function coreSection(string $id, bool $visible = true): array
    {
        return ['id' => $id, 'type' => null, 'visible' => $visible, 'values' => new \stdClass()];
    }

    /**
     * @param array<string, mixed> $values
     * @param list<array<string, mixed>> $blocks
     *
     * @return array<string, mixed>
     */
    protected function addedSection(string $id, string $type, array $values = [], array $blocks = []): array
    {
        return ['id' => $id, 'type' => $type, 'visible' => true, 'values' => (object) $values, 'blocks' => $blocks];
    }

    /** @return array<string, mixed> a hero whose heading says $text */
    protected function hero(string $text): array
    {
        return $this->addedSection('hero_test', 'hero', [], [
            ['id' => 'heading_test', 'type' => 'heading', 'visible' => true, 'values' => ['text' => $text]],
        ]);
    }

    /** @return list<array<string, mixed>> the home page as configured in code */
    protected function homeSections(): array
    {
        return array_map($this->coreSection(...), ['banner', 'latest_deals', 'new_collection', 'latest_products']);
    }

    /** @return list<string> the sections of a hook, in the order the preview renders them */
    protected function renderedSections(string $hook): array
    {
        preg_match_all(
            sprintf('/<!--te-node:%s\|([a-z0-9_]+)-->/', preg_quote($hook, '/')),
            (string) $this->client->getResponse()->getContent(),
            $matches,
        );

        return $matches[1];
    }

    protected function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');

        return $entityManager;
    }

    protected function connection(): Connection
    {
        return $this->entityManager()->getConnection();
    }

    private function csrf(): string
    {
        $csrf = $this->editorConfig()['csrf'];
        self::assertIsString($csrf);

        return $csrf;
    }

    private function editorUrl(string $path): string
    {
        return '/admin/theme-editor/' . $path . (null === $this->channel ? '' : '?channel=' . $this->channel);
    }

    /** @param array<string, mixed>|null $body */
    private function send(string $method, string $page, string $action, ?array $body = null, ?string $csrf = null): Response
    {
        $csrf ??= $this->editorConfig($page)['csrf'];
        self::assertIsString($csrf);

        $this->client->request(
            $method,
            $this->editorUrl($page . '/' . $action),
            server: ['HTTP_X_CSRF_TOKEN' => $csrf, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR),
        );

        return $this->client->getResponse();
    }

    /** @return array<string, mixed> */
    private static function decode(string $json): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }
}
