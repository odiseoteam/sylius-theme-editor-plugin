<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional\Assistant;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Discovery\DocBlockParser;
use Mcp\Capability\Discovery\SchemaGenerator;
use Mcp\Capability\Discovery\SchemaValidator;
use Mcp\Exception\ToolCallException;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ContentFinder;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeWriter;
use Odiseo\SyliusThemeEditorPlugin\Mcp\AdministratorCheck;
use Odiseo\SyliusThemeEditorPlugin\Mcp\GetTheme;
use Odiseo\SyliusThemeEditorPlugin\Mcp\GetThemeOptions;
use Odiseo\SyliusThemeEditorPlugin\Mcp\GetThemePage;
use Odiseo\SyliusThemeEditorPlugin\Mcp\SearchThemeContent;
use Odiseo\SyliusThemeEditorPlugin\Mcp\UpdateThemePage;
use Odiseo\SyliusThemeEditorPlugin\Mcp\UpdateThemeSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use Sylius\Component\Core\Model\AdminUserInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Tests\Odiseo\SyliusThemeEditorPlugin\Functional\ThemeEditorTestCase;

/** The tools as the MCP server of the admin calls them, with the administrator in the request. */
final class McpToolsTest extends ThemeEditorTestCase
{
    use ReadsPagesTrait;

    private const TOOLS = [
        'get_theme' => GetTheme::class,
        'get_theme_options' => GetThemeOptions::class,
        'get_theme_page' => GetThemePage::class,
        'search_theme_content' => SearchThemeContent::class,
        'update_theme_page' => UpdateThemePage::class,
        'update_theme_settings' => UpdateThemeSettings::class,
    ];

    private RequestStack $requests;

    protected function setUp(): void
    {
        parent::setUp();

        $request = new Request();
        $request->attributes->set('_mcp_oauth_admin_user', $this->entityManager()->getRepository(AdminUserInterface::class)->findOneBy(['username' => 'sylius']));
        $this->requests = new RequestStack();
        $this->requests->push($request);
    }

    /** Whoever adds one that publishes has to come here and think about it. */
    public function testThereIsNoWayToPublish(): void
    {
        $classes = array_map(static fn (string $file): string => 'Odiseo\\SyliusThemeEditorPlugin\\Mcp\\' . basename($file, '.php'), glob(__DIR__ . '/../../../src/Mcp/*.php') ?: []);
        $names = [];
        foreach ($classes as $class) {
            self::assertTrue(class_exists($class) || trait_exists($class));
            foreach ((new \ReflectionClass($class))->getAttributes(McpTool::class) as $attribute) {
                $names[] = $attribute->newInstance()->name;
            }
        }

        self::assertEqualsCanonicalizing(array_keys(self::TOOLS), $names);
    }

    /** @param class-string $class */
    #[DataProvider('provideTools')]
    public function testEachToolSaysWhatItIs(string $name, string $class): void
    {
        $tool = (new \ReflectionClass($class))->getAttributes(McpTool::class)[0]->newInstance();

        self::assertSame($name, $tool->name);
        self::assertNotNull($tool->title);
        $writes = str_starts_with($name, 'update_');
        self::assertSame(!$writes, $tool->annotations?->readOnlyHint);
        self::assertFalse($tool->annotations->openWorldHint);
        if ($writes) {
            self::assertFalse($tool->annotations->destructiveHint);
            self::assertStringContainsString('draft', (string) $tool->description);
            self::assertStringContainsString('publish', (string) $tool->description);
        }
        foreach ($this->schema($class)['properties'] as $parameter => $schema) {
            self::assertArrayHasKey('description', $schema, $parameter);
        }
    }

    /** @return iterable<string, array{string, class-string}> */
    public static function provideTools(): iterable
    {
        foreach (self::TOOLS as $name => $class) {
            yield $name => [$name, $class];
        }
    }

    public function testReadingAndChangingAPage(): void
    {
        $revision = $this->revisionOfHome();
        $changes = [
            ['action' => 'add', 'type' => 'hero', 'before' => self::HOME . '|banner', 'values' => ['height' => 'large'], 'blocks' => [
                ['type' => 'heading', 'values' => ['text' => 'New season']],
                ['type' => 'group', 'blocks' => [['type' => 'button', 'values' => ['link' => 'home']]]],
            ]],
            ['action' => 'update', 'key' => self::HOME . '|latest_deals', 'values' => ['title' => null, 'limit' => 8], 'visible' => false, 'name' => null],
            ['action' => 'move', 'key' => self::HOME . '|latest_products', 'after' => self::HOME . '|banner'],
        ];
        self::assertSame([], (new SchemaValidator())->validateAgainstJsonSchema(['page' => 'home', 'revision' => $revision, 'changes' => $changes], $this->schema(UpdateThemePage::class)));

        $json = ($this->updatePage())('home', $revision, $changes);

        self::assertStringNotContainsString("\n", $json, 'Spaces and line breaks are room taken from the conversation.');
        $answer = $this->decode($json);
        self::assertSame(UpdateThemePage::SAVED, $answer['next']);
        self::assertCount(1, (array) $answer['added']);
        self::assertStringContainsString('"New season"', $json);
        $this->shop();
        self::assertSelectorTextNotContains('body', 'New season');
    }

    /** The server reads requests as arrays, and an empty object is an empty array by then. */
    public function testAnEmptyObjectIsAccepted(): void
    {
        $validator = new SchemaValidator();
        $page = $this->decode('{"page": "home", "revision": "x", "changes": [{"action": "add", "type": "hero", "values": {}, "blocks": [{"type": "heading", "values": {}}]}]}');
        self::assertSame([], $validator->validateAgainstJsonSchema($page, $this->schema(UpdateThemePage::class)));
        self::assertSame([], $validator->validateAgainstJsonSchema($this->decode('{"values": {}, "style": "botanic"}'), $this->schema(UpdateThemeSettings::class)));
        self::assertStringContainsString('"lora"', (new UpdateThemeSettings($this->check(), $this->writer()))([], 'botanic'));
    }

    public function testWhatIsWrongIsTold(): void
    {
        $revision = $this->revisionOfHome();

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage("- change 0, limit: It has to be a whole number from 1 to 12.\n- change 1: There is nothing with the key \"nope\" in this page.");

        ($this->updatePage())('home', $revision, [
            ['action' => 'update', 'key' => self::HOME . '|latest_deals', 'values' => ['limit' => 99]],
            ['action' => 'remove', 'key' => 'nope'],
        ]);
    }

    public function testNobodySignedInGetsNothing(): void
    {
        $this->requests = new RequestStack();
        $this->requests->push(new Request());
        /** @var array<string, \Closure(): string> $calls */
        $calls = [
            'theme' => fn (): string => (new GetTheme($this->check(), $this->reader()))(),
            'options' => fn (): string => (new GetThemeOptions($this->check(), $this->options()))(),
            'page' => fn (): string => ($this->getPage())('home'),
            'content' => fn (): string => (new SearchThemeContent($this->check(), $this->finder()))('image'),
            'change' => fn (): string => ($this->updatePage())('home', '', []),
            'settings' => fn (): string => (new UpdateThemeSettings($this->check(), $this->writer()))(['radius' => 1]),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail(sprintf('"%s" answers to anybody.', $name));
            } catch (ToolCallException $exception) {
                self::assertStringContainsString('administrator', $exception->getMessage());
            }
        }
    }

    /** @return array{properties: array<string, array<string, mixed>>} */
    private function schema(string $class): array
    {
        /** @var array{properties: array<string, array<string, mixed>>} $schema */
        $schema = (new SchemaGenerator(new DocBlockParser()))->generate(new \ReflectionMethod($class, '__invoke'));

        return $schema;
    }

    private function getPage(): GetThemePage
    {
        return new GetThemePage($this->check(), $this->reader());
    }

    private function updatePage(): UpdateThemePage
    {
        return new UpdateThemePage($this->check(), $this->writer());
    }

    private function check(): AdministratorCheck
    {
        return new AdministratorCheck($this->requests, new TokenStorage());
    }

    private function writer(): ThemeWriter
    {
        /** @var ThemeWriter $writer */
        $writer = static::getContainer()->get('odiseo_theme_editor.assistant.theme_writer');

        return $writer;
    }

    private function finder(): ContentFinder
    {
        /** @var ContentFinder $finder */
        $finder = static::getContainer()->get('odiseo_theme_editor.assistant.content_finder');

        return $finder;
    }

    private function revisionOfHome(): string
    {
        $revision = $this->decode(($this->getPage())('home'))['revision'];
        self::assertIsString($revision);

        return $revision;
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }
}
