<?php
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Events\BuildEvent;
use WackyStudio\Flatblog\Events\EventDispatcher;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Templates\CompiledViews;
use WackyStudio\Flatblog\Watch\RestartRule;
use WackyStudio\Flatblog\Watch\WatchLoop;

class WatchLoopTest extends PHPUnit\Framework\TestCase
{
    use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

    private $events = [];
    private $notes;
    private $compiled;

    private function loop($runner): WatchLoop
    {
        $listeners = new ListenerProvider();
        $listeners->listen(BuildEvent::class, function (BuildEvent $event) {
            $this->events[] = $event->name();
        });
        $this->notes = new BufferedOutput();

        $this->compiled = Mockery::mock(CompiledViews::class);
        $this->compiled->shouldReceive('clear')->byDefault();

        return new WatchLoop($runner, new EventDispatcher($listeners), new RestartRule(__DIR__, dirname(__DIR__, 3)), $this->compiled);
    }

    private function runner(int $builds)
    {
        $runner = Mockery::mock(BuildRunner::class);
        $runner->shouldReceive('run')->times($builds)->andReturn(0);

        return $runner;
    }

    private function stream(string $contents)
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }

    #[Test]
    public function a_batch_of_messages_gets_one_build()
    {
        $loop = $this->loop($this->runner(1));

        $this->assertNull($loop->handle([
            '{"v":1,"type":"changed","paths":["posts/a/a.md"]}',
            '{"v":1,"type":"build"}',
            '{"v":1,"type":"changed","paths":["resources/views/page.blade.php"]}',
        ], new BufferedOutput()));
    }

    #[Test]
    public function rejected_messages_are_noted_on_stderr_and_ignored()
    {
        $loop = $this->loop($this->runner(0));

        $this->assertNull($loop->handle([
            'not json',
            '{"v":2,"type":"build"}',
            '{"v":1,"type":"later"}',
            '{"v":1,"type":"changed","paths":"posts"}',
            '{"v":1,"type":"changed","paths":[1]}',
        ], $this->notes));

        $this->assertSame(5, substr_count($this->notes->fetch(), 'flatblog watch: ignored'));
    }

    #[Test]
    public function shutdown_stops_without_building()
    {
        $loop = $this->loop($this->runner(0));

        $this->assertSame(0, $loop->handle(['{"v":1,"type":"build"}', '{"v":1,"type":"shutdown"}'], new BufferedOutput()));
    }

    #[Test]
    public function a_change_that_needs_a_new_process_stops_without_building()
    {
        $loop = $this->loop($this->runner(0));

        $this->assertSame(0, $loop->handle(['{"v":1,"type":"changed","paths":["posts/a/a.md","config.yml"]}'], new BufferedOutput()));
        $this->assertSame(['RestartRequired'], $this->events);
    }

    #[Test]
    public function a_failed_build_keeps_the_loop_running()
    {
        $runner = Mockery::mock(BuildRunner::class);
        $calls = 0;
        $runner->shouldReceive('run')->twice()->andReturnUsing(function () use (&$calls) {
            if (++$calls === 1) {
                throw new RuntimeException('broken template');
            }

            return 0;
        });
        $loop = $this->loop($runner);

        $this->assertSame(0, $loop->run($this->stream("{\"v\":1,\"type\":\"build\"}\n"), $this->notes));
        $this->assertNull($loop->handle(['{"v":1,"type":"build"}'], $this->notes));

        $this->assertStringContainsString('build failed: RuntimeException: broken template', $this->notes->fetch());
    }

    #[Test]
    public function run_sends_ready_first_and_ends_with_the_input()
    {
        $loop = $this->loop($this->runner(1));

        // The last line has no line end.
        $this->assertSame(0, $loop->run($this->stream("\n{\"v\":1,\"type\":\"build\"}"), $this->notes));
        $this->assertSame(['Ready'], $this->events);
    }

    #[Test]
    public function compiled_views_are_cleared_only_for_template_changes_and_plain_builds()
    {
        $loop = $this->loop($this->runner(5));
        $this->compiled->shouldReceive('clear')->times(4);

        $loop->handle(['{"v":1,"type":"changed","paths":["posts/a/content.md","media/x.pdf"]}'], $this->notes);
        $loop->handle(['{"v":1,"type":"changed","paths":["resources/views/page.blade.php"]}'], $this->notes);
        $loop->handle(['{"v":1,"type":"changed","paths":["C:\\\\site\\\\resources\\\\views\\\\x.blade.php"]}'], $this->notes);
        $loop->handle(['{"v":1,"type":"changed","paths":["resources/views"]}'], $this->notes);
        $loop->handle(['{"v":1,"type":"build"}'], $this->notes);
    }
}
