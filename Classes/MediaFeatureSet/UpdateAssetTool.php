<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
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
use SJS\Flow\MCP\JsonSchema\ArraySchema;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

class UpdateAssetTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetRepository $assetRepository;

    #[Flow\Inject]
    protected TagRepository $tagRepository;

    #[Flow\Inject]
    protected AssetCollectionRepository $assetCollectionRepository;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'update_asset',
            description: 'Updates metadata, tags and/or asset collection assignments on an existing media asset. Provide the asset identifier and any fields to update.',
            inputSchema: new ObjectSchema(properties: [
                'asset' => (new StringSchema(
                    description: 'The asset identifier (UUID) to update'
                ))->required(),
                'title' => new StringSchema(
                    description: 'New title for the asset'
                ),
                'caption' => new StringSchema(
                    description: 'New caption/description for the asset'
                ),
                'tags' => new ArraySchema(
                    description: 'Complete list of tag labels to set on the asset (replaces existing tags)',
                    items: new StringSchema()
                ),
                'collections' => new ArraySchema(
                    description: 'Complete list of collection titles to set on the asset (replaces existing collections)',
                    items: new StringSchema()
                ),
            ]),
            annotations: new Annotations(
                title: 'Update Asset',
                idempotentHint: true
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

        $changes = [];

        if (isset($input['title']) && \is_string($input['title'])) {
            $asset->setTitle($input['title']);
            $changes[] = 'title';
        }

        if (isset($input['caption']) && \is_string($input['caption'])) {
            $asset->setCaption($input['caption']);
            $changes[] = 'caption';
        }

        if (isset($input['tags']) && \is_array($input['tags'])) {
            foreach ($asset->getTags()->toArray() as $existingTag) {
                if (!$existingTag instanceof Tag) {
                    throw new \UnexpectedValueException('Expected a Tag entity.');
                }
                $asset->removeTag($existingTag);
            }
            foreach ($input['tags'] as $tagLabel) {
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
            $changes[] = 'tags';
        }

        if (isset($input['collections']) && \is_array($input['collections'])) {
            foreach ($asset->getAssetCollections()->toArray() as $existingColl) {
                if (!$existingColl instanceof AssetCollection) {
                    throw new \UnexpectedValueException('Expected a AssetCollection entity.');
                }
                $existingColl->removeAsset($asset);
                $this->assetCollectionRepository->update($existingColl);
            }
            foreach ($input['collections'] as $collectionTitle) {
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
            $changes[] = 'collections';
        }

        if (empty($changes)) {
            return Content::text('No fields to update were provided.');
        }

        $this->assetRepository->update($asset);

        return Content::structuredWithFallback([
            'status' => 'success',
            'message' => 'Asset updated successfully',
            'changes' => $changes,
        ]);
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
}
