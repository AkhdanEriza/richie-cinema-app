<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AgeRating;
use App\Models\Film;
use App\Models\Genre;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class FilmSeeder extends Seeder
{
    /**
     * @return list<array{
     *     title: string,
     *     genres: list<string>,
     *     duration_minutes: int,
     *     age_rating: AgeRating,
     *     release_offset_days: int,
     *     synopsis: string,
     * }>
     */
    private static function films(): array
    {
        return [
            [
                'title' => 'Bayangan di Ujung Senja',
                'genres' => ['Thriller', 'Drama'],
                'duration_minutes' => 118,
                'age_rating' => AgeRating::SeventeenPlus,
                'release_offset_days' => -20,
                'synopsis' => 'Seorang fotografer arsip menemukan rekaman lama yang menguak misteri hilangnya jurnalis dua dekade silam. Di tengah tekanan waktu, ia harus memilih antara membongkar kebenaran atau melindungi keluarganya.',
            ],
            [
                'title' => 'Kota di Bawah Hujan',
                'genres' => ['Drama', 'Romantis'],
                'duration_minutes' => 104,
                'age_rating' => AgeRating::ThirteenPlus,
                'release_offset_days' => -30,
                'synopsis' => 'Dua arsitek muda dipertemukan kembali oleh proyek perbaikan stasiun tua saat musim hujan tak kunjung reda. Pertemuan singkat itu membuka kembali kenangan lama yang pernah mereka tinggalkan.',
            ],
            [
                'title' => 'Pasukan Cahaya',
                'genres' => ['Aksi', 'Fiksi Ilmiah'],
                'duration_minutes' => 142,
                'age_rating' => AgeRating::ThirteenPlus,
                'release_offset_days' => -14,
                'synopsis' => 'Ketika jaringan satelit energi kota lumpuh serentak, tim teknisi penyelamat ditugaskan menembus zona gelap. Mereka berpacu memulihkan pemancar utama sebelum badai surya berikutnya tiba.',
            ],
            [
                'title' => 'Dapur Nenek Sumi',
                'genres' => ['Komedi', 'Drama'],
                'duration_minutes' => 96,
                'age_rating' => AgeRating::Su,
                'release_offset_days' => -25,
                'synopsis' => 'Tiga cucu yang terbiasa hidup serba cepat terpaksa mengelola warung legendaris nenek mereka selama sebulan. Kekacauan di dapur perlahan menyatukan kembali keluarga yang lama renggang.',
            ],
            [
                'title' => 'Pulau Tanpa Peta',
                'genres' => ['Animasi', 'Petualangan'],
                'duration_minutes' => 92,
                'age_rating' => AgeRating::Su,
                'release_offset_days' => -10,
                'synopsis' => 'Raka dan burung laut peliharaannya tersesat di gugusan pulau misterius setelah mengikuti kompas tua milik kakeknya. Bersama penghuni pulau, mereka mencari jalan pulang sambil menjaga rahasia terumbu karang.',
            ],
            [
                'title' => 'Malam di Rumah Kosong',
                'genres' => ['Horor'],
                'duration_minutes' => 99,
                'age_rating' => AgeRating::SeventeenPlus,
                'release_offset_days' => -7,
                'synopsis' => 'Sekelompok pembuat dokumenter menginap semalam di rumah peristirahatan tua untuk merekam sejarah lokal. Rekaman suara yang muncul lewat tengah malam membuat mereka tidak bisa keluar sebelum fajar.',
            ],
            [
                'title' => 'Detak Terakhir',
                'genres' => ['Thriller', 'Aksi'],
                'duration_minutes' => 126,
                'age_rating' => AgeRating::SeventeenPlus,
                'release_offset_days' => -12,
                'synopsis' => 'Seorang dokter gawat darurat menerima pesan anonim yang mengaitkan pasien terbarunya dengan kasus sabotase transportasi kota. Ia hanya punya waktu semalam untuk mencegah bencana berikutnya.',
            ],
            [
                'title' => 'Surat dari Bulan',
                'genres' => ['Fiksi Ilmiah', 'Drama'],
                'duration_minutes' => 133,
                'age_rating' => AgeRating::ThirteenPlus,
                'release_offset_days' => -18,
                'synopsis' => 'Setelah misi observatorium orbit terputus selama lima tahun, sebuah kapsul data kembali mendarat dengan pesan pribadi. Seorang insinyur muda menelusuri isi rekaman demi menjawab penantian panjang keluarganya.',
            ],
            [
                'title' => 'Tawa di Pasar Malam',
                'genres' => ['Komedi'],
                'duration_minutes' => 101,
                'age_rating' => AgeRating::ThirteenPlus,
                'release_offset_days' => -5,
                'synopsis' => 'Demi menyelamatkan pasar malam kampung dari penutupan, sekelompok pedagang nekat menggelar pertunjukan akrobat dadakan. Latihan serba salah justru menarik perhatian pengunjung dari seluruh kota.',
            ],
            [
                'title' => 'Jalan Pulang Rani',
                'genres' => ['Drama'],
                'duration_minutes' => 112,
                'age_rating' => AgeRating::ThirteenPlus,
                'release_offset_days' => -3,
                'synopsis' => 'Setelah sepuluh tahun bekerja di perantauan, Rani pulang ke kota kecilnya untuk mengurus bengkel kayu keluarga. Perjalanan itu mengajarkannya berdamai dengan mimpi yang pernah tertunda.',
            ],
            [
                'title' => 'Gerbang Nusantara',
                'genres' => ['Aksi', 'Petualangan'],
                'duration_minutes' => 138,
                'age_rating' => AgeRating::ThirteenPlus,
                'release_offset_days' => 14,
                'synopsis' => 'Seorang peneliti sejarah maritim menemukan petunjuk rute pelayaran kuno yang menghubungkan tiga kerajaan pesisir. Ia memimpin ekspedisi lintas samudra sebelum kelompok pemburu artefak mendahuluinya.',
            ],
            [
                'title' => 'Lagu untuk Fajar',
                'genres' => ['Romantis', 'Drama'],
                'duration_minutes' => 108,
                'age_rating' => AgeRating::Su,
                'release_offset_days' => 21,
                'synopsis' => 'Penyelenggara siaran radio pagi dan seorang penulis lagu indie bekerja sama menyusun konser amal tahunan. Di balik kesibukan panggung, mereka menemukan keberanian untuk memulai babak baru.',
            ],
        ];
    }

    public function run(): void
    {
        $todayWib = now('Asia/Jakarta')->startOfDay();
        $genresByName = Genre::query()->pluck('id', 'name');

        foreach (self::films() as $entry) {
            $slug = Str::slug($entry['title']);
            $releaseDate = $todayWib->addDays($entry['release_offset_days'])->toDateString();

            $film = Film::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                [
                    'title' => $entry['title'],
                    'synopsis' => $entry['synopsis'],
                    'duration_minutes' => $entry['duration_minutes'],
                    'age_rating' => $entry['age_rating']->value,
                    'release_date' => $releaseDate,
                    'poster_path' => '/images/posters/'.$slug.'.svg',
                    'trailer_url' => null,
                ],
            );

            if ($film->trashed()) {
                $film->restore();
            }

            $genreIds = [];
            foreach ($entry['genres'] as $genreName) {
                $genreId = $genresByName->get($genreName);
                if (is_numeric($genreId)) {
                    $genreIds[] = (int) $genreId;
                }
            }

            $film->genres()->sync($genreIds);
        }
    }
}
