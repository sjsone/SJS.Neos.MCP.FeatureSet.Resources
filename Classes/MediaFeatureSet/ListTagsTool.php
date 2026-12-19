<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\Tag;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Repository\TagRepository;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

class ListTagsTool extends Tool implements ToolConstructor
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
        $this->setArgumentEnum('parent', $labels);
    }

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'list_tags',
            description: 'Lists all tags with label, optional parent label, optional child labels and asset count. Filterable by parent tag.',
            inputSchema: new ObjectSchema(properties: [
                'parent' => new StringSchema(description: 'Filter to only tags that are children of the given parent tag label'),
            ]),
            annotations: new Annotations(
                title: 'List Tags',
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
        $tags = isset($input['parent']) && \is_string($input['parent'])
            ? $this->tagRepository->findByParent($this->tagRepository->findOneByLabel($input['parent']))
            : $this->tagRepository->findAll();

        $result = [];
        foreach ($tags as $tag) {
            if (!$tag instanceof Tag) {
                throw new \UnexpectedValueException('Expected a Tag entity.');
            }

            $children = \array_map(static function (mixed $child): string {
                if (!$child instanceof Tag) {
                    throw new \UnexpectedValueException('Expected a Tag entity.');
                }
                return $child->getLabel();
            }, $tag->getChildren()->toArray());

            $result[$tag->getLabel()] = [
                'label' => $tag->getLabel(),
                'parent' => $tag->getParent()?->getLabel(),
                'children' => \array_values($children),
                'assetCount' => $this->assetRepository->countByTag($tag),
            ];
        }
        return Content::structuredWithFallback($result);
    }
}
