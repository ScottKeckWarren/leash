<?php

declare(strict_types=1);

namespace Leash\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Parser\Block;
use League\CommonMark\Extension\ConfigurableExtensionInterface;
use League\CommonMark\Extension\Table\TableExtension;
use League\Config\ConfigurationBuilderInterface;

/**
 * CommonMark's block syntax plus tables, without inline syntax or renderers.
 * Enough to find where each block starts and ends, at a fraction of the cost
 * of a full parse, which matters because the body is parsed again after every
 * link. Parsers and priorities match CommonMarkCoreExtension.
 */
final class BlockExtension implements ConfigurableExtensionInterface
{
    public function configureSchema(ConfigurationBuilderInterface $builder): void
    {
        // The list parser reads its markers from the core settings.
        (new CommonMarkCoreExtension())->configureSchema($builder);
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment
            ->addBlockStartParser(new Block\BlockQuoteStartParser(), 70)
            ->addBlockStartParser(new Block\HeadingStartParser(), 60)
            ->addBlockStartParser(new Block\FencedCodeStartParser(), 50)
            ->addBlockStartParser(new Block\HtmlBlockStartParser(), 40)
            ->addBlockStartParser(new Block\ThematicBreakStartParser(), 20)
            ->addBlockStartParser(new Block\ListBlockStartParser(), 10)
            ->addBlockStartParser(new Block\IndentedCodeStartParser(), -100)
            ->addExtension(new TableExtension());
    }
}
