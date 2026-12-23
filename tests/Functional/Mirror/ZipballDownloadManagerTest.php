<?php

declare(strict_types=1);

namespace Packeton\Tests\Functional\Mirror;

use Composer\Util\Http\Response;
use Composer\Util\HttpDownloader;
use League\Flysystem\Filesystem as Flysystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Packeton\Composer\PackagistFactory;
use Packeton\Mirror\Model\JsonMetadata;
use Packeton\Mirror\Model\ProxyOptions;
use Packeton\Mirror\RemoteProxyRepository;
use Packeton\Mirror\Service\SyncProviderService;
use Packeton\Mirror\Service\ZipballDownloadManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

class ZipballDownloadManagerTest extends TestCase
{
    private const CONTENT = 'zipball content';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = \sys_get_temp_dir() . '/packeton_' . \bin2hex(\random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testConcurrentUpstreamDownloadsUseDifferentFiles(): void
    {
        $targets = [];
        $http = $this->createMock(HttpDownloader::class);
        $storage = $this->createStorage();
        $manager = $this->createManager($storage, $http);

        $http->method('copy')->willReturnCallback(function (string $url, string $to) use (&$targets, $manager) {
            $targets[] = $to;
            if (\count($targets) === 1) {
                // The second request comes in while the first one is still downloading
                static::assertStringEqualsFile($this->distPath($manager), self::CONTENT);
            }

            \file_put_contents($to, self::CONTENT);

            return new Response(['url' => $url], 200, [], null);
        });

        $path = $this->distPath($manager);

        static::assertCount(2, \array_unique($targets));
        static::assertNotContains($path, $targets);
        static::assertStringEqualsFile($path, self::CONTENT);
        static::assertSame([$path], \glob(\dirname($path) . '/*'));
    }

    public function testStorageCopyIsNotVisibleUntilComplete(): void
    {
        $storage = $this->createMock(FilesystemOperator::class);
        $storage->method('fileExists')->willReturn(true);
        $storage->method('readStream')->willReturnCallback(function () {
            $stream = \fopen('php://temp', 'w+b');
            \fwrite($stream, self::CONTENT);
            \rewind($stream);
            \stream_filter_append($stream, 'packeton.test.visible', \STREAM_FILTER_READ, $this->dir);

            return $stream;
        });

        VisibleFilesFilter::$files = null;
        \stream_filter_register('packeton.test.visible', VisibleFilesFilter::class);

        $path = $this->distPath($this->createManager($storage, $this->createMock(HttpDownloader::class)));

        static::assertSame([], VisibleFilesFilter::$files);
        static::assertStringEqualsFile($path, self::CONTENT);
        static::assertSame([$path], \glob(\dirname($path) . '/*'));
    }

    private function distPath(ZipballDownloadManager $manager): string
    {
        return $manager->distPath('acme/demo', '1.0.0.0', 'abc123');
    }

    private function createStorage(): FilesystemOperator
    {
        return new Flysystem(new LocalFilesystemAdapter($this->dir . '/storage'));
    }

    private function createManager(FilesystemOperator $storage, HttpDownloader $http): ZipballDownloadManager
    {
        $service = $this->createMock(SyncProviderService::class);
        $service->method('initHttpDownloader')->willReturn($http);

        $repository = $this->createMock(RemoteProxyRepository::class);
        $repository->method('getConfig')->willReturn(new ProxyOptions(['url' => 'https://example.com']));
        $repository->method('findPackageMetadata')->willReturn(new JsonMetadata(\json_encode([
            'packages' => ['acme/demo' => [[
                'name' => 'acme/demo',
                'version' => '1.0.0',
                'version_normalized' => '1.0.0.0',
                'dist' => ['type' => 'zip', 'url' => 'https://example.com/demo.zip', 'reference' => 'abc123'],
            ]]],
        ])));

        $manager = new ZipballDownloadManager(
            $service,
            new Filesystem(),
            new NullLogger(),
            $this->createMock(PackagistFactory::class),
            'packagist',
            $this->dir . '/local',
            $storage,
        );
        $manager->setRepository($repository);

        return $manager;
    }
}

/**
 * Records the zipballs that other requests can see while the stream is being read.
 */
class VisibleFilesFilter extends \php_user_filter
{
    public static ?array $files = null;

    public function filter($in, $out, &$consumed, bool $closing): int
    {
        self::$files ??= \glob($this->params . '/local/packagist/acme/demo/*.zip');
        while ($bucket = \stream_bucket_make_writeable($in)) {
            $consumed += $bucket->datalen;
            \stream_bucket_append($out, $bucket);
        }

        return \PSFS_PASS_ON;
    }
}
