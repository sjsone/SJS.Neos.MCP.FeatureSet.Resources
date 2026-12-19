<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\QueryResultInterface;
use Neos\Media\Domain\Model\Asset;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Model\Tag;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Repository\TagRepository;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\Tool\Input;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\IntegerSchema;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

class ListMediaTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetRepository $assetRepository;

    #[Flow\Inject]
    protected TagRepository $tagRepository;

    #[Flow\Inject]
    protected AssetCollectionRepository $assetCollectionRepository;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    public function initialize(ServerContext $serverContext): void
    {
        $labels = [];
        foreach ($this->tagRepository->findAll() as $tag) {
            if (!$tag instanceof Tag) {
                throw new \UnexpectedValueException('Expected a Tag entity.');
            }
            $labels[] = $tag->getLabel();
        }
        $this->setArgumentEnum('tag', $labels);
        $titles = [];
        foreach ($this->assetCollectionRepository->findAll() as $collection) {
            if (!$collection instanceof AssetCollection) {
                throw new \UnexpectedValueException('Expected a AssetCollection entity.');
            }
            $titles[] = $collection->getTitle();
        }
        $this->setArgumentEnum('collection', $titles);
    }

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'list_media',
            description: 'Lists media assets, filterable by tag (label), collection (title) and/or search term matching title, filename or caption.',
            inputSchema: new ObjectSchema(properties: [
                'tag' => new StringSchema(description: 'Filter by tag label'),
                'collection' => new StringSchema(description: 'Filter by asset collection title'),
                'searchTerm' => new StringSchema(description: 'Search term to match against title, filename or caption'),
                'limit' => new IntegerSchema(description: 'Maximum number of results', default: 100),
            ]),
            annotations: new Annotations(
                title: 'List Media Assets',
                readOnlyHint: true
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $tag = isset($input['tag']) ? $this->tagRepository->findOneByLabel(Input::string($input['tag'], 'tag')) : null;
        $collection = $this->retrieveCollection($input);
        $searchTerm = Input::optionalString($input['searchTerm'] ?? null, 'searchTerm');
        $limit = Input::integer($input['limit'] ?? 100, 'limit');

        $assets = $this->resolveAssets($tag, $collection, $searchTerm);

        $result = [];
        $count = 0;
        foreach ($assets as $asset) {
            if (!$asset instanceof Asset) {
                throw new \UnexpectedValueException('Expected a Asset entity.');
            }
            if ($count >= $limit) {
                break;
            }
            $result[$asset->getIdentifier()] = $this->assetToArray($asset);
            $count++;
        }

        return Content::structuredWithFallback($result);
    }

    /**
     * @param array<string,mixed> $input
     */
    protected function retrieveCollection(array $input): ?AssetCollection
    {
        if (!isset($input['collection'])) {
            return null;
        }
        return $this->findCollectionByTitle(Input::string($input['collection'], 'collection'));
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

    protected function resolveAssets(?Tag $tag, ?AssetCollection $collection, ?string $searchTerm): QueryResultInterface
    {
        if ($searchTerm !== null && $searchTerm !== '') {
            return $this->assetRepository->findBySearchTermOrTags($searchTerm, $tag !== null ? [$tag] : [], $collection);
        }
        if ($tag !== null && $collection !== null) {
            return $this->assetRepository->findByTag($tag, $collection);
        }
        if ($tag !== null) {
            return $this->assetRepository->findByTag($tag);
        }
        if ($collection !== null) {
            return $this->assetRepository->findAll($collection);
        }
        return $this->assetRepository->findAll();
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
        foreach ($asset->getAssetCollections() as $coll) {
            if (!$coll instanceof AssetCollection) {
                throw new \UnexpectedValueException('Expected a AssetCollection entity.');
            }
            $collections[] = $coll->getTitle();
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
