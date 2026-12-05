<?php

namespace App\Services;

use App\Models\DataUpdate;
use App\Models\KuSource;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The KU Update Agent watches the official documents Masari's admission figures were taken from.
 * A run fetches each one and compares it with what was there on the last run. When a document has
 * changed, the agent puts a data update in the review queue so an administrator reads the new
 * version. It does not read figures out of the documents and it never changes what students see.
 */
class KuUpdateAgent
{
    /**
     * Checks every monitored source once.
     *
     * @return array{checked:int,reached:int,changed:int}
     */
    public function run(): array
    {
        $sources = KuSource::whereNotNull('public_url')->get()->keyBy('id');
        $responses = Http::pool(fn (Pool $pool) => $sources->map(
            fn (KuSource $source) => $pool->as((string) $source->id)->timeout(12)->connectTimeout(6)->get($source->public_url)
        )->all());

        $summary = ['checked' => $sources->count(), 'reached' => 0, 'changed' => 0];
        foreach ($sources as $id => $source) {
            $response = $responses[(string) $id] ?? null;
            if (! $response instanceof Response || ! $response->successful()) {
                $source->update(['last_checked_at' => now(), 'last_check_ok' => false]);

                continue;
            }
            $summary['reached']++;
            $hash = hash('sha256', $response->body());
            if ($source->content_hash !== null && $source->content_hash !== $hash) {
                $summary['changed']++;
                DataUpdate::create([
                    'title_en' => 'Source changed: '.$source->title, 'title_ar' => 'تغيّر المصدر: '.$source->title,
                    'source' => 'KU Update Agent', 'file_ref' => $source->public_url,
                    'changes' => [['entity' => $source->title, 'field' => 'Published document',
                        'old' => 'Version seen on '.$source->last_checked_at?->format('j M Y'), 'new' => 'Different content found on '.now()->format('j M Y').'. Read the document and update Masari where needed.']],
                ]);
            }
            $source->update(['last_checked_at' => now(), 'last_check_ok' => true, 'content_hash' => $hash]);
        }

        return $summary;
    }
}
