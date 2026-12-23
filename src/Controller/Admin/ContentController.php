<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller\Admin;

use Odiseo\SyliusThemeEditorPlugin\Content\FileTooLargeException;
use Odiseo\SyliusThemeEditorPlugin\Content\InvalidImageException;
use Odiseo\SyliusThemeEditorPlugin\Content\LinkCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\MediaLibrary;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorChannelProvider;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorLocaleProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** What the link and image fields of the editor ask the server. */
final class ContentController
{
    public function __construct(
        private readonly LinkCatalog $linkCatalog,
        private readonly MediaLibrary $mediaLibrary,
        private readonly EditorCsrf $csrf,
        private readonly EditorChannelProvider $channels,
        private readonly EditorLocaleProvider $locales,
    ) {
    }

    /** With "value", the name of what a reference points to; otherwise the resources of a type that match "q". */
    public function links(Request $request): JsonResponse
    {
        $channel = $this->channels->get($request->query->getString('channel'));
        $locale = (null === $channel ? null : $this->locales->pick($channel, $request->query->getString('locale')))
            ?? throw new NotFoundHttpException('There is no such channel to edit.');

        if ($request->query->has('value')) {
            return new JsonResponse(['label' => $this->linkCatalog->label($request->query->getString('value'), $locale)]);
        }

        return new JsonResponse(['items' => $this->linkCatalog->search($request->query->getString('type'), trim($request->query->getString('q')), $locale)]);
    }

    public function media(): JsonResponse
    {
        return new JsonResponse(['items' => $this->mediaLibrary->all()]);
    }

    public function upload(Request $request): JsonResponse
    {
        $this->csrf->check($request);

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            // PHP runs a request over its post_max_size without its files.
            if ($request->server->getInt('CONTENT_LENGTH') > $this->mediaLibrary->maxSize()) {
                throw new HttpException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'The file is too large.');
            }

            throw new BadRequestHttpException('An image is expected in "file".');
        }

        try {
            return new JsonResponse($this->mediaLibrary->store($file));
        } catch (FileTooLargeException $exception) {
            throw new HttpException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, $exception->getMessage(), $exception);
        } catch (InvalidImageException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }
    }
}
