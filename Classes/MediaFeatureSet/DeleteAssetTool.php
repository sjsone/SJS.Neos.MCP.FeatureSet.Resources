<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\Asset;
use Neos\Media\Domain\Repository\AssetRepository;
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

class DeleteAssetTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected AssetRepository $assetRepository;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'delete_asset',
            description: 'Deletes a media asset by its identifier. The asset must not be in use (referenced by content).',
            inputSchema: new ObjectSchema(properties: [
                'asset' => (new StringSchema(
                    description: 'The asset identifier (UUID) to delete'
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Delete Asset',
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
        $input['asset'] = Input::string($input['asset'] ?? null, 'asset');

        $asset = $this->assetRepository->findByIdentifier($input['asset']);
        if (!$asset instanceof Asset) {
            return Content::text("Asset not found: {$input['asset']}");
        }

        $this->assetRepository->remove($asset);

        return Content::structuredWithFallback([
            'status' => 'success',
            'message' => "Asset '{$input['asset']}' deleted successfully",
        ]);
    }
}
