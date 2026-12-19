<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\Tests\Unit;

use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Security\Account;
use Neos\Media\Domain\Model\Asset;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
use PHPUnit\Framework\TestCase;
use SJS\Flow\MCP\Domain\Connection\Connection;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\CreateCollectionTool;
use SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet\UpdateAssetTool;

final class MediaInputTest extends TestCase
{
    public function testMalformedCollectionTitleDoesNotCreateAnEntity(): void
    {
        $repository = $this->createMock(AssetCollectionRepository::class);
        $repository->expects(self::never())->method('findAll');
        $repository->expects(self::never())->method('add');
        $tool = new CreateCollectionTool($this->createMock(FeatureSetInterface::class));
        (new \ReflectionProperty($tool, 'assetCollectionRepository'))->setValue($tool, $repository);

        $this->expectException(\InvalidArgumentException::class);
        $tool->run($this->context(), ['title' => ['invalid']]);
    }

    public function testMalformedAssetIdentifierDoesNotReadOrUpdateAnAsset(): void
    {
        $repository = $this->createMock(AssetRepository::class);
        $repository->expects(self::never())->method('findByIdentifier');
        $repository->expects(self::never())->method('update');
        $tool = new UpdateAssetTool($this->createMock(FeatureSetInterface::class));
        (new \ReflectionProperty($tool, 'assetRepository'))->setValue($tool, $repository);

        $this->expectException(\InvalidArgumentException::class);
        $tool->run($this->context(), ['asset' => ['invalid'], 'title' => 'Changed']);
    }

    public function testValidMetadataUpdatesStillPersistAndReturnSuccess(): void
    {
        $asset = $this->createMock(Asset::class);
        $asset->expects(self::once())->method('setTitle')->with('Changed');
        $repository = $this->createMock(AssetRepository::class);
        $repository->method('findByIdentifier')->with('asset-id')->willReturn($asset);
        $repository->expects(self::once())->method('update')->with($asset);
        $tool = new UpdateAssetTool($this->createMock(FeatureSetInterface::class));
        (new \ReflectionProperty($tool, 'assetRepository'))->setValue($tool, $repository);

        $result = $tool->run($this->context(), ['asset' => 'asset-id', 'title' => 'Changed'])->jsonSerialize();

        self::assertSame('success', $result['structuredContent']['status']);
        self::assertSame(['title'], $result['structuredContent']['changes']);
    }

    private function context(): ServerContext
    {
        return new ServerContext(new Connection('test', new Account(), 'token'), $this->createMock(ActionRequest::class));
    }
}
