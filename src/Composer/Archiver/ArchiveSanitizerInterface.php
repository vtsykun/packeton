<?php

declare(strict_types=1);

namespace Packeton\Composer\Archiver;

use Composer\Package\CompletePackageInterface;

interface ArchiveSanitizerInterface
{
    public function sanitize(CompletePackageInterface $package): CompletePackageInterface;
}
