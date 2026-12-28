<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ReflectionClassConstant;
use ReflectionException;

/**
 * Park yerlerini CSV'den toplu yükler. HEPSİ YA DA HİÇBİRİ: tek bir satır hatalıysa hiçbir park yeri eklenmez.
 * Kurallar tek park yeri eklemeyle aynıdır (kod biçimi, otoparkta benzersiz kod, plan konumu çiftleri ve benzersizliği).
 */
class ParkingSpotImportController extends Controller
{
    private const MAX_ROWS = 500;

    private const MAX_CHARS = 524288;

    private const MAX_PROBLEMS = 50;

    private const ALIASES = [
        'code' => ['code', 'kod', 'park_yeri', 'parkyeri', 'park_yeri_kodu'],
        'grid_row' => ['grid_row', 'row', 'satir', 'satır'],
        'grid_col' => ['grid_col', 'col', 'sutun', 'sütun'],
    ];

    public function __invoke(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::EditSpots),
            403,
            'Bu işlem için yetkiniz yok.'
        );

        $data = $request->validate([
            'csv' => ['required', 'string', 'max:'.self::MAX_CHARS],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        [$rows, $problems] = $this->parse($data['csv']);

        if (count($rows) > self::MAX_ROWS) {
            return response()->json([
                'message' => 'CSV en fazla '.self::MAX_ROWS.' satır içerebilir (dosyada '.count($rows).' satır var). Dosyayı bölün.',
                'code' => 'import_too_large',
            ], 422);
        }

        if ($problems === []) {
            $problems = $this->validateRows($rows, $parkingLot);
        }

        if ($problems !== []) {
            return response()->json([
                'message' => 'CSV dosyasında hatalar var; hiçbir park yeri eklenmedi.',
                'code' => 'import_invalid',
                'problem_count' => count($problems),
                'problems' => array_slice($problems, 0, self::MAX_PROBLEMS),
                'total_rows' => count($rows),
            ], 422);
        }

        if ($request->boolean('dry_run')) {
            return response()->json(['data' => ['valid' => count($rows), 'total' => count($rows), 'dry_run' => true]]);
        }

        try {
            DB::transaction(function () use ($rows, $parkingLot, $user) {
                foreach ($rows as $row) {
                    $spot = new ParkingSpot(['code' => $row['code'], 'grid_row' => $row['row'], 'grid_col' => $row['col']]);
                    $spot->forceFill(['business_id' => $parkingLot->business_id, 'parking_lot_id' => $parkingLot->id])->save();
                }

                AuditLog::record('spots.imported', $parkingLot, ['count' => count($rows)], $parkingLot->business_id, $user);
            });
        } catch (UniqueConstraintViolationException) {
            // Kontrol ile ekleme arasında aynı kod başka biri tarafından eklendi: hiçbir şey kaydedilmez.
            return response()->json([
                'message' => 'Aynı anda başka bir değişiklik yapıldığı için içe aktarma yapılamadı. Dosyayı yeniden kontrol edin.',
                'code' => 'import_conflict',
            ], 409);
        }

        return response()->json(['data' => ['created' => count($rows)]], 201);
    }

    /** @return array{0: list<array{line: int, code: string, row: ?string, col: ?string}>, 1: list<array{line: int, message: string}>} */
    private function parse(string $csv): array
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];

        $headerAt = null;

        foreach ($lines as $i => $line) {
            if (trim($line) !== '') {
                $headerAt = $i;

                break;
            }
        }

        if ($headerAt === null) {
            return [[], [['line' => 1, 'message' => 'CSV dosyası boş.']]];
        }

        $delimiter = substr_count($lines[$headerAt], ';') > substr_count($lines[$headerAt], ',') ? ';' : ',';
        $header = array_map(fn ($cell) => $this->headerKey((string) $cell), str_getcsv($lines[$headerAt], $delimiter, '"', ''));

        $columns = [];

        foreach (self::ALIASES as $field => $names) {
            foreach ($names as $name) {
                $index = array_search($name, $header, true);

                if ($index !== false) {
                    $columns[$field] = $index;

                    break;
                }
            }
        }

        if (! isset($columns['code'])) {
            return [[], [['line' => $headerAt + 1, 'message' => 'Başlık satırında "code" (veya "kod") sütunu yok.']]];
        }

        $rows = [];

        foreach ($lines as $i => $line) {
            if ($i <= $headerAt || trim($line) === '') {
                continue;
            }

            $cells = str_getcsv($line, $delimiter, '"', '');

            $rows[] = [
                'line' => $i + 1,
                'code' => mb_strtoupper(trim((string) ($cells[$columns['code']] ?? ''))),
                'row' => isset($columns['grid_row']) ? trim((string) ($cells[$columns['grid_row']] ?? '')) : '',
                'col' => isset($columns['grid_col']) ? trim((string) ($cells[$columns['grid_col']] ?? '')) : '',
            ];
        }

        return [$rows, []];
    }

    private function headerKey(string $cell): string
    {
        return str_replace([' ', '-'], '_', mb_strtolower(trim($cell)));
    }

    /**
     * @param  list<array{line: int, code: string, row: string, col: string}>  $rows
     * @return list<array{line: int, message: string}>
     */
    private function validateRows(array &$rows, ParkingLot $lot): array
    {
        $max = $this->maxGrid();

        $existing = ParkingSpot::query()->where('parking_lot_id', $lot->id)->get(['code', 'grid_row', 'grid_col']);
        $takenCodes = $existing->pluck('code')->map(fn ($c) => mb_strtoupper((string) $c))->flip()->all();
        $takenPositions = $existing->filter(fn ($s) => $s->grid_row !== null)->mapWithKeys(fn ($s) => [$s->grid_row.':'.$s->grid_col => true])->all();

        $problems = [];
        $seenCodes = [];
        $seenPositions = [];

        foreach ($rows as &$row) {
            $line = $row['line'];

            if (! preg_match('/^[A-Z0-9-]{1,16}$/', $row['code'])) {
                $problems[] = ['line' => $line, 'message' => 'Kod yalnızca harf, rakam ve tire içerebilir (en fazla 16 karakter).'];
            } elseif (isset($seenCodes[$row['code']])) {
                $problems[] = ['line' => $line, 'message' => "\"{$row['code']}\" kodu dosyada {$seenCodes[$row['code']]}. satırda da var."];
            } elseif (isset($takenCodes[$row['code']])) {
                $problems[] = ['line' => $line, 'message' => "\"{$row['code']}\" kodlu park yeri bu otoparkta zaten var."];
            } else {
                $seenCodes[$row['code']] = $line;
            }

            $hasRow = $row['row'] !== '';
            $hasCol = $row['col'] !== '';

            if ($hasRow !== $hasCol) {
                $problems[] = ['line' => $line, 'message' => 'Plan konumu için satır ve sütun birlikte girilmeli (ikisi de boş olabilir).'];
                $row['row'] = $row['col'] = null;

                continue;
            }

            if (! $hasRow) {
                $row['row'] = $row['col'] = null;

                continue;
            }

            if (! ctype_digit($row['row']) || ! ctype_digit($row['col']) || (int) $row['row'] < 1 || (int) $row['col'] < 1 || (int) $row['row'] > $max || (int) $row['col'] > $max) {
                $problems[] = ['line' => $line, 'message' => "Plan konumu 1 ile {$max} arasında tam sayı olmalı."];
                $row['row'] = $row['col'] = null;

                continue;
            }

            $row['row'] = (int) $row['row'];
            $row['col'] = (int) $row['col'];
            $key = $row['row'].':'.$row['col'];

            if (isset($takenPositions[$key])) {
                $problems[] = ['line' => $line, 'message' => "({$row['row']}, {$row['col']}) konumunda zaten bir park yeri var."];
            } elseif (isset($seenPositions[$key])) {
                $problems[] = ['line' => $line, 'message' => "({$row['row']}, {$row['col']}) konumu dosyada {$seenPositions[$key]}. satırda da kullanılıyor."];
            } else {
                $seenPositions[$key] = $line;
            }
        }

        unset($row);

        return $problems;
    }

    /** Plan ızgarasının üst sınırı: tek park yeri eklemedeki sınırla aynı. */
    private function maxGrid(): int
    {
        try {
            return (int) (new ReflectionClassConstant(ParkingSpotController::class, 'MAX_GRID'))->getValue();
        } catch (ReflectionException) {
            return 50;
        }
    }
}
