<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Model\Tag;
use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\Asset;
use Neos\Media\Domain\Repository\AssetRepository;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\Tool\Input;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

class DetailMediaTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetRepository $assetRepository;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'detail_media',
            description: 'Returns a media asset by its identifier, including title, caption, media type, filename, file size, tags and collection assignments.',
            inputSchema: new ObjectSchema(properties: [
                'asset' => (new StringSchema(
                    description: 'The asset identifier (UUID) to retrieve'
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Detail Media',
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
        $input['asset'] = Input::string($input['asset'] ?? null, 'asset');

        $asset = $this->assetRepository->findByIdentifier($input['asset']);
        if (!$asset instanceof Asset) {
            return Content::text("Asset not found: {$input['asset']}");
        }

        return Content::structuredWithFallback($this->assetToArray($asset));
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
