<?php

use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Events\BuildFailed;
use WackyStudio\Flatblog\Events\BuildFinished;
use WackyStudio\Flatblog\Events\DiagnosticRaised;
use WackyStudio\Flatblog\Events\PageRendered;

class BuildEventsTest extends PHPUnit\Framework\TestCase
{
    #[Test]
    public function page_rendered_maps_the_renderer_page_to_url_and_build_path()
    {
        $front = PageRendered::forPage('/', 'frontpage');
        $this->assertSame(['url' => '/', 'path' => 'index.html', 'template' => 'frontpage'], $front->payload());

        $post = PageRendered::forPage('blog/news/launch/', 'posts.single');
        $this->assertSame('/blog/news/launch/', $post->url);
        $this->assertSame('blog/news/launch/index.html', $post->path);
    }

    #[Test]
    public function diagnostic_raised_round_trips_a_collector_entry_and_names_its_severity()
    {
        $entry = ['severity' => E_USER_DEPRECATED, 'message' => 'Old', 'location' => 'a.php:1', 'site' => false, 'count' => 2, 'pages' => ['about/']];
        $event = DiagnosticRaised::fromEntry($entry);

        $this->assertSame($entry, $event->entry());
        $this->assertSame([
            'severity' => 'deprecation', 'message' => 'Old', 'location' => 'a.php:1',
            'origin' => 'engine', 'count' => 2, 'pages' => ['about/'],
        ], $event->payload());
        $this->assertSame('warning', DiagnosticRaised::fromEntry(['severity' => E_WARNING] + $entry)->severityName());
        $this->assertSame('notice', DiagnosticRaised::fromEntry(['severity' => E_NOTICE] + $entry)->severityName());
    }

    #[Test]
    public function build_failed_payloads_depend_on_the_reason()
    {
        $this->assertSame([
            'reason' => 'strict',
            'message' => 'Strict build failed: 1 site issue. build/ was not changed.',
            'siteIssues' => 1,
        ], BuildFailed::strict(1)->payload());

        $this->assertSame([
            'reason' => 'exception',
            'message' => 'boom',
            'exception' => 'RuntimeException',
        ], BuildFailed::exception(new RuntimeException('boom'))->payload());
    }

    #[Test]
    public function build_finished_counts_files_and_reports_timings_in_milliseconds()
    {
        $event = new BuildFinished(false, ['a', 'b'], ['c'], ['d'], 1, 2, 0.25, 0.0125, 0.2625);

        $this->assertSame(3, $event->files());
        $this->assertSame([
            'dryRun' => false,
            'files' => 3,
            'written' => 2,
            'unchanged' => 1,
            'deleted' => 1,
            'diagnostics' => ['site' => 1, 'engine' => 2],
            'timings' => ['stageMs' => 250.0, 'publishMs' => 12.5, 'totalMs' => 262.5],
        ], $event->payload());
    }
}
