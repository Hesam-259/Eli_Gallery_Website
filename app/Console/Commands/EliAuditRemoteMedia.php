<?php

namespace App\Console\Commands;

use App\Support\HtmlSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reports legacy remote image values without downloading anything (no SSRF).
 * Use --clear-media to safely replace remote media paths/text with local
 * placeholders; the default mode is report-only.
 */
class EliAuditRemoteMedia extends Command
{
    protected $signature = 'eli:audit-remote-media {--clear-media : Replace remote media values with safe local placeholders}';

    protected $description = 'Report (and optionally clear) legacy external image URLs in CMS and media tables';

    private const PATH_FIELDS = [
        'banners' => ['image'],
        'categories' => ['image'],
        'posts' => ['featured_image'],
        'post_categories' => ['image'],
        'pages' => ['image'],
        'products' => ['image'],
        'product_images' => ['path'],
        'product_variants' => ['image'],
    ];

    private const HTML_FIELDS = [
        'pages' => ['body'],
        'posts' => ['body'],
        'products' => ['description'],
        'product_variants' => ['description'],
    ];

    public function handle(): int
    {
        $clear = (bool) $this->option('clear-media');
        $findings = 0;

        foreach (self::PATH_FIELDS as $table => $fields) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($fields as $field) {
                if (! Schema::hasColumn($table, $field)) {
                    continue;
                }
                $rows = DB::table($table)->whereNotNull($field)->where($field, '!=', '')->get(['id', $field]);
                foreach ($rows as $row) {
                    $value = (string) $row->{$field};
                    if (! $this->isRemote($value)) {
                        continue;
                    }
                    $findings++;
                    $this->warn("{$table}.{$field} id={$row->id}: remote media value found");
                    if ($clear) {
                        DB::table($table)->where('id', $row->id)->update([$field => null]);
                    }
                }
            }
        }

        if (Schema::hasTable('homepage_sections') && Schema::hasColumn('homepage_sections', 'settings')) {
            foreach (DB::table('homepage_sections')->get(['id', 'settings']) as $row) {
                $settings = json_decode((string) $row->settings, true);
                if (! is_array($settings)) {
                    continue;
                }
                $changed = false;
                foreach (['image', 'background_image', 'logo'] as $key) {
                    if (! empty($settings[$key]) && is_string($settings[$key]) && ! HtmlSanitizer::isLocalMediaUrl($settings[$key])) {
                        $findings++;
                        $this->warn("homepage_sections.settings.{$key} id={$row->id}: remote media value found");
                        if ($clear) {
                            $settings[$key] = null;
                            $changed = true;
                        }
                    }
                }
                if ($changed) {
                    DB::table('homepage_sections')->where('id', $row->id)->update(['settings' => json_encode($settings, JSON_UNESCAPED_UNICODE)]);
                }
            }
        }

        foreach (self::HTML_FIELDS as $table => $fields) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($fields as $field) {
                if (! Schema::hasColumn($table, $field)) {
                    continue;
                }
                foreach (DB::table($table)->whereNotNull($field)->where($field, '!=', '')->get(['id', $field]) as $row) {
                    $html = (string) $row->{$field};
                    if (! preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']\s*(https?:)?\/\//i', $html)) {
                        continue;
                    }
                    $findings++;
                    $this->warn("{$table}.{$field} id={$row->id}: remote <img> in rich text found");
                    if ($clear) {
                        DB::table($table)->where('id', $row->id)->update([$field => HtmlSanitizer::clean($html)]);
                    }
                }
            }
        }

        if ($findings === 0) {
            $this->info('No remote media values found.');

            return self::SUCCESS;
        }
        $this->info("Remote media findings: {$findings}".($clear ? ' (cleared safely)' : ' (report only; run with --clear-media to clear)'));

        return self::SUCCESS;
    }

    private function isRemote(string $value): bool
    {
        $value = trim($value);

        return $value !== '' && ! HtmlSanitizer::isLocalMediaUrl($value);
    }
}
