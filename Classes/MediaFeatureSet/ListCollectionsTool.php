<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Media\Domain\Model\Tag;
use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
use Neos\Media\Domain\Repository\AssetRepository;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;

class ListCollectionsTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetCollectionRepository $assetCollectionRepository;

    #[Flow\Inject]
    protected AssetRepository $assetRepository;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'list_collections',
            description: 'Lists all asset collections with title, asset count and assigned tag labels',
            inputSchema: new ObjectSchema(),
            annotations: new Annotations(
                title: 'List Asset Collections',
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
        $result = [];
        foreach ($this->assetCollectionRepository->findAll() as $collection) {
            if (!$collection instanceof AssetCollection) {
                throw new \UnexpectedValueException('Expected a AssetCollection entity.');
            }

            $tags = \array_map(static function (mixed $tag): string {
                if (!$tag instanceof Tag) {
                    throw new \UnexpectedValueException('Expected a Tag entity.');
                }
                return $tag->getLabel();
            }, $collection->getTags()->toArray());
            $result[$collection->getTitle()] = [
                'title' => $collection->getTitle(),
                'assetCount' => $this->assetRepository->countByAssetCollection($collection),
                'tags' => \array_values($tags),
            ];
        }
        return Content::structuredWithFallback($result);
    }
}
