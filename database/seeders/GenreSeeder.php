<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Genre;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class GenreSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private const array GENRES = [
        'Aksi',
        'Drama',
        'Komedi',
        'Horor',
        'Animasi',
        'Fiksi Ilmiah',
        'Romantis',
        'Thriller',
        'Petualangan',
    ];

    public function run(): void
    {
        foreach (self::GENRES as $name) {
            Genre::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name],
            );
        }
    }
}
