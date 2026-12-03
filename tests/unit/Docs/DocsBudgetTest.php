<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The docs are read by coding agents, so each file stays small enough to read
 * whole without filling a context window (Wave 9): one topic, at most about
 * 150 lines or 2k tokens.
 */
class DocsBudgetTest extends PHPUnit\Framework\TestCase
{
    const MAX_LINES = 150;
    // About 2k tokens of English prose.
    const MAX_BYTES = 8192;

    /**
     * Not topic docs, so not held to the budget:
     * - ROADMAP.md is the engine's own plan, for engine developers, not for site work.
     * - protocol.md is the versioned NDJSON protocol spec for tool authors (the Vite
     *   plugin, external watchers). It is one contract that must stay in one file,
     *   and site work never needs it; docs/README.md says so.
     */
    const EXEMPT = ['ROADMAP.md', 'protocol.md'];

    private static function docsDir(): string
    {
        return dirname(__DIR__, 3) . '/docs';
    }

    public static function docs(): array
    {
        $docs = [];

        foreach (glob(self::docsDir() . '/*.md') as $path) {
            if (!in_array(basename($path), self::EXEMPT, true)) {
                $docs[basename($path)] = [$path];
            }
        }

        return $docs;
    }

    #[Test]
    #[DataProvider('docs')]
    public function each_doc_fits_the_budget(string $path)
    {
        $contents = file_get_contents($path);
        $lines = substr_count($contents, "\n") + (str_ends_with($contents, "\n") ? 0 : 1);

        $this->assertLessThanOrEqual(self::MAX_LINES, $lines, basename($path) . ' has too many lines');
        $this->assertLessThanOrEqual(self::MAX_BYTES, strlen($contents), basename($path) . ' is too large');
    }

    #[Test]
    public function the_index_links_every_doc()
    {
        $index = file_get_contents(self::docsDir() . '/README.md');

        foreach (glob(self::docsDir() . '/*.md') as $path) {
            $name = basename($path);

            if ($name === 'README.md') {
                continue;
            }

            $this->assertStringContainsString("]({$name})", $index, "docs/README.md does not link {$name}");
        }
    }

    #[Test]
    public function agents_md_is_the_one_source_of_engine_rules()
    {
        $root = dirname(__DIR__, 3);

        $this->assertFileExists($root . '/AGENTS.md');
        $this->assertStringStartsWith("@AGENTS.md\n", file_get_contents($root . '/CLAUDE.md'));
        $this->assertStringContainsString('## Invariants', file_get_contents($root . '/AGENTS.md'));
        $this->assertStringNotContainsString('## Invariants', file_get_contents($root . '/CLAUDE.md'));
    }

    #[Test]
    public function composer_installs_ship_the_docs_and_agent_templates()
    {
        // Sites link to vendor/wackystudio/flatblog-engine/docs/, and agents:init reads resources/agents/.
        $attributes = file_get_contents(dirname(__DIR__, 3) . '/.gitattributes');

        $this->assertDoesNotMatchRegularExpression('#^/?(docs|resources)\S*\s+export-ignore#m', $attributes);
    }
}
