<?php

namespace Packeton\Composer\Archiver;

use Composer\Package\CompletePackageInterface;
use Composer\Package\PackageInterface;
use Composer\Util\Filesystem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class ArchiveSanitizer implements ArchiveSanitizerInterface
{
    private const ALLOWED_SCHEMA = ['http', 'https'];
    private const ALLOWED_SOURCE_TYPES = ['git', 'hg', 'svn'];

    public function __construct(
        #[Autowire(param: 'packeton_support_vcs')]
        private ?array $allowedVcsTypes = null
    ) {
        $this->allowedVcsTypes = $allowedVcsTypes ?: self::ALLOWED_SOURCE_TYPES;
    }

    public function sanitize(CompletePackageInterface $package): CompletePackageInterface
    {
        $package = clone $package;

        $this->sanitizeDist($package);
        $this->sanitizeSource($package);

        return $package;
    }

    private function sanitizeDist(CompletePackageInterface $package): void
    {
        $distUrl = $package->getDistUrl();
        if (null !== $distUrl && !$this->isAllowedDistUrl($distUrl)) {
            $this->clearDist($package);
        }

        if (null === ($mirrors = $package->getDistMirrors())) {
            return;
        }

        foreach ($mirrors as $index => $mirror) {
            $url = $mirror['url'] ?? null;

            if (!is_string($url) || !$this->isAllowedDistUrl($url)) {
                unset($mirrors[$index]);
            }
        }

        $mirrors = array_values($mirrors);
        $package->setDistMirrors([] === $mirrors ? null : $mirrors);
    }

    private function sanitizeSource(CompletePackageInterface $package): void
    {
        if (!in_array($package->getSourceType(), $this->allowedVcsTypes, true)
            || null === $package->getSourceUrl()
            || Filesystem::isLocalPath($package->getSourceUrl())
        ) {
            $package->setSourceMirrors(null);
            $package->setSourceReference(null);
            method_exists($package, 'setSourceType') ? $package->setSourceType(null) : null;
            method_exists($package, 'setSourceUrl') ? $package->setSourceUrl(null) : null;
        }

        if (null === ($mirrors = $package->getSourceMirrors())) {
            return;
        }

        foreach ($mirrors as $index => $mirror) {
            $url = $mirror['url'] ?? null;

            if (!is_string($url) || Filesystem::isLocalPath($url)) {
                unset($mirrors[$index]);
            }
        }

        $mirrors = array_values($mirrors);
        $package->setSourceMirrors([] === $mirrors ? null : $mirrors);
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