<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\Digest\Repository\DigestConfigRepositoryInterface;
use App\Digest\Repository\DigestLogRepositoryInterface;
use App\Mcp\McpCaller;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The caller's newest digest as Markdown, the same text as an entry of `/feeds/digests.atom`.
 */
final readonly class DigestTools
{
    public function __construct(
        private McpCaller $caller,
        private DigestLogRepositoryInterface $digestLogRepository,
        private DigestConfigRepositoryInterface $digestConfigRepository,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[McpTool(
        name: 'latest_digest',
        title: 'Latest digest',
        description: 'The user\'s newest generated digest (an AI or rule-based editorial summary of recent articles) as Markdown: its name, when it was generated, how many articles it covers, a link to it in the app and its text.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function latestDigest(
        #[Schema(description: 'Name of one of the user\'s digests; without it the newest of all.')]
        ?string $name = null,
    ): TextContent {
        $user = $this->caller->user();
        $config = null;
        if ($name !== null && trim($name) !== '') {
            $config = $this->digestConfigRepository->findByNameAndUser(trim($name), $user);
            if (! $config instanceof DigestConfig) {
                throw new ToolCallException(\sprintf('You have no digest named "%s".', trim($name)));
            }
        }

        $digest = $this->digestLogRepository->findRecentForUser($user, 1, $config)[0] ?? null;
        if (! $digest instanceof DigestLog) {
            throw new ToolCallException($config instanceof DigestConfig
                ? \sprintf('The digest "%s" has not been generated yet.', $config->getName())
                : 'No digest has been generated yet.');
        }

        return new TextContent(\sprintf(
            "# %s\n\nGenerated %s from %d articles: %s\n\n%s\n",
            $digest->getDigestConfig()->getName(),
            $digest->getGeneratedAt()->format(\DATE_ATOM),
            $digest->getArticleCount(),
            $this->urlGenerator->generate('app_digests_log_view', [
                'id' => (int) $digest->getId(),
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            trim($digest->getContent()),
        ));
    }
}
