<?php
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Silly\Application;
use WackyStudio\Flatblog\Core\ApplicationFactory;
use WackyStudio\Flatblog\Site\Site;

class TestCase extends PHPUnit\Framework\TestCase
{

    /** @var  Application */
    protected $app;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app = (new ApplicationFactory(require(__DIR__ . '/../src/dependencies.php')))->boot();

    }

    /**
     * A new Site read through the container, the way a build gets one.
     */
    protected function siteModel(): Site
    {
        return $this->app->getContainer()[Site::class];
    }

    public function createVirtualFilesystemForPosts($structure = null)
    {
        if($structure == null)
        {
            $filesystem = $this->createFilesystem([
                'posts' => [
                    'Front end' => [
                        'sass-tricks-you-should-know' => [
                            'settings.yml' => implode(PHP_EOL, [
                                'title: Sass tricks you should know!',
                                'summary: This is a summary',
                                'image: file:someimage.jpg',
                                'content: file:content.md',
                                'date: "2016-03-01"',

                                'alt: this is the alt text',
                                'featured_post: true',
                                'seo_title: SEO Title',
                                'seo_description: SEO Description',
                                'seo_keywords: keywords',
                                'fb_url: facebook url',
                                'header_image: /images/something.jpg',
                                'thumbnail: file:someimage-thumb.jpg'
                            ]),
                            'content.md' => '## Hello World',
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ],
                    'Back end' => [
                        'partials' => [
                            'partial.yml' => implode(PHP_EOL, [
                                'partial: "hello from partial"'
                            ]),
                        ],
                        'do-you-really-need-a-backend-for-that' => [
                            'settings.yml' => implode(PHP_EOL, [
                                'title: Do you really need a backend for that?',
                                'summary: This is a summary',
                                'image: file:someimage.jpg',
                                'content: file:content.md',
                                'date: "2016-01-02"',

                                'alt: this is the alt text',
                                'featured_post: true',
                                'seo_title: SEO Title',
                                'seo_description: SEO Description',
                                'seo_keywords: keywords',
                                'fb_url: facebook url',
                                'header_image: /images/something.jpg',
                                'thumbnail: file:someimage-thumb.jpg'
                            ]),
                            'content.md' => '## Hello World 2',
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ],
                        'look-what-you-can-do-with-flat-files' => [
                            'settings.yml' => implode(PHP_EOL, [
                                'title: Look what you can do with flat files',
                                'summary: This is a summary',
                                'image: file:someimage.jpg',
                                'content: file:content.md',
                                'date: "2016-01-02"',

                                'alt: this is the alt text',
                                'featured_post: true',
                                'seo_title: SEO Title',
                                'seo_description: SEO Description',
                                'seo_keywords: keywords',
                                'fb_url: facebook url',
                                'header_image: /images/something.jpg',
                                'thumbnail: file:someimage-thumb.jpg'
                            ]),
                            'content.md' => '## Hello World 2',
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ],
                        'we-also-support-imports-in-posts-now' => [
                            'settings.yml' => implode(PHP_EOL, [
                                'title: We also support imports in posts now',
                                'summary: This is a summary',
                                'image: file:someimage.jpg',
                                'content: file:content.md',
                                'date: "2016-01-02"',

                                'alt: this is the alt text',
                                'featured_post: true',
                                'seo_title: SEO Title',
                                'seo_description: SEO Description',
                                'seo_keywords: keywords',
                                'fb_url: facebook url',
                                'header_image: /images/something.jpg',
                                'thumbnail: file:someimage-thumb.jpg',

                                '@import(./other-yaml-file.yml)',
                                '@import(./../partials/partial.yml)',
                            ]),
                            'other-yaml-file.yml' => implode(PHP_EOL, [
                                'result: "it works perfectly"'
                            ]),
                            'content.md' => '## Hello World 2',
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ]
                ],
                'config.yml' => implode(PHP_EOL, [
                    "site-domain: http://flatblog.dev",
                    'posts:',
                    '   prefix: blog',
                    '   templates:',
                    '       single: single-post',
                    '       all-posts: all-posts',
                    '       single-category: single-category',
                    '       all-categories: all-categories',
                    '   disqus:',
                    '       shortname: YOUR_SHORT_NAME',
                    '   paginate-lists-at: 5'
                ]),
            ]);
        } else {
            $filesystem = $this->createFilesystem($structure);
        }

        return $filesystem;
    }

    public function createVirtualFilesystemForPages($structure = null)
    {
        if($structure == null)
        {
            $filesystem = $this->createFilesystem([
                'pages' => [
                   'about' => [
                       'settings.yml' => implode(PHP_EOL, [
                            'template: test-page',
                            'header: Test header',
                            'sections: dir:sections',
                            'content: file:content.md'
                       ]),
                       'sections' => [
                           'test1.md' => '## test1',
                           'test2.md' => '## test2',
                       ],
                       'content.md' => '## test'
                   ],
                   'parent' =>[
                       'settings.yml' => implode(PHP_EOL, [
                           'template: test-page',
                           'header: Test header',
                           'test: test',
                       ]),
                       'child' => [
                           'settings.yml'=> implode(PHP_EOL, [
                               'template: test-page',
                               'header: Test header',
                               'test: test',
                           ]),
                           'skip' => [],
                           'second-child' =>[
                               'settings.yml'=>implode(PHP_EOL, [
                                   'template: test-page',
                                   'header: Test header',
                                   'test: second',
                               ])
                           ]
                       ]
                   ]
                ],
                'config.yml' => implode(PHP_EOL, [
                    "site-domain: http://flatblog.dev",
                    'posts:',
                    '   prefix: blog',
                    '   templates:',
                    '       single-post: single-post',
                    '   disqus:',
                    '       shortname: YOUR_SHORT_NAME',
                    '   paginate-lists-at: 5',
                    'pages:',
                    '   frontpage: parent'
                ]
                ),
            ]);
        } else {
            $filesystem = $this->createFilesystem($structure);
        }

        return $filesystem;
    }

    public function createVirtualFilesystemForPagesAndPosts()
    {
        $filesystem = $this->createFilesystem([
            'pages' => [
                'about' => [
                    'settings.yml' => implode(PHP_EOL, [
                        'template: test-page',
                        'header: Test header',
                        'sections: dir:sections',
                        'content: file:content.md'
                    ]),
                    'sections' => [
                        'test1.md' => '## test1',
                        'test2.md' => '## test2',
                    ],
                    'content.md' => '## test',
                    'images' => [
                        'aboutImage.jpg' => 'image',
                        'svgImage.svg' => 'image',
                        'webpImage.webp' => 'image',
                    ]
                ],
                'parent' =>[
                    'settings.yml' => implode(PHP_EOL, [
                        'template: test-page',
                        'header: Test header',
                        'test: test',
                    ]),
                    'images' => [
                        'parentImage.png' => 'image',
                    ],
                    'child' => [
                        'settings.yml'=> implode(PHP_EOL, [
                            'template: test-page',
                            'header: Test header',
                            'test: test',
                        ]),
                        'images' => [
                            'childImage.gif' => 'image',
                        ],
                        'skip' => [],
                        'second-child' =>[
                            'settings.yml'=>implode(PHP_EOL, [
                                'template: test-page',
                                'header: Test header',
                                'test: second',
                            ]),
                            'images' => [
                                'second-child-image.bmp' => 'image'
                            ]
                        ]
                    ]
                ]
            ],
            'posts' => [
                'Frontend' => [
                    'sass-tricks-you-should-know' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Sass tricks you should know!',
                            'summary: This is a summary',
                            'image: file:images/someimage.jpg',
                            'content: file:content.md',
                            'date: "2016-03-01"',

                            'alt: this is the alt text',
                            'featured_post: true',
                            'seo_title: SEO Title',
                            'seo_description: SEO Description',
                            'seo_keywords: keywords',
                            'fb_url: facebook url',
                            'header_image: /images/something.jpg',
                            'thumbnail: file:images/someimage-thumb.jpg'
                        ]),
                        'content.md' => '## Hello World',
                        'images' => [
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ]
                ],
                'Backend' => [
                    'do-you-really-need-a-backend-for-that' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Do you really need a backend for that?',
                            'summary: This is a summary',
                            'image: file:images/someimage.jpg',
                            'content: file:content.md',
                            'date: "2016-01-02"',

                             'alt: this is the alt text',
                            'featured_post: true',
                            'seo_title: SEO Title',
                            'seo_description: SEO Description',
                            'seo_keywords: keywords',
                            'fb_url: facebook url',
                            'header_image: /images/something.jpg',
                            'thumbnail: file:images/someimage-thumb.jpg'
                        ]),
                        'content.md' => '## Hello World 2',
                        'images' => [
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ]
                ]
            ],
            'config.yml' => implode(PHP_EOL, [
                "site-domain: http://flatblog.dev",
                'posts:',
                '   prefix: blog',
                '   templates:',
                '       single: single-post',
                '       all-posts: all-posts',
                '       single-category: single-category',
                '       all-categories: all-categories',
                '   disqus:',
                '       shortname: YOUR_SHORT_NAME',
                '   paginate-lists-at: 5',
                'pages:',
                '   frontpage: parent'
            ]),
        ]);

        return $filesystem;
    }

    public function createVirtualFilesystemForPagesAndPostsNoSitemap()
    {
        $filesystem = $this->createFilesystem([
            'pages' => [
                'about' => [
                    'settings.yml' => implode(PHP_EOL, [
                        'template: test-page',
                        'header: Test header',
                        'sections: dir:sections',
                        'content: file:content.md'
                    ]),
                    'sections' => [
                        'test1.md' => '## test1',
                        'test2.md' => '## test2',
                    ],
                    'content.md' => '## test',
                    'images' => [
                        'aboutImage.jpg' => 'image',
                        'svgImage.svg' => 'image',
                        'webpImage.webp' => 'image',
                    ]
                ],
                'parent' =>[
                    'settings.yml' => implode(PHP_EOL, [
                        'template: test-page',
                        'header: Test header',
                        'test: test',
                    ]),
                    'images' => [
                        'parentImage.png' => 'image',
                    ],
                    'child' => [
                        'settings.yml'=> implode(PHP_EOL, [
                            'template: test-page',
                            'header: Test header',
                            'test: test',
                        ]),
                        'images' => [
                            'childImage.gif' => 'image',
                        ],
                        'skip' => [],
                        'second-child' =>[
                            'settings.yml'=>implode(PHP_EOL, [
                                'template: test-page',
                                'header: Test header',
                                'test: second',
                            ]),
                            'images' => [
                                'second-child-image.bmp' => 'image'
                            ]
                        ]
                    ]
                ]
            ],
            'posts' => [
                'Frontend' => [
                    'sass-tricks-you-should-know' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Sass tricks you should know!',
                            'summary: This is a summary',
                            'image: file:images/someimage.jpg',
                            'content: file:content.md',
                            'date: "2016-03-01"',

                            'alt: this is the alt text',
                            'featured_post: true',
                            'seo_title: SEO Title',
                            'seo_description: SEO Description',
                            'seo_keywords: keywords',
                            'fb_url: facebook url',
                            'header_image: /images/something.jpg',
                            'thumbnail: file:images/someimage-thumb.jpg'
                        ]),
                        'content.md' => '## Hello World',
                        'images' => [
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ]
                ],
                'Backend' => [
                    'do-you-really-need-a-backend-for-that' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Do you really need a backend for that?',
                            'summary: This is a summary',
                            'image: file:images/someimage.jpg',
                            'content: file:content.md',
                            'date: "2016-01-02"',

                            'alt: this is the alt text',
                            'featured_post: true',
                            'seo_title: SEO Title',
                            'seo_description: SEO Description',
                            'seo_keywords: keywords',
                            'fb_url: facebook url',
                            'header_image: /images/something.jpg',
                            'thumbnail: file:images/someimage-thumb.jpg'
                        ]),
                        'content.md' => '## Hello World 2',
                        'images' => [
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ]
                ]
            ],
            'config.yml' => implode(PHP_EOL, [
                "site-domain: http://flatblog.dev",
                'skip-sitemap: true',
                'posts:',
                '   prefix: blog',
                '   templates:',
                '       single: single-post',
                '       all-posts: all-posts',
                '       single-category: single-category',
                '       all-categories: all-categories',
                '   disqus:',
                '       shortname: YOUR_SHORT_NAME',
                '   paginate-lists-at: 5',
                'pages:',
                '   frontpage: parent'
            ]),
        ]);

        return $filesystem;
    }

    public function createVirtualFilesystemForPagesPostsAndMedia()
    {
        $filesystem = $this->createFilesystem([
            'pages' => [
                'about' => [
                    'settings.yml' => implode(PHP_EOL, [
                        'template: test-page',
                        'header: Test header',
                        'sections: dir:sections',
                        'content: file:content.md'
                    ]),
                    'sections' => [
                        'test1.md' => '## test1',
                        'test2.md' => '## test2',
                    ],
                    'content.md' => '## test',
                    'images' => [
                        'aboutImage.jpg' => 'image'
                    ]
                ],
                'parent' =>[
                    'settings.yml' => implode(PHP_EOL, [
                        'template: test-page',
                        'header: Test header',
                        'test: test',
                    ]),
                    'images' => [
                        'parentImage.png' => 'image',
                    ],
                    'child' => [
                        'settings.yml'=> implode(PHP_EOL, [
                            'template: test-page',
                            'header: Test header',
                            'test: test',
                        ]),
                        'images' => [
                            'childImage.gif' => 'image',
                        ],
                        'skip' => [],
                        'second-child' =>[
                            'settings.yml'=>implode(PHP_EOL, [
                                'template: test-page',
                                'header: Test header',
                                'test: second',
                            ]),
                            'images' => [
                                'second-child-image.bmp' => 'image'
                            ]
                        ]
                    ]
                ]
            ],
            'posts' => [
                'Frontend' => [
                    'sass-tricks-you-should-know' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Sass tricks you should know!',
                            'summary: This is a summary',
                            'image: file:images/someimage.jpg',
                            'content: file:content.md',
                            'date: "2016-03-01"',

                            'alt: this is the alt text',
                            'featured_post: true',
                            'seo_title: SEO Title',
                            'seo_description: SEO Description',
                            'seo_keywords: keywords',
                            'fb_url: facebook url',
                            'header_image: /images/something.jpg',
                            'thumbnail: file:images/someimage-thumb.jpg'
                        ]),
                        'content.md' => '## Hello World',
                        'images' => [
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ]
                ],
                'Backend' => [
                    'do-you-really-need-a-backend-for-that' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Do you really need a backend for that?',
                            'summary: This is a summary',
                            'image: file:images/someimage.jpg',
                            'content: file:content.md',
                            'date: "2016-01-02"',

                            'alt: this is the alt text',
                            'featured_post: true',
                            'seo_title: SEO Title',
                            'seo_description: SEO Description',
                            'seo_keywords: keywords',
                            'fb_url: facebook url',
                            'header_image: /images/something.jpg',
                            'thumbnail: file:images/someimage-thumb.jpg'
                        ]),
                        'content.md' => '## Hello World 2',
                        'images' => [
                            'someimage.jpg' => 'image',
                            'someimage-thumb.jpg' => 'image'
                        ]
                    ]
                ]
            ],
            'media' => [
                'document.pdf' => 'pdf file',
                'document.docx' => 'word file',
                'archive.zip' => 'zip file',
                'video.mp4' => 'video file',
            ],
            'config.yml' => implode(PHP_EOL, [
                "site-domain: http://flatblog.dev",
                'posts:',
                '   prefix: blog',
                '   templates:',
                '       single: single-post',
                '       all-posts: all-posts',
                '       single-category: single-category',
                '       all-categories: all-categories',
                '   disqus:',
                '       shortname: YOUR_SHORT_NAME',
                '   paginate-lists-at: 5',
                'pages:',
                '   frontpage: parent'
            ]),
        ]);

        return $filesystem;
    }

    /**
     * In-memory filesystem from a nested array: keys are names, strings are
     * file contents, arrays are directories.
     */
    public function createFilesystem(array $structure)
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $this->writeStructure($filesystem, $structure, '');

        return $filesystem;
    }

    private function writeStructure(Filesystem $filesystem, array $structure, $prefix)
    {
        foreach ($structure as $name => $contents) {
            $path = $prefix . $name;

            if (is_array($contents)) {
                $this->writeStructure($filesystem, $contents, $path . '/');
                continue;
            }

            $filesystem->write($path, $contents);
        }
    }

}
