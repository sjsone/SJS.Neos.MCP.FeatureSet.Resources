<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Media\Domain\Model\Asset;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Model\Tag;
use Neos\Flow\Annotations as Flow;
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
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

class DeleteTagTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected TagRepository $tagRepository;

    #[Flow\Inject]
    protected AssetRepository $assetRepository;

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
        $this->setArgumentEnum('label', $labels);
    }

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'delete_tag',
            description: 'Deletes a tag by its label. Children of the tag are re-parented to its parent if one exists.',
            inputSchema: new ObjectSchema(properties: [
                'label' => (new StringSchema(
                    description: 'The label of the tag to delete'
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Delete Tag',
                destructiveHint: true
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $input['label'] = Input::string($input['label'] ?? null, 'label');

        $label = $input['label'];

        $tag = $this->tagRepository->findOneByLabel($label);
        if ($tag === null) {
            return Content::text("Tag '{$label}' not found");
        }

        // Detach the tag from all assets that use it
        $assets = $this->assetRepository->findByTag($tag);
        foreach ($assets as $asset) {
            if (!$asset instanceof Asset) {
                throw new \UnexpectedValueException('Expected a Asset entity.');
            }
            $asset->removeTag($tag);
            $this->assetRepository->update($asset);
        }

        // Detach from all asset collections
        foreach ($tag->getAssetCollections() as $collection) {
            if (!$collection instanceof AssetCollection) {
                throw new \UnexpectedValueException('Expected a AssetCollection entity.');
            }
            $collection->removeTag($tag);
            // AssetCollectionRepository update happens via the entity manager
        }

        // Re-parent children to the tag's parent
        $parent = $tag->getParent();
        foreach ($tag->getChildren() as $child) {
            if (!$child instanceof Tag) {
                throw new \UnexpectedValueException('Expected a Tag entity.');
            }
            if ($parent !== null) {
                $child->setParent($parent);
            }
            $this->tagRepository->update($child);
        }

        $this->tagRepository->remove($tag);

        return Content::structuredWithFallback([
            'status' => 'success',
            'message' => "Tag '{$label}' deleted successfully",
        ]);
    }
}
