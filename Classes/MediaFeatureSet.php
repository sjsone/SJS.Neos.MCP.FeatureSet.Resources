<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\FeatureSet\AbstractFeatureSet;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\DetailMediaTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\CreateCollectionTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\CreateTagTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\DeleteAssetTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\DeleteCollectionTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\DeleteTagTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\ListCollectionsTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\ListMediaTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\ListTagsTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\UpdateAssetTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\UploadMediaTool;

#[Flow\Scope("singleton")]
class MediaFeatureSet extends AbstractFeatureSet
{
    public function initialize(): void
    {
        // Read tools
        $this->addTool(ListMediaTool::class);
        $this->addTool(DetailMediaTool::class);
        $this->addTool(ListCollectionsTool::class);
        $this->addTool(ListTagsTool::class);

        // Write tools
        $this->addTool(UploadMediaTool::class);
        $this->addTool(UpdateAssetTool::class);
        $this->addTool(DeleteAssetTool::class);
        $this->addTool(CreateTagTool::class);
        $this->addTool(DeleteTagTool::class);
        $this->addTool(CreateCollectionTool::class);
        $this->addTool(DeleteCollectionTool::class);
    }

    /**
     * @param array<string,mixed> $arguments
     */
    public function toolsCall(string $toolName, array $arguments): Content
    {
        return $this->catchCRExceptions(fn() => parent::toolsCall($toolName, $arguments));
    }
}
