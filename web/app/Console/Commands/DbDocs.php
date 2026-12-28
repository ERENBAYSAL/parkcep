<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Veritabani dokumanini GERCEK semadan uretir (information_schema): ER diyagrami, alanlar, indeksler, yabanci anahtarlar.
 * Elle yazilmadigi icin bayatlamaz; sema degisince komutu yeniden calistirmak yeterlidir.
 */
class DbDocs extends Command
{
    protected $signature = 'park:db-docs {--output= : Yazilacak dosya (varsayilan: docs/DATABASE.md)}';

    protected $description = 'Veritabanı şemasından ER diyagramı ve tablo açıklamalarını (docs/DATABASE.md) üretir.';

    /** Uygulamada degistirilemez / silinemez olan kayitlarin kisa aciklamasi. */
    private const NOTES = [
        'audit_logs' => 'Denetim kaydı: eklenir, değiştirilemez ve silinemez.',
        'tariffs' => 'Tarife sürümleri değiştirilemez; yeni tarife yeni sürüm olarak eklenir.',
        'session_corrections' => 'Tamamlanmış işlem düzeltmeleri: eklenir, değiştirilemez ve silinemez.',
        'payment_adjustments' => 'Para defteri: düzeltmelerin nakit/kart etkisi (işaretli tutar); değiştirilemez ve silinemez.',
        'subscription_refunds' => 'Abonelik iade kararı: tutarlar değişmez; yalnızca bekleyen kayıt "tamamlandı" olabilir.',
        'feedback_messages' => 'Geri bildirim mesajları: değiştirilemez ve silinemez.',
        'feedback_tickets' => 'Geri bildirim kayıtları silinemez.',
        'authorized_pickups' => 'Teslim yetkilileri: iptal edilir (revoked_at), silinmez.',
        'parking_sessions' => 'Park işlemleri silinemez. Aynı yerde / aynı plakada tek aktif işlem benzersiz indeksle garanti edilir.',
        'payments' => 'Ödemeler silinemez. Bir işlemde tek geçerli ödeme benzersiz indeksle garanti edilir.',
        'lot_closures' => 'Geçici kapanışlar silinmez; iptal edilir.',
    ];

    public function handle(): int
    {
        $schema = DB::getDatabaseName();

        $tables = collect(DB::select(
            "SELECT TABLE_NAME AS table_name FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME",
            [$schema]
        ))->pluck('table_name');

        $columns = collect(DB::select(
            'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, COLUMN_TYPE AS column_type,
                    IS_NULLABLE AS is_nullable, COLUMN_DEFAULT AS column_default, COLUMN_KEY AS column_key, EXTRA AS extra
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION',
            [$schema]
        ))->groupBy('table_name');

        $indexes = collect(DB::select(
            'SELECT TABLE_NAME AS table_name, INDEX_NAME AS index_name, NON_UNIQUE AS non_unique,
                    SEQ_IN_INDEX AS seq, COLUMN_NAME AS column_name
             FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX',
            [$schema]
        ))->groupBy('table_name');

        $foreignKeys = collect(DB::select(
            'SELECT k.TABLE_NAME AS table_name, k.COLUMN_NAME AS column_name, k.CONSTRAINT_NAME AS constraint_name,
                    k.REFERENCED_TABLE_NAME AS ref_table, k.REFERENCED_COLUMN_NAME AS ref_column, r.DELETE_RULE AS delete_rule
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
             WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME',
            [$schema]
        ));

        $nullable = [];

        foreach ($columns->flatten(1) as $column) {
            $nullable[$column->table_name][$column->column_name] = $column->is_nullable === 'YES';
        }

        $out = [];
        $out[] = '# Veritabanı';
        $out[] = '';
        $out[] = 'Bu doküman **veritabanı şemasından otomatik üretilir** (`php artisan park:db-docs`); elle düzenlemeyin.';
        $out[] = '';
        $out[] = sprintf('- Tablo sayısı: **%d**', $tables->count());
        $out[] = sprintf('- Yabancı anahtar sayısı: **%d** (silme kuralı çoğunlukla `RESTRICT`: bağlı kaydı olan satır silinemez)', $foreignKeys->count());
        $out[] = '- Para tutarları tam sayı **kuruş**, zamanlar **UTC** olarak saklanır.';
        $out[] = '- Eşzamanlılık ve bütünlük kuralları (çift rezervasyon, çift ödeme, çift giriş) satır kilitleri ve benzersiz indekslerle veritabanı düzeyinde korunur.';
        $out[] = '';
        $out[] = '## İlişki diyagramı';
        $out[] = '';
        $out[] = '```mermaid';
        $out[] = 'erDiagram';

        foreach ($foreignKeys as $fk) {
            $optional = $nullable[$fk->table_name][$fk->column_name] ?? false;

            $out[] = sprintf('    %s %s %s : "%s"', $fk->ref_table, $optional ? '|o--o{' : '||--o{', $fk->table_name, $fk->column_name);
        }

        $out[] = '```';
        $out[] = '';
        $out[] = '## Tablolar';

        foreach ($tables as $table) {
            $out[] = '';
            $out[] = "### `{$table}`";

            if (isset(self::NOTES[$table])) {
                $out[] = '';
                $out[] = '> '.self::NOTES[$table];
            }

            $out[] = '';
            $out[] = '| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |';
            $out[] = '|---|---|---|---|---|';

            foreach ($columns->get($table, collect()) as $column) {
                $key = match ($column->column_key) {
                    'PRI' => 'birincil',
                    'UNI' => 'benzersiz',
                    'MUL' => 'indeksli',
                    default => '',
                };

                $out[] = sprintf(
                    '| `%s` | `%s` | %s | %s | %s |',
                    $column->column_name,
                    $column->column_type,
                    $column->is_nullable === 'YES' ? 'evet' : 'hayır',
                    $column->column_default === null ? '' : '`'.$column->column_default.'`',
                    trim($key.' '.(str_contains((string) $column->extra, 'auto_increment') ? '(otomatik artan)' : ''))
                );
            }

            $tableIndexes = $indexes->get($table, collect())->groupBy('index_name');

            if ($tableIndexes->isNotEmpty()) {
                $out[] = '';
                $out[] = '**İndeksler**';
                $out[] = '';

                foreach ($tableIndexes as $name => $parts) {
                    $unique = ((int) $parts->first()->non_unique) === 0;

                    $out[] = sprintf('- `%s` (%s): %s', $name, $unique ? 'benzersiz' : 'indeks', $parts->pluck('column_name')->map(fn ($c) => "`{$c}`")->implode(', '));
                }
            }

            $tableKeys = $foreignKeys->where('table_name', $table);

            if ($tableKeys->isNotEmpty()) {
                $out[] = '';
                $out[] = '**Yabancı anahtarlar**';
                $out[] = '';

                foreach ($tableKeys as $fk) {
                    $out[] = sprintf('- `%s` → `%s.%s` (silme: %s)', $fk->column_name, $fk->ref_table, $fk->ref_column, $fk->delete_rule);
                }
            }
        }

        $path = $this->option('output') ?: base_path('docs/DATABASE.md');

        File::ensureDirectoryExists(dirname($path));
        File::put($path, implode("\n", $out)."\n");

        $this->info(sprintf('%d tablo, %d yabancı anahtar → %s', $tables->count(), $foreignKeys->count(), $path));

        return self::SUCCESS;
    }
}
