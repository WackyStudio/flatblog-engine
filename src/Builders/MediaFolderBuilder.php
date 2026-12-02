<?php

namespace WackyStudio\Flatblog\Builders;

use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Output\SourceFile;
use WackyStudio\Flatblog\Site\Site;

class MediaFolderBuilder implements BuilderContract
{

    /**
     * Every file under media/, subfolders included, copied to the same place under build/media/.
     *
     * @return array<string, SourceFile> Path in build/ => source file
     */
    public function build(Site $site)
    {
        return collect($site->media())
            ->filter(function ($item) {
                return $item['type'] === 'file';
            })
            ->flatMap(function ($item) {
                return [$item['path'] => new SourceFile($item['path'])];
            })
            ->toArray();
    }
}
