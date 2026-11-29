<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Reads the portal guide (`resources/ai/portal-guide.md`) that the internal AI assistant uses to explain,
 * step by step, how to do things in Hotelito.
 *
 * The guide is split by its `## <topic>` headings. It is read from disk once per service instance, and the
 * service is registered as scoped, so a request (or queue job) never reads the file twice.
 */
class PortalGuideService
{
    /**
     * Topic => full text of its section, without the heading. Null until the guide is read.
     *
     * @var array<string, string>|null
     */
    private ?array $sections = null;

    /**
     * @param  string|null  $path  Another guide file, for tests. By default `resources/ai/portal-guide.md`.
     */
    public function __construct(private ?string $path = null) {}

    /**
     * The topics the guide covers, in the order they appear in the file.
     *
     * @return list<string>
     */
    public function availableTopics(): array
    {
        return array_keys($this->sections());
    }

    /**
     * The text of one topic. For a topic that does not exist it returns the index of all topics with a one-line
     * summary of each, so the caller can pick the right one. Null only when the guide has no content at all.
     */
    public function getSection(string $topic): ?string
    {
        $sections = $this->sections();

        if ($sections === []) {
            return null;
        }

        return $sections[trim($topic)] ?? $this->index($sections);
    }

    /**
     * @return array<string, string>
     */
    private function sections(): array
    {
        return $this->sections ??= $this->parse($this->read());
    }

    private function read(): string
    {
        $path = $this->path ?? resource_path('ai/portal-guide.md');
        $contents = is_file($path) ? file_get_contents($path) : false;

        return $contents === false ? '' : str_replace(["\r\n", "\r"], "\n", $contents);
    }

    /**
     * @return array<string, string>
     */
    private function parse(string $markdown): array
    {
        // Pieces alternate: text before the first heading, then topic, text, topic, text...
        $pieces = preg_split('/^## ([a-z][a-z0-9_]*)[ \t]*$/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $sections = [];

        for ($index = 1; $index < count($pieces); $index += 2) {
            $sections[$pieces[$index]] = trim($pieces[$index + 1] ?? '');
        }

        return $sections;
    }

    /**
     * @param  array<string, string>  $sections
     */
    private function index(array $sections): string
    {
        $lines = [];

        foreach ($sections as $topic => $content) {
            $summary = strtok($content, "\n");
            $lines[] = "- {$topic}: ".($summary === false ? '' : trim($summary));
        }

        return "Temas disponibles de la guía del portal:\n".implode("\n", $lines);
    }
}
