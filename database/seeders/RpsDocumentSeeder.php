<?php

namespace Database\Seeders;

use App\Models\RpsDocument;
use Illuminate\Database\Seeder;
use RuntimeException;

class RpsDocumentSeeder extends Seeder
{
    public function run(): void
    {
        $runs = realpath(base_path('storage/logs/qa-runs'));
        $storage = realpath(storage_path());
        $disk = realpath(config('filesystems.disks.documents.root'));
        if (! app()->environment('testing') || app()->configurationIsCached()
            || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url') || config('database.connections.sqlite.read') || config('database.connections.sqlite.write')
            || $runs === false || $storage === false || ! str_starts_with($storage, $runs.DIRECTORY_SEPARATOR)
            || $disk !== $storage.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'private-documents') {
            throw new RuntimeException('Use a disposable in-memory test database and guarded QA storage.');
        }

        RpsDocument::factory()->withPdf()->create();
    }
}
