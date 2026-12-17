<?php
use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Agents\AgentKit;
use WackyStudio\Flatblog\Commands\AgentsInit;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Builders\ImageFolderBuilder;
use WackyStudio\Flatblog\Builders\MediaFolderBuilder;
use WackyStudio\Flatblog\Builders\PagesBuilder;
use WackyStudio\Flatblog\Builders\PostsBuilder;
use WackyStudio\Flatblog\Builders\SitemapBuilder;
use WackyStudio\Flatblog\Commands\Build;
use WackyStudio\Flatblog\Commands\CreatePage;
use WackyStudio\Flatblog\Commands\CreatePost;
use WackyStudio\Flatblog\Commands\NewProject;
use WackyStudio\Flatblog\Commands\Watch;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Core\Container;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;
use WackyStudio\Flatblog\Events\EventDispatcher;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Factories\PageEntityFactory;
use WackyStudio\Flatblog\Factories\PostEntityFactory;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Images\Drivers\GdDriver;
use WackyStudio\Flatblog\Images\Drivers\ImagickDriver;
use WackyStudio\Flatblog\Images\ImagePipeline;
use WackyStudio\Flatblog\Images\VariantCache;
use WackyStudio\Flatblog\Makers\PageMaker;
use WackyStudio\Flatblog\Makers\PostMaker;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\DescriptionList\DescriptionListExtension;
use League\CommonMark\Extension\Footnote\FootnoteExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use WackyStudio\Flatblog\Parsers\CommonMark\ParsedownCompatExtension;
use WackyStudio\Flatblog\Parsers\CommonMarkContentParser;
use WackyStudio\Flatblog\Parsers\ContentParserManager;
use WackyStudio\Flatblog\Parsers\MarkdownContentParser;
use WackyStudio\Flatblog\Exceptions\UnknownMarkdownParserException;
use WackyStudio\Flatblog\Reporting\Reporters;
use WackyStudio\Flatblog\Settings\SettingsImportsHandler;
use WackyStudio\Flatblog\Settings\SettingsParser;
use WackyStudio\Flatblog\Settings\SettingsReferencesHandler;
use WackyStudio\Flatblog\Site\Site;
use WackyStudio\Flatblog\Templates\CompiledViews;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;
use WackyStudio\Flatblog\Templates\TemplateRenderer;
use WackyStudio\Flatblog\Templates\ViteDirective;
use WackyStudio\Flatblog\Vite\ViteMode;
use WackyStudio\Flatblog\Vite\ViteTags;
use WackyStudio\Flatblog\Watch\RestartRule;
use WackyStudio\Flatblog\Watch\WatchLoop;
use WackyStudio\Flatblog\Check\SiteChecker;
use WackyStudio\Flatblog\Cli\Entries;
use WackyStudio\Flatblog\Cli\GitStatus;
use WackyStudio\Flatblog\Cli\PathGuard;
use WackyStudio\Flatblog\Cli\ProcessRunner;
use WackyStudio\Flatblog\Cli\Views;
use WackyStudio\Flatblog\Commands\Check;
use WackyStudio\Flatblog\Commands\AddImages;
use WackyStudio\Flatblog\Commands\Delete;
use WackyStudio\Flatblog\Commands\Explain;
use WackyStudio\Flatblog\Cli\AfterChange;
use WackyStudio\Flatblog\Cli\ImageSources;
use WackyStudio\Flatblog\Commands\ListEntries;
use WackyStudio\Flatblog\Commands\Schema;
use WackyStudio\Flatblog\Cli\Explainer;
use WackyStudio\Flatblog\Cli\SiteIndex;
use WackyStudio\Flatblog\Schema\SchemaValidator;
use WackyStudio\Flatblog\Schema\SiteSchema;

return function (Container $container) {
    // Shared: one Config per application.
    $container['config'] = function ($container) {
        return new Config($container[Filesystem::class]);
    };

    // Where Blade writes compiled views, relative to the site root: one folder per
    // engine version, so an upgraded engine never uses the old engine's views.
    $container['compiledViewDirectory'] = function () {
        return CompiledViews::forEngine();
    };

    // Shared: one collector for the whole build.
    $container[BuildDiagnostics::class] = function ($container) {
        // The engine root is the folder that holds src/; its files are reported relative to it.
        return new BuildDiagnostics($container['CWD'], $container['CWD'] . '/' . $container['compiledViewDirectory'], dirname(__DIR__));
    };

    // Shared: building the CommonMark environment is far more expensive than
    // converting one file, and the parser is looked up once per Markdown file.
    // Markdown Extra features the sites use, plus Parsedown compatibility (see
    // ParsedownCompatExtension, which also provides ~~strikethrough~~). Raw HTML and all link schemes pass through
    // unchanged, and table alignment uses Parsedown's inline style.
    $container[MarkdownConverter::class] = function () {
        $environment = new Environment([
            'html_input' => 'allow',
            'allow_unsafe_links' => true,
            'table' => [
                'alignment_attributes' => [
                    'left' => ['style' => 'text-align: left;'],
                    'center' => ['style' => 'text-align: center;'],
                    'right' => ['style' => 'text-align: right;'],
                ],
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new FootnoteExtension());
        $environment->addExtension(new AttributesExtension());
        $environment->addExtension(new DescriptionListExtension());
        $environment->addExtension(new ParsedownCompatExtension());
        return new MarkdownConverter($environment);
    };

    // Shared: one listener registry and dispatcher, so every emitter reaches the same listeners.
    $container[ListenerProvider::class] = function ($container) {
        return new ListenerProvider();
    };
    $container[EventDispatcherInterface::class] = function ($container) {
        return new EventDispatcher($container[ListenerProvider::class]);
    };

    // Everything below is shared (one instance per application) unless it is
    // listed in $perLookup. Shared services hold no per-build state, so one
    // process can run many builds (Wave 4b's watch mode).
    $services = [
    //configs
    'adapter' => function($container){
        return new LocalFilesystemAdapter($container['CWD']);
    },

    'contentParsers' => function($container){
        return [
            'md' => 'markdownParser'
        ];
    },

    // App Core Dependencies
    Filesystem::class => function($container){
      return new Filesystem($container['adapter']);
    },
    BuildFileWriter::class => function($container){
        return new BuildFileWriter($container[Filesystem::class], $container[EventDispatcherInterface::class]);
    },

    // Builders
    Builder::class => function($container){
        return new Builder($container[BuildFileWriter::class], $container);
    },
    BuildRunner::class => function($container){
        return new BuildRunner($container[Builder::class], $container[BuildFileWriter::class], $container[BuildDiagnostics::class], $container[EventDispatcherInterface::class], function () {
            return hrtime(true) / 1e9;
        });
    },
    PostsBuilder::class => function($container){
        return new PostsBuilder($container[TemplateRenderer::class], $container['config'], $container[BuildDiagnostics::class]);
    },
    PagesBuilder::class => function($container){
        return new PagesBuilder($container[TemplateRenderer::class], $container['config']);
    },
    ImageFolderBuilder::class => function($container){
        return new ImageFolderBuilder($container[EventDispatcherInterface::class], $container[BuildDiagnostics::class], $container[Filesystem::class]);
    },
    SitemapBuilder::class => function($container){
        return new SitemapBuilder($container['config']);
    },
    MediaFolderBuilder::class => function($container){
        return new MediaFolderBuilder;
    },

    // The content of one build, read once and shared by every builder (see Builder::stage()).
    Site::class => function($container){
        return new Site($container[RawEntityFactory::class], $container[PostEntityFactory::class], $container[PageEntityFactory::class], $container[Filesystem::class], $container['config'], $container[EventDispatcherInterface::class], $container[ImagePipeline::class]);
    },

    // Images (config.yml `images:`, docs/images.md). `driver: auto` tries Imagick first.
    ImagePipeline::class => function($container){
        return new ImagePipeline($container[Filesystem::class], $container['config'], [new ImagickDriver(), new GdDriver()], new VariantCache($container[Filesystem::class]), $container[BuildDiagnostics::class]);
    },

    // Factories
    RawEntityFactory::class => function($container){
      return new RawEntityFactory($container[Filesystem::class], $container[SettingsParser::class], $container[ContentParserManager::class], $container[BuildDiagnostics::class]);
    },
    PostEntityFactory::class => function($container){
        return new PostEntityFactory($container['config']);
    },
    PageEntityFactory::class => function($container){
        return new PageEntityFactory;
    },

    // Settings
    SettingsParser::class => function($container){
        return new SettingsParser($container[Filesystem::class], $container[SettingsReferencesHandler::class], $container[SettingsImportsHandler::class]);
    },
    SettingsReferencesHandler::class => function($container){
        return new SettingsReferencesHandler($container[Filesystem::class]);
    },
    SettingsImportsHandler::class => function($container){
        return new SettingsImportsHandler($container[Filesystem::class]);
    },

    // Parsers
    ContentParserManager::class => function($container){
      return new ContentParserManager($container['contentParsers'], $container[Filesystem::class], $container);
    },

    // config.yml `markdown:` picks the Markdown parser. CommonMark (with
    // ParsedownCompatExtension) is the default; `markdown: parsedown` switches a
    // site back to ParsedownExtra 0.7.
    // Read lazily, and only when config.yml exists.
    'markdownParser' => function($container){
        $choice = null;
        if ($container[Filesystem::class]->fileExists('config.yml')) {
            $choice = $container['config']->get('markdown');
        }
        $choice = $choice ?? 'commonmark';
        switch ($choice) {
            case 'commonmark':
                return $container[CommonMarkContentParser::class];
            case 'parsedown':
                return $container[MarkdownContentParser::class];
        }
        throw new UnknownMarkdownParserException($choice);
    },
    MarkdownContentParser::class => function(){
        $parseDownExtra = new \ParsedownExtra();
        return new MarkdownContentParser($parseDownExtra);
    },
    CommonMarkContentParser::class => function($container){
        return new CommonMarkContentParser($container[MarkdownConverter::class]);
    },

    // Templates
    TemplateRenderer::class => function($container){
        return new TemplateRenderer($container[BladeInstance::class], $container['config'], $container[BuildDiagnostics::class], $container[EventDispatcherInterface::class]);
    },
    BladeInstance::class => function($container){
        $viewPath = $container['CWD'] . '/resources/views';
        $cachePath = $container['CWD'] . '/' . $container['compiledViewDirectory'];
        // @vite is the one directive beyond Blade 5.2's; it registers ahead of LegacyBladeDirectives.
        $blade = new BladeInstance($viewPath, $cachePath, new LegacyBladeDirectives(new ViteDirective()));
        $blade->share(ViteDirective::SHARED, $container[ViteTags::class]);
        return $blade;
    },
    // --vite= of this process (see the Build and Watch commands).
    ViteMode::class => function(){
        return new ViteMode;
    },
    // config.yml `vite:` is read lazily, only when a template uses @vite, and only when config.yml exists.
    ViteTags::class => function($container){
        return new ViteTags($container[Filesystem::class], $container[ViteMode::class], function () use ($container) {
            if (!$container[Filesystem::class]->fileExists('config.yml')) {
                return [];
            }
            return $container['config']->get('vite') ?? [];
        });
    },


    // Commands
    Build::class => function(){
        return new Build;
    },
    Watch::class => function(){
        return new Watch;
    },
    WatchLoop::class => function($container){
        return new WatchLoop($container[BuildRunner::class], $container[EventDispatcherInterface::class], $container[RestartRule::class], $container[CompiledViews::class]);
    },
    CompiledViews::class => function($container){
        return new CompiledViews($container[Filesystem::class], $container['compiledViewDirectory']);
    },
    // The engine root is the folder that holds src/.
    RestartRule::class => function($container){
        return new RestartRule($container['CWD'], dirname(__DIR__));
    },
    CreatePage::class => function(){
        return new CreatePage;
    },
    CreatePost::class => function(){
        return new CreatePost;
    },
    NewProject::class => function(){
        return new NewProject;
    },
    AgentsInit::class => function(){
        return new AgentsInit;
    },
    // agents:init (docs/cli.md): its templates are read from the engine's resources/agents/.
    AgentKit::class => function($container){
        return new AgentKit($container[Filesystem::class], new Filesystem(new LocalFilesystemAdapter(dirname(__DIR__) . '/resources/agents')));
    },
    DiagnosticsSummary::class => function(){
        return new DiagnosticsSummary;
    },
    Reporters::class => function($container){
        return new Reporters($container[ListenerProvider::class], $container[DiagnosticsSummary::class]);
    },

    // File Makers
    PostMaker::class => function($container){
        return new PostMaker($container[Filesystem::class]);
    },
    PageMaker::class => function($container){
        return new PageMaker($container[Filesystem::class]);
    },

    // Agent-ready CLI (Wave 9, docs/cli.md): check, list, explain, schema, delete, add:images.
    Entries::class => function($container){
        return new Entries($container[Filesystem::class]);
    },
    Views::class => function($container){
        return new Views($container[Filesystem::class]);
    },
    PathGuard::class => function($container){
        return new PathGuard($container['CWD']);
    },
    ProcessRunner::class => function(){
        return new ProcessRunner;
    },
    GitStatus::class => function($container){
        return new GitStatus($container[ProcessRunner::class], $container['CWD']);
    },
    SiteSchema::class => function(){
        return new SiteSchema;
    },
    SchemaValidator::class => function(){
        return new SchemaValidator;
    },
    // Config, Builder and Site are looked up only once config.yml has been checked.
    SiteChecker::class => function($container){
        return new SiteChecker($container[Filesystem::class], $container[Entries::class], $container[Views::class], $container[SettingsImportsHandler::class], $container[SettingsReferencesHandler::class], $container[SiteSchema::class], $container[SchemaValidator::class], $container[BuildDiagnostics::class], $container, $container['CWD']);
    },
    Check::class => function(){
        return new Check;
    },
    SiteIndex::class => function($container){
        return new SiteIndex($container);
    },
    Explainer::class => function($container){
        return new Explainer($container[Filesystem::class], $container[PathGuard::class], $container[Entries::class], $container[Views::class], $container[SiteIndex::class]);
    },
    ListEntries::class => function(){
        return new ListEntries;
    },
    Explain::class => function(){
        return new Explain;
    },
    Schema::class => function(){
        return new Schema;
    },
    // Every command that changes the site ends with check and git status.
    AfterChange::class => function($container){
        return new AfterChange($container[SiteChecker::class], $container[GitStatus::class]);
    },
    // add:images reads its images where they are, usually outside the site; only ever read.
    ImageSources::class => function($container){
        return new ImageSources(new Filesystem(new LocalFilesystemAdapter('/')), $container['CWD']);
    },
    Delete::class => function(){
        return new Delete;
    },
    AddImages::class => function(){
        return new AddImages;
    },

    ];

    // Rebuilt on every lookup, because they hold state that belongs to one build
    // or one file:
    // - Site: the content of one build (Builder::stage() asks for it once per build).
    // - PostsBuilder, PagesBuilder, TemplateRenderer, BladeInstance: Blade's view
    //   factory caches view paths and compiled-view checks, so each build gets a
    //   fresh one and sees templates as they are now.
    // - ViteTags: one per BladeInstance, so every build reads the hot file and
    //   Vite's manifest again.
    // - markdownParser, MarkdownContentParser, CommonMarkContentParser: a parser
    //   per Markdown file, as before; ParsedownExtra keeps state between texts.
    // - Commands and makers: built once per command anyway.
    // Reporters is shared: attaching again replaces its listeners, so there is
    // only ever one set (watch mode runs many builds in one process).
    $perLookup = [
        Site::class,
        PostsBuilder::class,
        PagesBuilder::class,
        TemplateRenderer::class,
        BladeInstance::class,
        ViteTags::class,
        'markdownParser',
        MarkdownContentParser::class,
        CommonMarkContentParser::class,
        Build::class,
        Watch::class,
        CreatePage::class,
        CreatePost::class,
        NewProject::class,
        AgentsInit::class,
        DiagnosticsSummary::class,
        PostMaker::class,
        PageMaker::class,
        // Wave 9 CLI: Views caches the view list for one command run.
        Views::class,
        SiteChecker::class,
        Check::class,
        SiteIndex::class,
        Explainer::class,
        ListEntries::class,
        Explain::class,
        Schema::class,
        AfterChange::class,
        Delete::class,
        AddImages::class,
    ];

    foreach ($services as $id => $service) {
        $container[$id] = in_array($id, $perLookup, true) ? $container->factory($service) : $service;
    }
};
