<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\Resources\MediaFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\Tag;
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

class CreateTagTool extends Tool implements ToolConstructor
{
    #[Flow\Inject]
    protected TagRepository $tagRepository;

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
            name: 'create_tag',
            description: 'Creates a new tag with an optional parent tag for hierarchical organisation.',
            inputSchema: new ObjectSchema(properties: [
                'label' => (new StringSchema(
                    description: 'The label for the new tag'
                ))->required(),
                'parent' => new StringSchema(
                    description: 'Optional label of an existing parent tag to nest this tag under'
                ),
            ]),
            annotations: new Annotations(
                title: 'Create Tag'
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

        $existing = $this->tagRepository->findOneByLabel($label);
        if ($existing !== null) {
            return Content::text("A tag with the label '{$label}' already exists");
        }

        $tag = new Tag($label);

        if (isset($input['parent']) && \is_string($input['parent']) && $input['parent'] !== '') {
            $parentTag = $this->tagRepository->findOneByLabel($input['parent']);
            if ($parentTag === null) {
                return Content::text("Parent tag '{$input['parent']}' not found");
            }
            $tag->setParent($parentTag);
        }

        $this->tagRepository->add($tag);

        return Content::structuredWithFallback([
            'status' => 'success',
            'message' => "Tag '{$label}' created successfully",
            'label' => $label,
            'parent' => $tag->getParent()?->getLabel(),
        ]);
    }
}
