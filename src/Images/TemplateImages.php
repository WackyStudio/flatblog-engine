<?php
namespace WackyStudio\Flatblog\Images;

/**
 * `$flatblogImages` in templates, when config.yml has an `images:` key:
 *
 *     <img src="/images/hero.jpg" srcset="{{ $flatblogImages->srcset('/images/hero.jpg') }}" sizes="100vw">
 *
 * Shared view data, so a setting named `flatblogImages` would still win.
 */
final class TemplateImages
{
    const VARIABLE = 'flatblogImages';

    /**
     * @var ImageCatalog
     */
    private $catalog;

    public function __construct(ImageCatalog $catalog)
    {
        $this->catalog = $catalog;
    }

    /**
     * @param string|\WackyStudio\Flatblog\File $image  `/images/hero.jpg`, or a `file:` reference.
     * @param string|null                        $format webp or avif; null for the image's own format.
     */
    public function srcset($image, ?string $format = null): string
    {
        return $this->catalog->srcset($image, $format);
    }
}
