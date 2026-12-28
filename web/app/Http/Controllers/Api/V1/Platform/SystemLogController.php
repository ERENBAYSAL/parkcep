<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Platform yöneticisi için sistem günlüğü: yalnızca UYARI ve üstü kayıtlar, en yeni önce.
 * Günlük dosyası hassas veri içerebileceği için parola, belirteç ve e-posta benzeri değerler maskelenir;
 * e-posta gövdelerini içeren hata ayıklama (debug) kayıtları hiç gösterilmez.
 */
class SystemLogController extends Controller
{
    private const TAIL_BYTES = 786432; // dosyanın yalnızca son ~768 KB'ı okunur

    private const LEVELS = [
        'error' => ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'],
        'warning' => ['WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'],
    ];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'level' => ['sometimes', Rule::in(array_keys(self::LEVELS))],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $level = $data['level'] ?? 'error';
        $perPage = (int) ($data['per_page'] ?? 50);
        $needle = mb_strtolower(trim((string) ($data['q'] ?? '')));

        [$text, $meta] = $this->tail();

        $entries = [];

        foreach ($this->entries($text) as $entry) {
            if (! in_array($entry['level'], self::LEVELS[$level], true)) {
                continue;
            }

            if ($needle !== '' && ! str_contains(mb_strtolower($entry['message'].' '.$entry['detail']), $needle)) {
                continue;
            }

            $entries[] = $entry;
        }

        $entries = array_reverse($entries);
        $total = count($entries);

        AuditLog::record('system_log.viewed', null, ['level' => $level], null, $request->user());

        return response()->json([
            'data' => array_slice($entries, 0, $perPage),
            'meta' => $meta + ['total' => $total, 'shown' => min($total, $perPage), 'level' => $level],
        ]);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function tail(): array
    {
        $path = $this->path();

        if ($path === null) {
            return ['', ['file' => null, 'size' => 0, 'truncated' => false]];
        }

        $size = (int) filesize($path);
        $offset = max(0, $size - self::TAIL_BYTES);

        $handle = fopen($path, 'rb');
        fseek($handle, $offset);
        $text = (string) stream_get_contents($handle);
        fclose($handle);

        if ($offset > 0) {
            // Okumaya satırın ortasından başlanmış olabilir: ilk yarım satır atılır.
            $newline = strpos($text, "\n");
            $text = $newline === false ? '' : substr($text, $newline + 1);
        }

        return [$text, ['file' => basename($path), 'size' => $size, 'truncated' => $offset > 0]];
    }

    private function path(): ?string
    {
        $single = (string) config('logging.channels.single.path', storage_path('logs/laravel.log'));

        if (is_file($single)) {
            return $single;
        }

        $daily = glob(dirname($single).'/laravel-*.log') ?: [];
        rsort($daily);

        return $daily[0] ?? null;
    }

    /** @return list<array{time: ?string, environment: string, level: string, message: string, detail: string}> */
    private function entries(string $text): array
    {
        $chunks = preg_split('/^(?=\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}[^\]]*\] \w+\.[A-Z]+: )/m', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $entries = [];

        foreach ($chunks as $chunk) {
            if (! preg_match('/^\[(?<time>[^\]]+)\] (?<env>\w+)\.(?<level>[A-Z]+): (?<rest>.*)$/s', $chunk, $m)) {
                continue;
            }

            $lines = preg_split('/\r\n|\r|\n/', rtrim($m['rest'])) ?: [];
            $message = $this->clean((string) array_shift($lines), 300);

            $entries[] = [
                'time' => $this->time($m['time']),
                'environment' => $m['env'],
                'level' => $m['level'],
                'message' => $message,
                'detail' => collect($lines)->take(25)->map(fn ($line) => $this->clean($line, 300))->implode("\n"),
            ];
        }

        return $entries;
    }

    private function time(string $raw): ?string
    {
        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', substr($raw, 0, 19), (string) config('app.timezone'))->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    private function clean(string $line, int $limit): string
    {
        $line = $this->redact($line);

        return mb_strlen($line) > $limit ? mb_substr($line, 0, $limit).'…' : $line;
    }

    /** Parola, belirteç ve e-posta benzeri değerleri maskeler. */
    private function redact(string $text): string
    {
        $text = (string) preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [gizlendi]', $text);
        $text = (string) preg_replace('/\b(password|passwd|pwd|secret|token|api[_-]?key|authorization)\b(\s*[=:]\s*)("?)([^\s"\',;&]+)/i', '$1$2$3[gizlendi]', $text);

        return (string) preg_replace('/([A-Za-z0-9._%+-])[A-Za-z0-9._%+-]*@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', '$1***@$2', $text);
    }
}
