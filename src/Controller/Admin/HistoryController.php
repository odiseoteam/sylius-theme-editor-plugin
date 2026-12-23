<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller\Admin;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorChannelProvider;
use Odiseo\SyliusThemeEditorPlugin\Editor\VersionList;
use Odiseo\SyliusThemeEditorPlugin\Layout\DraftExistsException;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutHistoryInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** The published versions of a channel. */
final class HistoryController
{
    public function __construct(
        private readonly EditorCsrf $csrf,
        private readonly EditorChannelProvider $channels,
        private readonly LayoutScopeResolverInterface $scopes,
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly VersionList $versionList,
        private readonly LayoutHistoryInterface $history,
        private readonly LayoutStorageInterface $storage,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function versions(Request $request): JsonResponse
    {
        $channel = $this->channel($request);
        $scope = $this->scopes->forChannel($channel);

        return new JsonResponse(['versions' => array_map(fn (array $version): array => $version + [
            'restoreUrl' => $this->urlGenerator->generate('odiseo_theme_editor_admin_version_restore', ['version' => $version['id'], 'channel' => $channel->getCode()]),
        ], $this->versionList->build($this->catalogs->forScope($scope), $scope))]);
    }

    /** Leaves the version as the draft. Nothing changes, and the answer is a 409, when it would replace another one without having been told to. */
    public function restore(Request $request, int $version): JsonResponse
    {
        $scope = $this->scopes->forChannel($this->channel($request));
        $this->csrf->check($request);
        $documents = $this->history->documents($scope, $version) ?? throw new NotFoundHttpException('There is no such version.');

        try {
            $this->storage->restore($scope, $documents, $request->getPayload()->getBoolean('replaceDraft'));
        } catch (DraftExistsException) {
            return new JsonResponse(['revisions' => new \stdClass()], Response::HTTP_CONFLICT);
        }

        return new JsonResponse(['hasDraft' => $this->storage->hasDraft($scope)]);
    }

    private function channel(Request $request): ChannelInterface
    {
        return $this->channels->get($request->query->getString('channel')) ?? throw new NotFoundHttpException('There is no such channel to edit.');
    }
}
