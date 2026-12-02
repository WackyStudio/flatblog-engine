<?php
use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Psr\EventDispatcher\EventDispatcherInterface;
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
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;
use WackyStudio\Flatblog\Templates\TemplateRenderer;

return function (Container $container) {
    // Shared: one Config per application.
    $container['config'] = function ($container) {
        return new Config($container[Filesystem::class]);
    };

    // Shared: one collector for the whole build.
    $container[BuildDiagnostics::class] = function ($container) {
        return new BuildDiagnostics($container['CWD'], $container['CWD'] . '/temp');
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

    // Everything else is rebuilt on every lookup.
    $factories = [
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
        $rawEntities = ($container[RawEntityFactory::class])->getEntitiesForDirectory('posts');
        return new PostsBuilder($rawEntities, $container[PostEntityFactory::class], $container[TemplateRenderer::class], $container['config'], $container[EventDispatcherInterface::class]);
    },
    PagesBuilder::class => function($container){
        $rawEntities = ($container[RawEntityFactory::class])->getEntitiesForDirectory('pages');
        return new PagesBuilder($rawEntities, $container[PageEntityFactory::class], $container[TemplateRenderer::class], $container['config'], $container[EventDispatcherInterface::class]);
    },
    ImageFolderBuilder::class => function($container){
        $rawEntities = collect([])
            ->merge(($container[RawEntityFactory::class])->getEntitiesForDirectory('posts'))
            ->merge(($container[RawEntityFactory::class])->getEntitiesForDirectory('pages'))
            ->toArray();
        return new ImageFolderBuilder($rawEntities, $container[Filesystem::class], $container[EventDispatcherInterface::class]);
    },
    SitemapBuilder::class => function($container){
        $rawPostsEntities = ($container[RawEntityFactory::class])->getEntitiesForDirectory('posts');
        $rawPagesEntities = ($container[RawEntityFactory::class])->getEntitiesForDirectory('pages');
        return new SitemapBuilder($rawPostsEntities, $rawPagesEntities, $container[PostEntityFactory::class], $container[PageEntityFactory::class], $container['config']);
    },
    MediaFolderBuilder::class => function($container){
        return new MediaFolderBuilder($container[Filesystem::class]);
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
        $cachePath = $container['CWD'] . '/temp';
        return new BladeInstance($viewPath, $cachePath, new LegacyBladeDirectives());
    },


    // Commands
    Build::class => function(){
        return new Build;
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
    }

    ];

    foreach ($factories as $id => $factory) {
        $container[$id] = $container->factory($factory);
    }
};
