<?php

namespace Database\Factories;

use App\Folder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class FileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'folder_id' => FolderFactory::new(),
            'created_by_id' => fn (array $attributes) => Folder::findOrFail($attributes['folder_id'])->created_by_id,
        ];
    }
}
