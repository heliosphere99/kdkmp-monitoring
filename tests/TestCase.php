<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

abstract class TestCase extends BaseTestCase
{
    protected string $testingPublicPath;

    protected function setUp(): void
    {
        parent::setUp();

        $realPublicPath = base_path('public');
        $this->testingPublicPath = storage_path('framework/testing/public');

        if (! is_dir($this->testingPublicPath.'/uploads')) {
            @mkdir($this->testingPublicPath.'/uploads', 0777, true);
        }

        // Hubungkan aset build Vite agar template Blade tetap berjalan tanpa merusak public/ asli
        $realBuild = $realPublicPath.'/build';
        $testBuild = $this->testingPublicPath.'/build';
        if (is_dir($realBuild) && ! file_exists($testBuild) && ! is_link($testBuild)) {
            @symlink($realBuild, $testBuild);
        }

        // Isolasi total public_path() selama pengujian agar DataResetService / upload test
        // tidak pernah menghapus atau mengotori file asli di public/uploads/
        $this->app->usePublicPath($this->testingPublicPath);
    }

    protected function tearDown(): void
    {
        $uploadsDir = ($this->testingPublicPath ?? storage_path('framework/testing/public')).'/uploads';
        if (is_dir($uploadsDir) && str_contains($uploadsDir, 'framework/testing/public/uploads')) {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($uploadsDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                if ($item->isDir()) {
                    @rmdir($item->getRealPath());
                } else {
                    @unlink($item->getRealPath());
                }
            }
        }

        parent::tearDown();
    }
}
