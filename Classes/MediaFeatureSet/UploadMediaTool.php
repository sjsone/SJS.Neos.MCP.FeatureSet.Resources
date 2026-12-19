<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Media\Domain\Model\Asset;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Model\Tag;
use Neos\Media\Domain\Model\ThumbnailConfiguration;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Repository\TagRepository;
use Neos\Media\Domain\Service\ThumbnailService;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\Tool\Input;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ArraySchema;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

class UploadMediaTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetRepository $assetRepository;

    #[Flow\Inject]
    protected TagRepository $tagRepository;

    #[Flow\Inject]
    protected AssetCollectionRepository $assetCollectionRepository;

    #[Flow\Inject]
    protected ResourceManager $resourceManager;

    #[Flow\Inject]
    protected ThumbnailService $thumbnailService;

    #[Flow\Inject]
    protected PersistenceManagerInterface $persistenceManager;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'upload_media',
            description: 'Uploads/creates a new media asset from a data URI (e.g. "data:image/png;base64,iVBORw..."). Optionally assigns tags (by label) and asset collections (by title) during creation.',
            inputSchema: new ObjectSchema(properties: [
                'data' => new StringSchema(
                    description: 'Data URI containing the file content (e.g. "data:image/png;base64,iVBORw..."). Per MCP SEP-2356 file input direction.'
                )->required(),
                'title' => new StringSchema(
                    description: 'Optional title for the asset. Defaults to the filename.'
                ),
                'caption' => new StringSchema(
                    description: 'Optional caption/description for the asset.'
                ),
                'tags' => new ArraySchema(
                    description: 'Optional list of tag labels to assign to the asset. Tags that do not exist will be created.',
                    items: new StringSchema()
                ),
                'collections' => new ArraySchema(
                    description: 'Optional list of asset collection titles to add the asset to. Collections that do not exist will be created.',
                    items: new StringSchema()
                ),
            ]),
            annotations: new Annotations(
                title: 'Upload Media'
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $dataUri = Input::optionalString($input['data'] ?? null, 'data');
        $title = Input::optionalString($input['title'] ?? null, 'title');
        $caption = Input::optionalString($input['caption'] ?? null, 'caption');
        $tagLabels = $input['tags'] ?? [];
        $collectionTitles = $input['collections'] ?? [];

        if ($dataUri === null) {
            return Content::text('Provide data as a data URI.');
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'neos-mcp-upload-');
        if ($temporaryPath === false) {
            throw new \RuntimeException('Could not create temporary file for upload');
        }

        try {
            // data URI: "data:<mediatype>;base64,<data>" or "data:<mediatype>,<data>"
            $parsed = $this->parseDataUri($dataUri);
            $fileContent = $parsed['content'];
            $filename = $parsed['filename'];

            if (file_put_contents($temporaryPath, $fileContent) === false) {
                throw new \RuntimeException('Could not write content to temporary file');
            }

            $resource = $this->resourceManager->importResource($temporaryPath);
        } finally {
            @unlink($temporaryPath);
        }

        $resource->setFilename($filename);

        $asset = new Asset($resource);
        $asset->setTitle($title ?? $filename);
        if ($caption !== null) {
            $asset->setCaption($caption);
        }

        $this->assetRepository->add($asset);

        // Flush persistence so the asset is visible immediately in the backend
        $this->persistenceManager->persistAll();

        // Trigger synchronous preview thumbnail generation (400px max, no upscaling)
        // Only for image types — PDFs etc. get an icon representation automatically
        if (\str_starts_with($asset->getMediaType(), 'image/')) {
            $previewConfig = new ThumbnailConfiguration(
                width: null,
                maximumWidth: 400,
                height: null,
                maximumHeight: 400,
                allowCropping: false,
                allowUpScaling: false,
                async: false,
            );
            $this->thumbnailService->getThumbnail($asset, $previewConfig);
        }

        if (\is_array($tagLabels)) {
            foreach ($tagLabels as $tagLabel) {
                if (!\is_string($tagLabel)) {
                    continue;
                }
                $tag = $this->tagRepository->findOneByLabel($tagLabel);
                if ($tag === null) {
                    $tag = new Tag($tagLabel);
                    $this->tagRepository->add($tag);
                }
                $asset->addTag($tag);
            }
            if (\count($tagLabels) > 0) {
                $this->assetRepository->update($asset);
            }
        }

        if (\is_array($collectionTitles)) {
            foreach ($collectionTitles as $collectionTitle) {
                if (!\is_string($collectionTitle)) {
                    continue;
                }
                $collection = $this->findCollectionByTitle($collectionTitle);
                if ($collection === null) {
                    $collection = new AssetCollection($collectionTitle);
                    $this->assetCollectionRepository->add($collection);
                }
                $collection->addAsset($asset);
                $this->assetCollectionRepository->update($collection);
            }
        }

        return Content::structuredWithFallback([
            'status' => 'success',
            'message' => 'Asset uploaded successfully',
            'asset' => $this->assetToArray($asset),
        ]);
    }

    /**
     * Parse a data URI into its binary content and a derived filename.
     *
     * Format: "data:[<mediatype>][;base64],<data>"
     *
     * @return array{content: string, filename: string}
     */
    protected function parseDataUri(string $dataUri): array
    {
        if (!\str_starts_with($dataUri, 'data:')) {
            throw new \InvalidArgumentException('Invalid data URI: must start with "data:"');
        }

        $commaPos = \strpos($dataUri, ',');
        if ($commaPos === false) {
            throw new \InvalidArgumentException('Invalid data URI: missing comma separator');
        }

        $meta = \substr($dataUri, 5, $commaPos - 5); // everything between "data:" and ","
        $data = \substr($dataUri, $commaPos + 1);

        $isBase64 = \str_ends_with($meta, ';base64');
        $mediaType = $isBase64 ? \substr($meta, 0, -7) : $meta;
        if ($mediaType === '') {
            $mediaType = 'application/octet-stream';
        }

        $content = $isBase64 ? \base64_decode($data, true) : \urldecode($data);
        if ($content === false) {
            throw new \InvalidArgumentException('Invalid data URI: failed to decode content');
        }

        $extension = $this->mediaTypeToExtension($mediaType);

        return [
            'content' => $content,
            'filename' => 'upload-' . \bin2hex(\random_bytes(4)) . '.' . $extension,
        ];
    }

    protected function mediaTypeToExtension(string $mediaType): string
    {
        return match ($mediaType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
            'image/avif' => 'avif',
            'application/pdf' => 'pdf',
            'video/mp4' => 'mp4',
            'audio/mpeg' => 'mp3',
            'audio/wav' => 'wav',
            default => 'bin',
        };
    }

    protected function findCollectionByTitle(string $title): ?AssetCollection
    {
        foreach ($this->assetCollectionRepository->findAll() as $collection) {
            if (!$collection instanceof AssetCollection) {
                throw new \UnexpectedValueException('Expected a AssetCollection entity.');
            }
            if ($collection->getTitle() === $title) {
                return $collection;
            }
        }
        return null;
    }

    /**
     * @return array<string,mixed>
     */
    protected function assetToArray(Asset $asset): array
    {
        $resource = $asset->getResource();
        $fileSize = $resource->getFileSize();
        if (\is_string($fileSize)) {
            $fileSize = (int) $fileSize;
        }

        $tags = [];
        foreach ($asset->getTags() as $tag) {
            if (!$tag instanceof Tag) {
                throw new \UnexpectedValueException('Expected a Tag entity.');
            }
            $tags[] = $tag->getLabel();
        }

        $collections = [];
        foreach ($asset->getAssetCollections() as $collection) {
            if (!$collection instanceof AssetCollection) {
                throw new \UnexpectedValueException('Expected a AssetCollection entity.');
            }
            $collections[] = $collection->getTitle();
        }

        return [
            'identifier' => $asset->getIdentifier(),
            'title' => $asset->getTitle(),
            'caption' => $asset->getCaption(),
            'mediaType' => $asset->getMediaType(),
            'filename' => $resource->getFilename(),
            'fileSize' => $fileSize,
            'tags' => $tags,
            'collections' => $collections,
        ];
    }
}
