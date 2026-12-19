<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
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

class DeleteCollectionTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetCollectionRepository $assetCollectionRepository;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    public function initialize(ServerContext $serverContext): void
    {
        $titles = [];
        foreach ($this->assetCollectionRepository->findAll() as $collection) {
            if (!$collection instanceof AssetCollection) {
                throw new \UnexpectedValueException('Expected a AssetCollection entity.');
            }
            $titles[] = $collection->getTitle();
        }
        $this->setArgumentEnum('title', $titles);
    }

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'delete_collection',
            description: 'Deletes an asset collection by its title. Assets are not deleted — only the collection grouping is removed.',
            inputSchema: new ObjectSchema(properties: [
                'title' => (new StringSchema(
                    description: 'The title of the asset collection to delete'
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Delete Asset Collection',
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
        $input['title'] = Input::string($input['title'] ?? null, 'title');

        $title = $input['title'];

        $collection = $this->findCollectionByTitle($title);
        if ($collection === null) {
            return Content::text("Collection '{$title}' not found");
        }

        $this->assetCollectionRepository->remove($collection);

        return Content::structuredWithFallback([
            'status' => 'success',
            'message' => "Collection '{$title}' deleted successfully",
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
