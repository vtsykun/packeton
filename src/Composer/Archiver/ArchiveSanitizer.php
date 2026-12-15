<?php

namespace Packeton\Composer\Archiver;

use Composer\Package\CompletePackageInterface;
use Composer\Package\PackageInterface;

class ArchiveSanitizer implements ArchiveSanitizerInterface
{
    private const ALLOWED_SCHEMA = ['http', 'https'];

    public function sanitize(CompletePackageInterface $package): CompletePackageInterface
    {
        $package = clone $package;

        $distUrl = $package->getDistUrl();
        if (null !== $distUrl && !$this->isAllowedDistUrl($distUrl)) {
            $this->clearDist($package);
        }

        if (null === ($mirrors = $package->getDistMirrors())) {
            return $package;
        }

        foreach ($mirrors as $index => $mirror) {
            $url = $mirror['url'] ?? null;

            if (!is_string($url) || !$this->isAllowedDistUrl($url)) {
                unset($mirrors[$index]);
            }
        }

        $mirrors = array_values($mirrors);
        $package->setDistMirrors([] === $mirrors ? null : $mirrors);

        return $package;
    }

    private function clearDist(PackageInterface $package): void
    {
        $package->setDistType(null);
        $package->setDistUrl(null);
        $package->setDistReference(null);
    }

    private function isAllowedDistUrl(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return in_array(strtolower($scheme), self::ALLOWED_SCHEMA, true);
    }
}