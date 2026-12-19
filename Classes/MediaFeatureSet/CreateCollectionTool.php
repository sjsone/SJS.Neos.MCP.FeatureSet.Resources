<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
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

class CreateCollectionTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetCollectionRepository $assetCollectionRepository;

    #[Flow\Inject]
    protected TagRepository $tagRepository;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'create_collection',
            description: 'Creates a new asset collection, optionally with initial tags assigned to the collection.',
            inputSchema: new ObjectSchema(properties: [
                'title' => (new StringSchema(
                    description: 'The title for the new asset collection'
                ))->required(),
                'tags' => new ArraySchema(
                    description: 'Optional list of tag labels to assign to the collection',
                    items: new StringSchema()
                ),
            ]),
            annotations: new Annotations(
                title: 'Create Asset Collection'
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $input['title'] = Input::string($input['title'] ?? null, 'title');

        $title = $input['title'];

        if ($this->findCollectionByTitle($title) !== null) {
            return Content::text("A collection with the title '{$title}' already exists");
        }

        $collection = new AssetCollection($title);
        $this->assetCollectionRepository->add($collection);

        if (isset($input['tags']) && \is_array($input['tags'])) {
            foreach ($input['tags'] as $tagLabel) {
                if (!\is_string($tagLabel)) {
                    continue;
                }
                $tag = $this->tagRepository->findOneByLabel($tagLabel);
                if ($tag !== null) {
                    $collection->addTag($tag);
                }
            }
            $this->assetCollectionRepository->update($collection);
        }

        return Content::structuredWithFallback([
            'status' => 'success',
            'message' => "Collection '{$title}' created successfully",
            'title' => $title,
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
