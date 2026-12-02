<?php

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;
use WackyStudio\Flatblog\Events\BuildFailed;
use WackyStudio\Flatblog\Events\BuildFinished;
use WackyStudio\Flatblog\Events\BuildStarted;
use WackyStudio\Flatblog\Events\DiagnosticRaised;
use WackyStudio\Flatblog\Events\EventDispatcher;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Events\PageRendered;
use WackyStudio\Flatblog\Reporting\ConsoleProgress;
use WackyStudio\Flatblog\Reporting\DiagnosticsReport;
use WackyStudio\Flatblog\Reporting\JsonStream;
use WackyStudio\Flatblog\Reporting\Reporters;
use WackyStudio\Flatblog\Reporting\TimingReport;

class ReportersTest extends PHPUnit\Framework\TestCase
{
    private function dispatcher(array $subscribers)
    {
        $provider = new ListenerProvider();
        foreach ($subscribers as $subscriber) {
            $provider->subscribe($subscriber);
        }

        return new EventDispatcher($provider);
    }

    private function finished($dryRun = false)
    {
        return new BuildFinished($dryRun, ['about/index.html'], ['index.html', 'images/a.png'], ['old/index.html'], 1, 0, 1.0, 0.25, 1.25);
    }

    private function warning()
    {
        return new DiagnosticRaised(E_WARNING, 'Undefined variable $x', 'resources/views/page.blade.php', true, 2, ['about/']);
    }

    #[Test]
    public function console_progress_prints_building_and_no_progress_bar_when_not_a_terminal()
    {
        $output = new BufferedOutput();
        $events = $this->dispatcher([new ConsoleProgress($output, false)]);

        $events->dispatch(new BuildStarted());
        $events->dispatch(PageRendered::forPage('about/', 'page'));
        $events->dispatch($this->finished());

        $this->assertSame("Building...\n", $output->fetch());
    }

    #[Test]
    public function console_progress_draws_a_page_counter_on_a_terminal_and_clears_it()
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, true);
        $events = $this->dispatcher([new ConsoleProgress($output, true)]);

        $events->dispatch(new BuildStarted());
        $events->dispatch(PageRendered::forPage('about/', 'page'));
        $events->dispatch(PageRendered::forPage('/', 'frontpage'));
        $events->dispatch($this->finished());

        $display = $output->fetch();
        $this->assertStringStartsWith("Building...\n", $display);
        $this->assertStringContainsString('pages rendered', $display);
    }

    #[Test]
    public function quiet_silences_the_human_reporters_and_draws_no_bar()
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_QUIET, true);
        $events = $this->dispatcher([
            new ConsoleProgress($output, true),
            new DiagnosticsReport(new DiagnosticsSummary(), $output),
            new TimingReport($output),
        ]);

        $events->dispatch(new BuildStarted());
        $events->dispatch(PageRendered::forPage('about/', 'page'));
        $events->dispatch($this->warning());
        $events->dispatch($this->finished());
        $events->dispatch(BuildFailed::strict(1));

        $this->assertSame('', $output->fetch());
    }

    #[Test]
    public function console_progress_prints_the_dry_run_plan()
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE);
        $this->dispatcher([new ConsoleProgress($output, false)])->dispatch($this->finished(true));

        $this->assertSame(implode("\n", [
            'Dry run: would write 1, delete 1, leave 2 unchanged. Nothing was written.',
            '  write  build/about/index.html',
            '  delete build/old/index.html',
            '',
        ]), $output->fetch());
    }

    #[Test]
    public function the_report_has_a_header_then_the_diagnostics_summary()
    {
        $output = new BufferedOutput();
        $events = $this->dispatcher([new DiagnosticsReport(new DiagnosticsSummary(), $output)]);

        $events->dispatch(new BuildStarted());
        $events->dispatch($this->warning());
        $events->dispatch($this->finished());

        $this->assertSame(implode("\n", [
            'Build finished · 3 files · 1.25 s',
            '',
            ' ! 1 site warning (2 occurrences)',
            '',
            '   Undefined variable $x   ×2',
            '     resources/views/page.blade.php',
            '     about/',
            '',
        ]), $output->fetch());
    }

    #[Test]
    public function a_strict_failure_prints_the_summary_then_the_error_without_a_header()
    {
        $output = new BufferedOutput();
        $events = $this->dispatcher([
            new ConsoleProgress($output, false),
            new DiagnosticsReport(new DiagnosticsSummary(), $output),
            new TimingReport($output),
        ]);

        $events->dispatch(new BuildStarted(true));
        $events->dispatch($this->warning());
        $events->dispatch(BuildFailed::strict(1));

        $display = $output->fetch();
        $this->assertStringNotContainsString('Build finished', $display);
        $this->assertStringEndsWith(" ! 1 site warning (2 occurrences)\n\n   Undefined variable \$x   ×2\n     resources/views/page.blade.php\n     about/\n\nStrict build failed: 1 site issue. build/ was not changed.\n", $display);
    }

    #[Test]
    public function each_build_starts_with_an_empty_diagnostics_report()
    {
        $output = new BufferedOutput();
        $events = $this->dispatcher([new DiagnosticsReport(new DiagnosticsSummary(), $output)]);

        $events->dispatch(new BuildStarted());
        $events->dispatch($this->warning());
        $events->dispatch($this->finished());
        $output->fetch();

        $events->dispatch(new BuildStarted());
        $events->dispatch($this->finished());

        $this->assertSame("Build finished · 3 files · 1.25 s\n", $output->fetch());
    }

    #[Test]
    public function the_timing_report_shows_only_with_verbose()
    {
        $normal = new BufferedOutput();
        $this->dispatcher([new TimingReport($normal)])->dispatch($this->finished());
        $this->assertSame('', $normal->fetch());

        $verbose = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE);
        $this->dispatcher([new TimingReport($verbose)])->dispatch($this->finished());
        $this->assertSame(implode("\n", [
            '',
            ' Timings: render 1.00 s · publish 0.25 s · total 1.25 s',
            ' Files: 1 written · 2 unchanged · 1 deleted',
            '',
        ]), $verbose->fetch());
    }

    #[Test]
    public function the_json_stream_writes_one_raw_line_per_event_even_when_quiet()
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_QUIET, true);
        $events = $this->dispatcher([new JsonStream($output)]);

        $events->dispatch(new BuildStarted());
        $events->dispatch(new DiagnosticRaised(E_WARNING, "<info>tag</info> and bad \xC3 byte", 'pages/ø/x.php:3', true, 1, []));

        $lines = explode("\n", rtrim($output->fetch(), "\n"));
        $this->assertCount(2, $lines);
        $this->assertSame('{"v":1,"event":"BuildStarted","strict":false,"dryRun":false,"clean":false}', $lines[0]);

        $diagnostic = json_decode($lines[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame("<info>tag</info> and bad \u{FFFD} byte", $diagnostic['message']);
        $this->assertSame('pages/ø/x.php:3', $diagnostic['location']);
        $this->assertStringContainsString('"pages/ø/x.php:3"', $lines[1]);
    }

    #[Test]
    public function reporters_attach_only_the_json_stream_in_json_mode()
    {
        $provider = new ListenerProvider();
        $output = new BufferedOutput();
        (new Reporters($provider, new DiagnosticsSummary()))->attach($output, true);

        $events = new EventDispatcher($provider);
        $events->dispatch(new BuildStarted());
        $events->dispatch($this->finished());

        foreach (explode("\n", rtrim($output->fetch(), "\n")) as $line) {
            $this->assertIsArray(json_decode($line, true, 512, JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function reporters_attach_the_human_reporters_otherwise()
    {
        $provider = new ListenerProvider();
        $output = new BufferedOutput();
        (new Reporters($provider, new DiagnosticsSummary()))->attach($output, false);

        $events = new EventDispatcher($provider);
        $events->dispatch(new BuildStarted());
        $events->dispatch($this->finished());

        $this->assertSame("Building...\nBuild finished · 3 files · 1.25 s\n", $output->fetch());
    }

    #[Test]
    public function attaching_again_replaces_the_listeners_instead_of_adding_more()
    {
        $provider = new ListenerProvider();
        $reporters = new Reporters($provider, new DiagnosticsSummary());
        $first = new BufferedOutput();
        $reporters->attach(new BufferedOutput(), false);
        $reporters->attach($first, true);
        $count = $provider->count();

        for ($build = 0; $build < 50; $build++) {
            $reporters->attach($last = new BufferedOutput(), true);
        }

        $this->assertSame($count, $provider->count());
        (new EventDispatcher($provider))->dispatch(new BuildStarted());
        $this->assertSame('', $first->fetch());
        $this->assertSame(1, substr_count($last->fetch(), "\n"), 'One JSON line, not 50');
    }
}
