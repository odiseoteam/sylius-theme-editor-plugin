<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeReader;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeWriter;
use Symfony\Component\HttpFoundation\Response;

/** What the editor knows about the changes of an assistant. */
final class AssistantDraftTest extends ThemeEditorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsAdmin();
    }

    public function testTheEditorKnowsAnAssistantChangedTheDraft(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('By a person')]);
        self::assertNull($this->state('home')['assistant']);

        $this->assistantHidesTheBanner();

        $assistant = $this->assistant($this->state('home'));
        self::assertFalse($assistant['editedSince']);
        self::assertGreaterThan(new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable($assistant['changedAt']));
        self::assertNotNull($this->state('cart')['assistant'], 'The draft is one for all the pages.');
    }

    public function testSavingAfterwardsSaysSo(): void
    {
        $this->assistantHidesTheBanner();

        $answer = $this->json($this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('By a person')]));

        self::assertTrue($this->assistant($answer)['editedSince']);
    }

    public function testTheRevisionsAreTheOnesOfTheState(): void
    {
        $this->assistantHidesTheBanner();

        foreach (['home', 'product', 'cart'] as $page) {
            $state = $this->state($page);
            $answer = $this->revisions($page);

            self::assertSame($state['revisions'], $answer['revisions'], $page);
            self::assertTrue($answer['hasDraft']);
            self::assertSame($state['assistant'], $answer['assistant']);
        }
    }

    public function testUndoingBringsBackWhatThereWas(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('By a person')]);
        $before = $this->state('home')['revisions'];
        $this->assistantHidesTheBanner();

        $answer = $this->json($this->undoAssistant($this->assistant($this->state('home'))['revision']));

        self::assertSame(['hasDraft' => true], $answer);
        $state = $this->state('home');
        self::assertSame($before, $state['revisions']);
        self::assertNull($state['assistant']);
    }

    public function testUndoingAfterSomebodyEditedIsAConflict(): void
    {
        $this->assistantHidesTheBanner();
        $seen = $this->assistant($this->state('home'))['revision'];
        $this->saveSections('home', 'sylius_shop.base.header', [$this->coreSection('top_bar', false), ...array_map($this->coreSection(...), ['content', 'navbar', 'flashes'])]);

        self::assertSame(Response::HTTP_CONFLICT, $this->undoAssistant($seen)->getStatusCode());
        self::assertTrue($this->assistant($this->state('home'))['editedSince']);
        self::assertSame(Response::HTTP_CONFLICT, $this->undoAssistant('')->getStatusCode());
    }

    public function testUndoingNeedsTheToken(): void
    {
        $this->assistantHidesTheBanner();

        self::assertSame(Response::HTTP_FORBIDDEN, $this->undoAssistant($this->assistant($this->state('home'))['revision'], 'nope')->getStatusCode());
        self::assertNotNull($this->state('home')['assistant']);
    }

    public function testOnlyAnAdministratorAsks(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/admin/theme-editor/home/revisions');

        self::assertResponseRedirects();
    }

    private function assistantHidesTheBanner(): void
    {
        /** @var ThemeReader $reader */
        $reader = static::getContainer()->get('odiseo_theme_editor.assistant.theme_reader');
        /** @var ThemeWriter $writer */
        $writer = static::getContainer()->get('odiseo_theme_editor.assistant.theme_writer');
        $writer->changePage(null, 'home', $reader->page(null, 'home', null, null)['revision'], [['action' => 'update', 'key' => self::HOME . '|banner', 'visible' => false]], null);
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return array{changedAt: string, editedSince: bool, revision: string}
     */
    private function assistant(array $answer): array
    {
        self::assertIsArray($answer['assistant']);
        /** @var array{changedAt: string, editedSince: bool, revision: string} $assistant */
        $assistant = $answer['assistant'];

        return $assistant;
    }

    /** @return array<string, mixed> */
    private function revisions(string $page): array
    {
        $this->client->request('GET', sprintf('/admin/theme-editor/%s/revisions', $page));
        self::assertResponseIsSuccessful();

        return $this->json($this->client->getResponse());
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }
}
