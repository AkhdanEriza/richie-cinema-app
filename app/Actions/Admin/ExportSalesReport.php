<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\CsvCellSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportSalesReport
{
    public function __construct(
        private readonly GetSalesReport $report,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     from: string,
     *     to: string,
     *     cinema: string|null,
     *     film: string|null,
     *     studio_type: string|null,
     *     view: string,
     *     sort: string,
     *     direction: string,
     *     page: int,
     *     per_page: int,
     * }  $filters
     */
    public function handle(User $actor, CinemaScope $scope, array $filters, Request $request): StreamedResponse
    {
        $canViewCinemas = $scope->isAll();
        $view = $this->report->normalizeView($filters['view'], $canViewCinemas);
        $sort = $this->report->normalizeSort($view, $filters['sort']);
        $direction = $this->report->normalizeDirection($view, $filters['direction']);

        $cinemaRows = [];
        $effectiveCinemaId = $scope->cinemaId();
        $cinemaSlugForFilename = 'semua-bioskop';
        $cinemaFilterForAudit = null;

        if ($canViewCinemas) {
            $cinemaRows = array_values(DB::table('cinemas')->select(['id', 'slug', 'name'])->orderBy('name')->get()->all());

            if ($filters['cinema'] !== null) {
                foreach ($cinemaRows as $cinemaRow) {
                    if ((string) $cinemaRow->slug === $filters['cinema']) {
                        $effectiveCinemaId = (int) $cinemaRow->id;
                        $cinemaSlugForFilename = (string) $cinemaRow->slug;
                        $cinemaFilterForAudit = (string) $cinemaRow->slug;

                        break;
                    }
                }
            }
        } elseif ($effectiveCinemaId !== null) {
            $scopedSlug = DB::table('cinemas')->where('id', $effectiveCinemaId)->value('slug');
            $cinemaSlugForFilename = is_string($scopedSlug) && $scopedSlug !== '' ? $scopedSlug : 'bioskop';
            $cinemaFilterForAudit = $cinemaSlugForFilename;
        }

        $filterFilmId = null;
        $filmFilterForAudit = null;

        if ($filters['film'] !== null) {
            $filmRow = DB::table('films')->select(['id', 'slug'])->where('slug', $filters['film'])->first();
            if ($filmRow !== null) {
                $filterFilmId = (int) $filmRow->id;
                $filmFilterForAudit = (string) $filmRow->slug;
            }
        }

        $studioType = $filters['studio_type'];
        $safeCinemaSlug = trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower($cinemaSlugForFilename)), '-');
        if ($safeCinemaSlug === '') {
            $safeCinemaSlug = 'bioskop';
        }

        $filename = sprintf('richie-cinema-laporan-%s-%s-%s.csv', $safeCinemaSlug, $filters['from'], $filters['to']);

        $maxRowsConfig = config('richie_cinema.report_export_max_rows', 50000);
        $maxRows = max(1, is_int($maxRowsConfig) ? $maxRowsConfig : 50000);

        $this->auditLogger->log(
            category: AuditCategory::Data,
            event: 'data.report_exported',
            actor: $actor,
            cinemaId: $effectiveCinemaId,
            request: $request,
            metadata: [
                'view' => $view,
                'from' => $filters['from'],
                'to' => $filters['to'],
                'cinema' => $cinemaFilterForAudit,
                'film' => $filmFilterForAudit,
                'studio_type' => $studioType,
                'filename' => $filename,
            ],
        );

        [$startUtc, $endUtc, $fromWib, $toWib] = $this->report->periodBoundsUtc($filters['from'], $filters['to']);

        return response()->streamDownload(function () use (
            $view,
            $fromWib,
            $toWib,
            $startUtc,
            $endUtc,
            $effectiveCinemaId,
            $cinemaFilterForAudit,
            $cinemaRows,
            $filterFilmId,
            $studioType,
            $sort,
            $direction,
            $maxRows,
        ): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            try {
                match ($view) {
                    'showtimes' => $this->streamShowtimes($handle, $startUtc, $endUtc, $effectiveCinemaId, $filterFilmId, $studioType, $sort, $direction, $maxRows),
                    'films' => $this->streamFilms($handle, $startUtc, $endUtc, $effectiveCinemaId, $filterFilmId, $studioType, $sort, $direction, $maxRows),
                    'cinemas' => $this->streamCinemas($handle, $cinemaRows, $startUtc, $endUtc, $effectiveCinemaId, $cinemaFilterForAudit, $filterFilmId, $studioType, $sort, $direction, $maxRows),
                    default => $this->streamDaily($handle, $fromWib, $toWib, $startUtc, $endUtc, $effectiveCinemaId, $filterFilmId, $studioType, $direction, $maxRows),
                };
            } finally {
                fclose($handle);
            }
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  resource  $handle
     */
    private function streamDaily(
        $handle,
        CarbonImmutable $fromWib,
        CarbonImmutable $toWib,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
        string $direction,
        int $maxRows,
    ): void {
        $this->writeRow($handle, ['Tanggal (WIB)', 'Omzet (IDR)', 'Tiket Terjual', 'Jumlah Pesanan']);

        $series = $this->report->buildDailySeries($fromWib, $toWib, $startUtc, $endUtc, $cinemaId, $filmId, $studioType, $direction);
        $written = 0;

        foreach ($series as $point) {
            if ($written >= $maxRows) {
                $this->writeTruncationNotice($handle, $maxRows);

                return;
            }

            $this->writeRow($handle, [
                $point['day'],
                $point['revenue'],
                $point['tickets'],
                $point['orders'],
            ]);
            $written++;
        }
    }

    /**
     * @param  resource  $handle
     */
    private function streamFilms(
        $handle,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
        string $sort,
        string $direction,
        int $maxRows,
    ): void {
        $this->writeRow($handle, ['Film', 'Status Film', 'Jumlah Jadwal', 'Tiket Terjual', 'Jumlah Pesanan', 'Kapasitas', 'Okupansi (%)', 'Omzet (IDR)']);

        $rows = $this->report->buildFilmsReport($startUtc, $endUtc, $cinemaId, $filmId, $studioType, $sort, $direction);
        $written = 0;

        foreach ($rows as $row) {
            if ($written >= $maxRows) {
                $this->writeTruncationNotice($handle, $maxRows);

                return;
            }

            $this->writeRow($handle, [
                $row['title'],
                $row['is_deleted'] ? 'Dihapus' : 'Aktif',
                $row['showtimes_count'],
                $row['tickets'],
                $row['orders'],
                $row['capacity'],
                $row['occupancy_percent'],
                $row['revenue'],
            ]);
            $written++;
        }
    }

    /**
     * @param  resource  $handle
     * @param  list<\stdClass>  $cinemaRows
     */
    private function streamCinemas(
        $handle,
        array $cinemaRows,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?string $cinemaFilterForAudit,
        ?int $filmId,
        ?string $studioType,
        string $sort,
        string $direction,
        int $maxRows,
    ): void {
        $this->writeRow($handle, ['Bioskop', 'Jumlah Jadwal', 'Tiket Terjual', 'Jumlah Pesanan', 'Kapasitas', 'Okupansi (%)', 'Omzet (IDR)']);

        $rows = $this->report->buildCinemasReport($cinemaRows, $startUtc, $endUtc, $cinemaId, $cinemaFilterForAudit, $filmId, $studioType, $sort, $direction);
        $written = 0;

        foreach ($rows as $row) {
            if ($written >= $maxRows) {
                $this->writeTruncationNotice($handle, $maxRows);

                return;
            }

            $this->writeRow($handle, [
                $row['name'],
                $row['showtimes_count'],
                $row['tickets'],
                $row['orders'],
                $row['capacity'],
                $row['occupancy_percent'],
                $row['revenue'],
            ]);
            $written++;
        }
    }

    /**
     * @param  resource  $handle
     */
    private function streamShowtimes(
        $handle,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
        string $sort,
        string $direction,
        int $maxRows,
    ): void {
        $this->writeRow($handle, ['Kode Jadwal', 'Waktu Mulai (WIB)', 'Status Jadwal', 'Film', 'Status Film', 'Bioskop', 'Studio', 'Tipe Studio', 'Kapasitas', 'Terjual', 'Okupansi (%)', 'Omzet (IDR)']);

        $cursor = $this->report
            ->showtimesReportQuery($startUtc, $endUtc, $cinemaId, $filmId, $studioType, $sort, $direction)
            ->limit($maxRows + 1)
            ->cursor();

        $written = 0;

        foreach ($cursor as $row) {
            if ($written >= $maxRows) {
                $this->writeTruncationNotice($handle, $maxRows);

                return;
            }

            $capacity = (int) $row->capacity;
            $sold = (int) $row->sold;
            $occupancy = $capacity > 0 ? round(($sold / $capacity) * 100, 1) : 0.0;
            $startsAtWib = CarbonImmutable::parse((string) $row->starts_at, 'UTC')
                ->setTimezone('Asia/Jakarta')
                ->format('Y-m-d\TH:i:sP');

            $this->writeRow($handle, [
                (string) $row->ulid,
                $startsAtWib,
                $row->showtime_deleted_at !== null ? 'Dihapus' : 'Aktif',
                (string) $row->film_title,
                $row->film_deleted_at !== null ? 'Dihapus' : 'Aktif',
                (string) $row->cinema_name,
                (string) $row->studio_name,
                (string) $row->studio_type,
                $capacity,
                $sold,
                $occupancy,
                (int) $row->revenue,
            ]);

            $written++;
        }
    }

    /**
     * @param  resource  $handle
     * @param  list<string|int|float|null>  $cells
     */
    private function writeRow($handle, array $cells): void
    {
        fputcsv($handle, CsvCellSanitizer::sanitizeRow($cells), ',', '"', '');
    }

    /**
     * @param  resource  $handle
     */
    private function writeTruncationNotice($handle, int $maxRows): void
    {
        $this->writeRow($handle, [
            sprintf('Data terpotong pada batas %d baris. Persempit periode laporan untuk melihat seluruh data.', $maxRows),
        ]);
    }
}
