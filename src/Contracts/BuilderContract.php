<?php
namespace WackyStudio\Flatblog\Contracts;

use WackyStudio\Flatblog\Site\Site;

interface BuilderContract
{

    /**
     * Build content and return array where each
     * key determines file placement and each value
     * will be written to each file
     *
     * @param Site $site The content of this build, read once and shared by every builder.
     *
     * @return array
     */
    public function build(Site $site);
}